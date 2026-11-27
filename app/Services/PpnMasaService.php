<?php

namespace App\Services;

use App\Models\PpnMasa;
use App\Models\TransaksiPenjualan;

/**
 * Hitung SPT Masa PPN (keluaran retail + masukan impor Coretax).
 *
 * Rumus (terverifikasi terhadap file retail CV TERMINAL BAN Okt 2026):
 *   D = 100 x faktor_den + tarif x faktor_num
 *   DPP            = floor(bruto x 100 x faktor_den / D)
 *   DPP nilai lain = floor(bruto x 100 x faktor_num / D)
 *   PPN            = floor(bruto x faktor_num x tarif / D)
 * Contoh: bruto 1.467.098.874, tarif 12, faktor 11/12
 *   → 1.321.710.697 / 1.211.568.139 / 145.388.176 (persis contoh).
 *
 * Bruto penjualan sudah termasuk PPN (harga jual aplikasi inklusif PPN).
 */
class PpnMasaService
{
    public static function hitungKeluaran(int $bruto, int $tarif, int $faktorNum, int $faktorDen): array
    {
        $tarif = max(0, $tarif);
        $faktorNum = max(1, $faktorNum);
        $faktorDen = max(1, $faktorDen);

        $penyebut = 100 * $faktorDen + $tarif * $faktorNum;
        if ($penyebut <= 0) {
            return ['dpp' => 0, 'dpp_nilai_lain' => 0, 'ppn' => 0];
        }

        return [
            'dpp' => intdiv($bruto * 100 * $faktorDen, $penyebut),
            'dpp_nilai_lain' => intdiv($bruto * 100 * $faktorNum, $penyebut),
            'ppn' => intdiv($bruto * $faktorNum * $tarif, $penyebut),
        ];
    }

    /** Bruto penjualan tersimpan pada satu masa (harga termasuk PPN). */
    public function brutoPenjualan(PpnMasa $masa): int
    {
        $awal = sprintf('%04d-%02d-01 00:00:00', $masa->tahun, $masa->masa);
        $akhirTanggal = cal_days_in_month(CAL_GREGORIAN, $masa->masa, $masa->tahun);
        $akhir = sprintf('%04d-%02d-%02d 23:59:59', $masa->tahun, $masa->masa, $akhirTanggal);

        return (int) TransaksiPenjualan::where('status', 'tersimpan')
            ->whereBetween('tanggal_waktu', [$awal, $akhir])
            ->sum('total');
    }

    /**
     * Hitung ulang & simpan snapshot masa (bruto, DPP, DNL, PPN keluaran,
     * PPN masukan, kompensasi, kurang/lebih).
     */
    public function hitungUlang(PpnMasa $masa): PpnMasa
    {
        $bruto = $masa->bruto_override !== null
            ? (int) $masa->bruto_override
            : $this->brutoPenjualan($masa);

        $keluaran = self::hitungKeluaran(
            $bruto,
            (int) ($masa->tarif_ppn ?? 12),
            (int) ($masa->faktor_num ?? 11),
            (int) ($masa->faktor_den ?? 12),
        );
        // Hanya faktur APPROVED yang dapat dikreditkan (CANCELED/REPLACED tidak dihitung).
        $masukan = (int) $masa->masukan()->where('status_faktur', 'APPROVED')->sum('ppn');
        $kompensasi = (int) $masa->kompensasi_awal;

        $masa->forceFill([
            'bruto' => $bruto,
            'dpp_keluaran' => $keluaran['dpp'],
            'dpp_nilai_lain_keluaran' => $keluaran['dpp_nilai_lain'],
            'ppn_keluaran' => $keluaran['ppn'],
            'ppn_masukan' => $masukan,
            'kurang_lebih' => $keluaran['ppn'] - $masukan - $kompensasi,
        ])->save();

        return $masa;
    }

    /** Saran kompensasi awal dari LB masa sebelumnya (bila ada). */
    public function saranKompensasi(int $masa, int $tahun): int
    {
        $masaSebelum = $masa === 1 ? 12 : $masa - 1;
        $tahunSebelum = $masa === 1 ? $tahun - 1 : $tahun;

        $prev = PpnMasa::where('masa', $masaSebelum)->where('tahun', $tahunSebelum)->first();
        if (! $prev) {
            return 0;
        }

        return $prev->kurang_lebih < 0 ? abs((int) $prev->kurang_lebih) : 0;
    }

    public static function npwpValid(?string $npwp): bool
    {
        return is_string($npwp) && preg_match('/^\d{16}$/', $npwp) === 1;
    }
}
