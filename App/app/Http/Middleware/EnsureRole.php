<?php

namespace App\Http\Middleware;

use App\Services\AuditLogService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function __construct(private readonly AuditLogService $auditLog) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Autentikasi diperlukan untuk mengakses resource ini.',
                ], 401);
            }

            return redirect()->route('login');
        }

        if (! in_array($user->role, $roles, true)) {
            $action = $request->is('api/*') ? 'api.unauthorized_attempt' : 'web.unauthorized_attempt';
            $this->auditLog->record($user, $action, null, null, [
                'method' => $request->method(),
                'path' => $request->path(),
                'user_role' => $user->role,
                'required_roles' => $roles,
            ]);

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Akses ditolak. Role Anda ('.$user->roleLabel().') tidak memiliki kewenangan untuk melakukan tindakan ini.',
                    'required_roles' => $roles,
                    'your_role' => $user->role,
                ], 403);
            }

            abort(403, 'Akses ditolak. Role Anda ('.$user->roleLabel().') tidak memiliki kewenangan untuk halaman atau tindakan ini.');
        }

        return $next($request);
    }
}
