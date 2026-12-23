<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AppAuthController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\LogController;
use App\Http\Controllers\Api\MediaController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\UploadController;
use Illuminate\Support\Facades\Route;

/*
 * The one API of the web app and the native apps. docs/openapi.yaml describes it, and a test compares the two.
 * "company" stops new work when the plan has ended. "company:always" is for reading, exporting and leaving.
 */

Route::get('app/config', [SyncController::class, 'config'])->middleware('throttle:public')->name('app.config');
Route::get('app/release', [SyncController::class, 'release'])->middleware('throttle:public')->name('app.release');
Route::post('auth/token', [AppAuthController::class, 'token'])->middleware('throttle:sign-in')->name('auth.token');
Route::post('auth/refresh', [AppAuthController::class, 'refresh'])->middleware('throttle:sign-in')->name('auth.refresh');
// A signed address works without a session, for players and share sheets that cannot send a header.
Route::get('files/{kind}/{id}', [MediaController::class, 'signed'])->whereIn('kind', ['voice', 'photo', 'thumb', 'report', 'export'])->middleware(['signed', 'throttle:public'])->name('files');

Route::middleware(['person', 'throttle:api', 'company:always'])->group(function (): void {
    Route::post('auth/logout', [AppAuthController::class, 'logout'])->name('auth.logout');

    Route::get('me', [AccountController::class, 'show'])->name('me');
    Route::patch('me', [AccountController::class, 'update'])->name('me.update');
    Route::post('me/deletion', [AccountController::class, 'requestDeletion'])->name('me.deletion');
    Route::delete('me/deletion', [AccountController::class, 'cancelDeletion'])->name('me.deletion.cancel');
    Route::get('notifications', [AccountController::class, 'notifications'])->name('notifications');
    Route::post('notifications/read', [AccountController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [AccountController::class, 'read'])->name('notifications.read');
    Route::get('sync', [SyncController::class, 'changes'])->name('sync');

    Route::get('company', [CompanyController::class, 'show'])->name('company');
    Route::get('company/members', [CompanyController::class, 'members'])->name('members');
    Route::delete('company/members/{member}', [CompanyController::class, 'removeMember'])->whereUuid('member')->name('members.remove');
    Route::delete('company/invitations/{invitation}', [CompanyController::class, 'cancelInvitation'])->name('invitations.cancel');
    Route::get('company/devices', [CompanyController::class, 'devices'])->name('devices');
    Route::delete('company/devices/{device}', [CompanyController::class, 'releaseDevice'])->name('devices.release');
    Route::get('company/images/{image}', [CompanyController::class, 'image'])->where('image', 'logo|seal|signature-(?:prepared|checked|approved)')->name('company.image');
    Route::post('company/support', [CompanyController::class, 'support'])->name('company.support');
    Route::post('company/deletion', [CompanyController::class, 'requestDeletion'])->name('company.deletion');
    Route::delete('company/deletion', [CompanyController::class, 'cancelDeletion'])->name('company.deletion.cancel');
    Route::get('exports', [ExportController::class, 'index'])->name('exports');
    Route::post('exports', [ExportController::class, 'store'])->middleware(['idempotent', 'throttle:exports'])->name('exports.create');
    Route::get('exports/{export}/files/{number}', [ExportController::class, 'file'])->whereNumber('number')->name('exports.file');

    Route::get('projects', [ProjectController::class, 'index'])->name('projects');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('projects/{project}/carry-forward', [ProjectController::class, 'carryForward'])->name('projects.carry-forward');
    Route::get('projects/{project}/materials-ledger', [ProjectController::class, 'ledger'])->name('projects.ledger');
    Route::post('projects/{project}/summary-reports', [ReportController::class, 'summary'])->middleware(['idempotent', 'throttle:reports'])->name('projects.summary');

    Route::get('logs', [LogController::class, 'index'])->name('logs');
    Route::get('logs/{log}', [LogController::class, 'show'])->name('logs.show');
    Route::get('logs/{log}/whatsapp-summary', [LogController::class, 'whatsapp'])->name('logs.whatsapp');
    Route::get('logs/{log}/reports', [ReportController::class, 'index'])->name('logs.reports');
    Route::post('logs/{log}/reports', [ReportController::class, 'store'])->middleware(['idempotent', 'throttle:reports'])->name('logs.reports.create');

    Route::get('voice-notes/{voice}/file', [MediaController::class, 'voice'])->name('voice.file');
    Route::get('voice-notes/{voice}/link', [MediaController::class, 'voiceLink'])->name('voice.link');
    Route::get('photos/{photo}/file', [MediaController::class, 'photo'])->name('photos.file');
    Route::get('photos/{photo}/link', [MediaController::class, 'photoLink'])->name('photos.link');

    Route::get('reports/{report}', [ReportController::class, 'show'])->name('reports.show');
    Route::get('reports/{report}/file', [ReportController::class, 'file'])->name('reports.file');
    Route::get('reports/{report}/link', [ReportController::class, 'link'])->name('reports.link');
    Route::post('reports/{report}/revoke', [ReportController::class, 'revoke'])->name('reports.revoke');
    Route::get('reports/{report}/share-links', [ReportController::class, 'shareLinks'])->name('reports.shares');
    Route::post('reports/{report}/share-links', [ReportController::class, 'share'])->middleware('idempotent')->name('reports.share');
    Route::delete('share-links/{share}', [ReportController::class, 'unshare'])->name('shares.revoke');
});

Route::middleware(['person', 'throttle:api', 'company'])->group(function (): void {
    Route::patch('company', [CompanyController::class, 'update'])->name('company.update');
    Route::post('company/images/{image}', [CompanyController::class, 'setImage'])->where('image', 'logo|seal|signature-(?:prepared|checked|approved)')->name('company.image.set');
    Route::delete('company/images/{image}', [CompanyController::class, 'removeImage'])->where('image', 'logo|seal|signature-(?:prepared|checked|approved)')->name('company.image.remove');
    Route::post('company/invitations', [CompanyController::class, 'invite'])->middleware(['idempotent', 'throttle:invitations'])->name('invitations.create');
    Route::patch('company/members/{member}', [CompanyController::class, 'updateMember'])->whereUuid('member')->name('members.update');

    Route::post('projects', [ProjectController::class, 'store'])->middleware('idempotent')->name('projects.create');
    Route::patch('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::put('projects/{project}/members', [ProjectController::class, 'members'])->name('projects.members');

    Route::post('logs', [LogController::class, 'store'])->middleware('idempotent')->name('logs.create');
    Route::patch('logs/{log}', [LogController::class, 'update'])->name('logs.update');
    Route::delete('logs/{log}', [LogController::class, 'destroy'])->name('logs.delete');
    Route::post('logs/{log}/process', [LogController::class, 'process'])->middleware('throttle:process')->name('logs.process');
    Route::post('logs/{log}/write', [LogController::class, 'write'])->name('logs.write');
    Route::post('logs/{log}/submit', [LogController::class, 'submit'])->name('logs.submit');
    Route::post('logs/{log}/return', [LogController::class, 'sendBack'])->name('logs.return');
    Route::post('logs/{log}/approve', [LogController::class, 'approve'])->name('logs.approve');
    Route::post('logs/{log}/reopen', [LogController::class, 'reopen'])->name('logs.reopen');
    Route::post('logs/{log}/items', [ItemController::class, 'store'])->middleware('idempotent')->name('items.create');
    Route::put('logs/{log}/items/order', [ItemController::class, 'order'])->name('items.order');
    Route::patch('items/{item}', [ItemController::class, 'update'])->name('items.update');
    Route::delete('items/{item}', [ItemController::class, 'destroy'])->name('items.delete');
    Route::put('logs/{log}/media/order', [MediaController::class, 'order'])->name('media.order');

    Route::post('uploads', [UploadController::class, 'store'])->middleware('idempotent')->name('uploads.create');
    Route::get('uploads/{upload}', [UploadController::class, 'show'])->name('uploads.show');
    Route::put('uploads/{upload}/parts/{number}', [UploadController::class, 'part'])->whereNumber('number')->name('uploads.part');
    Route::post('uploads/{upload}/complete', [UploadController::class, 'complete'])->name('uploads.complete');

    Route::patch('voice-notes/{voice}', [MediaController::class, 'updateVoice'])->name('voice.update');
    Route::delete('voice-notes/{voice}', [MediaController::class, 'deleteVoice'])->name('voice.delete');
    Route::patch('photos/{photo}', [MediaController::class, 'updatePhoto'])->name('photos.update');
    Route::delete('photos/{photo}', [MediaController::class, 'deletePhoto'])->name('photos.delete');
});

require __DIR__.'/records.php';
