<?php

namespace App\Http\Controllers\Api\SubAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SubAdmin\UseFixedInventoryRequest;
use App\Http\Resources\FixedInventoryResource;
use App\Services\FixedInventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FixedInventoryController extends Controller
{
    public function __construct(private FixedInventoryService $inventory) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => new FixedInventoryResource($this->inventory->forSubAdmin($this->subAdmin($request)->id))]);
    }

    public function use(UseFixedInventoryRequest $request): JsonResponse
    {
        $inventory = $this->inventory->use($this->subAdmin($request), $request->input('itemName'), (int) $request->input('quantity'), (string) $request->input('note', ''), $request->user());

        return response()->json(['message' => 'Fixed Inventory usage recorded.', 'data' => new FixedInventoryResource($inventory)]);
    }
}
