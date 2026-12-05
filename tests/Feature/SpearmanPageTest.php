<?php

namespace Tests\Feature;

use App\Models\LakmudEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SpearmanPageTest extends TestCase
{
    use RefreshDatabase;

    private function operator(): User
    {
        $this->seed();

        return User::where('email', 'operator@example.test')->firstOrFail();
    }

    public function test_guest_is_redirected_and_user_without_results_permission_is_forbidden(): void
    {
        $this->get('/evaluasi-spearman')->assertRedirect('/login');

        $this->seed();

        $this->actingAs(User::factory()->create())
            ->get('/evaluasi-spearman')
            ->assertForbidden();
    }

    public function test_default_page_shows_lakmud_selector_and_dynamic_analysis(): void
    {
        $this->fixture();

        $response = $this->actingAs($this->operator())->get('/evaluasi-spearman');

        $response->assertOk()
            ->assertSee('<select', false)
            ->assertSee('Lakmud')
            ->assertSee('Spearman 5 Aspek vs MOORA')
            ->assertSee('1,0000')
            ->assertSee('<svg', false)
            ->assertSee('role="img"', false)
            ->assertSee('class="spearman-chart-wrap"', false)
            ->assertSee('aria-label="Diagram sebar peringkat kegiatan Lakmud untuk 10 peserta."', false)
            ->assertSee('Nilai 5 Aspek per peserta')
            ->assertSee('Peringkat MOORA per peserta')
            ->assertSee('Yi MOORA per peserta')
            ->assertSee('Selisih peringkat per peserta')
            ->assertDontSee('Ringkasan semua kegiatan')
            ->assertSee('spearman-chart__bar--instansi', false)
            ->assertDontSee('95% CI')
            ->assertDontSee('rho kuadrat')
            ->assertViewHas('participantCharts', fn ($charts) => isset($charts['instansi'], $charts['moora'], $charts['yi'], $charts['difference']))
            ->assertViewHas('event', fn ($event) => $event->name === 'Lakmud')
            ->assertViewHas('analysis', fn ($analysis) => $analysis['n'] === 10 && abs($analysis['rho'] - 1.0) < 1e-9)
            ->assertViewHas('listing', fn ($listing) => $listing->total() === 10
                && count($listing) === 10
                && abs($listing->items()[0]['template_value'] - (445 / 15)) < 1e-9
                && $listing->items()[0]['rank_template'] === 1.0
                && $listing->items()[0]['rank_moora'] === 1.0
                && $listing->items()[0]['d'] === 0.0);
    }

    public function test_event_selector_lists_only_events_with_results(): void
    {
        $this->fixture();

        $this->actingAs($this->operator())
            ->get('/evaluasi-spearman')
            ->assertOk()
            ->assertSee('Prambon')
            ->assertSee('Ampelgading')
            ->assertSee('Pacitan')
            ->assertDontSee('Blitar')
            ->assertViewHas('events', fn ($events) => $events->pluck('name')->all() === ['Prambon', 'Lakmud', 'Ampelgading', 'Pacitan']);
    }

    public function test_detail_modal_shows_excel_total_and_material_values(): void
    {
        ['ampelgading' => $ampelgading] = $this->fixture();
        $registration = DB::table('event_participants')
            ->where('lakmud_event_id', $ampelgading->id)
            ->orderBy('id')
            ->first();
        $this->addMaterialsAndInputs($ampelgading, (int) $registration->id);

        $this->actingAs($this->operator())
            ->get('/evaluasi-spearman?event_id='.$ampelgading->id)
            ->assertOk()
            ->assertDontSee('Validasi Excel vs Web')
            ->assertSee('data-modal-open="spearman-detail-'.$registration->id.'"', false)
            ->assertSee('Rumus Spearman')
            ->assertSee('Tahap 4 - Rumus Spearman')
            ->assertSee('Tahap 6 - Interpretasi')
            ->assertSee('Arti angka ringkasan')
            ->assertSee('Arahkan kursor ke titik')
            ->assertSee('Rata-rata 5 Aspek')
            ->assertSee('Nilai MOORA dari Menu Ranking')
            ->assertSee('Rata-rata 5 Aspek Excel')
            ->assertSee('C2 Pretest')
            ->assertSee('Rata-rata per Materi')
            ->assertSee('Nilai 15 Materi dari Excel')
            ->assertSee('Materi 1')
            ->assertDontSee('Total Aspek: Excel dan Web')
            ->assertDontSee('Rumus Perhitungan')
            ->assertDontSee('Substitusi Nilai per Kriteria')
            ->assertSee('spearman-detail-modal', false);
    }

    public function test_search_filters_by_participant_name_without_changing_analysis(): void
    {
        $this->fixture();

        $this->actingAs($this->operator());

        $this->get('/evaluasi-spearman?q='.urlencode('PESERTA 3'))
            ->assertOk()
            ->assertSee('PESERTA 3')
            ->assertDontSee('PESERTA 4</th>', false)
            ->assertViewHas('listing', fn ($listing) => $listing->total() === 1 && count($listing) === 1)
            ->assertViewHas('analysis', fn ($analysis) => $analysis['n'] === 10);

        $this->get('/evaluasi-spearman?q='.urlencode('TIDAK ADA'))
            ->assertOk()
            ->assertSee('Tidak ada data sesuai pencarian.')
            ->assertViewHas('listing', fn ($listing) => $listing->total() === 0);
    }

    public function test_per_page_and_page_are_clamped_to_supported_range(): void
    {
        $event = $this->makeEvent('Pagination', 12);

        $this->actingAs($this->operator());

        $this->get('/evaluasi-spearman?event_id='.$event->id.'&per_page=10&page=2')
            ->assertOk()
            ->assertSee('Halaman 2 dari 2')
            ->assertViewHas('listing', fn ($listing) => $listing->total() === 12 && $listing->currentPage() === 2 && count($listing) === 2);

        $this->get('/evaluasi-spearman?event_id='.$event->id.'&per_page=25')
            ->assertOk()
            ->assertViewHas('listing', fn ($listing) => $listing->perPage() === 25 && $listing->total() === 12 && count($listing) === 12);

        $this->get('/evaluasi-spearman?event_id='.$event->id.'&per_page=99&page=9999')
            ->assertOk()
            ->assertViewHas('listing', fn ($listing) => $listing->perPage() === 10 && $listing->currentPage() === 2 && count($listing) === 2);
    }

    public function test_event_without_results_shows_empty_state(): void
    {
        ['empty' => $empty] = $this->fixture();

        $this->actingAs($this->operator())
            ->get('/evaluasi-spearman?event_id='.$empty->id)
            ->assertOk()
            ->assertSee('Blitar')
            ->assertSee('<option value="'.$empty->id.'" selected>Blitar</option>', false)
            ->assertSee('Belum ada hasil MOORA untuk kegiatan ini.')
            ->assertViewHas('event', fn ($event) => $event->name === 'Blitar')
            ->assertViewHas('run', null)
            ->assertViewHas('analysis', null)
            ->assertViewHas('listing', fn ($listing) => $listing->total() === 0);
    }

    public function test_event_with_less_than_three_results_shows_message_without_charts(): void
    {
        ['small' => $small] = $this->fixture();

        $this->actingAs($this->operator())
            ->get('/evaluasi-spearman?event_id='.$small->id)
            ->assertOk()
            ->assertSee('Minimal 3 peserta')
            ->assertDontSee('<svg', false)
            ->assertViewHas('analysis', null)
            ->assertViewHas('listing', fn ($listing) => $listing->total() === 2);
    }

    public function test_validation_block_is_absent_for_all_events(): void
    {
        ['ampelgading' => $ampelgading] = $this->fixture();

        $this->actingAs($this->operator());

        $this->get('/evaluasi-spearman')
            ->assertOk()
            ->assertDontSee('Validasi Excel vs Web');

        $this->get('/evaluasi-spearman?event_id='.$ampelgading->id)
            ->assertOk()
            ->assertDontSee('Validasi Excel vs Web');
    }

    public function test_latest_run_is_used_when_event_has_multiple_runs(): void
    {
        $event = $this->makeEvent('Pacitan', 3);
        $latestRun = $this->addRun($event, reverseTemplate: true);

        $this->actingAs($this->operator())
            ->get('/evaluasi-spearman?event_id='.$event->id)
            ->assertOk()
            ->assertViewHas('run', fn ($run) => $run->id === $latestRun)
            ->assertViewHas('analysis', fn ($analysis) => abs($analysis['rho'] + 1.0) < 1e-9)
            ->assertViewHas('listing', fn ($listing) => $listing->items()[0]['rank_template'] === 3.0);
    }

    public function test_stale_latest_run_is_marked_as_archive_with_results_link(): void
    {
        $event = $this->makeEvent('Pacitan', 3);
        $staleRun = $this->addRun($event);
        DB::table('moora_runs')->where('id', $staleRun)->update(['status' => 'stale', 'updated_at' => now()]);

        $this->actingAs($this->operator())
            ->get('/evaluasi-spearman?event_id='.$event->id)
            ->assertOk()
            ->assertSee('Arsip')
            ->assertSee('berasal dari run arsip')
            ->assertSee('href="/hasil?event_id='.$event->id.'"', false)
            ->assertViewHas('run', fn ($run) => $run->id === $staleRun && $run->status === 'stale')
            ->assertViewHas('analysis', fn ($analysis) => $analysis['n'] === 3);
    }

    public function test_default_skips_run_only_event_before_event_with_results(): void
    {
        $runOnly = $this->makeRunOnlyEvent('Jombang');
        $withResults = $this->makeEvent('Ampelgading', 3);

        $this->actingAs($this->operator())
            ->get('/evaluasi-spearman')
            ->assertOk()
            ->assertViewHas('event', fn ($event) => $event->id === $withResults->id);

        $this->get('/evaluasi-spearman?event_id='.$runOnly->id)
            ->assertOk()
            ->assertSee('Belum ada hasil peserta pada perhitungan MOORA ini.')
            ->assertViewHas('run', fn ($run) => $run !== null)
            ->assertViewHas('analysis', null)
            ->assertViewHas('listing', fn ($listing) => $listing->total() === 0);
    }

    public function test_lakmud_is_not_default_when_its_latest_run_has_no_results(): void
    {
        $lakmud = $this->makeEvent('Lakmud', 3);
        $this->insertRun($lakmud, 0);
        $withResults = $this->makeEvent('Ampelgading', 3);

        $this->actingAs($this->operator())
            ->get('/evaluasi-spearman')
            ->assertOk()
            ->assertViewHas('event', fn ($event) => $event->id === $withResults->id);
    }

    public function test_default_falls_back_to_first_event_with_results_when_lakmud_is_absent(): void
    {
        $ampelgading = $this->makeEvent('Ampelgading', 3);
        $this->makeEvent('Pacitan', 3);

        $this->actingAs($this->operator())
            ->get('/evaluasi-spearman')
            ->assertOk()
            ->assertViewHas('event', fn ($event) => $event->id === $ampelgading->id);
    }

    public function test_page_does_not_depend_on_static_spearman_json(): void
    {
        $this->fixture();

        $this->assertFileDoesNotExist(database_path('data/spearman.json'));

        $this->actingAs($this->operator())
            ->get('/evaluasi-spearman')
            ->assertOk()
            ->assertDontSee('spearman-scatter.png')
            ->assertDontSee('spearman-histogram.png');
    }

    public function test_menu_places_spearman_after_hasil_perangkingan(): void
    {
        $this->fixture();

        $this->actingAs($this->operator())
            ->get('/evaluasi-spearman')
            ->assertOk()
            ->assertSeeInOrder(['Hasil Perangkingan', 'Evaluasi Spearman'])
            ->assertSee('href="/evaluasi-spearman"', false);
    }

    /**
     * @return array{earlier: LakmudEvent, lakmud: LakmudEvent, ampelgading: LakmudEvent, small: LakmudEvent, empty: LakmudEvent}
     */
    private function fixture(): array
    {
        return [
            'earlier' => $this->makeEvent('Prambon', 10),
            'lakmud' => $this->makeEvent('Lakmud', 10),
            'ampelgading' => $this->makeEvent('Ampelgading', 10, withSnapshot: true, swapMiddle: true),
            'small' => $this->makeEvent('Pacitan', 2),
            'empty' => $this->createEvent('Blitar'),
        ];
    }

    private function createEvent(string $name): LakmudEvent
    {
        return LakmudEvent::create([
            'name' => $name,
            'organization' => 'PC IPNU Kabupaten Malang',
            'venue' => 'Aula PCNU',
            'start_date' => '2026-01-05',
            'end_date' => '2026-01-06',
        ]);
    }

    private function makeRunOnlyEvent(string $name): LakmudEvent
    {
        $event = $this->createEvent($name);
        $this->insertRun($event, 0);

        return $event;
    }

    private function addRun(LakmudEvent $event, bool $reverseTemplate = false): int
    {
        $registrations = DB::table('event_participants')
            ->where('lakmud_event_id', $event->id)
            ->orderBy('sequence_number')
            ->get();
        $runId = $this->insertRun($event, $registrations->count());

        foreach ($registrations as $index => $registration) {
            $sequence = $index + 1;
            $criteria = $reverseTemplate
                ? [0, 80 + $sequence, 85 + $sequence, 90 + $sequence, 95 + $sequence, 100 + $sequence]
                : [0, 100 - $sequence, 95 - $sequence, 90 - $sequence, 85 - $sequence, 80 - $sequence];

            $this->insertResult(
                $runId,
                (int) $registration->id,
                $criteria,
                1.0 - ($sequence * 0.05),
                $sequence,
                [0.1, 0.2, 0.3, 0.4, 0.5, 0.6],
                [0.01, 0.02, 0.03, 0.04, 0.05, 0.06],
            );
        }

        return $runId;
    }

    private function insertRun(LakmudEvent $event, int $alternativeCount): int
    {
        return DB::table('moora_runs')->insertGetId([
            'lakmud_event_id' => $event->id,
            'status' => 'valid',
            'formula_version' => 'moora-v1',
            'weights' => json_encode([0.1, 0.1, 0.2, 0.15, 0.2, 0.25]),
            'divisors' => json_encode([1, 1, 1, 1, 1, 1]),
            'alternative_count' => $alternativeCount,
            'calculated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<int, int|float>  $criteria
     * @param  array<int, float>  $normalized
     * @param  array<int, float>  $weighted
     */
    private function insertResult(int $runId, int $eventParticipantId, array $criteria, float $yi, int $rank, array $normalized, array $weighted): void
    {
        DB::table('moora_results')->insert([
            'moora_run_id' => $runId,
            'event_participant_id' => $eventParticipantId,
            'criteria' => json_encode($criteria),
            'normalized' => json_encode($normalized),
            'weighted' => json_encode($weighted),
            'material_scores' => json_encode([]),
            'yi' => $yi,
            'benefit_total' => $yi,
            'cost_total' => 0,
            'rank' => $rank,
            'certificate_score' => 90,
            'certificate_predicate' => 'A',
            'certificate_status' => 'LULUS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function addMaterialsAndInputs(LakmudEvent $event, int $eventParticipantId): void
    {
        $now = now();

        for ($sequence = 1; $sequence <= 15; $sequence++) {
            $materialId = DB::table('event_materials')->insertGetId([
                'lakmud_event_id' => $event->id,
                'sequence' => $sequence,
                'name' => 'Materi '.$sequence,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('attendance_records')->insert([
                'event_participant_id' => $eventParticipantId,
                'event_material_id' => $materialId,
                'status' => 'present',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach (['pretest' => 15, 'posttest' => 17] as $type => $score) {
                DB::table('assessment_scores')->insert([
                    'event_participant_id' => $eventParticipantId,
                    'event_material_id' => $materialId,
                    'assessment_type' => $type,
                    'score' => $score,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('moora_aspect_scores')->insert([
                'event_participant_id' => $eventParticipantId,
                'event_material_id' => $materialId,
                'activity' => 12,
                'ethics' => 13,
                'understanding' => 14,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function makeEvent(string $name, int $participants, bool $withSnapshot = false, bool $swapMiddle = false): LakmudEvent
    {
        $event = $this->createEvent($name);
        $runId = $this->insertRun($event, $participants);

        for ($sequence = 1; $sequence <= $participants; $sequence++) {
            $participantId = DB::table('participants')->insertGetId([
                'full_name' => 'PESERTA '.$sequence,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $eventParticipantId = DB::table('event_participants')->insertGetId([
                'lakmud_event_id' => $event->id,
                'sequence_number' => $sequence,
                'participant_id' => $participantId,
                'status' => 'registered',
                'registered_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $criteria = [0, 100 - $sequence, 95 - $sequence, 90 - $sequence, 85 - $sequence, 80 - $sequence];
            $yi = 1.0 - ($sequence * 0.05);
            $rank = $sequence;

            if ($swapMiddle && $sequence === 3) {
                $yi = 1.0 - (4 * 0.05);
                $rank = 4;
            } elseif ($swapMiddle && $sequence === 4) {
                $yi = 1.0 - (3 * 0.05);
                $rank = 3;
            }
            $normalized = [0.1, 0.2, 0.3, 0.4, 0.5, 0.6];
            $weighted = [0.01, 0.02, 0.03, 0.04, 0.05, 0.06];

            $this->insertResult($runId, $eventParticipantId, $criteria, $yi, $rank, $normalized, $weighted);

            if ($withSnapshot) {
                DB::table('moora_excel_snapshots')->insert([
                    'lakmud_event_id' => $event->id,
                    'event_participant_id' => $eventParticipantId,
                    'criteria' => json_encode($criteria),
                    'normalized' => json_encode($normalized),
                    'weighted' => json_encode($weighted),
                    'yi' => $yi,
                    'rank' => $rank,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return $event;
    }
}
