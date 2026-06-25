<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ChatController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/send-message', [ChatController::class, 'sendMessage']);
Route::post('/receive-ai-message', [ChatController::class, 'receiveAiMessage']);
