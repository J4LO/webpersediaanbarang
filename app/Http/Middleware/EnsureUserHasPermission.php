<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasPermission
{
    public function handle(Request $request, Closure $next, string $feature, ?string $action = null): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        $requiredAction = $action ?: $this->resolveAction($request);

        if (! $user->hasPermission($feature, $requiredAction)) {
            abort(403, __('Anda tidak memiliki hak akses untuk tindakan ini.'));
        }

        return $next($request);
    }

    private function resolveAction(Request $request): string
    {
        $method = strtoupper($request->method());

        return match ($method) {
            'POST' => 'create',
            'PUT', 'PATCH' => 'update',
            'DELETE' => 'delete',
            default => $this->resolveReadAction($request),
        };
    }

    private function resolveReadAction(Request $request): string
    {
        return match ($request->route()?->getActionMethod()) {
            'create' => 'create',
            'edit' => 'update',
            default => 'read',
        };
    }
}
