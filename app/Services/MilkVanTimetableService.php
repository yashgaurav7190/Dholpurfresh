<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\MilkVanTimetable;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * A SubAdmin's milk van timetable. Uploading merges by RT NO: rows in the new
 * sheet replace rows with the same RT NO, other existing rows stay.
 */
class MilkVanTimetableService
{
    public function __construct(private SpreadsheetReader $reader) {}

    public function upload(User $subAdmin, UploadedFile $file): MilkVanTimetable
    {
        ['sheetName' => $sheetName, 'matrix' => $matrix] = $this->reader->matrix($file->getRealPath(), formatted: true);

        $headerIndex = null;
        foreach ($matrix as $i => $row) {
            if (count(array_filter($row, fn ($c) => trim((string) $c) !== '')) >= 2) {
                $headerIndex = $i;
                break;
            }
        }
        if ($headerIndex === null) {
            throw new ApiException('Could not find a timetable header row.', 400);
        }

        $raw = array_map(fn ($c, $i) => trim((string) $c) !== '' ? trim((string) $c) : 'Column '.($i + 1), $matrix[$headerIndex], array_keys($matrix[$headerIndex]));
        $columns = [];
        foreach ($raw as $i => $c) {
            $dup = count(array_filter(array_slice($raw, 0, $i), fn ($x) => $x === $c));
            $columns[] = $dup ? "{$c} ".($dup + 1) : $c;
        }
        $routeIdx = null;
        foreach ($columns as $i => $c) {
            $n = trim(preg_replace('/\s+/', ' ', preg_replace('/[._-]+/', ' ', mb_strtolower($c))));
            if (preg_match('/^(route|route no|route number|rt no)$/', $n)) {
                $routeIdx = $i;
                break;
            }
        }
        if ($routeIdx === null) {
            throw new ApiException('The timetable must contain an RT NO column.', 400);
        }

        $rows = [];
        foreach (array_slice($matrix, $headerIndex + 1) as $cells) {
            if (array_filter($cells, fn ($c) => trim((string) $c) !== '') === []) {
                continue;
            }
            $routeNumber = trim((string) ($cells[$routeIdx] ?? ''));
            if ($routeNumber === '') {
                throw new ApiException('Every timetable row must have an RT NO value.', 400);
            }
            $rows[$routeNumber] = array_combine($columns, array_map(fn ($i) => $cells[$i] ?? '', array_keys($columns)));
        }

        return DB::transaction(function () use ($subAdmin, $file, $sheetName, $columns, $rows) {
            $timetable = MilkVanTimetable::where('sub_admin_id', $subAdmin->id)->lockForUpdate()->first()
                ?? new MilkVanTimetable(['sub_admin_id' => $subAdmin->id]);
            $timetable->fill([
                'original_file_name' => $file->getClientOriginalName(),
                'sheet_name' => $sheetName,
                'columns' => $columns,
                'uploaded_at' => now(),
            ])->save();

            $position = (int) $timetable->rows()->withTrashed()->max('position');
            $existing = $timetable->rows()->withTrashed()->get()->keyBy('route_number');
            foreach ($rows as $routeNumber => $data) {
                $routeNumber = (string) $routeNumber;
                if (isset($existing[$routeNumber])) {
                    $existing[$routeNumber]->forceFill(['data' => $data, 'deleted_at' => null])->save();
                } else {
                    $timetable->rows()->create(['route_number' => $routeNumber, 'position' => ++$position, 'data' => $data]);
                }
            }

            return $timetable->load('rows');
        });
    }

    public function updateRow(User $subAdmin, string $routeNumber, array $row): MilkVanTimetable
    {
        $timetable = $this->find($subAdmin);
        $record = $timetable->rows()->where('route_number', $routeNumber)->first()
            ?? throw new ApiException('Route not found.', 404);
        unset($row['routeNumber'], $row['_id'], $row['disabled'], $row['deleted']);
        $record->update(['data' => $row]);

        return $timetable->load('rows');
    }

    public function deleteRow(User $subAdmin, string $routeNumber): MilkVanTimetable
    {
        $timetable = $this->find($subAdmin);
        if ($timetable->rows()->where('route_number', $routeNumber)->delete() === 0) {
            throw new ApiException('Route not found.', 404);
        }

        return $timetable->load('rows');
    }

    private function find(User $subAdmin): MilkVanTimetable
    {
        return MilkVanTimetable::where('sub_admin_id', $subAdmin->id)->first()
            ?? throw new ApiException('Timetable not found.', 404);
    }
}
