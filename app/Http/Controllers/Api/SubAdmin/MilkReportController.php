<?php

namespace App\Http\Controllers\Api\SubAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExcelUploadRequest;
use App\Http\Requests\SubAdmin\BulkDeleteMilkReportsRequest;
use App\Http\Requests\SubAdmin\StoreMilkReportRequest;
use App\Http\Requests\SubAdmin\UpdateMilkReportRequest;
use App\Http\Resources\MilkReportResource;
use App\Models\MilkReport;
use App\Services\MilkReportService;
use App\Services\RecordStateService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MilkReportController extends Controller
{
    public function __construct(private MilkReportService $milk) {}

    public function upload(ExcelUploadRequest $request): JsonResponse
    {
        $rows = $this->milk->import($this->subAdmin($request), $request->file('file'));

        return response()->json([
            'message' => 'Excel data extracted & saved successfully ✅',
            'rows' => MilkReportResource::collection($rows),
            'rowsLength' => count($rows),
        ]);
    }

    public function store(StoreMilkReportRequest $request): JsonResponse
    {
        return response()->json([
            'message' => 'Milk report entry saved successfully.',
            'data' => new MilkReportResource($this->milk->create($this->subAdmin($request), $request->validated())),
        ], 201);
    }

    /** GET get-uploaded-milk-report?page&limit&search&startDate&endDate&shift */
    public function index(Request $request): JsonResponse
    {
        $page = max((int) $request->query('page', 1), 1);
        $limit = max((int) $request->query('limit', 10), 1);
        $filters = $request->only(['startDate', 'endDate', 'shift']);

        $base = $this->milk->filtered($this->visible($request), $filters);
        $summary = (clone $base)->enabled()->selectRaw('COALESCE(SUM(milk_weight_ltr),0) AS w, COALESCE(SUM(fat_percentage),0) AS f, COALESCE(SUM(snf_percentage),0) AS s, COUNT(*) AS n')->first();

        $query = $this->milk->searched($base, (string) $request->query('search', ''));
        $total = (clone $query)->count();
        $reports = $query->with($this->subAdminOrAll($request) ? 'history' : ['history', 'uploader'])->orderByDesc('uploaded_on')->orderBy('id')
            ->skip(($page - 1) * $limit)->take($limit)->get();
        $pages = (int) ceil($total / $limit);

        return response()->json([
            'success' => true,
            'message' => 'Milk reports fetched successfully ✅',
            'data' => MilkReportResource::collection($reports),
            'summary' => [
                'totalMilkWeightLtr' => round((float) $summary->w, 2),
                'totalFatPercentage' => round((float) $summary->f, 2),
                'totalSnfPercentage' => round((float) $summary->s, 2),
                'totalRecords' => (int) $summary->n,
            ],
            'pagination' => [
                'currentPage' => $page,
                'perPage' => $limit,
                'totalReports' => $total,
                'totalPages' => $pages,
                'hasNextPage' => $page < $pages,
                'hasPrevPage' => $page > 1,
            ],
        ]);
    }

    public function update(UpdateMilkReportRequest $request, MilkReport $milkReport): JsonResponse
    {
        $this->authorize('modify', $milkReport);

        return response()->json([
            'message' => 'Milk report updated successfully ✅',
            'data' => new MilkReportResource($this->milk->update($milkReport, $request->validated())),
        ]);
    }

    public function destroy(Request $request, MilkReport $milkReport, RecordStateService $records): JsonResponse
    {
        $this->authorize('modify', $milkReport);
        $data = (new MilkReportResource($milkReport->load('history')))->resolve();
        $records->delete($request->user(), $milkReport);

        return response()->json(['message' => 'Milk report deleted successfully ✅', 'data' => $data]);
    }

    public function bulkDestroy(BulkDeleteMilkReportsRequest $request): JsonResponse
    {
        $date = CarbonImmutable::parse($request->input('date'));
        $shift = $request->input('shift');
        $count = $this->milk->bulkDelete($this->subAdmin($request), $date->toDateString(), $shift);
        if ($count === 0) {
            return response()->json(['message' => 'No milk reports found for the selected date and shift.'], 404);
        }

        return response()->json([
            'message' => "Deleted {$count} milk report(s) for {$date->format('Y-m-d')} ".($shift !== 'All' ? "({$shift})" : '').'.',
            'deletedCount' => $count,
        ]);
    }

    /** The Sub Admin's reports; for an Admin also everyone's, and the deleted ones. */
    private function visible(Request $request): Builder
    {
        $subAdmin = $this->subAdminOrAll($request);

        return MilkReport::query()->when($this->wantsDeleted($request), fn (Builder $q) => $q->onlyTrashed())
            ->when($subAdmin, fn (Builder $q) => $q->where('uploaded_by', $subAdmin->id));
    }
}
