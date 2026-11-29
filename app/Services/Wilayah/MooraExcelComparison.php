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
     *     compared: int,
     *     missing_results: int,
     *     missing_snapshots: int,
     *     criteria_mismatches: int,
     *     max_normalized_delta: float,
     *     max_weighted_delta: float,
     *     max_yi_delta: float,
     *     rank_mismatches: int,
     *     rank_match_percent: float|null,
     *     rows: list<array{name: string, rank_excel: int|null, rank_web: int|null, yi_excel: float|null, yi_web: float|null, criteria_match: bool, max_normalized_delta: float, max_weighted_delta: float, has_snapshot: bool, has_result: bool}>
     * }|null
     */
    public function forEvent(int $eventId): ?array
    {
        if (! DB::table('moora_excel_snapshots')->where('lakmud_event_id', $eventId)->exists()) {
            return null;
        }

        $runId = (int) (DB::table('moora_runs')->where('lakmud_event_id', $eventId)->latest('id')->value('id') ?? 0);

        $rows = DB::table('event_participants as event_participants')
            ->join('participants as participants', 'participants.id', '=', 'event_participants.participant_id')
            ->leftJoin('moora_excel_snapshots as snapshots', function ($join) use ($eventId) {
                $join->on('snapshots.event_participant_id', '=', 'event_participants.id')
                    ->where('snapshots.lakmud_event_id', '=', $eventId);
            })
            ->leftJoin('moora_results as results', function ($join) use ($runId) {
                $join->on('results.event_participant_id', '=', 'event_participants.id')
                    ->where('results.moora_run_id', '=', $runId);
            })
            ->where('event_participants.lakmud_event_id', $eventId)
            ->orderBy('event_participants.sequence_number')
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
            ->sort(fn (array $left, array $right): int => ($this->sortWeight($right) <=> $this->sortWeight($left))
                ?: ($left['rank_web'] <=> $right['rank_web'])
                ?: strcmp($left['name'], $right['name']))
            ->values();

        $total = $rows->count();
        $compared = $rows->filter(fn (array $row): bool => $row['has_snapshot'] && $row['has_result']);
        $rankMismatches = $compared->filter(fn (array $row): bool => $row['rank_excel'] !== $row['rank_web'])->count();
        $comparedCount = $compared->count();

        return [
            'total' => $total,
            'compared' => $comparedCount,
            'missing_results' => $rows->filter(fn (array $row): bool => ! $row['has_result'])->count(),
            'missing_snapshots' => $rows->filter(fn (array $row): bool => ! $row['has_snapshot'])->count(),
            'criteria_mismatches' => $compared->filter(fn (array $row): bool => ! $row['criteria_match'])->count(),
            'max_normalized_delta' => (float) ($compared->max('max_normalized_delta') ?? 0.0),
            'max_weighted_delta' => (float) ($compared->max('max_weighted_delta') ?? 0.0),
            'max_yi_delta' => $this->maxYiDelta($compared),
            'rank_mismatches' => $rankMismatches,
            'rank_match_percent' => $comparedCount === 0 ? null : (($comparedCount - $rankMismatches) / $comparedCount) * 100,
            'rows' => $rows->take(self::MAX_ROWS)->all(),
        ];
    }

    /**
     * @return array{name: string, rank_excel: int|null, rank_web: int|null, yi_excel: float|null, yi_web: float|null, criteria_match: bool, max_normalized_delta: float, max_weighted_delta: float, has_snapshot: bool, has_result: bool}
     */
    private function compareRow(object $row): array
    {
        $hasSnapshot = $row->snapshot_rank !== null;
        $hasResult = $row->result_rank !== null;
        $snapshotCriteria = $hasSnapshot ? (json_decode($row->snapshot_criteria, true) ?: []) : [];
        $resultCriteria = $hasResult ? (json_decode($row->result_criteria, true) ?: []) : [];

        return [
            'name' => (string) $row->name,
            'rank_excel' => $hasSnapshot ? (int) $row->snapshot_rank : null,
            'rank_web' => $hasResult ? (int) $row->result_rank : null,
            'yi_excel' => $hasSnapshot ? (float) $row->snapshot_yi : null,
            'yi_web' => $hasResult ? (float) $row->result_yi : null,
            'criteria_match' => $hasSnapshot
                && $hasResult
                && $snapshotCriteria !== []
                && count($snapshotCriteria) === count($resultCriteria)
                && $this->maxDelta($resultCriteria, $snapshotCriteria) <= self::TOLERANCE,
            'max_normalized_delta' => $hasSnapshot && $hasResult
                ? $this->maxDelta(json_decode($row->result_normalized, true) ?: [], json_decode($row->snapshot_normalized, true) ?: [])
                : 0.0,
            'max_weighted_delta' => $hasSnapshot && $hasResult
                ? $this->maxDelta(json_decode($row->result_weighted, true) ?: [], json_decode($row->snapshot_weighted, true) ?: [])
                : 0.0,
            'has_snapshot' => $hasSnapshot,
            'has_result' => $hasResult,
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
     * @param  Collection<int, array{max_normalized_delta: float, max_weighted_delta: float, yi_excel: float|null, yi_web: float|null}>  $rows
     */
    private function maxYiDelta(Collection $rows): float
    {
        return (float) $rows->reduce(
            fn (float $max, array $row): float => max($max, abs((float) $row['yi_excel'] - (float) $row['yi_web'])),
            0.0
        );
    }

    /**
     * @param  array{max_normalized_delta: float, max_weighted_delta: float, yi_excel: float|null, yi_web: float|null, has_snapshot: bool, has_result: bool}  $row
     */
    private function sortWeight(array $row): float
    {
        if (! $row['has_snapshot'] || ! $row['has_result']) {
            return PHP_FLOAT_MAX;
        }

        return max(
            $row['max_normalized_delta'],
            $row['max_weighted_delta'],
            abs((float) $row['yi_excel'] - (float) $row['yi_web'])
        );
    }
}
