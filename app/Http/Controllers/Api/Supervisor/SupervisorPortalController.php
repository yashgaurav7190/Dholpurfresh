<?php

namespace App\Http\Controllers\Api\Supervisor;

use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\AssetsReportResource;
use App\Http\Resources\MilkReportResource;
use App\Http\Resources\SalesReportResource;
use App\Http\Resources\UserResource;
use App\Models\AssetsReport;
use App\Models\MilkReport;
use App\Models\SalesReport;
use App\Models\User;
use App\Support\RouteValue;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * A supervisor sees the vendors under them. Vendors of the same SubAdmin that
 * are not linked to any supervisor yet are still shown by route.
 */
class SupervisorPortalController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $me = $request->user()->load('supervisorRoutes');
        $codes = $this->scope($me)->pluck('vendor_id')->filter();

        return response()->json([
            'message' => 'Dashboard details fetched successfully.',
            'allVendorsCount' => $this->scope($me)->count(),
            'milkWeightSum' => $codes->isEmpty() ? 0 : (float) MilkReport::enabled()->whereIn('vlc_uploader_code', $codes)->sum('milk_weight_ltr'),
            'supervisorProfile' => new UserResource($me),
            'supervisorRoutes' => array_map([RouteValue::class, 'present'], $me->supervisorRouteValues()),
        ]);
    }

    /** GET get-milk-reports?startDate&endDate — totals only. */
    public function milkSummary(Request $request): JsonResponse
    {
        $codes = $this->scope($request->user())->pluck('vendor_id')->filter();
        if ($codes->isEmpty()) {
            return response()->json(['message' => 'No vendors found for this supervisor.', 'milkWeightSum' => 0, 'total' => 0]);
        }
        $row = $this->dated(MilkReport::enabled()->whereIn('vlc_uploader_code', $codes), $request)
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(milk_weight_ltr),0) AS w')->first();

        return response()->json(['message' => 'Milk reports fetched successfully.', 'milkWeightSum' => (float) $row->w, 'total' => (int) $row->n]);
    }

    /** GET get-all-vendors?page&limit&search (no limit = all). */
    public function vendors(Request $request): JsonResponse
    {
        return $this->vendorList($request, $this->scope($request->user()));
    }

    /** GET get-all-vendors-by-routes?route=&page&limit&search */
    public function vendorsByRoute(Request $request): JsonResponse
    {
        $route = $request->query('route');
        if ($route === null || $route === '') {
            return response()->json(['message' => 'Route parameter is required in query.'], 400);
        }
        $route = RouteValue::normalize($route);
        if (! in_array($route, $request->user()->supervisorRouteValues(), true)) {
            return response()->json(['message' => 'This route is not assigned to you.'], 403);
        }

        return $this->vendorList($request, $this->scope($request->user())->where('route', $route));
    }

    /** GET vendor/{vendorId}/reports?startDate&endDate */
    public function vendorReports(Request $request, string $vendorId): JsonResponse
    {
        $vendor = $this->scope($request->user())->where('vendor_id', $vendorId)->first();
        if (! $vendor) {
            return response()->json(['message' => 'Vendor not found'], 404);
        }

        $start = $request->query('startDate') ? CarbonImmutable::parse($request->query('startDate'))->startOfDay() : null;
        $end = $request->query('endDate') ? CarbonImmutable::parse($request->query('endDate'))->startOfDay() : null;
        $start ??= $end;
        $end ??= $start;
        if ($start && $end && $start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        $milkQ = MilkReport::enabled()->where('vlc_uploader_code', $vendorId);
        $salesQ = SalesReport::enabled()->where('vlc_uploader_code', $vendorId);
        if ($start) {
            $milkQ->whereBetween('doc_date', [$start->toDateString(), $end->toDateString()]);
            $salesQ->whereBetween('doc_date', [$start->toDateString(), $end->toDateString()]);
        }
        $milk = $milkQ->with('history')->orderByDesc('doc_date')->get();
        $sales = $salesQ->with('history')->orderByDesc('doc_date')->get();
        $assets = AssetsReport::enabled()->with('history')->where('vlc_code', $vendorId)->orderByDesc('uploaded_on')->get();

        if (! $start && $milk->isNotEmpty()) {
            $start = CarbonImmutable::parse($milk->min('doc_date'));
            $end = CarbonImmutable::parse($milk->max('doc_date'));
        }

        $daily = [];
        if ($start) {
            for ($d = $start; $d->lte($end); $d = $d->addDay()) {
                $daily[$d->toDateString()] = ['date' => $d->toDateString(), 'MORNING' => 0.0, 'EVENING' => 0.0];
            }
            foreach ($milk as $r) {
                $key = $r->doc_date->toDateString();
                $shift = strtoupper($r->shift);
                if (isset($daily[$key][$shift])) {
                    $daily[$key][$shift] += $r->milk_weight_ltr;
                }
            }
        }

        return response()->json([
            'message' => 'Vendor reports fetched successfully',
            'vendor' => ['_id' => $vendor->id, 'name' => $vendor->name, 'email' => $vendor->email, 'phoneNo' => $vendor->phone_no, 'route' => RouteValue::present($vendor->route), 'vendorId' => $vendor->vendor_id],
            'milkReports' => $milk->map(fn ($r) => [
                'DOC DATE' => $r->doc_date->toDateString(), 'SHIFT' => $r->shift, 'VLC CODE' => $r->vlc_uploader_code,
                'VLC NAME' => $r->vlc_name, 'MILK WEIGHT (Ltr)' => $r->milk_weight_ltr, 'FAT %' => $r->fat_percentage,
                'SNF %' => $r->snf_percentage, 'edited' => $r->edited,
                'history' => $r->history->map(fn ($h) => [
                    'DOC DATE' => $h->doc_date?->toDateString() ?? '', 'SHIFT' => $h->shift ?? '', 'VLC CODE' => $h->vlc_uploader_code ?? '',
                    'VLC NAME' => $h->vlc_name ?? '', 'MILK WEIGHT (Ltr)' => $h->milk_weight_ltr ?? '', 'FAT %' => $h->fat_percentage ?? '',
                    'SNF %' => $h->snf_percentage ?? '', 'EDITED ON' => $h->edited_on?->toDateString() ?? '',
                ])->all(),
            ])->values(),
            'salesReports' => $sales->map(fn ($r) => [
                'DOC DATE' => $r->doc_date->toDateString(), 'VLC CODE' => $r->vlc_uploader_code, 'ITEM CODE' => $r->item_code,
                'ITEM NAME' => $r->item_name, 'QUANTITY' => $r->quantity, 'edited' => $r->edited,
                'history' => $r->history->map(fn ($h) => [
                    'DOC DATE' => $h->doc_date?->toDateString() ?? '', 'VLC CODE' => $h->vlc_uploader_code ?? '', 'ITEM CODE' => $h->item_code ?? '',
                    'ITEM NAME' => $h->item_name ?? '', 'QUANTITY' => $h->quantity ?? '', 'EDITED ON' => $h->edited_on?->toDateString() ?? '',
                ])->all(),
            ])->values(),
            'assetsReports' => AssetsReportResource::collection($assets),
            'totalMilkQuantity' => (float) $milk->sum('milk_weight_ltr'),
            'avgSNF' => $milk->isEmpty() ? 0 : (float) $milk->avg('snf_percentage'),
            'avgFAT' => $milk->isEmpty() ? 0 : (float) $milk->avg('fat_percentage'),
            'dateRange' => $start ? ['startingDate' => $start->toDateString(), 'endingDate' => $end->toDateString()] : (object) [],
            'eachDayMilkStats' => array_values($daily),
        ]);
    }

    public function uploadedMilk(Request $request): JsonResponse
    {
        return $this->paged($request, MilkReport::enabled()->with('history')->whereIn('vlc_uploader_code', $this->codes($request)), MilkReportResource::class, 'Milk');
    }

    public function uploadedSales(Request $request): JsonResponse
    {
        return $this->paged($request, SalesReport::enabled()->with('history')->whereIn('vlc_uploader_code', $this->codes($request)), SalesReportResource::class, 'Sales');
    }

    public function uploadedAssets(Request $request): JsonResponse
    {
        return $this->paged($request, AssetsReport::enabled()->with('history')->whereIn('vlc_code', $this->codes($request)), AssetsReportResource::class, 'Assets');
    }

    /** Vendors this supervisor may see. */
    private function scope(User $supervisor): Builder
    {
        $supervisor->loadMissing('supervisorRoutes');
        $routes = $supervisor->supervisorRouteValues();
        if ($routes === []) {
            throw new ApiException("Supervisor's route information not found.", 400);
        }
        if (! $supervisor->onboarded_by) {
            throw new ApiException("Supervisor's onboardedBy information not found.", 400);
        }

        return User::ofRole(Role::Vendor)->onboardedBy($supervisor->onboarded_by)->where('deleted', false)
            ->where(fn (Builder $q) => $q->where('supervisor_user_id', $supervisor->id)
                ->orWhere(fn (Builder $w) => $w->whereNull('supervisor_user_id')->whereIn('route', $routes)));
    }

    private function codes(Request $request): Collection
    {
        return $this->scope($request->user())->whereNotNull('vendor_id')->pluck('vendor_id');
    }

    private function vendorList(Request $request, Builder $query): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhere('phone_no', 'like', $like)->orWhere('vendor_id', 'like', $like)
                ->orWhere('address_line', 'like', $like)->orWhere('city', 'like', $like)
                ->orWhere('state', 'like', $like)->orWhere('pincode', 'like', $like));
        }

        // Milk totals per vendor in the same query (no N+1).
        $stats = MilkReport::enabled()->selectRaw('vlc_uploader_code, SUM(milk_weight_ltr) AS total_milk, AVG(snf_percentage) AS avg_snf, AVG(fat_percentage) AS avg_fat')
            ->groupBy('vlc_uploader_code');
        $query->leftJoinSub($stats, 'ms', 'ms.vlc_uploader_code', '=', 'users.vendor_id')
            ->select('users.*')
            ->selectRaw('COALESCE(ms.total_milk,0) AS totalMilkQuantity, COALESCE(ms.avg_snf,0) AS avgSNF, COALESCE(ms.avg_fat,0) AS avgFAT')
            ->orderByDesc('users.created_at')->orderByDesc('users.id');

        $limit = (int) $request->query('limit', 0);
        if ($limit > 0) {
            $page = max((int) $request->query('page', 1), 1);
            $total = (clone $query)->toBase()->getCountForPagination();
            $vendors = $query->skip(($page - 1) * $limit)->take($limit)->get();
            $pagination = ['page' => $page, 'limit' => $limit, 'total' => $total, 'totalPages' => (int) ceil($total / $limit)];
        } else {
            $vendors = $query->get();
            $pagination = ['page' => 1, 'limit' => $vendors->count(), 'total' => $vendors->count(), 'totalPages' => 1];
        }

        return response()->json([
            'message' => 'Vendors fetched successfully.',
            'vendors' => UserResource::collection($vendors),
            'pagination' => $pagination,
        ]);
    }

    private function dated(Builder $q, Request $request): Builder
    {
        if ($request->query('startDate')) {
            $q->whereDate('doc_date', '>=', CarbonImmutable::parse($request->query('startDate'))->toDateString());
        }
        if ($request->query('endDate')) {
            $q->whereDate('doc_date', '<=', CarbonImmutable::parse($request->query('endDate'))->toDateString());
        }

        return $q;
    }

    private function paged(Request $request, Builder $query, string $resource, string $label): JsonResponse
    {
        $page = max((int) $request->query('page', 1), 1);
        $limit = max((int) $request->query('limit', 10), 1);
        $total = (clone $query)->count();

        return response()->json([
            'message' => "{$label} reports fetched successfully ✅",
            'data' => $resource::collection($query->orderByDesc('uploaded_on')->orderByDesc('id')->skip(($page - 1) * $limit)->take($limit)->get()),
            'currentPage' => $page,
            'totalPages' => (int) ceil($total / $limit),
            'totalReports' => $total,
        ]);
    }
}
