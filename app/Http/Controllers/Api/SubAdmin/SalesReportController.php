<?php

namespace App\Http\Controllers\Api\SubAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExcelUploadRequest;
use App\Http\Requests\SubAdmin\StoreSalesReportRequest;
use App\Http\Requests\SubAdmin\UpdateSalesReportRequest;
use App\Http\Resources\SalesReportResource;
use App\Models\SalesReport;
use App\Services\RecordStateService;
use App\Services\SalesReportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesReportController extends Controller
{
    public function __construct(private SalesReportService $sales) {}

    public function upload(ExcelUploadRequest $request): JsonResponse
    {
        $rows = $this->sales->import($this->subAdmin($request), $request->file('file'));

        return response()->json([
            'message' => 'Sales Report Excel data extracted & saved successfully ✅',
            'rows' => SalesReportResource::collection($rows),
            'rowsLength' => count($rows),
        ]);
    }

    public function store(StoreSalesReportRequest $request): JsonResponse
    {
        return response()->json([
            'message' => 'Sales report added successfully ✅',
            'report' => new SalesReportResource($this->sales->create($this->subAdmin($request), $request->validated())),
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $page = max((int) $request->query('page', 1), 1);
        $limit = max((int) $request->query('limit', 10), 1);
        $query = $this->sales->filtered($this->visible($request), $request->only(['startDate', 'endDate', 'search']));
        $total = (clone $query)->count();

        return response()->json([
            'message' => 'Sales reports fetched successfully ✅',
            'data' => SalesReportResource::collection(
                $query->with($this->subAdminOrAll($request) ? 'history' : ['history', 'uploader'])->orderByDesc('uploaded_on')->orderBy('id')->skip(($page - 1) * $limit)->take($limit)->get(),
            ),
            'currentPage' => $page,
            'totalPages' => (int) ceil($total / $limit),
            'totalReports' => $total,
        ]);
    }

    public function update(UpdateSalesReportRequest $request, SalesReport $salesReport): JsonResponse
    {
        $this->authorize('modify', $salesReport);

        return response()->json([
            'message' => 'Sales report updated successfully. History entry created.',
            'data' => new SalesReportResource($this->sales->update($salesReport, $request->validated())),
        ]);
    }

    public function destroy(Request $request, SalesReport $salesReport, RecordStateService $records): JsonResponse
    {
        $this->authorize('modify', $salesReport);
        $data = (new SalesReportResource($salesReport->load('history')))->resolve();
        $records->delete($request->user(), $salesReport);

        return response()->json(['message' => 'Sales report deleted successfully ✅', 'data' => $data]);
    }

    /** The Sub Admin's reports; for an Admin also everyone's, and the deleted ones. */
    private function visible(Request $request): Builder
    {
        $subAdmin = $this->subAdminOrAll($request);

        return SalesReport::query()->when($this->wantsDeleted($request), fn (Builder $q) => $q->onlyTrashed())
            ->when($subAdmin, fn (Builder $q) => $q->where('uploaded_by', $subAdmin->id));
    }
}
