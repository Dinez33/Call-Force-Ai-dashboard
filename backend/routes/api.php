<?php

use App\Http\Controllers\Api\AgentController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CampaignController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\PackageController;
use App\Http\Controllers\Api\PaymentController;
use Illuminate\Support\Facades\Route;

// Public Auth & Stripe Webhook
Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/verify-2fa', [AuthController::class, 'verifyTwoFactor']);
});

Route::post('/webhooks/stripe', [PaymentController::class, 'stripeWebhook']);

// Protected Staff API
Route::middleware('auth:sanctum')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/2fa/setup', [AuthController::class, 'setupTwoFactor']);
        Route::post('/2fa/confirm', [AuthController::class, 'confirmTwoFactor']);
        Route::post('/2fa/disable', [AuthController::class, 'disableTwoFactor']);
    });

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view');

    // Organizations
    Route::prefix('organizations')->group(function () {
        Route::get('/', [OrganizationController::class, 'index'])->middleware('permission:organizations.view');
        Route::get('/export', [OrganizationController::class, 'export'])->middleware('permission:organizations.export');
        Route::post('/', [OrganizationController::class, 'store'])->middleware('permission:organizations.create');
        Route::post('/bulk', [OrganizationController::class, 'bulk'])->middleware('permission:organizations.bulk');
        Route::get('/{id}', [OrganizationController::class, 'show'])->middleware('permission:organizations.view');
        Route::put('/{id}', [OrganizationController::class, 'update'])->middleware('permission:organizations.update');
        Route::patch('/{id}/toggle-status', [OrganizationController::class, 'toggleStatus'])->middleware('permission:organizations.toggle_status');
        Route::delete('/{id}', [OrganizationController::class, 'destroy'])->middleware('permission:organizations.delete');
        Route::post('/{id}/restore', [OrganizationController::class, 'restore'])->middleware('permission:organizations.delete');
    });

    // AI Agents
    Route::prefix('agents')->group(function () {
        Route::get('/', [AgentController::class, 'index'])->middleware('permission:agents.view');
        Route::post('/', [AgentController::class, 'store'])->middleware('permission:agents.manage');
        Route::get('/{id}', [AgentController::class, 'show'])->middleware('permission:agents.view');
        Route::put('/{id}', [AgentController::class, 'update'])->middleware('permission:agents.manage');
        Route::delete('/{id}', [AgentController::class, 'destroy'])->middleware('permission:agents.manage');
    });

    // Credit Packages
    Route::prefix('packages')->group(function () {
        Route::get('/', [PackageController::class, 'index'])->middleware('permission:packages.view');
        Route::post('/', [PackageController::class, 'store'])->middleware('permission:packages.manage');
        Route::put('/{id}', [PackageController::class, 'update'])->middleware('permission:packages.manage');
        Route::delete('/{id}', [PackageController::class, 'destroy'])->middleware('permission:packages.manage');
    });

    // Payments & Gateway Keys
    Route::prefix('payments')->group(function () {
        Route::get('/purchases', [PaymentController::class, 'purchases'])->middleware('permission:payments.view');
        Route::post('/checkout', [PaymentController::class, 'checkout'])->middleware('permission:payments.checkout');
        Route::post('/purchases/{purchaseId}/simulate-webhook', [PaymentController::class, 'simulateWebhook'])->middleware('permission:payments.checkout');
        Route::get('/gateway-config', [PaymentController::class, 'gatewayConfig'])->middleware('permission:payments.view');
        Route::put('/gateway-config', [PaymentController::class, 'updateGatewayConfig'])->middleware('permission:payments.manage_keys');
    });

    // Finance
    Route::prefix('finance')->group(function () {
        Route::get('/ledger', [FinanceController::class, 'ledger'])->middleware('permission:finance.view');
        Route::get('/ledger/export', [FinanceController::class, 'exportLedger'])->middleware('permission:finance.export');
        Route::get('/organizations', [FinanceController::class, 'organizationTotals'])->middleware('permission:finance.view');
        Route::post('/monthly-report', [FinanceController::class, 'sendMonthlyReport'])->middleware('permission:finance.send_report');
    });

    // Outbound Campaigns
    Route::prefix('campaigns')->group(function () {
        Route::get('/', [CampaignController::class, 'index'])->middleware('permission:campaigns.view');
        Route::post('/validate-contacts', [CampaignController::class, 'validateContacts'])->middleware('permission:campaigns.create');
        Route::post('/', [CampaignController::class, 'store'])->middleware('permission:campaigns.create');
        Route::get('/{id}', [CampaignController::class, 'show'])->middleware('permission:campaigns.view');
        Route::post('/{id}/pause', [CampaignController::class, 'pause'])->middleware('permission:campaigns.control');
        Route::post('/{id}/resume', [CampaignController::class, 'resume'])->middleware('permission:campaigns.control');
        Route::post('/{id}/stop', [CampaignController::class, 'stop'])->middleware('permission:campaigns.control');
        Route::get('/{id}/export', [CampaignController::class, 'export'])->middleware('permission:campaigns.export');
    });

    // Audit Logs
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit_logs.view');
});
