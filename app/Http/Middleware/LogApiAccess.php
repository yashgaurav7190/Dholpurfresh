<?php

namespace App\Http\Middleware;

use App\Services\HistoryLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records an ACCESS history entry for every authenticated API call, as the
 * Node auth middleware did. Written after the response is sent.
 */
class LogApiAccess
{
    public function __construct(private HistoryLogger $history) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $user = $request->user();
        if (! $user) {
            return;
        }
        $path = '/'.ltrim($request->getRequestUri(), '/');
        $this->history->log($user, [
            'actionType' => 'ACCESS',
            'targetType' => 'Route',
            'message' => "{$user->role->value} accessed {$request->method()} {$path}",
            ...($request->attributes->get('subAdmin') ? ['subAdminId' => $request->attributes->get('subAdmin')->id] : []),
            'details' => ['method' => $request->method(), 'path' => $path, 'status' => $response->getStatusCode()],
        ]);
    }
}
