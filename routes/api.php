<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\RoomMembershipController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::middleware('throttle:auth')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register']);
        Route::post('auth/login', [AuthController::class, 'login']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        Route::get('rooms', [RoomController::class, 'index']);
        Route::post('rooms', [RoomController::class, 'store']);
        Route::get('rooms/{room}', [RoomController::class, 'show']);

        Route::post('rooms/{room}/join', [RoomMembershipController::class, 'join']);
        Route::post('rooms/{room}/leave', [RoomMembershipController::class, 'leave']);
        Route::get('rooms/{room}/members', [RoomMembershipController::class, 'members']);

        Route::get('rooms/{room}/messages', [MessageController::class, 'index']);
        Route::post('rooms/{room}/messages', [MessageController::class, 'store'])
            ->middleware('throttle:messages');
    });
});
