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
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->foreignId('template_id')->nullable()->constrained('templates')->onDelete('set null');
            $table->foreignId('sender_id')->nullable()->constrained('senders')->onDelete('set null');
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');

            $table->string('name', 255);
            $table->text('description')->nullable();

            // Tipo de campaña
            $table->enum('type', ['excel', 'internal_contacts', 'mixed'])->default('internal_contacts');

            // Variables globales de la campaña (aplicables a todos los destinatarios)
            $table->json('variables_globales')->nullable();

            // Archivo Excel original (si aplica)
            $table->string('file_original_name', 500)->nullable();
            $table->string('file_path', 500)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('file_hash', 64)->nullable(); // SHA256 para detectar duplicados

            // Programación
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            // Estado de la campaña
            $table->enum('status', [
                'draft',
                'validating',
                'ready',
                'scheduled',
                'sending',
                'paused',
                'finished',
                'cancelled',
                'failed'
            ])->default('draft');

            // Estadísticas
            $table->unsignedInteger('total_recipients')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedInteger('bounced_count')->default(0);
            $table->unsignedInteger('opened_count')->default(0);
            $table->unsignedInteger('clicked_count')->default(0);
            $table->unsignedInteger('unsubscribed_count')->default(0);

            // Configuración de envío
            $table->boolean('track_opens')->default(true);
            $table->boolean('track_clicks')->default(true);
            $table->boolean('save_contacts_from_excel')->default(false);

            // Listas de contactos asociadas (para type = internal_contacts)
            $table->json('list_ids')->nullable();

            // Errores y logs
            $table->text('last_error')->nullable();
            $table->json('processing_log')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('tenant_id');
            $table->index('status');
            $table->index('scheduled_at');
            $table->index(['tenant_id', 'status']);
            $table->index(['status', 'scheduled_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
