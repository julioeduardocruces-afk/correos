<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('import_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('campaign_id')->nullable()->constrained('campaigns')->onDelete('set null');
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');

            // Información del archivo
            $table->string('file_name', 500);
            $table->string('file_path', 500)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('file_hash', 64)->nullable();

            // Tipo de importación
            $table->enum('type', ['contacts', 'campaign_recipients', 'mixed'])->default('campaign_recipients');

            // Estado
            $table->enum('status', [
                'pending',
                'validating',
                'mapping',
                'processing',
                'completed',
                'completed_with_errors',
                'failed',
                'cancelled'
            ])->default('pending');

            // Mapeo de columnas
            $table->json('column_mapping')->nullable(); // { "EXCEL_COLUMN": "FIELD_NAME" }
            $table->json('detected_columns')->nullable(); // Columnas detectadas en el Excel
            $table->json('unmapped_columns')->nullable(); // Columnas que no pudieron mapearse
            $table->json('missing_required_columns')->nullable(); // Columnas requeridas faltantes

            // Estadísticas
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('successful_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->unsignedInteger('skipped_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);

            // Errores detallados
            $table->json('row_errors')->nullable(); // { row_number: error_message }

            // Opciones de importación
            $table->boolean('create_missing_fields')->default(false);
            $table->boolean('update_existing_contacts')->default(false);
            $table->boolean('skip_duplicates')->default(true);

            // Timestamps
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();

            $table->index('tenant_id');
            $table->index('campaign_id');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('import_logs');
    }
};
