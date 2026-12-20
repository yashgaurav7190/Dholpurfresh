<?php

namespace App\Providers;

use App\Logging\SystemLog;
use App\Services\QueueMonitor;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Log entries for things that are not API requests: email, jobs, commands, slow queries. */
class LogServiceProvider extends ServiceProvider
{
    private const COMMANDS = ['vendors:', 'permissions:', 'mongo:', 'logs:', 'migrate', 'db:seed'];

    public function register(): void
    {
        $this->app->singleton(SystemLog::class);
    }

    public function boot(): void
    {
        // Resolved inside the listeners: tests may rebuild the application.
        Event::listen(function (MessageSent $event) {
            $to = implode(', ', array_map(fn ($a) => $a->getAddress(), $event->message->getTo()));
            app(SystemLog::class)->write('mail', 'info', "Email sent to {$to}: {$event->message->getSubject()}", ['mailer' => config('mail.default')]);
        });
        Event::listen(function (JobFailed $event) {
            app(SystemLog::class)->write('jobs', 'error', "Job failed: {$event->job->resolveName()}", ['error' => $event->exception->getMessage()]);
        });
        Event::listen(function (JobProcessed $event) {
            app(SystemLog::class)->write('jobs', 'info', "Job done: {$event->job->resolveName()}", ['connection' => $event->connectionName]);
        });
        // Signs of life for the Queue page.
        Event::listen(fn (Looping $event) => rescue(fn () => QueueMonitor::workerAlive()));
        Event::listen(fn (CommandStarting $event) => $event->command === 'schedule:run' ? rescue(fn () => QueueMonitor::schedulerAlive()) : null);
        Event::listen(fn (ScheduledTaskFinished $event) => rescue(fn () => QueueMonitor::taskFinished((string) $event->task->description, ($event->task->exitCode ?? 0) === 0)));
        Event::listen(fn (ScheduledTaskFailed $event) => rescue(fn () => QueueMonitor::taskFinished((string) $event->task->description, false)));
        Event::listen(function (CommandFinished $event) {
            // Name only: options such as mongo:import --uri can hold a password.
            if ($event->command && str($event->command)->startsWith(self::COMMANDS)) {
                app(SystemLog::class)->write('console', $event->exitCode === 0 ? 'info' : 'error', "Command {$event->command} finished with exit code {$event->exitCode}");
            }
        });
        DB::listen(function (QueryExecuted $query) {
            if ($query->time >= config('dholpur.logs.slow_query_ms')) {
                app(SystemLog::class)->write('slow', 'warning', 'Slow query '.round($query->time).'ms', ['sql' => mb_strimwidth($query->sql, 0, 1000, '…')]);
            }
        });
    }
}
