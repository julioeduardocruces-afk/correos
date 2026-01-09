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
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');

            // Datos básicos del contacto
            $table->string('name', 255);
            $table->string('email', 255);
            $table->string('nit', 50)->nullable(); // Identificador fiscal

            // Variables personalizadas (JSON con los campos definidos por el tenant)
            $table->json('custom_fields')->nullable();

            // Estado del contacto
            $table->enum('status', [
                'active',
                'bounced',
                'unsubscribed',
                'complained',
                'invalid'
            ])->default('active');

            // Metadatos de engagement
            $table->unsignedInteger('emails_sent')->default(0);
            $table->unsignedInteger('emails_opened')->default(0);
            $table->unsignedInteger('emails_clicked')->default(0);
            $table->unsignedInteger('emails_bounced')->default(0);
            $table->timestamp('last_email_sent_at')->nullable();
            $table->timestamp('last_email_opened_at')->nullable();

            // Fuente del contacto
            $table->enum('source', ['manual', 'import', 'api', 'form'])->default('manual');
            $table->string('source_detail', 255)->nullable();

            // Opt-in/Opt-out
            $table->timestamp('subscribed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->string('unsubscribe_reason', 500)->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'email']);
            $table->index('tenant_id');
            $table->index('status');
            $table->index('email');
            $table->index(['tenant_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
