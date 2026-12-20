<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RouteRequest;
use App\Http\Resources\RouteResource;
use App\Models\CollectionRoute;
use App\Services\HistoryLogger;
use App\Services\RecordStateService;
use App\Support\RouteValue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Master route list. Routes compare as strings, so "20" and 20 are the same.
 */
class RouteController extends Controller
{
    public function __construct(private HistoryLogger $history) {}

    public function index(Request $request): JsonResponse
    {
        $routes = CollectionRoute::query()->when($this->wantsDeleted($request), fn ($q) => $q->onlyTrashed())->get();
        $order = array_flip(RouteValue::sort($routes->pluck('route')->all(), textFirst: true));

        return response()->json([
            'message' => 'All routes fetched successfully.',
            'routes' => RouteResource::collection($routes->sortBy(fn ($r) => $order[$r->route])->values()),
        ]);
    }

    public function store(RouteRequest $request): JsonResponse
    {
        $value = RouteValue::normalize($request->input('route'));
        if (CollectionRoute::onlyTrashed()->where('route', $value)->exists()) {
            return response()->json(['message' => 'This route was deleted earlier. Turn on "Show deleted" and restore it.'], 409);
        }
        if (CollectionRoute::where('route', $value)->exists()) {
            return response()->json(['message' => 'Route already exists (same as another route with different type).'], 409);
        }
        $route = CollectionRoute::create(['route' => $value]);
        $this->log($request, 'CREATE', $route, 'Route added by admin.');

        return response()->json(['message' => 'Route added successfully.', 'route' => new RouteResource($route)], 201);
    }

    public function update(RouteRequest $request, CollectionRoute $route): JsonResponse
    {
        $value = RouteValue::normalize($request->input('route'));
        if (CollectionRoute::withTrashed()->where('route', $value)->whereKeyNot($route->id)->exists()) {
            return response()->json(['message' => 'Another route with this value (as string/number) already exists.'], 409);
        }
        $route->update(['route' => $value]);
        $this->log($request, 'UPDATE', $route, 'Route updated by admin.');

        return response()->json(['message' => 'Route updated successfully.', 'route' => new RouteResource($route)]);
    }

    public function destroy(Request $request, CollectionRoute $route, RecordStateService $records): JsonResponse
    {
        $records->delete($request->user(), $route);

        return response()->json(['message' => 'Route deleted successfully.', 'deletedRoute' => new RouteResource($route)]);
    }

    private function log(Request $request, string $action, CollectionRoute $route, string $message): void
    {
        $this->history->log($request->user(), [
            'actionType' => $action, 'targetType' => 'Route', 'targetId' => $route->id,
            'details' => ['route' => $route->route], 'message' => $message,
        ]);
    }
}
