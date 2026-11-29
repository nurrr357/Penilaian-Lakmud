<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nama file workbook asal disimpan agar impor wilayah bisa dijalankan ulang tanpa
 * menggandakan kegiatan. Nullable karena kegiatan lama belum punya file sumber.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lakmud_events', function (Blueprint $t) {
            $t->string('source_file', 255)->nullable()->unique()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('lakmud_events', function (Blueprint $t) {
            $t->dropUnique(['source_file']);
            $t->dropColumn('source_file');
        });
    }
};
