<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\SelectProfileRequest;
use App\Http\Resources\ProfileResource;
use App\Http\Resources\UserResource;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    private const PENDING_ABILITY = 'select-profile';

    /**
     * POST /api/auth/login
     * Entra com e-mail OU CPF + senha.
     * - 1 perfil  -> já devolve o token final.
     * - 2+ perfis -> devolve um token temporário e a lista de perfis.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $login = trim($request->input('login'));

        $query = User::query();
        if (str_contains($login, '@')) {
            $query->whereRaw('lower(email) = ?', [mb_strtolower($login)]);
        } else {
            $query->where('cpf', preg_replace('/\D/', '', $login)); // aceita 000.000.000-00
        }

        $user = $query->first();

        if (! $user || ! Hash::check($request->input('password'), $user->password)) {
            return response()->json(['message' => 'E-mail/CPF ou senha incorretos.'], 401);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Usuário inativo. Fale com o gestor.'], 403);
        }

        $profiles = $user->profiles()->get();

        if ($profiles->isEmpty()) {
            return response()->json(['message' => 'Usuário sem perfil de acesso. Fale com o gestor.'], 403);
        }

        if ($profiles->count() === 1) {
            return response()->json([
                'requires_profile_selection' => false,
                'token' => $this->issueProfileToken($user, $profiles->first()),
                'user' => new UserResource($user),
                'active_profile' => new ProfileResource($profiles->first()),
            ]);
        }

        // Token curto, que só serve para escolher o perfil
        $pending = $user->createToken(self::PENDING_ABILITY, [self::PENDING_ABILITY], now()->addMinutes(10));

        return response()->json([
            'requires_profile_selection' => true,
            'token' => $pending->plainTextToken,
            'user' => new UserResource($user),
            'profiles' => ProfileResource::collection($profiles),
        ]);
    }

    /**
     * POST /api/auth/select-profile   { "profile": "gestor" }
     * Troca o token atual por um token com o perfil escolhido.
     */
    public function selectProfile(SelectProfileRequest $request): JsonResponse
    {
        $user = $request->user();

        $profile = $user->profiles()->where('slug', $request->input('profile'))->first();

        if (! $profile) {
            return response()->json(['message' => 'Você não tem acesso a este perfil.'], 403);
        }

        $user->currentAccessToken()->delete();

        return response()->json([
            'token' => $this->issueProfileToken($user, $profile),
            'user' => new UserResource($user),
            'active_profile' => new ProfileResource($profile),
        ]);
    }

    /**
     * GET /api/auth/me
     * Valida o token e devolve o usuário + perfil ativo.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();

        $activeSlug = collect($token?->abilities ?? [])
            ->first(fn ($ability) => $ability !== self::PENDING_ABILITY);

        $profiles = $user->profiles()->get();

        return response()->json([
            'user' => new UserResource($user),
            'active_profile' => $activeSlug
                ? new ProfileResource($profiles->firstWhere('slug', $activeSlug))
                : null,
            'profiles' => ProfileResource::collection($profiles),
            'expires_at' => $token?->expires_at,
        ]);
    }

    /** POST /api/auth/logout */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Sessão encerrada.']);
    }

    private function issueProfileToken(User $user, Profile $profile): string
    {
        return $user
            ->createToken("profile:{$profile->slug}", [$profile->slug], now()->addHours(12))
            ->plainTextToken;
    }
}  