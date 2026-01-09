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
        Schema::create('templates', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');

            $table->string('name', 255);
            $table->text('description')->nullable();

            // Contenido de la plantilla
            $table->text('subject_template'); // Asunto con variables {{VARIABLE}}
            $table->longText('body_html'); // Cuerpo HTML con variables
            $table->longText('body_text')->nullable(); // Cuerpo texto plano (fallback)

            // Categorización
            $table->string('category', 100)->nullable();
            $table->json('tags')->nullable();

            // Metadatos
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('usage_count')->default(0);

            // Variables detectadas (cache para UI)
            $table->json('detected_variables')->nullable();

            // Preview
            $table->text('preview_text')->nullable();
            $table->string('thumbnail_path', 500)->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('tenant_id');
            $table->index('is_active');
            $table->index('category');
            $table->index(['tenant_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('templates');
    }
};
