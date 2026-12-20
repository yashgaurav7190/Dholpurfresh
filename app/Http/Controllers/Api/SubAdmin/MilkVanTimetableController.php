<?php

namespace App\Http\Controllers\Api\SubAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExcelUploadRequest;
use App\Http\Requests\SubAdmin\UpdateTimetableRowRequest;
use App\Http\Resources\MilkVanTimetableResource;
use App\Models\MilkVanTimetable;
use App\Services\MilkVanTimetableService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MilkVanTimetableController extends Controller
{
    public function __construct(private MilkVanTimetableService $timetables) {}

    public function show(Request $request): JsonResponse
    {
        $timetable = MilkVanTimetable::with(['rows' => fn ($q) => $this->wantsDeleted($request) ? $q->onlyTrashed() : $q])
            ->where('sub_admin_id', $this->subAdmin($request)->id)->first();

        return response()->json(['timetable' => $timetable ? new MilkVanTimetableResource($timetable) : null]);
    }

    public function upload(ExcelUploadRequest $request): JsonResponse
    {
        return response()->json([
            'message' => 'Milk van timetable uploaded successfully.',
            'timetable' => new MilkVanTimetableResource($this->timetables->upload($this->subAdmin($request), $request->file('file'))),
        ]);
    }

    public function updateRow(UpdateTimetableRowRequest $request, string $routeNumber): JsonResponse
    {
        return response()->json([
            'message' => 'Timetable row updated.',
            'timetable' => new MilkVanTimetableResource($this->timetables->updateRow($this->subAdmin($request), trim($routeNumber), $request->input('row'))),
        ]);
    }

    public function deleteRow(Request $request, string $routeNumber): JsonResponse
    {
        return response()->json([
            'message' => 'Timetable row deleted.',
            'timetable' => new MilkVanTimetableResource($this->timetables->deleteRow($this->subAdmin($request), trim($routeNumber))),
        ]);
    }
}
