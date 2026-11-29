<?php

namespace Tests\Unit\Services\Wilayah;

use App\Services\Wilayah\WilayahMooraWorkbook;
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

    /**
     * @param  array{names?: list<string>, nos?: list<int>}  $options
     */
    private function makeWorkbook(string $sourceFile, int $participants, array $options = []): string
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wilayah-'.bin2hex(random_bytes(6));
        mkdir($directory);
        $this->directories[] = $directory;

        return WilayahWorkbookFactory::make($directory.DIRECTORY_SEPARATOR.$sourceFile, $participants, $options);
    }
}
