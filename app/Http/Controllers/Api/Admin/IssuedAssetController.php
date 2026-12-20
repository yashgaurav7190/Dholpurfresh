<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IssuedAssetsRequest;
use App\Http\Resources\AssetQuantitiesResource;
use App\Models\IssuedAsset;
use App\Models\UsedAsset;
use App\Services\IssuedAssetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IssuedAssetController extends Controller
{
    public function __construct(private IssuedAssetService $issued) {}

    /** GET /api/admin/get-all-issued-assets-report?page&limit */
    public function index(Request $request): JsonResponse
    {
        $limit = max(1, (int) $request->query('limit', 10));
        $page = max(1, (int) $request->query('page', 1));
        $paginator = IssuedAsset::with(['subAdmin', 'history'])->when($this->wantsDeleted($request), fn ($q) => $q->onlyTrashed())->orderBy('id')->paginate($limit, ['*'], 'page', $page);

        if ($paginator->total() === 0) {
            return response()->json(['message' => 'No issued assets reports found.', 'data' => [], 'totalPages' => 0, 'currentPage' => $page], 404);
        }

        return response()->json([
            'message' => 'Issued assets reports fetched successfully.',
            'data' => AssetQuantitiesResource::collection($paginator->items()),
            'totalPages' => $paginator->lastPage(),
            'currentPage' => $page,
            'totalReports' => $paginator->total(),
        ]);
    }

    /** GET /api/admin/get-issued-assets-report?subAdminId= */
    public function show(Request $request): JsonResponse
    {
        $subAdminId = (int) $request->query('subAdminId');
        if (! $subAdminId) {
            return response()->json(['message' => 'subAdminId is required to fetch a specific report.'], 400);
        }
        $issued = IssuedAsset::with('history')->where('sub_admin_id', $subAdminId)->first();
        if (! $issued) {
            return response()->json(['message' => 'No issued assets report found for this sub-admin.']);
        }
        $used = UsedAsset::with('history')->where('sub_admin_id', $subAdminId)->first();

        return response()->json([
            'message' => 'Issued assets report fetched successfully.',
            'data' => new AssetQuantitiesResource($issued),
            'usedAssetsOfSubAdmin' => $used ? new AssetQuantitiesResource($used) : null,
        ]);
    }

    public function store(IssuedAssetsRequest $request): JsonResponse
    {
        $issued = $this->issued->create($request->user(), (int) $request->input('subAdminId'), $request->validated());

        return response()->json(['message' => 'Issued assets added successfully.', 'data' => new AssetQuantitiesResource($issued)], 201);
    }

    public function update(IssuedAssetsRequest $request): JsonResponse
    {
        $issued = IssuedAsset::find((int) $request->input('_id'));
        if (! $issued) {
            return response()->json(['message' => 'Issued assets report not found.'], 404);
        }
        $issued = $this->issued->update($request->user(), $issued, $request->validated());

        return response()->json(['message' => 'Issued assets updated successfully.', 'data' => new AssetQuantitiesResource($issued)]);
    }
}
