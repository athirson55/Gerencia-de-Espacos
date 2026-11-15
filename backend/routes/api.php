<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\SpaceAvailabilityController;
use App\Http\Controllers\SpaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:6,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('select-profile', [AuthController::class, 'selectProfile']);
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    // Consulta de espaços: qualquer perfil (token de seleção de perfil não passa)
    Route::middleware('profile:voluntario,responsavel,gestor')
        ->apiResource('espacos', SpaceController::class)
        ->only(['index', 'show'])
        ->parameters(['espacos' => 'space']);

    // Disponibilidade por espaço e data: GET /espacos/{id}/disponibilidade?data=YYYY-MM-DD
    Route::get('espacos/{space}/disponibilidade', SpaceAvailabilityController::class)
        ->middleware('profile:voluntario,responsavel,gestor');

    // Cadastro / edição / exclusão: só gestor
    Route::middleware('profile:gestor')
        ->apiResource('espacos', SpaceController::class)
        ->only(['store', 'update', 'destroy'])
        ->parameters(['espacos' => 'space']);
});
