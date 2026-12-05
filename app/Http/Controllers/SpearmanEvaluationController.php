<?php

namespace App\Http\Controllers;

use App\Services\Spearman\SpearmanCalculator;
use App\Services\Spearman\SpearmanChart;
use App\Services\Spearman\SpearmanParticipantDetail;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SpearmanEvaluationController extends Controller
{
    public function __invoke(Request $request): View
    {
        $events = DB::table('lakmud_events as events')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')->from('moora_runs')->whereColumn('moora_runs.lakmud_event_id', 'events.id');
            })
            ->orderBy('events.id')
            ->get(['events.id', 'events.name']);

        $latestRunIds = DB::table('moora_runs')
            ->whereIn('lakmud_event_id', $events->pluck('id')->all())
            ->selectRaw('lakmud_event_id, max(id) as latest_run_id')
            ->groupBy('lakmud_event_id')
            ->get()
            ->mapWithKeys(fn (object $run): array => [(int) $run->lakmud_event_id => (int) $run->latest_run_id]);

        $runsWithResults = DB::table('moora_results')
            ->whereIn('moora_run_id', $latestRunIds->values()->all())
            ->distinct()
            ->pluck('moora_run_id')
            ->flip();

        $eventsWithResults = $events->filter(
            fn (object $candidate): bool => $runsWithResults->has((int) ($latestRunIds[$candidate->id] ?? 0)),
        );

        $requestedId = $request->integer('event_id');
        $event = null;

        if ($requestedId > 0) {
            $event = DB::table('lakmud_events')->where('id', $requestedId)->first(['id', 'name']);
            abort_unless($event, 404);
        } else {
            $event = $eventsWithResults->firstWhere('name', 'Lakmud')
                ?? $eventsWithResults->first()
                ?? $events->first();
        }

        if ($event && $events->doesntContain('id', $event->id)) {
            $events = $events->prepend($event)->values();
        }

        $run = $event && isset($latestRunIds[$event->id])
            ? DB::table('moora_runs')->where('id', $latestRunIds[$event->id])->first()
            : null;

        $rows = $run ? $this->rows($run->id) : collect();
        $analysis = null;
        $stages = null;
        $scatter = null;
        $histogram = null;
        $participantCharts = [];

        if ($rows->count() >= 3) {
            $analysis = (new SpearmanCalculator)->analyze(
                $rows->pluck('template_value')->all(),
                $rows->pluck('yi')->all(),
            );
            $rows = $rows->map(function (array $row, int $index) use ($analysis): array {
                $difference = $analysis['x_ranks'][$index] - $analysis['y_ranks'][$index];

                return [
                    ...$row,
                    'rank_template' => $analysis['x_ranks'][$index],
                    'rank_moora' => $analysis['y_ranks'][$index],
                    'd' => $difference,
                    'd2' => $difference ** 2,
                ];
            })->values();

            $chart = new SpearmanChart;
            $scatter = $chart->scatter(
                $rows->map(fn (array $row): array => [$row['rank_template'], $row['rank_moora']])->all(),
                "Diagram sebar peringkat kegiatan {$event->name} untuk {$analysis['n']} peserta.",
                $rows->pluck('name')->all(),
            );
            $histogram = $chart->histogram(
                $rows->map(fn (array $row): float => abs($row['d']))->all(),
                10,
                "Histogram selisih absolut peringkat kegiatan {$event->name} untuk {$analysis['n']} peserta.",
            );

            $participantCharts = [
                'instansi' => $chart->bars(
                    $rows->map(fn (array $row): array => ['label' => $row['name'], 'value' => (float) $row['template_value']])->all(),
                    "Nilai 5 aspek per peserta kegiatan {$event->name}",
                    'nilai 5 aspek',
                    2,
                    'instansi',
                ),
                'moora' => $chart->bars(
                    $rows->map(fn (array $row): array => ['label' => $row['name'], 'value' => (float) $row['rank_moora']])->all(),
                    "Peringkat MOORA per peserta kegiatan {$event->name}",
                    'peringkat',
                    1,
                    'moora',
                ),
                'yi' => $chart->bars(
                    $rows->map(fn (array $row): array => ['label' => $row['name'], 'value' => (float) $row['yi']])->all(),
                    "Yi MOORA per peserta kegiatan {$event->name}",
                    'Yi',
                    4,
                    'moora',
                ),
                'difference' => $chart->bars(
                    $rows->map(fn (array $row): array => ['label' => $row['name'], 'value' => abs((float) $row['d'])])->all(),
                    "Selisih peringkat per peserta kegiatan {$event->name}",
                    'selisih peringkat',
                    2,
                    'difference',
                ),
            ];

        }

        $q = mb_substr(trim($request->string('q')->toString()), 0, 200);
        $filtered = $rows->filter(fn (array $row): bool => $q === ''
            || mb_stripos($row['name'], $q) !== false)->values();
        $perPage = in_array($request->integer('per_page'), [10, 25, 50], true) ? $request->integer('per_page') : 10;
        $number = min(max(1, $request->integer('page', 1)), max(1, (int) ceil($filtered->count() / $perPage)));
        $listing = new LengthAwarePaginator(
            $filtered->forPage($number, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $number,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        if ($event) {
            $details = (new SpearmanParticipantDetail)->forParticipants(
                $event->id,
                collect($listing->items())->pluck('event_participant_id')->all(),
            );
            $listing->setCollection(collect($listing->items())->map(
                fn (array $row): array => $row + ['detail' => $details[$row['event_participant_id']] ?? []],
            )->values());
        }

        if ($analysis !== null) {
            $count = (int) $analysis['n'];
            $meanX = array_sum($analysis['x_ranks']) / $count;
            $meanY = array_sum($analysis['y_ranks']) / $count;
            $sumX2 = 0.0;
            $sumY2 = 0.0;
            $sumXY = 0.0;

            foreach ($analysis['x_ranks'] as $index => $rankX) {
                $dx = $rankX - $meanX;
                $dy = $analysis['y_ranks'][$index] - $meanY;
                $sumX2 += $dx ** 2;
                $sumY2 += $dy ** 2;
                $sumXY += $dx * $dy;
            }

            $stages = [
                'mean_x' => $meanX,
                'mean_y' => $meanY,
                'sum_x2' => $sumX2,
                'sum_y2' => $sumY2,
                'sum_xy' => $sumXY,
            ];
        }

        return view('spearman', [
            'title' => 'Evaluasi Spearman',
            'events' => $events,
            'event' => $event,
            'run' => $run,
            'analysis' => $analysis,
            'stages' => $stages,
            'listing' => $listing,
            'resultCount' => $rows->count(),
            'q' => $q,
            'scatter' => $scatter,
            'histogram' => $histogram,
            'participantCharts' => $participantCharts,
            'page' => 'spearman',
        ]);
    }

    /**
     * @return Collection<int, array{no: int, event_participant_id: int, name: string, template_value: float, criteria: array<int, float>, normalized: array<int, float>, weighted: array<int, float>, stored_rank: int, yi: float, rank_moora: float|null, rank_template: float|null, d: float|null, d2: float|null}>
     */
    private function rows(int $runId): Collection
    {
        return DB::table('moora_results as results')
            ->join('event_participants as registrations', 'registrations.id', '=', 'results.event_participant_id')
            ->join('participants', 'participants.id', '=', 'registrations.participant_id')
            ->where('results.moora_run_id', $runId)
            ->orderBy('results.rank')
            ->orderBy('registrations.id')
            ->get([
                'results.event_participant_id',
                'results.criteria',
                'results.normalized',
                'results.weighted',
                'results.rank',
                'results.yi',
                'participants.full_name as name',
            ])
            ->values()
            ->map(function (object $row, int $index): array {
                $criteria = array_values(json_decode((string) $row->criteria, true) ?: []);
                $benefit = array_map(fn (int $criterion): float => (float) ($criteria[$criterion] ?? 0.0), [1, 2, 3, 4, 5]);

                return [
                    'no' => $index + 1,
                    'event_participant_id' => (int) $row->event_participant_id,
                    'name' => (string) $row->name,
                    // Excel membagi total 5 aspek dengan 15 materi, bukan dengan 5 aspek.
                    'template_value' => array_sum($benefit) / 15,
                    'criteria' => $criteria,
                    'normalized' => array_values(json_decode((string) $row->normalized, true) ?: []),
                    'weighted' => array_values(json_decode((string) $row->weighted, true) ?: []),
                    'stored_rank' => (int) $row->rank,
                    'yi' => (float) $row->yi,
                    'rank_template' => null,
                    'rank_moora' => null,
                    'd' => null,
                    'd2' => null,
                ];
            });
    }
}
