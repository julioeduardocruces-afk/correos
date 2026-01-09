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
        Schema::create('campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('campaign_id')->constrained('campaigns')->onDelete('cascade');
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->onDelete('set null');

            // Datos del destinatario
            $table->string('to_email', 255);
            $table->string('name', 255)->nullable();
            $table->string('nit', 50)->nullable();

            // Correos CC y BCC (pueden ser múltiples separados por coma)
            $table->text('cc_emails')->nullable();
            $table->text('bcc_emails')->nullable();

            // Variables de la fila (JSON con todas las variables del Excel o contacto)
            $table->json('variables_fila')->nullable();

            // Contenido renderizado (se guarda para historial)
            $table->text('rendered_subject')->nullable();
            $table->longText('rendered_body_html')->nullable();
            $table->longText('rendered_body_text')->nullable();

            // Estado del envío
            $table->enum('status', [
                'pending',
                'queued',
                'sending',
                'sent',
                'delivered',
                'failed',
                'bounced',
                'invalid_recipient',
                'rate_limited',
                'cancelled',
                'skipped'
            ])->default('pending');

            // Información de errores
            $table->string('error_code', 50)->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(3);

            // Timestamps de tracking
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('bounced_at')->nullable();
            $table->timestamp('failed_at')->nullable();

            // Tracking adicional
            $table->unsignedInteger('open_count')->default(0);
            $table->unsignedInteger('click_count')->default(0);
            $table->json('clicked_links')->nullable();

            // Metadatos del proveedor
            $table->string('message_id', 255)->nullable(); // ID del mensaje del proveedor SMTP
            $table->string('provider_response', 500)->nullable();

            // Número de fila en Excel (para referencia)
            $table->unsignedInteger('excel_row_number')->nullable();

            $table->timestamps();

            $table->index('campaign_id');
            $table->index('contact_id');
            $table->index('status');
            $table->index('to_email');
            $table->index(['campaign_id', 'status']);
            $table->index('sent_at');
            $table->index('message_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('campaign_recipients');
    }
};
