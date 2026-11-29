@php
    $criteria = $row['criteria'];
    $normalized = $row['normalized'];
    $weighted = $row['weighted'];
    $divisors = json_decode((string) $run->divisors, true) ?: [];
    $weights = json_decode((string) $run->weights, true) ?: [];
    $excel = $row['detail']['excel_criteria'] ?? null;
    $materials = $row['detail']['materials'] ?? [];
    $labels = ['Ketidakhadiran', 'Pretest', 'Keaktifan', 'Etika', 'Pemahaman', 'Posttest'];
    $number = fn ($value, int $places = 2): string => $value === null ? '-' : number_format((float) $value, $places, ',', '.');
@endphp
<p class="lak-modal__meta"><strong>{{ $row['name'] }}</strong> · Rank MOORA {{ $row['rank_moora'] === null ? '-' : $number($row['rank_moora'], 1) }} · Yi {{ number_format((float) $row['yi'], 10, ',', '.') }}</p>

<h3 class="lak-modal__subtitle">Total Aspek: Excel dan Web</h3>
@if($excel === null)
<div class="lak-alert lak-alert--info" role="status">Snapshot Excel tidak tersedia untuk kegiatan ini. Nilai web tetap ditampilkan.</div>
@endif
<div class="table-wrap" role="region" aria-label="Total aspek Excel dan web untuk {{ $row['name'] }}" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">Kriteria</th><th scope="col">Jenis</th><th scope="col" class="t-right">Excel</th><th scope="col" class="t-right">Web</th><th scope="col" class="t-right">Selisih</th></tr></thead>
<tbody>
@foreach($criteria as $index => $value)
<tr>
<th scope="row">C{{ $index + 1 }} · {{ $labels[$index] }}</th>
<td>{{ $index === 0 ? 'Cost' : 'Benefit' }}</td>
<td class="t-right">{{ $excel === null ? '-' : $number($excel[$index] ?? null) }}</td>
<td class="t-right">{{ $number($value) }}</td>
<td class="t-right">{{ $excel === null ? '-' : $number((float) $value - (float) ($excel[$index] ?? 0)) }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>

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

<h3 class="lak-modal__subtitle">Rumus Perhitungan</h3>
@foreach($rumus as [$formula, $fallback])
<div class="formula" role="img" aria-label="{{ $fallback }}"><span data-katex="{{ $formula }}" data-katex-display="true">{{ $fallback }}</span></div>
@endforeach

<h3 class="lak-modal__subtitle">Substitusi Nilai per Kriteria</h3>
<div class="table-wrap" role="region" aria-label="Substitusi nilai kriteria {{ $row['name'] }}" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">Kriteria</th><th scope="col">Jenis</th><th scope="col" class="t-right">x<sub>ij</sub></th><th scope="col" class="t-right">D<sub>j</sub></th><th scope="col" class="t-right">x*<sub>ij</sub></th><th scope="col" class="t-right">w<sub>j</sub></th><th scope="col" class="t-right">v<sub>ij</sub></th></tr></thead>
<tbody>
@foreach($criteria as $index => $value)
<tr>
<th scope="row">C{{ $index + 1 }} · {{ $labels[$index] }}</th>
<td>{{ $index === 0 ? 'Cost' : 'Benefit' }}</td>
<td class="t-right">{{ $number($value, 2) }}</td>
<td class="t-right">{{ $number($divisors[$index] ?? null, 8) }}</td>
<td class="t-right">{{ $number($normalized[$index] ?? null, 8) }}</td>
<td class="t-right">{{ $number(($weights[$index] ?? 0) * 100, 0) }}%</td>
<td class="t-right">{{ $number($weighted[$index] ?? null, 8) }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>
<p class="hint">Yi = jumlah v C2 sampai C6 dikurangi v C1. Semakin besar Yi, semakin tinggi peringkat MOORA.</p>
