<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Logging\LogFiles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What the Queue page shows: background jobs, failed jobs, scheduled tasks
 * and whether the worker and the scheduler are alive. Job payloads are never
 * returned: a queued email contains the sign-in code.
 */
class QueueMonitor
{
    private const WORKER = 'queue-monitor:worker';

    private const SCHEDULER = 'queue-monitor:scheduler';

    private const LIST_LIMIT = 500;

    public function __construct(private LogFiles $logs) {}

    /** Called by a running `queue:work` on every loop. */
    public static function workerAlive(): void
    {
        static $last = 0;
        if (time() - $last >= 15) {
            $last = time();
            Cache::put(self::WORKER, $last, now()->addDay());
        }
    }

    /** Called when `schedule:run` starts (every minute). */
    public static function schedulerAlive(): void
    {
        Cache::put(self::SCHEDULER, time(), now()->addWeek());
    }

    public static function taskFinished(string $name, bool $ok): void
    {
        Cache::forever(self::taskKey($name), ['at' => time(), 'ok' => $ok]);
    }

    public function overview(): array
    {
        $now = time();

        return [
            'connection' => config('queue.default'),
            'counts' => [
                'running' => $this->jobs()->whereNotNull('reserved_at')->count(),
                'waiting' => $this->jobs()->whereNull('reserved_at')->where('available_at', '<=', $now)->count(),
                'scheduled' => $this->jobs()->whereNull('reserved_at')->where('available_at', '>', $now)->count(),
                'failed' => DB::table('failed_jobs')->count(),
            ],
            'worker' => $this->heartbeat(self::WORKER, 90),
            'scheduler' => $this->heartbeat(self::SCHEDULER, 130),
            'jobs' => $this->jobs()->orderBy('id')->limit(self::LIST_LIMIT)->get()->map(fn ($job) => [
                '_id' => $job->id,
                'name' => $this->name($job->payload),
                'queue' => $job->queue,
                'status' => $job->reserved_at ? 'Running' : ($job->available_at > $now ? 'Scheduled' : 'Waiting'),
                'attempts' => $job->attempts,
                'createdAt' => $this->iso($job->created_at),
                'availableAt' => $this->iso($job->available_at),
                'startedAt' => $this->iso($job->reserved_at),
            ])->all(),
            'failed' => DB::table('failed_jobs')->orderByDesc('id')->limit(self::LIST_LIMIT)->get()->map(fn ($job) => [
                '_id' => $job->uuid,
                'name' => $this->name($job->payload),
                'queue' => $job->queue,
                'error' => mb_strimwidth(strtok($job->exception, "\n") ?: '', 0, 400, '…'),
                'failedAt' => Carbon::parse($job->failed_at)->toISOString(),
            ])->all(),
            'tasks' => $this->tasks(),
            'recent' => $this->recent(),
        ];
    }

    public function retry(string $uuid): void
    {
        $this->assertFailedExists($uuid);
        Artisan::call('queue:retry', ['id' => [$uuid]]);
    }

    public function retryAll(): int
    {
        $count = DB::table('failed_jobs')->count();
        Artisan::call('queue:retry', ['id' => ['all']]);

        return $count;
    }

    public function forgetFailed(string $uuid): void
    {
        $this->assertFailedExists($uuid);
        DB::table('failed_jobs')->where('uuid', $uuid)->delete();
    }

    public function deleteJob(int $id): void
    {
        if ($this->jobs()->where('id', $id)->whereNull('reserved_at')->delete() === 0) {
            throw new ApiException('This job is already running or finished, so it can\'t be deleted.', 409);
        }
    }

    /** Deletes every job that has not started. */
    public function clear(): int
    {
        return $this->jobs()->whereNull('reserved_at')->delete();
    }

    private function jobs()
    {
        return DB::table(config('queue.connections.database.table', 'jobs'));
    }

    private function assertFailedExists(string $uuid): void
    {
        if (! DB::table('failed_jobs')->where('uuid', $uuid)->exists()) {
            throw new ApiException('Failed job not found.', 404);
        }
    }

    private function name(string $payload): string
    {
        return trim((string) preg_replace('/(?<!^)([A-Z])/', ' $1', class_basename(json_decode($payload)->displayName ?? 'Unknown job')));
    }

    private function heartbeat(string $key, int $seconds): array
    {
        $at = Cache::get($key);

        return ['running' => $at !== null && time() - $at <= $seconds, 'lastSeen' => $this->iso($at)];
    }

    private function tasks(): array
    {
        Artisan::call('schedule:list', ['--json' => true]);

        return array_map(function ($task) {
            $name = $task['description'] ?: $task['command'];
            $last = Cache::get(self::taskKey($name));

            return [
                '_id' => md5($name),
                'name' => $name,
                'command' => str_replace('php artisan ', '', $task['command'] ?? ''),
                'expression' => $task['expression'],
                'nextRun' => Carbon::parse($task['next_due_date'])->toISOString(),
                'lastRun' => $this->iso($last['at'] ?? null),
                'lastOk' => $last['ok'] ?? null,
            ];
        }, json_decode(Artisan::output(), true) ?: []);
    }

    /** Latest finished and failed jobs, from jobs.log of the last days. */
    private function recent(): array
    {
        $recent = [];
        foreach ($this->logs->dates() as $date) {
            $recent = [...$recent, ...$this->logs->entries($date, 'jobs', null, '', 1, 20 - count($recent))['entries']];
            if (count($recent) >= 20) {
                break;
            }
        }

        return array_map(fn ($e) => ['_id' => $e['time'].$e['id'], 'time' => $e['time'], 'ok' => $e['level'] === 'INFO', 'message' => $e['message']], $recent);
    }

    private static function taskKey(string $name): string
    {
        return 'queue-monitor:task:'.md5($name);
    }

    private function iso(?int $timestamp): ?string
    {
        return $timestamp ? Carbon::createFromTimestamp($timestamp)->toISOString() : null;
    }
}
