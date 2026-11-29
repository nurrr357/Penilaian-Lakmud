<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ImportSchemaTest extends TestCase
{
    public function test_import_schema_is_available(): void
    {
        $this->assertTrue(Schema::hasColumn('lakmud_events', 'source_file'));
        $this->assertTrue(Schema::hasTable('moora_excel_snapshots'));
        $this->assertTrue(Schema::hasColumns('moora_excel_snapshots', [
            'lakmud_event_id', 'event_participant_id', 'criteria', 'normalized',
            'weighted', 'yi', 'rank',
        ]));
    }
}
