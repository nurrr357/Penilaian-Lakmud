<?php

namespace Tests\Feature;

use App\Models\LakmudEvent;
use App\Services\PanelService;
use App\Services\Wilayah\MooraExcelComparison;
use App\Services\Wilayah\WilayahMooraImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WilayahWorkbookFactory;
use Tests\TestCase;

class MooraExcelComparisonTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            foreach (glob($directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($directory);
        }

        parent::tearDown();
    }

    public function test_imported_workbook_matches_web_results_without_delta(): void
    {
        $eventId = $this->importWorkbook(2);

        $comparison = (new MooraExcelComparison)->forEvent($eventId);

        $this->assertNotNull($comparison);
        $this->assertSame(2, $comparison['total']);
        $this->assertSame(0, $comparison['criteria_mismatches']);
        $this->assertSame(0, $comparison['rank_mismatches']);
        $this->assertEqualsWithDelta(0.0, $comparison['max_normalized_delta'], 1e-9);
        $this->assertEqualsWithDelta(0.0, $comparison['max_weighted_delta'], 1e-9);
        $this->assertEqualsWithDelta(0.0, $comparison['max_yi_delta'], 1e-9);
        $this->assertEqualsWithDelta(100.0, $comparison['rank_match_percent'], 1e-9);
        $this->assertCount(2, $comparison['rows']);

        foreach ($comparison['rows'] as $row) {
            $this->assertTrue($row['criteria_match']);
            $this->assertSame($row['rank_excel'], $row['rank_web']);
            $this->assertEqualsWithDelta($row['yi_excel'], $row['yi_web'], 1e-9);
            $this->assertEqualsWithDelta(0.0, $row['max_normalized_delta'], 1e-9);
            $this->assertEqualsWithDelta(0.0, $row['max_weighted_delta'], 1e-9);
        }

        $names = array_column($comparison['rows'], 'name');
        sort($names);
        $this->assertSame(['PESERTA 1', 'PESERTA 2'], $names);
    }

    public function test_detects_rank_and_yi_mismatch_from_snapshot(): void
    {
        $eventId = $this->importWorkbook(2);
        $snapshot = $this->snapshotForSequence($eventId, 2);

        DB::table('moora_excel_snapshots')->where('id', $snapshot->id)->update([
            'rank' => 1,
            'yi' => (float) $snapshot->yi + 0.25,
        ]);

        $comparison = (new MooraExcelComparison)->forEvent($eventId);

        $this->assertSame(2, $comparison['total']);
        $this->assertSame(1, $comparison['rank_mismatches']);
        $this->assertEqualsWithDelta(50.0, $comparison['rank_match_percent'], 1e-9);
        $this->assertEqualsWithDelta(0.25, $comparison['max_yi_delta'], 1e-9);
        $this->assertSame(0, $comparison['criteria_mismatches']);

        $row = $comparison['rows'][0];
        $this->assertSame('PESERTA 2', $row['name']);
        $this->assertSame(1, $row['rank_excel']);
        $this->assertSame(2, $row['rank_web']);
        $this->assertEqualsWithDelta((float) $snapshot->yi + 0.25, $row['yi_excel'], 1e-9);
        $this->assertTrue($row['criteria_match']);
    }

    public function test_detects_criteria_normalized_and_weighted_mismatch(): void
    {
        $eventId = $this->importWorkbook(2);
        $snapshot = $this->snapshotForSequence($eventId, 1);

        $criteria = json_decode($snapshot->criteria, true);
        $normalized = json_decode($snapshot->normalized, true);
        $weighted = json_decode($snapshot->weighted, true);
        $criteria[1] += 0.5;
        $normalized[1] += 0.1;
        $weighted[1] += 0.02;

        DB::table('moora_excel_snapshots')->where('id', $snapshot->id)->update([
            'criteria' => json_encode($criteria),
            'normalized' => json_encode($normalized),
            'weighted' => json_encode($weighted),
        ]);

        $comparison = (new MooraExcelComparison)->forEvent($eventId);

        $this->assertSame(1, $comparison['criteria_mismatches']);
        $this->assertEqualsWithDelta(0.1, $comparison['max_normalized_delta'], 1e-9);
        $this->assertEqualsWithDelta(0.02, $comparison['max_weighted_delta'], 1e-9);
        $this->assertSame(0, $comparison['rank_mismatches']);
        $this->assertEqualsWithDelta(0.0, $comparison['max_yi_delta'], 1e-9);

        $row = $comparison['rows'][0];
        $this->assertSame('PESERTA 1', $row['name']);
        $this->assertFalse($row['criteria_match']);
        $this->assertEqualsWithDelta(0.1, $row['max_normalized_delta'], 1e-9);
        $this->assertEqualsWithDelta(0.02, $row['max_weighted_delta'], 1e-9);
    }

    public function test_reports_participant_without_web_result(): void
    {
        $eventId = $this->importWorkbook(2);
        $snapshot = $this->snapshotForSequence($eventId, 2);
        $runId = DB::table('moora_runs')->where('lakmud_event_id', $eventId)->latest('id')->value('id');

        DB::table('moora_results')
            ->where('moora_run_id', $runId)
            ->where('event_participant_id', $snapshot->event_participant_id)
            ->delete();

        $comparison = (new MooraExcelComparison)->forEvent($eventId);

        $this->assertSame(2, $comparison['total']);
        $this->assertSame(1, $comparison['compared']);
        $this->assertSame(1, $comparison['missing_results']);
        $this->assertSame(0, $comparison['missing_snapshots']);
        $this->assertSame(0, $comparison['criteria_mismatches']);
        $this->assertSame(0, $comparison['rank_mismatches']);
        $this->assertEqualsWithDelta(100.0, $comparison['rank_match_percent'], 1e-9);

        $row = collect($comparison['rows'])->firstWhere('name', 'PESERTA 2');
        $this->assertTrue($row['has_snapshot']);
        $this->assertFalse($row['has_result']);
        $this->assertNull($row['rank_web']);
        $this->assertNull($row['yi_web']);
        $this->assertFalse($row['criteria_match']);
    }

    public function test_reports_participant_without_excel_snapshot(): void
    {
        $eventId = $this->importWorkbook(2);
        $snapshot = $this->snapshotForSequence($eventId, 1);

        DB::table('moora_excel_snapshots')->where('id', $snapshot->id)->delete();

        $comparison = (new MooraExcelComparison)->forEvent($eventId);

        $this->assertSame(2, $comparison['total']);
        $this->assertSame(1, $comparison['compared']);
        $this->assertSame(0, $comparison['missing_results']);
        $this->assertSame(1, $comparison['missing_snapshots']);
        $this->assertSame(0, $comparison['criteria_mismatches']);
        $this->assertEqualsWithDelta(100.0, $comparison['rank_match_percent'], 1e-9);

        $row = collect($comparison['rows'])->firstWhere('name', 'PESERTA 1');
        $this->assertFalse($row['has_snapshot']);
        $this->assertTrue($row['has_result']);
        $this->assertNull($row['rank_excel']);
        $this->assertNull($row['yi_excel']);
    }

    public function test_rank_percent_is_null_when_no_pair_can_be_compared(): void
    {
        $eventId = $this->importWorkbook(2);
        $runId = DB::table('moora_runs')->where('lakmud_event_id', $eventId)->latest('id')->value('id');

        DB::table('moora_results')->where('moora_run_id', $runId)->delete();

        $comparison = (new MooraExcelComparison)->forEvent($eventId);

        $this->assertSame(2, $comparison['total']);
        $this->assertSame(0, $comparison['compared']);
        $this->assertSame(2, $comparison['missing_results']);
        $this->assertSame(0, $comparison['missing_snapshots']);
        $this->assertNull($comparison['rank_match_percent']);
        $this->assertCount(2, $comparison['rows']);
    }

    public function test_returns_null_when_event_has_no_snapshot(): void
    {
        $event = $this->template();

        $this->assertNull((new MooraExcelComparison)->forEvent($event->id));
        $this->assertNull((new MooraExcelComparison)->forEvent($event->id + 1000));
    }

    public function test_snapshot_survives_recalculation_and_comparison_uses_latest_run(): void
    {
        $eventId = $this->importWorkbook(2);
        $before = (new MooraExcelComparison)->forEvent($eventId);
        $this->assertEqualsWithDelta(0.0, $before['max_yi_delta'], 1e-9);

        $snapshots = $this->snapshotValues($eventId);

        $eventParticipantId = DB::table('event_participants')
            ->where('lakmud_event_id', $eventId)
            ->where('sequence_number', 2)
            ->value('id');
        $materialId = DB::table('event_materials')
            ->where('lakmud_event_id', $eventId)
            ->where('sequence', 1)
            ->value('id');
        $score = DB::table('assessment_scores')
            ->where('event_participant_id', $eventParticipantId)
            ->where('event_material_id', $materialId)
            ->where('assessment_type', 'posttest')
            ->value('score');
        DB::table('assessment_scores')
            ->where('event_participant_id', $eventParticipantId)
            ->where('event_material_id', $materialId)
            ->where('assessment_type', 'posttest')
            ->update(['score' => (float) $score + 1.0]);

        app(PanelService::class)->calculate($eventId);

        $this->assertSame(2, DB::table('moora_excel_snapshots')->where('lakmud_event_id', $eventId)->count());
        $this->assertSame($snapshots, $this->snapshotValues($eventId));

        $this->assertSame(2, DB::table('moora_runs')->where('lakmud_event_id', $eventId)->count());
        $latestRunId = DB::table('moora_runs')->where('lakmud_event_id', $eventId)->latest('id')->value('id');
        $this->assertSame(2, DB::table('moora_results')->where('moora_run_id', $latestRunId)->count());

        $after = (new MooraExcelComparison)->forEvent($eventId);

        $this->assertSame(2, $after['total']);
        $this->assertGreaterThan(0.0, $after['max_yi_delta']);
        $this->assertSame(
            'PESERTA 2',
            $after['rows'][0]['name']
        );
        $this->assertNotEqualsWithDelta($after['rows'][0]['yi_excel'], $after['rows'][0]['yi_web'], 1e-9);
    }

    public function test_rows_are_limited_to_twenty_sorted_by_largest_delta(): void
    {
        $eventId = $this->importWorkbook(21, ['unique_totals' => true]);

        $snapshots = DB::table('moora_excel_snapshots as s')
            ->join('event_participants as ep', 'ep.id', '=', 's.event_participant_id')
            ->where('s.lakmud_event_id', $eventId)
            ->select('s.id', 's.yi', 'ep.sequence_number')
            ->get();

        foreach ($snapshots as $snapshot) {
            DB::table('moora_excel_snapshots')->where('id', $snapshot->id)->update([
                'yi' => (float) $snapshot->yi + ($snapshot->sequence_number * 0.001),
            ]);
        }

        $comparison = (new MooraExcelComparison)->forEvent($eventId);

        $this->assertCount(20, $comparison['rows']);
        $this->assertSame('PESERTA 21', $comparison['rows'][0]['name']);
        $this->assertEqualsWithDelta(
            0.021,
            abs($comparison['rows'][0]['yi_excel'] - $comparison['rows'][0]['yi_web']),
            1e-9
        );
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function importWorkbook(int $participants, array $options = []): int
    {
        $path = $this->makeWorkbook($participants, $options);

        return (new WilayahMooraImporter)->import($path, $this->template())['event_id'];
    }

    private function snapshotForSequence(int $eventId, int $sequence): object
    {
        $eventParticipantId = DB::table('event_participants')
            ->where('lakmud_event_id', $eventId)
            ->where('sequence_number', $sequence)
            ->value('id');

        return DB::table('moora_excel_snapshots')
            ->where('lakmud_event_id', $eventId)
            ->where('event_participant_id', $eventParticipantId)
            ->firstOrFail();
    }

    /**
     * @return array<int, array{criteria: string, normalized: string, weighted: string, yi: string, rank: int}>
     */
    private function snapshotValues(int $eventId): array
    {
        return DB::table('moora_excel_snapshots')
            ->where('lakmud_event_id', $eventId)
            ->orderBy('event_participant_id')
            ->get()
            ->mapWithKeys(fn ($snapshot) => [
                $snapshot->event_participant_id => [
                    'criteria' => $snapshot->criteria,
                    'normalized' => $snapshot->normalized,
                    'weighted' => $snapshot->weighted,
                    'yi' => $snapshot->yi,
                    'rank' => (int) $snapshot->rank,
                ],
            ])
            ->all();
    }

    private function template(): LakmudEvent
    {
        return LakmudEvent::create([
            'name' => 'Lakmud',
            'organization' => 'PC IPNU Kabupaten Malang',
            'venue' => 'Aula PCNU',
            'start_date' => '2026-01-05',
            'end_date' => '2026-01-06',
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function makeWorkbook(int $participants, array $options = []): string
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wilayah-comparison-'.bin2hex(random_bytes(6));
        mkdir($directory);
        $this->directories[] = $directory;

        return WilayahWorkbookFactory::make(
            $directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_Ampelgading.xlsx',
            $participants,
            $options
        );
    }
}
