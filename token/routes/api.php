<?php

use App\Http\Controllers\JwksController;
use App\Http\Controllers\TokenController;
use Illuminate\Support\Facades\Route;

Route::get('/.well-known/jwks.json', [JwksController::class, 'index']);
Route::post('/token/refresh', [TokenController::class, 'refresh']);
Route::post('/token', [TokenController::class, 'login'])->middleware('throttle:login');
