<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Margin kini mendukung desimal (mis. 5,60%). Nilai lama otomatis menjadi x.00.
        Schema::table('toko_settings', function (Blueprint $table) {
            $table->decimal('margin_default', 6, 2)->default(20)->change();
        });

        Schema::table('barang', function (Blueprint $table) {
            $table->decimal('margin_override', 6, 2)->nullable()->change();
        });

        Schema::table('histori_harga', function (Blueprint $table) {
            $table->decimal('margin_dipakai', 6, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('toko_settings', function (Blueprint $table) {
            $table->unsignedInteger('margin_default')->default(20)->change();
        });

        Schema::table('barang', function (Blueprint $table) {
            $table->unsignedInteger('margin_override')->nullable()->change();
        });

        Schema::table('histori_harga', function (Blueprint $table) {
            $table->unsignedInteger('margin_dipakai')->nullable()->change();
        });
    }
};
