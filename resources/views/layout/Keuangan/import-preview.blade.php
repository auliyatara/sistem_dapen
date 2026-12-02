@php
    $selectable = array_filter($plan['rows'], fn($row) => !$row['error'] && $row['changed']);
    $display = function ($value, $unit) {
        if ($value === null) return 'Belum ada';
        $parts = explode('.', (string) $value, 2);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $parts[0]);
        $fraction = rtrim($parts[1] ?? '', '0');
        return ($unit === 'Rp' ? 'Rp ' : '').$whole.($fraction !== '' ? ','.$fraction : '').($unit === '%' ? '%' : '');
    };
@endphp
<div class="mb-3 fw-bold">Preview tahun {{ $plan['year'] }} · {{ count($plan['rows']) }} nilai terbaca · {{ count($selectable) }} perubahan dapat dipilih</div>
@if($plan['ignored'])
    <details class="alert alert-warning"><summary>Bagian yang dilewati ({{ count($plan['ignored']) }})</summary><ul class="mb-0 mt-2">@foreach(array_slice($plan['ignored'], 0, 40) as $warning)<li>{{ $warning }}</li>@endforeach</ul>@if(count($plan['ignored']) > 40)<p class="mb-0 mt-2">Menampilkan 40 catatan pertama.</p>@endif</details>
@endif
@if(!$plan['rows'])<div class="alert alert-warning">Belum ada nilai yang cocok. Periksa nama indikator, judul kolom bulan, dan contoh format di atas.</div>@endif
<div class="table-responsive" style="max-height:450px">
    <table class="table table-striped table-bordered align-middle mb-0" style="min-width:900px">
        <thead style="background:#102a43;color:white;position:sticky;top:0;z-index:1"><tr class="fw-bold"><th class="p-3"><input type="checkbox" id="finance-import-all" class="form-check-input" aria-label="Pilih semua perubahan" @checked(count($selectable)>0) @disabled(!count($selectable))></th><th class="p-3">Indikator / Rasio</th><th class="p-3">Bulan</th><th class="p-3">Data lama</th><th class="p-3">Data dari file</th><th class="p-3">Keterangan</th></tr></thead>
        <tbody>@foreach($plan['rows'] as $index => $row)<tr>
            <td class="p-3"><input type="checkbox" class="form-check-input finance-import-choice" value="{{ $index }}" aria-label="Pilih {{ $row['name'] }} bulan {{ $row['month'] }}" @disabled($row['error'] || !$row['changed']) @checked(!$row['error'] && $row['changed'])></td>
            <td class="p-3"><strong>{{ $row['name'] }}</strong><div class="text-muted fs-7">{{ $row['group'] }} · {{ $row['sheet'] }}, baris {{ $row['line'] }}</div></td>
            <td class="p-3">{{ \App\Models\KpiPeriod::MONTHS[$row['month']-1] ?? $row['month'] }}</td>
            <td class="p-3">{{ $display($row['old']['value'], $row['old']['unit']) }}</td><td class="p-3" style="background:#eaf5ee">{{ $display($row['value'], $row['unit']) }}</td>
            <td class="p-3">@if($row['error'])<span class="text-danger">{{ $row['error'] }}</span>@elseif(!$row['changed'])<span class="text-muted">Tidak ada perubahan</span>@else<span class="text-success">{{ $row['old']['value'] === null ? 'Data baru' : 'Akan diperbarui' }}</span>@endif</td>
        </tr>@endforeach</tbody>
    </table>
</div>
