<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\JwksController;

Route::get('/.well-known/jwks.json', [JwksController::class, 'index']);
