<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class MooraExportTest extends TestCase
{
    use DatabaseTransactions;

    private function operator(): User
    {
        $this->seed();

        return User::where('email', 'operator@example.test')->firstOrFail();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function eventWithRun(bool $withResults = true): array
    {
        $user = $this->operator();
        $event = DB::table('lakmud_events')->insertGetId([
            'name' => 'TEST Export',
            'organization' => 'IPNU',
            'venue' => 'Aula',
            'start_date' => '2026-10-18',
            'end_date' => '2026-10-19',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $run = DB::table('moora_runs')->insertGetId([
            'lakmud_event_id' => $event,
            'status' => 'valid',
            'formula_version' => 'moora-v1',
            'weights' => json_encode([0.10, 0.10, 0.20, 0.15, 0.20, 0.25]),
            'divisors' => json_encode([1, 2, 3, 4, 5, 6]),
            'alternative_count' => $withResults ? 1 : 0,
            'calculated_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($withResults) {
            $participant = DB::table('participants')->insertGetId([
                'full_name' => 'Peserta Export',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $registration = DB::table('event_participants')->insertGetId([
                'lakmud_event_id' => $event,
                'participant_id' => $participant,
                'sequence_number' => 1,
                'status' => 'registered',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('moora_results')->insert([
                'moora_run_id' => $run,
                'event_participant_id' => $registration,
                'criteria' => json_encode([0, 2, 3, 4, 5, 6]),
                'normalized' => json_encode([0, 1, 1, 1, 1, 1]),
                'weighted' => json_encode([0, 0.1, 0.2, 0.15, 0.2, 0.25]),
                'material_scores' => json_encode([]),
                'yi' => 0.9,
                'benefit_total' => 0.9,
                'cost_total' => 0,
                'rank' => 1,
                'certificate_score' => 85.5,
                'certificate_predicate' => 'B',
                'certificate_status' => 'LULUS',
            ]);
        }

        return [$event, $run];
    }

    public function test_export_requires_authentication_and_results_permission(): void
    {
        $this->get('/hasil/1/export')->assertRedirect('/login');

        $user = User::factory()->create();
        $this->actingAs($user)->get('/hasil/1/export')->assertForbidden();
    }

    public function test_export_returns_xlsx_with_ranking_and_detail_sheets(): void
    {
        [$event] = $this->eventWithRun();

        $response = $this->actingAs($this->operator())->get('/hasil/'.$event.'/export');

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('Perhitungan TEST Export.xlsx', (string) $response->headers->get('content-disposition'));
        $this->assertStringNotContainsString('run-', (string) $response->headers->get('content-disposition'));

        $path = $response->getFile()->getPathname();
        $this->assertFileExists($path);

        $workbook = IOFactory::load($path);
        $this->assertSame(['Hasil Perangkingan', 'Detail Perhitungan'], $workbook->getSheetNames());

        $ranking = $workbook->getSheet(0);
        $this->assertSame(1, $ranking->getCell('A11')->getValue());
        $this->assertSame('Peserta Export', $ranking->getCell('B11')->getValue());
        $this->assertSame('Yi (Nilai Optimasi)', $ranking->getCell('C10')->getValue());
        $this->assertSame("='Detail Perhitungan'!W8", $ranking->getCell('C11')->getValue());
        $this->assertEqualsWithDelta(0.9, $ranking->getCell('C11')->getCalculatedValue(), 1e-12);

        $detail = $workbook->getSheet(1);
        $this->assertSame('Keterangan Rumus', $detail->getCell('A6')->getValue());
        $this->assertStringContainsString('formula Excel', (string) $detail->getCell('B6')->getValue());
        $this->assertEqualsWithDelta(0.1, $detail->getCell('C4')->getValue(), 1e-12);
        $this->assertEqualsWithDelta(0.25, $detail->getCell('H4')->getValue(), 1e-12);
        $this->assertEqualsWithDelta(1, $detail->getCell('C5')->getValue(), 1e-12);
        $this->assertEqualsWithDelta(6, $detail->getCell('H5')->getValue(), 1e-12);
        $this->assertSame('Nilai Awal C1', $detail->getCell('C7')->getValue());
        $this->assertSame('Normalisasi C1', $detail->getCell('I7')->getValue());
        $this->assertSame('Terbobot C1', $detail->getCell('O7')->getValue());
        $this->assertSame('Yi+ (Total Benefit)', $detail->getCell('U7')->getValue());
        $this->assertSame('Yi- (Total Cost)', $detail->getCell('V7')->getValue());
        $this->assertSame('Yi (Nilai Optimasi)', $detail->getCell('W7')->getValue());
        $this->assertSame('Peserta Export', $detail->getCell('B8')->getValue());
        $this->assertSame('=IF(C$5=0,0,C8/C$5)', $detail->getCell('I8')->getValue());
        $this->assertSame('=I8*C$4', $detail->getCell('O8')->getValue());
        $this->assertSame('=N8*H$4', $detail->getCell('T8')->getValue());
        $this->assertSame('=SUM(P8:T8)', $detail->getCell('U8')->getValue());
        $this->assertSame('=O8', $detail->getCell('V8')->getValue());
        $this->assertSame('=U8-V8', $detail->getCell('W8')->getValue());
        $this->assertEqualsWithDelta(0.9, $detail->getCell('W8')->getCalculatedValue(), 1e-12);

        $workbook->disconnectWorksheets();
        @unlink($path);
    }

    public function test_export_button_only_shows_when_run_exists(): void
    {
        [$eventWithRun] = $this->eventWithRun();
        $operator = $this->operator();

        $this->actingAs($operator)
            ->get('/hasil?event_id='.$eventWithRun)
            ->assertOk()
            ->assertSee('Export Excel')
            ->assertSee('href="/hasil/'.$eventWithRun.'/export"', false);

        $eventWithoutRun = DB::table('lakmud_events')->insertGetId([
            'name' => 'TEST tombol tanpa run',
            'organization' => 'IPNU',
            'venue' => 'Aula',
            'start_date' => '2026-10-18',
            'end_date' => '2026-10-19',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($operator)
            ->get('/perhitungan?event_id='.$eventWithoutRun)
            ->assertOk()
            ->assertDontSee('Export Excel');
    }

    public function test_export_without_run_redirects_with_message(): void
    {
        $event = DB::table('lakmud_events')->insertGetId([
            'name' => 'TEST tanpa run',
            'organization' => 'IPNU',
            'venue' => 'Aula',
            'start_date' => '2026-10-18',
            'end_date' => '2026-10-19',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->operator())
            ->get('/hasil/'.$event.'/export')
            ->assertRedirect('/hasil?event_id='.$event)
            ->assertSessionHasErrors('panel');
    }
}
