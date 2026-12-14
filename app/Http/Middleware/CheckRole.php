<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    public function handle(
        Request $request,
        Closure $next,
        string ...$roles
    ): Response {
        $authUser = Auth::user();
        $sessionUser = session('user');

        if (! $authUser && ! $sessionUser) {
            return redirect()->route('login')
                ->with('error', 'Silakan login terlebih dahulu.');
        }

        $rawRole = $authUser?->role
            ?? (is_array($sessionUser) ? ($sessionUser['role'] ?? '') : ($sessionUser->role ?? ''));

        $role = strtolower($rawRole);
        $allowedRoles = array_map('strtolower', $roles);

        if (! in_array($role, $allowedRoles, true)) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}