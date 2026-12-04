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
<thead><tr><th scope="col">No</th><th scope="col">Nama</th><th scope="col">Nilai 5 Aspek</th><th scope="col">Rank 5 Aspek</th><th scope="col">Yi MOORA</th><th scope="col">Rank MOORA</th><th scope="col">d</th><th scope="col">d kuadrat</th><th scope="col">Detail</th></tr></thead>
<tbody>
@foreach($listing as $row)
<tr>
<td>{{ number_format((int) $row['no'], 0, ',', '.') }}</td>
<th scope="row">{{ $row['name'] }}</th>
<td>{{ $decimal((float) $row['template_value'], 4) }}</td>
<td>{{ $rank($row['rank_template']) }}</td>
<td>{{ $decimal((float) $row['yi'], 4) }}</td>
<td>{{ $rank($row['rank_moora']) }}</td>
<td>{{ $delta($row['d']) }}</td>
<td>{{ $delta($row['d2']) }}</td>
<td><button type="button" class="lak-btn lak-btn--outlined lak-btn--sm" data-modal-open="spearman-detail-{{ $row['event_participant_id'] }}" aria-label="Lihat detail {{ $row['name'] }}"><md-icon aria-hidden="true">visibility</md-icon>Detail</button><template id="spearman-detail-{{ $row['event_participant_id'] }}">@include('partials.spearman-detail-template', ['row' => $row, 'eventName' => $event->name])</template></td>
</tr>
@endforeach
</tbody>
</table>
</div>
</section>
@include('table-pagination')
@endif

<section class="lak-card" aria-labelledby="spearman-main-title">
<div class="lak-card__head">
<h2 class="lak-card__title" id="spearman-main-title">Spearman 5 Aspek vs MOORA</h2>
<p class="subtitle">{{ $event->name }} · <span class="lak-badge lak-badge--{{ $runStatusClass }}">{{ $runStatusLabel }}</span></p>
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
<p class="lak-metric__note">pasangan peringkat yang dibandingkan</p>
</section>
<section class="lak-card lak-metric">
<p class="lak-metric__label">Koefisien Spearman</p>
<p class="lak-metric__value">{{ $decimal((float) $analysis['rho'], 4) }}</p>
<p class="lak-metric__note">+1 searah, -1 berlawanan</p>
</section>
<section class="lak-card lak-metric">
<p class="lak-metric__label">p-value</p>
<p class="lak-metric__value">{{ $scientific((float) $analysis['p_value']) }}</p>
<p class="lak-metric__note">di bawah 0,05 dianggap signifikan</p>
</section>
<section class="lak-card lak-metric lak-metric--ci">
<p class="lak-metric__label">95% CI</p>
<p class="lak-metric__value">{{ $decimal((float) $analysis['ci_low'], 4) }} sampai {{ $decimal((float) $analysis['ci_high'], 4) }}</p>
<p class="lak-metric__note">rentang rho populasi (Fisher z)</p>
</section>
<section class="lak-card lak-metric">
<p class="lak-metric__label">rho kuadrat</p>
<p class="lak-metric__value">{{ $decimal((float) $analysis['rho_squared'], 2) }}</p>
<p class="lak-metric__note">{{ $decimal((float) $analysis['rho_squared'] * 100, 2) }}% variasi peringkat dijelaskan</p>
</section>
</div>

<section class="lak-card spearman-help" aria-labelledby="spearman-help-title">
<h2 class="lak-card__title" id="spearman-help-title">Arti angka ringkasan</h2>
<dl class="spearman-help__list">
<div><dt>Jumlah peserta</dt><dd>Banyak pasangan peringkat 5 aspek dan MOORA yang dibandingkan. Semakin besar n, semakin stabil perkiraan hubungan.</dd></div>
<div><dt>Koefisien Spearman (rho)</dt><dd>Ukuran arah dan kekuatan hubungan urutan, dari -1 sampai +1. Nilai +1 berarti urutan sama, -1 berarti urutan terbalik, 0 berarti tidak ada hubungan monotonik.</dd></div>
<div><dt>p-value</dt><dd>Peluang memperoleh hubungan sekuat ini bila sebenarnya tidak ada hubungan. Nilai di bawah 0,05 biasanya dianggap signifikan.</dd></div>
<div><dt>95% CI</dt><dd>Rentang nilai rho populasi yang masih mungkin. Dihitung dengan transformasi Fisher z. Bila rentang memuat nol, hasil belum cukup kuat.</dd></div>
<div><dt>rho kuadrat</dt><dd>Proporsi variasi peringkat MOORA yang dapat dijelaskan oleh peringkat 5 aspek. Nilai 0,55 berarti sekitar 55% variasi peringkat dijelaskan.</dd></div>
</dl>
</section>

<div class="lak-alert lak-alert--info" role="status">
<p>rho {{ $decimal((float) $analysis['rho'], 4) }} untuk {{ number_format((int) $analysis['n'], 0, ',', '.') }} peserta. Spearman mengukur kesamaan urutan peringkat, bukan akurasi nilai.</p>
</div>

<section class="lak-card" aria-labelledby="spearman-scatter-title">
<h2 class="lak-card__title" id="spearman-scatter-title">Sebaran peringkat</h2>
<p class="subtitle">Setiap titik mewakili satu peserta: sumbu X Rank 5 Aspek, sumbu Y Rank MOORA. Garis putus-putus menandai rank yang identik. Titik dekat garis berarti kedua urutan sepakat; titik jauh berarti urutannya berbeda.</p>
<p class="spearman-chart-hint">Arahkan kursor ke titik untuk melihat nama, kedua rank, dan selisih rank. Arahkan ke garis putus-putus untuk penjelasan garis.</p>
<div class="spearman-chart-wrap" tabindex="0" role="region" aria-label="Diagram sebar peringkat kegiatan {{ $event->name }}">
{!! $scatter !!}
</div>
</section>

<section class="lak-card" aria-labelledby="spearman-histogram-title">
<h2 class="lak-card__title" id="spearman-histogram-title">Distribusi selisih peringkat</h2>
<p class="subtitle">Setiap batang mewakili satu selang selisih absolut |Rank 5 Aspek − Rank MOORA|. Batang di kiri berarti selisih kecil dan urutan lebih sepakat; batang di kanan berarti selisih besar.</p>
<p class="spearman-chart-hint">Arahkan kursor ke batang untuk melihat rentang selisih dan jumlah peserta.</p>
<div class="spearman-chart-wrap" tabindex="0" role="region" aria-label="Histogram selisih peringkat kegiatan {{ $event->name }}">
{!! $histogram !!}
</div>
</section>
@endif

<dialog class="lak-modal" id="spearman-detail-modal" aria-labelledby="spearman-detail-modal-title" data-modal>
<div class="lak-modal__head"><h2 class="lak-modal__title" id="spearman-detail-modal-title">Detail nilai peserta</h2><button type="button" class="app-icon-btn" data-modal-close aria-label="Tutup detail"><md-icon aria-hidden="true">close</md-icon></button></div>
<div class="lak-modal__body" data-modal-body></div>
</dialog>
@endif
@endsection
