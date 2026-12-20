<?php

use App\Http\Middleware\BlockDuringMaintenance;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\LogApiAccess;
use App\Http\Middleware\LogRequests;
use App\Http\Middleware\ResolveSubAdmin;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(LogRequests::class);
        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'active' => EnsureAccountActive::class,
            'maintenance.block' => BlockDuringMaintenance::class,
            'sub-admin.resolve' => ResolveSubAdmin::class,
            'log.access' => LogApiAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Unauthorized', 'error' => 'Unauthorized'], 401);
            }
        });

        $exceptions->render(function (UnauthorizedException $e, Request $request) {
            return response()->json(['message' => 'You do not have permission to perform this action.'], 403);
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') && $e->getPrevious() instanceof ModelNotFoundException) {
                return response()->json(['message' => 'Record not found.'], 404);
            }
        });
    })->create();
