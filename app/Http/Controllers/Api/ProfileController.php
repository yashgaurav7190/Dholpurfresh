<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/{admin,sub-admin,supervisor}/get-profile-details
 */
class ProfileController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user()->load('supervisorRoutes');

        return response()->json([
            'message' => "{$user->role->value} profile fetched successfully.",
            'profile' => new UserResource($user),
        ]);
    }
}
