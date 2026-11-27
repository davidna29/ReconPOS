<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppn_masas', function (Blueprint $table) {
            // Teks bebas kolom Info pada XML retail (default mengikuti template CV: "ok")
            $table->string('info', 50)->default('ok')->after('serial_no');
        });
    }

    public function down(): void
    {
        Schema::table('ppn_masas', function (Blueprint $table) {
            $table->dropColumn('info');
        });
    }
};
