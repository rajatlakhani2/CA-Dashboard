<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::view('/clear-app-cache', 'clear-app-cache');
Route::get('/unregister-pwa', fn () => redirect('/clear-app-cache'));

Route::get('/login', [\App\Http\Controllers\LoginController::class, 'show'])->name('login');
Route::post('/login', [\App\Http\Controllers\LoginController::class, 'login']);

Route::get('/password/forgot', [\App\Http\Controllers\ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
Route::post('/password/email', [\App\Http\Controllers\ForgotPasswordController::class, 'sendResetLinkEmail'])->name('password.email');
Route::get('/password/reset/{token}', [\App\Http\Controllers\ForgotPasswordController::class, 'showResetForm'])->name('password.reset');
Route::post('/password/reset', [\App\Http\Controllers\ForgotPasswordController::class, 'reset'])->name('password.update');

Route::get('/register', [\App\Http\Controllers\RegisterOrganizationController::class, 'show'])->name('register.organization');
Route::post('/register', [\App\Http\Controllers\RegisterOrganizationController::class, 'store']);

Route::view('/get-app', 'app-download')->name('app.download');
Route::view('/privacy', 'privacy')->name('privacy');
Route::view('/terms', 'public.terms')->name('terms');
Route::view('/about', 'public.about')->name('about');
Route::view('/delete-account', 'public.delete-account')->name('account.delete-info');

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('app.home');
    }

    return response()->view('public.landing');
})->name('landing');

// Fetched by the Tally Helper setup on a laptop; only through the expiring link written into the setup file.
Route::get('/tools/tally-helper/package', [\App\Http\Controllers\TallyHelperController::class, 'packageFile'])
    ->middleware(['signed:relative', 'throttle:20,1'])->name('tools.tally-helper.package');

require __DIR__ . '/portal.php';

Route::middleware([
    'auth',
    \App\Http\Middleware\EnsureOrganizationIsActive::class,
    \App\Http\Middleware\RestrictArticleAccess::class,
])->group(function () {
    Route::post('/logout', [\App\Http\Controllers\LoginController::class, 'logout'])->name('logout');
    // Every 3 hours: confirm the firm's Workspace ID (no password needed).
    Route::get('/confirm-workspace', [\App\Http\Controllers\WorkspaceCheckController::class, 'show'])->name('workspace.check');
    Route::post('/confirm-workspace', [\App\Http\Controllers\WorkspaceCheckController::class, 'check'])->middleware('throttle:10,1')->name('workspace.check.submit');
    // Keep-alive from the inactivity timer while someone is working on one page.
    Route::post('/session/ping', fn () => response()->noContent())->name('session.ping');

    // Quick add (+ button on every page, calendar day click) and client meetings.
    Route::get('/quick-add/options', [\App\Http\Controllers\QuickAddController::class, 'options'])->name('quick-add.options');
    Route::get('/meetings', [\App\Http\Controllers\MeetingController::class, 'index'])->name('meetings.index');
    Route::post('/meetings', [\App\Http\Controllers\MeetingController::class, 'store'])->name('meetings.store');
    Route::get('/meetings/{meeting}/edit', [\App\Http\Controllers\MeetingController::class, 'edit'])->name('meetings.edit');
    Route::put('/meetings/{meeting}', [\App\Http\Controllers\MeetingController::class, 'update'])->name('meetings.update');
    Route::patch('/meetings/{meeting}/status', [\App\Http\Controllers\MeetingController::class, 'setStatus'])->name('meetings.status');
    Route::delete('/meetings/{meeting}', [\App\Http\Controllers\MeetingController::class, 'destroy'])->name('meetings.destroy');
    Route::post('/meetings/{meeting}/client-whatsapp', [\App\Http\Controllers\MeetingController::class, 'clientWhatsapp'])->name('meetings.client-whatsapp');
    Route::post('/ai/draft', [\App\Http\Controllers\AiDraftController::class, 'draft'])->middleware('throttle:30,1')->name('ai.draft');

    // Android app: push-notification token for this phone.
    Route::post('/app/devices', [\App\Http\Controllers\AppDeviceController::class, 'store'])->name('app.devices.store');
    Route::post('/app/devices/forget', [\App\Http\Controllers\AppDeviceController::class, 'destroy'])->name('app.devices.forget');

    // Dashboard routes in web.php so they register even if route cache / operations.php is stale
    Route::get('/dashboard/deploy-probe', [DashboardController::class, 'deployProbe'])
        ->middleware(['module:dashboard', 'role:partner,manager'])
        ->name('dashboard.deploy-probe');
    Route::get('/dashboard-build-probe', [DashboardController::class, 'deployProbe'])
        ->middleware(['module:dashboard', 'role:partner,manager'])
        ->name('dashboard.build-probe');
    Route::get('/dashboard/finance-snapshot', [DashboardController::class, 'financeSnapshot'])
        ->middleware('module:dashboard')
        ->name('dashboard.finance-snapshot');
    Route::post('/dashboard/inbox/sections', [DashboardController::class, 'saveSections'])
        ->middleware('module:dashboard')
        ->name('dashboard.inbox.sections');
    Route::post('/dashboard/inbox/snooze', [DashboardController::class, 'snoozeItem'])
        ->middleware('module:dashboard')
        ->name('dashboard.inbox.snooze');
    Route::get('/dashboard/cleanup', [\App\Http\Controllers\OverdueCleanupController::class, 'index'])
        ->middleware(['module:dashboard', 'role:partner,manager'])
        ->name('dashboard.cleanup');
    Route::post('/dashboard/cleanup', [\App\Http\Controllers\OverdueCleanupController::class, 'apply'])
        ->middleware(['module:dashboard', 'role:partner,manager'])
        ->name('dashboard.cleanup.apply');
    Route::post('/dashboard/layout', [DashboardController::class, 'switchLayout'])
        ->middleware('module:dashboard')
        ->name('dashboard.layout');
    // Start page for the phone app and home-screen icon: staff roles land on My Day,
    // everyone else on their own dashboard layout.
    Route::get('/home', function (\Illuminate\Http\Request $request) {
        $user = $request->user();
        if ($user->prefersMyDayHome() && $user->canAccessModule('tasks')) {
            return redirect()->route('tasks.my-day');
        }
        if ($user->canAccessModule('dashboard') && ! $user->isArticle()) {
            return redirect()->route('dashboard');
        }

        return redirect()->route($user->canAccessModule('tasks') ? 'tasks.index' : 'dashboard');
    })->name('app.home');
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('module:dashboard')
        ->name('dashboard');

    // Tools: Financials from TB (runs on the user's laptop through the Tally Helper)
    Route::get('/tools/financials', [\App\Http\Controllers\TallyHelperController::class, 'show'])->name('tools.financials');
    Route::get('/tools/financials/tally-helper', [\App\Http\Controllers\TallyHelperController::class, 'setup'])->name('tools.tally-helper');

    require __DIR__ . '/modules/operations.php';
    require __DIR__ . '/modules/clients.php';
    require __DIR__ . '/modules/work.php';
    require __DIR__ . '/modules/compliance.php';
    require __DIR__ . '/modules/finance.php';
    require __DIR__ . '/modules/reports.php';
    require __DIR__ . '/modules/lic.php';
    require __DIR__ . '/modules/mf.php';
    require __DIR__ . '/modules/mail.php';
});

