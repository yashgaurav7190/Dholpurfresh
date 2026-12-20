<?php

namespace App\Logging;

use Monolog\Logger;
use Monolog\Processor\PsrLogMessageProcessor;

/** `via` factory for the dated channels in config/logging.php. */
class CreateDatedLogger
{
    /** @param array{module: string, error_module?: string, level?: string} $config */
    public function __invoke(array $config): Logger
    {
        return new Logger($config['module'], [
            new DatedLogHandler(config('dholpur.logs.path'), $config['module'], $config['error_module'] ?? null, $config['level'] ?? 'debug'),
        ], [new PsrLogMessageProcessor]);
    }
}
