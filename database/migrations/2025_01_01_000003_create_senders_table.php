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
        Schema::create('senders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->onDelete('cascade');
            $table->string('name', 255);
            $table->string('email', 255);
            $table->string('reply_to', 255)->nullable();

            // Tipo de autenticación
            $table->enum('auth_type', ['smtp', 'oauth2'])->default('smtp');

            // Configuración SMTP (encriptada)
            $table->text('smtp_host')->nullable();
            $table->text('smtp_port')->nullable();
            $table->text('smtp_username')->nullable();
            $table->text('smtp_password')->nullable();
            $table->text('smtp_encryption')->nullable(); // tls, ssl, null

            // Configuración OAuth2 (encriptada)
            $table->text('oauth_provider')->nullable(); // google, microsoft
            $table->text('oauth_client_id')->nullable();
            $table->text('oauth_client_secret')->nullable();
            $table->text('oauth_access_token')->nullable();
            $table->text('oauth_refresh_token')->nullable();
            $table->timestamp('oauth_token_expires_at')->nullable();

            // Límites de envío
            $table->unsignedInteger('daily_limit')->default(500);
            $table->unsignedInteger('rate_limit_per_minute')->default(30);
            $table->unsignedInteger('sent_today')->default(0);
            $table->timestamp('last_reset_sent_today_at')->nullable();

            // Estado y verificación
            $table->enum('status', ['active', 'inactive', 'pending_verification', 'failed'])->default('pending_verification');
            $table->boolean('is_verified')->default(false);
            $table->timestamp('last_verified_at')->nullable();
            $table->text('last_error')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'email']);
            $table->index('tenant_id');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('senders');
    }
};
