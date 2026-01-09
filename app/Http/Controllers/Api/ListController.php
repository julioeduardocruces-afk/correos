<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\ContactList;
use App\Models\Contact;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ListController
 *
 * Controlador para gestionar listas de contactos.
 */
class ListController extends BaseController
{
    /**
     * Listar listas de contactos
     */
    public function index(Request $request): JsonResponse
    {
        $query = ContactList::query();

        // Filtros
        if ($request->boolean('active_only', true)) {
            $query->active();
        }

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        // Ordenamiento
        $query->orderBy('name');

        $lists = $query->get();

        return $this->success($lists);
    }

    /**
     * Crear lista
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'type' => 'nullable|string|in:static,dynamic',
            'filters' => 'nullable|array',
            'color' => 'nullable|string|max:20',
        ]);

        $data = $request->validated();
        $data['tenant_id'] = app('current_tenant_id');

        $list = ContactList::create($data);

        ActivityLog::logCreated($list);

        return $this->created($list, 'List created successfully');
    }

    /**
     * Mostrar lista
     */
    public function show(ContactList $list): JsonResponse
    {
        return $this->success([
            'list' => $list,
            'contacts_count' => $list->contacts()->count(),
            'active_contacts_count' => $list->activeContacts()->count(),
        ]);
    }

    /**
     * Actualizar lista
     */
    public function update(Request $request, ContactList $list): JsonResponse
    {
        $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string|max:1000',
            'filters' => 'nullable|array',
            'is_active' => 'boolean',
            'color' => 'nullable|string|max:20',
        ]);

        $oldValues = $list->toArray();

        $list->update($request->validated());

        ActivityLog::logUpdated($list, $oldValues);

        return $this->success($list->fresh(), 'List updated successfully');
    }

    /**
     * Eliminar lista
     */
    public function destroy(ContactList $list): JsonResponse
    {
        ActivityLog::logDeleted($list);

        $list->delete();

        return $this->success(null, 'List deleted successfully');
    }

    /**
     * Obtener contactos de la lista
     */
    public function contacts(Request $request, ContactList $list): JsonResponse
    {
        $query = $list->contacts();

        // Filtros
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = '%' . $request->input('search') . '%';
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', $search)
                  ->orWhere('email', 'like', $search);
            });
        }

        // Paginación
        $perPage = min($request->input('per_page', 50), 200);
        $contacts = $query->paginate($perPage);

        return $this->paginated($contacts);
    }

    /**
     * Agregar contactos a la lista
     */
    public function addContacts(Request $request, ContactList $list): JsonResponse
    {
        $request->validate([
            'contact_ids' => 'required|array',
            'contact_ids.*' => 'string|exists:contacts,uuid',
        ]);

        $contactIds = Contact::whereIn('uuid', $request->input('contact_ids'))
            ->pluck('id')
            ->toArray();

        $added = $list->addContacts($contactIds, (string) auth()->id());

        return $this->success([
            'added_count' => $added,
            'list' => $list->fresh(),
        ], 'Contacts added to list');
    }

    /**
     * Remover contactos de la lista
     */
    public function removeContacts(Request $request, ContactList $list): JsonResponse
    {
        $request->validate([
            'contact_ids' => 'required|array',
            'contact_ids.*' => 'string|exists:contacts,uuid',
        ]);

        $contactIds = Contact::whereIn('uuid', $request->input('contact_ids'))
            ->pluck('id')
            ->toArray();

        $list->contacts()->detach($contactIds);
        $list->refreshCounts();

        return $this->success([
            'removed_count' => count($contactIds),
            'list' => $list->fresh(),
        ], 'Contacts removed from list');
    }

    /**
     * Vaciar lista
     */
    public function empty(ContactList $list): JsonResponse
    {
        $list->contacts()->detach();
        $list->refreshCounts();

        return $this->success($list->fresh(), 'List emptied successfully');
    }

    /**
     * Duplicar lista
     */
    public function duplicate(Request $request, ContactList $list): JsonResponse
    {
        $request->validate([
            'name' => 'nullable|string|max:255',
            'include_contacts' => 'boolean',
        ]);

        $newList = $list->replicate(['uuid', 'contacts_count', 'active_contacts_count']);
        $newList->name = $request->input('name', $list->name . ' (copia)');
        $newList->save();

        // Duplicar contactos si se solicita
        if ($request->boolean('include_contacts', false)) {
            $contactIds = $list->contacts()->pluck('contacts.id')->toArray();
            $newList->addContacts($contactIds);
        }

        return $this->created($newList, 'List duplicated successfully');
    }
}
