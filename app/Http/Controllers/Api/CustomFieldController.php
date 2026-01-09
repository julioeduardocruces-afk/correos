<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\CustomFieldRequest;
use App\Models\CustomFieldDefinition;
use App\Services\CustomFieldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * CustomFieldController
 *
 * Controlador para gestionar campos personalizados.
 */
class CustomFieldController extends BaseController
{
    public function __construct(
        protected CustomFieldService $customFieldService
    ) {}

    /**
     * Listar campos personalizados
     */
    public function index(Request $request): JsonResponse
    {
        $query = CustomFieldDefinition::query()->ordered();

        if ($request->boolean('active_only', true)) {
            $query->active();
        }

        $fields = $query->get();

        return $this->success([
            'fields' => $fields,
            'placeholders' => $this->customFieldService->getPlaceholders(),
        ]);
    }

    /**
     * Crear campo personalizado
     */
    public function store(CustomFieldRequest $request): JsonResponse
    {
        try {
            $field = $this->customFieldService->create($request->validated());

            return $this->created($field, 'Custom field created successfully');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 'DUPLICATE_FIELD', 409);
        }
    }

    /**
     * Mostrar campo personalizado
     */
    public function show(CustomFieldDefinition $customField): JsonResponse
    {
        return $this->success($customField);
    }

    /**
     * Actualizar campo personalizado
     */
    public function update(CustomFieldRequest $request, CustomFieldDefinition $customField): JsonResponse
    {
        try {
            $field = $this->customFieldService->update($customField, $request->validated());

            return $this->success($field, 'Custom field updated successfully');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 'UPDATE_ERROR', 400);
        }
    }

    /**
     * Eliminar campo personalizado
     */
    public function destroy(CustomFieldDefinition $customField): JsonResponse
    {
        try {
            $this->customFieldService->delete($customField);

            return $this->success(null, 'Custom field deleted successfully');
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 'DELETE_ERROR', 400);
        }
    }

    /**
     * Reordenar campos
     */
    public function reorder(Request $request): JsonResponse
    {
        $request->validate([
            'order' => 'required|array',
            'order.*' => 'integer|exists:custom_fields_definitions,id',
        ]);

        $this->customFieldService->reorder($request->input('order'));

        return $this->success(null, 'Fields reordered successfully');
    }
}
