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
        Schema::create('email_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_recipient_id')->constrained('campaign_recipients')->onDelete('cascade');

            // Tipo de evento
            $table->enum('event_type', [
                'queued',
                'sent',
                'delivered',
                'opened',
                'clicked',
                'bounced',
                'complained',
                'unsubscribed',
                'failed',
                'deferred'
            ]);

            // Metadatos del evento
            $table->json('metadata')->nullable();

            // Para eventos de click
            $table->text('link_url')->nullable();

            // Información del cliente
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('device_type', 50)->nullable();
            $table->string('country', 2)->nullable();
            $table->string('city', 100)->nullable();

            // Para bounce/complaint
            $table->string('bounce_type', 50)->nullable(); // hard, soft, block
            $table->text('bounce_message')->nullable();

            $table->timestamp('occurred_at')->useCurrent();

            $table->index('campaign_recipient_id');
            $table->index('event_type');
            $table->index('occurred_at');
            $table->index(['campaign_recipient_id', 'event_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('email_events');
    }
};
