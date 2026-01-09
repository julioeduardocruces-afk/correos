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
        Schema::create('lists', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');

            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->enum('type', ['static', 'dynamic'])->default('static');

            // Para listas dinámicas: filtros en JSON
            $table->json('filters')->nullable();

            // Estadísticas
            $table->unsignedInteger('contacts_count')->default(0);
            $table->unsignedInteger('active_contacts_count')->default(0);

            $table->boolean('is_active')->default(true);
            $table->string('color', 20)->nullable(); // Para UI

            $table->timestamps();
            $table->softDeletes();

            $table->index('tenant_id');
            $table->index('is_active');
            $table->index(['tenant_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lists');
    }
};
