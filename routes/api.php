<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\TaskController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (v1)
|--------------------------------------------------------------------------
|
| All TaskFlow API routes live under /api/v1. See docs/API_SPEC.md.
|
*/

Route::prefix('v1')->group(function (): void {
    Route::prefix('auth')->group(function (): void {
        Route::middleware('throttle:auth')->group(function (): void {
            Route::post('register', [AuthController::class, 'register']);
            Route::post('login', [AuthController::class, 'login']);
        });

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('me', [AuthController::class, 'me']);
            Route::patch('me', [AuthController::class, 'updateMe']);
        });
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('projects', [ProjectController::class, 'index']);
        Route::post('projects', [ProjectController::class, 'store']);
        Route::get('projects/{project}', [ProjectController::class, 'show'])->whereNumber('project');
        Route::patch('projects/{project}', [ProjectController::class, 'update'])->whereNumber('project');
        Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->whereNumber('project');

        Route::get('tasks', [TaskController::class, 'index']);
        Route::post('tasks', [TaskController::class, 'store']);
        Route::get('tasks/{task}', [TaskController::class, 'show'])->whereNumber('task');
        Route::patch('tasks/{task}', [TaskController::class, 'update'])->whereNumber('task');
        Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->whereNumber('task');
    });
});
