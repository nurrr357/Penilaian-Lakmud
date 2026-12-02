@php
    // Isi modal detail perhitungan, dipakai tabel Snapshot Peserta (halaman Perhitungan)
    // dan tabel Peringkat MOORA (halaman Hasil). Dibagi jadi satu sumber agar kedua tabel
    // tidak pernah berbeda isi. Variabel yang wajib ada: $result, $run, $rumusHasil.
    $criteria = json_decode($result->criteria, true);
    $normal = json_decode($result->normalized, true);
    $weighted = json_decode($result->weighted, true);
    $divisors = json_decode($run->divisors, true);
    $weights = json_decode($run->weights, true);
    $namaKriteria = ['Ketidakhadiran', 'Pretest', 'Keaktifan', 'Etika', 'Pemahaman', 'Posttest'];
    $materialRows = isset($active) && $active->isNotEmpty() && isset($inputs) ? $active : collect();
@endphp
<p class="lak-modal__meta">{{ $result->participant_name }} · Ranking {{ $result->rank }} · Y_i = {{ number_format((float)$result->yi,4,',','.') }}</p>

<h3 class="lak-modal__subtitle">Proses Perhitungan MOORA</h3>

<h4 class="lak-modal__subtitle">A. Membentuk Matriks Keputusan</h4>
<p>Matriks keputusan dibentuk dari hasil rekap 15 materi menjadi enam kriteria. C1 adalah total ketidakhadiran bertipe cost, sedangkan C2 sampai C6 bertipe benefit.</p>

<h5 class="lak-modal__subtitle">Nilai 15 Materi</h5>
@if($materialRows->isEmpty())
<div class="lak-alert lak-alert--info" role="status">Data 15 materi belum tersedia untuk peserta ini.</div>
@else
<div class="table-wrap" role="region" aria-label="Nilai 15 materi {{ $result->participant_name }}" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">No</th><th scope="col">Materi</th><th scope="col">Hadir</th><th scope="col" class="t-right">C2</th><th scope="col" class="t-right">C3</th><th scope="col" class="t-right">C4</th><th scope="col" class="t-right">C5</th><th scope="col" class="t-right">C6</th><th scope="col" class="t-right">Total</th></tr></thead>
<tbody>
@foreach($materialRows as $material)
@php
    $input = $inputs->get($result->event_participant_id.':'.$material->id);
    $values = [$input?->pretest, $input?->activity, $input?->ethics, $input?->understanding, $input?->posttest];
    $total = array_sum(array_map(fn ($value): float => (float) ($value ?? 0), $values));
@endphp
<tr>
<td>{{ $material->sequence }}</td>
<th scope="row">{{ $material->name }}</th>
<td>{{ $input?->attendance === 'present' ? 'Hadir' : ($input?->attendance === 'absent' ? 'Tidak hadir' : '-') }}</td>
@foreach($values as $value)
<td class="t-right">{{ $value === null ? '-' : number_format((float) $value, 2, ',', '.') }}</td>
@endforeach
<td class="t-right">{{ number_format($total, 2, ',', '.') }}</td>
</tr>
@endforeach
</tbody>
</table>
</div>
@endif

<h5 class="lak-modal__subtitle">Rekap Enam Kriteria</h5>
<div class="table-wrap" role="region" aria-label="Matriks keputusan MOORA {{ $result->participant_name }}" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">Kriteria</th><th scope="col">Jenis</th><th scope="col" class="t-right">x<sub>ij</sub></th></tr></thead>
<tbody>
@foreach($criteria as $i => $nilai)
<tr><th scope="row">C{{ $i+1 }} · {{ $namaKriteria[$i] }}</th><td>{{ $i === 0 ? 'Cost' : 'Benefit' }}</td><td class="t-right">{{ number_format((float)$nilai,2,',','.') }}</td></tr>
@endforeach
</tbody>
</table>
</div>

<h4 class="lak-modal__subtitle">B. Normalisasi, Pembobotan, dan Optimasi</h4>
@foreach($rumusHasil as [$formula,$fallback])
<div class="formula" role="img" aria-label="{{ $fallback }}"><span data-katex="{{ $formula }}" data-katex-display="true">{{ $fallback }}</span></div>
@endforeach
<p><span data-katex="Y_i^{+}">Y_i^+</span> = <strong>{{ number_format((float)$result->benefit_total,4,',','.') }}</strong> · <span data-katex="Y_i^{-}">Y_i^-</span> = <strong>{{ number_format((float)$result->cost_total,4,',','.') }}</strong> · <span data-katex="Y_i">Y_i</span> = <strong>{{ number_format((float)$result->yi,4,',','.') }}</strong>. Nilai Y_i dihitung tanpa pembulatan sebelum perbandingan.</p>
<p class="hint"><strong>Keterangan:</strong> <span data-katex="x_{ij}">x_ij</span> = nilai awal kriteria ke-j pada alternatif ke-i; <span data-katex="D_j">D_j</span> = akar jumlah kuadrat seluruh nilai kriteria ke-j; <span data-katex="x_{ij}^{*}">x*_ij</span> = nilai normalisasi; <span data-katex="w_j">w_j</span> = bobot kriteria ke-j; <span data-katex="v_{ij}">v_ij</span> = nilai terbobot; <span data-katex="Y_i^{+}">Y_i^+</span> = total nilai benefit; <span data-katex="Y_i^{-}">Y_i^-</span> = total nilai cost; <span data-katex="Y_i">Y_i</span> = nilai optimasi akhir. C1 adalah cost dan C2 sampai C6 adalah benefit.</p>

<h5 class="lak-modal__subtitle">Substitusi Nilai x<sub>ij</sub>, D<sub>j</sub>, x*<sub>ij</sub>, dan v<sub>ij</sub> per Kriteria</h5>
<div class="table-wrap" role="region" aria-label="Substitusi nilai x_ij, D_j, x*_ij, dan v_ij per kriteria untuk {{ $result->participant_name }}" tabindex="0">
<table class="lak-table">
<thead><tr><th scope="col">Kriteria (j)</th><th scope="col">Jenis Atribut</th><th scope="col" class="t-right"><span data-katex="x_{ij}">x_ij</span></th><th scope="col" class="t-right"><span data-katex="D_j">D_j</span></th><th scope="col" class="t-right"><span data-katex="x_{ij}^{*}">x*_ij</span></th><th scope="col" class="t-right"><span data-katex="w_j">w_j</span></th><th scope="col" class="t-right"><span data-katex="v_{ij}">v_ij</span></th></tr></thead>
<tbody>
@foreach($criteria as $i => $nilai)
<tr><th scope="row">C{{ $i+1 }}</th><td>{{ $i === 0 ? 'Cost' : 'Benefit' }} · {{ $namaKriteria[$i] }}</td><td class="t-right">{{ number_format((float)$nilai,2,',','.') }}</td><td class="t-right">{{ number_format((float)$divisors[$i],8,',','.') }}</td><td class="t-right">{{ number_format((float)$normal[$i],8,',','.') }}</td><td class="t-right">{{ number_format((float)$weights[$i]*100,0,',','.') }}%</td><td class="t-right">{{ number_format((float)$weighted[$i],8,',','.') }}</td></tr>
@endforeach
</tbody>
</table>
</div>

<h4 class="lak-modal__subtitle">C. Perangkingan Peserta</h4>
<p>Nilai optimasi peserta ini adalah <span data-katex="Y_i">Y_i</span> = <strong>{{ number_format((float)$result->yi,4,',','.') }}</strong>, sehingga berada pada peringkat <strong>{{ $result->rank }}</strong> dari <strong>{{ $run->alternative_count }}</strong> peserta. Peserta diurutkan berdasarkan nilai Yi dari terbesar ke terkecil.</p>

<h4 class="lak-modal__subtitle">D. Penelusuran dan Verifikasi</h4>
<p>Tabel nilai 15 materi, rekap enam kriteria, substitusi nilai, normalisasi, pembobotan, dan nilai optimasi ditampilkan per tahap. Dengan demikian, setiap angka pada hasil akhir dapat ditelusuri kembali ke nilai kriteria dan bobot yang digunakan.</p>
