<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\TemplateRequest;
use App\Models\Template;
use App\Models\ActivityLog;
use App\Services\TemplateRenderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * TemplateController
 *
 * Controlador para gestionar plantillas de correo.
 */
class TemplateController extends BaseController
{
    public function __construct(
        protected TemplateRenderService $templateRenderer
    ) {}

    /**
     * Listar plantillas
     */
    public function index(Request $request): JsonResponse
    {
        $query = Template::query()->with('creator');

        // Filtros
        if ($request->boolean('active_only', true)) {
            $query->active();
        }

        if ($request->filled('category')) {
            $query->byCategory($request->input('category'));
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
        $templates = $query->paginate($perPage);

        return $this->paginated($templates);
    }

    /**
     * Crear plantilla
     */
    public function store(TemplateRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['tenant_id'] = app('current_tenant_id');
        $data['created_by'] = auth()->id();

        $template = Template::create($data);

        // Detectar y guardar variables
        $template->refreshDetectedVariables();

        // Generar preview text
        $template->update([
            'preview_text' => $template->generatePreviewText(),
        ]);

        ActivityLog::logCreated($template);

        return $this->created($template, 'Template created successfully');
    }

    /**
     * Mostrar plantilla
     */
    public function show(Template $template): JsonResponse
    {
        $template->load('creator');

        return $this->success([
            'template' => $template,
            'detected_variables' => $template->detected_variables ?? $template->detectVariables(),
        ]);
    }

    /**
     * Actualizar plantilla
     */
    public function update(TemplateRequest $request, Template $template): JsonResponse
    {
        $oldValues = $template->toArray();

        $template->update($request->validated());

        // Actualizar variables detectadas
        $template->refreshDetectedVariables();

        // Actualizar preview text
        $template->update([
            'preview_text' => $template->generatePreviewText(),
        ]);

        ActivityLog::logUpdated($template, $oldValues);

        return $this->success($template->fresh(), 'Template updated successfully');
    }

    /**
     * Eliminar plantilla
     */
    public function destroy(Template $template): JsonResponse
    {
        // Verificar que no esté en uso
        if ($template->campaigns()->exists()) {
            return $this->error(
                'Cannot delete template that is used by campaigns',
                'TEMPLATE_IN_USE',
                409
            );
        }

        ActivityLog::logDeleted($template);

        $template->delete();

        return $this->success(null, 'Template deleted successfully');
    }

    /**
     * Duplicar plantilla
     */
    public function duplicate(Request $request, Template $template): JsonResponse
    {
        $request->validate([
            'name' => 'nullable|string|max:255',
        ]);

        $newTemplate = $template->duplicate($request->input('name'));

        return $this->created($newTemplate, 'Template duplicated successfully');
    }

    /**
     * Preview de plantilla
     */
    public function preview(Request $request, Template $template): JsonResponse
    {
        $request->validate([
            'variables' => 'nullable|array',
            'variables.*' => 'nullable|string|max:1000',
        ]);

        $sampleVariables = $request->input('variables', []);
        $rendered = $this->templateRenderer->getPreview($template, $sampleVariables);

        return $this->success([
            'subject' => $rendered['subject'],
            'body_html' => $rendered['body_html'],
            'body_text' => $rendered['body_text'],
            'detected_variables' => $template->detectVariables(),
        ]);
    }

    /**
     * Detectar variables en una plantilla
     */
    public function detectVariables(Template $template): JsonResponse
    {
        $variables = $this->templateRenderer->detectAllVariables($template);

        return $this->success([
            'variables' => $variables,
        ]);
    }

    /**
     * Obtener categorías disponibles
     */
    public function categories(): JsonResponse
    {
        $categories = Template::whereNotNull('category')
            ->distinct()
            ->pluck('category');

        return $this->success($categories);
    }

    /**
     * Establecer como plantilla por defecto
     */
    public function setDefault(Template $template): JsonResponse
    {
        // Quitar default de otras plantillas
        Template::where('is_default', true)->update(['is_default' => false]);

        $template->update(['is_default' => true]);

        return $this->success($template->fresh(), 'Template set as default');
    }
}
