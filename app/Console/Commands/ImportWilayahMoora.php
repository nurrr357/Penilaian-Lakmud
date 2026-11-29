<?php

namespace App\Console\Commands;

use App\Models\LakmudEvent;
use App\Services\Wilayah\WilayahMooraImporter;
use App\Services\Wilayah\WilayahMooraWorkbook;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('lakmud:import-wilayah {--path=} {--template-event=Lakmud} {--only=} {--dry-run}')]
#[Description('Impor workbook MOORA per kecamatan menjadi event Lakmud.')]
class ImportWilayahMoora extends Command
{
    public function handle(WilayahMooraImporter $importer): int
    {
        $path = $this->option('path') ?: base_path('DATABASE_LAKMUD_PER_KECAMATAN_MOORA');

        if (! is_dir($path)) {
            $this->error('Folder workbook tidak ditemukan: '.$path.'.');

            return self::FAILURE;
        }

        $templateName = (string) $this->option('template-event');
        $template = LakmudEvent::query()->where('name', $templateName)->first();

        if (! $template) {
            $this->error('Event template tidak ditemukan: '.$templateName.'.');

            return self::FAILURE;
        }

        $files = $this->workbooks($path, (string) $this->option('only'));

        if ($files === []) {
            $this->warn('Tidak ada workbook yang cocok di '.$path.'.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $succeeded = 0;
        $failed = 0;
        $participants = 0;
        $materials = 0;

        foreach ($files as $file) {
            try {
                if ($dryRun) {
                    $data = (new WilayahMooraWorkbook($file))->read();
                    $participants += count($data['participants']);
                    $materials += count($data['materials']);
                    $this->line(sprintf(
                        '%s: %d peserta, %d materi (dry-run)',
                        $this->eventName($file),
                        count($data['participants']),
                        count($data['materials'])
                    ));
                } else {
                    $result = $importer->import($file, $template);
                    $participants += $result['participants'];
                    $materials += $result['materials'];
                    $this->line(sprintf(
                        '%s: %d peserta, %d materi, %d hasil, %d selisih kriteria, %d selisih peringkat',
                        $this->eventName($file),
                        $result['participants'],
                        $result['materials'],
                        $result['results'],
                        $result['comparison']['criteria_mismatches'],
                        $result['comparison']['rank_mismatches']
                    ));
                }

                $succeeded++;
            } catch (Throwable $exception) {
                $failed++;
                $this->error(basename($file).': gagal - '.$exception->getMessage());
            }
        }

        $this->line(sprintf(
            '%s: %d berhasil, %d gagal, %d peserta, %d materi.',
            $dryRun ? 'Selesai (dry-run)' : 'Selesai',
            $succeeded,
            $failed,
            $participants,
            $materials
        ));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Workbook lock dan ringkasan tidak boleh masuk sebagai event wilayah.
     *
     * @return list<string>
     */
    private function workbooks(string $path, string $only): array
    {
        $files = glob($path.DIRECTORY_SEPARATOR.'DATABASE_LAKMUD_*.xlsx') ?: [];
        $workbooks = [];

        foreach ($files as $file) {
            $name = basename($file);

            if (str_starts_with($name, '~$') || strcasecmp($name, 'RINGKASAN_SEMUA_KECAMATAN.xlsx') === 0) {
                continue;
            }

            if ($only !== '' && ! $this->matchesOnly($file, $only)) {
                continue;
            }

            $workbooks[] = $file;
        }

        sort($workbooks);

        return $workbooks;
    }

    /**
     * Nama event diturunkan dari nama file dengan aturan yang sama seperti parser.
     */
    private function matchesOnly(string $file, string $only): bool
    {
        return strcasecmp($only, basename($file)) === 0 || strcasecmp($only, $this->eventName($file)) === 0;
    }

    private function eventName(string $file): string
    {
        $name = (string) preg_replace('/^DATABASE_LAKMUD_/i', '', basename($file));
        $name = (string) preg_replace('/\.xlsx$/i', '', $name);

        return str_replace('_', ' ', $name);
    }
}
