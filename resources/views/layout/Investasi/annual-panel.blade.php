<section id="investasi-annual-panel" hidden aria-labelledby="investasi-annual-title">
    <style>
        #investasi-annual-panel .investment-tabs{display:flex;flex-wrap:wrap;gap:8px}
        #investasi-annual-panel .investment-tabs button{background:#102a43;color:#fff;font-weight:700;border:0;border-radius:8px;padding:10px 20px}
        #investasi-annual-panel .investment-tabs button[aria-selected=true]{background:#a9c7f5;color:#102a43}
        #investasi-annual-panel .investment-metric{border:1px solid #dbe3eb;border-top:3px solid #6b91bd;border-radius:8px;padding:16px;height:100%}
        #investasi-annual-panel .investment-metric strong{display:block;font-size:1.5rem;margin-top:8px;color:#102a43}
        #investasi-annual-panel table{min-width:1000px}
        #investasi-annual-panel th{background:#102a43;color:white;font-weight:700;padding:14px;white-space:nowrap}
        #investasi-annual-panel td{padding:14px;vertical-align:middle}
    </style>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-5 mt-3">
        <div><h3 id="investasi-annual-title" class="mb-1">Portofolio Investasi <span id="investment-year-label">2026</span></h3><p id="investment-source-note" class="text-muted mb-0">Data SIDIG sesuai tahun pilihan. Nilai kosong berarti belum tercatat.</p></div>
        <button type="button" id="investment-sync" class="btn btn-primary" data-url="{{ route('investasi.spreadsheet') }}">Sinkronkan dengan Spreadsheet</button>
    </div>
    <div class="investment-tabs mb-5" role="tablist" aria-label="Kelompok investasi">
        @foreach(['Saham','Obligasi','Sukuk','Lainnya'] as $category)<button type="button" role="tab" data-investment-category="{{ $category }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $category }}</button>@endforeach
    </div>
    <div class="row g-4 mb-5">
        <div class="col-md-4"><div class="investment-metric"><span>Instrumen tercatat</span><strong id="investment-count">—</strong></div></div>
        <div class="col-md-4"><div class="investment-metric"><span>Nilai perolehan tercatat</span><strong id="investment-cost">—</strong></div></div>
        <div class="col-md-4"><div class="investment-metric"><span id="investment-value-label">Nilai wajar bulan terpilih</span><strong id="investment-value">—</strong></div></div>
    </div>
    <div class="row g-4 mb-4"><div class="col-md-8"><label for="investment-search" class="form-label fw-bold">Cari instrumen</label><input id="investment-search" class="form-control" type="search" placeholder="Cari nama saham, obligasi, atau sukuk..."></div><div class="col-md-4"><label for="investment-month" class="form-label fw-bold">Bulan nilai wajar</label><select id="investment-month" class="form-select">@foreach(\App\Models\KpiPeriod::MONTHS as $month)<option value="{{ $loop->iteration }}">{{ $month }}</option>@endforeach</select></div></div>
    <p id="investment-load-status" class="text-muted" role="status"></p>
    <div class="table-responsive"><table class="table table-striped"><thead><tr><th>Instrumen / Kelompok</th><th>Jenis</th><th>Tanggal perolehan</th><th>Nilai perolehan</th><th>Nilai wajar</th><th>Keterangan</th><th>Detail</th></tr></thead><tbody id="investment-annual-rows"></tbody></table></div>
    <p class="text-muted fs-7">Nilai wajar dijumlahkan dari rincian bila tersedia; nilai rekap induk tidak dihitung dua kali. Ringkasan mengikuti pencarian dan bulan pilihan.</p>
</section>
<div class="modal fade" id="investment-sheet-detail" tabindex="-1" aria-labelledby="investment-sheet-title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h3 class="modal-title" id="investment-sheet-title">Detail investasi</h3><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body">
            <p id="investment-sheet-description" class="text-muted"></p>
            <h4>Rincian terakhir</h4>
            <div class="table-responsive mb-5"><table class="table table-striped"><tbody id="investment-sheet-fields"></tbody></table></div>
            <h4>Riwayat dari spreadsheet</h4>
            <p class="text-muted">Data tahun pilihan, diurutkan berdasarkan tanggal. Angka dan isi kolom ditampilkan sesuai spreadsheet.</p>
            <div class="table-responsive" style="max-height:400px"><table class="table table-bordered table-striped"><thead id="investment-sheet-history-head" style="background:#102a43;color:#fff;position:sticky;top:0"></thead><tbody id="investment-sheet-history"></tbody></table></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button></div>
    </div></div>
</div>
