<?php

use App\Http\Controllers\TikTokController;
use Illuminate\Support\Facades\Route;

Route::get('/', [TikTokController::class, 'welcome'])->name('welcome');
Route::get('/descargar', [TikTokController::class, 'index'])->name('downloader');

// /fetch golpea proveedores externos: límite conservador (10 req/min por IP).
Route::post('/fetch', [TikTokController::class, 'fetch'])
    ->middleware('throttle:10,1')
    ->name('tiktok.fetch');

// /stream y /download transfieren bytes: límite más holgado (20 req/min por IP).
Route::get('/stream', [TikTokController::class, 'stream'])
    ->middleware('throttle:20,1')
    ->name('tiktok.stream');

Route::get('/download', [TikTokController::class, 'download'])
    ->middleware('throttle:20,1')
    ->name('tiktok.download');
