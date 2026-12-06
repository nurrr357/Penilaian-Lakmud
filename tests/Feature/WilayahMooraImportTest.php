<?php

namespace Tests\Feature;

use App\Models\LakmudEvent;
use App\Services\PanelService;
use App\Services\Wilayah\WilayahMooraImporter;
use App\Services\Wilayah\WilayahMooraWorkbook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\WilayahWorkbookFactory;
use Tests\TestCase;

class WilayahMooraImportTest extends TestCase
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

    public function test_imports_workbook_and_recalculates_with_native_panel(): void
    {
        $template = $this->template();
        $participantsBefore = DB::table('participants')->count();
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, [
            'names' => ['Peserta Satu', 'Peserta Dua'],
        ]);
        $data = (new WilayahMooraWorkbook($path))->read();

        $result = (new WilayahMooraImporter)->import($path, $template);
        $eventId = $result['event_id'];

        $this->assertDatabaseHas('lakmud_events', [
            'id' => $eventId,
            'name' => 'Ampelgading',
            'source_file' => 'DATABASE_LAKMUD_Ampelgading.xlsx',
            'finalized' => false,
        ]);
        $event = DB::table('lakmud_events')->where('id', $eventId)->first();
        $this->assertSame('IPNU IPPNU PAC Ampelgading', $event->organization);
        $this->assertSame('IPNU IPPNU PAC Ampelgading', $event->venue);
        $this->assertSame($template->start_date, $event->start_date);
        $this->assertSame($template->end_date, $event->end_date);
        $this->assertSame(2, DB::table('lakmud_events')->count());
        $this->assertSame('Lakmud', DB::table('lakmud_events')->where('id', $template->id)->value('name'));

        $this->assertSame(15, DB::table('event_materials')->where('lakmud_event_id', $eventId)->count());
        $this->assertSame(2, DB::table('event_participants')->where('lakmud_event_id', $eventId)->count());
        $epIds = DB::table('event_participants')->where('lakmud_event_id', $eventId)->pluck('id');
        $this->assertSame(30, DB::table('attendance_records')->whereIn('event_participant_id', $epIds)->count());
        $this->assertSame(60, DB::table('assessment_scores')->whereIn('event_participant_id', $epIds)->count());
        $this->assertSame(30, DB::table('moora_aspect_scores')->whereIn('event_participant_id', $epIds)->count());
        $this->assertSame(1, DB::table('moora_runs')->where('lakmud_event_id', $eventId)->where('status', 'valid')->count());

        $runId = DB::table('moora_runs')->where('lakmud_event_id', $eventId)->where('status', 'valid')->value('id');
        $this->assertSame(2, DB::table('moora_results')->where('moora_run_id', $runId)->count());
        $this->assertSame(2, DB::table('moora_excel_snapshots')->where('lakmud_event_id', $eventId)->count());
        $this->assertSame($participantsBefore + 2, DB::table('participants')->count());
        $this->assertSame(2, DB::table('participants')->whereIn('full_name', ['Peserta Satu', 'Peserta Dua'])->count());

        foreach ($data['participants'] as $participant) {
            $participantId = DB::table('event_participants')
                ->where('lakmud_event_id', $eventId)
                ->where('sequence_number', $participant['no'])
                ->value('participant_id');
            $this->assertSame(
                $participant['name'],
                DB::table('participants')->where('id', $participantId)->value('full_name')
            );

            $this->assertStoredInputs($eventId, $participant['no'], $data['inputs'][$participant['no']]);
            $this->assertSnapshot($eventId, $participant['no'], $data['excel'][$participant['no']]);
        }

        $this->assertSame(2, $result['participants']);
        $this->assertSame(15, $result['materials']);
        $this->assertSame(2, $result['results']);
        $this->assertSame(2, $result['comparison']['total']);
        $this->assertSame(0, $result['comparison']['criteria_mismatches']);
        $this->assertSame(0, $result['comparison']['rank_mismatches']);
        $this->assertEqualsWithDelta(0.0, $result['comparison']['max_yi_delta'], 1e-9);
    }

    public function test_rerun_does_not_duplicate_rows(): void
    {
        $template = $this->template();
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, [
            'names' => ['Peserta Satu', 'Peserta Dua'],
        ]);

        $importer = new WilayahMooraImporter;
        $first = $importer->import($path, $template);
        $tables = [
            'lakmud_events',
            'participants',
            'event_materials',
            'event_participants',
            'attendance_records',
            'assessment_scores',
            'moora_aspect_scores',
            'moora_runs',
            'moora_results',
            'moora_excel_snapshots',
        ];
        $counts = [];
        foreach ($tables as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        $second = $importer->import($path, $template);

        $this->assertSame($first['event_id'], $second['event_id']);
        foreach ($tables as $table) {
            $this->assertSame($counts[$table], DB::table($table)->count(), $table);
        }
        $this->assertSame(1, DB::table('moora_runs')->where('lakmud_event_id', $first['event_id'])->where('status', 'valid')->count());
    }

    public function test_rerun_rejects_finalized_event_and_keeps_locked_rows(): void
    {
        $template = $this->template();
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, [
            'names' => ['Peserta Satu', 'Peserta Dua'],
        ]);
        $importer = new WilayahMooraImporter;
        $eventId = $importer->import($path, $template)['event_id'];

        app(PanelService::class)->transition($eventId, 'finalize');

        $run = DB::table('moora_runs')->where('lakmud_event_id', $eventId)->latest('id')->first();
        $resultsBefore = DB::table('moora_results')->where('moora_run_id', $run->id)->count();
        $snapshotsBefore = DB::table('moora_excel_snapshots')->where('lakmud_event_id', $eventId)->count();

        $error = null;
        try {
            $importer->import($path, $template);
        } catch (RuntimeException $exception) {
            $error = $exception;
        }

        $this->assertNotNull($error);
        $this->assertStringContainsString('sudah difinalisasi', $error->getMessage());
        $this->assertTrue((bool) DB::table('lakmud_events')->where('id', $eventId)->value('finalized'));
        $this->assertSame('locked', DB::table('moora_runs')->where('id', $run->id)->value('status'));
        $this->assertSame($resultsBefore, DB::table('moora_results')->where('moora_run_id', $run->id)->count());
        $this->assertSame($snapshotsBefore, DB::table('moora_excel_snapshots')->where('lakmud_event_id', $eventId)->count());
        $this->assertSame(1, DB::table('moora_runs')->where('lakmud_event_id', $eventId)->count());
    }

    public function test_import_uses_active_non_default_weights(): void
    {
        $weights = [0.05, 0.05, 0.2, 0.2, 0.25, 0.25];
        DB::table('moora_weights')->insert([
            'weights' => json_encode($weights),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, ['weights' => $weights]);

        $result = (new WilayahMooraImporter)->import($path, $this->template());

        $this->assertSame(0, $result['comparison']['criteria_mismatches']);
        $this->assertSame(0, $result['comparison']['rank_mismatches']);
        $this->assertEqualsWithDelta(0.0, $result['comparison']['max_yi_delta'], 1e-9);

        $runWeights = json_decode(
            DB::table('moora_runs')->where('lakmud_event_id', $result['event_id'])->latest('id')->value('weights'),
            true
        );
        foreach ($weights as $index => $weight) {
            $this->assertEqualsWithDelta($weight, $runWeights[$index], 1e-9);
        }
    }

    public function test_import_rejects_workbook_weights_that_differ_from_active_weights(): void
    {
        DB::table('moora_weights')->insert([
            'weights' => json_encode([0.05, 0.05, 0.2, 0.2, 0.25, 0.25]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2);
        $participantsBefore = DB::table('participants')->count();

        $error = null;
        try {
            (new WilayahMooraImporter)->import($path, $this->template());
        } catch (RuntimeException $exception) {
            $error = $exception;
        }

        $this->assertNotNull($error);
        $this->assertStringContainsString('berbeda dari bobot aktif', $error->getMessage());
        $this->assertSame(0, DB::table('lakmud_events')->whereNotNull('source_file')->count());
        $this->assertSame(0, DB::table('moora_runs')->count());
        $this->assertSame(0, DB::table('event_materials')->count());
        $this->assertSame($participantsBefore, DB::table('participants')->count());
    }

    public function test_import_rolls_back_when_excel_rank_differs_from_web(): void
    {
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, ['ranks' => [2, 1]]);
        $participantsBefore = DB::table('participants')->count();

        $error = null;
        try {
            (new WilayahMooraImporter)->import($path, $this->template());
        } catch (RuntimeException $exception) {
            $error = $exception;
        }

        $this->assertNotNull($error);
        $this->assertStringContainsString('berbeda dari Excel', $error->getMessage());
        $this->assertSame(0, DB::table('lakmud_events')->whereNotNull('source_file')->count());
        $this->assertSame(0, DB::table('moora_runs')->count());
        $this->assertSame(0, DB::table('event_materials')->count());
        $this->assertSame($participantsBefore, DB::table('participants')->count());
    }

    public function test_rerun_reuses_event_participant_and_updates_name(): void
    {
        $template = $this->template();
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, [
            'names' => ['Peserta Satu', 'Peserta Dua'],
        ]);

        $importer = new WilayahMooraImporter;
        $first = $importer->import($path, $template);
        $participantIds = DB::table('event_participants')
            ->where('lakmud_event_id', $first['event_id'])
            ->orderBy('sequence_number')
            ->pluck('participant_id')
            ->all();
        $participantsBefore = DB::table('participants')->count();

        WilayahWorkbookFactory::make($path, 2, ['names' => ['Nama Baru Satu', 'Nama Baru Dua']]);
        $second = $importer->import($path, $template);

        $this->assertSame($first['event_id'], $second['event_id']);
        $this->assertSame($participantsBefore, DB::table('participants')->count());
        $this->assertSame(
            $participantIds,
            DB::table('event_participants')
                ->where('lakmud_event_id', $first['event_id'])
                ->orderBy('sequence_number')
                ->pluck('participant_id')
                ->all()
        );
        $this->assertSame(
            ['Nama Baru Satu', 'Nama Baru Dua'],
            DB::table('participants')->whereIn('id', $participantIds)->orderBy('id')->pluck('full_name')->all()
        );
    }

    public function test_duplicate_names_stay_separate_and_keep_their_own_values(): void
    {
        $template = $this->template();
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Poncokusumo.xlsx', 2, [
            'names' => ['CICI DUWI RATNASARI', 'CICI DUWI RATNASARI'],
            'nos' => [127, 128],
        ]);
        $data = (new WilayahMooraWorkbook($path))->read();

        $result = (new WilayahMooraImporter)->import($path, $template);
        $eventId = $result['event_id'];

        $participants = DB::table('event_participants')
            ->where('lakmud_event_id', $eventId)
            ->orderBy('sequence_number')
            ->get();
        $this->assertCount(2, $participants);
        $this->assertSame([127, 128], $participants->pluck('sequence_number')->all());
        $this->assertCount(2, $participants->pluck('participant_id')->unique());
        $this->assertSame(
            ['CICI DUWI RATNASARI', 'CICI DUWI RATNASARI'],
            DB::table('participants')->whereIn('id', $participants->pluck('participant_id'))->orderBy('id')->pluck('full_name')->all()
        );

        foreach ($data['participants'] as $participant) {
            $this->assertStoredInputs($eventId, $participant['no'], $data['inputs'][$participant['no']]);
            $this->assertSnapshot($eventId, $participant['no'], $data['excel'][$participant['no']]);
        }

        $this->assertNotSame($data['inputs'][127], $data['inputs'][128]);
    }

    public function test_rewritten_workbook_removes_stale_event_participant_and_inputs(): void
    {
        $template = $this->template();
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 3, [
            'names' => ['Peserta Satu', 'Peserta Dua', 'Peserta Tiga'],
        ]);

        $importer = new WilayahMooraImporter;
        $first = $importer->import($path, $template);
        $stale = DB::table('event_participants')
            ->where('lakmud_event_id', $first['event_id'])
            ->where('sequence_number', 3)
            ->first();
        $this->assertNotNull($stale);
        $this->assertSame(15, DB::table('attendance_records')->where('event_participant_id', $stale->id)->count());
        $this->assertSame(30, DB::table('assessment_scores')->where('event_participant_id', $stale->id)->count());
        $this->assertSame(15, DB::table('moora_aspect_scores')->where('event_participant_id', $stale->id)->count());
        $this->assertSame(1, DB::table('moora_excel_snapshots')->where('event_participant_id', $stale->id)->count());

        WilayahWorkbookFactory::make($path, 2, ['names' => ['Peserta Satu', 'Peserta Dua']]);
        $second = $importer->import($path, $template);

        $this->assertSame($first['event_id'], $second['event_id']);
        $this->assertSame(
            [1, 2],
            DB::table('event_participants')->where('lakmud_event_id', $first['event_id'])->orderBy('sequence_number')->pluck('sequence_number')->all()
        );
        $this->assertSame(2, DB::table('event_participants')->where('lakmud_event_id', $first['event_id'])->count());
        $this->assertDatabaseMissing('event_participants', ['id' => $stale->id]);
        $this->assertDatabaseHas('participants', ['id' => $stale->participant_id]);
        $this->assertSame(0, DB::table('attendance_records')->where('event_participant_id', $stale->id)->count());
        $this->assertSame(0, DB::table('assessment_scores')->where('event_participant_id', $stale->id)->count());
        $this->assertSame(0, DB::table('moora_aspect_scores')->where('event_participant_id', $stale->id)->count());
        $this->assertSame(0, DB::table('moora_excel_snapshots')->where('event_participant_id', $stale->id)->count());
        $this->assertSame(2, DB::table('moora_excel_snapshots')->where('lakmud_event_id', $first['event_id'])->count());

        $runId = DB::table('moora_runs')->where('lakmud_event_id', $first['event_id'])->where('status', 'valid')->value('id');
        $this->assertSame(2, DB::table('moora_results')->where('moora_run_id', $runId)->count());
        $this->assertSame(0, DB::table('moora_results')->where('event_participant_id', $stale->id)->count());
    }

    public function test_snapshot_survives_recalculation_from_edited_input(): void
    {
        $template = $this->template();
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, [
            'names' => ['Peserta Satu', 'Peserta Dua'],
        ]);
        $result = (new WilayahMooraImporter)->import($path, $template);
        $eventId = $result['event_id'];

        $before = $this->snapshots($eventId);

        $record = DB::table('attendance_records')
            ->whereIn('event_participant_id', DB::table('event_participants')->where('lakmud_event_id', $eventId)->pluck('id'))
            ->orderBy('id')
            ->first();
        DB::table('attendance_records')->where('id', $record->id)->update([
            'status' => $record->status === 'present' ? 'absent' : 'present',
            'updated_at' => now(),
        ]);

        app(PanelService::class)->calculate($eventId);

        $this->assertSame(2, DB::table('moora_excel_snapshots')->where('lakmud_event_id', $eventId)->count());
        $this->assertSame($before, $this->snapshots($eventId));
        $this->assertSame(2, DB::table('moora_runs')->where('lakmud_event_id', $eventId)->count());
        $latest = DB::table('moora_runs')->where('lakmud_event_id', $eventId)->latest('id')->first();
        $this->assertSame('valid', $latest->status);
        $this->assertSame(2, DB::table('moora_results')->where('moora_run_id', $latest->id)->count());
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
     * @param  array<int, array{attendance: int, pretest: float, activity: float, ethics: float, understanding: float, posttest: float}>  $inputs
     */
    private function assertStoredInputs(int $eventId, int $sequence, array $inputs): void
    {
        $eventParticipantId = DB::table('event_participants')
            ->where('lakmud_event_id', $eventId)
            ->where('sequence_number', $sequence)
            ->value('id');
        $this->assertNotNull($eventParticipantId);

        $materialIds = DB::table('event_materials')->where('lakmud_event_id', $eventId)->pluck('id', 'sequence');

        foreach ($inputs as $materialSequence => $values) {
            $materialId = $materialIds[$materialSequence];
            $attendance = DB::table('attendance_records')
                ->where('event_participant_id', $eventParticipantId)
                ->where('event_material_id', $materialId)
                ->first();
            $this->assertNotNull($attendance);
            $this->assertSame($values['attendance'] === 1 ? 'absent' : 'present', $attendance->status);

            foreach (['pretest', 'posttest'] as $type) {
                $score = DB::table('assessment_scores')
                    ->where('event_participant_id', $eventParticipantId)
                    ->where('event_material_id', $materialId)
                    ->where('assessment_type', $type)
                    ->value('score');
                $this->assertNotNull($score);
                $this->assertEqualsWithDelta($values[$type], (float) $score, 1e-9);
            }

            $aspect = DB::table('moora_aspect_scores')
                ->where('event_participant_id', $eventParticipantId)
                ->where('event_material_id', $materialId)
                ->first();
            $this->assertNotNull($aspect);
            foreach (['activity', 'ethics', 'understanding'] as $field) {
                $this->assertEqualsWithDelta($values[$field], (float) $aspect->$field, 1e-9);
            }
        }
    }

    /**
     * @param  array{criteria: list<float>, normalized: list<float>, weighted: list<float>, yi: float, rank: int}  $expected
     */
    private function assertSnapshot(int $eventId, int $sequence, array $expected): void
    {
        $eventParticipantId = DB::table('event_participants')
            ->where('lakmud_event_id', $eventId)
            ->where('sequence_number', $sequence)
            ->value('id');
        $snapshot = DB::table('moora_excel_snapshots')
            ->where('lakmud_event_id', $eventId)
            ->where('event_participant_id', $eventParticipantId)
            ->first();
        $this->assertNotNull($snapshot);

        $this->assertSame($expected['rank'], (int) $snapshot->rank);
        $this->assertEqualsWithDelta($expected['yi'], (float) $snapshot->yi, 1e-9);
        foreach (['criteria', 'normalized', 'weighted'] as $key) {
            $actual = json_decode($snapshot->$key, true);
            $this->assertCount(6, $actual);
            foreach ($expected[$key] as $index => $value) {
                $this->assertEqualsWithDelta($value, $actual[$index], 1e-9);
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function snapshots(int $eventId): array
    {
        return DB::table('moora_excel_snapshots')
            ->where('lakmud_event_id', $eventId)
            ->orderBy('event_participant_id')
            ->get()
            ->map(fn ($snapshot) => [
                'event_participant_id' => $snapshot->event_participant_id,
                'criteria' => $snapshot->criteria,
                'normalized' => $snapshot->normalized,
                'weighted' => $snapshot->weighted,
                'yi' => $snapshot->yi,
                'rank' => $snapshot->rank,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function makeWorkbook(string $sourceFile, int $participants, array $options = []): string
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wilayah-'.bin2hex(random_bytes(6));
        mkdir($directory);
        $this->directories[] = $directory;

        return WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.$sourceFile, $participants, $options);
    }
}
