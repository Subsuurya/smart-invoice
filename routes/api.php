<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ReceiptController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:api')->group(function () {
    Route::post('/receipts', [ReceiptController::class, 'store']);
    Route::get('/receipts', [ReceiptController::class, 'index']);
});
