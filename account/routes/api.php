<?php

use App\Http\Controllers\AccountController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Route::get('/user', function (Request $request) {
//    return $request->user();
// })->middleware('auth:sanctum');

Route::post('/account/register', [AccountController::class, 'register']);
Route::patch('/account/password', [AccountController::class, 'changePassword'])
    ->middleware('verify.access.token');
Route::post('/account/authenticate', [AccountController::class, 'authenticate'])
    ->middleware('verify.service.token');
