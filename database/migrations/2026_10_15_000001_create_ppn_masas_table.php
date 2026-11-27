<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppn_masas', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('masa');
            $table->unsignedSmallInteger('tahun');
            // Snapshot NPWP pemotong/penerbit dokumen (CV TERMINAL BAN)
            $table->string('npwp', 16);

            // Konfigurasi tarif saat masa dibuat: PPN = tarif% x (DPP x num/den)
            $table->unsignedTinyInteger('tarif_ppn')->default(12);
            $table->unsignedTinyInteger('faktor_num')->default(11);
            $table->unsignedTinyInteger('faktor_den')->default(12);

            // LB dari masa sebelumnya yang dikompensasi ke masa ini
            $table->unsignedBigInteger('kompensasi_awal')->default(0);

            // Bruto (harga termasuk PPN). Override dipakai bila penjualan belum ada di app.
            $table->unsignedBigInteger('bruto_override')->nullable();

            // Snapshot hasil hitung (rupiah)
            $table->unsignedBigInteger('bruto')->default(0);
            $table->unsignedBigInteger('dpp_keluaran')->default(0);
            $table->unsignedBigInteger('dpp_nilai_lain_keluaran')->default(0);
            $table->unsignedBigInteger('ppn_keluaran')->default(0);
            $table->unsignedBigInteger('ppn_masukan')->default(0);
            // > 0 = kurang bayar, < 0 = lebih bayar
            $table->bigInteger('kurang_lebih')->default(0);

            // Dokumen retail XML (Lampiran I.A.5)
            $table->date('tanggal_penjualan')->nullable();
            $table->string('serial_no', 40)->nullable();

            $table->string('status', 10)->default('draft'); // draft | final
            $table->string('ntpn', 30)->nullable();
            $table->date('tanggal_bayar')->nullable();
            $table->date('tanggal_lapor')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->unique(['masa', 'tahun']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppn_masas');
    }
};
