<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\HistoryLogger;
use App\Services\QueueMonitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/admin/queue — background jobs, failed jobs and scheduled tasks. */
class QueueController extends Controller
{
    public function __construct(private QueueMonitor $queue, private HistoryLogger $history) {}

    public function index(): JsonResponse
    {
        return response()->json($this->queue->overview());
    }

    public function retry(Request $request, string $uuid): JsonResponse
    {
        $this->queue->retry($uuid);

        return $this->done($request, 'UPDATE', 'The job was put back in the queue.');
    }

    public function retryAll(Request $request): JsonResponse
    {
        return $this->done($request, 'UPDATE', "{$this->queue->retryAll()} failed job(s) put back in the queue.");
    }

    public function forget(Request $request, string $uuid): JsonResponse
    {
        $this->queue->forgetFailed($uuid);

        return $this->done($request, 'DELETE', 'Failed job deleted.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->queue->deleteJob($id);

        return $this->done($request, 'DELETE', 'Job deleted.');
    }

    public function clear(Request $request): JsonResponse
    {
        return $this->done($request, 'DELETE', "{$this->queue->clear()} job(s) deleted.");
    }

    private function done(Request $request, string $action, string $message): JsonResponse
    {
        $this->history->log($request->user(), ['actionType' => $action, 'targetType' => 'Queue', 'message' => $message]);

        return response()->json(['message' => $message]);
    }
}
