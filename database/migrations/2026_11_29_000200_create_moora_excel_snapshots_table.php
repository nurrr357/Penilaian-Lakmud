<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hasil MOORA per peserta disimpan apa adanya dari workbook wilayah, terpisah dari
 * moora_results yang dihitung ulang aplikasi. Snapshot inilah bahan korelasi Spearman.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moora_excel_snapshots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lakmud_event_id')->constrained('lakmud_events')->cascadeOnDelete();
            $t->foreignId('event_participant_id')->constrained('event_participants')->cascadeOnDelete();
            $t->json('criteria');
            $t->json('normalized');
            $t->json('weighted');
            $t->decimal('yi', 18, 12);
            $t->unsignedInteger('rank');
            $t->timestamps();
            $t->unique(['lakmud_event_id', 'event_participant_id'], 'moora_excel_snapshots_event_participant_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moora_excel_snapshots');
    }
};
