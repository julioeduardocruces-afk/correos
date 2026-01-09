<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\EmailQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * CampaignService
 *
 * Servicio para gestionar campañas de correo.
 */
class CampaignService
{
    protected TemplateRenderService $templateRenderer;

    public function __construct(TemplateRenderService $templateRenderer)
    {
        $this->templateRenderer = $templateRenderer;
    }

    /**
     * Crear una nueva campaña
     */
    public function create(array $data): Campaign
    {
        return DB::transaction(function () use ($data) {
            $campaign = Campaign::create([
                'tenant_id' => app('current_tenant_id'),
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'template_id' => $data['template_id'],
                'sender_id' => $data['sender_id'],
                'created_by' => auth()->id(),
                'type' => $data['type'] ?? Campaign::TYPE_INTERNAL,
                'variables_globales' => $data['variables_globales'] ?? null,
                'list_ids' => $data['list_ids'] ?? null,
                'track_opens' => $data['track_opens'] ?? true,
                'track_clicks' => $data['track_clicks'] ?? true,
                'save_contacts_from_excel' => $data['save_contacts_from_excel'] ?? false,
                'status' => Campaign::STATUS_DRAFT,
            ]);

            // Si es de tipo contactos internos, agregar recipients de las listas
            if ($campaign->type === Campaign::TYPE_INTERNAL && !empty($data['list_ids'])) {
                $this->addRecipientsFromLists($campaign, $data['list_ids']);
            }

            return $campaign;
        });
    }

    /**
     * Agregar recipients desde listas de contactos
     */
    public function addRecipientsFromLists(Campaign $campaign, array $listIds): int
    {
        $addedCount = 0;
        $existingEmails = $campaign->recipients()->pluck('to_email')->toArray();

        foreach ($listIds as $listId) {
            $list = ContactList::find($listId);
            if (!$list) {
                continue;
            }

            $contacts = $list->getAllContacts();

            foreach ($contacts as $contact) {
                // Verificar que el contacto puede recibir emails
                if (!$contact->canReceiveEmails()) {
                    continue;
                }

                // Evitar duplicados
                if (in_array(strtolower($contact->email), $existingEmails)) {
                    continue;
                }

                $this->addRecipientFromContact($campaign, $contact);
                $existingEmails[] = strtolower($contact->email);
                $addedCount++;
            }
        }

        // Actualizar total de recipients
        $campaign->update([
            'total_recipients' => $campaign->recipients()->count(),
        ]);

        return $addedCount;
    }

    /**
     * Agregar un recipient desde un contacto
     */
    public function addRecipientFromContact(Campaign $campaign, Contact $contact): CampaignRecipient
    {
        return CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'to_email' => $contact->email,
            'name' => $contact->name,
            'nit' => $contact->nit,
            'variables_fila' => $contact->custom_fields,
            'status' => CampaignRecipient::STATUS_PENDING,
        ]);
    }

    /**
     * Validar campaña antes de enviar
     */
    public function validate(Campaign $campaign): array
    {
        $errors = [];
        $warnings = [];

        // Verificar template
        if (!$campaign->template) {
            $errors[] = 'Campaign has no template assigned';
        }

        // Verificar sender
        if (!$campaign->sender) {
            $errors[] = 'Campaign has no sender assigned';
        } elseif (!$campaign->sender->isUsable()) {
            $errors[] = 'Sender is not active or verified';
        }

        // Verificar recipients
        $recipientCount = $campaign->recipients()->count();
        if ($recipientCount === 0) {
            $errors[] = 'Campaign has no recipients';
        }

        // Verificar variables si hay template
        if ($campaign->template) {
            $detectedVars = $this->templateRenderer->detectAllVariables($campaign->template);
            $sampleRecipient = $campaign->recipients()->first();

            if ($sampleRecipient) {
                $availableVars = array_keys($this->templateRenderer->buildVariablesForRecipient(
                    $sampleRecipient,
                    $campaign
                ));

                foreach ($detectedVars as $var) {
                    if (!in_array($var, $availableVars)) {
                        $warnings[] = "Variable {{$var}} might not have a value for some recipients";
                    }
                }
            }
        }

        // Verificar límites del sender
        if ($campaign->sender) {
            $remainingToday = $campaign->sender->remainingToday();
            if ($recipientCount > $remainingToday) {
                $warnings[] = "Sender can only send {$remainingToday} more emails today";
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    /**
     * Preparar campaña para envío (renderizar y encolar)
     */
    public function prepareForSending(Campaign $campaign): void
    {
        $campaign->update(['status' => Campaign::STATUS_VALIDATING]);

        // Validar
        $validation = $this->validate($campaign);
        if (!$validation['valid']) {
            $campaign->markAsFailed(implode('; ', $validation['errors']));
            throw new \Exception('Campaign validation failed: ' . implode('; ', $validation['errors']));
        }

        DB::transaction(function () use ($campaign) {
            // Renderizar contenido de cada recipient
            $campaign->recipients()
                ->where('status', CampaignRecipient::STATUS_PENDING)
                ->chunk(100, function ($recipients) use ($campaign) {
                    foreach ($recipients as $recipient) {
                        $recipient->renderContent();
                    }
                });

            // Encolar para envío
            $this->queueForSending($campaign);

            $campaign->markAsReady();
        });
    }

    /**
     * Encolar recipients para envío
     */
    protected function queueForSending(Campaign $campaign): void
    {
        $scheduledAt = $campaign->scheduled_at ?? now();

        $campaign->recipients()
            ->where('status', CampaignRecipient::STATUS_PENDING)
            ->chunk(100, function ($recipients) use ($campaign, $scheduledAt) {
                foreach ($recipients as $recipient) {
                    EmailQueue::createForRecipient(
                        $recipient,
                        $campaign->sender_id,
                        EmailQueue::PRIORITY_NORMAL,
                        $scheduledAt
                    );

                    $recipient->markAsQueued();
                }
            });
    }

    /**
     * Programar campaña
     */
    public function schedule(Campaign $campaign, \DateTime $scheduledAt): void
    {
        if (!$campaign->canBeEdited()) {
            throw new \Exception('Campaign cannot be scheduled in its current state');
        }

        // Validar que la fecha sea futura
        if ($scheduledAt <= now()) {
            throw new \Exception('Scheduled date must be in the future');
        }

        // Preparar si no está lista
        if ($campaign->status === Campaign::STATUS_DRAFT) {
            $this->prepareForSending($campaign);
        }

        $campaign->schedule($scheduledAt);
    }

    /**
     * Iniciar envío inmediato
     */
    public function startSending(Campaign $campaign): void
    {
        if (!in_array($campaign->status, [Campaign::STATUS_READY, Campaign::STATUS_SCHEDULED])) {
            throw new \Exception('Campaign is not ready for sending');
        }

        $campaign->startSending();
    }

    /**
     * Pausar campaña
     */
    public function pause(Campaign $campaign): void
    {
        if (!$campaign->canBePaused()) {
            throw new \Exception('Campaign cannot be paused');
        }

        $campaign->pause();

        // Pausar items en cola
        EmailQueue::whereHas('recipient', function ($q) use ($campaign) {
            $q->where('campaign_id', $campaign->id);
        })
            ->whereIn('status', [EmailQueue::STATUS_PENDING, EmailQueue::STATUS_RESERVED])
            ->update(['status' => EmailQueue::STATUS_CANCELLED]);
    }

    /**
     * Reanudar campaña
     */
    public function resume(Campaign $campaign): void
    {
        if (!$campaign->canBeResumed()) {
            throw new \Exception('Campaign cannot be resumed');
        }

        // Re-encolar recipients pendientes
        $campaign->recipients()
            ->whereIn('status', [
                CampaignRecipient::STATUS_PENDING,
                CampaignRecipient::STATUS_RATE_LIMITED,
            ])
            ->chunk(100, function ($recipients) use ($campaign) {
                foreach ($recipients as $recipient) {
                    // Verificar si ya tiene un item en cola
                    $existingQueue = EmailQueue::where('campaign_recipient_id', $recipient->id)
                        ->whereIn('status', [EmailQueue::STATUS_PENDING, EmailQueue::STATUS_PROCESSING])
                        ->exists();

                    if (!$existingQueue) {
                        EmailQueue::createForRecipient(
                            $recipient,
                            $campaign->sender_id,
                            EmailQueue::PRIORITY_NORMAL
                        );
                    }
                }
            });

        $campaign->resume();
    }

    /**
     * Cancelar campaña
     */
    public function cancel(Campaign $campaign): void
    {
        if (!$campaign->canBeCancelled()) {
            throw new \Exception('Campaign cannot be cancelled');
        }

        $campaign->cancel();

        // Cancelar items en cola
        EmailQueue::whereHas('recipient', function ($q) use ($campaign) {
            $q->where('campaign_id', $campaign->id);
        })
            ->whereIn('status', [
                EmailQueue::STATUS_PENDING,
                EmailQueue::STATUS_RESERVED,
            ])
            ->update(['status' => EmailQueue::STATUS_CANCELLED]);
    }

    /**
     * Duplicar campaña
     */
    public function duplicate(Campaign $campaign, string $newName = null): Campaign
    {
        return DB::transaction(function () use ($campaign, $newName) {
            $newCampaign = $campaign->replicate([
                'uuid',
                'status',
                'started_at',
                'finished_at',
                'paused_at',
                'cancelled_at',
                'sent_count',
                'failed_count',
                'bounced_count',
                'opened_count',
                'clicked_count',
                'unsubscribed_count',
                'last_error',
                'processing_log',
            ]);

            $newCampaign->name = $newName ?? $campaign->name . ' (copia)';
            $newCampaign->status = Campaign::STATUS_DRAFT;
            $newCampaign->total_recipients = 0;
            $newCampaign->scheduled_at = null;
            $newCampaign->save();

            // Si es de contactos internos, re-agregar de las listas
            if ($newCampaign->type === Campaign::TYPE_INTERNAL && $newCampaign->list_ids) {
                $this->addRecipientsFromLists($newCampaign, $newCampaign->list_ids);
            }

            return $newCampaign;
        });
    }

    /**
     * Obtener estadísticas de una campaña
     */
    public function getStats(Campaign $campaign): array
    {
        $campaign->refreshStats();

        $total = $campaign->total_recipients;

        return [
            'total_recipients' => $total,
            'sent' => $campaign->sent_count,
            'failed' => $campaign->failed_count,
            'bounced' => $campaign->bounced_count,
            'opened' => $campaign->opened_count,
            'clicked' => $campaign->clicked_count,
            'unsubscribed' => $campaign->unsubscribed_count,
            'pending' => $campaign->recipients()
                ->whereIn('status', [
                    CampaignRecipient::STATUS_PENDING,
                    CampaignRecipient::STATUS_QUEUED,
                ])
                ->count(),
            'rates' => [
                'delivery_rate' => $total > 0 ? round(($campaign->sent_count / $total) * 100, 2) : 0,
                'open_rate' => $campaign->sent_count > 0
                    ? round(($campaign->opened_count / $campaign->sent_count) * 100, 2) : 0,
                'click_rate' => $campaign->opened_count > 0
                    ? round(($campaign->clicked_count / $campaign->opened_count) * 100, 2) : 0,
                'bounce_rate' => $total > 0 ? round(($campaign->bounced_count / $total) * 100, 2) : 0,
            ],
            'progress_percentage' => $campaign->getProgressPercentage(),
        ];
    }
}
