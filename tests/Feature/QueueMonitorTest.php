<?php

use App\Enums\Role;
use App\Services\QueueMonitor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function queueJob(array $attributes = []): int
{
    return DB::table('jobs')->insertGetId($attributes + [
        'queue' => 'default', 'attempts' => 0, 'reserved_at' => null, 'available_at' => time() - 5, 'created_at' => time() - 5,
        'payload' => json_encode(['displayName' => 'App\\Notifications\\OtpCodeNotification', 'data' => ['command' => 'code 482915']]),
    ]);
}

function failJob(): string
{
    DB::table('failed_jobs')->insert(['uuid' => $uuid = (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default',
        'payload' => json_encode(['uuid' => $uuid, 'displayName' => 'App\\Notifications\\OtpCodeNotification', 'attempts' => 1]), 'exception' => "SMTP down\n#0 trace"]);

    return $uuid;
}

it('shows running, waiting, scheduled and failed jobs and the scheduled tasks', function () {
    queueJob();
    queueJob(['reserved_at' => time(), 'attempts' => 1]);
    queueJob(['available_at' => time() + 600]);
    failJob();
    QueueMonitor::schedulerAlive();
    QueueMonitor::taskFinished('Delete old system logs', true);

    actingAsRole(Role::Admin);
    $response = $this->getJson('/api/admin/queue')->assertOk()
        ->assertJsonPath('counts', ['running' => 1, 'waiting' => 1, 'scheduled' => 1, 'failed' => 1])
        ->assertJsonPath('jobs.*.status', ['Waiting', 'Running', 'Scheduled'])
        ->assertJsonPath('jobs.0.name', 'Otp Code Notification')
        ->assertJsonPath('failed.0.error', 'SMTP down')
        ->assertJsonPath('worker.running', false)->assertJsonPath('scheduler.running', true);
    $tasks = collect($response->json('tasks'))->keyBy('command');
    expect($tasks->keys()->all())->toContain('vendors:disable-inactive', 'logs:prune')
        ->and($tasks['logs:prune']['lastOk'])->toBeTrue()
        ->and($tasks['vendors:disable-inactive']['lastRun'])->toBeNull()
        ->and($response->getContent())->not->toContain('482915');
});

it('retries and deletes jobs but never a running one', function () {
    $waiting = queueJob();
    $running = queueJob(['reserved_at' => time()]);
    [$first, $second] = [failJob(), failJob()];
    actingAsRole(Role::Admin);

    $this->deleteJson("/api/admin/queue/jobs/{$running}")->assertStatus(409);
    $this->deleteJson("/api/admin/queue/jobs/{$waiting}")->assertOk();
    $this->postJson("/api/admin/queue/failed/{$first}/retry")->assertOk();
    $this->deleteJson("/api/admin/queue/failed/{$second}")->assertOk();
    $this->deleteJson("/api/admin/queue/failed/{$second}")->assertStatus(404);
    expect(DB::table('failed_jobs')->count())->toBe(0);
    $this->deleteJson('/api/admin/queue/jobs')->assertOk();
    expect(DB::table('jobs')->pluck('id')->all())->toBe([$running]);
});

it('keeps sub-admins out of the queue', function () {
    actingAsRole(Role::SubAdmin);
    $this->getJson('/api/admin/queue')->assertStatus(403);
});
