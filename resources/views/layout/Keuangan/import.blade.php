<div class="modal fade" id="finance-import-modal" tabindex="-1" aria-labelledby="finance-import-title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h3 class="modal-title" id="finance-import-title">Import Data Keuangan</h3><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body">
            <form id="finance-import-form" data-preview="{{ route('keuangan.import.preview') }}" data-commit="{{ route('keuangan.import.commit') }}">
                <div class="row g-3 align-items-end mb-4">
                    <div class="col-md-5"><label class="form-label fw-bold" for="finance-import-file">File XLSX (maksimal 10 MB)</label><input class="form-control" type="file" accept=".xlsx" id="finance-import-file" name="file" required></div>
                    <div class="col-md-2"><label class="form-label fw-bold" for="finance-import-year">Tahun</label><input class="form-control" type="number" name="year" id="finance-import-year" min="1900" max="2099" required></div>
                    <div class="col-md-3"><label class="form-label fw-bold" for="finance-import-month">Bulan bila tidak ada di file</label><select class="form-select" name="month" id="finance-import-month"><option value="">Ikuti kolom file</option>@foreach(\App\Models\KpiPeriod::MONTHS as $month)<option value="{{ $loop->iteration }}">{{ $month }}</option>@endforeach</select></div>
                    <div class="col-md-2"><label class="form-label fw-bold" for="finance-import-unit">Satuan bila tidak ada</label><select class="form-select" name="unit" id="finance-import-unit"><option value="">Ikuti file/data lama</option><option value="Rp">Rp</option><option value="%">%</option></select></div>
                </div>
                <button type="submit" class="btn btn-primary mb-4" id="finance-import-compare">Bandingkan Data</button>
            </form>
            <p id="finance-import-message" role="status" aria-live="polite"></p>
            <div id="finance-import-preview"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button><button type="button" class="btn btn-primary" id="finance-import-save" disabled>Impor Data Pilihan (0)</button></div>
    </div></div>
</div>
