<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\CampaignRequest;
use App\Models\Campaign;
use App\Models\ActivityLog;
use App\Services\CampaignService;
use App\Services\ExcelImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * CampaignController
 *
 * Controlador para gestionar campañas de correo.
 */
class CampaignController extends BaseController
{
    public function __construct(
        protected CampaignService $campaignService,
        protected ExcelImportService $excelImportService
    ) {}

    /**
     * Listar campañas
     */
    public function index(Request $request): JsonResponse
    {
        $query = Campaign::query()->with(['template', 'sender', 'creator']);

        // Filtros
        if ($request->filled('status')) {
            $query->byStatus($request->input('status'));
        }

        if ($request->filled('type')) {
            $query->byType($request->input('type'));
        }

        if ($request->filled('search')) {
            $query->search($request->input('search'));
        }

        // Ordenamiento
        $sortBy = $request->input('sort_by', 'created_at');
        $sortOrder = $request->input('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Paginación
        $perPage = min($request->input('per_page', 20), 100);
        $campaigns = $query->paginate($perPage);

        return $this->paginated($campaigns);
    }

    /**
     * Crear campaña
     */
    public function store(CampaignRequest $request): JsonResponse
    {
        $campaign = $this->campaignService->create($request->validated());

        ActivityLog::logCreated($campaign);

        return $this->created(
            $campaign->load(['template', 'sender']),
            'Campaign created successfully'
        );
    }

    /**
     * Mostrar campaña
     */
    public function show(Campaign $campaign): JsonResponse
    {
        $campaign->load(['template', 'sender', 'creator']);

        return $this->success([
            'campaign' => $campaign,
            'stats' => $this->campaignService->getStats($campaign),
        ]);
    }

    /**
     * Actualizar campaña
     */
    public function update(CampaignRequest $request, Campaign $campaign): JsonResponse
    {
        if (!$campaign->canBeEdited()) {
            return $this->error(
                'Campaign cannot be edited in its current state',
                'CAMPAIGN_NOT_EDITABLE',
                409
            );
        }

        $oldValues = $campaign->toArray();

        $campaign->update($request->validated());

        ActivityLog::logUpdated($campaign, $oldValues);

        return $this->success($campaign->fresh(), 'Campaign updated successfully');
    }

    /**
     * Eliminar campaña
     */
    public function destroy(Campaign $campaign): JsonResponse
    {
        if ($campaign->isInProgress()) {
            return $this->error(
                'Cannot delete campaign that is in progress',
                'CAMPAIGN_IN_PROGRESS',
                409
            );
        }

        ActivityLog::logDeleted($campaign);

        $campaign->delete();

        return $this->success(null, 'Campaign deleted successfully');
    }

    /**
     * Subir Excel para campaña
     */
    public function uploadExcel(Request $request, Campaign $campaign): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240', // 10MB
        ]);

        if (!$campaign->canBeEdited()) {
            return $this->error(
                'Campaign cannot be edited in its current state',
                'CAMPAIGN_NOT_EDITABLE',
                409
            );
        }

        try {
            $analysis = $this->excelImportService->analyzeFile($request->file('file'));

            // Guardar archivo temporalmente
            $path = $request->file('file')->store('temp/excel', 'local');

            return $this->success([
                'analysis' => $analysis,
                'temp_path' => $path,
            ], 'File analyzed successfully');

        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 'UPLOAD_ERROR', 400);
        }
    }

    /**
     * Procesar Excel con mapeo confirmado
     */
    public function processExcel(Request $request, Campaign $campaign): JsonResponse
    {
        $request->validate([
            'temp_path' => 'required|string',
            'column_mapping' => 'required|array',
            'save_contacts' => 'boolean',
        ]);

        if (!$campaign->canBeEdited()) {
            return $this->error(
                'Campaign cannot be edited in its current state',
                'CAMPAIGN_NOT_EDITABLE',
                409
            );
        }

        try {
            $filePath = storage_path('app/' . $request->input('temp_path'));

            if (!file_exists($filePath)) {
                return $this->error('Temporary file not found', 'FILE_NOT_FOUND', 404);
            }

            $file = new \Illuminate\Http\UploadedFile($filePath, basename($filePath));

            $importLog = $this->excelImportService->importForCampaign(
                $file,
                $campaign,
                $request->input('column_mapping'),
                [
                    'save_contacts' => $request->boolean('save_contacts', false),
                ]
            );

            // Limpiar archivo temporal
            @unlink($filePath);

            // Actualizar tipo de campaña
            $campaign->update([
                'type' => Campaign::TYPE_EXCEL,
                'file_original_name' => $file->getClientOriginalName(),
            ]);

            return $this->success([
                'import_log' => $importLog,
                'campaign' => $campaign->fresh(),
            ], 'Excel processed successfully');

        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 'IMPORT_ERROR', 400);
        }
    }

    /**
     * Validar campaña antes de enviar
     */
    public function validate(Campaign $campaign): JsonResponse
    {
        $validation = $this->campaignService->validate($campaign);

        return $this->success($validation);
    }

    /**
     * Preparar campaña para envío
     */
    public function prepare(Campaign $campaign): JsonResponse
    {
        try {
            $this->campaignService->prepareForSending($campaign);

            return $this->success($campaign->fresh(), 'Campaign prepared successfully');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 'PREPARE_ERROR', 400);
        }
    }

    /**
     * Programar campaña
     */
    public function schedule(Request $request, Campaign $campaign): JsonResponse
    {
        $request->validate([
            'scheduled_at' => 'required|date|after:now',
        ]);

        try {
            $scheduledAt = new \DateTime($request->input('scheduled_at'));
            $this->campaignService->schedule($campaign, $scheduledAt);

            return $this->success($campaign->fresh(), 'Campaign scheduled successfully');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 'SCHEDULE_ERROR', 400);
        }
    }

    /**
     * Iniciar envío inmediato
     */
    public function send(Campaign $campaign): JsonResponse
    {
        try {
            // Preparar si no está lista
            if ($campaign->status === Campaign::STATUS_DRAFT) {
                $this->campaignService->prepareForSending($campaign);
            }

            $this->campaignService->startSending($campaign);

            return $this->success($campaign->fresh(), 'Campaign sending started');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 'SEND_ERROR', 400);
        }
    }

    /**
     * Pausar campaña
     */
    public function pause(Campaign $campaign): JsonResponse
    {
        try {
            $this->campaignService->pause($campaign);

            return $this->success($campaign->fresh(), 'Campaign paused');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 'PAUSE_ERROR', 400);
        }
    }

    /**
     * Reanudar campaña
     */
    public function resume(Campaign $campaign): JsonResponse
    {
        try {
            $this->campaignService->resume($campaign);

            return $this->success($campaign->fresh(), 'Campaign resumed');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 'RESUME_ERROR', 400);
        }
    }

    /**
     * Cancelar campaña
     */
    public function cancel(Campaign $campaign): JsonResponse
    {
        try {
            $this->campaignService->cancel($campaign);

            return $this->success($campaign->fresh(), 'Campaign cancelled');
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 'CANCEL_ERROR', 400);
        }
    }

    /**
     * Duplicar campaña
     */
    public function duplicate(Request $request, Campaign $campaign): JsonResponse
    {
        $request->validate([
            'name' => 'nullable|string|max:255',
        ]);

        $newCampaign = $this->campaignService->duplicate($campaign, $request->input('name'));

        return $this->created($newCampaign, 'Campaign duplicated successfully');
    }

    /**
     * Obtener estadísticas de campaña
     */
    public function stats(Campaign $campaign): JsonResponse
    {
        return $this->success($this->campaignService->getStats($campaign));
    }

    /**
     * Obtener recipients de campaña
     */
    public function recipients(Request $request, Campaign $campaign): JsonResponse
    {
        $query = $campaign->recipients();

        // Filtros
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = '%' . $request->input('search') . '%';
            $query->where(function ($q) use ($search) {
                $q->where('to_email', 'like', $search)
                  ->orWhere('name', 'like', $search);
            });
        }

        // Paginación
        $perPage = min($request->input('per_page', 50), 200);
        $recipients = $query->paginate($perPage);

        return $this->paginated($recipients);
    }
}
