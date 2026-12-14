<?php

use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'handle'])->name('webhooks.whatsapp.handle');

// "Sync from Prudent" bookmark (runs on the Prudent Partner Desk page; authenticated by the firm's sync token).
Route::middleware('throttle:120,1')->group(function () {
    Route::post('/integrations/prudent/known', [\App\Http\Controllers\MfSyncController::class, 'known'])->name('integrations.prudent.known');
    Route::post('/integrations/prudent/push', [\App\Http\Controllers\MfSyncController::class, 'push'])->name('integrations.prudent.push');
});
