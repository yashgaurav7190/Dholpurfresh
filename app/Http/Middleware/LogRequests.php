<?php

namespace App\Http\Middleware;

use App\Logging\LogModules;
use App\Logging\Redactor;
use App\Logging\SystemLog;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * One line per API request in the module's log file: who, what, result, time,
 * input (secrets hidden) and the error message. The same ID is returned in
 * the X-Request-Id header and attached to errors.log.
 */
class LogRequests
{
    public function __construct(private SystemLog $log) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api', 'api/*')) {
            return $next($request);
        }

        $id = strtolower(Str::random(10));
        $request->attributes->set('log', ['id' => $id, 'start' => microtime(true)]);
        $this->log->startRequest(LogModules::forRequest($request), $id);
        Context::add('request_id', $id);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);
        $request->attributes->set('log', ['id' => $id, 'ms' => (int) round((microtime(true) - $request->attributes->get('log')['start']) * 1000)]);

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        $meta = $request->attributes->get('log');
        if (! $meta) {
            return;
        }
        $status = $response->getStatusCode();
        $ms = $meta['ms'] ?? 0;
        $user = $request->user();
        // Lists can be large and are not logged, so don't decode them.
        $body = $response instanceof JsonResponse && ($status >= 400 || ! $request->isMethod('GET')) ? (array) $response->getData(true) : [];
        $context = [
            'user' => $user ? "{$user->role->value} #{$user->id} {$user->name}" : 'guest',
            'sub_admin' => $user && $request->attributes->get('subAdmin')?->id !== $user->id ? $request->attributes->get('subAdmin')?->id : null,
            'ip' => $request->ip(),
            'action' => class_basename((string) $request->route()?->getActionName()),
            'input' => Redactor::clean($request->except(array_keys($request->allFiles())) + $request->allFiles()),
            'result' => $body['summary'] ?? null,
            'failed_rows' => isset($body['summary'], $body['results']) ? $this->failedRows($body['results']) : null,
        ];
        if ($status >= 400) {
            $context += ['error' => $body['message'] ?? null, 'errors' => $body['errors'] ?? $body['detailedErrors'] ?? $body['conflicts'] ?? null];
        }

        $line = "{$request->method()} /{$request->path()} {$status} {$ms}ms";
        $level = $status >= 500 ? 'error' : ($status >= 400 ? 'warning' : 'info');
        $module = LogModules::forRequest($request);
        $this->log->write($module, $level, $line, $context);
        if ($ms >= config('dholpur.logs.slow_request_ms')) {
            $this->log->write('slow', 'warning', "{$line} ({$module})", ['user' => $context['user'], 'action' => $context['action']]);
        }
    }

    /** Why rows of an import were refused (first 20). */
    private function failedRows(array $results): array
    {
        return collect($results)->where('status', 'failed')->take(20)
            ->map(fn ($r) => 'row '.($r['row'] ?? '?').': '.($r['message'] ?? ''))->values()->all();
    }
}
