<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CustomFieldDefinition;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * CustomFieldService
 *
 * Servicio para gestionar campos personalizados.
 */
class CustomFieldService
{
    /**
     * Crear un nuevo campo personalizado
     */
    public function create(array $data): CustomFieldDefinition
    {
        // Verificar que el nombre no exista
        $exists = CustomFieldDefinition::where('name', strtoupper($data['name']))->exists();
        if ($exists) {
            throw new \InvalidArgumentException("A field with name '{$data['name']}' already exists");
        }

        return CustomFieldDefinition::create([
            'tenant_id' => app('current_tenant_id'),
            'name' => strtoupper($data['name']),
            'label' => $data['label'] ?? ucfirst(strtolower(str_replace('_', ' ', $data['name']))),
            'type' => $data['type'] ?? 'text',
            'options' => $data['options'] ?? null,
            'required' => $data['required'] ?? false,
            'default_value' => $data['default_value'] ?? null,
            'min_length' => $data['min_length'] ?? null,
            'max_length' => $data['max_length'] ?? null,
            'validation_regex' => $data['validation_regex'] ?? null,
            'validation_message' => $data['validation_message'] ?? null,
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? $this->getNextSortOrder(),
            'is_active' => $data['is_active'] ?? true,
            'show_in_list' => $data['show_in_list'] ?? true,
            'is_system' => false,
        ]);
    }

    /**
     * Actualizar un campo personalizado
     */
    public function update(CustomFieldDefinition $field, array $data): CustomFieldDefinition
    {
        // Los campos del sistema no pueden modificarse completamente
        if ($field->is_system) {
            $allowedUpdates = ['label', 'description', 'sort_order', 'show_in_list'];
            $data = array_intersect_key($data, array_flip($allowedUpdates));
        }

        // Si se cambia el nombre, verificar que no exista otro
        if (isset($data['name']) && strtoupper($data['name']) !== $field->name) {
            $exists = CustomFieldDefinition::where('name', strtoupper($data['name']))
                ->where('id', '!=', $field->id)
                ->exists();

            if ($exists) {
                throw new \InvalidArgumentException("A field with name '{$data['name']}' already exists");
            }

            $data['name'] = strtoupper($data['name']);
        }

        $field->update($data);

        return $field->fresh();
    }

    /**
     * Eliminar un campo personalizado
     */
    public function delete(CustomFieldDefinition $field): bool
    {
        if (!$field->canBeDeleted()) {
            throw new \InvalidArgumentException('System fields cannot be deleted');
        }

        return $field->delete();
    }

    /**
     * Obtener el siguiente número de orden
     */
    protected function getNextSortOrder(): int
    {
        return (CustomFieldDefinition::max('sort_order') ?? 0) + 1;
    }

    /**
     * Reordenar campos
     */
    public function reorder(array $orderedIds): void
    {
        DB::transaction(function () use ($orderedIds) {
            foreach ($orderedIds as $index => $id) {
                CustomFieldDefinition::where('id', $id)->update(['sort_order' => $index]);
            }
        });
    }

    /**
     * Obtener todos los campos activos ordenados
     */
    public function getActiveFields(): Collection
    {
        return CustomFieldDefinition::active()->ordered()->get();
    }

    /**
     * Obtener campos requeridos
     */
    public function getRequiredFields(): Collection
    {
        return CustomFieldDefinition::active()->required()->ordered()->get();
    }

    /**
     * Validar un conjunto de datos contra las definiciones
     */
    public function validateData(array $data): array
    {
        $errors = [];
        $definitions = $this->getActiveFields();

        foreach ($definitions as $definition) {
            $value = $data[$definition->name] ?? null;
            $validation = $definition->validateValue($value);

            if (!$validation['valid']) {
                $errors[$definition->name] = $validation['message'];
            }
        }

        return $errors;
    }

    /**
     * Aplicar valores por defecto a un array de datos
     */
    public function applyDefaults(array $data): array
    {
        $definitions = $this->getActiveFields();

        foreach ($definitions as $definition) {
            if (!isset($data[$definition->name]) && $definition->default_value !== null) {
                $data[$definition->name] = $definition->default_value;
            }
        }

        return $data;
    }

    /**
     * Crear campos del sistema por defecto para un nuevo tenant
     */
    public function createSystemFields(int $tenantId): void
    {
        $systemFields = [
            [
                'name' => 'EMPRESA',
                'label' => 'Empresa',
                'type' => 'text',
                'required' => false,
                'description' => 'Nombre de la empresa',
            ],
            [
                'name' => 'RESPONSABLE',
                'label' => 'Responsable',
                'type' => 'text',
                'required' => false,
                'description' => 'Persona responsable',
            ],
            [
                'name' => 'CIUDAD',
                'label' => 'Ciudad',
                'type' => 'text',
                'required' => false,
                'description' => 'Ciudad del contacto',
            ],
            [
                'name' => 'TELEFONO',
                'label' => 'Teléfono',
                'type' => 'phone',
                'required' => false,
                'description' => 'Número de teléfono',
            ],
            [
                'name' => 'PERIODO',
                'label' => 'Periodo',
                'type' => 'text',
                'required' => false,
                'description' => 'Periodo o año fiscal',
            ],
        ];

        foreach ($systemFields as $index => $field) {
            CustomFieldDefinition::create(array_merge($field, [
                'tenant_id' => $tenantId,
                'sort_order' => $index,
                'is_active' => true,
                'show_in_list' => true,
                'is_system' => false, // Campos predeterminados pero eliminables
            ]));
        }
    }

    /**
     * Obtener placeholders para una plantilla
     */
    public function getPlaceholders(): array
    {
        $fields = $this->getActiveFields();
        $placeholders = [];

        // Campos estándar
        $placeholders['standard'] = [
            ['name' => 'NOMBRE', 'label' => 'Nombre del contacto', 'placeholder' => '{{NOMBRE}}'],
            ['name' => 'EMAIL', 'label' => 'Email del contacto', 'placeholder' => '{{EMAIL}}'],
            ['name' => 'NIT', 'label' => 'NIT/Documento', 'placeholder' => '{{NIT}}'],
        ];

        // Campos personalizados
        $placeholders['custom'] = $fields->map(function ($field) {
            return [
                'name' => $field->name,
                'label' => $field->label,
                'placeholder' => $field->getPlaceholder(),
                'type' => $field->type,
                'required' => $field->required,
            ];
        })->toArray();

        return $placeholders;
    }
}
