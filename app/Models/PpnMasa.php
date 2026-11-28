<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PpnMasa extends Model
{
    protected $table = 'ppn_masas';

    protected $fillable = [
        'masa', 'tahun', 'npwp',
        'tarif_ppn', 'faktor_num', 'faktor_den',
        'kompensasi_awal', 'bruto_override',
        'bruto', 'dpp_keluaran', 'dpp_nilai_lain_keluaran', 'ppn_keluaran',
        'ppn_masukan', 'kurang_lebih',
        'tanggal_penjualan', 'serial_no', 'info',
        'status', 'ntpn', 'tanggal_bayar', 'tanggal_lapor', 'catatan',
        'bukti_terima_url', 'bukti_bayar_url',
    ];

    protected function casts(): array
    {
        return [
            'masa' => 'integer',
            'tahun' => 'integer',
            'tarif_ppn' => 'integer',
            'faktor_num' => 'integer',
            'faktor_den' => 'integer',
            'kompensasi_awal' => 'integer',
            'bruto_override' => 'integer',
            'bruto' => 'integer',
            'dpp_keluaran' => 'integer',
            'dpp_nilai_lain_keluaran' => 'integer',
            'ppn_keluaran' => 'integer',
            'ppn_masukan' => 'integer',
            'kurang_lebih' => 'integer',
            'tanggal_penjualan' => 'date',
            'tanggal_bayar' => 'date',
            'tanggal_lapor' => 'date',
        ];
    }

    public function masukan(): HasMany
    {
        return $this->hasMany(PpnMasukan::class, 'ppn_masa_id');
    }

    public function label(): string
    {
        return sprintf('%02d/%d', $this->masa, $this->tahun);
    }

    /** Periode sebelumnya (untuk kompensasi LB). */
    public function sebelumnya(): ?self
    {
        $masa = $this->masa === 1 ? 12 : $this->masa - 1;
        $tahun = $this->masa === 1 ? $this->tahun - 1 : $this->tahun;

        return static::where('masa', $masa)->where('tahun', $tahun)->first();
    }

    public function serialDefault(): string
    {
        return $this->serial_no ?: sprintf('INV-%d-%d', $this->masa, $this->tahun);
    }

    public function tanggalPenjualanEfektif(): string
    {
        if ($this->tanggal_penjualan) {
            return $this->tanggal_penjualan->format('Y-m-d');
        }

        return sprintf('%04d-%02d-%02d', $this->tahun, $this->masa, cal_days_in_month(CAL_GREGORIAN, $this->masa, $this->tahun));
    }

    public function statusBayar(): string
    {
        return $this->tanggal_bayar ? 'sudah' : 'belum';
    }

    public function statusLapor(): string
    {
        return $this->tanggal_lapor ? 'sudah' : 'belum';
    }
}
