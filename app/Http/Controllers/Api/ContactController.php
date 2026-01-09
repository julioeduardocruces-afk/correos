<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\ContactRequest;
use App\Models\Contact;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ContactController
 *
 * Controlador para gestionar contactos.
 */
class ContactController extends BaseController
{
    /**
     * Listar contactos
     */
    public function index(Request $request): JsonResponse
    {
        $query = Contact::query()->with('lists');

        // Filtros
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $query->search($request->input('search'));
        }

        if ($request->filled('list_id')) {
            $query->inList((int) $request->input('list_id'));
        }

        // Ordenamiento
        $sortBy = $request->input('sort_by', 'created_at');
        $sortOrder = $request->input('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Paginación
        $perPage = min($request->input('per_page', 20), 100);
        $contacts = $query->paginate($perPage);

        return $this->paginated($contacts);
    }

    /**
     * Crear contacto
     */
    public function store(ContactRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['tenant_id'] = app('current_tenant_id');
        $data['source'] = Contact::SOURCE_MANUAL;

        $contact = Contact::create($data);

        ActivityLog::logCreated($contact);

        return $this->created($contact->load('lists'), 'Contact created successfully');
    }

    /**
     * Mostrar contacto
     */
    public function show(Contact $contact): JsonResponse
    {
        $contact->load(['lists', 'campaignRecipients' => function ($q) {
            $q->latest()->limit(10);
        }]);

        return $this->success($contact);
    }

    /**
     * Actualizar contacto
     */
    public function update(ContactRequest $request, Contact $contact): JsonResponse
    {
        $oldValues = $contact->toArray();

        $contact->update($request->validated());

        ActivityLog::logUpdated($contact, $oldValues);

        return $this->success($contact->fresh(), 'Contact updated successfully');
    }

    /**
     * Eliminar contacto
     */
    public function destroy(Contact $contact): JsonResponse
    {
        ActivityLog::logDeleted($contact);

        $contact->delete();

        return $this->success(null, 'Contact deleted successfully');
    }

    /**
     * Eliminar múltiples contactos
     */
    public function bulkDelete(Request $request): JsonResponse
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'string|exists:contacts,uuid',
        ]);

        $deleted = Contact::whereIn('uuid', $request->input('ids'))->delete();

        return $this->success([
            'deleted_count' => $deleted,
        ], 'Contacts deleted successfully');
    }

    /**
     * Desuscribir contacto
     */
    public function unsubscribe(Request $request, Contact $contact): JsonResponse
    {
        $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $contact->unsubscribe($request->input('reason'));

        return $this->success($contact->fresh(), 'Contact unsubscribed successfully');
    }

    /**
     * Reactivar contacto
     */
    public function reactivate(Contact $contact): JsonResponse
    {
        $contact->update([
            'status' => Contact::STATUS_ACTIVE,
            'unsubscribed_at' => null,
            'unsubscribe_reason' => null,
        ]);

        return $this->success($contact->fresh(), 'Contact reactivated successfully');
    }

    /**
     * Agregar contacto a listas
     */
    public function addToLists(Request $request, Contact $contact): JsonResponse
    {
        $request->validate([
            'list_ids' => 'required|array',
            'list_ids.*' => 'integer|exists:lists,id',
        ]);

        foreach ($request->input('list_ids') as $listId) {
            $contact->lists()->syncWithoutDetaching([$listId => [
                'added_at' => now(),
                'added_by' => auth()->id(),
            ]]);
        }

        return $this->success($contact->load('lists'), 'Contact added to lists');
    }

    /**
     * Remover contacto de listas
     */
    public function removeFromLists(Request $request, Contact $contact): JsonResponse
    {
        $request->validate([
            'list_ids' => 'required|array',
            'list_ids.*' => 'integer|exists:lists,id',
        ]);

        $contact->lists()->detach($request->input('list_ids'));

        return $this->success($contact->load('lists'), 'Contact removed from lists');
    }

    /**
     * Exportar contactos
     */
    public function export(Request $request): JsonResponse
    {
        $query = Contact::query();

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('list_id')) {
            $query->inList((int) $request->input('list_id'));
        }

        $contacts = $query->get();

        // Aquí se podría generar un archivo Excel o CSV
        // Por ahora retornamos los datos en JSON

        return $this->success([
            'contacts' => $contacts,
            'count' => $contacts->count(),
        ]);
    }
}
