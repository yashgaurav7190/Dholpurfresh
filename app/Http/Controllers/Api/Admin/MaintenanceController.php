<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceSetting;
use App\Services\HistoryLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MaintenanceController extends Controller
{
    public function __construct(private HistoryLogger $history) {}

    public function status(): JsonResponse
    {
        return response()->json(['isMaintenanceMode' => MaintenanceSetting::enabled()]);
    }

    public function enable(Request $request): JsonResponse
    {
        return $this->set($request, true);
    }

    public function disable(Request $request): JsonResponse
    {
        return $this->set($request, false);
    }

    private function set(Request $request, bool $on): JsonResponse
    {
        MaintenanceSetting::set($on);
        $this->history->log($request->user(), [
            'actionType' => 'UPDATE', 'targetType' => 'Maintenance',
            'details' => ['isMaintenanceMode' => $on],
            'message' => 'Maintenance mode '.($on ? 'enabled' : 'disabled').'.',
        ]);

        return response()->json(['message' => 'Maintenance mode '.($on ? 'enabled' : 'disabled').' successfully.']);
    }
}
