# Import MOORA per Wilayah + Spearman Dinamis Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Impor 32 workbook kecamatan menjadi 32 kegiatan baru, hitung ulang MOORA di web dari 15 materi mentah, simpan snapshot Excel untuk validasi, dan ganti halaman Spearman statis dengan halaman dinamis per kegiatan.

**Architecture:** Satu workbook = satu kegiatan. Importer membaca `DATABASE PESERTA`, `NILAI 15 MATERI`, dan `PERHITUNGAN MOORA`, menulis 15 materi + input lengkap, lalu memanggil alur hitung native `PanelService::calculate`. Nilai MOORA Excel disimpan terpisah di `moora_excel_snapshots` agar perbandingan tetap ada setelah user mengedit dan menghitung ulang. Halaman Spearman membaca database, bukan JSON statis.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, PhpSpreadsheet 5.12, PHPUnit 12, Blade, SVG inline.

**Spec:** Brief percakapan 29 November 2026 + folder `DATABASE_LAKMUD_PER_KECAMATAN_MOORA/` (32 workbook, 702 peserta).

## Global Constraints

- Sumber: 32 file `DATABASE_LAKMUD_*.xlsx`. Lewati `RINGKASAN_SEMUA_KECAMATAN.xlsx` dan file lock `~$*`.
- Nama kegiatan: nama file tanpa prefix `DATABASE_LAKMUD_`, tanpa ekstensi, underscore menjadi spasi. Contoh: `DATABASE_LAKMUD_Sumbermanjing_Wetan.xlsx` → `Sumbermanjing Wetan`.
- Metadata kegiatan baru disalin dari kegiatan `Lakmud`: `organization`, `venue`, `start_date`, `end_date`.
- Kegiatan `Lakmud` lama tidak diubah.
- 702 baris diimpor apa adanya. Nama sama dalam satu file tetap menjadi peserta terpisah. Jangan dedupe, rename, atau gabungkan. Nama dan nilai per materi/aspek harus sama persis dengan baris Excel.
- Setiap kegiatan baru mendapat 15 materi dan input 6 aspek lengkap dari `NILAI 15 MATERI`.
- Hitung MOORA memakai `PanelService::calculate` / `MooraCalculator`; jangan menyalin Yi/rank Excel sebagai hasil utama.
- Sertifikat memakai aturan web `CertificateScoreCalculator` (A–E, ambang 91/81/71/61), bukan predikat `B+` Excel.
- Event baru tetap terbuka (`finalized = false`) dan bisa diedit.
- Snapshot Excel disimpan di tabel sendiri, bukan di `moora_results`, supaya bertahan setelah hitung ulang.
- Halaman Spearman memakai database. `database/data/spearman.json` dan PNG statis dihapus.
- Spearman utama: Rank 5 Aspek vs Rank MOORA per kegiatan. Blok validasi: Excel MOORA vs web MOORA.
- Tanpa dependency baru. Tidak ada perubahan pada event `Lakmud` atau data 702 yang sudah ada.
- Antislop `during`: teks UI tanpa em dash, tanpa angka fiktif, kontrol punya label dan focus terlihat, SVG punya `role="img"` dan `aria-label`, empty state wajib.
- Komentar kode mengikuti antislop-code: satu baris alasan bila perlu, tanpa banner, emoji, atau narasi langkah.
- Setiap perubahan PHP diakhiri `vendor/bin/pint --dirty --format agent`.

## Review Focus

- Dua peserta bernama sama dalam satu file (CICI DUWI RATNASARI, UMMU NAZILLA) tidak boleh tergabung. Kunci harus nomor peserta sumber, bukan nama. Nama dan 15 nilai materi masing-masing harus tetap milik barisnya, bukan hasil salin peserta lain.
- File 66 peserta menggeser posisi blok MOORA. Parser tidak boleh memakai baris tetap.
- Snapshot Excel harus tetap ada setelah user mengedit input dan menekan Hitung MOORA ulang.
- Spearman dengan nilai seri harus memakai average rank; p-value dan CI harus benar untuk n kecil (9–66).
- Halaman tanpa hasil, tanpa snapshot, atau tanpa event tidak boleh error. Selector harus tetap masuk akal.

## File Structure

**Baru**
- `database/migrations/2026_11_29_000100_add_source_file_to_lakmud_events_table.php` — penanda file sumber.
- `database/migrations/2026_11_29_000200_create_moora_excel_snapshots_table.php` — snapshot MOORA Excel.
- `app/Services/Wilayah/WilayahMooraWorkbook.php` — parser satu workbook.
- `app/Services/Wilayah/WilayahMooraImporter.php` — penulis event, materi, peserta, input, hitung, snapshot.
- `app/Services/Wilayah/MooraExcelComparison.php` — pembanding hasil web vs snapshot.
- `app/Console/Commands/ImportWilayahMoora.php` — command import.
- `app/Services/Spearman/SpearmanCalculator.php` — rank, rho, p-value, CI.
- `app/Services/Spearman/SpearmanChart.php` — SVG scatter dan histogram.
- `tests/Support/WilayahWorkbookFactory.php` — pembuat workbook kecil untuk test.
- `tests/Unit/Services/Wilayah/WilayahMooraWorkbookTest.php`
- `tests/Feature/WilayahMooraImportTest.php`
- `tests/Feature/ImportWilayahMooraCommandTest.php`
- `tests/Feature/MooraExcelComparisonTest.php`
- `tests/Unit/Services/Spearman/SpearmanCalculatorTest.php`
- `tests/Feature/SpearmanPageTest.php` — ditulis ulang.

**Diubah**
- `app/Http/Controllers/SpearmanEvaluationController.php`
- `resources/views/spearman.blade.php`
- `resources/css/app.css` — gaya SVG dan badge validasi bila perlu.

**Dihapus**
- `database/data/spearman.json`
- `public/images/spearman-scatter.png`
- `public/images/spearman-histogram.png`

---

### Task 1: Skema snapshot Excel dan file sumber

**Files:**
- Create: `database/migrations/2026_11_29_000100_add_source_file_to_lakmud_events_table.php`
- Create: `database/migrations/2026_11_29_000200_create_moora_excel_snapshots_table.php`
- Test: `tests/Feature/ImportSchemaTest.php`

**Interfaces:**
- Produces: `lakmud_events.source_file` (string 255, nullable, unique).
- Produces: tabel `moora_excel_snapshots` dengan kolom `id`, `lakmud_event_id`, `event_participant_id`, `criteria` JSON, `normalized` JSON, `weighted` JSON, `yi` decimal(18,12), `rank` unsigned int, timestamps. Unique `(lakmud_event_id, event_participant_id)`.

- [ ] **Step 1: Tulis test skema yang gagal**

```php
public function test_import_schema_is_available(): void
{
    $this->assertTrue(Schema::hasColumn('lakmud_events', 'source_file'));
    $this->assertTrue(Schema::hasTable('moora_excel_snapshots'));
    $this->assertTrue(Schema::hasColumns('moora_excel_snapshots', [
        'lakmud_event_id', 'event_participant_id', 'criteria', 'normalized',
        'weighted', 'yi', 'rank',
    ]));
}
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact tests/Feature/ImportSchemaTest.php`
Expected: FAIL karena kolom/tabel belum ada.

- [ ] **Step 3: Buat dua migrasi**

Migrasi pertama menambah `source_file` setelah `name` dan unique index. Migrasi kedua membuat `moora_excel_snapshots` dengan foreign key cascade ke `lakmud_events` dan `event_participants`.

- [ ] **Step 4: Migrasi database dev dan test**

```bash
php artisan migrate
$env:DB_DATABASE='db_lakmud_penilaian_test'; php artisan migrate
```

- [ ] **Step 5: Jalankan test, pastikan lulus**

Run: `php artisan test --compact tests/Feature/ImportSchemaTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add database/migrations tests/Feature/ImportSchemaTest.php
git commit -m "feat: tambah skema snapshot excel wilayah"
```

---

### Task 2: Parser workbook MOORA per wilayah

**Files:**
- Create: `app/Services/Wilayah/WilayahMooraWorkbook.php`
- Create: `tests/Support/WilayahWorkbookFactory.php`
- Test: `tests/Unit/Services/Wilayah/WilayahMooraWorkbookTest.php`

**Interfaces:**
- Consumes: path file `.xlsx`.
- Produces: `WilayahMooraWorkbook::read(): array` dengan bentuk:

```php
[
    'event_name' => 'Ampelgading',
    'source_file' => 'DATABASE_LAKMUD_Ampelgading.xlsx',
    'participants' => [['no' => 82, 'name' => 'AROFATUN NAHDIYYAH'], ...],
    'materials' => [1 => 'Ahlussunnah Wal Jama’ah II', ...], // 15
    'inputs' => [82 => [1 => [
        'attendance' => 0, 'pretest' => 15.0, 'activity' => 12.0,
        'ethics' => 17.0, 'understanding' => 11.0, 'posttest' => 17.0,
    ], ...]],
    'excel' => [82 => [
        'criteria' => [1.0, 217.0, 213.0, 233.0, 221.0, 245.0],
        'normalized' => [...6], 'weighted' => [...6],
        'yi' => 0.257988186743351, 'rank' => 6,
    ]],
    'weights' => [0.1, 0.1, 0.2, 0.15, 0.2, 0.25],
    'divisors' => [...6],
]
```

- [ ] **Step 1: Tulis test parser yang gagal**

Test memakai `WilayahWorkbookFactory::make($path, 2)` lalu:

```php
$data = (new WilayahMooraWorkbook($path))->read();
$this->assertSame('Ampelgading', $data['event_name']);
$this->assertCount(2, $data['participants']);
$this->assertCount(15, $data['materials']);
$this->assertCount(30, $data['inputs'][1]);
$this->assertSame([0.1, 0.1, 0.2, 0.15, 0.2, 0.25], $data['weights']);
$this->assertCount(6, $data['excel'][1]['criteria']);
$this->assertSame(1, $data['excel'][1]['rank']);
```

Tambahkan test duplikat nama (dua peserta `CICI DUWI RATNASARI`, no 127/128) yang memastikan kedua peserta tetap ada, nama sama, dan `inputs`/`excel` masing-masing berisi nilai barisnya sendiri. Tambahkan test 66 peserta dan test nama file `DATABASE_LAKMUD_Sumbermanjing_Wetan.xlsx` menjadi `Sumbermanjing Wetan`.

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact tests/Unit/Services/Wilayah/WilayahMooraWorkbookTest.php`
Expected: FAIL kelas belum ada.

- [ ] **Step 3: Implementasikan parser**

Aturan:

- Load dengan `IOFactory::load($path)`.
- Untuk sel formula gunakan `getOldCalculatedValue()`; fallback `getCalculatedValue()` bila null.
- `DATABASE PESERTA`: baca header, ambil `No` dan `Nama`, pertahankan urutan baris.
- `NILAI 15 MATERI`: header `No Peserta`, `Nama`, `No. Materi`, `Materi`, `C2 Pretest`, `C3 Keaktifan`, `C4 Etika`, `C5 Pemahaman`, `C6 Post-test`, `Ketidakhadiran`.
- `PERHITUNGAN MOORA`: cari baris section dengan `A` berawalan `1. MATRIKS`, `2. PEMBAGI`, `3. MATRIKS NORMALISASI (X*)`, `4. MATRIKS NORMALISASI TERBOBOT`, `5. NILAI OPTIMASI`. Blok data mulai dua baris setelah section. Jumlah baris = jumlah peserta.
- Bobot: cari baris header dengan kolom `K = Kode` dan `L = Bobot (W)`, ambil enam baris C1–C6.
- Validasi: 15 materi unik, setiap peserta 15 baris, absensi 0/1, nilai 10–20, nama matriks sama dengan peserta per posisi, rank unik 1..n.
- Nama peserta disimpan persis dari sel Excel; jangan ubah kapitalisasi, jangan trim internal, jangan rename. Dua nama identik tetap dua entri dengan nomor peserta berbeda.
- `inputs` dan `excel` di-key oleh `No Peserta`, bukan nama. Jangan dedupe.
- Nama event: buang prefix `DATABASE_LAKMUD_`, buang `.xlsx`, ganti `_` dengan spasi.

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `php artisan test --compact tests/Unit/Services/Wilayah/WilayahMooraWorkbookTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Wilayah tests/Support/WilayahWorkbookFactory.php tests/Unit/Services/Wilayah
git commit -m "feat: parser workbook moora per wilayah"
```

---

### Task 3: Importer dan hitung ulang native

**Files:**
- Create: `app/Services/Wilayah/WilayahMooraImporter.php`
- Test: `tests/Feature/WilayahMooraImportTest.php`

**Interfaces:**
- Consumes: `WilayahMooraWorkbook::read()`, `LakmudEvent $template`.
- Produces: `WilayahMooraImporter::import(string $path, LakmudEvent $template): array` dengan `event_id`, `participants`, `materials`, `results`, `comparison`.
- Memakai `PanelService::calculate($eventId)`.

- [ ] **Step 1: Tulis test importer yang gagal**

Buat template event `Lakmud` tanpa perlu peserta. Catat `$participantsBefore = DB::table('participants')->count()`. Buat workbook dua peserta dengan nomor sumber 1 dan 2, nama `Peserta Satu` dan `Peserta Dua`. Jalankan importer, lalu:

```php
$this->assertDatabaseHas('lakmud_events', ['name' => 'Ampelgading', 'source_file' => 'DATABASE_LAKMUD_Ampelgading.xlsx', 'finalized' => false]);
$this->assertSame(15, DB::table('event_materials')->where('lakmud_event_id', $eventId)->count());
$this->assertSame(2, DB::table('event_participants')->where('lakmud_event_id', $eventId)->count());
$this->assertSame(30, DB::table('attendance_records')->whereIn('event_participant_id', $epIds)->count());
$this->assertSame(60, DB::table('assessment_scores')->whereIn('event_participant_id', $epIds)->count());
$this->assertSame(30, DB::table('moora_aspect_scores')->whereIn('event_participant_id', $epIds)->count());
$this->assertSame(1, DB::table('moora_runs')->where('lakmud_event_id', $eventId)->where('status', 'valid')->count());
$this->assertSame(2, DB::table('moora_results')->where('moora_run_id', $runId)->count());
$this->assertSame(2, DB::table('moora_excel_snapshots')->where('lakmud_event_id', $eventId)->count());
$this->assertSame($participantsBefore + 2, DB::table('participants')->count()); // baris peserta baru, nama persis Excel
$this->assertSame(2, DB::table('participants')->whereIn('full_name', ['Peserta Satu', 'Peserta Dua'])->count());
```

Tambahkan test: jalankan importer dua kali, jumlah event/materi/peserta/input/run/result tidak bertambah. Tambahkan test dua nama sama (no 127/128) tetap menjadi dua `event_participants` dengan `participant_id` berbeda; untuk masing-masing, bandingkan 15 baris `attendance_records`/`assessment_scores`/`moora_aspect_scores` dengan `inputs[no]` Excel, dan bandingkan snapshot dengan `excel[no]`. Tambahkan test snapshot tetap ada setelah `PanelService::calculate` dipanggil ulang dari input yang diedit.

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact tests/Feature/WilayahMooraImportTest.php`
Expected: FAIL kelas belum ada.

- [ ] **Step 3: Implementasikan importer**

Alur per file dalam satu transaksi:

1. Upsert event dengan kunci `source_file`; isi metadata dari template dan `finalized = false`.
2. Upsert 15 materials dengan kunci `(lakmud_event_id, sequence)`.
3. Untuk setiap peserta sumber: cari `event_participants` event yang sedang diimpor dengan `sequence_number` sama. Jika ada, pakai `participant_id` itu dan selaraskan `full_name` dengan nama Excel. Jika belum ada, buat baris `participants` baru dengan nama persis dari Excel.
4. Upsert `event_participants` dengan `sequence_number` = nomor peserta sumber, status `registered`.
5. Upsert `attendance_records`, `assessment_scores`, `moora_aspect_scores` per peserta/materi. Salin nilai 1:1 dari baris Excel; jangan mengubah, membulatkan ulang, atau memakai nilai peserta lain yang namanya sama.
6. Hapus run lama event ini (`moora_runs` cascade results), lalu panggil `PanelService::calculate($eventId)`.
7. Ambil run terbaru, lalu upsert `moora_excel_snapshots` per peserta dari `excel[no]`.

Gunakan chunk 500 untuk upsert. Jangan memakai nama sebagai kunci.

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `php artisan test --compact tests/Feature/WilayahMooraImportTest.php`
Expected: PASS. Jika `PanelService::calculate` gagal karena konteks console, ubah pemanggilan agar actor opsional; jangan menyalin rumus ke importer.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Wilayah/WilayahMooraImporter.php tests/Feature/WilayahMooraImportTest.php
git commit -m "feat: importer wilayah dengan hitung moora native"
```

---

### Task 4: Command import

**Files:**
- Create: `app/Console/Commands/ImportWilayahMoora.php`
- Test: `tests/Feature/ImportWilayahMooraCommandTest.php`

**Interfaces:**
- Signature: `lakmud:import-wilayah {--path=} {--template-event=Lakmud} {--only=} {--dry-run}`.
- `--path` default `base_path('DATABASE_LAKMUD_PER_KECAMATAN_MOORA')`.
- `--only` menerima nama event atau nama file.
- `--dry-run` hanya membaca dan melaporkan jumlah, tanpa menulis.

- [ ] **Step 1: Tulis test command yang gagal**

Buat folder sementara berisi dua workbook fixture, satu `RINGKASAN_SEMUA_KECAMATAN.xlsx`, dan satu `~$DATABASE_LAKMUD_Ampelgading.xlsx`. Jalankan:

```php
$this->artisan('lakmud:import-wilayah', [
    '--path' => $dir,
    '--template-event' => 'Lakmud',
])->assertSuccessful();
$this->assertSame(2, DB::table('lakmud_events')->whereNotNull('source_file')->count());
```

Test `--only`, `--dry-run` (tidak menulis), path tidak ada (gagal dengan pesan), dan template tidak ada (gagal).

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact tests/Feature/ImportWilayahMooraCommandTest.php`
Expected: FAIL command belum ada.

- [ ] **Step 3: Implementasikan command**

Loop `glob($path.'/DATABASE_LAKMUD_*.xlsx')`, lewati `~$` dan `RINGKASAN`. Cetak satu baris per file: nama event, peserta, hasil. Tangkap exception per file, lanjut file lain, lalu exit failure bila ada file gagal. Akhiri dengan ringkasan total.

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `php artisan test --compact tests/Feature/ImportWilayahMooraCommandTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Console/Commands/ImportWilayahMoora.php tests/Feature/ImportWilayahMooraCommandTest.php
git commit -m "feat: command import moora per wilayah"
```

---

### Task 5: Pembanding Excel vs web

**Files:**
- Create: `app/Services/Wilayah/MooraExcelComparison.php`
- Test: `tests/Feature/MooraExcelComparisonTest.php`

**Interfaces:**
- `forEvent(int $eventId): ?array`
- Return `null` bila tidak ada snapshot.
- Return:

```php
[
    'total' => 66,
    'criteria_mismatches' => 0,
    'max_normalized_delta' => 0.0,
    'max_weighted_delta' => 0.0,
    'max_yi_delta' => 0.0,
    'rank_mismatches' => 0,
    'rank_match_percent' => 100.0,
    'rows' => [/* maksimal 20, delta terbesar dulu */
        ['name' => '...', 'rank_excel' => 1, 'rank_web' => 1,
         'yi_excel' => 0.1, 'yi_web' => 0.1, 'criteria_match' => true,
         'max_normalized_delta' => 0.0, 'max_weighted_delta' => 0.0],
    ],
]
```

- [ ] **Step 1: Tulis test pembanding yang gagal**

Impor satu workbook fixture lewat `WilayahMooraImporter`, lalu:

```php
$comparison = (new MooraExcelComparison)->forEvent($eventId);
$this->assertSame(2, $comparison['total']);
$this->assertSame(0, $comparison['criteria_mismatches']);
$this->assertSame(0, $comparison['rank_mismatches']);
$this->assertEqualsWithDelta(0.0, $comparison['max_yi_delta'], 1e-9);
```

Lalu ubah satu snapshot `rank`/`yi`, pastikan `rank_mismatches` dan `max_yi_delta` terdeteksi. Test event tanpa snapshot menghasilkan `null`. Test juga: ubah satu input, panggil `PanelService::calculate` ulang, lalu pastikan snapshot masih ada dan `forEvent` tetap mengembalikan perbandingan terhadap run terbaru.

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact tests/Feature/MooraExcelComparisonTest.php`
Expected: FAIL kelas belum ada.

- [ ] **Step 3: Implementasikan pembanding**

Ambil run terbaru event, join `moora_results` ke `moora_excel_snapshots` dan `event_participants`/`participants`. Decode JSON. Bandingkan tiap kriteria dengan toleransi `1e-9`, normalisasi/terbobot per elemen, Yi, dan rank. Urutkan baris berdasarkan delta terbesar.

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `php artisan test --compact tests/Feature/MooraExcelComparisonTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Wilayah/MooraExcelComparison.php tests/Feature/MooraExcelComparisonTest.php
git commit -m "feat: pembanding hasil moora web dan excel"
```

---

### Task 6: Kalkulator Spearman

**Files:**
- Create: `app/Services/Spearman/SpearmanCalculator.php`
- Test: `tests/Unit/Services/Spearman/SpearmanCalculatorTest.php`

**Interfaces:**
- `rankDescending(array $values): array<int, float>` — rank 1 untuk nilai tertinggi, average rank untuk seri.
- `analyze(array $x, array $y): array` dengan `n`, `rho`, `p_value`, `ci_low`, `ci_high`, `rho_squared`, `sum_d2`, `t_value`, `x_ranks`, `y_ranks`, `x_ties`, `y_ties`.

- [ ] **Step 1: Tulis test kalkulator yang gagal**

Dataset tanpa seri:

```php
$x = [1,2,3,4,5,6,7,8,9,10];
$y = [2,1,4,3,6,5,8,7,10,9];
$hasil = (new SpearmanCalculator)->analyze($x, $y);
$this->assertEqualsWithDelta(0.9393939393939393, $hasil['rho'], 1e-12);
$this->assertEqualsWithDelta(5.484052998513666e-05, $hasil['p_value'], 1e-12);
$this->assertEqualsWithDelta(0.7582383165881401, $hasil['ci_low'], 1e-12);
$this->assertEqualsWithDelta(0.9858958544280062, $hasil['ci_high'], 1e-12);
```

Dataset seri: `[1,2,2,3,4,5,6,7,8,9]` vs `[2,1,3,3,5,4,7,6,9,8]` → rho `0.9359756097560975`, p `6.801367028457038e-05`. Test juga n < 3, variansi nol, rho = 1 (p = 0), dan n = 3 (CI [-1,1] karena `n-3 = 0`).

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact tests/Unit/Services/Spearman/SpearmanCalculatorTest.php`
Expected: FAIL kelas belum ada.

- [ ] **Step 3: Implementasikan kalkulator**

Rank average menurun. Rho = Pearson dari dua rank array. t = `rho * sqrt((n-2)/(1-rho^2))`. p dua sisi dari distribusi t dengan df `n-2`; implementasikan regularized incomplete beta (continued fraction) tanpa dependency. CI Fisher z: `atanh(rho) ± 1.96/sqrt(n-3)` lalu `tanh`. Variansi nol → rho 0, p 1, CI [-1,1]. `rho = ±1` → p 0. `n = 3` → CI [-1,1]. `n < 3` → `InvalidArgumentException`.

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `php artisan test --compact tests/Unit/Services/Spearman/SpearmanCalculatorTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Spearman/SpearmanCalculator.php tests/Unit/Services/Spearman/SpearmanCalculatorTest.php
git commit -m "feat: kalkulator spearman rank"
```

---

### Task 7: Halaman Spearman dinamis

**Files:**
- Modify: `app/Http/Controllers/SpearmanEvaluationController.php`
- Modify: `resources/views/spearman.blade.php`
- Create: `app/Services/Spearman/SpearmanChart.php`
- Modify: `resources/css/app.css` (bila perlu)
- Delete: `database/data/spearman.json`, `public/images/spearman-scatter.png`, `public/images/spearman-histogram.png`
- Test: `tests/Feature/SpearmanPageTest.php`

**Interfaces:**
- `SpearmanChart::scatter(array $points): string` — `$points` berisi `[x_rank, y_rank]`; return `<svg ...>`.
- `SpearmanChart::histogram(array $values, int $bins = 10): string` — return `<svg ...>`.
- Controller mengirim `events`, `event`, `run`, `analysis`, `listing`, `q`, `comparison`.

- [ ] **Step 1: Tulis ulang test halaman yang gagal**

Buat dua event dengan hasil: `Lakmud` (10 peserta) dan `Ampelgading` (10 peserta). Setiap event punya satu `moora_run` valid, 10 `moora_results` dengan `criteria`, `normalized`, `weighted`, `yi`, `rank`, dan sertifikat valid. Isi snapshot Excel untuk event `Ampelgading`.

Test:

```php
$this->actingAs($this->operator())->get('/evaluasi-spearman')
    ->assertOk()
    ->assertSee('<select', false)
    ->assertSee('Lakmud')
    ->assertSee('Spearman 5 Aspek vs MOORA')
    ->assertSee('<svg', false)
    ->assertViewHas('analysis', fn ($a) => $a['n'] === 10);

$this->get('/evaluasi-spearman?event_id='.$ampelgadingId)
    ->assertSee('Ampelgading')
    ->assertSee('Validasi Excel vs Web')
    ->assertSee('100,00%');
```

Tambahkan test selector, pencarian, paginasi, event tanpa hasil, event dengan kurang dari 3 hasil (tampilkan info, bukan error), event tanpa snapshot (tampilkan info), permission, dan halaman tetap hidup tanpa `database/data/spearman.json`.

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact tests/Feature/SpearmanPageTest.php`
Expected: FAIL karena controller masih membaca JSON statis.

- [ ] **Step 3: Implementasikan controller dinamis**

- Event selector: semua event yang punya minimal satu run.
- Default: event bernama `Lakmud`; jika tidak ada, event pertama yang punya hasil.
- Ambil run terbaru event. Join results ke `event_participants` dan `participants`.
- Decode `criteria`; `template_value = rata-rata C2–C6`.
- Jika jumlah hasil < 3, kirim `analysis = null` dan pesan "Minimal 3 peserta". Selain itu `$analysis = (new SpearmanCalculator)->analyze($templateValues, $yiValues)`.
- Baris tabel: No, Nama, Nilai 5 Aspek, Rank 5 Aspek, Yi MOORA, Rank MOORA, d, d².
- `comparison = (new MooraExcelComparison)->forEvent($eventId)`.
- Chart dari `SpearmanChart`.
- Hapus pembacaan `database_path('data/spearman.json')`.

- [ ] **Step 4: Implementasikan view dan chart**

View berisi: selector kegiatan, kartu metrik (n, rho, p-value, CI, rho²), scatter SVG, histogram SVG, tabel, dan blok `Validasi Excel vs Web`. Selector punya `<label for>` dan tombol submit native. Setiap SVG memakai `role="img"` dan `aria-label` yang menyebut kegiatan dan jumlah peserta. Empty state muncul bila belum ada hasil. Blok validasi menampilkan total peserta, kriteria cocok, rank cocok, max ΔYi, dan tabel 20 selisih terbesar. Jika `comparison === null`, tampilkan info "Snapshot Excel belum tersedia untuk kegiatan ini." Hapus tag `<img>` PNG statis. Teks baru tidak memakai em dash.

- [ ] **Step 5: Hapus aset statis**

```bash
git rm database/data/spearman.json public/images/spearman-scatter.png public/images/spearman-histogram.png
```

- [ ] **Step 6: Jalankan test, pastikan lulus**

Run: `php artisan test --compact tests/Feature/SpearmanPageTest.php`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/SpearmanEvaluationController.php app/Services/Spearman/SpearmanChart.php resources/views/spearman.blade.php resources/css/app.css tests/Feature/SpearmanPageTest.php
git commit -m "feat: halaman spearman dinamis per kegiatan"
```

---

### Task 8: Import nyata 32 wilayah dan verifikasi

**Files:** tidak ada file baru. Ini verifikasi operasional.

- [ ] **Step 1: Backup database sebelum menulis**

```powershell
mysqldump -u root db_lakmud_penilaian > storage/app/backup/db_lakmud_penilaian_20261129.sql
```

- [ ] **Step 2: Jalankan migrasi dan import**

```bash
php artisan migrate
php artisan lakmud:import-wilayah --template-event=Lakmud
```

- [ ] **Step 3: Cek jumlah baris**

```sql
SELECT COUNT(*) FROM lakmud_events;                       -- 33
SELECT COUNT(*) FROM participants;                        -- 1405 (703 lama + 702 nama persis Excel)
SELECT COUNT(*) FROM event_participants;                  -- 1404
SELECT COUNT(*) FROM event_materials;                     -- 495
SELECT COUNT(*) FROM attendance_records;                  -- 21060
SELECT COUNT(*) FROM assessment_scores;                   -- 42120
SELECT COUNT(*) FROM moora_aspect_scores;                 -- 21060
SELECT COUNT(*) FROM moora_runs;                          -- 34
SELECT COUNT(*) FROM moora_results;                       -- 2106
SELECT COUNT(*) FROM moora_excel_snapshots;               -- 702
```

- [ ] **Step 4: Cek setiap event impor lengkap**

```sql
SELECT e.name, COUNT(DISTINCT m.id) materials, COUNT(DISTINCT ep.id) peserta
FROM lakmud_events e
LEFT JOIN event_materials m ON m.lakmud_event_id = e.id
LEFT JOIN event_participants ep ON ep.lakmud_event_id = e.id
WHERE e.source_file IS NOT NULL
GROUP BY e.id, e.name;
```

Expected: setiap event 15 materi; total peserta 702; tidak ada event dengan 0 hasil.

Cek juga dua nama ganda:

- Donomulyo: dua `CICI DUWI RATNASARI` (no 127/128) tetap dua baris peserta dan dua hasil.
- Poncokusumo: dua `UMMU NAZILLA` (no 665/666) tetap dua baris peserta dan dua hasil.
- Ampelgading/Tajinan: `FITA RATMASARI` tetap di kedua event.
- Nilai 15 materi tiap baris harus sama dengan Excel, bukan nilai pasangannya.

- [ ] **Step 5: Cek hasil web vs Excel**

Buka `/evaluasi-spearman`, pilih beberapa event. Blok validasi harus menunjukkan:

- kriteria cocok 100%
- rank cocok 100%
- max ΔYi ≤ `1e-9`

Jika ada selisih, jangan lanjut; laporkan peserta dan kolomnya.

- [ ] **Step 6: Cek Spearman event lama**

Pilih `Lakmud` di halaman Spearman. Nilai harus mendekati halaman lama:

- n = 702
- rho = `0,3744`
- sum d² = `36068145`

- [ ] **Step 7: Jalankan seluruh test dan formatter**

```bash
php artisan test --compact
vendor/bin/pint --dirty --format agent
```

Expected: semua test lulus, Pint tidak mengubah file di luar gaya.

- [ ] **Step 8: Commit sisa perubahan bila ada**

```bash
git add -A
git commit -m "chore: verifikasi import 32 wilayah"
```

---

## Catatan Implementasi

- Jangan mengubah event `Lakmud` atau 702 baris data lamanya.
- Jangan menyimpan Yi/rank Excel sebagai hasil utama. Hasil utama selalu dari `PanelService::calculate`.
- Jangan memakai nama peserta sebagai kunci. Gunakan nomor peserta sumber dan urutan baris.
- Nama peserta disimpan persis dari Excel. Nama sama tetap dua baris; nilai 15 materi tiap baris disalin dari baris Excel masing-masing, bukan dari baris nama yang sama.
- Jangan menambah dependency statistik. P-value dihitung di `SpearmanCalculator`.
- Jika file 66 peserta memakan waktu, parser tetap harus membaca blok secara dinamis, bukan baris tetap.
- Command import boleh dijalankan ulang; hasilnya harus idempoten.
