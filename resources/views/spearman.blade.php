@extends('layout')
@section('content')
@php
    $decimal = fn (float $value, int $places): string => number_format($value, $places, ',', '.');
    $trimmed = function (float $value, int $places) use ($decimal): string {
        $text = rtrim(rtrim($decimal($value, $places), '0'), ',');

        return $text === '-0' ? '0' : $text;
    };
    $rank = fn ($value): string => $value === null ? '-' : $trimmed((float) $value, 1);
    $delta = fn ($value): string => $value === null ? '-' : $trimmed((float) $value, 2);
    $scientific = fn (float $value): string => str_replace('.', ',', sprintf('%.2e', $value));
    $deltaValue = fn (float $value): string => abs($value) < 1e-12 ? '0' : $scientific($value);
    $runStatus = $run?->status;
    $runStatusLabel = match ($runStatus) {
        'valid' => 'Valid',
        'locked' => 'Final',
        default => 'Arsip',
    };
    $runStatusClass = match ($runStatus) {
        'valid' => 'active',
        'locked' => 'finalized',
        default => 'archived',
    };
@endphp
<div class="page-header">
<div>
<h1>Evaluasi Spearman</h1>
<p class="subtitle">@if($event){{ $event->name }} · @endif Template 5 Aspek vs MOORA 6 Kriteria</p>
</div>
</div>

@if($events->isNotEmpty())
<form method="get" action="/evaluasi-spearman" class="lak-filter-bar" aria-label="Pilih kegiatan">
<div class="lak-field"><label for="event_id">Kegiatan</label><select class="lak-input" id="event_id" name="event_id">@foreach($events as $option)<option value="{{ $option->id }}" @selected($event && $event->id === $option->id)>{{ $option->name }}</option>@endforeach</select></div>
<button type="submit" class="lak-btn lak-btn--outlined">Tampilkan</button>
</form>
@endif

@if(!$event)
<section class="lak-card" aria-labelledby="spearman-empty-title">
<h2 class="lak-card__title" id="spearman-empty-title">Belum ada hasil MOORA</h2>
<p>Halaman ini menampilkan evaluasi Spearman untuk kegiatan yang sudah memiliki hasil perhitungan MOORA. Jalankan perhitungan pada menu Perhitungan terlebih dahulu.</p>
</section>
@elseif(!$run)
<section class="lak-card" aria-labelledby="spearman-empty-title">
<h2 class="lak-card__title" id="spearman-empty-title">Belum ada hasil MOORA untuk kegiatan ini.</h2>
<p>Evaluasi Spearman memerlukan hasil perhitungan MOORA. Buka menu Perhitungan, lengkapi input peserta, lalu jalankan Hitung MOORA.</p>
<div class="lak-form__actions"><a class="lak-btn lak-btn--filled" href="/perhitungan?event_id={{ $event->id }}"><md-icon aria-hidden="true">calculate</md-icon>Buka perhitungan</a></div>
</section>
@else
<section class="lak-card" aria-labelledby="spearman-main-title">
<div class="lak-card__head">
<h2 class="lak-card__title" id="spearman-main-title">Spearman 5 Aspek vs MOORA</h2>
<p class="subtitle">{{ $event->name }} · run #{{ $run->id }} · <span class="lak-badge lak-badge--{{ $runStatusClass }}">{{ $runStatusLabel }}</span></p>
</div>
<p class="subtitle">Rank nilai rata-rata C2 sampai C6 dibandingkan dengan rank Yi MOORA. Spearman mengukur kesamaan urutan peringkat, bukan akurasi nilai.</p>
</section>

@if($runStatus !== 'valid' && $runStatus !== 'locked')
<div class="lak-alert lak-alert--warning" role="status">
<p>Hasil ini berasal dari run arsip karena input kegiatan berubah. Hitung ulang MOORA sebelum memakai angka Spearman.</p>
<p><a href="/hasil?event_id={{ $event->id }}">Buka Hasil Perangkingan</a></p>
</div>
@endif

@if($analysis === null)
@if($resultCount > 0)
<div class="lak-alert lak-alert--info" role="status">
<p>Minimal 3 peserta diperlukan untuk menghitung Spearman. Hasil saat ini {{ number_format($resultCount, 0, ',', '.') }} peserta.</p>
</div>
@endif
@else
<div class="lak-metric-grid">
<section class="lak-card lak-metric">
<p class="lak-metric__label">Jumlah peserta</p>
<p class="lak-metric__value">{{ number_format((int) $analysis['n'], 0, ',', '.') }}</p>
<p class="lak-metric__note">pasangan peringkat</p>
</section>
<section class="lak-card lak-metric">
<p class="lak-metric__label">Koefisien Spearman</p>
<p class="lak-metric__value">{{ $decimal((float) $analysis['rho'], 4) }}</p>
<p class="lak-metric__note">skala -1 sampai 1</p>
</section>
<section class="lak-card lak-metric">
<p class="lak-metric__label">p-value</p>
<p class="lak-metric__value">{{ $scientific((float) $analysis['p_value']) }}</p>
<p class="lak-metric__note">hubungan tidak nol</p>
</section>
<section class="lak-card lak-metric">
<p class="lak-metric__label">95% CI</p>
<p class="lak-metric__value">{{ $decimal((float) $analysis['ci_low'], 4) }} sampai {{ $decimal((float) $analysis['ci_high'], 4) }}</p>
<p class="lak-metric__note">batas bawah dan batas atas (Fisher z)</p>
</section>
<section class="lak-card lak-metric">
<p class="lak-metric__label">rho kuadrat</p>
<p class="lak-metric__value">{{ $decimal((float) $analysis['rho_squared'], 2) }}</p>
<p class="lak-metric__note">{{ $decimal((float) $analysis['rho_squared'] * 100, 2) }}% variasi peringkat</p>
</section>
</div>

<div class="lak-alert lak-alert--info" role="status">
<p>rho {{ $decimal((float) $analysis['rho'], 4) }} untuk {{ number_format((int) $analysis['n'], 0, ',', '.') }} peserta. Spearman mengukur kesamaan urutan peringkat, bukan akurasi nilai.</p>
</div>

<section class="lak-card" aria-labelledby="spearman-scatter-title">
<h2 class="lak-card__title" id="spearman-scatter-title">Sebaran peringkat</h2>
<p class="subtitle">Rank 5 Aspek dibanding Rank MOORA. Garis putus-putus menandai peringkat identik.</p>
<div class="spearman-chart-wrap" tabindex="0" role="region" aria-label="Diagram sebar peringkat kegiatan {{ $event->name }}">
{!! $scatter !!}
</div>
</section>

<section class="lak-card" aria-labelledby="spearman-histogram-title">
<h2 class="lak-card__title" id="spearman-histogram-title">Distribusi selisih peringkat</h2>
<p class="subtitle">Selisih absolut Rank 5 Aspek dan Rank MOORA per peserta, dikelompokkan dalam 10 selang.</p>
<div class="spearman-chart-wrap" tabindex="0" role="region" aria-label="Histogram selisih peringkat kegiatan {{ $event->name }}">
{!! $histogram !!}
</div>
</section>
@endif

<p class="muted">Pencarian mencakup nama peserta.</p>
@include('table-filter')
@if($q !== '' && $listing->total() === 0)
<div class="lak-alert lak-alert--info" role="status">Tidak ada data sesuai pencarian. Ubah kata pencarian.</div>
@elseif($listing->total() === 0)
<div class="lak-alert lak-alert--info" role="status">Belum ada hasil peserta pada perhitungan MOORA ini.</div>
@else
<section class="lak-card" aria-labelledby="spearman-table-title">
<div class="lak-card__head">
<h2 class="lak-card__title" id="spearman-table-title">Rincian peringkat per peserta</h2>
<p class="subtitle">{{ number_format($listing->total(), 0, ',', '.') }} baris</p>
</div>
<div class="table-wrap" tabindex="0" role="region" aria-label="Rincian peringkat Spearman per peserta">
<table class="lak-table">
<caption class="visually-hidden">Nilai 5 Aspek, rank 5 Aspek, Yi MOORA, rank MOORA, selisih peringkat, dan selisih kuadrat per peserta</caption>
<thead><tr><th scope="col">No</th><th scope="col">Nama</th><th scope="col">Nilai 5 Aspek</th><th scope="col">Rank 5 Aspek</th><th scope="col">Yi MOORA</th><th scope="col">Rank MOORA</th><th scope="col">d</th><th scope="col">d kuadrat</th></tr></thead>
<tbody>
@foreach($listing as $row)
<tr>
<td>{{ number_format((int) $row['no'], 0, ',', '.') }}</td>
<th scope="row">{{ $row['name'] }}</th>
<td>{{ $decimal((float) $row['template_value'], 4) }}</td>
<td>{{ $rank($row['rank_template']) }}</td>
<td>{{ $decimal((float) $row['yi'], 8) }}</td>
<td>{{ $rank($row['rank_moora']) }}</td>
<td>{{ $delta($row['d']) }}</td>
<td>{{ $delta($row['d2']) }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>
</section>
@include('table-pagination')
@endif

<section class="lak-card" aria-labelledby="spearman-validation-title">
<h2 class="lak-card__title" id="spearman-validation-title">Validasi Excel vs Web</h2>
@if($comparison === null)
<div class="lak-alert lak-alert--info" role="status">Snapshot Excel belum tersedia untuk kegiatan ini.</div>
@elseif($comparison['total'] === 0)
<div class="lak-alert lak-alert--info" role="status">Belum ada peserta yang bisa dibandingkan pada perhitungan ini.</div>
@elseif($comparison['compared'] === 0)
<div class="lak-alert lak-alert--warning" role="status">Belum ada peserta dengan snapshot Excel dan hasil web yang lengkap. {{ number_format((int) $comparison['missing_results'], 0, ',', '.') }} peserta tanpa hasil web dan {{ number_format((int) $comparison['missing_snapshots'], 0, ',', '.') }} peserta tanpa snapshot Excel.</div>
@else
<p class="subtitle">Snapshot Excel MOORA dibanding hasil web terbaru. {{ number_format((int) $comparison['compared'], 0, ',', '.') }} dari {{ number_format((int) $comparison['total'], 0, ',', '.') }} peserta punya data lengkap.</p>
@if($comparison['missing_results'] > 0 || $comparison['missing_snapshots'] > 0)
<div class="lak-alert lak-alert--warning" role="status">{{ number_format((int) $comparison['missing_results'], 0, ',', '.') }} peserta tanpa hasil web dan {{ number_format((int) $comparison['missing_snapshots'], 0, ',', '.') }} peserta tanpa snapshot Excel. Baris tanpa pasangan tidak dihitung.</div>
@endif
<div class="lak-metric-grid">
<section class="lak-card lak-metric">
<p class="lak-metric__label">Peserta dibandingkan</p>
<p class="lak-metric__value">{{ number_format((int) $comparison['compared'], 0, ',', '.') }}</p>
<p class="lak-metric__note">dari {{ number_format((int) $comparison['total'], 0, ',', '.') }} peserta kegiatan</p>
</section>
<section class="lak-card lak-metric">
<p class="lak-metric__label">Kriteria cocok</p>
<p class="lak-metric__value">{{ number_format((int) $comparison['compared'] - (int) $comparison['criteria_mismatches'], 0, ',', '.') }}</p>
<p class="lak-metric__note">{{ number_format((int) $comparison['criteria_mismatches'], 0, ',', '.') }} selisih dari {{ number_format((int) $comparison['compared'], 0, ',', '.') }} peserta</p>
</section>
<section class="lak-card lak-metric">
<p class="lak-metric__label">Rank cocok</p>
<p class="lak-metric__value">{{ $comparison['rank_match_percent'] === null ? '-' : $decimal((float) $comparison['rank_match_percent'], 2).'%' }}</p>
<p class="lak-metric__note">{{ number_format((int) $comparison['compared'] - (int) $comparison['rank_mismatches'], 0, ',', '.') }} dari {{ number_format((int) $comparison['compared'], 0, ',', '.') }} peserta</p>
</section>
<section class="lak-card lak-metric">
<p class="lak-metric__label">Max ΔYi</p>
<p class="lak-metric__value">{{ $deltaValue((float) $comparison['max_yi_delta']) }}</p>
<p class="lak-metric__note">selisih Yi terbesar</p>
</section>
</div>
@if($comparison['rows'] !== [])
<div class="table-wrap" tabindex="0" role="region" aria-label="Selisih terbesar hasil Excel dan web">
<table class="lak-table">
<caption class="visually-hidden">Dua puluh baris dengan selisih terbesar atau pasangan data yang tidak lengkap</caption>
<thead><tr><th scope="col">Nama</th><th scope="col">Rank Excel</th><th scope="col">Rank Web</th><th scope="col">Yi Excel</th><th scope="col">Yi Web</th><th scope="col">Delta Yi</th><th scope="col">Delta normalisasi</th><th scope="col">Kriteria</th></tr></thead>
<tbody>
@foreach($comparison['rows'] as $row)
<tr>
<th scope="row">{{ $row['name'] }}</th>
<td>{{ $row['rank_excel'] === null ? '-' : number_format((int) $row['rank_excel'], 0, ',', '.') }}</td>
<td>{{ $row['rank_web'] === null ? '-' : number_format((int) $row['rank_web'], 0, ',', '.') }}</td>
<td>{{ $row['yi_excel'] === null ? '-' : $decimal((float) $row['yi_excel'], 8) }}</td>
<td>{{ $row['yi_web'] === null ? '-' : $decimal((float) $row['yi_web'], 8) }}</td>
<td>{{ $row['has_snapshot'] && $row['has_result'] ? $deltaValue(abs((float) $row['yi_excel'] - (float) $row['yi_web'])) : '-' }}</td>
<td>{{ $row['has_snapshot'] && $row['has_result'] ? $deltaValue((float) $row['max_normalized_delta']) : '-' }}</td>
<td>{{ $row['has_snapshot'] && $row['has_result'] ? ($row['criteria_match'] ? 'Cocok' : 'Berbeda') : 'Tidak ada' }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>
@endif
@endif
</section>
@endif
@endsection
