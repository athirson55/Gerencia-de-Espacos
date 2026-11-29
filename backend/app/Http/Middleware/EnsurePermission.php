<?php

namespace App\Http\Middleware;

use App\Models\Profile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Allow named roles or a permission explicitly granted to an authorized employee. */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission, string ...$profiles): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        foreach ($profiles as $profile) {
            if ($token?->can($profile)) {
                return $next($request);
            }
        }

        $employeePermission = $user?->hasPermission($permission)
            || ($permission === 'spaces.view' && $user?->hasPermission('spaces.manage'))
            || ($permission === 'bookings.view' && collect([
                'bookings.review', 'bookings.cancel', 'bookings.people.view',
            ])->contains(fn ($granted) => $user?->hasPermission($granted)));

        if ($token?->can(Profile::FUNCIONARIO) && $employeePermission) {
            return $next($request);
        }

        return response()->json(['message' => 'Seu perfil não tem permissão para esta operação.'], 403);
    }
}
