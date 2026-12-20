<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as Writer;

final class Xlsx
{
    /** @param list<list<mixed>> $rows */
    public static function upload(array $rows, string $name = 'upload.xlsx'): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('Sheet1')->fromArray($rows, null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Writer($book))->save($path);

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /** MCC Milk Register layout: five title rows, header on row 6. */
    public static function milk(array $dataRows): UploadedFile
    {
        return self::upload([
            ['MCC Milk Register'], ['Date Range: '], ['Company : Bhole Baba'], ['Name : '], ['MCC : '],
            [' Doc Date', 'Shift', 'Vlc Uploader Code', 'VLC Name', 'Milk Weight(LTR)', ' FAT(%)', 'SNF(%)'],
            ...$dataRows,
        ], 'milk.xlsx');
    }

    /** Sales layout: four title rows, header on row 5. */
    public static function sales(array $dataRows): UploadedFile
    {
        return self::upload([
            ['Date Range: '], ['Company : '], ['Name : '], [' Location : '],
            ['Document_date', 'VLC Uploader Code', 'Item Code', 'Item Name', 'Quantity'],
            ...$dataRows,
        ], 'sales.xlsx');
    }
}
