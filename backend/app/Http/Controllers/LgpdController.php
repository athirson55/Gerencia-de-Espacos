<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LgpdController extends Controller
{
    /**
     * GET /api/lgpd/meus-dados
     * Tudo o que o sistema guarda sobre quem está logado (LGPD, art. 18: acesso e portabilidade).
     */
    public function myData(Request $request): JsonResponse
    {
        $user = $request->user();

        AuditLog::record($request, 'lgpd.export');

        return response()->json(['data' => [
            'generated_at' => now()->toIso8601String(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'cpf' => $user->cpf,
                'phone' => $user->phone,
                'created_at' => $user->created_at,
            ],
            'profiles' => $user->profiles()->pluck('slug')->all(),
            'bookings' => $user->bookings()
                ->with('space:id,name')
                ->orderBy('date')
                ->orderBy('start_time')
                ->get()
                ->map(fn ($b) => [
                    'id' => $b->id,
                    'space' => $b->space?->name,
                    'date' => $b->date->toDateString(),
                    'start_time' => substr((string) $b->start_time, 0, 5),
                    'end_time' => substr((string) $b->end_time, 0, 5),
                    'activity' => $b->activity,
                    'notes' => $b->notes,
                    'status' => $b->status->value,
                    'created_at' => $b->created_at,
                ])
                ->all(),
            'notifications' => $user->notifications()
                ->get()
                ->map(fn ($n) => [
                    'title' => $n->data['title'] ?? null,
                    'message' => $n->data['message'] ?? null,
                    'read_at' => $n->read_at,
                    'created_at' => $n->created_at,
                ])
                ->all(),
        ]])->header('Cache-Control', 'no-store');
    }

    /**
     * POST /api/lgpd/anonimizar   { "password": "..." }
     * Apaga os dados pessoais e encerra a conta (LGPD, art. 18: eliminação).
     * As reservas ficam no histórico, ligadas a "Usuário anonimizado", sem as observações.
     */
    public function anonymize(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string']]);

        $user = $request->user();

        if (! Hash::check($request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => ['Senha incorreta.']]);
        }

        if ($user->managedSpaces()->exists()) {
            throw ValidationException::withMessages(['account' => [
                'Você é responsável por espaços. Peça ao gestor para transferi-los antes de excluir seus dados.',
            ]]);
        }

        if ($user->bookings()->active()->exists()) {
            throw ValidationException::withMessages(['account' => [
                'Cancele suas reservas ativas antes de excluir seus dados.',
            ]]);
        }

        DB::transaction(function () use ($request, $user) {
            AuditLog::record($request, 'lgpd.anonymize');

            $user->bookings()->update(['notes' => null]);
            $user->notifications()->delete();
            $user->tokens()->delete();
            $user->profiles()->detach();

            $user->forceFill([
                'name' => 'Usuário anonimizado',
                'email' => "anonimo-{$user->id}@anonimizado.invalid",
                'cpf' => null,
                'phone' => null,
                'google_id' => null,
                'password' => Str::random(64),
                'is_active' => false,
            ])->save();
        });

        return response()->json(['message' => 'Seus dados pessoais foram anonimizados e sua conta foi encerrada.']);
    }
}