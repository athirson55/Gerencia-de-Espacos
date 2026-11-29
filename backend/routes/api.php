<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\AmenityController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\SpaceAvailabilityController;
use App\Http\Controllers\SpaceController;
use App\Http\Controllers\SpaceManagementController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BookingController;
use Illuminate\Support\Facades\Schedule;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\LgpdController;
use App\Http\Controllers\ReportController;
use App\Http\Middleware\EnsureActiveProfile;
use App\Http\Controllers\UserController;

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:6,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('select-profile', [AuthController::class, 'selectProfile']);
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

Route::middleware(['auth:sanctum', 'throttle:120,1', EnsureActiveProfile::class])->group(function () {
    // Consulta de espaços: qualquer perfil (token de seleção de perfil não passa)
    Route::middleware('permission:spaces.view,gestor,responsavel,voluntario')
        ->apiResource('espacos', SpaceController::class)
        ->only(['index', 'show'])
        ->parameters(['espacos' => 'space']);

    // Equipamentos disponíveis para os espaços (Wi-Fi, Projetor...): qualquer perfil
    Route::get('recursos', [AmenityController::class, 'index'])
        ->middleware('permission:spaces.view,gestor,responsavel,voluntario');

    // Disponibilidade por espaço e data: GET /espacos/{id}/disponibilidade?data=YYYY-MM-DD
    Route::get('espacos/{space}/disponibilidade', SpaceAvailabilityController::class)
        ->middleware('permission:spaces.view,gestor,responsavel,voluntario');
    Route::get('espacos/{space}/proxima-disponibilidade', [SpaceAvailabilityController::class, 'next'])
        ->middleware('permission:spaces.view,gestor,responsavel,voluntario');

    // Cadastro / edição / exclusão: só gestor
    Route::middleware('permission:spaces.manage,gestor')
        ->apiResource('espacos', SpaceController::class)
        ->only(['store', 'update', 'destroy'])
        ->parameters(['espacos' => 'space']);

    // Reservas: voluntário e responsável solicitam, alteram, cancelam e acompanham (gestor só observa)
    Route::middleware('profile:voluntario,responsavel,funcionario')->group(function () {
        Route::get('minhas-reservas', [BookingController::class, 'mine']);
        Route::patch('reservas/{booking}', [BookingController::class, 'update'])->whereNumber('booking');
    });
    Route::post('reservas', [BookingController::class, 'store'])
        ->middleware('permission:bookings.create,voluntario,responsavel');
    Route::delete('reservas/{booking}', [BookingController::class, 'destroy'])
        ->middleware('permission:bookings.cancel,voluntario,responsavel')
        ->whereNumber('booking');

    // Painel web: gestor vê todas; responsável, só as dos seus espaços
    Route::get('reservas/recentes', [BookingController::class, 'recent'])
        ->middleware('permission:bookings.view,gestor,responsavel');

    Schedule::command('bookings:send-reminders')->everyMinute();

    // Notificações do usuário logado (qualquer perfil)
    Route::get('notificacoes', [NotificationController::class, 'index']);
    Route::post('notificacoes/marcar-todas-lidas', [NotificationController::class, 'markAllAsRead']);
    Route::patch('notificacoes/{id}/lida', [NotificationController::class, 'markAsRead'])->whereUuid('id');

    // Dashboard: gestor vê tudo; responsável, só os seus espaços
    Route::get('dashboard/metricas', [DashboardController::class, 'metrics'])
        ->middleware('permission:dashboard.view,gestor,responsavel');
    
    Route::get('dashboard/agora', [DashboardController::class, 'realtime'])
        ->middleware('permission:dashboard.view,gestor,responsavel');

    Route::get('dashboard/salas', [SpaceManagementController::class, 'cards'])
        ->middleware('permission:dashboard.view,gestor,responsavel');
    Route::get('espacos/{space}/gestao', [SpaceManagementController::class, 'show'])
        ->whereNumber('space')
        ->middleware('permission:bookings.people.view,gestor,responsavel');

    // Relatórios: "simulação" em JSON e download em CSV (gestor vê tudo; responsável, só os seus espaços)
    Route::middleware('permission:reports.view,gestor,responsavel')->prefix('relatorios')->group(function () {
        Route::get('{tipo}', [ReportController::class, 'preview'])->whereIn('tipo', ['reservas', 'ocupacao']);
        Route::get('{tipo}/exportar', [ReportController::class, 'export'])->whereIn('tipo', ['reservas', 'ocupacao']);
    });

    // Administração de usuários: só o gestor
    Route::middleware('profile:gestor')->prefix('usuarios')->group(function () {
        Route::get('/', [UserController::class, 'index']);
        Route::post('/', [UserController::class, 'store']);
        Route::patch('{user}', [UserController::class, 'update'])->whereNumber('user');
        Route::get('{user}/locacoes', [UserController::class, 'bookings'])->whereNumber('user');
    });

    // Auditoria: só o gestor
    Route::get('auditoria', [AuditController::class, 'index'])
        ->middleware('profile:gestor');

    // LGPD: direitos do titular, qualquer perfil, sempre sobre os próprios dados
    Route::prefix('lgpd')->group(function () {
        Route::get('meus-dados', [LgpdController::class, 'myData']);
        Route::post('anonimizar', [LgpdController::class, 'anonymize']);
    });

        // Aprovação das solicitações: só o responsável pelo espaço (o gestor apenas observa)
    Route::middleware('permission:bookings.review,responsavel')->group(function () {
        Route::patch('reservas/{booking}/aprovar', [BookingController::class, 'approve'])->whereNumber('booking');
        Route::patch('reservas/{booking}/recusar', [BookingController::class, 'reject'])->whereNumber('booking');
    });

});
