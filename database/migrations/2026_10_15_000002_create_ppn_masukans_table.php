<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppn_masukans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ppn_masa_id')->constrained('ppn_masas')->cascadeOnDelete();
            $table->string('nama_penjual', 150);
            $table->string('npwp_penjual', 20)->nullable();
            // Nomor faktur pajak masukan — unik lintas masa (upsert saat impor ulang)
            $table->string('nomor_faktur', 40)->unique();
            $table->date('tanggal_faktur');
            $table->unsignedBigInteger('dpp')->default(0);
            $table->unsignedBigInteger('dpp_nilai_lain')->default(0);
            $table->unsignedBigInteger('ppn')->default(0);
            $table->unsignedBigInteger('ppnbm')->default(0);
            $table->string('status_faktur', 20)->default('APPROVED');
            // Opsional: masa pengkreditan bila berbeda dari masa faktur (mis. "2026-09")
            $table->string('masa_pengkreditan', 10)->nullable();
            $table->string('sumber_file', 150)->nullable();
            $table->timestamps();

            $table->index('ppn_masa_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppn_masukans');
    }
};
