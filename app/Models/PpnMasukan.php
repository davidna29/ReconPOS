<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PpnMasukan extends Model
{
    protected $table = 'ppn_masukans';

    protected $fillable = [
        'ppn_masa_id', 'nama_penjual', 'npwp_penjual', 'nomor_faktur',
        'tanggal_faktur', 'dpp', 'dpp_nilai_lain', 'ppn', 'ppnbm',
        'status_faktur', 'masa_pengkreditan', 'sumber_file',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_faktur' => 'date',
            'dpp' => 'integer',
            'dpp_nilai_lain' => 'integer',
            'ppn' => 'integer',
            'ppnbm' => 'integer',
        ];
    }

    public function masa(): BelongsTo
    {
        return $this->belongsTo(PpnMasa::class, 'ppn_masa_id');
    }
}
