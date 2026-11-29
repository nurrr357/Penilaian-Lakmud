<?php

namespace Tests\Feature;

use App\Models\LakmudEvent;
use App\Services\Wilayah\WilayahMooraImporter;
use App\Services\Wilayah\WilayahMooraWorkbook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\Support\WilayahWorkbookFactory;
use Tests\TestCase;

class ImportWilayahMooraCommandTest extends TestCase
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

    public function test_imports_every_workbook_and_skips_summary_and_lock_file(): void
    {
        $template = $this->template();
        $directory = $this->directory();
        WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_Ampelgading.xlsx', 2);
        WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_Poncokusumo.xlsx', 3);
        WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.'RINGKASAN_SEMUA_KECAMATAN.xlsx', 1);
        WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.'~$DATABASE_LAKMUD_Ampelgading.xlsx', 1);

        $this->artisan('lakmud:import-wilayah', [
            '--path' => $directory,
            '--template-event' => 'Lakmud',
        ])
            ->expectsOutputToContain('Ampelgading: 2 peserta')
            ->expectsOutputToContain('Poncokusumo: 3 peserta')
            ->expectsOutputToContain('Selesai: 2 berhasil, 0 gagal')
            ->assertSuccessful();

        $this->assertSame(2, DB::table('lakmud_events')->whereNotNull('source_file')->count());
        $this->assertSame(5, DB::table('participants')->count());
        $this->assertSame('Lakmud', DB::table('lakmud_events')->where('id', $template->id)->value('name'));
        $this->assertNull(DB::table('lakmud_events')->where('id', $template->id)->value('source_file'));
        $this->assertSame(0, DB::table('lakmud_events')->where('name', 'RINGKASAN_SEMUA_KECAMATAN')->count());
        $this->assertDatabaseHas('lakmud_events', [
            'name' => 'Ampelgading',
            'source_file' => 'DATABASE_LAKMUD_Ampelgading.xlsx',
        ]);
        $this->assertDatabaseHas('lakmud_events', [
            'name' => 'Poncokusumo',
            'source_file' => 'DATABASE_LAKMUD_Poncokusumo.xlsx',
        ]);
    }

    public function test_only_accepts_event_name_or_file_name(): void
    {
        $this->template();
        $directory = $this->directory();
        WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_Ampelgading.xlsx', 2);
        WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_Poncokusumo.xlsx', 3);

        $this->artisan('lakmud:import-wilayah', [
            '--path' => $directory,
            '--only' => 'Ampelgading',
        ])->assertSuccessful();

        $this->assertSame(
            ['Ampelgading'],
            DB::table('lakmud_events')->whereNotNull('source_file')->pluck('name')->all()
        );

        $this->artisan('lakmud:import-wilayah', [
            '--path' => $directory,
            '--only' => 'DATABASE_LAKMUD_Poncokusumo.xlsx',
        ])->assertSuccessful();

        $this->assertSame(
            ['Ampelgading', 'Poncokusumo'],
            DB::table('lakmud_events')->whereNotNull('source_file')->orderBy('name')->pluck('name')->all()
        );
    }

    public function test_only_that_matches_nothing_exits_failure(): void
    {
        $this->template();
        $directory = $this->directory();
        WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_Ampelgading.xlsx', 2);

        $this->artisan('lakmud:import-wilayah', [
            '--path' => $directory,
            '--only' => 'Tidak Ada',
        ])
            ->expectsOutputToContain('Tidak ada workbook yang cocok dengan --only=Tidak Ada.')
            ->assertFailed();

        $this->assertSame(0, DB::table('lakmud_events')->whereNotNull('source_file')->count());
    }

    public function test_import_fails_and_rolls_back_when_excel_rank_differs(): void
    {
        $this->template();
        $directory = $this->directory();
        WilayahWorkbookFactory::make(
            $directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_Ampelgading.xlsx',
            2,
            ['ranks' => [2, 1]]
        );

        $this->artisan('lakmud:import-wilayah', [
            '--path' => $directory,
        ])
            ->expectsOutputToContain('berbeda dari Excel')
            ->expectsOutputToContain('Selesai: 0 berhasil, 1 gagal')
            ->assertFailed();

        $this->assertSame(0, DB::table('lakmud_events')->whereNotNull('source_file')->count());
        $this->assertSame(0, DB::table('moora_runs')->count());
        $this->assertSame(0, DB::table('event_materials')->count());
    }

    public function test_import_fails_when_comparison_is_not_available(): void
    {
        $this->template();
        $directory = $this->directory();
        WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_Ampelgading.xlsx', 2);

        $this->mock(WilayahMooraImporter::class, function (MockInterface $mock): void {
            $mock->shouldReceive('import')->once()->andReturn([
                'event_id' => 1,
                'participants' => 2,
                'materials' => 15,
                'results' => 2,
                'comparison' => null,
            ]);
        });

        $this->artisan('lakmud:import-wilayah', [
            '--path' => $directory,
        ])
            ->expectsOutputToContain('Validasi Excel dan web tidak tersedia')
            ->expectsOutputToContain('Selesai: 0 berhasil, 1 gagal')
            ->assertFailed();
    }

    public function test_event_name_follows_parser_naming_rule(): void
    {
        $this->template();
        $directory = $this->directory();
        $workbook = WilayahWorkbookFactory::make(
            $directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_Sumbermanjing_Wetan.xlsx',
            2
        );

        $this->assertSame('Sumbermanjing Wetan', WilayahMooraWorkbook::eventNameFor($workbook));

        $this->artisan('lakmud:import-wilayah', [
            '--path' => $directory,
            '--only' => 'Sumbermanjing Wetan',
        ])
            ->expectsOutputToContain('Sumbermanjing Wetan: 2 peserta')
            ->assertSuccessful();

        $this->assertDatabaseHas('lakmud_events', [
            'name' => 'Sumbermanjing Wetan',
            'source_file' => 'DATABASE_LAKMUD_Sumbermanjing_Wetan.xlsx',
        ]);
    }

    public function test_dry_run_reports_counts_without_writing(): void
    {
        $this->template();
        $directory = $this->directory();
        WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_Ampelgading.xlsx', 2);

        $eventsBefore = DB::table('lakmud_events')->count();
        $participantsBefore = DB::table('participants')->count();

        $this->artisan('lakmud:import-wilayah', [
            '--path' => $directory,
            '--dry-run' => true,
        ])
            ->expectsOutputToContain('Ampelgading: 2 peserta, 15 materi (dry-run)')
            ->expectsOutputToContain('Selesai (dry-run): 1 berhasil, 0 gagal')
            ->assertSuccessful();

        $this->assertSame($eventsBefore, DB::table('lakmud_events')->count());
        $this->assertSame($participantsBefore, DB::table('participants')->count());
        $this->assertSame(0, DB::table('moora_runs')->count());
        $this->assertSame(0, DB::table('event_materials')->count());
    }

    public function test_fails_when_path_does_not_exist(): void
    {
        $this->artisan('lakmud:import-wilayah', [
            '--path' => sys_get_temp_dir().DIRECTORY_SEPARATOR.'wilayah-missing-'.bin2hex(random_bytes(6)),
        ])
            ->expectsOutputToContain('Folder workbook tidak ditemukan')
            ->assertFailed();
    }

    public function test_fails_when_template_event_does_not_exist(): void
    {
        $directory = $this->directory();
        WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_Ampelgading.xlsx', 2);

        $this->artisan('lakmud:import-wilayah', [
            '--path' => $directory,
            '--template-event' => 'Lakmud',
        ])
            ->expectsOutputToContain('Event template tidak ditemukan')
            ->assertFailed();

        $this->assertSame(0, DB::table('lakmud_events')->count());
    }

    public function test_continues_after_broken_workbook_and_exits_failure(): void
    {
        $this->template();
        $directory = $this->directory();
        WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_Ampelgading.xlsx', 2);
        file_put_contents($directory.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_A_Rusak.xlsx', 'bukan workbook');

        $this->artisan('lakmud:import-wilayah', [
            '--path' => $directory,
        ])
            ->expectsOutputToContain('DATABASE_LAKMUD_A_Rusak.xlsx: gagal')
            ->expectsOutputToContain('Ampelgading: 2 peserta')
            ->expectsOutputToContain('Selesai: 1 berhasil, 1 gagal')
            ->assertFailed();

        $this->assertDatabaseHas('lakmud_events', [
            'name' => 'Ampelgading',
            'source_file' => 'DATABASE_LAKMUD_Ampelgading.xlsx',
        ]);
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

    private function directory(): string
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wilayah-command-'.bin2hex(random_bytes(6));
        mkdir($directory);
        $this->directories[] = $directory;

        return $directory;
    }
}
