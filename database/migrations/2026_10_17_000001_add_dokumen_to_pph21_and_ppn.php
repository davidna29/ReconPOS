<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bukti tanda terima Coretax & bukti bayar (link Google Drive), sama pola
        // dengan pembelian/bulk bayar hutang. PPN sudah punya NTPN/tanggal; PPh 21 belum.
        Schema::table('pph21_periodes', function (Blueprint $table) {
            $table->string('bukti_terima_url', 1000)->nullable()->after('npwp_pemotong');
            $table->string('bukti_bayar_url', 1000)->nullable()->after('bukti_terima_url');
            $table->string('ntpn', 30)->nullable()->after('bukti_bayar_url');
            $table->date('tanggal_bayar')->nullable()->after('ntpn');
            $table->date('tanggal_lapor')->nullable()->after('tanggal_bayar');
        });

        Schema::table('ppn_masas', function (Blueprint $table) {
            $table->string('bukti_terima_url', 1000)->nullable()->after('catatan');
            $table->string('bukti_bayar_url', 1000)->nullable()->after('bukti_terima_url');
        });
    }

    public function down(): void
    {
        Schema::table('pph21_periodes', function (Blueprint $table) {
            $table->dropColumn(['bukti_terima_url', 'bukti_bayar_url', 'ntpn', 'tanggal_bayar', 'tanggal_lapor']);
        });

        Schema::table('ppn_masas', function (Blueprint $table) {
            $table->dropColumn(['bukti_terima_url', 'bukti_bayar_url']);
        });
    }
};
