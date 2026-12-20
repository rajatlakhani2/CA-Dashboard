<?php

use App\Http\Controllers\MailTrackerController;
use Illuminate\Support\Facades\Route;

// Mail tracker (partners only): connected mailboxes, every e-mail linked to clients, notices → tasks, awaiting reply.
Route::middleware(['role:partner,ceo'])->prefix('mail')->name('mail.')->group(function () {
    Route::get('/', [MailTrackerController::class, 'index'])->name('index');
    Route::get('accounts', [MailTrackerController::class, 'accounts'])->name('accounts');
    Route::post('accounts', [MailTrackerController::class, 'storeAccount'])->name('accounts.store');
    Route::post('accounts/{account}/sync', [MailTrackerController::class, 'syncAccount'])->name('accounts.sync');
    Route::post('accounts/{account}/toggle', [MailTrackerController::class, 'toggleAccount'])->name('accounts.toggle');
    Route::delete('accounts/{account}', [MailTrackerController::class, 'destroyAccount'])->name('accounts.destroy');
    Route::get('{mail}', [MailTrackerController::class, 'show'])->whereNumber('mail')->name('show');
    Route::put('{mail}', [MailTrackerController::class, 'update'])->whereNumber('mail')->name('update');
    Route::post('{mail}/status', [MailTrackerController::class, 'status'])->whereNumber('mail')->name('status');
    Route::post('{mail}/task', [MailTrackerController::class, 'makeTask'])->whereNumber('mail')->name('task');
});
