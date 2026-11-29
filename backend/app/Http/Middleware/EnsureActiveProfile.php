<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * O token "temporário" do login (senha certa, perfil ainda não escolhido) só serve
 * para /api/auth/select-profile. Todas as outras rotas exigem um perfil ativo.
 */
class EnsureActiveProfile
{
    private const PROFILES = ['voluntario', 'responsavel', 'gestor', 'funcionario'];

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        foreach (self::PROFILES as $profile) {
            if ($token && $token->can($profile)) {
                return $next($request);
            }
        }

        return response()->json(['message' => 'Escolha um perfil para continuar.'], 403);
    }
}
