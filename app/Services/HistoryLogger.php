<?php

namespace App\Services;

use App\Enums\Role;
use App\Logging\Redactor;
use App\Logging\SystemLog;
use App\Models\History;
use App\Models\User;
use Throwable;

/**
 * Writes audit trail entries. Like the Node `logHistory`, a failure to log
 * never fails the request that triggered it.
 */
class HistoryLogger
{
    /**
     * @param  array{
     *     actionType: string, targetType?: string|null, targetId?: int|string|null,
     *     message?: string|null, details?: array|null, before?: array|null,
     *     after?: array|null, subAdminId?: int|null
     * }  $event
     */
    public function log(?User $actor, array $event): void
    {
        // Page views are already one line each in the module logs.
        if ($event['actionType'] !== 'ACCESS') {
            app(SystemLog::class)->event($event['message'] ?? $event['actionType'], [
                'event' => $event['actionType'],
                'target' => trim(($event['targetType'] ?? '').' #'.($event['targetId'] ?? ''), ' #'),
                'by' => $actor ? "{$actor->role->value} #{$actor->id}" : 'system',
                'details' => Redactor::clean($event['details'] ?? []),
            ]);
        }

        try {
            History::create([
                'actor_id' => $actor?->id,
                'actor_role' => $actor?->role->value,
                'action_type' => $event['actionType'],
                'target_type' => $event['targetType'] ?? null,
                'target_id' => isset($event['targetId']) ? (string) $event['targetId'] : null,
                'details' => $event['details'] ?? null,
                'before' => $event['before'] ?? null,
                'after' => $event['after'] ?? null,
                'message' => $event['message'] ?? null,
                'sub_admin_id' => array_key_exists('subAdminId', $event)
                    ? $event['subAdminId']
                    : ($actor?->role === Role::SubAdmin ? $actor->id : null),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
