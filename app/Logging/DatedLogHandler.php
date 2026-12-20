<?php

namespace App\Logging;

use Monolog\Formatter\FormatterInterface;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;

/**
 * Appends to storage/logs/{year}/{month}/{date}/{module}.log, for example
 * storage/logs/2026/12/2026-12-20/milk-reports.log. The path follows each
 * record's own date, so long-running workers roll over at midnight.
 */
class DatedLogHandler extends AbstractProcessingHandler
{
    /** @param string|null $errorModule file for error level and above, when not the module's own */
    public function __construct(private string $root, private string $module, private ?string $errorModule = null, int|string|Level $level = Level::Debug)
    {
        parent::__construct($level);
    }

    protected function write(LogRecord $record): void
    {
        $module = $this->errorModule !== null && $record->level->value >= Level::Error->value ? $this->errorModule : $this->module;
        $dir = $this->root.'/'.$record->datetime->format('Y/m/Y-m-d');
        $file = "{$dir}/{$module}.log";

        if (! is_dir($dir)) {
            // First entry of a day: also the moment to drop old days, so it works without cron.
            if (@mkdir($dir, 0775, true)) {
                (new LogFiles)->prune((int) config('dholpur.logs.keep_days', 10));
            }
        }
        $isNew = ! is_file($file);
        // Logging must never break the request it describes.
        if (@file_put_contents($file, $record->formatted, FILE_APPEND | LOCK_EX) === false) {
            error_log("Could not write {$file}: {$record->message}");
        } elseif ($isNew) {
            @chmod($file, 0664);
        }
    }

    protected function getDefaultFormatter(): FormatterInterface
    {
        $formatter = new LineFormatter("[%datetime%] %level_name%: %message% %context% %extra%\n", 'Y-m-d H:i:s', ignoreEmptyContextAndExtra: true);
        $formatter->setJsonPrettyPrint(false);
        if ($this->errorModule !== null) {
            $formatter->includeStacktraces();
        }

        return $formatter;
    }
}
