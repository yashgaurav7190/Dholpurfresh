<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ZoneRequest;
use App\Models\Zone;
use App\Services\HistoryLogger;
use App\Services\RecordStateService;
use App\Support\Json;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Master zone list. A zone in use cannot be deleted, because every Sub Admin
 * must keep at least one zone.
 */
class ZoneController extends Controller
{
    public function __construct(private HistoryLogger $history) {}

    public function index(Request $request): JsonResponse
    {
        $zones = Zone::withCount(['subAdmins' => fn ($q) => $q->where('deleted', false)])
            ->when($this->wantsDeleted($request), fn ($q) => $q->onlyTrashed())->get()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return response()->json([
            'message' => 'Zones fetched successfully.',
            'zones' => $zones->map(fn (Zone $z) => $this->present($z)),
        ]);
    }

    public function store(ZoneRequest $request): JsonResponse
    {
        $name = $request->validated('name');
        if (Zone::onlyTrashed()->where('name', $name)->exists()) {
            return response()->json(['message' => 'This zone was deleted earlier. Turn on "Show deleted" and restore it.'], 409);
        }
        if (Zone::where('name', $name)->exists()) {
            return response()->json(['message' => 'This zone already exists.'], 409);
        }
        $zone = Zone::create(['name' => $name]);
        $this->log($request, 'CREATE', $zone, 'Zone added by admin.');

        return response()->json(['message' => 'Zone added successfully.', 'zone' => $this->present($zone)], 201);
    }

    public function update(ZoneRequest $request, Zone $zone): JsonResponse
    {
        $name = $request->validated('name');
        if (Zone::withTrashed()->where('name', $name)->whereKeyNot($zone->id)->exists()) {
            return response()->json(['message' => 'Another zone with this name already exists.'], 409);
        }
        $zone->update(['name' => $name]);
        $this->log($request, 'UPDATE', $zone, 'Zone updated by admin.');

        return response()->json(['message' => 'Zone updated successfully.', 'zone' => $this->present($zone)]);
    }

    public function destroy(Request $request, Zone $zone, RecordStateService $records): JsonResponse
    {
        $records->delete($request->user(), $zone);

        return response()->json(['message' => 'Zone deleted successfully.']);
    }

    private function present(Zone $zone): array
    {
        return [
            '_id' => $zone->id,
            'name' => $zone->name,
            'subAdminCount' => (int) ($zone->sub_admins_count ?? $zone->subAdmins()->where('deleted', false)->count()),
            'disabled' => (bool) $zone->disabled,
            'deleted' => $zone->deleted_at !== null,
            'createdAt' => Json::iso($zone->created_at),
            'updatedAt' => Json::iso($zone->updated_at),
        ];
    }

    private function log(Request $request, string $action, Zone $zone, string $message): void
    {
        $this->history->log($request->user(), [
            'actionType' => $action, 'targetType' => 'Zone', 'targetId' => $zone->id,
            'details' => ['zone' => $zone->name], 'message' => $message,
        ]);
    }
}
