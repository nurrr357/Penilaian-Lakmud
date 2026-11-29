@php
    $excel = $row['detail']['excel_criteria'] ?? null;
    $materials = $row['detail']['materials'] ?? [];
    $labels = ['Pretest', 'Keaktifan', 'Etika', 'Pemahaman', 'Posttest'];
    $excelAspects = $excel === null ? [] : array_slice($excel, 1, 5);
    $excelTotal = $excelAspects === [] ? null : array_sum($excelAspects);
    $number = fn ($value, int $places = 2): string => $value === null ? '-' : number_format((float) $value, $places, ',', '.');
@endphp
<p class="lak-modal__meta"><strong>{{ $row['name'] }}</strong> · Rank 5 Aspek {{ $number($row['rank_template'], 1) }} · Rank MOORA {{ $number($row['rank_moora'], 1) }} · Yi {{ number_format((float) $row['yi'], 10, ',', '.') }}</p>

<h3 class="lak-modal__subtitle">Rumus Spearman</h3>
<div class="formula" role="img" aria-label="Rumus korelasi Spearman rank"><span data-katex="\rho_s=1-\frac{6\sum d_i^2}{n(n^2-1)}" data-katex-display="true">rho_s = 1 - 6 sum d_i^2 / (n(n^2 - 1))</span></div>
<p>Rata-rata 5 Aspek: <strong>{{ $number($row['template_value'], 4) }}</strong> · d = {{ $number($row['d'], 1) }} · d² = {{ $number($row['d2'], 1) }}</p>

<h3 class="lak-modal__subtitle">Nilai 5 Aspek Excel</h3>
@if($excel === null)
<div class="lak-alert lak-alert--info" role="status">Snapshot Excel tidak tersedia untuk kegiatan ini.</div>
@else
<div class="table-wrap" role="region" aria-label="Nilai 5 aspek Excel {{ $row['name'] }}" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">Aspek</th><th scope="col" class="t-right">Nilai Excel</th></tr></thead>
<tbody>
@foreach($labels as $index => $label)
<tr><th scope="row">C{{ $index + 2 }} · {{ $label }}</th><td class="t-right">{{ $number($excelAspects[$index] ?? null) }}</td></tr>
@endforeach
<tr><th scope="row">Total 5 Aspek</th><td class="t-right">{{ $number($excelTotal) }}</td></tr>
<tr><th scope="row">Rata-rata per Materi</th><td class="t-right">{{ $number($excelTotal === null ? null : $excelTotal / 15, 4) }}</td></tr>
</tbody>
</table>
</div>
@endif

<h3 class="lak-modal__subtitle">Nilai 15 Materi dari Excel</h3>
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
