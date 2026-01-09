<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\CustomFieldDefinition;
use App\Models\ImportLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * ExcelImportService
 *
 * Servicio para importar archivos Excel.
 * Maneja el mapeo de columnas y la validación de datos.
 */
class ExcelImportService
{
    /**
     * Campos estándar que siempre se reconocen
     */
    protected const STANDARD_FIELDS = [
        'EMAIL' => ['email', 'correo', 'e-mail', 'mail', 'correo_electronico'],
        'NOMBRE' => ['nombre', 'name', 'nombres', 'full_name', 'nombre_completo'],
        'NIT' => ['nit', 'documento', 'cedula', 'cc', 'identificacion', 'rut'],
        'CC' => ['cc', 'copia', 'copy', 'cc_emails'],
        'BCC' => ['bcc', 'copia_oculta', 'blind_copy', 'bcc_emails', 'cco'],
    ];

    /**
     * Analizar un archivo Excel y retornar información de mapeo
     */
    public function analyzeFile(UploadedFile $file): array
    {
        $this->validateFileType($file);

        $spreadsheet = IOFactory::load($file->getRealPath());
        $worksheet = $spreadsheet->getActiveSheet();
        $headers = $this->extractHeaders($worksheet);

        // Obtener campos personalizados del tenant
        $customFields = CustomFieldDefinition::active()
            ->ordered()
            ->get()
            ->keyBy('name')
            ->toArray();

        // Mapeo automático
        $mapping = $this->autoMapColumns($headers, $customFields);

        // Detectar columnas sin mapear
        $unmapped = $this->getUnmappedColumns($headers, $mapping);

        // Detectar campos requeridos faltantes
        $missingRequired = $this->getMissingRequiredFields($mapping, $customFields);

        // Contar filas
        $totalRows = $worksheet->getHighestRow() - 1; // Menos el header

        return [
            'headers' => $headers,
            'mapping' => $mapping,
            'unmapped_columns' => $unmapped,
            'missing_required' => $missingRequired,
            'total_rows' => $totalRows,
            'custom_fields' => $customFields,
            'can_import' => empty($missingRequired) && isset($mapping['EMAIL']),
        ];
    }

    /**
     * Validar tipo de archivo
     */
    protected function validateFileType(UploadedFile $file): void
    {
        $allowedMimes = [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // xlsx
            'application/vnd.ms-excel', // xls
            'text/csv',
            'application/csv',
        ];

        $allowedExtensions = ['xlsx', 'xls', 'csv'];

        if (!in_array($file->getMimeType(), $allowedMimes) &&
            !in_array(strtolower($file->getClientOriginalExtension()), $allowedExtensions)) {
            throw new \InvalidArgumentException('Invalid file type. Allowed: xlsx, xls, csv');
        }

        // Validar tamaño máximo (10MB)
        if ($file->getSize() > 10 * 1024 * 1024) {
            throw new \InvalidArgumentException('File size exceeds maximum allowed (10MB)');
        }
    }

    /**
     * Extraer headers del worksheet
     */
    protected function extractHeaders($worksheet): array
    {
        $headers = [];
        $highestColumn = $worksheet->getHighestColumn();
        $highestColumnIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn);

        for ($col = 1; $col <= $highestColumnIndex; $col++) {
            $value = $worksheet->getCellByColumnAndRow($col, 1)->getValue();
            if ($value !== null && $value !== '') {
                $headers[$col] = $this->normalizeHeaderName((string) $value);
            }
        }

        return $headers;
    }

    /**
     * Normalizar nombre de header
     */
    protected function normalizeHeaderName(string $name): string
    {
        // Remover caracteres especiales, convertir a mayúsculas
        $name = trim($name);
        $name = preg_replace('/[^a-zA-Z0-9_]/', '_', $name);
        $name = strtoupper($name);
        $name = preg_replace('/_+/', '_', $name);
        return trim($name, '_');
    }

    /**
     * Mapear columnas automáticamente
     */
    protected function autoMapColumns(array $headers, array $customFields): array
    {
        $mapping = [];

        foreach ($headers as $colIndex => $headerName) {
            $mappedField = $this->findMapping($headerName, $customFields);
            if ($mappedField) {
                $mapping[$mappedField] = $colIndex;
            }
        }

        return $mapping;
    }

    /**
     * Encontrar el mapeo para un header
     */
    protected function findMapping(string $headerName, array $customFields): ?string
    {
        $headerLower = strtolower($headerName);

        // Primero buscar en campos estándar
        foreach (self::STANDARD_FIELDS as $field => $aliases) {
            if ($headerName === $field || in_array($headerLower, $aliases)) {
                return $field;
            }
        }

        // Luego buscar en campos personalizados
        foreach ($customFields as $name => $definition) {
            if ($headerName === $name || strtolower($definition['label'] ?? '') === $headerLower) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Obtener columnas sin mapear
     */
    protected function getUnmappedColumns(array $headers, array $mapping): array
    {
        $mappedIndices = array_values($mapping);
        $unmapped = [];

        foreach ($headers as $colIndex => $headerName) {
            if (!in_array($colIndex, $mappedIndices)) {
                $unmapped[$colIndex] = $headerName;
            }
        }

        return $unmapped;
    }

    /**
     * Obtener campos requeridos faltantes
     */
    protected function getMissingRequiredFields(array $mapping, array $customFields): array
    {
        $missing = [];

        // EMAIL siempre es requerido
        if (!isset($mapping['EMAIL'])) {
            $missing[] = 'EMAIL';
        }

        // Verificar campos personalizados requeridos
        foreach ($customFields as $name => $definition) {
            if (($definition['required'] ?? false) && !isset($mapping[$name])) {
                $missing[] = $name;
            }
        }

        return $missing;
    }

    /**
     * Importar archivo para una campaña
     */
    public function importForCampaign(
        UploadedFile $file,
        Campaign $campaign,
        array $columnMapping,
        array $options = []
    ): ImportLog {
        // Crear log de importación
        $importLog = ImportLog::create([
            'tenant_id' => $campaign->tenant_id,
            'campaign_id' => $campaign->id,
            'user_id' => auth()->id(),
            'file_name' => $file->getClientOriginalName(),
            'file_size' => $file->getSize(),
            'file_hash' => hash_file('sha256', $file->getRealPath()),
            'type' => ImportLog::TYPE_CAMPAIGN_RECIPIENTS,
            'column_mapping' => $columnMapping,
            'create_missing_fields' => $options['create_missing_fields'] ?? false,
            'skip_duplicates' => $options['skip_duplicates'] ?? true,
        ]);

        $importLog->startValidation();

        try {
            $spreadsheet = IOFactory::load($file->getRealPath());
            $worksheet = $spreadsheet->getActiveSheet();

            $totalRows = $worksheet->getHighestRow() - 1;
            $importLog->update(['total_rows' => $totalRows]);

            $importLog->startProcessing();

            // Procesar fila por fila
            $this->processRows($worksheet, $columnMapping, $campaign, $importLog, $options);

            $importLog->markAsCompleted();

            // Actualizar estadísticas de la campaña
            $campaign->update([
                'total_recipients' => $campaign->recipients()->count(),
            ]);

        } catch (\Exception $e) {
            Log::error('Excel import failed', [
                'import_log_id' => $importLog->id,
                'error' => $e->getMessage(),
            ]);

            $importLog->markAsFailed($e->getMessage());
            throw $e;
        }

        return $importLog;
    }

    /**
     * Procesar filas del Excel
     */
    protected function processRows(
        $worksheet,
        array $columnMapping,
        Campaign $campaign,
        ImportLog $importLog,
        array $options
    ): void {
        $highestRow = $worksheet->getHighestRow();

        // Obtener campos personalizados para validación
        $customFields = CustomFieldDefinition::active()
            ->get()
            ->keyBy('name');

        $processedEmails = [];

        for ($row = 2; $row <= $highestRow; $row++) {
            try {
                $rowData = $this->extractRowData($worksheet, $row, $columnMapping);

                // Validar fila
                $validation = $this->validateRowData($rowData, $customFields);

                if (!$validation['valid']) {
                    $importLog->addRowError($row, implode('; ', $validation['errors']));
                    $importLog->incrementProcessed(false);
                    continue;
                }

                // Verificar duplicado
                $email = strtolower($rowData['EMAIL']);
                if (in_array($email, $processedEmails)) {
                    if ($options['skip_duplicates'] ?? true) {
                        $importLog->incrementProcessed(true, true);
                        continue;
                    }
                }
                $processedEmails[] = $email;

                // Crear recipient
                $this->createRecipient($campaign, $rowData, $row, $options);

                $importLog->incrementProcessed(true);

            } catch (\Exception $e) {
                $importLog->addRowError($row, $e->getMessage());
                $importLog->incrementProcessed(false);
            }
        }
    }

    /**
     * Extraer datos de una fila
     */
    protected function extractRowData($worksheet, int $row, array $columnMapping): array
    {
        $data = [];

        foreach ($columnMapping as $fieldName => $colIndex) {
            $value = $worksheet->getCellByColumnAndRow($colIndex, $row)->getValue();
            $data[$fieldName] = $this->sanitizeValue($value);
        }

        return $data;
    }

    /**
     * Sanitizar valor de celda
     */
    protected function sanitizeValue($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (string) $value;
        $value = trim($value);

        // Remover caracteres de control
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);

        return $value === '' ? null : $value;
    }

    /**
     * Validar datos de una fila
     */
    protected function validateRowData(array $rowData, $customFields): array
    {
        $errors = [];

        // Validar email
        if (empty($rowData['EMAIL'])) {
            $errors[] = 'Email is required';
        } elseif (!filter_var($rowData['EMAIL'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email format';
        }

        // Validar campos personalizados
        foreach ($customFields as $name => $definition) {
            $value = $rowData[$name] ?? null;
            $validation = $definition->validateValue($value);

            if (!$validation['valid']) {
                $errors[] = $validation['message'];
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
        ];
    }

    /**
     * Crear un recipient desde los datos de la fila
     */
    protected function createRecipient(
        Campaign $campaign,
        array $rowData,
        int $rowNumber,
        array $options
    ): CampaignRecipient {
        // Separar campos estándar y variables personalizadas
        $standardFields = ['EMAIL', 'NOMBRE', 'NIT', 'CC', 'BCC'];
        $variablesFila = array_filter(
            $rowData,
            fn($key) => !in_array($key, $standardFields),
            ARRAY_FILTER_USE_KEY
        );

        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'to_email' => strtolower($rowData['EMAIL']),
            'name' => $rowData['NOMBRE'] ?? null,
            'nit' => $rowData['NIT'] ?? null,
            'cc_emails' => $rowData['CC'] ?? null,
            'bcc_emails' => $rowData['BCC'] ?? null,
            'variables_fila' => $variablesFila,
            'status' => CampaignRecipient::STATUS_PENDING,
            'excel_row_number' => $rowNumber,
        ]);

        // Opcionalmente crear contacto
        if ($options['save_contacts'] ?? false) {
            $this->createOrUpdateContact($campaign->tenant_id, $rowData, $variablesFila);
        }

        return $recipient;
    }

    /**
     * Crear o actualizar contacto desde datos del Excel
     */
    protected function createOrUpdateContact(
        int $tenantId,
        array $rowData,
        array $customFields
    ): Contact {
        return Contact::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'email' => strtolower($rowData['EMAIL']),
            ],
            [
                'name' => $rowData['NOMBRE'] ?? null,
                'nit' => $rowData['NIT'] ?? null,
                'custom_fields' => $customFields,
                'source' => Contact::SOURCE_IMPORT,
            ]
        );
    }

    /**
     * Crear un nuevo campo personalizado
     */
    public function createCustomField(string $name, string $type = 'text'): CustomFieldDefinition
    {
        return CustomFieldDefinition::create([
            'tenant_id' => app('current_tenant_id'),
            'name' => strtoupper($name),
            'label' => ucfirst(strtolower(str_replace('_', ' ', $name))),
            'type' => $type,
            'required' => false,
            'is_active' => true,
        ]);
    }
}
