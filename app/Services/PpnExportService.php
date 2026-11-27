<?php

namespace App\Services;

use App\Models\ExportBatch;
use App\Models\PpnMasa;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Export PPN keluaran (retail) persis format Coretax:
 * - Excel "Retail_XML Induk IA5": 5 sheet (Validation on xml, DATA, GoodsService,
 *   TrxCode, Buyer ID) sesuai template CV TERMINAL BAN.
 * - XML RetailInvoiceBulk Lampiran I.A.5 (trx Normal, 1 baris agregat/bulan).
 * Keduanya dicatat di export_batch (format PPN) agar bisa diunduh ulang.
 */
class PpnExportService
{
    /** Skeleton XML pada sheet "Validation on xml" (persis template). */
    private const SKELETON_XML = '<?xml version="1.0" encoding="utf-8" ?>'."\n"
        .'<RetailInvoiceBulk xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="schema.xsd">'."\n"
        ."\t<TIN>xxxxxxxxxxxxxxxx</TIN>\n"
        ."\t<TaxPeriodMonth>7</TaxPeriodMonth>\n"
        ."\t<TaxPeriodYear>2023</TaxPeriodYear>\n"
        ."\t<ListOfRetailInvoice>\n"
        ."\t\t<RetailInvoice>\n"
        ."\t\t\t<TrxCode>NoVAT</TrxCode>\n"
        ."\t\t\t<!--NoVAT = field IB-->\n"
        ."<!--07 or 08 = field IA9-->\n"
        ."<!--Normal = field IA5-->\n"
        ."\t\t\t<BuyerName>Suna</BuyerName>\n"
        ."\t\t\t<BuyerIdOpt>NPWP</BuyerIdOpt>\n"
        ."\t\t\t<BuyerIdNumber>xxxxxxxxxxxxxxxx</BuyerIdNumber>\n"
        ."\t\t\t<GoodServiceOpt>A</GoodServiceOpt>\n"
        ."\t\t\t<SerialNo>123184283228</SerialNo>\n"
        ."\t\t\t<TransactionDate>2023-03-05</TransactionDate>\n"
        ."\t\t\t<TaxBaseSellingPrice>30000000</TaxBaseSellingPrice>\n"
        ."\t\t\t<OtherTaxBaseSellingPrice>3000000</OtherTaxBaseSellingPrice>\n"
        ."\t\t\t<VAT>0</VAT>\n"
        ."\t\t\t<STLG>0</STLG>\n"
        ."\t\t\t<Info/>\n"
        ."\t\t</RetailInvoice>\n"
        ."\t</ListOfRetailInvoice>\n"
        .'</RetailInvoiceBulk>';

    private const KOLOM_DATA = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'];

    private const LEBAR_DATA = [
        'A' => 13.0, 'B' => 17.33, 'C' => 13.66, 'D' => 13.33, 'E' => 17.33,
        'F' => 18.0, 'G' => 13.0, 'H' => 17.83, 'I' => 21.0, 'J' => 26.33,
        'K' => 11.83, 'L' => 7.83, 'M' => 6.83,
    ];

    private const HEADER_DATA = [
        'B' => 'TrxCode', 'C' => 'BuyerName', 'D' => 'BuyerIdOpt', 'E' => 'BuyerIdNumber',
        'F' => 'GoodServiceOpt', 'G' => 'SerialNo', 'H' => 'TransactionDate',
        'I' => 'TaxBaseSellingPrice', 'J' => 'OtherTaxBaseSellingPrice', 'K' => 'VAT',
        'L' => 'STLG', 'M' => 'Info',
    ];

    private const REFERENSI = [
        [24, 'D' => 'Reference', 'E' => 'Keterangan'],
        [25, 'B' => 'TIN', 'C' => 'NPWP Pembeli (Penerbit Dokumen )'],
        [26, 'B' => 'TaxPeriodMonth', 'C' => 'Masa Pajak SPT'],
        [27, 'B' => 'TaxPeriodYear', 'C' => 'Tahun Pajak SPT'],
        [28, 'B' => 'TrxCode', 'C' => 'Kode Transaksi', 'D' => 'TrxCode'],
        [29, 'B' => 'BuyerName', 'C' => 'Nama Pembeli'],
        [30, 'B' => 'BuyerIdOpt', 'C' => 'Jenis ID Pembeli', 'D' => 'Opsi : NPWP, NIK'],
        [31, 'B' => 'BuyerIdNumber', 'C' => 'ID Pembeli', 'E' => 'Jika NPWP, isikan dengan NPWP Valid. '],
        [32, 'B' => 'GoodServiceOpt', 'C' => 'Kode Barang atau Jasa', 'D' => 'Opsi : A = Barang, B = Jasa'],
        [33, 'B' => 'SerialNo', 'C' => 'Nomor transaksi', 'E' => 'Free text'],
        [34, 'B' => 'TransactionDate', 'C' => 'Tanggal transaksi'],
        [35, 'B' => 'TaxBaseSellingPrice', 'C' => 'DPP/Harga Jual'],
        [36, 'B' => 'OtherTaxBaseSellingPrice', 'C' => 'DPP Nilai Lain', 'E' => 'Wajib diisi, jika tidak ada isikan sama dengan nilai TaxBaseSellingPrice'],
        [37, 'B' => 'VAT', 'C' => 'PPN'],
        [38, 'B' => 'STLG', 'C' => 'PPnBM'],
    ];

    /**
     * Bangun + simpan kedua file, lalu catat di export_batch.
     *
     * @return array{ok: bool, files: array, errors: array, export_batch?: ExportBatch}
     */
    public function export(PpnMasa $masa): array
    {
        $errors = [];
        if (! PpnMasaService::npwpValid($masa->npwp)) {
            $errors[] = 'NPWP penerbit harus 16 digit (cek Pengaturan → NPWP).';
        }
        if ($masa->bruto <= 0) {
            $errors[] = 'Bruto penjualan masa ini masih 0 — isi penjualan atau override bruto.';
        }
        if (count($errors) > 0) {
            return ['ok' => false, 'files' => [], 'errors' => $errors];
        }

        $stamp = sprintf('%04d-%02d', $masa->tahun, $masa->masa);
        $namaXlsx = 'ppn-retail-'.$stamp.'.xlsx';
        $namaXml = 'ppn-retail-'.$stamp.'.xml';

        $this->simpanXlsx($this->bangunSpreadsheet($masa), $namaXlsx);
        file_put_contents($this->pathFile($namaXml), $this->bangunXml($masa));

        $batch = ExportBatch::create([
            'format' => 'PPN',
            'filter_mulai' => null,
            'filter_selesai' => null,
            'filter_bulan' => $stamp,
            'jumlah_file' => 2,
            'file_names' => [$namaXlsx, $namaXml],
            'status_upload_manual' => false,
        ]);

        return ['ok' => true, 'files' => [$namaXlsx, $namaXml], 'errors' => [], 'export_batch' => $batch];
    }

    public function pathFile(string $nama): string
    {
        return storage_path('app/private/export/'.$nama);
    }

    // ------------------------------------------------------------------
    // Excel Induk
    // ------------------------------------------------------------------

    public function bangunSpreadsheet(PpnMasa $masa): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;

        $this->tulisValidation($spreadsheet->getActiveSheet());
        $spreadsheet->getActiveSheet()->setTitle('Validation on xml');

        $this->tulisData($spreadsheet->createSheet(), $masa);
        $this->tulisReferensiSederhana($spreadsheet->createSheet(), 'GoodsService', 'Code', 'Name', [
            ['A', 'Barang'],
            ['B', 'Jasa'],
        ], 2);
        $this->tulisTrxCode($spreadsheet->createSheet());
        $this->tulisReferensiSederhana($spreadsheet->createSheet(), 'Buyer ID', 'Code', 'Name', [
            ['TIN', 'NPWP'],
            ['NIK', 'NIK'],
        ], 2);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function tulisValidation($sheet): void
    {
        $sheet->setCellValue('A1', self::SKELETON_XML);
        $sheet->getColumnDimension('B')->setWidth(28.33);
        $sheet->getColumnDimension('C')->setWidth(46.83);
        $sheet->getColumnDimension('D')->setWidth(46.0);

        foreach (self::REFERENSI as $baris) {
            $row = array_shift($baris);
            foreach ($baris as $col => $nilai) {
                $sheet->setCellValue($col.$row, $nilai);
            }
        }
    }

    private function tulisData($sheet, PpnMasa $masa): void
    {
        $sheet->setTitle('DATA');
        foreach (self::LEBAR_DATA as $col => $lebar) {
            $sheet->getColumnDimension($col)->setWidth($lebar);
        }

        $sheet->setCellValue('A1', 'NPWP');
        $sheet->setCellValueExplicit('B1', (string) $masa->npwp, DataType::TYPE_STRING);
        $sheet->getStyle('B1')->getNumberFormat()->setFormatCode('@');

        $sheet->setCellValue('A2', 'Masa Pajak');
        $sheet->setCellValue('B2', $masa->masa);
        $sheet->setCellValue('A3', 'Tahun Pajak');
        $sheet->setCellValue('B3', $masa->tahun);

        foreach (self::HEADER_DATA as $col => $judul) {
            $sheet->setCellValue($col.'4', $judul);
            $sheet->getStyle($col.'4')->getFont()->setBold(true);
        }

        $teks = ['B5', 'C5', 'D5', 'E5', 'F5', 'M5'];
        $nilai = [
            'B5' => 'Normal',
            'C5' => '-',
            'D5' => 'NIK',
            'E5' => '0000000000000000',
            'F5' => 'A',
            'G5' => $masa->serialDefault(),
            'M5' => (string) ($masa->info ?? 'ok'),
        ];
        foreach ($nilai as $cell => $v) {
            $sheet->setCellValueExplicit($cell, (string) $v, DataType::TYPE_STRING);
        }
        foreach ($teks as $cell) {
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('@');
        }

        // Tanggal sebagai serial Excel (template memakai format yyyy-mm-dd; dengan datetime).
        $sheet->setCellValue('H5', \PhpOffice\PhpSpreadsheet\Shared\Date::dateTimeToExcel(new \DateTimeImmutable($masa->tanggalPenjualanEfektif())));
        $sheet->getStyle('H5')->getNumberFormat()->setFormatCode('yyyy-mm-dd;@');

        $sheet->setCellValue('I5', (int) $masa->dpp_keluaran);
        $sheet->setCellValue('J5', (int) $masa->dpp_nilai_lain_keluaran);
        $sheet->setCellValue('K5', (int) $masa->ppn_keluaran);
        $sheet->setCellValue('L5', 0);
    }

    private function tulisTrxCode($sheet): void
    {
        $sheet->setTitle('TrxCode');
        $sheet->getColumnDimension('A')->setWidth(28.83);
        $sheet->getColumnDimension('B')->setWidth(129.66);

        $sheet->setCellValue('A1', 'Kode');
        $sheet->setCellValue('B1', 'DESCRIPTION');
        $sheet->getStyle('A1:B1')->getFont()->setBold(true)->setSize(12);

        $baris = [
            ['Normal', 'Untuk Lampiran I.A.5'],
            ['07', 'Untuk Lampiran I.A.9'],
            ['08', 'Untuk Lampiran I.A.9'],
            ['NoVAT', 'Untuk Lampiran I.B'],
        ];
        $row = 2;
        foreach ($baris as [$kode, $ket]) {
            $sheet->setCellValueExplicit('A'.$row, $kode, DataType::TYPE_STRING);
            $sheet->setCellValue('B'.$row, $ket);
            $sheet->getStyle('A'.$row.':B'.$row)->getFont()->setSize(12);
            $row++;
        }
    }

    private function tulisReferensiSederhana($sheet, string $judul, string $h1, string $h2, array $baris, int $mulai): void
    {
        $sheet->setTitle($judul);
        $sheet->setCellValue('A'.$mulai, $h1);
        $sheet->setCellValue('B'.$mulai, $h2);
        $row = $mulai + 1;
        foreach ($baris as [$a, $b]) {
            $sheet->setCellValueExplicit('A'.$row, $a, DataType::TYPE_STRING);
            $sheet->setCellValue('B'.$row, $b);
            $row++;
        }
    }

    private function simpanXlsx(Spreadsheet $spreadsheet, string $nama): string
    {
        $dir = storage_path('app/private/export');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $path = $dir.'/'.$nama;
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    // ------------------------------------------------------------------
    // XML (Lampiran I.A.5 — retail agregat bulanan)
    // ------------------------------------------------------------------

    public function bangunXml(PpnMasa $masa): string
    {
        $esc = fn ($v) => htmlspecialchars((string) $v, ENT_XML1, 'UTF-8');

        $out = '<?xml version="1.0" encoding="utf-8" ?>'."\n";
        $out .= '<RetailInvoiceBulk xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="schema.xsd">'."\n";
        $out .= "\t<TIN>".$esc($masa->npwp)."</TIN>\n";
        $out .= "\t<TaxPeriodMonth>".$masa->masa."</TaxPeriodMonth>\n";
        $out .= "\t<TaxPeriodYear>".$masa->tahun."</TaxPeriodYear>\n";
        $out .= "\t<ListOfRetailInvoice>\n";
        $out .= "\t\t<RetailInvoice>\n";
        $out .= "\t\t\t<TrxCode>Normal</TrxCode>\n";
        $out .= "\t\t\t<!--Normal = field IA5-->\n";
        $out .= "\t\t\t<BuyerName>-</BuyerName>\n";
        $out .= "\t\t\t<BuyerIdOpt>NIK</BuyerIdOpt>\n";
        $out .= "\t\t\t<BuyerIdNumber>0000000000000000</BuyerIdNumber>\n";
        $out .= "\t\t\t<GoodServiceOpt>A</GoodServiceOpt>\n";
        $out .= "\t\t\t<SerialNo>".$esc($masa->serialDefault())."</SerialNo>\n";
        $out .= "\t\t\t<TransactionDate>".$masa->tanggalPenjualanEfektif()."</TransactionDate>\n";
        $out .= "\t\t\t<TaxBaseSellingPrice>".$masa->dpp_keluaran."</TaxBaseSellingPrice>\n";
        $out .= "\t\t\t<OtherTaxBaseSellingPrice>".$masa->dpp_nilai_lain_keluaran."</OtherTaxBaseSellingPrice>\n";
        $out .= "\t\t\t<VAT>".$masa->ppn_keluaran."</VAT>\n";
        $out .= "\t\t\t<STLG>0</STLG>\n";
        // Info tidak termasuk daftar field pada sheet referensi template → dikosongkan
        // (nilai "Info" hanya dipakai sebagai catatan pada Excel Induk).
        $out .= "\t\t\t<Info/>\n";
        $out .= "\t\t</RetailInvoice>\n";
        $out .= "\t</ListOfRetailInvoice>\n";
        $out .= '</RetailInvoiceBulk>';

        return $out;
    }
}
