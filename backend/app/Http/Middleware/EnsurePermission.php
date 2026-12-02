<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active) {
            return response()->json([
                'message' => 'Unauthenticated or inactive staff account.',
            ], 401);
        }

        if (! $user->hasPermission($permission)) {
            return response()->json([
                'message' => "Forbidden: role '{$user->role?->value}' lacks '{$permission}' permission.",
                'required_permission' => $permission,
            ], 403);
        }

        return $next($request);
    }
}

