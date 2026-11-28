<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pph21Periode extends Model
{
    protected $table = 'pph21_periodes';

    protected $fillable = [
        'masa', 'tahun', 'tgl_pemotongan', 'npwp_pemotong',
        'bukti_terima_url', 'bukti_bayar_url', 'ntpn', 'tanggal_bayar', 'tanggal_lapor',
    ];

    protected function casts(): array
    {
        return [
            'masa' => 'integer',
            'tahun' => 'integer',
            'tgl_pemotongan' => 'date',
            'tanggal_bayar' => 'date',
            'tanggal_lapor' => 'date',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(Pph21Item::class, 'periode_id');
    }

    public function statusBayar(): string
    {
        return $this->tanggal_bayar ? 'sudah' : 'belum';
    }

    public function statusLapor(): string
    {
        return $this->tanggal_lapor ? 'sudah' : 'belum';
    }

    public function label(): string
    {
        return sprintf('%02d/%d', $this->masa, $this->tahun);
    }
}
