<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AccountController;
//Route::get('/user', function (Request $request) {
//    return $request->user();
//})->middleware('auth:sanctum');

Route::post('/account/register', [AccountController::class, 'register']);
Route::post('/account/authenticate', [AccountController::class, 'authenticate'])
    ->middleware('verify.service.token');
