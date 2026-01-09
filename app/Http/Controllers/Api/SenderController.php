<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\SenderRequest;
use App\Models\Sender;
use App\Models\ActivityLog;
use App\Services\EmailSendingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * SenderController
 *
 * Controlador para gestionar remitentes de correo.
 */
class SenderController extends BaseController
{
    public function __construct(
        protected EmailSendingService $emailSendingService
    ) {}

    /**
     * Listar remitentes
     */
    public function index(Request $request): JsonResponse
    {
        $query = Sender::query();

        // Filtros
        if ($request->boolean('active_only', true)) {
            $query->active();
        }

        if ($request->filled('auth_type')) {
            $query->where('auth_type', $request->input('auth_type'));
        }

        // Ordenamiento
        $query->orderBy('name');

        $senders = $query->get();

        return $this->success($senders);
    }

    /**
     * Crear remitente
     */
    public function store(SenderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['tenant_id'] = app('current_tenant_id');
        $data['status'] = 'pending_verification';

        $sender = Sender::create($data);

        ActivityLog::logCreated($sender);

        return $this->created($sender, 'Sender created successfully');
    }

    /**
     * Mostrar remitente
     */
    public function show(Sender $sender): JsonResponse
    {
        return $this->success([
            'sender' => $sender,
            'stats' => [
                'sent_today' => $sender->sent_today,
                'remaining_today' => $sender->remainingToday(),
                'daily_limit' => $sender->daily_limit,
                'rate_limit_per_minute' => $sender->rate_limit_per_minute,
            ],
        ]);
    }

    /**
     * Actualizar remitente
     */
    public function update(SenderRequest $request, Sender $sender): JsonResponse
    {
        $oldValues = $sender->toArray();

        $sender->update($request->validated());

        // Si se actualizan credenciales, resetear verificación
        $credentialFields = ['smtp_host', 'smtp_port', 'smtp_username', 'smtp_password',
                            'oauth_access_token', 'oauth_refresh_token'];

        if (array_intersect(array_keys($request->validated()), $credentialFields)) {
            $sender->update([
                'is_verified' => false,
                'status' => 'pending_verification',
            ]);
        }

        ActivityLog::logUpdated($sender, $oldValues);

        return $this->success($sender->fresh(), 'Sender updated successfully');
    }

    /**
     * Eliminar remitente
     */
    public function destroy(Sender $sender): JsonResponse
    {
        // Verificar que no esté en uso por campañas activas
        $activeCampaigns = $sender->campaigns()
            ->whereIn('status', ['scheduled', 'sending', 'paused'])
            ->exists();

        if ($activeCampaigns) {
            return $this->error(
                'Cannot delete sender that is used by active campaigns',
                'SENDER_IN_USE',
                409
            );
        }

        ActivityLog::logDeleted($sender);

        $sender->delete();

        return $this->success(null, 'Sender deleted successfully');
    }

    /**
     * Verificar conexión del remitente
     */
    public function verify(Sender $sender): JsonResponse
    {
        try {
            $result = $this->emailSendingService->testConnection($sender);

            if ($result['success']) {
                $sender->update([
                    'is_verified' => true,
                    'status' => 'active',
                    'last_verified_at' => now(),
                    'last_error' => null,
                ]);

                return $this->success($sender->fresh(), 'Connection verified successfully');
            }

            $sender->update([
                'is_verified' => false,
                'status' => 'failed',
                'last_error' => $result['message'],
            ]);

            return $this->error($result['message'], 'VERIFICATION_FAILED', 400);

        } catch (\Exception $e) {
            $sender->update([
                'is_verified' => false,
                'status' => 'failed',
                'last_error' => $e->getMessage(),
            ]);

            return $this->error($e->getMessage(), 'VERIFICATION_ERROR', 400);
        }
    }

    /**
     * Resetear contador diario
     */
    public function resetDailyCounter(Sender $sender): JsonResponse
    {
        $sender->update([
            'sent_today' => 0,
            'last_reset_sent_today_at' => now(),
        ]);

        return $this->success($sender->fresh(), 'Daily counter reset successfully');
    }

    /**
     * Actualizar límites
     */
    public function updateLimits(Request $request, Sender $sender): JsonResponse
    {
        $request->validate([
            'daily_limit' => 'required|integer|min:1|max:10000',
            'rate_limit_per_minute' => 'required|integer|min:1|max:1000',
        ]);

        $sender->update($request->only(['daily_limit', 'rate_limit_per_minute']));

        return $this->success($sender->fresh(), 'Limits updated successfully');
    }

    /**
     * Enviar correo de prueba
     */
    public function sendTest(Request $request, Sender $sender): JsonResponse
    {
        $request->validate([
            'to_email' => 'required|email:rfc',
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:10000',
        ]);

        if (!$sender->isUsable()) {
            return $this->error(
                'Sender is not active or verified',
                'SENDER_NOT_USABLE',
                400
            );
        }

        $result = $this->emailSendingService->sendTestEmail(
            $sender,
            $request->input('to_email'),
            $request->input('subject'),
            $request->input('body')
        );

        if ($result['success']) {
            return $this->success([
                'sender' => $sender->fresh(),
            ], $result['message']);
        }

        return $this->error($result['message'], 'SEND_ERROR', 400);
    }
}
