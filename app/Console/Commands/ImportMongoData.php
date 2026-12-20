<?php

namespace App\Console\Commands;

use App\Services\MongoImport\JsonExportSource;
use App\Services\MongoImport\LiveMongoSource;
use App\Services\MongoImport\MongoImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('mongo:import
    {--path= : Directory of mongoexport JSON files (<collection>.json)}
    {--uri= : MongoDB connection string to read from (read-only)}
    {--database= : Database name when using --uri (defaults to the one in the URI)}
    {--only= : Comma separated collections to import (users are always imported)}')]
#[Description('Import the legacy MongoDB data into MySQL. Repeatable; never writes to MongoDB.')]
class ImportMongoData extends Command
{
    public function handle(): int
    {
        $path = $this->option('path');
        $uri = $this->option('uri');
        if (! $path === ! $uri) {
            $this->error('Pass exactly one of --path or --uri.');

            return self::INVALID;
        }

        $source = $path
            ? new JsonExportSource($path)
            : new LiveMongoSource($uri, $this->option('database') ?: trim((string) parse_url($uri, PHP_URL_PATH), '/'));

        $this->info('Reading '.$source->describe());
        $importer = new MongoImporter($source);
        $importer->onProgress(fn ($collection, $s) => $this->line(sprintf(
            '  %-30s read %6d  created %6d  updated %6d  skipped %4d  failed %4d',
            $collection, $s['read'], $s['created'], $s['updated'], $s['skipped'], $s['failed'],
        )));

        $only = $this->option('only') ? array_map('trim', explode(',', $this->option('only'))) : null;
        $result = $importer->run($only);

        $report = 'import-reports/mongo-import-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($report, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $failed = count($result['failures']);
        $failed
            ? $this->warn("{$failed} record(s) failed or need attention. Details: storage/app/private/{$report}")
            : $this->info("Import finished with no failures. Report: storage/app/private/{$report}");

        foreach (array_slice($result['failures'], 0, 10) as $f) {
            $this->line("  - [{$f['collection']}] {$f['id']}: {$f['error']}");
        }

        return self::SUCCESS;
    }
}
