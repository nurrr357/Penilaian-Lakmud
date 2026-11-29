<?php

namespace Tests\Unit\Services\Wilayah;

use App\Services\Wilayah\WilayahMooraWorkbook;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\WilayahWorkbookFactory;

class WilayahMooraWorkbookTest extends TestCase
{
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

    public function test_reads_participants_materials_inputs_and_excel_snapshot(): void
    {
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2);

        $data = (new WilayahMooraWorkbook($path))->read();

        $this->assertSame('Ampelgading', $data['event_name']);
        $this->assertSame('DATABASE_LAKMUD_Ampelgading.xlsx', $data['source_file']);
        $this->assertCount(2, $data['participants']);
        $this->assertSame([1, 2], array_column($data['participants'], 'no'));
        $this->assertCount(15, $data['materials']);
        $this->assertCount(15, $data['inputs'][1]);
        $this->assertSame(30, array_sum(array_map('count', $data['inputs'])));
        $this->assertSame([0.1, 0.1, 0.2, 0.15, 0.2, 0.25], $data['weights']);
        $this->assertCount(6, $data['excel'][1]['criteria']);
        $this->assertSame(1, $data['excel'][1]['rank']);
        $this->assertCount(6, $data['divisors']);

        $pretestTotal = array_sum(array_column($data['inputs'][1], 'pretest'));
        $attendanceTotal = array_sum(array_column($data['inputs'][1], 'attendance'));
        $this->assertSame((float) $pretestTotal, $data['excel'][1]['criteria'][1]);
        $this->assertSame((float) $attendanceTotal, $data['excel'][1]['criteria'][0]);
        $this->assertEqualsWithDelta(
            array_sum(array_slice($data['excel'][1]['weighted'], 1)) - $data['excel'][1]['weighted'][0],
            $data['excel'][1]['yi'],
            1e-12
        );
    }

    public function test_keeps_duplicate_names_as_separate_participants(): void
    {
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Poncokusumo.xlsx', 2, [
            'names' => ['CICI DUWI RATNASARI', 'CICI DUWI RATNASARI'],
            'nos' => [127, 128],
        ]);

        $data = (new WilayahMooraWorkbook($path))->read();

        $this->assertCount(2, $data['participants']);
        $this->assertSame(['CICI DUWI RATNASARI', 'CICI DUWI RATNASARI'], array_column($data['participants'], 'name'));
        $this->assertSame([127, 128], array_column($data['participants'], 'no'));
        $this->assertArrayHasKey(127, $data['inputs']);
        $this->assertArrayHasKey(128, $data['inputs']);
        $this->assertCount(15, $data['inputs'][127]);
        $this->assertCount(15, $data['inputs'][128]);
        $this->assertNotSame($data['inputs'][127], $data['inputs'][128]);

        foreach ([127, 128] as $no) {
            $this->assertSame($this->inputTotals($data['inputs'][$no]), $data['excel'][$no]['criteria']);

            $yi = array_sum(array_slice($data['excel'][$no]['weighted'], 1)) - $data['excel'][$no]['weighted'][0];
            $this->assertEqualsWithDelta($yi, $data['excel'][$no]['yi'], 1e-12);
        }

        $this->assertNotSame($data['excel'][127]['criteria'], $data['excel'][128]['criteria']);
        $this->assertNotSame($data['excel'][127]['yi'], $data['excel'][128]['yi']);

        $ranks = [$data['excel'][127]['rank'], $data['excel'][128]['rank']];
        sort($ranks);
        $this->assertSame([1, 2], $ranks);
    }

    public function test_reads_sixty_six_participants(): void
    {
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Tajinan.xlsx', 66);

        $data = (new WilayahMooraWorkbook($path))->read();

        $this->assertCount(66, $data['participants']);
        $this->assertCount(66, $data['excel']);
        $this->assertSame(990, array_sum(array_map('count', $data['inputs'])));

        foreach ($data['inputs'] as $materials) {
            $this->assertCount(15, $materials);
        }

        $ranks = array_column($data['excel'], 'rank');
        sort($ranks);
        $this->assertSame(range(1, 66), $ranks);
    }

    public function test_derives_event_name_from_file_name(): void
    {
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Sumbermanjing_Wetan.xlsx', 2);

        $data = (new WilayahMooraWorkbook($path))->read();

        $this->assertSame('Sumbermanjing Wetan', $data['event_name']);
        $this->assertSame('DATABASE_LAKMUD_Sumbermanjing_Wetan.xlsx', $data['source_file']);
    }

    public function test_preserves_participant_names_exactly(): void
    {
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, [
            'names' => ['fira ramadhani', "FAIZATUL MAS'ULA"],
        ]);

        $data = (new WilayahMooraWorkbook($path))->read();

        $this->assertSame(['fira ramadhani', "FAIZATUL MAS'ULA"], array_column($data['participants'], 'name'));
    }

    public function test_reads_formula_values_when_workbook_has_no_cached_results(): void
    {
        $cachedPath = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 3);
        $uncachedPath = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 3, [
            'pre_calculate' => false,
        ]);

        $cached = (new WilayahMooraWorkbook($cachedPath))->read();
        $uncached = (new WilayahMooraWorkbook($uncachedPath))->read();

        $this->assertSame($cached['participants'], $uncached['participants']);
        $this->assertSame($cached['inputs'], $uncached['inputs']);

        foreach ($cached['divisors'] as $index => $divisor) {
            $this->assertEqualsWithDelta($divisor, $uncached['divisors'][$index], 1e-12);
        }

        $this->assertSame(array_keys($cached['excel']), array_keys($uncached['excel']));

        foreach ($cached['excel'] as $no => $snapshot) {
            $this->assertSame($snapshot['rank'], $uncached['excel'][$no]['rank']);
            $this->assertEqualsWithDelta($snapshot['yi'], $uncached['excel'][$no]['yi'], 1e-12);

            foreach (['criteria', 'normalized', 'weighted'] as $key) {
                foreach ($snapshot[$key] as $index => $value) {
                    $this->assertEqualsWithDelta($value, $uncached['excel'][$no][$key][$index], 1e-12);
                }
            }
        }

        $cachedSpreadsheet = IOFactory::load($cachedPath);
        $uncachedSpreadsheet = IOFactory::load($uncachedPath);

        try {
            $cachedCell = $cachedSpreadsheet->getSheetByName('PERHITUNGAN MOORA')->getCell('C6');
            $uncachedCell = $uncachedSpreadsheet->getSheetByName('PERHITUNGAN MOORA')->getCell('C6');

            $this->assertNotNull($cachedCell->getOldCalculatedValue());
            $this->assertNull($uncachedCell->getOldCalculatedValue());
        } finally {
            $cachedSpreadsheet->disconnectWorksheets();
            $uncachedSpreadsheet->disconnectWorksheets();
        }
    }

    public function test_rejects_duplicate_participant_numbers(): void
    {
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, [
            'duplicate_no' => true,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('muncul lebih dari sekali');

        (new WilayahMooraWorkbook($path))->read();
    }

    public function test_rejects_participant_without_fifteen_material_rows(): void
    {
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, [
            'missing_material' => ['no' => 2, 'material' => 15],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Peserta 2 harus punya 15 baris materi.');

        (new WilayahMooraWorkbook($path))->read();
    }

    public function test_rejects_attendance_other_than_zero_or_one(): void
    {
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, [
            'attendance' => ['no' => 2, 'material' => 1, 'value' => 0.5],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('harus 0 atau 1');

        (new WilayahMooraWorkbook($path))->read();
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidScores(): array
    {
        return [
            'di bawah 10' => [9],
            'di atas 20' => [21],
        ];
    }

    #[DataProvider('invalidScores')]
    public function test_rejects_scores_outside_ten_to_twenty(int $score): void
    {
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, [
            'score' => ['no' => 2, 'material' => 1, 'criterion' => 'pretest', 'value' => $score],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('harus di antara 10 dan 20');

        (new WilayahMooraWorkbook($path))->read();
    }

    public function test_rejects_matrix_name_that_differs_from_participant(): void
    {
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, [
            'matrix_name' => ['no' => 2, 'name' => 'NAMA MATRIKS LAIN'],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('tidak sama dengan peserta 2');

        (new WilayahMooraWorkbook($path))->read();
    }

    /**
     * @return array<string, array{list<int>}>
     */
    public static function invalidRanks(): array
    {
        return [
            'duplikat' => [[1, 1]],
            'berlubang' => [[1, 3]],
        ];
    }

    /**
     * @param  list<int>  $ranks
     */
    #[DataProvider('invalidRanks')]
    public function test_rejects_ranks_that_are_not_unique_and_complete(array $ranks): void
    {
        $path = $this->makeWorkbook('DATABASE_LAKMUD_Ampelgading.xlsx', 2, [
            'ranks' => $ranks,
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('harus unik dan berurutan 1 sampai 2.');

        (new WilayahMooraWorkbook($path))->read();
    }

    /**
     * @param  array<int, array{attendance: int, pretest: float, activity: float, ethics: float, understanding: float, posttest: float}>  $inputs
     * @return list<float>
     */
    private function inputTotals(array $inputs): array
    {
        $totals = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0];

        foreach ($inputs as $values) {
            $totals[0] += $values['attendance'];
            $totals[1] += $values['pretest'];
            $totals[2] += $values['activity'];
            $totals[3] += $values['ethics'];
            $totals[4] += $values['understanding'];
            $totals[5] += $values['posttest'];
        }

        return $totals;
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
