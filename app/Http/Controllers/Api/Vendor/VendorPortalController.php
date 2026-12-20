<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Resources\AssetsReportResource;
use App\Models\AssetsReport;
use App\Models\MilkReport;
use App\Models\SalesReport;
use App\Services\MilkReportService;
use App\Support\Json;
use App\Support\RouteValue;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A vendor's own data, matched by vendor_id (the VLC code on reports).
 * Used by the vendor mobile/API client; there is no vendor web screen.
 */
class VendorPortalController extends Controller
{
    public function profile(Request $request): JsonResponse
    {
        $v = $request->user();

        return response()->json(['success' => true, 'data' => [
            '_id' => $v->id, 'name' => $v->name, 'email' => $v->email, 'phoneNo' => $v->phone_no,
            'address' => ['addressLine' => $v->address_line, 'city' => $v->city, 'state' => $v->state, 'pincode' => $v->pincode],
            'vendorId' => $v->vendor_id, 'route' => RouteValue::present($v->route), 'onboardedBy' => $v->onboarded_by,
            'createdAt' => Json::iso($v->created_at), 'updatedAt' => Json::iso($v->updated_at),
        ]]);
    }

    public function milk(Request $request): JsonResponse
    {
        $query = MilkReport::enabled()->with('history')->where('vlc_uploader_code', $request->user()->vendor_id);
        if (($s = $request->query('startDate')) && ($e = $request->query('endDate'))) {
            try {
                $query->whereBetween('doc_date', [CarbonImmutable::parse($s)->toDateString(), CarbonImmutable::parse($e)->toDateString()]);
            } catch (\Throwable) {
                return response()->json(['success' => false, 'message' => 'Invalid startDate or endDate format. Use YYYY-MM-DD.'], 400);
            }
        }
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $date = MilkReportService::normalizeSearchDate($search);
            $query->where(fn ($q) => $q->where('shift', 'like', $like)->orWhere('vlc_name', 'like', $like)
                ->orWhereRaw('CAST(milk_weight_ltr AS CHAR) LIKE ?', [$like])
                ->orWhereRaw('CAST(fat_percentage AS CHAR) LIKE ?', [$like])
                ->orWhereRaw('CAST(snf_percentage AS CHAR) LIKE ?', [$like])
                ->when($date, fn ($w) => $w->orWhereDate('doc_date', $date)));
        }

        // Latest date first; Morning before Evening on the same date.
        $query->orderByDesc('doc_date')->orderByRaw("CASE LOWER(shift) WHEN 'morning' THEN 0 WHEN 'evening' THEN 1 ELSE 2 END");

        return $this->page($request, $query, fn ($r) => [
            'docDate' => $r->doc_date->format('d-m-Y'), 'shift' => $r->shift, 'vlcUploaderCode' => $r->vlc_uploader_code,
            'vlcName' => $r->vlc_name, 'milkWeightLtr' => $r->milk_weight_ltr, 'fatPercentage' => $r->fat_percentage,
            'snfPercentage' => $r->snf_percentage, 'edited' => $r->edited,
            'history' => $r->history->map(fn ($h) => [
                'DOC DATE' => $h->doc_date?->format('d-m-Y') ?? '', 'SHIFT' => $h->shift ?? '', 'VLC CODE' => $h->vlc_uploader_code ?? '',
                'VLC NAME' => $h->vlc_name ?? '', 'MILK WEIGHT (Ltr)' => $h->milk_weight_ltr ?? '', 'FAT %' => $h->fat_percentage ?? '',
                'SNF %' => $h->snf_percentage ?? '', 'EDITED ON' => $h->edited_on?->format('d-m-Y') ?? '',
            ])->all(),
        ]);
    }

    public function sales(Request $request): JsonResponse
    {
        $query = SalesReport::enabled()->with('history')->where('vlc_uploader_code', $request->user()->vendor_id);
        if (($s = $request->query('startDate')) && ($e = $request->query('endDate'))) {
            $query->whereBetween('doc_date', [CarbonImmutable::parse($s)->toDateString(), CarbonImmutable::parse($e)->toDateString()]);
        }
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $date = MilkReportService::normalizeSearchDate($search);
            $query->where(fn ($q) => $q->where('item_code', 'like', $like)->orWhere('item_name', 'like', $like)
                ->orWhereRaw('CAST(quantity AS CHAR) LIKE ?', [$like])
                ->when($date, fn ($w) => $w->orWhereDate('doc_date', $date)));
        }

        return $this->page($request, $query->orderByDesc('doc_date'), fn ($r) => [
            'docDate' => $r->doc_date->toDateString(), 'vlcUploaderCode' => $r->vlc_uploader_code, 'itemCode' => $r->item_code,
            'itemName' => $r->item_name, 'quantity' => $r->quantity, 'edited' => $r->edited,
            'history' => $r->history->map(fn ($h) => [
                'DOC DATE' => $h->doc_date?->toDateString() ?? '', 'VLC CODE' => $h->vlc_uploader_code ?? '', 'ITEM CODE' => $h->item_code ?? '',
                'ITEM NAME' => $h->item_name ?? '', 'QUANTITY' => $h->quantity ?? '', 'EDITED ON' => $h->edited_on?->toDateString() ?? '',
            ])->all(),
        ]);
    }

    public function assets(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => AssetsReportResource::collection(AssetsReport::enabled()->with('history')->where('vlc_code', $request->user()->vendor_id)->get()),
        ]);
    }

    private function page(Request $request, $query, callable $map): JsonResponse
    {
        $page = max((int) $request->query('page', 1), 1);
        $limit = max((int) $request->query('limit', 20), 1);
        $total = (clone $query)->count();

        return response()->json([
            'success' => true,
            'data' => $query->skip(($page - 1) * $limit)->take($limit)->get()->map($map)->values(),
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => $total, 'totalPages' => (int) ceil($total / $limit)],
        ]);
    }
}
