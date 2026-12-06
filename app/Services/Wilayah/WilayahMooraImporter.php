<?php

namespace App\Services\Wilayah;

use App\Models\LakmudEvent;
use App\Services\MooraWeights;
use App\Services\PanelService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Menulis satu workbook lalu menghitung ulang lewat alur MOORA native.
 * Nomor peserta sumber menjadi kunci baris, bukan nama.
 */
class WilayahMooraImporter
{
    private const CHUNK_SIZE = 500;

    /**
     * @return array{event_id: int, participants: int, materials: int, results: int, comparison: array<string, mixed>}
     */
    public function import(string $path, LakmudEvent $template): array
    {
        $data = (new WilayahMooraWorkbook($path))->read();
        $this->assertWeightsMatch($data);

        return DB::transaction(function () use ($data, $template) {
            $now = now();
            $existing = DB::table('lakmud_events')->where('source_file', $data['source_file'])->lockForUpdate()->first();

            if ($existing) {
                $this->assertEventUnlocked($existing, $data['event_name']);
            }

            $eventId = $this->upsertEvent($existing, $data, $template, $now);
            $this->upsertMaterials($eventId, $data['materials'], $now);

            $materialIds = DB::table('event_materials')
                ->where('lakmud_event_id', $eventId)
                ->pluck('id', 'sequence');

            $this->upsertParticipants($eventId, $data['participants'], $now);

            $eventParticipantIds = DB::table('event_participants')
                ->where('lakmud_event_id', $eventId)
                ->whereIn('sequence_number', array_column($data['participants'], 'no'))
                ->pluck('id', 'sequence_number');

            $this->upsertInputs($data['inputs'], $eventParticipantIds, $materialIds, $now);

            DB::table('moora_runs')->where('lakmud_event_id', $eventId)->delete();
            app(PanelService::class)->calculate($eventId);

            $runId = (int) DB::table('moora_runs')->where('lakmud_event_id', $eventId)->latest('id')->value('id');
            $this->assertDivisorsMatch($runId, $data['divisors'], $data['event_name']);
            $this->upsertSnapshots($eventId, $data['excel'], $eventParticipantIds, $now);

            $resultCount = DB::table('moora_results')->where('moora_run_id', $runId)->count();
            $comparison = (new MooraExcelComparison)->forEvent($eventId);
            $this->assertComparisonValid($comparison, $data['event_name']);

            return [
                'event_id' => $eventId,
                'participants' => count($data['participants']),
                'materials' => count($data['materials']),
                'results' => $resultCount,
                'comparison' => $comparison,
            ];
        });
    }

    /**
     * @param  array{event_name: string, source_file: string, weights: list<float>, divisors: list<float>}  $data
     */
    private function assertWeightsMatch(array $data): void
    {
        $active = (new MooraWeights)->current();

        if (count($active) !== count($data['weights'])) {
            throw new RuntimeException('Jumlah bobot workbook '.$data['event_name'].' tidak sama dengan bobot aktif.');
        }

        foreach ($data['weights'] as $index => $weight) {
            if (abs($weight - (float) ($active[$index] ?? 0.0)) > 1e-9) {
                throw new RuntimeException('Bobot C'.($index + 1).' workbook '.$data['event_name'].' berbeda dari bobot aktif. Samakan bobot sebelum impor.');
            }
        }
    }

    private function assertEventUnlocked(object $event, string $eventName): void
    {
        $latestStatus = DB::table('moora_runs')
            ->where('lakmud_event_id', $event->id)
            ->latest('id')
            ->value('status');

        if ((bool) $event->finalized || $latestStatus === 'locked') {
            throw new RuntimeException('Kegiatan '.$eventName.' sudah difinalisasi. Buka kunci sebelum mengimpor ulang.');
        }
    }

    /**
     * @param  list<float>  $divisors
     */
    private function assertDivisorsMatch(int $runId, array $divisors, string $eventName): void
    {
        $stored = json_decode((string) DB::table('moora_runs')->where('id', $runId)->value('divisors'), true) ?: [];

        if (count($stored) !== count($divisors)) {
            throw new RuntimeException('Jumlah pembagi workbook '.$eventName.' tidak sama dengan hasil web.');
        }

        foreach ($divisors as $index => $divisor) {
            if (abs((float) ($stored[$index] ?? 0.0) - $divisor) > 1e-9) {
                throw new RuntimeException('Pembagi C'.($index + 1).' workbook '.$eventName.' berbeda dari hasil web.');
            }
        }
    }

    private function assertComparisonValid(?array $comparison, string $eventName): void
    {
        if ($comparison === null) {
            throw new RuntimeException('Validasi Excel dan web tidak tersedia untuk '.$eventName.'.');
        }

        if ($comparison['missing_results'] > 0 || $comparison['missing_snapshots'] > 0) {
            throw new RuntimeException(sprintf(
                'Validasi %s tidak lengkap: %d peserta tanpa hasil web, %d peserta tanpa snapshot Excel.',
                $eventName,
                $comparison['missing_results'],
                $comparison['missing_snapshots'],
            ));
        }

        if ($comparison['criteria_mismatches'] > 0 || $comparison['rank_mismatches'] > 0 || $comparison['max_yi_delta'] > 1e-9) {
            throw new RuntimeException(sprintf(
                'Hasil web %s berbeda dari Excel: %d selisih kriteria, %d selisih peringkat, delta Yi %.2e.',
                $eventName,
                $comparison['criteria_mismatches'],
                $comparison['rank_mismatches'],
                $comparison['max_yi_delta'],
            ));
        }
    }

    /**
     * @param  array{event_name: string, source_file: string}  $data
     */
    private function upsertEvent(?object $event, array $data, LakmudEvent $template, Carbon $now): int
    {
        $organization = 'IPNU IPPNU PAC '.$data['event_name'];
        $metadata = [
            'name' => $data['event_name'],
            'organization' => $organization,
            'venue' => $organization,
            'start_date' => $template->start_date,
            'end_date' => $template->end_date,
            'finalized' => false,
            'updated_at' => $now,
        ];

        if ($event) {
            DB::table('lakmud_events')->where('id', $event->id)->update($metadata);

            return (int) $event->id;
        }

        return (int) DB::table('lakmud_events')->insertGetId($metadata + [
            'source_file' => $data['source_file'],
            'created_at' => $now,
        ]);
    }

    /**
     * @param  array<int, string>  $materials
     */
    private function upsertMaterials(int $eventId, array $materials, Carbon $now): void
    {
        $rows = [];
        foreach ($materials as $sequence => $name) {
            $rows[] = [
                'lakmud_event_id' => $eventId,
                'sequence' => $sequence,
                'name' => $name,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsert('event_materials', $rows, ['lakmud_event_id', 'sequence'], ['name', 'is_active', 'updated_at']);
    }

    /**
     * @param  list<array{no: int, name: string}>  $participants
     */
    private function upsertParticipants(int $eventId, array $participants, Carbon $now): void
    {
        $existing = DB::table('event_participants')
            ->where('lakmud_event_id', $eventId)
            ->get()
            ->keyBy('sequence_number');

        $rows = [];
        foreach ($participants as $participant) {
            $current = $existing->get($participant['no']);

            if ($current) {
                $participantId = (int) $current->participant_id;
                if (DB::table('participants')->where('id', $participantId)->value('full_name') !== $participant['name']) {
                    DB::table('participants')->where('id', $participantId)->update([
                        'full_name' => $participant['name'],
                        'updated_at' => $now,
                    ]);
                }
            } else {
                $participantId = (int) DB::table('participants')->insertGetId([
                    'full_name' => $participant['name'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $rows[] = [
                'lakmud_event_id' => $eventId,
                'participant_id' => $participantId,
                'sequence_number' => $participant['no'],
                'status' => 'registered',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsert('event_participants', $rows, ['lakmud_event_id', 'participant_id'], ['sequence_number', 'status', 'updated_at']);

        // Workbook menjadi sumber kebenaran susunan peserta event ini.
        DB::table('event_participants')
            ->where('lakmud_event_id', $eventId)
            ->whereNotIn('sequence_number', array_column($participants, 'no'))
            ->delete();
    }

    /**
     * @param  array<int, array<int, array{attendance: int, pretest: float, activity: float, ethics: float, understanding: float, posttest: float}>>  $inputs
     */
    private function upsertInputs(array $inputs, Collection $eventParticipantIds, Collection $materialIds, Carbon $now): void
    {
        $attendance = [];
        $assessments = [];
        $aspects = [];

        foreach ($inputs as $sequence => $materials) {
            $eventParticipantId = $eventParticipantIds[$sequence];

            foreach ($materials as $materialSequence => $values) {
                $materialId = $materialIds[$materialSequence];
                $key = ['event_participant_id' => $eventParticipantId, 'event_material_id' => $materialId];
                $timestamps = ['created_at' => $now, 'updated_at' => $now];

                $attendance[] = $key + $timestamps + ['status' => $values['attendance'] === 1 ? 'absent' : 'present'];

                foreach (['pretest', 'posttest'] as $type) {
                    $assessments[] = $key + $timestamps + ['assessment_type' => $type, 'score' => $values[$type]];
                }

                $aspects[] = $key + $timestamps + [
                    'activity' => $values['activity'],
                    'ethics' => $values['ethics'],
                    'understanding' => $values['understanding'],
                ];
            }
        }

        $this->upsert('attendance_records', $attendance, ['event_participant_id', 'event_material_id'], ['status', 'updated_at']);
        $this->upsert('assessment_scores', $assessments, ['event_participant_id', 'event_material_id', 'assessment_type'], ['score', 'updated_at']);
        $this->upsert('moora_aspect_scores', $aspects, ['event_participant_id', 'event_material_id'], ['activity', 'ethics', 'understanding', 'updated_at']);
    }

    /**
     * @param  array<int, array{criteria: list<float>, normalized: list<float>, weighted: list<float>, yi: float, rank: int}>  $excel
     */
    private function upsertSnapshots(int $eventId, array $excel, Collection $eventParticipantIds, Carbon $now): void
    {
        $rows = [];
        foreach ($excel as $sequence => $snapshot) {
            $rows[] = [
                'lakmud_event_id' => $eventId,
                'event_participant_id' => $eventParticipantIds[$sequence],
                'criteria' => json_encode($snapshot['criteria']),
                'normalized' => json_encode($snapshot['normalized']),
                'weighted' => json_encode($snapshot['weighted']),
                'yi' => $snapshot['yi'],
                'rank' => $snapshot['rank'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsert(
            'moora_excel_snapshots',
            $rows,
            ['lakmud_event_id', 'event_participant_id'],
            ['criteria', 'normalized', 'weighted', 'yi', 'rank', 'updated_at']
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $uniqueBy
     * @param  list<string>  $update
     */
    private function upsert(string $table, array $rows, array $uniqueBy, array $update): void
    {
        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            DB::table($table)->upsert($chunk, $uniqueBy, $update);
        }
    }
}
