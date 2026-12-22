<?php

use App\Http\Controllers\Api\RecordController;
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
});

Route::middleware(['person', 'throttle:api', 'company'])->group(function (): void {
    Route::get('prefill', [RecordController::class, 'prefill'])->name('prefill');
    Route::post('records', [RecordController::class, 'store'])->middleware('idempotent')->name('records.create');
    Route::patch('records/{record}', [RecordController::class, 'update'])->name('records.update');
    Route::post('records/{record}/move', [RecordController::class, 'move'])->name('records.move');
    Route::delete('records/{record}', [RecordController::class, 'destroy'])->name('records.delete');
    Route::post('records/{record}/files', [RecordController::class, 'addFile'])->middleware('idempotent')->name('records.files.add');
    Route::delete('record-files/{file}', [RecordController::class, 'removeFile'])->name('record-files.delete');
});
