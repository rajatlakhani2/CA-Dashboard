<?php

use App\Http\Controllers\MfController;
use Illuminate\Support\Facades\Route;

// Mutual fund commission (Prudent Partner Desk deal slips): clients, reports, controls.
Route::middleware(['role:partner,manager,ceo', 'module:mf'])->prefix('mf')->name('mf.')->group(function () {
    Route::get('/', [MfController::class, 'index'])->name('index');
    Route::get('clients', [MfController::class, 'clients'])->name('clients');
    Route::get('clients/{client}', [MfController::class, 'showClient'])->name('clients.show');
    Route::put('clients/{client}', [MfController::class, 'updateClient'])->name('clients.update');
    Route::post('clients/{client}/merge', [MfController::class, 'mergeClient'])->name('clients.merge');
    Route::post('merges/{merge}/undo', [MfController::class, 'undoMerge'])->name('merges.undo');
    Route::get('reports', [MfController::class, 'reports'])->name('reports');
    Route::get('register', [MfController::class, 'register'])->name('register');
    Route::get('controls', [MfController::class, 'controls'])->name('controls');
    Route::get('settings', [MfController::class, 'settings'])->name('settings');
    Route::post('upload', [MfController::class, 'upload'])->name('upload');
    Route::delete('bills/{bill}', [MfController::class, 'destroyBill'])->name('bills.destroy');
    Route::post('sync-token', [MfController::class, 'syncToken'])->name('sync-token');
});
