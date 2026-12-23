<?php

use App\Http\Controllers\Api\FigureController;
use App\Http\Controllers\Api\LinkController;
use App\Http\Controllers\Api\RecordController;
use App\Http\Controllers\Api\SiteViewController;
use App\Http\Controllers\Api\ToolController;
use Illuminate\Support\Facades\Route;

/* Everything beside the daily logs. Included by routes/api.php, so it has the same prefix and names. */

Route::middleware(['person', 'throttle:api', 'company:always'])->group(function (): void {
    Route::get('kinds', [RecordController::class, 'kinds'])->name('kinds');
    Route::get('records', [RecordController::class, 'index'])->name('records');
    Route::get('choices', [RecordController::class, 'choices'])->name('choices');
    Route::get('records/{record}', [RecordController::class, 'show'])->name('records.show');
    Route::get('records/{record}/history', [RecordController::class, 'history'])->name('records.history');
    Route::get('records/{record}/pdf', [RecordController::class, 'pdf'])->middleware('throttle:reports')->name('records.pdf');
    Route::get('record-files/{file}', [RecordController::class, 'file'])->name('record-files.show');
    Route::get('records-file', [FigureController::class, 'records'])->middleware('throttle:reports')->name('records.file');
    Route::get('figures', [FigureController::class, 'index'])->name('figures');
    Route::get('figures/{name}', [FigureController::class, 'show'])->where('name', '[a-z_]{1,40}')->name('figures.show');
    Route::get('figures/{name}/file', [FigureController::class, 'file'])->where('name', '[a-z_]{1,40}')->middleware('throttle:reports')->name('figures.file');
    Route::get('books/tally', [FigureController::class, 'tally'])->middleware('throttle:reports')->name('books.tally');
    Route::get('projects/{project}/handover', [FigureController::class, 'handover'])->middleware('throttle:reports')->name('projects.handover');
    Route::get('templates', [ToolController::class, 'templates'])->name('templates');
    Route::get('timeline', [SiteViewController::class, 'timeline'])->name('timeline');
    Route::get('photos/{photo}/marks', [SiteViewController::class, 'marks'])->name('photos.marks');
    Route::get('photos/{photo}/marked', [SiteViewController::class, 'marked'])->name('photos.marked');
    Route::get('weather', [SiteViewController::class, 'weather'])->name('weather');
    Route::get('options', [LinkController::class, 'options'])->name('options');
    // What was opened to others can always be closed, also after the plan has ended.
    Route::get('portals', [LinkController::class, 'portals'])->name('portals');
    Route::delete('portals/{portal}', [LinkController::class, 'removePortal'])->name('portals.delete');
    Route::get('keys', [LinkController::class, 'keys'])->name('keys');
    Route::delete('keys/{key}', [LinkController::class, 'removeKey'])->name('keys.delete');
    Route::get('webhooks', [LinkController::class, 'webhooks'])->name('webhooks');
    Route::delete('webhooks/{webhook}', [LinkController::class, 'removeWebhook'])->name('webhooks.delete');
    Route::get('push-key', [LinkController::class, 'pushKey'])->name('push.key');
    Route::delete('push-devices', [LinkController::class, 'removePush'])->name('push.delete');
});

Route::middleware(['person', 'throttle:api', 'company'])->group(function (): void {
    Route::get('prefill', [RecordController::class, 'prefill'])->name('prefill');
    Route::post('records', [RecordController::class, 'store'])->middleware('idempotent')->name('records.create');
    Route::patch('records/{record}', [RecordController::class, 'update'])->name('records.update');
    Route::post('records/{record}/move', [RecordController::class, 'move'])->name('records.move');
    Route::delete('records/{record}', [RecordController::class, 'destroy'])->name('records.delete');
    Route::post('records/{record}/files', [RecordController::class, 'addFile'])->middleware('idempotent')->name('records.files.add');
    Route::delete('record-files/{file}', [RecordController::class, 'removeFile'])->name('record-files.delete');
    Route::post('projects/{project}/template', [ToolController::class, 'applyTemplate'])->middleware('idempotent')->name('projects.template');
    Route::post('boq/read', [ToolController::class, 'readBoq'])->name('boq.read');
    Route::post('projects/{project}/boq', [ToolController::class, 'importBoq'])->middleware('idempotent')->name('boq.import');
    Route::post('papers/read', [ToolController::class, 'readPaper'])->middleware('throttle:papers')->name('papers.read');
    Route::post('photos/{photo}/marks', [SiteViewController::class, 'mark'])->name('photos.mark');
    Route::delete('photos/{photo}/marks', [SiteViewController::class, 'unmark'])->name('photos.unmark');
    Route::put('options', [LinkController::class, 'setOptions'])->name('options.set');
    Route::post('portals', [LinkController::class, 'addPortal'])->middleware('idempotent')->name('portals.create');
    Route::post('keys', [LinkController::class, 'addKey'])->name('keys.create');
    Route::post('webhooks', [LinkController::class, 'addWebhook'])->name('webhooks.create');
    Route::patch('webhooks/{webhook}', [LinkController::class, 'changeWebhook'])->name('webhooks.update');
    Route::post('push-devices', [LinkController::class, 'addPush'])->name('push.create');
});
