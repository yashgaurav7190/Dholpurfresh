<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Http\Resources\AssetsReportResource;
use App\Models\AssetsReport;
use App\Models\IssuedAsset;
use App\Models\UsedAsset;
use App\Models\User;
use App\Support\AssetFields;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Assets a SubAdmin hands to VLCs. Every change to a VLC's assets moves the
 * SubAdmin's "used" tally by the same amount, and nothing may exceed
 * issued - used. All writes run in one transaction with the SubAdmin's
 * issued/used rows locked, so concurrent saves cannot overdraw stock (the
 * Node code only used a transaction when Mongo ran as a replica set).
 */
class AssetInventoryService
{
    public function __construct(private SpreadsheetReader $reader, private UploadStore $uploads) {}

    public function add(User $subAdmin, array $data): AssetsReport
    {
        $vlcCode = trim((string) $data['vlcCode']);
        $rtNo = trim((string) ($data['rtNo'] ?? ''));
        $quantities = $this->quantities($data);

        return DB::transaction(function () use ($subAdmin, $data, $vlcCode, $rtNo, $quantities) {
            $existing = AssetsReport::withTrashed()->where('vlc_code', $vlcCode)->where('rt_no', $rtNo)->lockForUpdate()->first();
            if ($existing && ! $existing->trashed()) {
                throw new ApiException(
                    "An assets record already exists for VLC Code {$vlcCode}".($rtNo !== '' ? " and RT No {$rtNo}" : '').'. Please edit the existing record.',
                    409,
                    ['data' => (new AssetsReportResource($existing->load('history')))->resolve()],
                );
            }

            [$issued, $used] = $this->lockStock($subAdmin, 'No issued assets found for this sub-admin. Cannot mark as used.');
            $this->assertAvailable($issued, $used, $quantities);

            // A deleted record of the same VLC + RT No is reused, keeping its old values as history.
            $report = $existing ? $this->reuse($existing) : new AssetsReport;
            $report->fill([
                'uploaded_on' => now(),
                'vlc_code' => $vlcCode,
                'rt_no' => $rtNo,
                'vlc_name' => (string) ($data['vlcName'] ?? ''),
                'remark' => (string) ($data['remark'] ?? ''),
                ...AssetFields::toColumns($quantities),
            ]);
            $report->uploaded_by = $subAdmin->id;
            $report->save();

            $this->applyUsage($subAdmin, $used, $quantities);

            return $report->load('history');
        });
    }

    /** Soft delete a VLC's record: its assets go back to the Sub Admin's stock. */
    public function remove(AssetsReport $report): void
    {
        DB::transaction(function () use ($report) {
            $used = UsedAsset::where('sub_admin_id', $report->uploaded_by)->lockForUpdate()->first();
            if ($used) {
                $this->applyUsage($report->uploader, $used, array_map(fn ($q) => -$q, AssetFields::fromModel($report)));
            }
            $report->delete();
        });
    }

    /** Undo remove(): takes the assets out of stock again, if enough are left. */
    public function restore(AssetsReport $report): void
    {
        DB::transaction(function () use ($report) {
            $quantities = AssetFields::fromModel($report);
            if (array_sum($quantities) > 0) {
                [$issued, $used] = $this->lockStock($report->uploader, 'No assets are issued to this Sub Admin any more, so this record cannot be restored.');
                $this->assertAvailable($issued, $used, $quantities);
                $this->applyUsage($report->uploader, $used, $quantities);
            }
            $report->restore();
        });
    }

    public function update(User $subAdmin, array $data): AssetsReport
    {
        $vlcCode = trim((string) $data['vlcCode']);
        $rtNo = trim((string) ($data['rtNo'] ?? ''));

        return DB::transaction(function () use ($subAdmin, $data, $vlcCode, $rtNo) {
            $report = AssetsReport::where('vlc_code', $vlcCode)->where('rt_no', $rtNo)->lockForUpdate()->first();
            if (! $report) {
                throw new ApiException(
                    "No assets record found for VLC Code {$vlcCode}".($rtNo !== '' ? " and RT No {$rtNo}" : '').'. Please create it first.',
                    404,
                );
            }

            $old = AssetFields::fromModel($report);
            $new = $this->quantities($data, $old);
            $textChanged = collect(['vlcName' => 'vlc_name', 'remark' => 'remark'])->contains(
                fn ($column, $key) => isset($data[$key]) && trim((string) $data[$key]) !== trim((string) $report->{$column}),
            );
            if ($new === $old && ! $textChanged) {
                throw new ApiException('No changes detected. Provide new values to update.', 400);
            }

            [$issued, $used] = $this->lockStock($subAdmin, 'No issued assets found for this sub-admin. Cannot validate update.');
            $delta = array_map(fn ($key) => $new[$key] - $old[$key], array_combine(AssetFields::keys(), AssetFields::keys()));
            $this->assertAvailable($issued, $used, $delta, $new);

            $report->history()->create([
                'vlc_name' => $report->vlc_name,
                'remark' => $report->remark,
                'changed_on' => now(),
                ...AssetFields::toColumns($old),
            ]);
            if (array_key_exists('vlcName', $data)) {
                $report->vlc_name = (string) $data['vlcName'];
            }
            if (array_key_exists('remark', $data)) {
                $report->remark = (string) $data['remark'];
            }
            $report->fill(AssetFields::toColumns($new))->save();

            $this->applyUsage($subAdmin, $used, $delta);

            return $report->load('history');
        });
    }

    /**
     * Upload a sheet of VLC asset holdings. Rows are keyed by VLC Code + RT No
     * (a later row with the same pair wins); blank rows are skipped; any row
     * error rejects the whole file; the net change must fit the stock.
     *
     * @return array{inserted: int, updated: int, merged: list<array>, skipped: list<int>}
     */
    public function import(User $subAdmin, UploadedFile $file): array
    {
        $rows = $this->reader->rows($file->getRealPath(), 0, keepBlankCells: true);
        $parsed = [];
        $index = [];
        $merged = [];
        $skipped = [];
        $failed = [];

        foreach ($rows as $i => $row) {
            $excelRow = $i + 2;
            $vlcCode = trim((string) self::cell($row, 'vlcCode', 'VLC Code', 'VLC CODE'));
            $rtNo = trim((string) self::cell($row, 'rtNo', 'RT NO', 'RT NO.', 'RT No', 'RT'));
            $details = [];
            $quantities = [];
            foreach (AssetFields::keys() as $key) {
                $raw = self::cell($row, $key, AssetFields::LABELS[$key], ...AssetFields::EXCEL_HEADERS[$key]);
                $value = is_numeric(trim((string) $raw)) ? (float) $raw : 0.0;
                if ($value < 0 || floor($value) != $value) {
                    $details[] = ['error' => AssetFields::LABELS[$key].' must be zero or a positive whole number.', 'field' => $key];
                    $value = 0;
                }
                $quantities[$key] = (int) $value;
            }
            if ($vlcCode === '') {
                if (array_sum($quantities) === 0 && $details === []) {
                    $skipped[] = $excelRow;

                    continue;
                }
                $details[] = ['error' => 'Missing VLC Code (the row has asset quantities, so it cannot be ignored)'];
            }
            if ($details !== []) {
                $failed[] = ['row' => $excelRow, 'vlcCode' => $vlcCode ?: null, 'details' => $details];

                continue;
            }

            $entry = [
                'excelRow' => $excelRow, 'vlcCode' => $vlcCode, 'rtNo' => $rtNo,
                'vlcName' => trim((string) self::cell($row, 'vlcName', 'VLC Name', 'VLC NAME', 'Route Name')),
                'remark' => trim((string) self::cell($row, 'remark', 'Remark', 'REMARK')),
                'quantities' => $quantities,
            ];
            $key = "{$vlcCode}||{$rtNo}";
            if (isset($index[$key])) {
                $merged[] = ['vlcCode' => $vlcCode, 'rtNo' => $rtNo, 'supersededRow' => $parsed[$index[$key]]['excelRow'], 'winningRow' => $excelRow];
                $parsed[$index[$key]] = $entry;
            } else {
                $index[$key] = count($parsed);
                $parsed[] = $entry;
            }
        }

        if ($failed !== []) {
            throw new ApiException('Excel upload failed due to row(s) with errors.', 400, ['detailedErrors' => $failed]);
        }
        if ($parsed === []) {
            $message = $skipped
                ? 'The uploaded sheet has no data rows ('.count($skipped).' blank row(s) were ignored).'
                : 'The uploaded sheet has no data rows.';
            throw new ApiException($message, 400, ['detailedErrors' => [['error' => $message]]]);
        }

        return DB::transaction(function () use ($subAdmin, $file, $parsed, $merged, $skipped) {
            [$issued, $used] = $this->lockStock($subAdmin, 'No issued assets found for this sub-admin.');

            $existing = AssetsReport::withTrashed()->whereIn('vlc_code', array_column($parsed, 'vlcCode'))
                ->lockForUpdate()->get()->keyBy(fn ($r) => "{$r->vlc_code}||{$r->rt_no}");

            $delta = array_fill_keys(AssetFields::keys(), 0);
            foreach ($parsed as $p) {
                $old = $existing["{$p['vlcCode']}||{$p['rtNo']}"] ?? null;
                $prev = $old && ! $old->trashed() ? AssetFields::fromModel($old) : []; // deleted: already back in stock
                foreach (AssetFields::keys() as $k) {
                    $delta[$k] += $p['quantities'][$k] - ($prev[$k] ?? 0);
                }
            }
            $this->assertAvailable($issued, $used, $delta, null, bulk: true);

            $now = now();
            $inserted = $updated = 0;
            foreach ($parsed as $p) {
                $report = $existing["{$p['vlcCode']}||{$p['rtNo']}"] ?? null;
                if ($report?->trashed()) {
                    $report = $this->reuse($report);
                    $report->fill(['uploaded_on' => $now, 'vlc_name' => $p['vlcName'], 'remark' => $p['remark'], ...AssetFields::toColumns($p['quantities'])]);
                    $report->uploaded_by = $subAdmin->id;
                    $report->save();
                    $inserted++;
                } elseif ($report) {
                    $report->history()->create([
                        'vlc_name' => $report->vlc_name,
                        'remark' => $report->remark,
                        'changed_on' => $now,
                        ...AssetFields::toColumns(AssetFields::fromModel($report)),
                    ]);
                    $report->fill(['vlc_name' => $p['vlcName'], 'remark' => $p['remark'], ...AssetFields::toColumns($p['quantities'])])->save();
                    $updated++;
                } else {
                    $report = new AssetsReport([
                        'uploaded_on' => $now, 'vlc_code' => $p['vlcCode'], 'rt_no' => $p['rtNo'],
                        'vlc_name' => $p['vlcName'], 'remark' => $p['remark'],
                        ...AssetFields::toColumns($p['quantities']),
                    ]);
                    $report->uploaded_by = $subAdmin->id;
                    $report->save();
                    $inserted++;
                }
            }

            $this->applyUsage($subAdmin, $used, $delta);
            $this->uploads->keep($file, 'assets-reports', $subAdmin->id);

            return ['inserted' => $inserted, 'updated' => $updated, 'merged' => $merged, 'skipped' => $skipped];
        });
    }

    /** Prepare a deleted record to hold new values (the caller saves it). */
    private function reuse(AssetsReport $report): AssetsReport
    {
        $report->history()->create([
            'vlc_name' => $report->vlc_name, 'remark' => $report->remark, 'changed_on' => now(),
            ...AssetFields::toColumns(AssetFields::fromModel($report)),
        ]);

        return $report->forceFill(['deleted_at' => null, 'disabled' => false]);
    }

    /**
     * Validated quantities for every asset key; blanks fall back to $fallback
     * (the current values on update) or 0.
     *
     * @return array<string, int>
     */
    private function quantities(array $data, array $fallback = []): array
    {
        $out = [];
        $invalid = [];
        foreach (AssetFields::keys() as $key) {
            $raw = $data[$key] ?? null;
            $raw = ($raw === null || $raw === '') ? ($fallback[$key] ?? 0) : $raw;
            if (! is_numeric($raw) || $raw < 0 || floor((float) $raw) != (float) $raw) {
                $invalid[] = ['error' => AssetFields::LABELS[$key].' must be zero or a positive number.', 'field' => $key];
                $raw = 0;
            }
            $out[$key] = (int) $raw;
        }
        if ($invalid !== []) {
            throw new ApiException('Asset quantities must be zero or a positive number.', 400, ['detailedErrors' => $invalid]);
        }

        return $out;
    }

    /** @return array{IssuedAsset, UsedAsset|null} */
    private function lockStock(User $subAdmin, string $missingMessage): array
    {
        $issued = IssuedAsset::where('sub_admin_id', $subAdmin->id)->lockForUpdate()->first();
        if (! $issued) {
            throw new ApiException($missingMessage, 400, ['detailedErrors' => [['error' => $missingMessage]]]);
        }
        if ($issued->disabled) {
            throw new ApiException('The assets issued to this Sub Admin are disabled by the Admin.', 400);
        }

        return [$issued, UsedAsset::where('sub_admin_id', $subAdmin->id)->lockForUpdate()->first()];
    }

    /**
     * @param  array<string, int>  $asked  amount newly taken from stock, per key
     * @param  array<string, int>|null  $target  for single updates, the error reports the full new value
     */
    private function assertAvailable(IssuedAsset $issued, ?UsedAsset $used, array $asked, ?array $target = null, bool $bulk = false): void
    {
        $issuedQ = AssetFields::fromModel($issued);
        $usedQ = $used ? AssetFields::fromModel($used) : array_fill_keys(AssetFields::keys(), 0);
        $errors = [];
        foreach (AssetFields::keys() as $key) {
            $available = $issuedQ[$key] - $usedQ[$key];
            if ($asked[$key] > $available) {
                $label = AssetFields::LABELS[$key];
                $errors[] = [
                    'error' => $bulk ? "Asset \"{$label}\" asked {$asked[$key]} / only {$available} available" : "Not enough {$label} left in inventory.",
                    'field' => $key,
                    'asked' => $target[$key] ?? $asked[$key],
                    'available' => $target !== null ? $available + ($target[$key] - $asked[$key]) : $available,
                ];
            }
        }
        if ($errors !== []) {
            throw new ApiException(
                $bulk ? 'Excel upload failed due to exceeding inventory for one or more asset types.' : 'Not enough assets left in inventory.',
                400,
                ['detailedErrors' => $errors],
            );
        }
    }

    /** @param array<string, int> $delta */
    private function applyUsage(User $subAdmin, ?UsedAsset $used, array $delta): void
    {
        $now = now();
        if (! $used) {
            $used = new UsedAsset(['uploaded_on' => $now, 'sub_admin_id' => $subAdmin->id, ...AssetFields::toColumns(array_fill_keys(AssetFields::keys(), 0))]);
            $used->uploaded_by = $subAdmin->id;
            $used->save();
        } else {
            $used->history()->create(['changed_on' => $now, ...AssetFields::toColumns(AssetFields::fromModel($used))]);
        }

        $current = AssetFields::fromModel($used);
        $used->fill(AssetFields::toColumns(array_map(
            fn ($key) => max(0, $current[$key] + $delta[$key]),
            array_combine(AssetFields::keys(), AssetFields::keys()),
        )))->save();
    }

    /** Case-tolerant header lookup, like readExcelCell() in Node. */
    private static function cell(array $row, string ...$headers): mixed
    {
        foreach ($headers as $header) {
            foreach ([$header, strtoupper($header), strtolower($header), ucfirst($header)] as $variant) {
                if (array_key_exists($variant, $row) && $row[$variant] !== '' && $row[$variant] !== null) {
                    return $row[$variant];
                }
            }
        }

        return '';
    }
}
