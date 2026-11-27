<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('toko_settings', function (Blueprint $table) {
            // Konfigurasi PPN keluaran (e-Faktur retail).
            // PPN = tarif% x (DPP x faktor_num/faktor_den); DPP = bruto / (1 + tarif*faktor_num/(100*faktor_den)).
            $table->unsignedTinyInteger('ppn_tarif')->default(12)->after('ppn_persen');
            $table->unsignedTinyInteger('ppn_faktor_num')->default(11)->after('ppn_tarif');
            $table->unsignedTinyInteger('ppn_faktor_den')->default(12)->after('ppn_faktor_num');
        });
    }

    public function down(): void
    {
        Schema::table('toko_settings', function (Blueprint $table) {
            $table->dropColumn(['ppn_tarif', 'ppn_faktor_num', 'ppn_faktor_den']);
        });
    }
};
