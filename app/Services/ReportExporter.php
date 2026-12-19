<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

final class ReportExporter
{
    private const MONEY_FORMAT = '"Rp" #,##0;[Red]-"Rp" #,##0;"Rp" 0';

    public function pdf(array $report): string
    {
        $temp=$this->temporaryDirectory();
        $options=new Options();
        $options->setTempDir($temp);
        $options->setFontCache($temp);
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);

        $pdf=new Dompdf($options);
        $pdf->loadHtml(view('pdf.report',$report)->render(),'UTF-8');
        $pdf->setPaper('a4','portrait');
        $pdf->render();

        return $pdf->output();
    }

    public function excel(array $report): string
    {
        // Write directly to an explicitly private location, not the Windows
        // system temp directory (which has previously caused upload errors).
        $temp=$this->temporaryDirectory();
        $path=tempnam($temp,'kasreport-');
        if ($path===false) {
            throw new RuntimeException('Gagal membuat file laporan sementara.');
        }
        if (realpath(dirname($path))!==realpath($temp)) {
            @unlink($path);
            throw new RuntimeException('Lokasi file sementara tidak sesuai.');
        }

        $book=null;
        try {
            $book=new Spreadsheet();
            $book->getProperties()->setCreator('KasKita')->setTitle('Laporan Kas '.$report['periodLabel']);
            $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
            $sheet=$book->getActiveSheet();
            $sheet->setTitle('Laporan Kas');
            $sheet->setShowGridlines(false);
            foreach (['A'=>23,'B'=>63,'C'=>18,'D'=>23,'E'=>23] as $column=>$width) {
                $sheet->getColumnDimension($column)->setWidth($width);
            }

            $sheet->mergeCells('A1:E1')->mergeCells('A2:E2')->mergeCells('A3:E3');
            $this->text($sheet,'A1','KasKita | Laporan Keuangan');
            $this->text($sheet,'A2',$report['periodLabel']);
            $this->text($sheet,'A3','Disusun oleh '.$report['author'].' (Bendahara) | '.$report['generatedAt']);
            $sheet->getStyle('A1:E1')->applyFromArray([
                'font'=>['bold'=>true,'size'=>17,'color'=>['rgb'=>'FFFFFF']],
                'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'047857']],
            ]);
            $sheet->getRowDimension(1)->setRowHeight(29);
            $sheet->getStyle('A2:E2')->getFont()->setBold(true)->setSize(13);
            $sheet->getStyle('A3:E3')->getFont()->getColor()->setRGB('64748B');

            foreach ([
                ['A5','B5','Saldo Awal',$report['opening']],
                ['A6','B6','Total Pemasukan',$report['income']],
                ['D5','E5','Total Pengeluaran',$report['expense']],
                ['D6','E6','Saldo Akhir',$report['closing']],
            ] as [$labelCell,$valueCell,$label,$value]) {
                $this->text($sheet,$labelCell,$label);
                $sheet->setCellValueExplicit($valueCell,$value,DataType::TYPE_NUMERIC);
                $sheet->getStyle($valueCell)->getNumberFormat()->setFormatCode(self::MONEY_FORMAT);
                $sheet->getStyle($valueCell)->getFont()->setBold(true);
            }
            $sheet->getStyle('A5:E6')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('ECFDF5');
            $sheet->getStyle('B6')->getFont()->getColor()->setRGB('047857');
            $sheet->getStyle('E5')->getFont()->getColor()->setRGB('DC2626');

            foreach (['A'=>'Tanggal','B'=>'Uraian Transaksi','C'=>'Jenis','D'=>'Pemasukan','E'=>'Pengeluaran'] as $col=>$header) {
                $this->text($sheet,$col.'8',$header);
            }
            $sheet->getStyle('A8:E8')->applyFromArray([
                'font'=>['bold'=>true,'color'=>['rgb'=>'FFFFFF']],
                'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'047857']],
            ]);
            $sheet->freezePane('A9');
            $row=9;
            foreach ($report['transactions'] as $transaction) {
                $sheet->setCellValueExplicit('A'.$row,Date::PHPToExcel(Carbon::parse($transaction['date'])),DataType::TYPE_NUMERIC);
                $this->text($sheet,'B'.$row,$transaction['description']);
                $this->text($sheet,'C'.$row,$transaction['type']);
                if ($transaction['income']!==null) {
                    $sheet->setCellValueExplicit('D'.$row,$transaction['income'],DataType::TYPE_NUMERIC);
                }
                if ($transaction['expense']!==null) {
                    $sheet->setCellValueExplicit('E'.$row,$transaction['expense'],DataType::TYPE_NUMERIC);
                }
                if ($row%2===0) {
                    $sheet->getStyle('A'.$row.':E'.$row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1F5F9');
                }
                $sheet->getRowDimension($row)->setRowHeight(max(18, min(110, 16*ceil(mb_strlen($transaction['description'])/55))));
                $row++;
            }
            $last=$row-1;
            if ($last>=9) {
                $sheet->getStyle('A9:A'.$last)->getNumberFormat()->setFormatCode('dd mmm yyyy');
                $sheet->getStyle('B9:B'.$last)->getAlignment()->setWrapText(true);
                $sheet->getStyle('A9:E'.$last)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                $sheet->getStyle('D9:E'.$last)->getNumberFormat()->setFormatCode(self::MONEY_FORMAT);
                $sheet->setAutoFilter('A8:E'.$last);
            } else {
                $sheet->mergeCells('A9:E9');
                $this->text($sheet,'A9','Tidak ada transaksi pada periode ini.');
                $row=10;
            }
            $sheet->mergeCells('A'.$row.':C'.$row);
            $this->text($sheet,'A'.$row,'Total Transaksi Periode');
            $sheet->setCellValueExplicit('D'.$row,$report['income'],DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit('E'.$row,$report['expense'],DataType::TYPE_NUMERIC);
            $sheet->getStyle('D'.$row.':E'.$row)->getNumberFormat()->setFormatCode(self::MONEY_FORMAT);
            $sheet->getStyle('A'.$row.':E'.$row)->getFont()->setBold(true);
            $sheet->getStyle('A'.$row.':E'.$row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('ECFDF5');

            $writer=new Xlsx($book);
            $writer->save($path);
            $bytes=file_get_contents($path);
            if ($bytes===false || $bytes==='') {
                throw new RuntimeException('File Excel gagal dibaca.');
            }

            return $bytes;
        } finally {
            $book?->disconnectWorksheets();
            @unlink($path);
        }
    }

    private function text(Worksheet $sheet,string $cell,string $value): void
    {
        // User-entered text is never treated as a spreadsheet formula.
        $sheet->setCellValueExplicit($cell,$value,DataType::TYPE_STRING);
    }

    private function temporaryDirectory(): string
    {
        $directory=storage_path('app/private/report-tmp');
        File::ensureDirectoryExists($directory,0700,true);
        if (!is_writable($directory)) {
            throw new RuntimeException('Folder sementara laporan tidak bisa ditulis.');
        }
        return $directory;
    }
}
