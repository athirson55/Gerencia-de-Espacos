<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Libera a rota só para quem está logado com um dos perfis informados.
 * Uso: ->middleware('profile:gestor') ou ->middleware('profile:gestor,responsavel')
 */
class EnsureProfile
{
    public function handle(Request $request, Closure $next, string ...$profiles): Response
    {
        $token = $request->user()?->currentAccessToken();

        foreach ($profiles as $profile) {
            if ($token && $token->can($profile)) {
                return $next($request);
            }
        }

        return response()->json([
            'message' => 'Seu perfil não tem permissão para acessar este recurso.',
        ], 403);
    }
}