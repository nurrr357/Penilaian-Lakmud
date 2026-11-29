<?php

namespace App\Services\Wilayah;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Membandingkan hasil MOORA web terbaru dengan snapshot hasil Excel per peserta.
 * Snapshot bertahan saat run dihitung ulang; hanya run terbaru yang dibandingkan.
 */
class MooraExcelComparison
{
    private const TOLERANCE = 1e-9;

    private const MAX_ROWS = 20;

    /**
     * @return array{
     *     total: int,
     *     criteria_mismatches: int,
     *     max_normalized_delta: float,
     *     max_weighted_delta: float,
     *     max_yi_delta: float,
     *     rank_mismatches: int,
     *     rank_match_percent: float,
     *     rows: list<array{name: string, rank_excel: int, rank_web: int, yi_excel: float, yi_web: float, criteria_match: bool, max_normalized_delta: float, max_weighted_delta: float}>
     * }|null
     */
    public function forEvent(int $eventId): ?array
    {
        if (! DB::table('moora_excel_snapshots')->where('lakmud_event_id', $eventId)->exists()) {
            return null;
        }

        $runId = DB::table('moora_runs')->where('lakmud_event_id', $eventId)->latest('id')->value('id');

        $rows = DB::table('moora_results as results')
            ->join('moora_excel_snapshots as snapshots', function ($join) use ($eventId) {
                $join->on('snapshots.event_participant_id', '=', 'results.event_participant_id')
                    ->where('snapshots.lakmud_event_id', '=', $eventId);
            })
            ->join('event_participants as event_participants', 'event_participants.id', '=', 'results.event_participant_id')
            ->join('participants as participants', 'participants.id', '=', 'event_participants.participant_id')
            ->where('results.moora_run_id', $runId)
            ->select([
                'results.criteria as result_criteria',
                'results.normalized as result_normalized',
                'results.weighted as result_weighted',
                'results.yi as result_yi',
                'results.rank as result_rank',
                'snapshots.criteria as snapshot_criteria',
                'snapshots.normalized as snapshot_normalized',
                'snapshots.weighted as snapshot_weighted',
                'snapshots.yi as snapshot_yi',
                'snapshots.rank as snapshot_rank',
                'participants.full_name as name',
            ])
            ->get()
            ->map(fn (object $row): array => $this->compareRow($row))
            ->sort(fn (array $left, array $right): int => ($this->sortDelta($right) <=> $this->sortDelta($left))
                ?: ($left['rank_web'] <=> $right['rank_web'])
                ?: strcmp($left['name'], $right['name']))
            ->values();

        $total = $rows->count();
        $rankMismatches = $rows->filter(fn (array $row): bool => $row['rank_excel'] !== $row['rank_web'])->count();

        return [
            'total' => $total,
            'criteria_mismatches' => $rows->filter(fn (array $row): bool => ! $row['criteria_match'])->count(),
            'max_normalized_delta' => (float) ($rows->max('max_normalized_delta') ?? 0.0),
            'max_weighted_delta' => (float) ($rows->max('max_weighted_delta') ?? 0.0),
            'max_yi_delta' => $this->maxYiDelta($rows),
            'rank_mismatches' => $rankMismatches,
            'rank_match_percent' => $total === 0 ? 100.0 : (($total - $rankMismatches) / $total) * 100,
            'rows' => $rows->take(self::MAX_ROWS)->all(),
        ];
    }

    /**
     * @return array{name: string, rank_excel: int, rank_web: int, yi_excel: float, yi_web: float, criteria_match: bool, max_normalized_delta: float, max_weighted_delta: float}
     */
    private function compareRow(object $row): array
    {
        $snapshotCriteria = json_decode($row->snapshot_criteria, true) ?: [];
        $resultCriteria = json_decode($row->result_criteria, true) ?: [];

        return [
            'name' => (string) $row->name,
            'rank_excel' => (int) $row->snapshot_rank,
            'rank_web' => (int) $row->result_rank,
            'yi_excel' => (float) $row->snapshot_yi,
            'yi_web' => (float) $row->result_yi,
            'criteria_match' => $snapshotCriteria !== []
                && count($snapshotCriteria) === count($resultCriteria)
                && $this->maxDelta($resultCriteria, $snapshotCriteria) <= self::TOLERANCE,
            'max_normalized_delta' => $this->maxDelta(
                json_decode($row->result_normalized, true) ?: [],
                json_decode($row->snapshot_normalized, true) ?: []
            ),
            'max_weighted_delta' => $this->maxDelta(
                json_decode($row->result_weighted, true) ?: [],
                json_decode($row->snapshot_weighted, true) ?: []
            ),
        ];
    }

    /**
     * @param  array<int, mixed>  $web
     * @param  array<int, mixed>  $excel
     */
    private function maxDelta(array $web, array $excel): float
    {
        $delta = 0.0;
        $count = max(count($web), count($excel));

        for ($index = 0; $index < $count; $index++) {
            $delta = max($delta, abs((float) ($web[$index] ?? 0.0) - (float) ($excel[$index] ?? 0.0)));
        }

        return $delta;
    }

    /**
     * @param  Collection<int, array{max_normalized_delta: float, max_weighted_delta: float, yi_excel: float, yi_web: float}>  $rows
     */
    private function maxYiDelta(Collection $rows): float
    {
        return (float) $rows->reduce(
            fn (float $max, array $row): float => max($max, abs($row['yi_excel'] - $row['yi_web'])),
            0.0
        );
    }

    /**
     * @param  array{max_normalized_delta: float, max_weighted_delta: float, yi_excel: float, yi_web: float}  $row
     */
    private function sortDelta(array $row): float
    {
        return max(
            $row['max_normalized_delta'],
            $row['max_weighted_delta'],
            abs($row['yi_excel'] - $row['yi_web'])
        );
    }
}
