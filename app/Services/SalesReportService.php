<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\SalesReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class SalesReportService
{
    /** Header row of the sales export (0-based; rows 1-4 are a title block). */
    public const HEADER_ROW = 4;

    public function __construct(private SpreadsheetReader $reader, private UploadStore $uploads) {}

    /** @return list<SalesReport> */
    public function import(User $subAdmin, UploadedFile $file): array
    {
        $now = now();
        $rows = [];
        foreach ($this->reader->rows($file->getRealPath(), self::HEADER_ROW) as $row) {
            $itemCode = trim((string) ($row['Item Code'] ?? ''));
            $itemName = trim((string) ($row['Item Name'] ?? ''));
            $code = trim((string) ($row['VLC Uploader Code'] ?? ''));
            $date = SpreadsheetReader::parseDate($row['Document_date'] ?? null);
            $quantity = $row['Quantity'] ?? null;
            if ($itemCode === '' || $itemName === '' || $code === '' || $date === null) {
                continue;
            }
            $rows[] = [
                'item_code' => $itemCode,
                'item_name' => $itemName,
                'vlc_uploader_code' => $code,
                'quantity' => is_numeric($quantity) ? (float) $quantity : 0.0,
                'doc_date' => $date->toDateString(),
            ];
        }

        if ($rows === []) {
            throw new ApiException('No valid rows found in Excel for Sales Report (missing required fields or invalid data).', 400);
        }

        return DB::transaction(function () use ($subAdmin, $file, $rows, $now) {
            $this->uploads->keep($file, 'sales-reports', $subAdmin->id);

            return array_map(function ($row) use ($subAdmin, $now) {
                $report = new SalesReport(['uploaded_on' => $now, ...$row]);
                $report->uploaded_by = $subAdmin->id;
                $report->save();

                return $report;
            }, $rows);
        });
    }

    public function create(User $subAdmin, array $data): SalesReport
    {
        $report = new SalesReport([
            'uploaded_on' => now(),
            'item_code' => trim((string) $data['itemCode']),
            'item_name' => trim((string) $data['itemName']),
            'vlc_uploader_code' => trim((string) $data['vlcUploaderCode']),
            'quantity' => (float) $data['quantity'],
            'doc_date' => SpreadsheetReader::parseDate($data['docDate'])?->toDateString(),
        ]);
        if ($report->doc_date === null) {
            throw new ApiException('Invalid docDate.', 422);
        }
        $report->uploaded_by = $subAdmin->id;
        $report->save();

        return $report;
    }

    public function update(SalesReport $report, array $data): SalesReport
    {
        return DB::transaction(function () use ($report, $data) {
            $report->history()->create([
                'item_code' => $report->item_code,
                'item_name' => $report->item_name,
                'vlc_uploader_code' => $report->vlc_uploader_code,
                'quantity' => $report->quantity,
                'doc_date' => $report->doc_date?->toDateString(),
                'edited_on' => now(),
            ]);
            foreach (['itemCode' => 'item_code', 'itemName' => 'item_name', 'vlcUploaderCode' => 'vlc_uploader_code', 'quantity' => 'quantity'] as $key => $column) {
                if (array_key_exists($key, $data)) {
                    $report->{$column} = $data[$key];
                }
            }
            if (array_key_exists('docDate', $data)) {
                $report->doc_date = CarbonImmutable::parse($data['docDate'])->toDateString();
            }
            $report->edited = true;
            $report->save();

            return $report->load('history');
        });
    }

    public function filtered(Builder $query, array $filters): Builder
    {
        if (! empty($filters['startDate'])) {
            $query->whereDate('doc_date', '>=', CarbonImmutable::parse($filters['startDate'])->toDateString());
        }
        if (! empty($filters['endDate'])) {
            $query->whereDate('doc_date', '<=', CarbonImmutable::parse($filters['endDate'])->toDateString());
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $q->where('item_code', 'like', $like)
                ->orWhere('item_name', 'like', $like)
                ->orWhere('vlc_uploader_code', 'like', $like)
                ->orWhereRaw('CAST(quantity AS CHAR) LIKE ?', [$like]);
            if (in_array(strtolower($search), ['true', 'false'], true)) {
                $q->orWhere('edited', strtolower($search) === 'true');
            }
            $date = MilkReportService::normalizeSearchDate($search);
            $date
                ? $q->orWhereDate('doc_date', $date)
                : $q->orWhereRaw("DATE_FORMAT(doc_date, '%Y-%m-%d') LIKE ?", [$like]);
        });
    }
}
