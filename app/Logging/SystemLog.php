<?php

namespace App\Logging;

use Monolog\Logger;
use Throwable;

/**
 * Writes to the per-module files (see DatedLogHandler). Every entry written
 * during a request carries its request ID, so one action can be followed
 * across files: grep -r <request id> storage/logs/2026/12/2026-12-20
 */
class SystemLog
{
    /** @var array<string, Logger> */
    private array $loggers = [];

    private string $module = 'system';

    private ?string $requestId = null;

    public function startRequest(string $module, string $requestId): void
    {
        $this->module = $module;
        $this->requestId = $requestId;
    }

    /** Log to the module of the current request (or "system" outside one). */
    public function event(string $message, array $context = []): void
    {
        $this->write($this->module, 'info', $message, $context);
    }

    public function write(string $module, string $level, string $message, array $context = []): void
    {
        try {
            $this->loggers[$module] ??= (new CreateDatedLogger)(['module' => $module]);
            $this->loggers[$module]->log($level, $message, array_filter(
                ($this->requestId ? ['request_id' => $this->requestId] : []) + $context,
                fn ($v) => $v !== null && $v !== [] && $v !== '',
            ));
        } catch (Throwable $e) {
            error_log('SystemLog failed: '.$e->getMessage());
        }
    }
}
