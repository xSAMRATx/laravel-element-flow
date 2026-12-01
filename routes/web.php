<?php

use Illuminate\Support\Facades\Route;
use Xsamratx\ElementFlow\Http\Controllers\TraceController;

// Loaded only in local development (see ElementFlowServiceProvider).
// Prefix: /element-flow   Route names: element-flow.*

Route::get('/', [TraceController::class, 'index'])->name('index');
Route::get('/client.js', [TraceController::class, 'client'])->name('client');
Route::get('/open', [TraceController::class, 'open'])->name('open');
Route::get('/locate', [TraceController::class, 'locate'])->name('locate');
Route::post('/clear', [TraceController::class, 'clear'])->name('clear');
Route::get('/{id}', [TraceController::class, 'show'])->name('show');
Route::get('/{id}/json', [TraceController::class, 'json'])->name('json');
Route::post('/{id}/pin', [TraceController::class, 'pin'])->name('pin');
Route::post('/{id}/delete', [TraceController::class, 'destroy'])->name('delete');
