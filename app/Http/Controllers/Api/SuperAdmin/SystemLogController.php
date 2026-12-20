<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\SystemLogRequest;
use App\Logging\LogFiles;
use Illuminate\Http\JsonResponse;

/** Super Admin: read the dated system logs. */
class SystemLogController extends Controller
{
    public function __construct(private LogFiles $logs) {}

    /** GET /api/super-admin/logs?date= — days with logs, and the files of one day (default: the latest). */
    public function index(SystemLogRequest $request): JsonResponse
    {
        $dates = $this->logs->dates();
        $date = $request->input('date') ?? $dates[0] ?? null;

        return response()->json([
            'dates' => $dates,
            'date' => $date,
            'files' => $date ? $this->logs->files($date) : [],
            'keepDays' => config('dholpur.logs.keep_days'),
        ]);
    }

    /** GET /api/super-admin/logs/entries?date=&module=&level=&search=&page=&limit= */
    public function entries(SystemLogRequest $request): JsonResponse
    {
        return response()->json($this->logs->entries(
            $request->input('date') ?? now()->toDateString(),
            $request->input('module'),
            $request->input('level'),
            trim((string) $request->input('search')),
            $request->integer('page', 1),
            $request->integer('limit', 25),
        ));
    }
}
