<?php

namespace App\Services\Spearman;

use Illuminate\Support\Facades\DB;

/**
 * Data pendukung modal detail Spearman: nilai 15 materi dan total aspek dari sumber Excel.
 */
class SpearmanParticipantDetail
{
    /**
     * @param  array<int, int>  $eventParticipantIds
     * @return array<int, array{materials: array<int, array<string, mixed>>, excel_criteria: array<int, float>|null}>
     */
    public function forParticipants(int $eventId, array $eventParticipantIds): array
    {
        if ($eventParticipantIds === []) {
            return [];
        }

        $materials = DB::table('event_materials')
            ->where('lakmud_event_id', $eventId)
            ->orderBy('sequence')
            ->get(['id', 'sequence', 'name']);

        $attendance = DB::table('attendance_records')
            ->whereIn('event_participant_id', $eventParticipantIds)
            ->get()
            ->keyBy(fn (object $row): string => $row->event_participant_id.':'.$row->event_material_id);

        $scores = DB::table('assessment_scores')
            ->whereIn('event_participant_id', $eventParticipantIds)
            ->whereIn('assessment_type', ['pretest', 'posttest'])
            ->get()
            ->keyBy(fn (object $row): string => $row->event_participant_id.':'.$row->event_material_id.':'.$row->assessment_type);

        $aspects = DB::table('moora_aspect_scores')
            ->whereIn('event_participant_id', $eventParticipantIds)
            ->get()
            ->keyBy(fn (object $row): string => $row->event_participant_id.':'.$row->event_material_id);

        $snapshots = DB::table('moora_excel_snapshots')
            ->whereIn('event_participant_id', $eventParticipantIds)
            ->get()
            ->keyBy('event_participant_id');

        $result = [];

        foreach ($eventParticipantIds as $participantId) {
            $materialRows = [];

            foreach ($materials as $material) {
                $key = $participantId.':'.$material->id;
                $attendanceRow = $attendance->get($key);
                $aspectRow = $aspects->get($key);
                $pretest = $scores->get($key.':pretest');
                $posttest = $scores->get($key.':posttest');
                $values = [
                    $pretest?->score,
                    $aspectRow?->activity,
                    $aspectRow?->ethics,
                    $aspectRow?->understanding,
                    $posttest?->score,
                ];

                $materialRows[] = [
                    'sequence' => (int) $material->sequence,
                    'name' => (string) $material->name,
                    'attendance' => $attendanceRow === null ? '-' : ($attendanceRow->status === 'present' ? 'Hadir' : 'Tidak hadir'),
                    'pretest' => $values[0] === null ? null : (float) $values[0],
                    'activity' => $values[1] === null ? null : (float) $values[1],
                    'ethics' => $values[2] === null ? null : (float) $values[2],
                    'understanding' => $values[3] === null ? null : (float) $values[3],
                    'posttest' => $values[4] === null ? null : (float) $values[4],
                    'total' => array_sum(array_map(fn ($value): float => (float) ($value ?? 0), $values)),
                ];
            }

            $snapshot = $snapshots->get($participantId);

            $result[$participantId] = [
                'materials' => $materialRows,
                'excel_criteria' => $snapshot === null
                    ? null
                    : array_values(json_decode((string) $snapshot->criteria, true) ?: []),
            ];
        }

        return $result;
    }
}
