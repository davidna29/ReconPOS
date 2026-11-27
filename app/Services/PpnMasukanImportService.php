<?php

namespace App\Services;

use App\Exceptions\ImportFileException;
use App\Models\PpnMasa;
use App\Models\PpnMasukan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;

/**
 * Impor PPN masukan dari ekspor Coretax ("data_export_*.xlsx") atau
 * sheet "data" pada rekap bulanan. Baris rekap/ringkasan (Nama Penjual kosong)
 * otomatis diabaikan. Upsert by nomor faktur → impor ulang tidak menggandakan.
 */
class PpnMasukanImportService
{
    public function __construct(private ExcelImportService $excel) {}

    private function pastikanEkstensiExcel(): void
    {
        $kurang = $this->excel->cekEkstensiExcel();
        if (count($kurang) > 0) {
            $daftar = collect($kurang)->map(fn ($ket, $ext) => $ext.' ('.$ket.')')->implode(', ');

            throw new ImportFileException([], 'Server belum mengaktifkan ekstensi PHP yang dibutuhkan untuk Excel: '.$daftar.'.');
        }
    }

    /**
     * @return array{dibuat: int, diupdate: int, dilewati: int}
     */
    public function import(PpnMasa $masa, string $path): array
    {
        $this->pastikanEkstensiExcel();

        if (! file_exists($path)) {
            throw new ImportFileException([], 'File tidak ditemukan.');
        }

        $reader = new XlsxReader;
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getSheetByName('data') ?? $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, true);

        [$headerIndex, $map] = $this->deteksiHeader($rows);
        if (! $map) {
            throw new ImportFileException([], 'Header tidak dikenali. Pastikan file ekspor PPN masukan Coretax (kolom Nama Penjual, Nomor Faktur, DPP, PPN).');
        }

        $errors = [];
        $barisOk = [];
        $dilewati = 0;
        $seen = [];
        $masaDitemukan = [];

        foreach (array_slice($rows, $headerIndex + 1) as $row) {
            $nama = trim((string) ($row[$map['nama']] ?? ''));
            $dppRaw = $row[$map['dpp']] ?? null;

            // Baris rekap/ringkasan (nama kosong / angka bukan nominal) → lewati.
            if ($nama === '' || ! is_numeric($dppRaw)) {
                $dilewati++;

                continue;
            }

            $nomor = preg_replace('/\D/', '', (string) ($row[$map['nomor_faktur']] ?? ''));
            if (strlen($nomor) < 16) {
                $errors[] = 'Faktur "'.$nama.'": nomor faktur tidak valid ('.($row[$map['nomor_faktur']] ?? '-').').';

                continue;
            }
            if (isset($seen[$nomor])) {
                $errors[] = 'Nomor faktur '.$nomor.' duplikat di dalam file.';

                continue;
            }
            $seen[$nomor] = true;

            // Catat masa pajak yang tertulis di file (untuk cek kesesuaian masa tujuan).
            if (isset($map['masa'], $map['tahun'])) {
                $bulanFile = $this->namaBulanKeAngka((string) ($row[$map['masa']] ?? ''));
                $tahunFile = trim((string) ($row[$map['tahun']] ?? ''));
                if ($bulanFile && is_numeric($tahunFile)) {
                    $kunci = sprintf('%02d/%04d', $bulanFile, (int) $tahunFile);
                    $masaDitemukan[$kunci] = ($masaDitemukan[$kunci] ?? 0) + 1;
                }
            }

            $tanggal = $this->parseTanggal($row[$map['tanggal']] ?? null);
            if (! $tanggal) {
                $errors[] = 'Faktur '.$nomor.': tanggal faktur tidak valid.';

                continue;
            }

            $status = isset($map['status'])
                ? (strtoupper(trim((string) ($row[$map['status']] ?? 'APPROVED'))) ?: 'APPROVED')
                : 'APPROVED';
            $masaPengkreditan = null;
            if (isset($map['masa_pengkreditan'])) {
                $mp = trim((string) ($row[$map['masa_pengkreditan']] ?? ''));
                $tp = isset($map['tahun_pengkreditan'])
                    ? trim((string) ($row[$map['tahun_pengkreditan']] ?? ''))
                    : '';
                if ($mp !== '' && $tp !== '' && is_numeric($tp)) {
                    $bulan = $this->namaBulanKeAngka($mp);
                    if ($bulan) {
                        $masaPengkreditan = sprintf('%04d-%02d', (int) $tp, $bulan);
                    }
                }
            }

            $barisOk[] = [
                'nama_penjual' => $nama,
                'npwp_penjual' => $this->normalisasiNpwp($row[$map['npwp']] ?? null),
                'nomor_faktur' => $nomor,
                'tanggal_faktur' => $tanggal,
                'dpp' => (int) round((float) $dppRaw),
                'dpp_nilai_lain' => isset($map['dnl']) && is_numeric($row[$map['dnl']] ?? null)
                    ? (int) round((float) $row[$map['dnl']])
                    : 0,
                'ppn' => isset($map['ppn']) && is_numeric($row[$map['ppn']] ?? null)
                    ? (int) round((float) $row[$map['ppn']])
                    : 0,
                'ppnbm' => isset($map['ppnbm']) && is_numeric($row[$map['ppnbm']] ?? null)
                    ? (int) round((float) $row[$map['ppnbm']])
                    : 0,
                'status_faktur' => $status,
                'masa_pengkreditan' => $masaPengkreditan,
                'sumber_file' => basename($path),
            ];
        }

        if (count($masaDitemukan) > 0) {
            $tujuan = sprintf('%02d/%04d', $masa->masa, $masa->tahun);
            $asing = array_values(array_diff(array_keys($masaDitemukan), [$tujuan]));
            if (count($asing) > 0) {
                throw new ImportFileException([], 'File ini berisi faktur masa '.implode(', ', $asing)
                    .', bukan masa '.$tujuan.'. Buka masa yang sesuai lalu impor ulang.');
            }
        }

        if (count($errors) > 0) {
            throw new ImportFileException(array_slice($errors, 0, 50));
        }
        if (count($barisOk) === 0) {
            throw new ImportFileException([], 'Tidak ada faktur masukan yang bisa diimpor dari file ini.');
        }

        $dibuat = 0;
        $diupdate = 0;
        DB::transaction(function () use ($masa, $barisOk, &$dibuat, &$diupdate) {
            foreach ($barisOk as $r) {
                $row = PpnMasukan::where('nomor_faktur', $r['nomor_faktur'])->first();
                if ($row) {
                    $row->update(array_merge($r, ['ppn_masa_id' => $masa->id]));
                    $diupdate++;
                } else {
                    PpnMasukan::create(array_merge($r, ['ppn_masa_id' => $masa->id]));
                    $dibuat++;
                }
            }
        });

        return ['dibuat' => $dibuat, 'diupdate' => $diupdate, 'dilewati' => $dilewati];
    }

    /**
     * Deteksi baris header + kolom penting berdasarkan teks header (bukan posisi).
     *
     * @return array{0: int, 1: array|null}
     */
    private function deteksiHeader(array $rows): array
    {
        $terbaik = [-1, null, 0];
        $pos = 0;

        foreach ($rows as $row) {
            $norm = [];
            foreach ($row as $col => $val) {
                $norm[$col] = $this->norm((string) $val);
            }

            $map = [
                'nama' => $this->cari($norm, fn ($h) => str_contains($h, 'nama pen')),
                'npwp' => $this->cari($norm, fn ($h) => str_contains($h, 'nomor identitas') || str_contains($h, 'npwp pen')),
                'dpp' => $this->cari($norm, fn ($h) => str_contains($h, 'dpp') && ! str_contains($h, 'nilai lain')
                    || str_contains($h, 'harga jual/penggantian') || str_contains($h, 'harga beli/pengganti')),
                'dnl' => $this->cari($norm, fn ($h) => str_contains($h, 'dpp nilai lain')),
                'ppn' => $this->cari($norm, fn ($h) => (str_starts_with($h, 'ppn') || str_contains($h, 'ppn (rupiah)'))
                    && ! str_contains($h, 'ppnbm')),
                'ppnbm' => $this->cari($norm, fn ($h) => str_contains($h, 'ppnbm')),
                'tanggal' => $this->cari($norm, fn ($h) => str_contains($h, 'tanggal')),
                'status' => $this->cari($norm, fn ($h) => str_contains($h, 'status')),
                'masa_pengkreditan' => $this->cari($norm, fn ($h) => str_contains($h, 'masa pajak pengkredi')),
                'tahun_pengkreditan' => $this->cari($norm, fn ($h) => str_contains($h, 'tahun pajak pengkred')),
                'masa' => $this->cari($norm, fn ($h) => str_contains($h, 'masa pajak') && ! str_contains($h, 'pengkredi')),
                'tahun' => $this->cari($norm, fn ($h) => (str_starts_with($h, 'tahun') || $h === 'tahun') && ! str_contains($h, 'pengkred')),
            ];

            // Nomor faktur: kolom "faktur" yang bukan tanggal dan bukan "kode dan nomor seri".
            $map['nomor_faktur'] = $this->cari($norm, fn ($h) => (str_contains($h, 'faktur') || str_contains($h, 'nomor faktur'))
                && ! str_contains($h, 'tanggal')
                && ! str_contains($h, 'kode dan nomor seri'));

            // Fallback berbasis nilai: header kadang sama (faktur nomor vs tanggal).
            if ($map['tanggal'] === null) {
                $map['tanggal'] = $this->cariKolomDenganNilai($rows, $pos, fn ($v) => $this->parseTanggal($v) !== null);
            }
            if ($map['nomor_faktur'] === null) {
                $map['nomor_faktur'] = $this->cariKolomDenganNilai($rows, $pos, function ($v) {
                    $s = preg_replace('/\D/', '', (string) $v);

                    return strlen($s) >= 16 && strlen($s) <= 20;
                });
            }

            $skor = 0;
            foreach (['nama', 'dpp', 'ppn', 'nomor_faktur', 'tanggal'] as $k) {
                if ($map[$k] !== null) {
                    $skor++;
                }
            }
            if ($skor > $terbaik[2]) {
                $terbaik = [$pos, $map, $skor];
            }
            $pos++;
        }

        if ($terbaik[2] < 4) {
            return [-1, null];
        }

        // Buang key opsional yang tidak ketemu agar tidak undefined saat dipakai.
        $map = array_filter($terbaik[1], fn ($v) => $v !== null);

        return [$terbaik[0], $map];
    }

    private function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));

        return preg_replace('/\s+/', ' ', $s);
    }

    private function cari(array $norm, \Closure $predikat): ?string
    {
        foreach ($norm as $col => $h) {
            if ($h !== '' && $predikat($h)) {
                return (string) $col;
            }
        }

        return null;
    }

    /**
     * Cari kolom berdasarkan isi nilai (bukan header) — beberapa kolom ekspor
     * Coretax memakai teks header yang sama (nomor vs tanggal faktur).
     */
    private function cariKolomDenganNilai(array $rows, int $posHeader, \Closure $cocok): ?string
    {
        $contoh = array_slice(array_values($rows), $posHeader + 1, 8);
        if (count($contoh) === 0) {
            return null;
        }

        $kandidat = [];
        foreach ($contoh as $baris) {
            foreach ($baris as $col => $val) {
                if (trim((string) $val) === '') {
                    continue;
                }
                $kandidat[$col] = ($kandidat[$col] ?? 0) + ($cocok($val) ? 1 : 0);
            }
        }

        arsort($kandidat);
        $col = array_key_first($kandidat);
        if ($col !== null && ($kandidat[$col] ?? 0) >= max(1, (int) ceil(count($contoh) * 0.5))) {
            return (string) $col;
        }

        return null;
    }

    private function parseTanggal(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->format('Y-m-d');
        }
        $s = trim((string) $value);
        if ($s === '') {
            return null;
        }
        // Format Coretax: 2026-10-16T00:00:00+07:00
        $s = preg_replace('/T.*$/', '', $s);
        try {
            return Carbon::parse($s)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalisasiNpwp(mixed $value): ?string
    {
        $s = preg_replace('/\D/', '', (string) $value);

        return $s !== '' ? $s : null;
    }

    private function namaBulanKeAngka(string $nama): ?int
    {
        $bulan = [
            'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4,
            'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
        ];
        $k = mb_strtolower(trim($nama));
        if (isset($bulan[$k])) {
            return $bulan[$k];
        }

        return is_numeric($k) && (int) $k >= 1 && (int) $k <= 12 ? (int) $k : null;
    }
}
