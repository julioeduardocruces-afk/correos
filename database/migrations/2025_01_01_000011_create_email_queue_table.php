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
        Schema::create('email_queue', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('campaign_recipient_id')->constrained('campaign_recipients')->onDelete('cascade');
            $table->foreignId('sender_id')->constrained('senders')->onDelete('cascade');

            // Prioridad de envío (menor número = mayor prioridad)
            $table->unsignedTinyInteger('priority')->default(5);

            // Programación
            $table->timestamp('scheduled_at')->useCurrent();
            $table->timestamp('available_at')->useCurrent(); // Cuándo estará disponible para procesar

            // Estado del item en cola
            $table->enum('status', [
                'pending',
                'reserved',
                'processing',
                'done',
                'failed',
                'cancelled'
            ])->default('pending');

            // Intentos
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(3);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();

            // Para evitar procesamiento duplicado
            $table->string('reserved_by', 100)->nullable(); // ID del worker que lo reservó
            $table->timestamp('reserved_at')->nullable();

            // Resultado
            $table->text('result_message')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();

            $table->index('status');
            $table->index('scheduled_at');
            $table->index('available_at');
            $table->index('priority');
            $table->index(['status', 'available_at', 'priority']);
            $table->index(['sender_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('email_queue');
    }
};
