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

// WhatsApp bot (GREEN-API webhook; the secret in the address identifies the firm).
Route::middleware('throttle:240,1')->post('/integrations/greenapi/{secret}', [\App\Http\Controllers\WaBotWebhookController::class, 'handle'])
    ->where('secret', '[A-Za-z0-9]{30,80}')->name('integrations.greenapi.webhook');
