<?php

namespace App\Services\Wilayah;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Membaca satu workbook MOORA per kecamatan menjadi array siap impor.
 *
 * Posisi blok pada sheet PERHITUNGAN MOORA bergeser mengikuti jumlah peserta,
 * jadi setiap bagian dicari dari judulnya, bukan dari nomor baris tetap.
 */
class WilayahMooraWorkbook
{
    private const MATERIAL_COUNT = 15;

    private const CRITERIA_COUNT = 6;

    private const SECTION_MATRIX = '1. MATRIKS';

    private const SECTION_DIVISOR = '2. PEMBAGI';

    private const SECTION_NORMALIZED = '3. MATRIKS NORMALISASI (X*)';

    private const SECTION_WEIGHTED = '4. MATRIKS NORMALISASI TERBOBOT';

    private const SECTION_OPTIMIZATION = '5. NILAI OPTIMASI';

    public function __construct(private readonly string $path) {}

    /**
     * @return array{
     *     event_name: string,
     *     source_file: string,
     *     participants: list<array{no: int, name: string}>,
     *     materials: array<int, string>,
     *     inputs: array<int, array<int, array{attendance: int, pretest: float, activity: float, ethics: float, understanding: float, posttest: float}>>,
     *     excel: array<int, array{criteria: list<float>, normalized: list<float>, weighted: list<float>, yi: float, rank: int}>,
     *     weights: list<float>,
     *     divisors: list<float>
     * }
     */
    public function read(): array
    {
        if (! is_file($this->path)) {
            throw new InvalidArgumentException('Berkas workbook tidak ditemukan: '.$this->path.'.');
        }

        $spreadsheet = IOFactory::load($this->path);

        try {
            $participants = $this->readParticipants($this->sheet($spreadsheet, 'DATABASE PESERTA'));
            [$materials, $inputs] = $this->readMaterials($this->sheet($spreadsheet, 'NILAI 15 MATERI'), $participants);
            $moora = $this->sheet($spreadsheet, 'PERHITUNGAN MOORA');
            $weights = $this->readWeights($moora);
            [$excel, $divisors] = $this->readCalculation($moora, $participants);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return [
            'event_name' => self::eventNameFor($this->path),
            'source_file' => basename($this->path),
            'participants' => $participants,
            'materials' => $materials,
            'inputs' => $inputs,
            'excel' => $excel,
            'weights' => $weights,
            'divisors' => $divisors,
        ];
    }

    private function sheet(Spreadsheet $spreadsheet, string $name): Worksheet
    {
        $sheet = $spreadsheet->getSheetByName($name);

        if ($sheet === null) {
            throw new InvalidArgumentException('Sheet '.$name.' tidak ditemukan pada '.basename($this->path).'.');
        }

        return $sheet;
    }

    /**
     * @return list<array{no: int, name: string}>
     */
    private function readParticipants(Worksheet $sheet): array
    {
        $header = $this->headerRow($sheet, ['No', 'Nama']);
        $noColumn = $this->columnOf($sheet, $header, 'No');
        $nameColumn = $this->columnOf($sheet, $header, 'Nama');

        $participants = [];
        $seen = [];

        for ($row = $header + 1; $row <= $sheet->getHighestDataRow(); $row++) {
            $no = $this->value($sheet, $noColumn, $row);
            $name = $this->value($sheet, $nameColumn, $row);

            if ($no === null || $name === null || $name === '') {
                continue;
            }

            $no = (int) $no;
            if (isset($seen[$no])) {
                throw new InvalidArgumentException('No Peserta '.$no.' muncul lebih dari sekali pada sheet DATABASE PESERTA.');
            }
            $seen[$no] = true;

            $participants[] = ['no' => $no, 'name' => (string) $name];
        }

        if ($participants === []) {
            throw new InvalidArgumentException('Sheet DATABASE PESERTA tidak berisi peserta.');
        }

        return $participants;
    }

    /**
     * @param  list<array{no: int, name: string}>  $participants
     * @return array{0: array<int, string>, 1: array<int, array<int, array{attendance: int, pretest: float, activity: float, ethics: float, understanding: float, posttest: float}>>}
     */
    private function readMaterials(Worksheet $sheet, array $participants): array
    {
        $header = $this->headerRow($sheet, ['No Peserta', 'No. Materi', 'Materi']);
        $noColumn = $this->columnOf($sheet, $header, 'No Peserta');
        $materialNoColumn = $this->columnOf($sheet, $header, 'No. Materi');
        $materialColumn = $this->columnOf($sheet, $header, 'Materi');
        $attendanceColumn = $this->columnStartingWith($sheet, $header, 'Ketidakhadiran');
        $criteriaColumns = [
            $this->columnOf($sheet, $header, 'C2 Pretest'),
            $this->columnOf($sheet, $header, 'C3 Keaktifan'),
            $this->columnOf($sheet, $header, 'C4 Etika'),
            $this->columnOf($sheet, $header, 'C5 Pemahaman'),
            $this->columnOf($sheet, $header, 'C6 Post-test'),
        ];
        $keys = ['pretest', 'activity', 'ethics', 'understanding', 'posttest'];

        $materials = [];
        $inputs = [];

        for ($row = $header + 1; $row <= $sheet->getHighestDataRow(); $row++) {
            $no = $this->value($sheet, $noColumn, $row);
            $materialNo = $this->value($sheet, $materialNoColumn, $row);

            if ($no === null || $materialNo === null) {
                continue;
            }

            $no = (int) $no;
            $materialNo = (int) $materialNo;
            $materials[$materialNo] = (string) $this->value($sheet, $materialColumn, $row);

            if (isset($inputs[$no][$materialNo])) {
                throw new InvalidArgumentException('Peserta '.$no.' punya baris ganda untuk materi '.$materialNo.'.');
            }

            $attendance = $this->value($sheet, $attendanceColumn, $row);
            if (! is_numeric($attendance) || ! in_array((float) $attendance, [0.0, 1.0], true)) {
                throw new InvalidArgumentException('Ketidakhadiran peserta '.$no.' materi '.$materialNo.' harus 0 atau 1.');
            }

            $values = ['attendance' => (int) $attendance];
            foreach ($keys as $position => $key) {
                $score = $this->value($sheet, $criteriaColumns[$position], $row);
                $values[$key] = $this->score($score, 'nilai '.$key.' peserta '.$no.' materi '.$materialNo);
            }

            $inputs[$no][$materialNo] = $values;
        }

        $this->validateMaterials($materials);
        $this->validateInputs($inputs, $participants);

        return [$materials, $inputs];
    }

    /**
     * @param  array<int, string>  $materials
     */
    private function validateMaterials(array $materials): void
    {
        if (count($materials) !== self::MATERIAL_COUNT) {
            throw new InvalidArgumentException('Sheet NILAI 15 MATERI harus memuat tepat 15 materi.');
        }

        if (count(array_unique($materials)) !== self::MATERIAL_COUNT) {
            throw new InvalidArgumentException('Nama materi pada sheet NILAI 15 MATERI harus unik.');
        }

        $expected = range(1, self::MATERIAL_COUNT);
        $actual = array_keys($materials);
        sort($actual);

        if ($actual !== $expected) {
            throw new InvalidArgumentException('Nomor materi pada sheet NILAI 15 MATERI harus berurutan 1 sampai 15.');
        }
    }

    /**
     * @param  array<int, array<int, mixed>>  $inputs
     * @param  list<array{no: int, name: string}>  $participants
     */
    private function validateInputs(array $inputs, array $participants): void
    {
        $participantNumbers = array_column($participants, 'no');
        sort($participantNumbers);

        $inputNumbers = array_keys($inputs);
        sort($inputNumbers);

        if ($participantNumbers !== $inputNumbers) {
            throw new InvalidArgumentException('Daftar No Peserta pada sheet NILAI 15 MATERI tidak sama dengan sheet DATABASE PESERTA.');
        }

        foreach ($inputs as $no => $rows) {
            $materials = array_keys($rows);
            sort($materials);

            if ($materials !== range(1, self::MATERIAL_COUNT)) {
                throw new InvalidArgumentException('Peserta '.$no.' harus punya 15 baris materi.');
            }
        }
    }

    /**
     * @return list<float>
     */
    private function readWeights(Worksheet $sheet): array
    {
        $lastColumn = $this->lastColumn($sheet);

        for ($row = 1; $row <= $sheet->getHighestDataRow(); $row++) {
            $codeColumn = null;
            $weightColumn = null;

            for ($column = 1; $column <= $lastColumn; $column++) {
                $text = $this->text($sheet, $column, $row);

                if ($text === 'Kode') {
                    $codeColumn = $column;
                }
                if ($text === 'Bobot (W)') {
                    $weightColumn = $column;
                }
            }

            if ($codeColumn === null || $weightColumn === null) {
                continue;
            }

            $weights = [];
            for ($index = 0; $index < self::CRITERIA_COUNT; $index++) {
                $line = $row + 1 + $index;
                if ($this->text($sheet, $codeColumn, $line) !== 'C'.($index + 1)) {
                    throw new InvalidArgumentException('Baris bobot C1 sampai C6 tidak berurutan pada sheet PERHITUNGAN MOORA.');
                }

                $weights[] = $this->number($this->value($sheet, $weightColumn, $line), 'bobot C'.($index + 1));
            }

            return $weights;
        }

        throw new InvalidArgumentException('Header bobot C1 sampai C6 tidak ditemukan pada sheet PERHITUNGAN MOORA.');
    }

    /**
     * @param  list<array{no: int, name: string}>  $participants
     * @return array{0: array<int, array{criteria: list<float>, normalized: list<float>, weighted: list<float>, yi: float, rank: int}>, 1: list<float>}
     */
    private function readCalculation(Worksheet $sheet, array $participants): array
    {
        $count = count($participants);

        $matrixHeader = $this->sectionRow($sheet, self::SECTION_MATRIX) + 1;
        $nameColumn = $this->columnOf($sheet, $matrixHeader, 'Alternatif / Nama');
        $criteriaColumn = $this->criteriaColumn($sheet, $matrixHeader);
        $matrixFirst = $matrixHeader + 1;

        $divisorFirst = $this->sectionRow($sheet, self::SECTION_DIVISOR) + 2;
        $normalizedFirst = $this->sectionRow($sheet, self::SECTION_NORMALIZED) + 2;
        $weightedFirst = $this->sectionRow($sheet, self::SECTION_WEIGHTED) + 2;
        $optimizationHeader = $this->sectionRow($sheet, self::SECTION_OPTIMIZATION) + 1;
        $optimizationFirst = $optimizationHeader + 1;
        $scoreColumn = $this->columnStartingWith($sheet, $optimizationHeader, 'Skor MOORA Yi');
        $rankColumn = $this->columnOf($sheet, $optimizationHeader, 'Rank');

        $divisors = [];
        for ($index = 0; $index < self::CRITERIA_COUNT; $index++) {
            $divisors[] = $this->number(
                $this->value($sheet, $criteriaColumn + $index, $divisorFirst),
                'pembagi C'.($index + 1)
            );
        }

        $excel = [];
        $ranks = [];

        foreach ($participants as $position => $participant) {
            $matrixRow = $matrixFirst + $position;
            $name = (string) $this->value($sheet, $nameColumn, $matrixRow);

            if ($name !== $participant['name']) {
                throw new InvalidArgumentException(
                    'Nama pada baris '.$position.' matriks MOORA ('.$name.') tidak sama dengan peserta '.$participant['no'].' ('.$participant['name'].').'
                );
            }

            $criteria = [];
            $normalized = [];
            $weighted = [];
            for ($index = 0; $index < self::CRITERIA_COUNT; $index++) {
                $column = $criteriaColumn + $index;
                $criteria[] = $this->number($this->value($sheet, $column, $matrixRow), 'matriks C'.($index + 1));
                $normalized[] = $this->number($this->value($sheet, $column, $normalizedFirst + $position), 'normalisasi C'.($index + 1));
                $weighted[] = $this->number($this->value($sheet, $column, $weightedFirst + $position), 'terbobot C'.($index + 1));
            }

            $rank = $this->value($sheet, $rankColumn, $optimizationFirst + $position);
            $rank = (int) $this->number($rank, 'rank peserta '.$participant['no']);
            $ranks[] = $rank;

            $excel[$participant['no']] = [
                'criteria' => $criteria,
                'normalized' => $normalized,
                'weighted' => $weighted,
                'yi' => $this->number($this->value($sheet, $scoreColumn, $optimizationFirst + $position), 'Yi peserta '.$participant['no']),
                'rank' => $rank,
            ];
        }

        sort($ranks);
        if ($ranks !== range(1, $count)) {
            throw new InvalidArgumentException('Rank pada sheet PERHITUNGAN MOORA harus unik dan berurutan 1 sampai '.$count.'.');
        }

        return [$excel, $divisors];
    }

    private function criteriaColumn(Worksheet $sheet, int $headerRow): int
    {
        $column = $this->columnStartingWith($sheet, $headerRow, 'C1');

        for ($index = 0; $index < self::CRITERIA_COUNT; $index++) {
            if (! str_starts_with($this->text($sheet, $column + $index, $headerRow), 'C'.($index + 1))) {
                throw new InvalidArgumentException('Header kriteria C1 sampai C6 tidak berurutan pada sheet PERHITUNGAN MOORA.');
            }
        }

        return $column;
    }

    private function sectionRow(Worksheet $sheet, string $prefix): int
    {
        for ($row = 1; $row <= $sheet->getHighestDataRow(); $row++) {
            $value = $sheet->getCell([1, $row])->getValue();

            if (is_string($value) && str_starts_with($value, $prefix)) {
                return $row;
            }
        }

        throw new InvalidArgumentException('Bagian '.$prefix.' tidak ditemukan pada sheet PERHITUNGAN MOORA.');
    }

    /**
     * @param  list<string>  $labels
     */
    private function headerRow(Worksheet $sheet, array $labels): int
    {
        for ($row = 1; $row <= $sheet->getHighestDataRow(); $row++) {
            $found = 0;
            foreach ($labels as $label) {
                if ($this->columnOf($sheet, $row, $label) !== null) {
                    $found++;
                }
            }

            if ($found === count($labels)) {
                return $row;
            }
        }

        throw new InvalidArgumentException('Header '.implode(', ', $labels).' tidak ditemukan pada sheet '.$sheet->getTitle().'.');
    }

    private function columnOf(Worksheet $sheet, int $row, string $label): ?int
    {
        $lastColumn = $this->lastColumn($sheet);

        for ($column = 1; $column <= $lastColumn; $column++) {
            if ($this->text($sheet, $column, $row) === $label) {
                return $column;
            }
        }

        return null;
    }

    private function columnStartingWith(Worksheet $sheet, int $row, string $prefix): int
    {
        $lastColumn = $this->lastColumn($sheet);

        for ($column = 1; $column <= $lastColumn; $column++) {
            if (str_starts_with($this->text($sheet, $column, $row), $prefix)) {
                return $column;
            }
        }

        throw new InvalidArgumentException('Kolom '.$prefix.' tidak ditemukan pada sheet '.$sheet->getTitle().'.');
    }

    private function text(Worksheet $sheet, int $column, int $row): string
    {
        return trim((string) $sheet->getCell([$column, $row])->getValue());
    }

    /**
     * Sel formula memakai nilai cache hasil hitung Excel; fallback ke mesin hitung
     * PhpSpreadsheet hanya bila file tidak menyimpan nilai cache.
     */
    private function value(Worksheet $sheet, int $column, int $row): mixed
    {
        $cell = $sheet->getCell([$column, $row]);
        $value = $cell->getOldCalculatedValue();

        return $value ?? $cell->getCalculatedValue();
    }

    private function number(mixed $value, string $label): float
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException('Nilai '.$label.' bukan angka.');
        }

        return (float) $value;
    }

    private function score(mixed $value, string $label): float
    {
        $score = $this->number($value, $label);

        if ($score < 10 || $score > 20) {
            throw new InvalidArgumentException('Nilai '.$label.' harus di antara 10 dan 20.');
        }

        return $score;
    }

    private function lastColumn(Worksheet $sheet): int
    {
        return Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
    }

    public static function eventNameFor(string $path): string
    {
        $name = basename($path);
        $name = (string) preg_replace('/^DATABASE_LAKMUD_/i', '', $name);
        $name = (string) preg_replace('/\.xlsx$/i', '', $name);

        return str_replace('_', ' ', $name);
    }
}
