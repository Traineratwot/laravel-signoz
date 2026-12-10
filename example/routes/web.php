<?php

use App\Http\Controllers\DemoController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'demo');

Route::prefix('demo')->name('demo.')->group(function (): void {
    Route::get('/all', [DemoController::class, 'all'])->name('all');
    Route::get('/logs', [DemoController::class, 'logs'])->name('logs');
    Route::get('/metrics', [DemoController::class, 'metrics'])->name('metrics');
    Route::get('/trace', [DemoController::class, 'trace'])->name('trace');
    Route::get('/exception', [DemoController::class, 'exception'])->name('exception');
});
