<?php

namespace App\Http\Controllers;

use App\Http\Resources\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    /**
     * GET /api/notificacoes
     *   ?status=nao_lidas | lidas   (sem status: todas)   ?per_page=20
     * Mais recentes primeiro. "unread_count" alimenta o sininho do app.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['lidas', 'nao_lidas'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $user = $request->user();
        $query = $user->notifications(); // já vem da mais nova para a mais antiga

        match ($filters['status'] ?? null) {
            'lidas' => $query->whereNotNull('read_at'),
            'nao_lidas' => $query->whereNull('read_at'),
            default => null,
        };

        return NotificationResource::collection(
            $query->paginate($filters['per_page'] ?? 20)->withQueryString()
        )->additional(['unread_count' => $user->unreadNotifications()->count()]);
    }

    /** PATCH /api/notificacoes/{id}/lida */
    public function markAsRead(Request $request, string $id): NotificationResource
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return new NotificationResource($notification);
    }

    /** POST /api/notificacoes/marcar-todas-lidas */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json([
            'message' => 'Todas as notificações foram marcadas como lidas.',
            'unread_count' => 0,
        ]);
    }
}