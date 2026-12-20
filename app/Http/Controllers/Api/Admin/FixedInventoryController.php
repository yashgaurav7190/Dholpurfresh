<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IssueFixedInventoryRequest;
use App\Http\Requests\Admin\UploadFixedInventoryRequest;
use App\Http\Resources\FixedInventoryResource;
use App\Services\FixedInventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FixedInventoryController extends Controller
{
    public function __construct(private FixedInventoryService $inventory) {}

    public function show(Request $request): JsonResponse
    {
        $subAdminId = (int) $request->query('subAdminId');
        if (! $subAdminId) {
            return response()->json(['message' => 'subAdminId is required.'], 400);
        }

        return response()->json(['data' => new FixedInventoryResource($this->inventory->forSubAdmin($subAdminId, $this->wantsDeleted($request)))]);
    }

    public function issue(IssueFixedInventoryRequest $request): JsonResponse
    {
        $inventory = $this->inventory->issue($request->user(), (int) $request->input('subAdminId'), $request->input('items'));

        return response()->json(['message' => 'Fixed Inventory issued successfully.', 'data' => new FixedInventoryResource($inventory)]);
    }

    public function upload(UploadFixedInventoryRequest $request): JsonResponse
    {
        $inventory = $this->inventory->upload($request->user(), (int) $request->input('subAdminId'), $request->file('file'));

        return response()->json(['message' => 'Fixed Inventory uploaded successfully.', 'data' => new FixedInventoryResource($inventory)]);
    }
}
