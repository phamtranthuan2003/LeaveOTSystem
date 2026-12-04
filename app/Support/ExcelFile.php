<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xls as XlsReader;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Xuất/nhập Excel dùng chung cho toàn bộ màn hình quản trị.
 */
class ExcelFile
{
    public const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const NAVY = 'FF1F3864';

    private const BODY_BORDER = 'FFB8C4D9';

    /**
     * Tệp dữ liệu xuất ra: dòng 1 là tiêu đề, dòng 2 là header, dữ liệu từ dòng 3.
     */
    public static function export(string $filename, string $title, array $headers, iterable $rows, ?string $sheetTitle = null): StreamedResponse
    {
        return self::download($filename, $title, $headers, $rows, $sheetTitle);
    }

    /**
     * Tệp mẫu import: header ở dòng 1, dữ liệu mẫu từ dòng 2 để importer đọc thẳng.
     */
    public static function template(string $filename, array $headers, iterable $rows = [], ?string $sheetTitle = null): StreamedResponse
    {
        return self::download($filename, null, $headers, $rows, $sheetTitle);
    }

    public static function read(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, ['xlsx', 'xls'], true)) {
            return CsvFile::read($file);
        }

        $reader = $extension === 'xlsx' ? new XlsxReader : new XlsReader;
        $reader->setReadDataOnly(false);

        $rows = $reader->load($file->getRealPath())->getActiveSheet()->toArray(null, true, true, false);

        return array_map(
            fn ($row) => array_map(fn ($value) => is_string($value) ? trim($value) : $value, $row),
            $rows
        );
    }

    private static function download(string $filename, ?string $title, array $headers, iterable $rows, ?string $sheetTitle): StreamedResponse
    {
        $headers = array_values($headers);

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setCreator('Everland Leave & OT')
            ->setTitle($title ?: pathinfo($filename, PATHINFO_FILENAME));

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::sheetName($sheetTitle ?: $title ?: 'Dữ liệu'));

        $lastColumn = Coordinate::stringFromColumnIndex(max(1, count($headers)));
        $headerRow = 1;

        if ($title !== null) {
            $sheet->mergeCells("A1:{$lastColumn}1");
            $sheet->setCellValue('A1', $title);
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setARGB(self::NAVY);
            $sheet->getStyle('A1')->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getRowDimension(1)->setRowHeight(26);
            $headerRow = 2;
        }

        $widths = [];

        foreach ($headers as $index => $header) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValueExplicit($column.$headerRow, (string) $header, DataType::TYPE_STRING);
            $widths[$index] = mb_strlen((string) $header) + 6;
        }

        $headerRange = "A{$headerRow}:{$lastColumn}{$headerRow}";
        $sheet->getStyle($headerRange)->getFont()->setBold(true)->setSize(10)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle($headerRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::NAVY);
        $sheet->getStyle($headerRange)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $sheet->getStyle($headerRange)->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB(self::NAVY);
        $sheet->getRowDimension($headerRow)->setRowHeight(26);

        $rowIndex = $headerRow + 1;

        foreach ($rows as $values) {
            $values = array_values((array) $values);

            foreach ($headers as $index => $_) {
                $value = $values[$index] ?? null;
                $column = Coordinate::stringFromColumnIndex($index + 1);

                self::writeCell($sheet, $column.$rowIndex, $value);
                $widths[$index] = max($widths[$index], mb_strlen(self::displayText($value)) + 4);
            }

            $rowIndex++;
        }

        $dataEnd = $rowIndex - 1;

        if ($dataEnd > $headerRow) {
            $bodyRange = 'A'.($headerRow + 1).":{$lastColumn}{$dataEnd}";
            $sheet->getStyle($bodyRange)->getFont()->setSize(10);
            $sheet->getStyle($bodyRange)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle($bodyRange)->getBorders()->getAllBorders()
                ->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB(self::BODY_BORDER);
            $sheet->setAutoFilter($headerRange);
        }

        foreach ($widths as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))
                ->setWidth(max(10, min(48, $width)));
        }

        $sheet->freezePane('A'.($headerRow + 1));
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, ['Content-Type' => self::CONTENT_TYPE]);
    }

    private static function writeCell($sheet, string $coordinate, mixed $value): void
    {
        if ($value === null) {
            return;
        }

        if (is_int($value) || is_float($value)) {
            $sheet->setCellValue($coordinate, $value);

            return;
        }

        if (is_bool($value)) {
            $sheet->setCellValue($coordinate, $value ? 1 : 0);

            return;
        }

        $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
    }

    private static function displayText(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return (string) $value;
    }

    private static function sheetName(string $name): string
    {
        $name = trim(preg_replace('/[:\\\\\/?*\[\]]+/u', ' ', $name) ?? '');

        return mb_substr($name !== '' ? $name : 'Dữ liệu', 0, 31);
    }
}
