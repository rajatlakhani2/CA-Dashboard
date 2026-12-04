<?php

use Illuminate\Support\Facades\Route;

Route::middleware('module:service_dues')->group(function () {
Route::get('service-dues', [\App\Http\Controllers\ServiceDueController::class, 'index'])->name('service-dues.index');
Route::post('service-dues/generate', [\App\Http\Controllers\ServiceDueController::class, 'generate'])
    ->middleware('role:partner,manager')
    ->name('service-dues.generate');
Route::post('service-dues/{serviceDue}/complete', [\App\Http\Controllers\ServiceDueController::class, 'markComplete'])->name('service-dues.complete');
});

Route::middleware(['role:partner,manager', 'module:service_dues'])->group(function () {
    Route::post('/service-dues/{alert}/whatsapp', [\App\Http\Controllers\ServiceDueController::class, 'sendWhatsApp'])->name('service-dues.whatsapp');
    Route::post('/personal-renewals/{personalRenewal}/whatsapp', [\App\Http\Controllers\PersonalRenewalController::class, 'sendWhatsApp'])->name('personal-renewals.whatsapp');
});

Route::middleware('module:personal_renewals')->group(function () {
Route::resource('personal-renewals', \App\Http\Controllers\PersonalRenewalController::class)->except(['show']);
});

Route::post('services/{service}/document-requirements', [\App\Http\Controllers\ServiceDocumentRequirementController::class, 'store'])
    ->middleware('role:partner,manager')
    ->name('services.document-requirements.store');
Route::delete('document-requirements/{documentRequirement}', [\App\Http\Controllers\ServiceDocumentRequirementController::class, 'destroy'])
    ->middleware('role:partner,manager')
    ->name('document-requirements.destroy');

Route::post('services/{service}/task-templates', [\App\Http\Controllers\TaskTemplateController::class, 'store'])->name('services.task-templates.store');
Route::delete('task-templates/{taskTemplate}', [\App\Http\Controllers\TaskTemplateController::class, 'destroy'])->name('task-templates.destroy');
Route::post('services/{service}/spawn-tasks/{client}', [\App\Http\Controllers\TaskTemplateController::class, 'spawn'])->name('services.spawn-tasks');

Route::resource('services', \App\Http\Controllers\ServiceController::class)
    ->only(['index', 'store', 'update', 'destroy'])
    ->middleware('role:partner,manager');

Route::get('/compliance-360', [\App\Http\Controllers\ComplianceController::class, 'index'])
    ->middleware(['role:partner,manager', 'module:compliance'])
    ->name('compliance.index');

Route::resource('dscs', \App\Http\Controllers\DscController::class)
    ->except(['show'])
    ->middleware(['role:partner,manager', 'module:dsc']);

Route::resource('tds', \App\Http\Controllers\TdsController::class)
    ->only(['index', 'store', 'update', 'destroy'])
    ->parameters(['tds' => 'tdsEntry'])
    ->middleware(['role:partner,manager', 'module:tds']);

// Monthly WhatsApp reminders to clients (fixed day each month)
Route::middleware('role:partner,manager,staff')->group(function () {
    Route::get('monthly-reminders', [\App\Http\Controllers\MonthlyReminderController::class, 'index'])->name('monthly-reminders.index');
    Route::post('monthly-reminders/runs/{run}/sent', [\App\Http\Controllers\MonthlyReminderController::class, 'markSent'])->name('monthly-reminders.sent');
});
Route::middleware('role:partner,manager')->group(function () {
    Route::get('monthly-reminders/create', [\App\Http\Controllers\MonthlyReminderController::class, 'create'])->name('monthly-reminders.create');
    Route::post('monthly-reminders', [\App\Http\Controllers\MonthlyReminderController::class, 'store'])->name('monthly-reminders.store');
    Route::get('monthly-reminders/{monthlyReminder}/edit', [\App\Http\Controllers\MonthlyReminderController::class, 'edit'])->name('monthly-reminders.edit');
    Route::put('monthly-reminders/{monthlyReminder}', [\App\Http\Controllers\MonthlyReminderController::class, 'update'])->name('monthly-reminders.update');
    Route::patch('monthly-reminders/{monthlyReminder}/toggle', [\App\Http\Controllers\MonthlyReminderController::class, 'toggle'])->name('monthly-reminders.toggle');
    Route::post('monthly-reminders/{monthlyReminder}/generate', [\App\Http\Controllers\MonthlyReminderController::class, 'generateNow'])->name('monthly-reminders.generate');
    Route::delete('monthly-reminders/{monthlyReminder}', [\App\Http\Controllers\MonthlyReminderController::class, 'destroy'])->name('monthly-reminders.destroy');
});
