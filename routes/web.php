<?php

use App\Http\Controllers\BrandController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\SignInController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\StartController;
use App\Http\Controllers\WorksController;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/* Pages. What they change goes through routes/api.php, except for the few steps before there is a company. */

Route::get('/', [PublicController::class, 'home'])->name('home');
// Without a session: browsers may ask for these without cookies, and a guest's cookie in the answer would sign the person out.
Route::withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, SetLocale::class, HandleAppearance::class, HandleInertiaRequests::class])->group(function (): void {
    Route::get('up', [PublicController::class, 'health'])->name('up');
    Route::get('manifest.webmanifest', [PublicController::class, 'manifest'])->name('manifest');
    Route::get('worker.js', [PublicController::class, 'worker'])->name('worker');
});
Route::post('language', [PublicController::class, 'language'])->middleware('throttle:public')->name('language');

// Signing in happens at geckox.net.
Route::middleware('throttle:sign-in')->group(function (): void {
    Route::get('login', [SignInController::class, 'start'])->name('login');
    Route::get('sso', [SignInController::class, 'finish'])->name('sso');
    Route::get('sign-in-problem', [SignInController::class, 'showProblem'])->name('sign-in.problem');
});

// Anyone with the address.
Route::middleware('throttle:public')->group(function (): void {
    Route::get('s/{token}', [PublicController::class, 'share'])->where('token', '[A-Za-z0-9]{1,64}')->name('share');
    Route::get('s/{token}/report.pdf', [PublicController::class, 'shareFile'])->where('token', '[A-Za-z0-9]{1,64}')->name('share.file');
    Route::post('s/{token}/acknowledge', [PublicController::class, 'acknowledge'])->where('token', '[A-Za-z0-9]{1,64}')->middleware('throttle:receipt')->name('share.acknowledge');
    Route::get('privacy', [PublicController::class, 'privacy'])->name('privacy');
    Route::get('delete-account', [PublicController::class, 'deleteAccount'])->name('delete-account');
    Route::get('verify/{hash}', [PublicController::class, 'verify'])->where('hash', '[A-Za-z0-9_-]{1,64}')->name('verify');
});

// The client's page of a project. The PIN opens it.
Route::middleware('throttle:portal')->prefix('portal/{token}')->where(['token' => '[A-Za-z0-9]{1,64}'])->name('portal')->group(function (): void {
    Route::get('/', [PortalController::class, 'show']);
    Route::post('/', [PortalController::class, 'open'])->middleware('throttle:pin')->name('.open');
    Route::post('requests/{request_id}', [PortalController::class, 'answer'])->whereUuid('request_id')->name('.answer');
    // Not the names of the models: those would be looked up before the company of the page is known.
    Route::get('requests/{request_id}/files/{file_id}', [PortalController::class, 'file'])->whereUuid(['request_id', 'file_id'])->name('.request.file');
    Route::get('reports/{log_id}.pdf', [PortalController::class, 'report'])->whereUuid('log_id')->name('.report');
    Route::get('photos/{photo_id}', [PortalController::class, 'photo'])->whereUuid('photo_id')->name('.photo');
    Route::get('bills/{bill}.pdf', [PortalController::class, 'bill'])->whereUuid('bill')->name('.bill');
});

// The sign and the pictures of the software, for everybody and without a session (App\Support\Brand).
Route::withoutMiddleware('web')->group(function (): void {
    Route::get('brand/{file}', [BrandController::class, 'picture'])->where('file', '[a-f0-9]{40}\.(png|svg)')->name('brand.picture');
    Route::get('brand-mark/{main}-{accent}.svg', [BrandController::class, 'mark'])->where(['main' => '[a-fA-F0-9]{6}', 'accent' => '[a-fA-F0-9]{6}'])->name('brand.mark');
});
// What an administrator of geckox.net chooses on the Branding page. Each call is signed.
Route::middleware('throttle:site')->controller(BrandController::class)->prefix('site')->group(function (): void {
    Route::post('face', 'face')->name('site.face');
    Route::post('admin/branding', 'show')->name('site.branding');
    Route::post('admin/branding/save', 'save')->name('site.branding.save');
    Route::post('admin/branding/back', 'back')->name('site.branding.back');
});

// Signed calls from geckox.net.
Route::middleware('throttle:site')->prefix('site')->name('site.')->group(function (): void {
    Route::post('access-changed', [SiteController::class, 'accessChanged'])->name('access-changed');
    Route::post('setup', [SiteController::class, 'setup'])->name('setup');
    Route::post('setup/save', [SiteController::class, 'saveSetup'])->name('setup.save');
    Route::post('admin/overview', [SiteController::class, 'overview'])->name('overview');
    Route::post('admin/customers', [SiteController::class, 'customers'])->name('customers');
    Route::post('admin/customer', [SiteController::class, 'customer'])->name('customer');
    Route::post('admin/customer/logs', [SiteController::class, 'logs'])->name('customer.logs');
    Route::post('admin/customer/recheck', [SiteController::class, 'recheck'])->name('customer.recheck');
    Route::post('admin/customer/suspend', [SiteController::class, 'suspend'])->name('customer.suspend');
    Route::post('admin/customer/extra', [SiteController::class, 'extra'])->name('customer.extra');
    Route::post('admin/customer/release-device', [SiteController::class, 'releaseDevice'])->name('customer.release-device');
    Route::post('admin/ai-runs', [SiteController::class, 'runs'])->name('ai-runs');
    Route::post('admin/ai-runs/retry', [SiteController::class, 'retry'])->name('ai-runs.retry');
    Route::post('admin/settings', [SiteController::class, 'settings'])->name('settings');
    Route::post('admin/settings/save', [SiteController::class, 'saveSettings'])->name('settings.save');
    Route::post('admin/settings/test', [SiteController::class, 'test'])->name('settings.test');
    Route::post('admin/audit', [SiteController::class, 'audit'])->name('audit');
});

// An unknown address still gets a page in the reader's language.
Route::fallback(fn () => abort(404));

Route::middleware('auth')->group(function (): void {
    Route::post('logout', [SignInController::class, 'signOut'])->name('logout');
    Route::get('start', [StartController::class, 'show'])->name('start');
    Route::post('companies/{company}/open', [StartController::class, 'switch'])->name('companies.open');
    Route::get('invitations/{token}', [StartController::class, 'invitation'])->where('token', '[A-Za-z0-9]{1,64}')->name('invitations.show');
    Route::post('invitations/{token}', [StartController::class, 'accept'])->where('token', '[A-Za-z0-9]{1,64}')->name('invitations.accept');
    Route::get('app/authorize', [StartController::class, 'authorizeApp'])->name('app.authorize');
    Route::post('app/authorize', [StartController::class, 'approveApp'])->name('app.approve');

    // Links from before the shared "open" page of geckox.net.
    Route::get('dashboard', fn () => redirect()->route('dashboard'))->name('dashboard.old');
    Route::middleware('page.company')->group(function (): void {
        Route::get('today', [PageController::class, 'dashboard'])->name('dashboard');
        Route::get('logs/new', [PageController::class, 'newLog'])->name('logs.new');
        Route::get('logs/{log}', [PageController::class, 'log'])->name('logs.page');
        Route::get('logs/{log}/report', [PageController::class, 'report'])->name('logs.report');
        Route::get('history', [PageController::class, 'history'])->name('history');
        Route::get('history.csv', [PageController::class, 'csv'])->name('history.csv');
        Route::get('materials', [PageController::class, 'materials'])->name('materials');
        Route::get('summaries', [PageController::class, 'summaries'])->name('summaries');
        Route::get('projects', [PageController::class, 'projectList'])->name('projects.page');
        Route::get('team', [PageController::class, 'team'])->name('team');
        Route::get('branding', [PageController::class, 'branding'])->name('branding');
        Route::get('plan', [PageController::class, 'plan'])->name('plan');
        Route::get('devices', [PageController::class, 'devices'])->name('devices.page');
        Route::get('settings', [PageController::class, 'settings'])->name('settings');
        Route::get('notifications', [PageController::class, 'notifications'])->name('notifications.page');
        Route::get('menu', [WorksController::class, 'menu'])->name('menu');
        Route::get('areas/{area}', [WorksController::class, 'area'])->where('area', '[a-z]{1,16}')->name('areas');
        Route::get('overview', [WorksController::class, 'overview'])->name('overview');
        Route::get('projects/{project}', [WorksController::class, 'project'])->name('projects.show');
        Route::get('books/{kind}', [WorksController::class, 'book'])->where('kind', '[a-z_]{1,32}')->name('books');
        Route::get('records/{record}', [WorksController::class, 'record'])->name('records.page');
        Route::get('figures/{name}', [WorksController::class, 'figurePage'])->where('name', '[a-z_]{1,40}')->name('figures.page');
        Route::get('schedule', [WorksController::class, 'schedule'])->name('schedule');
        Route::get('attendance', [WorksController::class, 'attendance'])->name('attendance');
        Route::get('calculator', [WorksController::class, 'calculator'])->name('calculator');
        Route::get('boq/import', [WorksController::class, 'boq'])->name('boq.page');
        Route::get('drawings/{record}', [WorksController::class, 'drawing'])->name('drawings.page');
        Route::get('timeline', [WorksController::class, 'timeline'])->name('timeline');
        Route::get('connect', [WorksController::class, 'connect'])->name('connect');
        Route::get('sample', [PageController::class, 'sample'])->name('sample');
    });
});
