<?php

use App\Http\Controllers\LicController;
use Illuminate\Support\Facades\Route;

// LIC agency: commission bills, policyholder master, instalments, premium reminders.
Route::middleware(['role:partner,manager,ceo', 'module:lic'])->prefix('lic')->name('lic.')->group(function () {
    Route::get('/', [LicController::class, 'index'])->name('index');
    Route::get('policyholders', [LicController::class, 'holders'])->name('holders');
    Route::post('policyholders/import', [LicController::class, 'importHolders'])->name('holders.import');
    Route::get('policyholders/create', [LicController::class, 'createHolder'])->name('holders.create');
    Route::post('policyholders', [LicController::class, 'storeHolder'])->name('holders.store');
    Route::get('policyholders/{holder}', [LicController::class, 'showHolder'])->name('holders.show');
    Route::get('policyholders/{holder}/edit', [LicController::class, 'editHolder'])->name('holders.edit');
    Route::put('policyholders/{holder}', [LicController::class, 'updateHolder'])->name('holders.update');
    Route::delete('policyholders/{holder}', [LicController::class, 'destroyHolder'])->name('holders.destroy');
    Route::get('policies/{policy}/edit', [LicController::class, 'editPolicy'])->name('policies.edit');
    Route::put('policies/{policy}', [LicController::class, 'updatePolicy'])->name('policies.update');
    Route::get('reports', [LicController::class, 'reports'])->name('reports');
    Route::get('controls', [LicController::class, 'controls'])->name('controls');
    Route::post('client-paid', [LicController::class, 'clientPaid'])->name('client-paid');
    Route::delete('client-paid/{payment}', [LicController::class, 'clientPaidUndo'])->name('client-paid.undo');
    Route::post('policyholders/{holder}/merge', [LicController::class, 'mergeHolder'])->name('holders.merge');
    Route::post('merges/{merge}/undo', [LicController::class, 'undoMerge'])->name('merges.undo');
    Route::get('reminders', [LicController::class, 'reminders'])->name('reminders');
    Route::post('reminders/sent', [LicController::class, 'markReminder'])->name('reminders.sent');
    Route::post('reminders/digest', [LicController::class, 'sendDigest'])->name('reminders.digest');
    Route::get('settings', [LicController::class, 'settings'])->name('settings');
    Route::post('settings', [LicController::class, 'saveSettings'])->name('settings.save');
    Route::post('sync', [LicController::class, 'syncGmail'])->name('sync');
    Route::post('upload', [LicController::class, 'upload'])->name('upload');
    Route::post('rebuild', [LicController::class, 'rebuild'])->name('rebuild');
});
