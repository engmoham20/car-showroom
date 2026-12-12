<?php

namespace App\Services;

use App\Reports\FilterSet;
use App\Reports\ReportFormatter;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** تصدير نتيجة تقرير إلى PDF (mPDF لدعم العربية RTL) أو Excel (PhpSpreadsheet). */
class ReportExporter
{
    /** بيانات الترويسة المشتركة. */
    public function meta(ReportResult $result, FilterSet $filters, array $def, string $userName): array
    {
        return [
            'showroom' => app(SettingsService::class)->showroom(),
            'title' => $result->title,
            'range' => $filters->rangeLabel,
            'user' => $userName,
            'generated' => now()->format('Y-m-d H:i'),
            'group' => $def['group'] ?? '',
        ];
    }

    public function pdf(ReportResult $result, array $meta): string
    {
        @ini_set('memory_limit', '512M');
        @ini_set('pcre.backtrack_limit', '5000000');

        $dir = storage_path('app/mpdf');
        File::ensureDirectoryExists($dir);

        $html = view('reports.pdf', ['result' => $result, 'meta' => $meta])->render();

        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'format' => count($result->columns) > 7 ? 'A4-L' : 'A4',
            'default_font' => 'dejavusans',
            'default_font_size' => 9,
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 12, 'margin_bottom' => 14,
            'tempDir' => $dir,
        ]);
        $mpdf->SetDirectionality('rtl');
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont = true;
        $mpdf->SetTitle($meta['title']);
        $mpdf->SetHTMLFooter('<div style="text-align:center;font-size:8pt;color:#666">{PAGENO} / {nbpg}</div>');
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    public function excel(ReportResult $result, array $meta): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setRightToLeft(true);
        $sheet->setTitle($this->sheetTitle($meta['title']));

        $colCount = max(count($result->columns), 2);
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $row = 1;

        foreach ([[$meta['showroom']['showroom.name'], 14], [$result->title, 12], ['الفترة: '.$meta['range'], 10], ['أُنشئ: '.$meta['generated'].' بواسطة '.$meta['user'], 9]] as [$text, $size]) {
            $sheet->setCellValueExplicit('A'.$row, (string) $text, DataType::TYPE_STRING);
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $sheet->getStyle("A{$row}")->getFont()->setBold($size >= 12)->setSize($size);
            $row++;
        }
        $row++;

        foreach ($result->summary as $item) {
            $sheet->setCellValueExplicit('A'.$row, (string) $item['label'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('B'.$row, ReportFormatter::cell($item['value'], $item['type'] ?? 'text'), DataType::TYPE_STRING);
            $sheet->getStyle("A{$row}")->getFont()->setBold(true);
            $row++;
        }
        if ($result->summary) {
            $row++;
        }

        $headerRow = $row;
        foreach ($result->columns as $i => $col) {
            $cell = Coordinate::stringFromColumnIndex($i + 1).$headerRow;
            $sheet->setCellValueExplicit($cell, $col['label'], DataType::TYPE_STRING);
        }
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '142B4A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $row++;

        foreach ($result->rows as $data) {
            $this->writeRow($sheet, $row, $result->columns, $data);
            if (($data['_row'] ?? null) === 'section') {
                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray(['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']]]);
            } elseif (($data['_row'] ?? null) === 'total') {
                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray(['font' => ['bold' => true], 'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN]]]);
            }
            $row++;
        }

        if ($result->totals) {
            $this->writeRow($sheet, $row, $result->columns, $result->totals);
            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                'font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM]],
            ]);
            $row++;
        }

        foreach ($result->notes as $note) {
            $row++;
            $sheet->setCellValueExplicit('A'.$row, (string) $note, DataType::TYPE_STRING);
        }

        foreach (range(1, $colCount) as $i) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }
        $sheet->freezePane('A'.($headerRow + 1));

        $writer = new Xlsx($book);
        ob_start();
        $writer->save('php://output');
        $content = (string) ob_get_clean();
        $book->disconnectWorksheets();

        return $content;
    }

    private function writeRow($sheet, int $row, array $columns, array $data): void
    {
        foreach ($columns as $i => $col) {
            $cell = Coordinate::stringFromColumnIndex($i + 1).$row;
            $value = $data[$col['key']] ?? '';

            if (in_array($col['type'], ['money', 'int', 'percent'], true) && $value !== '' && $value !== null && is_numeric($value)) {
                $sheet->setCellValueExplicit($cell, (float) $value, DataType::TYPE_NUMERIC);
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(match ($col['type']) {
                    'money' => '#,##0.00', 'percent' => '0.0"%"', default => '#,##0',
                });
            } else {
                $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
            }
        }
    }

    private function sheetTitle(string $title): string
    {
        $clean = preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $title);

        return mb_substr(trim((string) $clean) ?: 'تقرير', 0, 31);
    }
}
