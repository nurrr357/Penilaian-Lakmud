<?php

namespace Tests\Support;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Membuat workbook MOORA kecil yang meniru susunan file sumber per kecamatan,
 * lengkap dengan sel formula, supaya parser diuji pada bentuk file sebenarnya.
 */
final class WilayahWorkbookFactory
{
    /** @var array<int, string> */
    public const MATERIALS = [
        1 => 'Ahlussunnah Wal Jama’ah II',
        2 => 'Ke-NU-an II',
        3 => 'Ke-IPNU-an II',
        4 => 'Keindonesiaan II',
        5 => 'Kepemimpinan II',
        6 => 'Manajemen Organisasi',
        7 => 'Komunikasi dan Kerjasama',
        8 => 'Manajemen Konflik',
        9 => 'Scientific Problem Solving (SPS)',
        10 => 'Networking dan Lobbying',
        11 => 'Teknik Diskusi dan Persidangan',
        12 => 'Study Gender II',
        13 => 'Studi Problematika Pendidikan',
        14 => 'Analisis Media',
        15 => 'Teknik Proposal dan Fundraising',
    ];

    /** @var list<float> */
    private const WEIGHTS = [0.1, 0.1, 0.2, 0.15, 0.2, 0.25];

    /** @var list<string> */
    private const CRITERIA = [
        'C1 Tidak Hadir (Cost)',
        'C2 Pretest',
        'C3 Keaktifan',
        'C4 Etika',
        'C5 Pemahaman',
        'C6 Post Test',
    ];

    /**
     * @param  array{
     *     names?: list<string>,
     *     nos?: list<int>,
     *     pre_calculate?: bool,
     *     duplicate_no?: bool,
     *     missing_material?: array{no: int, material: int},
     *     attendance?: array{no: int, material: int, value: int|float},
     *     score?: array{no: int, material: int, criterion: 'pretest'|'activity'|'ethics'|'understanding'|'posttest', value: int|float},
     *     matrix_name?: array{no: int, name: string},
     *     ranks?: list<int>,
     *     weights?: list<float>,
     *     unique_totals?: bool
     * }  $options
     */
    public static function make(string $path, int $participants, array $options = []): string
    {
        $names = $options['names'] ?? self::defaultNames($participants);
        $nos = $options['nos'] ?? range(1, $participants);
        $weights = $options['weights'] ?? self::WEIGHTS;
        $uniqueTotals = (bool) ($options['unique_totals'] ?? false);

        if (count($names) !== $participants || count($nos) !== $participants) {
            throw new InvalidArgumentException('Jumlah nama dan nomor peserta harus sama dengan jumlah peserta.');
        }

        if (isset($options['ranks']) && count($options['ranks']) !== $participants) {
            throw new InvalidArgumentException('Jumlah rank harus sama dengan jumlah peserta.');
        }

        if (count($weights) !== 6) {
            throw new InvalidArgumentException('Jumlah bobot harus enam.');
        }

        $rows = [];
        for ($index = 1; $index <= $participants; $index++) {
            $rows[] = self::participantRows($index, $nos[$index - 1], $names[$index - 1], $uniqueTotals);
        }

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle('REKAP 5 ASPEK');
        self::writeRekap($spreadsheet->getActiveSheet(), $rows);
        self::writeNilai($spreadsheet->createSheet()->setTitle('NILAI 15 MATERI'), $rows, $options);
        self::writePeserta($spreadsheet->createSheet()->setTitle('DATABASE PESERTA'), $rows, $options);
        self::writeMoora($spreadsheet->createSheet()->setTitle('PERHITUNGAN MOORA'), $rows, $options, $weights);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas($options['pre_calculate'] ?? true);
        $writer->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }

    /**
     * @return list<string>
     */
    private static function defaultNames(int $participants): array
    {
        return array_map(fn (int $index) => 'PESERTA '.$index, range(1, $participants));
    }

    /**
     * Nilai ditentukan oleh nomor urut peserta dan nomor materi, bukan acak,
     * supaya dua peserta bernama sama tetap punya nilai baris masing-masing.
     *
     * @return array{no: int, name: string, materials: array<int, array{attendance: int, pretest: int, activity: int, ethics: int, understanding: int, posttest: int}>}
     */
    private static function participantRows(int $index, int $no, string $name, bool $uniqueTotals): array
    {
        $materials = [];
        foreach (array_keys(self::MATERIALS) as $material) {
            if ($index === 1) {
                // Peserta pertama selalu peringkat 1 supaya urutan peringkat pada file uji pasti.
                $materials[$material] = ['attendance' => 0, 'pretest' => 20, 'activity' => 20, 'ethics' => 20, 'understanding' => 20, 'posttest' => 20];

                continue;
            }

            $pretest = 10 + (($index * 3 + $material * 5) % ($uniqueTotals ? 10 : 11));
            if ($uniqueTotals) {
                $pretest += $index * 0.01;
            }

            $materials[$material] = [
                'attendance' => ($index + $material) % 4 === 0 ? 1 : 0,
                'pretest' => $pretest,
                'activity' => 10 + (($index * 7 + $material * 2) % 11),
                'ethics' => 10 + (($index * 5 + $material * 7) % 11),
                'understanding' => 10 + (($index * 11 + $material * 3) % 11),
                'posttest' => 10 + (($index * 2 + $material * 7) % 11),
            ];
        }

        return ['no' => $no, 'name' => $name, 'materials' => $materials];
    }

    /**
     * @param  list<array{no: int, name: string, materials: array<int, array{attendance: int, pretest: int, activity: int, ethics: int, understanding: int, posttest: int}>}>  $rows
     */
    private static function writeRekap(Worksheet $sheet, array $rows): void
    {
        self::writeRow($sheet, 1, ['No', 'Nama', 'C2 Pretest', 'C3 Keaktifan', 'C4 Etika', 'C5 Pemahaman', 'C6 Post-test', null, null, null, null, null, 'Ketidakhadiran']);

        foreach ($rows as $offset => $row) {
            $totals = self::totals($row['materials']);
            self::writeRow($sheet, $offset + 2, [
                $offset + 1,
                $row['name'],
                ...array_values(array_slice($totals, 1)),
                null,
                null,
                null,
                null,
                null,
                $totals[0],
            ]);
        }
    }

    /**
     * @param  list<array{no: int, name: string, materials: array<int, array{attendance: int, pretest: int, activity: int, ethics: int, understanding: int, posttest: int}>}>  $rows
     * @param  array<string, mixed>  $options
     */
    private static function writeNilai(Worksheet $sheet, array $rows, array $options = []): void
    {
        self::writeRow($sheet, 1, [
            'No Peserta',
            'Nama',
            'No. Materi',
            'Materi',
            'C2 Pretest',
            'C3 Keaktifan',
            'C4 Etika',
            'C5 Pemahaman',
            'C6 Post-test',
            'Ketidakhadiran (0=Hadir, 1=Tidak Hadir)',
        ]);

        $line = 2;
        foreach ($rows as $row) {
            foreach ($row['materials'] as $material => $values) {
                if (($options['missing_material']['no'] ?? null) === $row['no']
                    && ($options['missing_material']['material'] ?? null) === $material) {
                    $line++;

                    continue;
                }

                if (($options['attendance']['no'] ?? null) === $row['no']
                    && ($options['attendance']['material'] ?? null) === $material) {
                    $values['attendance'] = $options['attendance']['value'];
                }

                if (($options['score']['no'] ?? null) === $row['no']
                    && ($options['score']['material'] ?? null) === $material) {
                    $values[$options['score']['criterion']] = $options['score']['value'];
                }

                self::writeRow($sheet, $line, [
                    $row['no'],
                    $row['name'],
                    $material,
                    self::MATERIALS[$material],
                    $values['pretest'],
                    $values['activity'],
                    $values['ethics'],
                    $values['understanding'],
                    $values['posttest'],
                    $values['attendance'],
                ]);
                $line++;
            }
        }
    }

    /**
     * @param  list<array{no: int, name: string, materials: array<int, array{attendance: int, pretest: int, activity: int, ethics: int, understanding: int, posttest: int}>}>  $rows
     * @param  array<string, mixed>  $options
     */
    private static function writePeserta(Worksheet $sheet, array $rows, array $options = []): void
    {
        self::writeRow($sheet, 1, ['No', 'Program', 'No. Sertifikat', 'Nama', 'TTL']);

        foreach ($rows as $offset => $row) {
            $no = ($options['duplicate_no'] ?? false) ? $rows[0]['no'] : $row['no'];
            self::writeRow($sheet, $offset + 2, [$no, 'LAKMUD', '-', $row['name'], 'MALANG, 01 01 2005']);
        }
    }

    /**
     * @param  list<array{no: int, name: string, materials: array<int, array{attendance: int, pretest: int, activity: int, ethics: int, understanding: int, posttest: int}>}>  $rows
     * @param  array<string, mixed>  $options
     * @param  list<float>  $weights
     */
    private static function writeMoora(Worksheet $sheet, array $rows, array $options, array $weights): void
    {
        $count = count($rows);
        $totals = array_map(fn (array $row) => self::totals($row['materials']), $rows);
        $divisors = [];
        for ($criterion = 0; $criterion < 6; $criterion++) {
            $divisors[$criterion] = sqrt(array_sum(array_map(fn (array $totals) => $totals[$criterion] ** 2, $totals)));
        }

        $sheet->setCellValue('A1', 'PERHITUNGAN MOORA');
        $sheet->setCellValue('A2', 'C1 Ketidakhadiran (Cost); C2–C6 Benefit.');
        $sheet->setCellValue('A4', '1. MATRIKS KEPUTUSAN (X)');
        $sheet->setCellValue('J4', 'BOBOT & JENIS KRITERIA');
        self::writeRow($sheet, 5, ['No', 'Alternatif / Nama', ...self::CRITERIA]);
        $sheet->setCellValue('J5', 'Kode');
        $sheet->setCellValue('K5', 'Kriteria');
        $sheet->setCellValue('L5', 'Bobot (W)');
        $sheet->setCellValue('M5', 'Jenis');

        $matrixFirst = 6;
        foreach ($rows as $offset => $row) {
            $line = $matrixFirst + $offset;
            $rekap = $offset + 2;
            $name = ($options['matrix_name']['no'] ?? null) === $row['no']
                ? $options['matrix_name']['name']
                : $row['name'];
            $sheet->setCellValue('A'.$line, "='REKAP 5 ASPEK'!A".$rekap);
            $sheet->setCellValue('B'.$line, $name);
            $sheet->setCellValue('C'.$line, "='REKAP 5 ASPEK'!M".$rekap);
            foreach (['D' => 'C', 'E' => 'D', 'F' => 'E', 'G' => 'F', 'H' => 'G'] as $target => $source) {
                $sheet->setCellValue($target.$line, "='REKAP 5 ASPEK'!".$source.$rekap);
            }
        }

        $weightNames = ['Kehadiran (Tidak Hadir)', 'Pretest', 'Keaktifan', 'Etika', 'Pemahaman', 'Post Test'];
        foreach ($weights as $index => $weight) {
            $line = $matrixFirst + $index;
            $sheet->setCellValue('J'.$line, 'C'.($index + 1));
            $sheet->setCellValue('K'.$line, $weightNames[$index]);
            $sheet->setCellValue('L'.$line, $weight);
            $sheet->setCellValue('M'.$line, $index === 0 ? 'Cost' : 'Benefit');
        }

        $divisorSection = $matrixFirst + $count + 2;
        $sheet->setCellValue('A'.$divisorSection, '2. PEMBAGI NORMALISASI  √Σx²');
        self::writeRow($sheet, $divisorSection + 1, ['Keterangan', 'Rumus', 'C1', 'C2', 'C3', 'C4', 'C5', 'C6']);
        $divisorLine = $divisorSection + 2;
        self::writeRow($sheet, $divisorLine, ['Pembagi', '√Σx²']);
        foreach (self::CRITERIA as $index => $criterion) {
            $column = Coordinate::stringFromColumnIndex(3 + $index);
            $sheet->setCellValue(
                $column.$divisorLine,
                '=SQRT(SUMSQ('.$column.$matrixFirst.':'.$column.($matrixFirst + $count - 1).'))'
            );
        }

        $normalSection = $divisorLine + 2;
        $sheet->setCellValue('A'.$normalSection, '3. MATRIKS NORMALISASI (X*)');
        self::writeRow($sheet, $normalSection + 1, ['No', 'Alternatif / Nama', ...self::CRITERIA]);
        $normalFirst = $normalSection + 2;
        foreach ($rows as $offset => $row) {
            $line = $normalFirst + $offset;
            $source = $matrixFirst + $offset;
            self::writeRow($sheet, $line, [$row['no'], $row['name']]);
            foreach (self::CRITERIA as $index => $criterion) {
                $column = Coordinate::stringFromColumnIndex(3 + $index);
                $sheet->setCellValue($column.$line, '='.$column.$source.'/'.$column.'$'.$divisorLine);
            }
        }

        $weightedSection = $normalFirst + $count + 1;
        $sheet->setCellValue('A'.$weightedSection, '4. MATRIKS NORMALISASI TERBOBOT (W × X*)');
        self::writeRow($sheet, $weightedSection + 1, ['No', 'Alternatif / Nama', ...self::CRITERIA]);
        $weightedFirst = $weightedSection + 2;
        foreach ($rows as $offset => $row) {
            $line = $weightedFirst + $offset;
            $source = $normalFirst + $offset;
            self::writeRow($sheet, $line, [$row['no'], $row['name']]);
            foreach (self::CRITERIA as $index => $criterion) {
                $column = Coordinate::stringFromColumnIndex(3 + $index);
                $sheet->setCellValue($column.$line, '='.$column.$source.'*$L$'.($matrixFirst + $index));
            }
        }

        $optimizationSection = $weightedFirst + $count + 1;
        $sheet->setCellValue('A'.$optimizationSection, '5. NILAI OPTIMASI Yi DAN RANKING');
        self::writeRow($sheet, $optimizationSection + 1, ['No', 'Alternatif / Nama', 'Skor MOORA Yi', 'Rank', 'Keterangan']);
        $optimizationFirst = $optimizationSection + 2;
        $scores = array_map(fn (array $totals) => self::yi($totals, $divisors, $weights), $totals);
        $ranks = $options['ranks'] ?? self::ranks($scores);
        foreach ($rows as $offset => $row) {
            $line = $optimizationFirst + $offset;
            $source = $weightedFirst + $offset;
            self::writeRow($sheet, $line, [
                $row['no'],
                $row['name'],
                '=SUM(D'.$source.':H'.$source.')-C'.$source,
                $ranks[$offset],
                $ranks[$offset] === 1 ? 'Peringkat tertinggi' : '',
            ]);
        }
    }

    /**
     * @param  list<mixed>  $values
     */
    private static function writeRow(Worksheet $sheet, int $row, array $values): void
    {
        foreach (array_values($values) as $offset => $value) {
            if ($value !== null) {
                $sheet->setCellValue([$offset + 1, $row], $value);
            }
        }
    }

    /**
     * @param  array<int, array{attendance: int, pretest: int, activity: int, ethics: int, understanding: int, posttest: int}>  $materials
     * @return array<int, float>
     */
    private static function totals(array $materials): array
    {
        $totals = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0];
        foreach ($materials as $values) {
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
     * @param  array<int, float>  $totals
     * @param  array<int, float>  $divisors
     * @param  list<float>  $weights
     */
    private static function yi(array $totals, array $divisors, array $weights): float
    {
        $weighted = [];
        foreach ($weights as $index => $weight) {
            $weighted[$index] = $divisors[$index] === 0.0 ? 0.0 : $weight * ($totals[$index] / $divisors[$index]);
        }

        return array_sum(array_slice($weighted, 1)) - $weighted[0];
    }

    /**
     * @param  array<int, float>  $scores
     * @return array<int, int>
     */
    private static function ranks(array $scores): array
    {
        $order = array_keys($scores);
        usort($order, fn (int $left, int $right) => ($scores[$right] <=> $scores[$left]) ?: ($left <=> $right));

        $ranks = [];
        foreach ($order as $position => $index) {
            $ranks[$index] = $position + 1;
        }

        return $ranks;
    }
}
