<?php

namespace App\Services;

use App\Exceptions\ApiException;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Reads the first worksheet of an uploaded .xls/.xlsx file. Mirrors the two
 * ways the Node app used the `xlsx` package: header-keyed rows
 * (sheet_to_json with a start row) and a plain cell matrix (header: 1).
 */
class SpreadsheetReader
{
    /**
     * @return array{sheetName: string, matrix: list<list<mixed>>}
     */
    public function matrix(string $path, bool $formatted = false, ?string $readerType = null): array
    {
        try {
            $book = IOFactory::load($path, 0, $readerType === null ? null : [$readerType]);
        } catch (Throwable) {
            throw new ApiException('The uploaded file could not be read as an Excel workbook.', 400);
        }

        $sheet = $book->getSheet(0);
        $maxCol = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $maxRow = $sheet->getHighestDataRow();
        $matrix = [];

        for ($r = 1; $r <= $maxRow; $r++) {
            $row = [];
            for ($c = 1; $c <= $maxCol; $c++) {
                $row[] = $this->cellValue($sheet->getCell([$c, $r]), $formatted);
            }
            $matrix[] = $row;
        }

        return ['sheetName' => $sheet->getTitle(), 'matrix' => $matrix];
    }

    /**
     * Formula cells use the value Excel cached when the file was saved (as
     * the Node `xlsx` package did) instead of recalculating.
     */
    private function cellValue(Cell $cell, bool $formatted): mixed
    {
        $value = $cell->getValue();
        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }
        if ($cell->getDataType() === DataType::TYPE_FORMULA) {
            $value = $cell->getOldCalculatedValue();
        }
        if ($value === null) {
            return '';
        }
        if ($formatted && (is_int($value) || is_float($value))) {
            return NumberFormat::toFormattedString($value, $cell->getStyle()->getNumberFormat()->getFormatCode());
        }

        return $value;
    }

    /**
     * Rows keyed by the header found at $headerRowIndex (0-based). Header text
     * is kept verbatim (the milk export really has " Doc Date"), blank rows are
     * skipped and blank cells are left out, like sheet_to_json.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $path, int $headerRowIndex = 0, bool $keepBlankCells = false): array
    {
        $matrix = $this->matrix($path)['matrix'];
        $header = $matrix[$headerRowIndex] ?? [];
        $rows = [];

        foreach (array_slice($matrix, $headerRowIndex + 1) as $cells) {
            $row = [];
            foreach ($header as $i => $name) {
                $name = (string) $name;
                if ($name === '') {
                    continue;
                }
                $value = $cells[$i] ?? '';
                if ($value === '' && ! $keepBlankCells) {
                    continue;
                }
                $row[$name] = $value;
            }
            if (array_filter($row, fn ($v) => $v !== '' && $v !== null) !== []) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Parse an Excel date: a serial number, "dd/mm/yyyy", or an ISO-like string.
     */
    public static function parseDate(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^\d+(\.\d+)?$/', trim($value)) && (float) $value < 2958466)) {
            try {
                return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->startOfDay();
            } catch (Throwable) {
                return null;
            }
        }
        $value = trim((string) $value);
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3])
                ? CarbonImmutable::create((int) $m[3], (int) $m[2], (int) $m[1])
                : null;
        }
        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }
}
