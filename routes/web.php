<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentImportController;
use App\Http\Controllers\DocumentShareController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? to_route('documents.index') : to_route('login'))->name('home');

Route::middleware(['auth'])->group(function () {
    Route::redirect('dashboard', '/documents')->name('dashboard');

    Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
    Route::post('documents/import', DocumentImportController::class)->name('documents.import');
    Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::patch('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
    Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

    Route::post('documents/{document}/shares', [DocumentShareController::class, 'store'])->name('documents.shares.store');
    Route::delete('documents/{document}/shares/{share}', [DocumentShareController::class, 'destroy'])->name('documents.shares.destroy');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
