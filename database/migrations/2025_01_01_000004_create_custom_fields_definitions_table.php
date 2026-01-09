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
        Schema::create('custom_fields_definitions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');

            // Definición del campo
            $table->string('name', 100); // Nombre interno (EMPRESA, RESPONSABLE, etc.)
            $table->string('label', 255); // Etiqueta para mostrar al usuario
            $table->enum('type', [
                'text',
                'number',
                'email',
                'phone',
                'date',
                'datetime',
                'url',
                'textarea',
                'select',
                'boolean'
            ])->default('text');

            // Opciones para tipo select (JSON array)
            $table->json('options')->nullable();

            // Validaciones
            $table->boolean('required')->default(false);
            $table->text('default_value')->nullable();
            $table->unsignedInteger('min_length')->nullable();
            $table->unsignedInteger('max_length')->nullable();
            $table->string('validation_regex', 500)->nullable();
            $table->string('validation_message', 500)->nullable();

            // Metadatos
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('show_in_list')->default(true);
            $table->boolean('is_system')->default(false); // Campos del sistema no se pueden eliminar

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'name']);
            $table->index('tenant_id');
            $table->index('is_active');
            $table->index('sort_order');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custom_fields_definitions');
    }
};
