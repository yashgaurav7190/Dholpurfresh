<?php

namespace App\Http\Controllers\Api\SubAdmin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\MilkReport;
use App\Models\SupervisorRoute;
use App\Models\User;
use App\Services\VendorActivityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private VendorActivityService $activity) {}

    public function __invoke(Request $request): JsonResponse
    {
        $me = $request->user();
        $this->activity->disableInactiveFor($me->id);

        $sup = User::ofRole(Role::Supervisor)->onboardedBy($me->id)->where('deleted', false)
            ->selectRaw('COUNT(*) AS total, SUM(disabled = 0) AS active, SUM(disabled = 1) AS inactive')->first();
        $ven = User::ofRole(Role::Vendor)->onboardedBy($me->id)->where('deleted', false)
            ->selectRaw('COUNT(*) AS total, SUM(disabled = 0) AS active, SUM(disabled = 1) AS inactive')->first();

        $vendorCodes = User::ofRole(Role::Vendor)->onboardedBy($me->id)->whereNotNull('vendor_id')->pluck('vendor_id');

        $routes = User::ofRole(Role::Vendor)->onboardedBy($me->id)->whereNotNull('route')->where('route', '!=', '')->distinct()->pluck('route')
            ->merge(SupervisorRoute::whereHas('user', fn ($q) => $q->where('role', Role::Supervisor->value)->where('onboarded_by', $me->id))->distinct()->pluck('route'))
            ->unique();

        $milkWeightSum = 0.0;
        $today = ['Morning' => 0.0, 'Evening' => 0.0];
        if ($vendorCodes->isNotEmpty()) {
            $milkWeightSum = (float) MilkReport::enabled()->whereIn('vlc_uploader_code', $vendorCodes)->sum('milk_weight_ltr');
            MilkReport::enabled()->whereIn('vlc_uploader_code', $vendorCodes)
                ->whereDate('doc_date', today()->toDateString())
                ->whereIn('shift', ['Morning', 'Evening'])
                ->selectRaw('shift, SUM(milk_weight_ltr) AS total')->groupBy('shift')->get()
                ->each(function ($row) use (&$today) {
                    $today[$row->shift] = (float) $row->total;
                });
        }

        return response()->json([
            'message' => 'Dashboard details fetched successfully.',
            'allSupervisorCount' => (int) $sup->total,
            'activeSupervisorCount' => (int) $sup->active,
            'inactiveSupervisorCount' => (int) $sup->inactive,
            'activeVendorsCount' => (int) $ven->active,
            'inactiveVendorsCount' => (int) $ven->inactive,
            'allVendorsCount' => (int) $ven->total,
            'allRoutesCount' => $routes->count(),
            'milkWeightSum' => $milkWeightSum,
            'totalmilkWeightSum' => (float) MilkReport::enabled()->where('uploaded_by', $me->id)->sum('milk_weight_ltr'),
            'milkWeightSumTodayMorning' => $today['Morning'],
            'milkWeightSumTodayEvening' => $today['Evening'],
            'milkWeightSumToday' => $today['Morning'] + $today['Evening'],
        ]);
    }

    public function autoDisable(Request $request): JsonResponse
    {
        return response()->json([
            'message' => 'Inactive vendors disabled successfully.',
            ...$this->activity->disableInactiveFor($request->user()->id),
        ]);
    }
}
