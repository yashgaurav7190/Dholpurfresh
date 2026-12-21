<?php

namespace App\Http\Controllers\Api\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\VendorActivityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Super Admin: actions on all vendors at once. */
class VendorController extends Controller
{
    /** POST /api/super-admin/vendors/enable-all */
    public function enableAll(Request $request, VendorActivityService $activity): JsonResponse
    {
        $count = $activity->enableAll($request->user());

        return response()->json([
            'message' => $count === 0 ? 'All vendors are already enabled.' : "{$count} vendor(s) enabled.",
            'enabledCount' => $count,
        ]);
    }
}
