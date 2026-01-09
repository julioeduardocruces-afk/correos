<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomFieldController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\ListController;
use App\Http\Controllers\Api\TemplateController;
use App\Http\Controllers\Api\CampaignController;
use App\Http\Controllers\Api\SenderController;
use App\Http\Controllers\Api\HistoryController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Rutas de la API para el sistema de correos masivos multi-tenant.
|
*/

// ==================== RUTAS PÚBLICAS ====================

Route::prefix('v1')->group(function () {

    // Autenticación
    Route::prefix('auth')->group(function () {
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
    });

    // Health check
    Route::get('health', function () {
        return response()->json([
            'status' => 'ok',
            'timestamp' => now()->toIso8601String(),
        ]);
    });

});

// ==================== RUTAS PROTEGIDAS ====================

Route::prefix('v1')->middleware(['auth:sanctum', 'tenant', 'tenant.access'])->group(function () {

    // -------------------- AUTH --------------------
    Route::prefix('auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::put('profile', [AuthController::class, 'updateProfile']);
        Route::post('change-password', [AuthController::class, 'changePassword']);
        Route::post('refresh', [AuthController::class, 'refresh']);
    });

    // -------------------- CUSTOM FIELDS --------------------
    Route::prefix('custom-fields')->group(function () {
        Route::get('/', [CustomFieldController::class, 'index']);
        Route::post('/', [CustomFieldController::class, 'store']);
        Route::get('{customField}', [CustomFieldController::class, 'show']);
        Route::put('{customField}', [CustomFieldController::class, 'update']);
        Route::delete('{customField}', [CustomFieldController::class, 'destroy']);
        Route::post('reorder', [CustomFieldController::class, 'reorder']);
    });

    // -------------------- CONTACTS --------------------
    Route::prefix('contacts')->group(function () {
        Route::get('/', [ContactController::class, 'index']);
        Route::post('/', [ContactController::class, 'store']);
        Route::get('export', [ContactController::class, 'export']);
        Route::delete('bulk', [ContactController::class, 'bulkDelete']);
        Route::get('{contact}', [ContactController::class, 'show']);
        Route::put('{contact}', [ContactController::class, 'update']);
        Route::delete('{contact}', [ContactController::class, 'destroy']);
        Route::post('{contact}/unsubscribe', [ContactController::class, 'unsubscribe']);
        Route::post('{contact}/reactivate', [ContactController::class, 'reactivate']);
        Route::post('{contact}/lists/add', [ContactController::class, 'addToLists']);
        Route::post('{contact}/lists/remove', [ContactController::class, 'removeFromLists']);
    });

    // -------------------- LISTS --------------------
    Route::prefix('lists')->group(function () {
        Route::get('/', [ListController::class, 'index']);
        Route::post('/', [ListController::class, 'store']);
        Route::get('{list}', [ListController::class, 'show']);
        Route::put('{list}', [ListController::class, 'update']);
        Route::delete('{list}', [ListController::class, 'destroy']);
        Route::get('{list}/contacts', [ListController::class, 'contacts']);
        Route::post('{list}/contacts/add', [ListController::class, 'addContacts']);
        Route::post('{list}/contacts/remove', [ListController::class, 'removeContacts']);
        Route::post('{list}/empty', [ListController::class, 'empty']);
        Route::post('{list}/duplicate', [ListController::class, 'duplicate']);
    });

    // -------------------- TEMPLATES --------------------
    Route::prefix('templates')->group(function () {
        Route::get('/', [TemplateController::class, 'index']);
        Route::post('/', [TemplateController::class, 'store']);
        Route::get('categories', [TemplateController::class, 'categories']);
        Route::get('{template}', [TemplateController::class, 'show']);
        Route::put('{template}', [TemplateController::class, 'update']);
        Route::delete('{template}', [TemplateController::class, 'destroy']);
        Route::post('{template}/duplicate', [TemplateController::class, 'duplicate']);
        Route::post('{template}/preview', [TemplateController::class, 'preview']);
        Route::get('{template}/variables', [TemplateController::class, 'detectVariables']);
        Route::post('{template}/set-default', [TemplateController::class, 'setDefault']);
    });

    // -------------------- SENDERS --------------------
    Route::prefix('senders')->group(function () {
        Route::get('/', [SenderController::class, 'index']);
        Route::post('/', [SenderController::class, 'store']);
        Route::get('{sender}', [SenderController::class, 'show']);
        Route::put('{sender}', [SenderController::class, 'update']);
        Route::delete('{sender}', [SenderController::class, 'destroy']);
        Route::post('{sender}/verify', [SenderController::class, 'verify']);
        Route::post('{sender}/reset-counter', [SenderController::class, 'resetDailyCounter']);
        Route::put('{sender}/limits', [SenderController::class, 'updateLimits']);
        Route::post('{sender}/test', [SenderController::class, 'sendTest']);
    });

    // -------------------- CAMPAIGNS --------------------
    Route::prefix('campaigns')->group(function () {
        Route::get('/', [CampaignController::class, 'index']);
        Route::post('/', [CampaignController::class, 'store']);
        Route::get('{campaign}', [CampaignController::class, 'show']);
        Route::put('{campaign}', [CampaignController::class, 'update']);
        Route::delete('{campaign}', [CampaignController::class, 'destroy']);

        // Excel
        Route::post('{campaign}/upload-excel', [CampaignController::class, 'uploadExcel']);
        Route::post('{campaign}/process-excel', [CampaignController::class, 'processExcel']);

        // Acciones de campaña
        Route::post('{campaign}/validate', [CampaignController::class, 'validate']);
        Route::post('{campaign}/prepare', [CampaignController::class, 'prepare']);
        Route::post('{campaign}/schedule', [CampaignController::class, 'schedule']);
        Route::post('{campaign}/send', [CampaignController::class, 'send']);
        Route::post('{campaign}/pause', [CampaignController::class, 'pause']);
        Route::post('{campaign}/resume', [CampaignController::class, 'resume']);
        Route::post('{campaign}/cancel', [CampaignController::class, 'cancel']);
        Route::post('{campaign}/duplicate', [CampaignController::class, 'duplicate']);

        // Estadísticas y recipients
        Route::get('{campaign}/stats', [CampaignController::class, 'stats']);
        Route::get('{campaign}/recipients', [CampaignController::class, 'recipients']);
    });

    // -------------------- HISTORY --------------------
    Route::prefix('history')->group(function () {
        Route::get('/', [HistoryController::class, 'index']);
        Route::get('summary', [HistoryController::class, 'summary']);
        Route::get('error-codes', [HistoryController::class, 'errorCodes']);
        Route::get('export', [HistoryController::class, 'export']);
        Route::get('{recipient}', [HistoryController::class, 'show']);
        Route::post('{recipient}/retry', [HistoryController::class, 'retry']);
        Route::post('bulk-retry', [HistoryController::class, 'bulkRetry']);
    });

});
