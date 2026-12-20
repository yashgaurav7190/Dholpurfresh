<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\MilkReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class MilkReportService
{
    /** Header row of the MCC Milk Register export (0-based; rows 1-5 are a title block). */
    public const HEADER_ROW = 5;

    public const SHIFTS = ['Morning', 'Evening'];

    public function __construct(private SpreadsheetReader $reader, private UploadStore $uploads) {}

    /**
     * Import an MCC Milk Register sheet. Same rules as the Node upload: rows
     * missing date/shift/code/name are dropped, no future dates, a
     * date+shift already uploaded by this SubAdmin is a duplicate, and a date
     * can have at most two shifts.
     *
     * @return list<MilkReport>
     */
    public function import(User $subAdmin, UploadedFile $file): array
    {
        $now = now();
        $parsed = [];
        foreach ($this->reader->rows($file->getRealPath(), self::HEADER_ROW) as $row) {
            $rawDate = $row[' Doc Date'] ?? $row['Doc Date'] ?? null;
            $shift = trim((string) ($row['Shift'] ?? ''));
            $code = trim((string) ($row['Vlc Uploader Code'] ?? ''));
            $name = trim((string) ($row['VLC Name'] ?? ''));
            if ($rawDate === null || $rawDate === '' || $shift === '' || $code === '' || $name === '') {
                continue;
            }
            $parsed[] = [
                'date' => SpreadsheetReader::parseDate($rawDate),
                'shift' => $shift,
                'vlc_uploader_code' => $code,
                'vlc_name' => $name,
                'milk_weight_ltr' => (float) ($row['Milk Weight(LTR)'] ?? 0),
                'fat_percentage' => (float) ($row[' FAT(%)'] ?? $row['FAT(%)'] ?? 0),
                'snf_percentage' => (float) ($row['SNF(%)'] ?? 0),
            ];
        }

        if ($parsed === []) {
            throw new ApiException('No valid rows found in Excel (missing required fields).', 400);
        }
        if (collect($parsed)->contains(fn ($r) => $r['date'] === null)) {
            throw new ApiException("One or more records have invalid Doc Date format. Please use 'dd/mm/yyyy' or a valid date.", 400);
        }
        $today = $now->startOfDay();
        if (collect($parsed)->contains(fn ($r) => $r['date']->gt($today))) {
            throw new ApiException('One or more records have a Doc Date in the future. Please ensure all Doc Dates are today or earlier.', 400);
        }

        $pairs = collect($parsed)->map(fn ($r) => $r['date']->toDateString().'|'.$r['shift'])->unique()->values();
        $dates = $pairs->map(fn ($p) => explode('|', $p)[0])->unique()->values();

        return DB::transaction(function () use ($subAdmin, $file, $parsed, $pairs, $dates, $now) {
            $existing = MilkReport::where('uploaded_by', $subAdmin->id)
                ->whereIn('doc_date', $dates)->lockForUpdate()
                ->get(['doc_date', 'shift'])->toBase()
                ->map(fn ($r) => $r->doc_date->toDateString().'|'.$r->shift)->unique();

            $duplicates = $pairs->intersect($existing)->values();
            if ($duplicates->isNotEmpty()) {
                $conflicts = $duplicates->map(function ($p) {
                    [$d, $s] = explode('|', $p);

                    return ['date' => CarbonImmutable::parse($d)->format('d-m-Y'), 'shift' => $s];
                })->all();
                throw new ApiException(
                    'Duplicate upload detected for: '.collect($conflicts)->map(fn ($c) => "Date: {$c['date']}, Shift: {$c['shift']}")->implode(', '),
                    400,
                    ['conflicts' => $conflicts],
                );
            }

            foreach ($dates as $date) {
                $shifts = $existing->filter(fn ($p) => str_starts_with($p, $date.'|'))
                    ->merge($pairs->filter(fn ($p) => str_starts_with($p, $date.'|')))->unique();
                if ($shifts->count() > 2) {
                    throw new ApiException(
                        'Upload failed: For the same date, only two Excel files can be uploaded (one Morning and one Evening). You are exceeding this for:',
                        400,
                        ['conflict' => 'Date: '.CarbonImmutable::parse($date)->format('d-m-Y')],
                    );
                }
            }

            $this->uploads->keep($file, 'milk-reports', $subAdmin->id);

            $created = [];
            foreach ($parsed as $row) {
                $report = new MilkReport([
                    'uploaded_on' => $now,
                    'doc_date' => $row['date']->toDateString(),
                    'shift' => $row['shift'],
                    'vlc_uploader_code' => $row['vlc_uploader_code'],
                    'vlc_name' => $row['vlc_name'],
                    'milk_weight_ltr' => $row['milk_weight_ltr'],
                    'fat_percentage' => $row['fat_percentage'],
                    'snf_percentage' => $row['snf_percentage'],
                ]);
                $report->uploaded_by = $subAdmin->id;
                $report->save();
                $created[] = $report;
            }

            return $created;
        });
    }

    public function create(User $subAdmin, array $data): MilkReport
    {
        $report = new MilkReport([
            'uploaded_on' => now(),
            'doc_date' => CarbonImmutable::parse($data['docDate'])->toDateString(),
            'shift' => $data['shift'],
            'vlc_uploader_code' => trim($data['vlcUploaderCode']),
            'vlc_name' => trim($data['vlcName']),
            'milk_weight_ltr' => (float) $data['milkWeightLtr'],
            'fat_percentage' => (float) $data['fatPercentage'],
            'snf_percentage' => (float) $data['snfPercentage'],
        ]);
        $report->uploaded_by = $subAdmin->id;
        $report->save();

        return $report;
    }

    /** Record the current values as history, then apply the edit. */
    public function update(MilkReport $report, array $data): MilkReport
    {
        $map = [
            'docDate' => 'doc_date', 'shift' => 'shift', 'vlcUploaderCode' => 'vlc_uploader_code',
            'vlcName' => 'vlc_name', 'milkWeightLtr' => 'milk_weight_ltr',
            'fatPercentage' => 'fat_percentage', 'snfPercentage' => 'snf_percentage',
        ];
        $changes = [];
        foreach ($map as $key => $column) {
            if (array_key_exists($key, $data)) {
                $changes[$column] = $key === 'docDate' ? CarbonImmutable::parse($data[$key])->toDateString() : $data[$key];
            }
        }
        if ($changes === []) {
            throw new ApiException('No valid fields submitted for update.', 400);
        }

        return DB::transaction(function () use ($report, $changes) {
            $report->history()->create([
                ...$report->only(array_values(['doc_date', 'shift', 'vlc_uploader_code', 'vlc_name', 'milk_weight_ltr', 'fat_percentage', 'snf_percentage'])),
                'doc_date' => $report->doc_date?->toDateString(),
                'edited_on' => now(),
            ]);
            $report->fill($changes);
            $report->edited = true;
            $report->save();

            return $report->load('history');
        });
    }

    public function bulkDelete(User $subAdmin, string $date, string $shift): int
    {
        $query = MilkReport::where('uploaded_by', $subAdmin->id)
            ->whereDate('doc_date', CarbonImmutable::parse($date)->toDateString());
        if ($shift !== 'All') {
            $query->where('shift', $shift);
        }

        return $query->delete();
    }

    /**
     * Listing filters shared by the SubAdmin report screen.
     */
    public function filtered(Builder $query, array $filters): Builder
    {
        if (($filters['shift'] ?? '') !== '' && $filters['shift'] !== 'All') {
            $query->where('shift', $filters['shift']);
        }
        if (! empty($filters['startDate'])) {
            $query->whereDate('doc_date', '>=', CarbonImmutable::parse($filters['startDate'])->toDateString());
        }
        if (! empty($filters['endDate'])) {
            $query->whereDate('doc_date', '<=', CarbonImmutable::parse($filters['endDate'])->toDateString());
        }

        return $query;
    }

    public function searched(Builder $query, string $search): Builder
    {
        $search = trim($search);
        if ($search === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $q->where('shift', 'like', $like)
                ->orWhere('vlc_uploader_code', 'like', $like)
                ->orWhere('vlc_name', 'like', $like)
                ->orWhereRaw('CAST(milk_weight_ltr AS CHAR) LIKE ?', [$like])
                ->orWhereRaw('CAST(fat_percentage AS CHAR) LIKE ?', [$like])
                ->orWhereRaw('CAST(snf_percentage AS CHAR) LIKE ?', [$like]);

            if (in_array(strtolower($search), ['true', 'false'], true)) {
                $q->orWhere('edited', strtolower($search) === 'true');
            }
            $date = self::normalizeSearchDate($search);
            $date
                ? $q->orWhereDate('doc_date', $date)
                : $q->orWhereRaw("DATE_FORMAT(doc_date, '%Y-%m-%d') LIKE ?", [$like]);
        });
    }

    /** dd-mm-yyyy, dd/mm/yyyy, yyyy-mm-dd or yyyy/mm/dd → yyyy-mm-dd */
    public static function normalizeSearchDate(string $text): ?string
    {
        if (preg_match('#^(\d{2})[/-](\d{2})[/-](\d{4})$#', $text, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }
        if (preg_match('#^(\d{4})[/-](\d{2})[/-](\d{2})$#', $text, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }

        return null;
    }
}
