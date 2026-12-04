@php
    $criteria = $row['criteria'];
    $excel = $row['detail']['excel_criteria'] ?? null;
    $materials = $row['detail']['materials'] ?? [];
    $benefitLabels = ['Pretest', 'Keaktifan', 'Etika', 'Pemahaman', 'Posttest'];
    $excelAspects = $excel === null ? [] : array_slice($excel, 1, 5);
    $excelTotal = $excelAspects === [] ? null : array_sum($excelAspects);
    $number = fn ($value, int $places = 2): string => $value === null ? '-' : number_format((float) $value, $places, ',', '.');
    $stage = $stages ?? ['mean_x' => 0, 'mean_y' => 0, 'sum_x2' => 0, 'sum_y2' => 0, 'sum_xy' => 0];
    $meanX = (float) $stage['mean_x'];
    $meanY = (float) $stage['mean_y'];
    $dx = (float) $row['rank_template'] - $meanX;
    $dy = (float) $row['rank_moora'] - $meanY;
    $product = $dx * $dy;
    $absoluteRho = $analysis === null ? 0.0 : abs((float) $analysis['rho']);
    $tingkat = $absoluteRho <= 0.19 ? 'Sangat lemah'
        : ($absoluteRho <= 0.39 ? 'Lemah'
        : ($absoluteRho <= 0.59 ? 'Sedang'
        : ($absoluteRho <= 0.79 ? 'Kuat' : 'Sangat kuat')));
    $arah = $analysis === null ? '-' : ((float) $analysis['rho'] < 0 ? 'Negatif' : ((float) $analysis['rho'] > 0 ? 'Positif' : 'Tidak ada'));
@endphp
<p class="lak-modal__meta"><strong>{{ $row['name'] }}</strong> · {{ $eventName }} · Rank 5 Aspek {{ $number($row['rank_template'], 1) }} · Rank MOORA {{ $number($row['rank_moora'], 1) }} · Yi {{ number_format((float) $row['yi'], 4, ',', '.') }}</p>

@if($analysis === null)
<div class="lak-alert lak-alert--info" role="status">Perhitungan Spearman memerlukan minimal 3 peserta. Detail tahapan belum tersedia.</div>
@else
<h3 class="lak-modal__subtitle">Tahap 1 - Data dan peringkat</h3>
<div class="table-wrap" role="region" aria-label="Data dan peringkat {{ $row['name'] }}" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">Komponen</th><th scope="col" class="t-right">Nilai</th><th scope="col">Keterangan</th></tr></thead>
<tbody>
<tr><th scope="row">Rata-rata 5 Aspek (nilai X)</th><td class="t-right">{{ $number($row['template_value'], 4) }}</td><td>Jumlah C2 sampai C6 dibagi 15 materi.</td></tr>
<tr><th scope="row">Rank 5 Aspek (RXi)</th><td class="t-right">{{ $number($row['rank_template'], 1) }}</td><td>Peringkat menurun; nilai tertinggi rank 1.</td></tr>
<tr><th scope="row">Yi MOORA</th><td class="t-right">{{ number_format((float) $row['yi'], 6, ',', '.') }}</td><td>Nilai optimasi dari perhitungan MOORA.</td></tr>
<tr><th scope="row">Rank MOORA (RYi)</th><td class="t-right">{{ $number($row['rank_moora'], 1) }}</td><td>Peringkat menurun nilai Yi.</td></tr>
</tbody>
</table>
</div>
<p class="hint">Nilai yang sama memakai average rank, sehingga rank dapat berupa desimal (misalnya 2,5).</p>

<h3 class="lak-modal__subtitle">Tahap 2 - Rata-rata peringkat</h3>
<div class="table-wrap" role="region" aria-label="Rata-rata peringkat" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">Simbol</th><th scope="col" class="t-right">Nilai</th><th scope="col">Arti</th></tr></thead>
<tbody>
<tr><th scope="row">R̄X</th><td class="t-right">{{ $number($meanX, 4) }}</td><td>Rata-rata Rank 5 Aspek dari {{ $analysis['n'] }} peserta.</td></tr>
<tr><th scope="row">R̄Y</th><td class="t-right">{{ $number($meanY, 4) }}</td><td>Rata-rata Rank MOORA dari {{ $analysis['n'] }} peserta.</td></tr>
</tbody>
</table>
</div>

<h3 class="lak-modal__subtitle">Tahap 3 - Simpangan dan jumlah</h3>
<div class="table-wrap" role="region" aria-label="Simpangan peringkat {{ $row['name'] }}" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">Komponen</th><th scope="col" class="t-right">Nilai</th></tr></thead>
<tbody>
<tr><th scope="row">RXi − R̄X</th><td class="t-right">{{ $number($dx, 4) }}</td></tr>
<tr><th scope="row">RYi − R̄Y</th><td class="t-right">{{ $number($dy, 4) }}</td></tr>
<tr><th scope="row">(RXi − R̄X)(RYi − R̄Y)</th><td class="t-right">{{ $number($product, 4) }}</td></tr>
<tr><th scope="row">(RXi − R̄X)²</th><td class="t-right">{{ $number($dx ** 2, 4) }}</td></tr>
<tr><th scope="row">(RYi − R̄Y)²</th><td class="t-right">{{ $number($dy ** 2, 4) }}</td></tr>
</tbody>
</table>
</div>

<h4 class="lak-modal__subtitle">Jumlah seluruh peserta</h4>
<div class="table-wrap" role="region" aria-label="Jumlah simpangan seluruh peserta" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">Jumlah</th><th scope="col" class="t-right">Nilai</th></tr></thead>
<tbody>
<tr><th scope="row">n</th><td class="t-right">{{ $analysis['n'] }}</td></tr>
<tr><th scope="row">Σ(RXi − R̄X)(RYi − R̄Y)</th><td class="t-right">{{ $number($stage['sum_xy'], 4) }}</td></tr>
<tr><th scope="row">Σ(RXi − R̄X)²</th><td class="t-right">{{ $number($stage['sum_x2'], 4) }}</td></tr>
<tr><th scope="row">Σ(RYi − R̄Y)²</th><td class="t-right">{{ $number($stage['sum_y2'], 4) }}</td></tr>
</tbody>
</table>
</div>

<h3 class="lak-modal__subtitle">Tahap 4 - Rumus Spearman (Persamaan 2.10)</h3>
<div class="formula" role="img" aria-label="Rumus korelasi Spearman dengan average rank"><span data-katex="\rho=\frac{\sum_{i=1}^{n}(R_{Xi}-\bar R_X)(R_{Yi}-\bar R_Y)}{\sqrt{\sum_{i=1}^{n}(R_{Xi}-\bar R_X)^2\sum_{i=1}^{n}(R_{Yi}-\bar R_Y)^2}}" data-katex-display="true">rho = jumlah hasil kali simpangan / akar(jumlah kuadrat simpangan X x jumlah kuadrat simpangan Y)</span></div>
<p class="spearman-substitution">
    rho = {{ $number($stage['sum_xy'], 4) }} / √({{ $number($stage['sum_x2'], 4) }} × {{ $number($stage['sum_y2'], 4) }})
    = <strong>{{ $number($analysis['rho'], 4) }}</strong>
</p>
<p class="hint">Persamaan ini dipakai karena data peringkat dapat mengandung ties. Bentuk 1 − 6Σd²/(n(n²−1)) hanya valid tanpa ties.</p>

<h3 class="lak-modal__subtitle">Tahap 5 - Uji signifikansi dan interval</h3>
<div class="table-wrap" role="region" aria-label="Uji signifikansi Spearman" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">Ukuran</th><th scope="col" class="t-right">Nilai</th><th scope="col">Arti</th></tr></thead>
<tbody>
<tr><th scope="row">rho</th><td class="t-right">{{ $number($analysis['rho'], 4) }}</td><td>Kekuatan dan arah hubungan peringkat.</td></tr>
<tr><th scope="row">t hitung</th><td class="t-right">{{ $number($analysis['t_value'], 4) }}</td><td>Uji t dengan df = n − 2.</td></tr>
<tr><th scope="row">p-value</th><td class="t-right">{{ str_replace('.', ',', sprintf('%.2e', $analysis['p_value'])) }}</td><td>Di bawah 0,05 berarti hubungan signifikan.</td></tr>
<tr><th scope="row">CI 95%</th><td class="t-right">{{ $number($analysis['ci_low'], 4) }} sampai {{ $number($analysis['ci_high'], 4) }}</td><td>Rentang rho populasi memakai Fisher z.</td></tr>
<tr><th scope="row">rho²</th><td class="t-right">{{ $number($analysis['rho_squared'], 4) }}</td><td>Proporsi variasi peringkat yang dijelaskan.</td></tr>
</tbody>
</table>
</div>

<h3 class="lak-modal__subtitle">Tahap 6 - Interpretasi</h3>
<div class="table-wrap" role="region" aria-label="Interpretasi Spearman" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">Aspek</th><th scope="col">Hasil</th></tr></thead>
<tbody>
<tr><th scope="row">Tingkat hubungan</th><td>{{ $tingkat }}</td></tr>
<tr><th scope="row">Arah hubungan</th><td>{{ $arah }}</td></tr>
<tr><th scope="row">Kesimpulan</th><td>rho {{ $number($analysis['rho'], 4) }}, p-value {{ str_replace('.', ',', sprintf('%.2e', $analysis['p_value'])) }}. {{ $analysis['p_value'] < 0.05 ? 'Hubungan signifikan pada alpha 0,05.' : 'Hubungan tidak signifikan pada alpha 0,05.' }}</td></tr>
</tbody>
</table>
</div>
@endif

<h3 class="lak-modal__subtitle">Data pendukung</h3>
<h4 class="lak-modal__subtitle">Nilai MOORA dari Menu Ranking</h4>
<div class="table-wrap" role="region" aria-label="Nilai MOORA {{ $row['name'] }}" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">Rank</th><th scope="col" class="t-right">Yi</th><th scope="col" class="t-right">C1</th><th scope="col" class="t-right">C2</th><th scope="col" class="t-right">C3</th><th scope="col" class="t-right">C4</th><th scope="col" class="t-right">C5</th><th scope="col" class="t-right">C6</th></tr></thead>
<tbody>
<tr>
<td>{{ $number($row['stored_rank'], 0) }}</td>
<td class="t-right">{{ number_format((float) $row['yi'], 4, ',', '.') }}</td>
@foreach($criteria as $value)
<td class="t-right">{{ $number($value) }}</td>
@endforeach
</tr>
<tr>
<th scope="row" colspan="2">Keterangan</th>
<td colspan="6">C1 Ketidakhadiran · C2 Pretest · C3 Keaktifan · C4 Etika · C5 Pemahaman · C6 Posttest</td>
</tr>
</tbody>
</table>
</div>

<h4 class="lak-modal__subtitle">Rata-rata 5 Aspek Excel</h4>
@if($excel === null)
<div class="lak-alert lak-alert--info" role="status">Snapshot Excel tidak tersedia untuk kegiatan ini.</div>
@else
<div class="table-wrap" role="region" aria-label="Rata-rata 5 aspek Excel {{ $row['name'] }}" tabindex="0">
<table class="lak-table">
<thead><tr>
@foreach($benefitLabels as $index => $label)
<th scope="col" class="t-right">C{{ $index + 2 }} {{ $label }}</th>
@endforeach
<th scope="col" class="t-right">Total 5 Aspek</th>
<th scope="col" class="t-right">Rata-rata per Materi</th>
</tr></thead>
<tbody>
<tr>
@foreach($excelAspects as $value)
<td class="t-right">{{ $number($value) }}</td>
@endforeach
<td class="t-right">{{ $number($excelTotal) }}</td>
<td class="t-right">{{ $number($excelTotal === null ? null : $excelTotal / 15, 4) }}</td>
</tr>
</tbody>
</table>
</div>
@endif

<h4 class="lak-modal__subtitle">Nilai 15 Materi dari Excel</h4>
@if($materials === [])
<div class="lak-alert lak-alert--info" role="status">Data materi belum tersedia untuk peserta ini.</div>
@else
<div class="table-wrap" role="region" aria-label="Nilai 15 materi {{ $row['name'] }}" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">No</th><th scope="col">Materi</th><th scope="col">Hadir</th><th scope="col" class="t-right">C2</th><th scope="col" class="t-right">C3</th><th scope="col" class="t-right">C4</th><th scope="col" class="t-right">C5</th><th scope="col" class="t-right">C6</th><th scope="col" class="t-right">Total</th></tr></thead>
<tbody>
@foreach($materials as $material)
<tr>
<td>{{ $material['sequence'] }}</td>
<th scope="row">{{ $material['name'] }}</th>
<td>{{ $material['attendance'] }}</td>
<td class="t-right">{{ $number($material['pretest']) }}</td>
<td class="t-right">{{ $number($material['activity']) }}</td>
<td class="t-right">{{ $number($material['ethics']) }}</td>
<td class="t-right">{{ $number($material['understanding']) }}</td>
<td class="t-right">{{ $number($material['posttest']) }}</td>
<td class="t-right">{{ $number($material['total']) }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>
@endif
