<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\CampaignRecipient;
use App\Models\Campaign;
use App\Models\EmailEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * HistoryController
 *
 * Controlador para el historial de envíos.
 */
class HistoryController extends BaseController
{
    /**
     * Listar historial de envíos
     */
    public function index(Request $request): JsonResponse
    {
        $query = CampaignRecipient::query()
            ->with(['campaign' => function ($q) {
                $q->select('id', 'uuid', 'name', 'sender_id')
                  ->with(['sender:id,name,email']);
            }]);

        // Filtros
        if ($request->filled('campaign_id')) {
            $campaign = Campaign::where('uuid', $request->input('campaign_id'))->first();
            if ($campaign) {
                $query->where('campaign_id', $campaign->id);
            }
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('email')) {
            $query->where('to_email', 'like', '%' . $request->input('email') . '%');
        }

        if ($request->filled('error_code')) {
            $query->where('error_code', $request->input('error_code'));
        }

        // Filtro por fecha
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->input('date_to'));
        }

        // Filtrar solo enviados o con intentos
        if ($request->boolean('sent_only', false)) {
            $query->whereNotNull('sent_at');
        }

        // Ordenamiento
        $sortBy = $request->input('sort_by', 'created_at');
        $sortOrder = $request->input('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Paginación
        $perPage = min($request->input('per_page', 50), 200);
        $history = $query->paginate($perPage);

        return $this->paginated($history);
    }

    /**
     * Mostrar detalle de un envío
     */
    public function show(CampaignRecipient $recipient): JsonResponse
    {
        $recipient->load(['campaign.template', 'campaign.sender', 'contact', 'events']);

        return $this->success([
            'recipient' => $recipient,
            'rendered' => [
                'subject' => $recipient->rendered_subject,
                'body_html' => $recipient->rendered_body_html,
                'body_text' => $recipient->rendered_body_text,
            ],
            'variables' => $recipient->getAllVariables(),
            'events' => $recipient->events()->orderBy('occurred_at', 'desc')->get(),
        ]);
    }

    /**
     * Obtener resumen de estadísticas
     */
    public function summary(Request $request): JsonResponse
    {
        $query = CampaignRecipient::query();

        // Filtro por fecha
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->input('date_to'));
        }

        $stats = $query->select(
            DB::raw('COUNT(*) as total'),
            DB::raw('SUM(CASE WHEN status = "sent" THEN 1 ELSE 0 END) as sent'),
            DB::raw('SUM(CASE WHEN status = "failed" THEN 1 ELSE 0 END) as failed'),
            DB::raw('SUM(CASE WHEN status = "bounced" THEN 1 ELSE 0 END) as bounced'),
            DB::raw('SUM(CASE WHEN status = "invalid_recipient" THEN 1 ELSE 0 END) as invalid'),
            DB::raw('SUM(CASE WHEN opened_at IS NOT NULL THEN 1 ELSE 0 END) as opened'),
            DB::raw('SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) as clicked')
        )->first();

        // Distribución por error
        $errorDistribution = CampaignRecipient::whereNotNull('error_code')
            ->select('error_code', DB::raw('COUNT(*) as count'))
            ->groupBy('error_code')
            ->orderBy('count', 'desc')
            ->limit(10)
            ->get();

        return $this->success([
            'summary' => $stats,
            'error_distribution' => $errorDistribution,
            'rates' => [
                'delivery_rate' => $stats->total > 0
                    ? round(($stats->sent / $stats->total) * 100, 2) : 0,
                'open_rate' => $stats->sent > 0
                    ? round(($stats->opened / $stats->sent) * 100, 2) : 0,
                'click_rate' => $stats->opened > 0
                    ? round(($stats->clicked / $stats->opened) * 100, 2) : 0,
                'bounce_rate' => $stats->total > 0
                    ? round(($stats->bounced / $stats->total) * 100, 2) : 0,
            ],
        ]);
    }

    /**
     * Obtener códigos de error disponibles
     */
    public function errorCodes(): JsonResponse
    {
        $codes = CampaignRecipient::whereNotNull('error_code')
            ->distinct()
            ->pluck('error_code');

        return $this->success($codes);
    }

    /**
     * Reintentar envío fallido
     */
    public function retry(CampaignRecipient $recipient): JsonResponse
    {
        if (!$recipient->canRetry()) {
            return $this->error(
                'This recipient cannot be retried',
                'CANNOT_RETRY',
                400
            );
        }

        // Reset estado para reintento
        $recipient->update([
            'status' => CampaignRecipient::STATUS_PENDING,
            'error_code' => null,
            'error_message' => null,
        ]);

        // Crear nuevo item en cola
        \App\Models\EmailQueue::createForRecipient(
            $recipient,
            $recipient->campaign->sender_id,
            \App\Models\EmailQueue::PRIORITY_HIGH
        );

        return $this->success($recipient->fresh(), 'Retry scheduled');
    }

    /**
     * Reintentar múltiples envíos fallidos
     */
    public function bulkRetry(Request $request): JsonResponse
    {
        $request->validate([
            'recipient_ids' => 'required|array',
            'recipient_ids.*' => 'string|exists:campaign_recipients,uuid',
        ]);

        $retried = 0;

        $recipients = CampaignRecipient::whereIn('uuid', $request->input('recipient_ids'))
            ->get();

        foreach ($recipients as $recipient) {
            if ($recipient->canRetry()) {
                $recipient->update([
                    'status' => CampaignRecipient::STATUS_PENDING,
                    'error_code' => null,
                    'error_message' => null,
                ]);

                \App\Models\EmailQueue::createForRecipient(
                    $recipient,
                    $recipient->campaign->sender_id,
                    \App\Models\EmailQueue::PRIORITY_HIGH
                );

                $retried++;
            }
        }

        return $this->success([
            'retried_count' => $retried,
        ], 'Retries scheduled');
    }

    /**
     * Exportar historial
     */
    public function export(Request $request): JsonResponse
    {
        $query = CampaignRecipient::query()
            ->with(['campaign:id,name']);

        // Aplicar mismos filtros que index
        if ($request->filled('campaign_id')) {
            $campaign = Campaign::where('uuid', $request->input('campaign_id'))->first();
            if ($campaign) {
                $query->where('campaign_id', $campaign->id);
            }
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->input('date_to'));
        }

        $recipients = $query->get();

        // Aquí se podría generar CSV/Excel
        // Por ahora retornamos JSON

        return $this->success([
            'data' => $recipients,
            'count' => $recipients->count(),
        ]);
    }
}
