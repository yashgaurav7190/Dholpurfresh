<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\HistoryResource;
use App\Models\History;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/admin/history (everything) and /api/sub-admin/history (own
 * actions plus events about own resources).
 */
class HistoryController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query('page', 1));
        $limit = min(200, max(1, (int) $request->query('limit', 50)));
        $user = $request->user();

        $query = History::query()
            ->when($request->query('actorId'), fn ($q, $v) => $q->where('actor_id', $v))
            ->when($request->query('actorRole'), fn ($q, $v) => $q->where('actor_role', $v))
            ->when($request->query('targetType'), fn ($q, $v) => $q->where('target_type', $v))
            ->when($request->query('actionType'), fn ($q, $v) => $q->where('action_type', $v))
            ->when(! $user->can('history.view-all'), fn (Builder $q) => $q->where(
                fn ($w) => $w->where('actor_id', $user->id)->orWhere('sub_admin_id', $user->id),
            ))
            ->when(trim((string) $request->query('search', '')), function (Builder $q, string $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('message', 'like', $like)
                    ->orWhere('action_type', 'like', $like)
                    ->orWhere('target_type', 'like', $like));
            });

        $total = (clone $query)->count();
        $events = $query->orderByDesc('created_at')->orderByDesc('id')
            ->skip(($page - 1) * $limit)->take($limit)->get();

        return response()->json([
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'events' => HistoryResource::collection($events),
        ]);
    }
}
