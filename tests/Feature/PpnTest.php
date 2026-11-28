<?php

namespace Tests\Feature;

use App\Models\ExportBatch;
use App\Models\PpnMasa;
use App\Models\PpnMasukan;
use App\Models\TokoSetting;
use App\Models\User;
use App\Services\BackupService;
use App\Services\PpnExportService;
use App\Services\PpnMasaService;
use App\Services\PpnMasukanImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PpnTest extends TestCase
{
    use RefreshDatabase;

    // ---- Rumus (angka contoh CV TERMINAL BAN Okt 2026) ----

    public static function vektorKeluaran(): array
    {
        return [
            // bruto, tarif, num, den, dpp, dnl, ppn
            [1467098874, 12, 11, 12, 1321710697, 1211568139, 145388176],
            [5820000, 12, 11, 12, 5243243, 4806306, 576756],
            [0, 12, 11, 12, 0, 0, 0],
            [1110000, 11, 1, 1, 1000000, 1000000, 110000],
        ];
    }

    #[DataProvider('vektorKeluaran')]
    public function test_rumus_keluaran(int $bruto, int $tarif, int $num, int $den, int $dpp, int $dnl, int $ppn): void
    {
        $this->assertSame(
            ['dpp' => $dpp, 'dpp_nilai_lain' => $dnl, 'ppn' => $ppn],
            PpnMasaService::hitungKeluaran($bruto, $tarif, $num, $den)
        );
    }

    public function test_bruto_penjualan_dari_transaksi_tersimpan(): void
    {
        $masa = PpnMasa::create(['masa' => 10, 'tahun' => 2026, 'npwp' => '1000000009989210']);

        \App\Models\TransaksiPenjualan::create([
            'ref_transaksi' => 'INV-A', 'tanggal_waktu' => '2026-10-05 10:00:00',
            'total' => 1110000, 'status' => 'tersimpan', 'sumber' => 'manual',
        ]);
        \App\Models\TransaksiPenjualan::create([
            'ref_transaksi' => 'INV-B', 'tanggal_waktu' => '2026-10-31 23:00:00',
            'total' => 2220000, 'status' => 'tersimpan', 'sumber' => 'manual',
        ]);
        // draft & beda bulan tidak dihitung
        \App\Models\TransaksiPenjualan::create([
            'ref_transaksi' => 'INV-C', 'tanggal_waktu' => '2026-10-10 10:00:00',
            'total' => 999, 'status' => 'draft', 'sumber' => 'manual',
        ]);
        \App\Models\TransaksiPenjualan::create([
            'ref_transaksi' => 'INV-D', 'tanggal_waktu' => '2026-11-01 00:10:00',
            'total' => 555, 'status' => 'tersimpan', 'sumber' => 'manual',
        ]);

        $this->assertSame(3330000, app(PpnMasaService::class)->brutoPenjualan($masa));
    }

    // ---- Impor PPN masukan ----

    private function tulisXlsx(array $header, array $rows, string $namaSheet = 'data'): string
    {
        $s = new Spreadsheet;
        $sh = $s->getActiveSheet();
        $sh->setTitle($namaSheet);
        foreach ($header as $i => $h) {
            $sh->setCellValue(chr(ord('A') + $i).'1', $h);
        }
        $r = 2;
        foreach ($rows as $row) {
            foreach ($row as $i => $v) {
                $sh->setCellValueExplicit(chr(ord('A') + $i).$r, (string) $v, DataType::TYPE_STRING);
            }
            $r++;
        }
        $path = tempnam(sys_get_temp_dir(), 'ppn').'.xlsx';
        (new XlsxWriter($s))->save($path);

        return $path;
    }

    public function test_impor_masukan_mengabaikan_baris_rekap_dan_idempoten(): void
    {
        $masa = PpnMasa::create(['masa' => 10, 'tahun' => 2026, 'npwp' => '1000000009989210']);

        $header = ['No.', 'Nama Penjual Barang Kena Pajak', 'Nomor Identitas WP', 'Faktur Pajak/Dokumen Tertentu', 'Faktur Pajak/Dokumen Tertentu', 'Harga Jual/Penggantian/DPP', 'DPP Nilai Lain/ DPP (Rupiah)', 'PPN (Rupiah)', 'PPnBM (Rupiah)', 'Kode dan Nomor Seri Faktur'];
        $path = $this->tulisXlsx($header, [
            ['1', 'TRIJAYA PERKASA ABADI', '0014246573731000', '04002600411265803', '2026-10-03T00:00:00+07:00', '17252255', '15814567', '1897748', '0', ''],
            ['2', 'TRIJAYA PERKASA ABADI', '0014246573731000', '04002600411245565', '2026-10-02T00:00:00+07:00', '27863510', '25541551', '3064986', '0', ''],
            // baris rekap/ringkasan: nama kosong → dilewati
            ['', '', '', '', 'pembelian', '1245721675', '1141911537', '137029386', '0', ''],
        ]);

        $svc = app(PpnMasukanImportService::class);
        $hasil = $svc->import($masa, $path);
        $this->assertSame(['dibuat' => 2, 'diupdate' => 0, 'dilewati' => 1], $hasil);
        $this->assertSame(4962734, (int) $masa->masukan()->sum('ppn'));

        $ulang = $svc->import($masa, $path);
        $this->assertSame(['dibuat' => 0, 'diupdate' => 2, 'dilewati' => 1], $ulang);
        $this->assertSame(2, $masa->masukan()->count());
    }

    public function test_impor_masukan_nomor_faktur_invalid_ditolak(): void
    {
        $masa = PpnMasa::create(['masa' => 10, 'tahun' => 2026, 'npwp' => '1000000009989210']);
        $header = ['Nama Penjual', 'Nomor Identitas WP', 'Faktur Pajak/Dokumen Tertentu', 'Faktur Pajak/Dokumen Tertentu', 'Harga Jual/Penggantian/DPP', 'DPP Nilai Lain', 'PPN (Rupiah)'];
        $path = $this->tulisXlsx($header, [
            ['SUPPLIER', '0014246573731000', '123', '2026-10-03', '1000000', '916667', '110000'],
        ]);

        try {
            app(PpnMasukanImportService::class)->import($masa, $path);
            $this->fail('Harus lempar ImportFileException');
        } catch (\App\Exceptions\ImportFileException $e) {
            $this->assertStringContainsString('nomor faktur tidak valid', strtolower(implode(' ', $e->getErrors())));
        }
        $this->assertSame(0, PpnMasukan::count());
    }

    // ---- Hitung SPT & kompensasi ----

    private function masaDenganMasukan(): PpnMasa
    {
        $masa = PpnMasa::create([
            'masa' => 10, 'tahun' => 2026, 'npwp' => '1000000009989210',
            'tarif_ppn' => 12, 'faktor_num' => 11, 'faktor_den' => 12,
            'bruto_override' => 1467098874,
        ]);
        PpnMasukan::create([
            'ppn_masa_id' => $masa->id, 'nama_penjual' => 'A', 'nomor_faktur' => '04002600411265803',
            'tanggal_faktur' => '2026-10-03', 'dpp' => 17252255, 'dpp_nilai_lain' => 15814567, 'ppn' => 1897748,
        ]);
        PpnMasukan::create([
            'ppn_masa_id' => $masa->id, 'nama_penjual' => 'B', 'nomor_faktur' => '04002600411245565',
            'tanggal_faktur' => '2026-10-02', 'dpp' => 27863510, 'dpp_nilai_lain' => 25541551, 'ppn' => 3064986,
        ]);

        app(PpnMasaService::class)->hitungUlang($masa);

        return $masa;
    }

    public function test_hitung_spt_kb_dan_kompensasi(): void
    {
        $masa = $this->masaDenganMasukan();

        $this->assertSame(1321710697, $masa->dpp_keluaran);
        $this->assertSame(1211568139, $masa->dpp_nilai_lain_keluaran);
        $this->assertSame(145388176, $masa->ppn_keluaran);
        $this->assertSame(4962734, $masa->ppn_masukan);
        $this->assertSame(145388176 - 4962734, $masa->kurang_lebih);
    }

    public function test_kompensasi_lb_ditawarkan_ke_masa_berikutnya(): void
    {
        $sept = PpnMasa::create([
            'masa' => 9, 'tahun' => 2026, 'npwp' => '1000000009989210',
            'bruto_override' => 0, 'ppn_masukan' => 500000, 'kurang_lebih' => -500000,
        ]);
        $this->assertSame(500000, app(PpnMasaService::class)->saranKompensasi(10, 2026));

        // Desember → Januari tahun berikutnya
        PpnMasa::create(['masa' => 12, 'tahun' => 2026, 'npwp' => '1000000009989210', 'kurang_lebih' => -250000]);
        $this->assertSame(250000, app(PpnMasaService::class)->saranKompensasi(1, 2027));
    }

    // ---- Export ----

    public function test_xml_retail_persis_struktur_template(): void
    {
        $masa = $this->masaDenganMasukan();
        $masa->update(['tanggal_penjualan' => '2026-10-30']);
        $xml = app(PpnExportService::class)->bangunXml($masa->fresh());

        $this->assertStringStartsWith('<?xml version="1.0" encoding="utf-8" ?>'."\n", $xml);
        $this->assertStringContainsString('<RetailInvoiceBulk xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="schema.xsd">', $xml);
        $this->assertStringContainsString("\t<TIN>1000000009989210</TIN>\n", $xml);
        $this->assertStringContainsString("\t\t\t<TrxCode>Normal</TrxCode>\n\t\t\t<!--Normal = field IA5-->\n", $xml);
        $this->assertStringContainsString('<BuyerIdOpt>NIK</BuyerIdOpt>', $xml);
        $this->assertStringContainsString('<BuyerIdNumber>0000000000000000</BuyerIdNumber>', $xml);
        $this->assertStringContainsString('<SerialNo>INV-10-2026</SerialNo>', $xml);
        $this->assertStringContainsString('<TaxBaseSellingPrice>1321710697</TaxBaseSellingPrice>', $xml);
        $this->assertStringContainsString('<OtherTaxBaseSellingPrice>1211568139</OtherTaxBaseSellingPrice>', $xml);
        $this->assertStringContainsString('<VAT>145388176</VAT>', $xml);
        $this->assertStringContainsString('<Info/>', $xml);
        $this->assertStringEndsWith('</RetailInvoiceBulk>', $xml);
        $this->assertStringNotContainsString("\r\n", $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_excel_induk_persis_5_sheet_dan_data(): void
    {
        $masa = $this->masaDenganMasukan();
        $masa->update(['tanggal_penjualan' => '2026-10-30']);
        $spreadsheet = app(PpnExportService::class)->bangunSpreadsheet($masa->fresh());

        $this->assertSame(['Validation on xml', 'DATA', 'GoodsService', 'TrxCode', 'Buyer ID'], $spreadsheet->getSheetNames());

        $data = $spreadsheet->getSheetByName('DATA');
        $this->assertSame('NPWP', $data->getCell('A1')->getValue());
        $this->assertSame('1000000009989210', $data->getCell('B1')->getValue());
        $this->assertSame(10, $data->getCell('B2')->getValue());
        $this->assertSame(2026, $data->getCell('B3')->getValue());
        $this->assertSame('TrxCode', $data->getCell('B4')->getValue());
        $this->assertSame('Normal', $data->getCell('B5')->getValue());
        $this->assertSame('-', $data->getCell('C5')->getValue());
        $this->assertSame('NIK', $data->getCell('D5')->getValue());
        $this->assertSame('0000000000000000', $data->getCell('E5')->getValue());
        $this->assertSame('A', $data->getCell('F5')->getValue());
        $this->assertSame('INV-10-2026', $data->getCell('G5')->getValue());
        $this->assertSame(1321710697, $data->getCell('I5')->getValue());
        $this->assertSame(1211568139, $data->getCell('J5')->getValue());
        $this->assertSame(145388176, $data->getCell('K5')->getValue());
        $this->assertSame(0, $data->getCell('L5')->getValue());
        $this->assertSame('ok', $data->getCell('M5')->getValue());

        $validation = $spreadsheet->getSheetByName('Validation on xml');
        $this->assertStringContainsString('<RetailInvoiceBulk', (string) $validation->getCell('A1')->getValue());
        $this->assertSame('TIN', $validation->getCell('B25')->getValue());

        $trx = $spreadsheet->getSheetByName('TrxCode');
        $this->assertSame('Normal', $trx->getCell('A2')->getValue());
        $this->assertSame('Untuk Lampiran I.A.5', $trx->getCell('B2')->getValue());
    }

    public function test_export_mencatat_batch_dan_bisa_dihapus(): void
    {
        $this->authUser();
        $masa = $this->masaDenganMasukan();
        $hasil = app(PpnExportService::class)->export($masa);

        $this->assertTrue($hasil['ok']);
        $this->assertSame(['ppn-retail-2026-10.xlsx', 'ppn-retail-2026-10.xml'], $hasil['files']);
        $this->assertSame('PPN', $hasil['export_batch']->format);
        foreach ($hasil['files'] as $f) {
            $this->assertFileExists(storage_path('app/private/export/'.$f));
        }

        $this->delete(route('export.destroy', $hasil['export_batch']))->assertRedirect();
        $this->assertSame(0, ExportBatch::where('format', 'PPN')->count());
        foreach ($hasil['files'] as $f) {
            $this->assertFileDoesNotExist(storage_path('app/private/export/'.$f));
        }
    }

    public function test_export_gagal_bila_npwp_tidak_valid(): void
    {
        $masa = PpnMasa::create(['masa' => 10, 'tahun' => 2026, 'npwp' => '123', 'bruto_override' => 1000000]);
        app(PpnMasaService::class)->hitungUlang($masa);

        $hasil = app(PpnExportService::class)->export($masa);
        $this->assertFalse($hasil['ok']);
        $this->assertSame([], $hasil['files']);
    }

    // ---- HTTP ----

    private function authUser(): User
    {
        $u = User::create(['name' => 'Admin', 'email' => 'ppn@a.id', 'password' => 'pass1234']);
        $this->actingAs($u);

        return $u;
    }

    public function test_halaman_ppn_butuh_login(): void
    {
        $this->get(route('ppn.index'))->assertRedirect(route('login'));
    }

    public function test_alur_http_buat_masa_impor_export(): void
    {
        $this->authUser();
        TokoSetting::utama()->update(['npwp' => '1000000009989210']);

        $this->post(route('ppn.store'), ['masa' => 10, 'tahun' => 2026])->assertRedirect();
        $masa = PpnMasa::where('masa', 10)->where('tahun', 2026)->firstOrFail();
        $this->assertSame('1000000009989210', $masa->npwp);
        $this->assertSame(12, $masa->tarif_ppn);

        $this->get(route('ppn.show', $masa))->assertOk()->assertSee('PPN 10/2026');

        $header = ['Nama Penjual', 'Nomor Identitas WP', 'Faktur Pajak/Dokumen Tertentu', 'Faktur Pajak/Dokumen Tertentu', 'Harga Jual/Penggantian/DPP', 'DPP Nilai Lain', 'PPN (Rupiah)'];
        $path = $this->tulisXlsx($header, [
            ['TRIJAYA', '0014246573731000', '04002600411265803', '2026-10-03', '17252255', '15814567', '1897748'],
        ]);
        $this->post(route('ppn.masukan.import', $masa), [
            'file' => new UploadedFile($path, 'masukan.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])->assertRedirect(route('ppn.show', $masa));
        $this->assertSame(1, $masa->masukan()->count());
        $this->assertDatabaseHas('ppn_masas', ['id' => $masa->id, 'ppn_masukan' => 1897748]);

        $this->put(route('ppn.update', $masa), [
            'bruto_override' => 1467098874,
            'kompensasi_awal' => 0,
            'ntpn' => '1234567890',
            'tanggal_bayar' => '2026-11-10',
            'tanggal_lapor' => '2026-11-30',
            'status' => 'final',
        ])->assertRedirect();
        $masa->refresh();
        $this->assertSame(145388176, $masa->ppn_keluaran);
        $this->assertSame('final', $masa->status);
        $this->assertSame('sudah', $masa->statusBayar());

        $this->post(route('ppn.export', $masa))->assertRedirect(route('ppn.show', $masa));
        $this->assertFileExists(storage_path('app/private/export/ppn-retail-2026-10.xml'));

        $this->delete(route('ppn.masukan.destroy', [$masa, $masa->masukan()->first()]))->assertRedirect();
        $this->assertSame(0, $masa->masukan()->count());
        $this->assertSame(0, $masa->fresh()->ppn_masukan);
    }

    // ---- Backup ----

    public function test_backup_memuat_tabel_ppn(): void
    {
        $masa = $this->masaDenganMasukan();
        $hasil = app(BackupService::class)->buat();

        $this->assertSame(1, $hasil['tabel']['ppn_masas']);
        $this->assertSame(2, $hasil['tabel']['ppn_masukans']);

        app(BackupService::class)->restore(BackupService::direktori().'/'.$hasil['nama']);
        $this->assertSame(2, PpnMasukan::count());
        $this->assertSame(1, PpnMasa::count());
    }

    // ---- Validasi file (MIME tidak standar) ----

    /** Urutkan ulang arsip agar [Content_Types].xml di akhir → finfo mendeteksi application/zip. */
    private function jadikanMimeZip(string $path): void
    {
        $src = new \ZipArchive;
        $src->open($path);
        $entries = [];
        for ($i = 0; $i < $src->numFiles; $i++) {
            $nama = $src->getNameIndex($i);
            $entries[$nama] = $src->getFromIndex($i);
        }
        $src->close();

        $ct = $entries['[Content_Types].xml'] ?? null;
        unset($entries['[Content_Types].xml']);

        @unlink($path);
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE);
        foreach ($entries as $nama => $isi) {
            $zip->addFromString($nama, $isi);
        }
        if ($ct !== null) {
            $zip->addFromString('[Content_Types].xml', $ct);
        }
        $zip->close();
    }

    private function headerSeptember(): array
    {
        return ['NPWP Penjual', 'Nama Penjual', 'Nomor Faktur Pajak', 'Tanggal Faktur Pajak', 'Masa Pajak', 'Tahun', 'Status Faktur', 'Harga Jual/Penggantian/DPP', 'DPP Nilai Lain/DPP', 'PPN', 'PPnBM'];
    }

    public function test_file_xlsx_dengan_mime_zip_tetap_diterima(): void
    {
        $this->authUser();
        $masa = PpnMasa::create(['masa' => 9, 'tahun' => 2026, 'npwp' => '1000000009989210']);

        $path = $this->tulisXlsx($this->headerSeptember(), [
            ['0030943294732000', 'INDOBAN RODAKENCANA ABADI', '04002600405184797', '2026-09-29T00:00:00', 'September', '2026', 'APPROVED', '16554000', '15174500', '1820940', '0'],
        ]);
        $this->jadikanMimeZip($path);

        $this->post(route('ppn.masukan.import', $masa), [
            'file' => new UploadedFile($path, 'data_export_1795796197503.xlsx', null, null, true),
        ])->assertRedirect(route('ppn.show', $masa));

        $this->assertSame(1, $masa->masukan()->count());
        $this->assertSame(1820940, $masa->fresh()->ppn_masukan);
    }

    public function test_file_zip_biasa_rename_xlsx_ditolak(): void
    {
        $this->authUser();
        $masa = PpnMasa::create(['masa' => 9, 'tahun' => 2026, 'npwp' => '1000000009989210']);

        $path = tempnam(sys_get_temp_dir(), 'fake').'.xlsx';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('readme.txt', 'bukan excel');
        $zip->close();

        $this->post(route('ppn.masukan.import', $masa), [
            'file' => new UploadedFile($path, 'fake.xlsx', null, null, true),
        ])->assertSessionHasErrors('file');

        $this->assertSame(0, $masa->masukan()->count());
    }

    public function test_file_masa_berbeda_ditolak(): void
    {
        $this->authUser();
        $masa = PpnMasa::create(['masa' => 10, 'tahun' => 2026, 'npwp' => '1000000009989210']);

        $path = $this->tulisXlsx($this->headerSeptember(), [
            ['0030943294732000', 'INDOBAN RODAKENCANA ABADI', '04002600405184797', '2026-09-29T00:00:00', 'September', '2026', 'APPROVED', '16554000', '15174500', '1820940', '0'],
        ]);

        $this->post(route('ppn.masukan.import', $masa), [
            'file' => new UploadedFile($path, 'september.xlsx', null, null, true),
        ])->assertSessionHas('import_errors');

        $this->assertSame(0, $masa->masukan()->count());
    }

    public function test_ppn_masukan_hanya_menghitung_approved(): void
    {
        $masa = PpnMasa::create([
            'masa' => 9, 'tahun' => 2026, 'npwp' => '1000000009989210', 'bruto_override' => 1110000,
        ]);
        $dasar = ['ppn_masa_id' => $masa->id, 'nama_penjual' => 'X', 'tanggal_faktur' => '2026-09-10', 'dpp' => 1000000, 'dpp_nilai_lain' => 916667];

        PpnMasukan::create($dasar + ['nomor_faktur' => '04002600000000001', 'ppn' => 110000, 'status_faktur' => 'APPROVED']);
        PpnMasukan::create($dasar + ['nomor_faktur' => '04002600000000002', 'ppn' => 50000, 'status_faktur' => 'CANCELED']);

        app(PpnMasaService::class)->hitungUlang($masa);

        $this->assertSame(110000, $masa->fresh()->ppn_masukan);
    }

    // ---- Bukti dokumen (tanda terima Coretax & bukti bayar) ----

    public function test_simpan_bukti_dokumen_ppn(): void
    {
        $this->authUser();
        $masa = $this->masaDenganMasukan();

        $this->put(route('ppn.update', $masa), [
            'kompensasi_awal' => 0,
            'bukti_terima_url' => 'https://drive.google.com/file/d/terima-ppn/view',
            'bukti_bayar_url' => 'https://drive.google.com/file/d/bayar-ppn/view',
            'status' => 'draft',
        ])->assertRedirect();

        $masa->refresh();
        $this->assertSame('https://drive.google.com/file/d/terima-ppn/view', $masa->bukti_terima_url);
        $this->assertSame('https://drive.google.com/file/d/bayar-ppn/view', $masa->bukti_bayar_url);
        $this->get(route('ppn.index'))->assertOk()->assertSee('Terima')->assertSee('Bayar');
    }

    public function test_bukti_ppn_menolak_link_bukan_url(): void
    {
        $this->authUser();
        $masa = $this->masaDenganMasukan();

        $this->put(route('ppn.update', $masa), [
            'bukti_bayar_url' => 'bukan-url',
        ])->assertSessionHasErrors('bukti_bayar_url');

        $this->assertNull($masa->fresh()->bukti_bayar_url);
    }

    public function test_bukti_ppn_tidak_bocor_ke_export(): void
    {
        $masa = $this->masaDenganMasukan();
        $masa->update([
            'bukti_terima_url' => 'https://drive.google.com/RAHASIA-TERIMA',
            'bukti_bayar_url' => 'https://drive.google.com/RAHASIA-BAYAR',
        ]);

        $svc = app(PpnExportService::class);
        $xml = $svc->bangunXml($masa->fresh());
        $this->assertStringNotContainsString('RAHASIA', $xml);
        $this->assertStringNotContainsStringIgnoringCase('drive.google', $xml);

        $ditemukan = [];
        foreach ($svc->bangunSpreadsheet($masa->fresh())->getSheetNames() as $nama) {
            $sheet = $svc->bangunSpreadsheet($masa->fresh())->getSheetByName($nama);
            foreach ($sheet->toArray(null, true, true, true) as $row) {
                foreach ($row as $v) {
                    if (is_string($v) && str_contains($v, 'RAHASIA')) {
                        $ditemukan[] = $nama;
                    }
                }
            }
        }
        $this->assertSame([], $ditemukan);
    }
}
