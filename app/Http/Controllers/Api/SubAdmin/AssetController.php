<?php

namespace App\Http\Controllers\Api\SubAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExcelUploadRequest;
use App\Http\Requests\SubAdmin\AssetsReportRequest;
use App\Http\Resources\AssetQuantitiesResource;
use App\Http\Resources\AssetsReportResource;
use App\Models\AssetsReport;
use App\Models\IssuedAsset;
use App\Models\UsedAsset;
use App\Models\User;
use App\Services\AssetInventoryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssetController extends Controller
{
    public function __construct(private AssetInventoryService $assets) {}

    public function store(AssetsReportRequest $request): JsonResponse
    {
        return response()->json([
            'message' => 'New asset record created and UsedAssets updated successfully ✅',
            'data' => new AssetsReportResource($this->assets->add($this->subAdmin($request), $request->all())),
        ]);
    }

    public function update(AssetsReportRequest $request): JsonResponse
    {
        return response()->json([
            'message' => 'Assets record updated successfully ✅',
            'data' => new AssetsReportResource($this->assets->update($this->owner($request), $request->all())),
        ]);
    }

    public function upload(ExcelUploadRequest $request): JsonResponse
    {
        $result = $this->assets->import($this->subAdmin($request), $request->file('file'));
        $merged = $result['merged'] ? ' '.count($result['merged']).' repeated VLC Code + RT No row(s) were merged, keeping the last value for each.' : '';
        $skipped = $result['skipped'] ? ' '.count($result['skipped']).' blank row(s) were ignored.' : '';

        return response()->json([
            'message' => "Assets Excel upload finished. {$result['inserted']} inserted, {$result['updated']} updated.{$merged}{$skipped}",
            ...$result,
            'detailedErrors' => [],
        ]);
    }

    /** GET get-assets-report (with search) and get-uploaded-assets-report */
    public function index(Request $request): JsonResponse
    {
        $page = max((int) $request->query('page', 1), 1);
        $limit = max((int) $request->query('limit', 10), 1);
        $search = trim((string) $request->query('search', ''));
        $query = $this->visible($request)
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($w) => $w->where('vlc_code', 'like', $like)->orWhere('vlc_name', 'like', $like));
            });
        $total = (clone $query)->count();

        return response()->json([
            'message' => 'Assets reports fetched successfully ✅',
            'data' => AssetsReportResource::collection(
                $query->with($this->subAdminOrAll($request) ? 'history' : ['history', 'uploader'])->orderByDesc('uploaded_on')->orderByDesc('id')->skip(($page - 1) * $limit)->take($limit)->get(),
            ),
            'currentPage' => $page,
            'totalPages' => (int) ceil($total / $limit),
            'totalReports' => $total,
        ]);
    }

    /** Asset records of one VLC, whoever created them. */
    public function byVlcCode(Request $request): JsonResponse
    {
        $code = trim((string) $request->query('vlcCode', ''));
        if ($code === '') {
            return response()->json(['message' => 'vlcCode is required.'], 400);
        }
        $records = AssetsReport::with('history')->where('vlc_code', $code)->orderBy('rt_no')->get();

        return response()->json([
            'message' => $records->isNotEmpty() ? 'Asset record(s) fetched successfully.' : 'No asset record exists for this VLC yet.',
            'data' => $records->first() ? new AssetsReportResource($records->first()) : null,
            'records' => AssetsReportResource::collection($records),
        ]);
    }

    public function issued(Request $request): JsonResponse
    {
        $me = $this->subAdmin($request)->id;
        $issued = IssuedAsset::with('history')->where('sub_admin_id', $me)->first();
        if (! $issued) {
            return response()->json(['message' => 'Assets are not yet issued to this SubAdmin'], 404);
        }
        $used = UsedAsset::with('history')->where('sub_admin_id', $me)->first();

        return response()->json([
            'message' => 'Issued assets report fetched successfully.',
            'data' => new AssetQuantitiesResource($issued),
            'usedAssets' => $used ? new AssetQuantitiesResource($used) : null,
        ]);
    }

    /** An Admin editing from the "all Sub Admins" list: the stock is that of the record's Sub Admin. */
    private function owner(Request $request): User
    {
        return $this->subAdminOrAll($request)
            ?? AssetsReport::where('vlc_code', trim((string) $request->input('vlcCode')))->where('rt_no', trim((string) $request->input('rtNo')))->first()?->uploader
            ?? $this->subAdmin($request);
    }

    /** The Sub Admin's reports; for an Admin also everyone's, and the deleted ones. */
    private function visible(Request $request): Builder
    {
        $subAdmin = $this->subAdminOrAll($request);

        return AssetsReport::query()->when($this->wantsDeleted($request), fn (Builder $q) => $q->onlyTrashed())
            ->when($subAdmin, fn (Builder $q) => $q->where('uploaded_by', $subAdmin->id));
    }
}
