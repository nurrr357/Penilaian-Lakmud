# Spearman: rumus, implementasi, dan audit proposal

Disimpan 3 Desember 2026. Sumber: `2318081_ProposalSkripsi_done2.docx`, kode `app/Services/Spearman/`, dan halaman `/evaluasi-spearman`.

## 1. Dua rumus di proposal

Proposal hanya memuat persamaan sampai (2.10). Subbab **Korelasi Peringkat Spearman** mendefinisikan dua bentuk.

**Persamaan (2.9), data tanpa ties:**

```
ρ = 1 - (6 Σdi²) / (n (n² - 1))
```

`di` = selisih peringkat objek pada dua kelompok data.

**Persamaan (2.10), data dengan ties:**

```
ρ = Σ (RXi - R̄X)(RYi - R̄Y)
    -----------------------------------------
    √ [ Σ (RXi - R̄X)² × Σ (RYi - R̄Y)² ]
```

Peringkat sama memakai average rank. Bentuk ini adalah korelasi Pearson terhadap dua kelompok peringkat. Di proposal, `RXi` didefinisikan sebagai peringkat MOORA dan `RYi` sebagai peringkat instansi.

## 2. Hubungan (2.9) dan (2.10)

(2.9) adalah bentuk khusus (2.10) ketika tidak ada ties.

Dengan `d = RXi - RYi`, `Sx = Σ(RXi - R̄X)²`, `Sy = Σ(RYi - R̄Y)²`, dan `C = Σ(RXi - R̄X)(RYi - R̄Y)`:

```
Σd² = Sx + Sy - 2C
```

Tanpa ties, `Sx = Sy = (n³ - n)/12`, sehingga:

```
C  = Sx - Σd²/2
ρ  = C / √(Sx Sy)
   = 1 - Σd² / (2 Sx)
   = 1 - 6 Σd² / (n (n² - 1))
```

Artinya kedua rumus identik pada data tanpa ties. (2.9) tidak boleh dipakai saat ada ties karena `Sx` dan `Sy` mengecil oleh average rank.

## 3. Langkah komputasi

1. Siapkan nilai X (5 aspek) dan Y (Yi MOORA) per peserta.
2. Beri peringkat menurun, nilai tertinggi = rank 1.
3. Nilai sama memakai rata-rata posisi (average rank).
4. Rata-rata peringkat `R̄ = (n + 1) / 2` jika peringkat lengkap 1..n.
5. Hitung simpangan `RXi - R̄X` dan `RYi - R̄Y`.
6. Jumlahkan hasil kali dan kuadrat simpangan.
7. Hitung `ρ` dengan (2.10).
8. Uji signifikansi dan interval kepercayaan bila diperlukan.
9. Interpretasi memakai nilai absolut, tanda menunjukkan arah.

## 4. Contoh Tabel 4.3 (Kegiatan Dau, n = 9)

Data: 9 peserta, tanpa ties, `R̄X = R̄Y = 5`.

```
Σ(RXi - 5)(RYi - 5) = -18
Σ(RXi - 5)²        = 60
Σ(RYi - 5)²        = 60

ρ = -18 / √(60 × 60) = -18 / 60 = -0,3000
```

Cek dengan (2.9): `Σdi² = 156`, sehingga `1 - 6(156)/(9 × 80) = -0,3000`. Sama.

Uji dan interval untuk n = 9, ρ = -0,30:

```
t = ρ √((n - 2) / (1 - ρ²)) = -0,832
df = 7
p-value dua sisi = 0,4328
CI 95% (Fisher z) = -0,8040 sampai 0,4547
ρ² = 0,09
```

Kesimpulan: arah negatif, kekuatan lemah, tidak signifikan pada α = 0,05, dan CI memuat nol.

## 5. Interpretasi

Proposal memakai interval berikut, dibaca dari nilai absolut:

| Interval | Tingkat hubungan |
|---|---|
| 0,00 - 0,19 | Sangat lemah |
| 0,20 - 0,39 | Lemah |
| 0,40 - 0,59 | Sedang |
| 0,60 - 0,79 | Kuat |
| 0,80 - 1,00 | Sangat kuat |

Tanda positif berarti urutan searah, tanda negatif berlawanan arah.

## 6. Implementasi di aplikasi

- `app/Services/Spearman/SpearmanCalculator.php`
  - `rankDescending()`: rank 1 untuk nilai tertinggi, ties memakai rata-rata peringkat.
  - `analyze()`: `rho` dari korelasi Pearson dua kelompok rank, bukan (2.9).
  - `t = rho √(df / (1 - rho²))`, `df = n - 2`, p-value dua sisi dari distribusi t.
  - CI 95%: `atanh(rho) ± 1,96 / √(n - 3)`, lalu `tanh`.
  - `rho²` = determinasi peringkat.
  - `n <= 3`: CI dipaksa -1 sampai 1.
- `app/Http/Controllers/SpearmanEvaluationController.php`
  - Nilai X = jumlah C2..C6 dibagi 15 (bukan dibagi 5).
  - Rank X dan rank Y dihitung dari seluruh peserta kegiatan, lalu dipasangkan per `event_participant_id`.
  - Minimal 3 peserta untuk analisis.
- `app/Services/Spearman/SpearmanChart.php`: scatter dan histogram SVG tanpa pustaka chart.
- `resources/views/spearman.blade.php`: tabel rincian, kartu n/rho/p-value/CI/rho², chart, modal detail.
- `resources/css/app.css`: blok `body.bw-page` membuat halaman Spearman hitam putih low-fi; halaman lain tetap teal.

Snapshot halaman 702 peserta (3 Desember 2026): `rho = 0,7430`, `p = 3,37e-124`, `CI = 0,7079..0,7744`, `rho² = 0,55`.

## 7. Audit proposal vs Bab 4

Bab 4 bagian **Nilai Evaluasi Menggunakan Spearman** memakai (2.10): rata-rata 5, deviasi, hasil kali -18, kuadrat 60 dan 60, lalu `rho = -0,30`. Ini konsisten dengan (2.10) dan aman untuk ties.

Temuan yang belum diperbaiki di dokumen:

1. Setelah Tabel 4.2 tertulis **Persamaan (2.17)**. Dokumen hanya punya (2.1) sampai (2.10). Harus **(2.10)**. Paragraf setelah Tabel 4.3 sudah menulis (2.10).
2. Definisi simbol bertentangan dengan tabel. (2.10) menetapkan `RXi` = peringkat MOORA dan `RYi` = instansi, tetapi Tabel 4.2/4.3 menaruh `RXi` = peringkat instansi (Elisa 9) dan `RYi` = peringkat MOORA (Elisa 7). Korelasi simetris, jadi `rho` tidak berubah, tetapi notasi harus disamakan.
3. Daftar simbol menulis dua kali `RX=`. Baris kedua harus `R̄Y = rata-rata peringkat kelompok instansi`.
4. Header Tabel 4.3 "Kuadrat X"/"Kuadrat Y" ambigu. Sebaiknya `(RXi - R̄X)²` dan `(RYi - R̄Y)²`, atau "Kuadrat simpangan X/Y".
5. Bab 2 tidak mendefinisikan uji t, p-value, CI, dan `ρ²`, padahal halaman web menampilkannya. Tambahkan rumusnya di Bab 2 atau sebut sebagai pelengkap di Bab 4.
6. Bab 4 belum membahas signifikansi. Untuk n = 9, `p = 0,4328`, jadi hubungan tidak signifikan. Kalimat "lemah" perlu dilengkapi status ini.

## 8. Keputusan penulisan

- Gunakan (2.10) di Bab 4 karena menangani ties dan sudah dipakai aplikasi.
- Sebutkan bahwa data Dau tidak berties, sehingga hasilnya sama dengan (2.9).
- Samakan definisi `RXi`/`RYi` antara teks, Tabel 4.2, dan Tabel 4.3.
- Perbaiki nomor (2.17) menjadi (2.10).
- Tambahkan uji signifikansi bila p-value dan CI ditampilkan di laporan.
