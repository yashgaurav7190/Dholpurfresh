<?php

namespace App\Logging;

use DateTimeImmutable;
use Illuminate\Support\Facades\File;

/** Reads and cleans up storage/logs/{year}/{month}/{date}/{module}.log. */
class LogFiles
{
    private const DATE = '/^\d{4}-\d{2}-\d{2}$/';

    private const ENTRY = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] ([A-Z]+): (.*)$/s';

    /** @return list<string> dates with logs, newest first */
    public function dates(): array
    {
        $dates = array_filter(array_map('basename', $this->folders()), fn ($d) => preg_match(self::DATE, $d));
        rsort($dates);

        return array_values($dates);
    }

    /** @return list<array{module: string, bytes: int, updatedAt: string}> */
    public function files(string $date): array
    {
        return collect(glob($this->folder($date).'/*.log') ?: [])
            ->map(fn ($f) => ['module' => basename($f, '.log'), 'bytes' => (int) filesize($f), 'updatedAt' => date(DATE_ATOM, (int) filemtime($f))])
            ->sortBy('module')->values()->all();
    }

    /**
     * Newest entries first. $module null = every file of the day. Files are
     * read line by line and only the requested page is kept in memory.
     *
     * @return array{total: int, entries: list<array<string, mixed>>}
     */
    public function entries(string $date, ?string $module, ?string $level, string $search, int $page, int $limit): array
    {
        $paths = $module === null ? (glob($this->folder($date).'/*.log') ?: []) : [$this->folder($date)."/{$module}.log"];
        $matches = [];
        foreach ($paths as $file => $path) {
            if (! is_file($path)) {
                continue;
            }
            foreach ($this->read($path) as [$offset, $text]) {
                $levelOk = $level === null || str_contains(substr($text, 0, 40), "] {$level}:");
                if ($levelOk && ($search === '' || mb_stripos($text, $search) !== false)) {
                    $matches[] = [substr($text, 1, 19), $file, $offset, strlen($text)];
                }
            }
        }
        usort($matches, fn ($a, $b) => [$b[0], $b[1], $b[2]] <=> [$a[0], $a[1], $a[2]]);

        $entries = array_map(function ($m) use ($paths) {
            $text = (string) file_get_contents($paths[$m[1]], false, null, $m[2], $m[3]);

            return ['id' => $m[1].'-'.$m[2]] + $this->parse($text, basename($paths[$m[1]], '.log'));
        }, array_slice($matches, ($page - 1) * $limit, $limit));

        return ['total' => count($matches), 'entries' => array_values($entries)];
    }

    /** Delete day folders older than $days days; returns how many were deleted. */
    public function prune(int $days): int
    {
        $oldest = (new DateTimeImmutable('today'))->modify('-'.max(1, $days).' days')->format('Y-m-d');
        $deleted = 0;
        foreach ($this->folders() as $folder) {
            if (preg_match(self::DATE, basename($folder)) && basename($folder) < $oldest && File::deleteDirectory($folder)) {
                $deleted++;
                @rmdir(dirname($folder));    // month and year, only when empty
                @rmdir(dirname($folder, 2));
            }
        }

        return $deleted;
    }

    /** @return list<string> */
    private function folders(): array
    {
        return glob($this->root().'/[0-9][0-9][0-9][0-9]/[0-9][0-9]/*', GLOB_ONLYDIR) ?: [];
    }

    private function folder(string $date): string
    {
        return $this->root().'/'.substr($date, 0, 4).'/'.substr($date, 5, 2).'/'.$date;
    }

    private function root(): string
    {
        return config('dholpur.logs.path');
    }

    /** Yields [byte offset, entry text]; stack trace lines belong to the entry above them. */
    private function read(string $path): \Generator
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return;
        }
        [$start, $position, $text] = [0, 0, ''];
        while (($line = fgets($handle)) !== false) {
            if ($text !== '' && preg_match('/^\[\d{4}-\d{2}-\d{2} /', $line)) {
                yield [$start, $text];
                [$start, $text] = [$position, ''];
            }
            $text .= $line;
            $position += strlen($line);
        }
        fclose($handle);
        if ($text !== '') {
            yield [$start, $text];
        }
    }

    private function parse(string $text, string $module): array
    {
        if ($module === 'mail') {
            // With MAIL_MAILER=log this file holds whole emails, including other people's sign-in codes.
            $text = (string) preg_replace('/\b\d{6}\b/', '••••••', $text);
        }
        [$time, $level, $rest] = preg_match(self::ENTRY, rtrim($text), $m) ? [$m[1], $m[2], $m[3]] : ['', 'INFO', rtrim($text)];
        $at = strpos($rest, ' {"');
        $details = $at === false ? '' : trim(substr($rest, $at));
        $context = $details === '' ? null : json_decode($details, true);
        $message = $at === false ? $rest : substr($rest, 0, $at);

        return [
            'time' => $time,
            'level' => $level,
            'module' => $module,
            'message' => mb_strimwidth($message, 0, 2000, '…'),
            'context' => is_array($context) ? $context : null,
            'details' => is_array($context) || $details === '' ? null : mb_strimwidth($details, 0, 20000, '…'),
        ];
    }
}
