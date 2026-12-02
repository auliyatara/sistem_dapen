@extends('master.app')

@section('content')
<div class="d-flex flex-column flex-column-fluid">
    <!--begin::Content-->
    <div id="kt_app_content" class="app-content flex-column-fluid">
        <!--begin::Content container-->
        <div id="kt_app_content_container" class="app-container container-fluid">
            @include('layout.Investasi.form')
            <div class="card shadow-sm table_data" style="display:block">
                <div class="card-header">
                    <h3 class="card-title">Data Investasi</h3>
                    <div class="card-toolbar gap-3"><label for="investasi_tahun_table" class="fw-bold">Tahun</label><input id="investasi_tahun_table" type="number" min="1900" max="2099" step="1" value="2026" class="form-control form-control-solid" style="width:110px" onchange="onInitTable()"></div>
                    @if($edit)
                    @endif
                   
                </div>
                <div class="card-body pt-3 py-3">
                    @include('layout.Investasi.annual-panel')
                    <div id="investasi-legacy-panel" class="card-body pt-3 py-3">
                        <div class="table-responsive">
                            <table id="table_investasi" class="table table-striped" style="width:100%;border-collapse: collapse;">
                                <thead>
                                    <tr>
                                        <th class="text-center" style="vertical-align: middle;min-width:400px;" rowspan="2">Jenis Investasi</th>
                                        <th class="text-center" style="vertical-align: middle;min-width:150px;" rowspan="2">Action</th>

                                        <th class="text-center p-2" colspan="12">
                                            Nilai wajar bulanan
                                        </th>
                                    </tr>
                                    <tr>
                                        <th class="text-center">Jan</th>
                                        <th class="text-center">Feb</th>
                                        <th class="text-center">Mar</th>
                                        <th class="text-center">Apr</th>
                                        <th class="text-center">Mei</th>
                                        <th class="text-center">Jun</th>
                                        <th class="text-center">Jul</th>
                                        <th class="text-center">Agu</th>
                                        <th class="text-center">Sep</th>
                                        <th class="text-center">Okt</th>
                                        <th class="text-center">Nov</th>
                                        <th class="text-center">Des</th>
                                    </tr>
                                </thead>
                                <tbody id="table_body"></tbody>
                            </table>

                            <style>
                                .table_investasi th,
                                .table_investasi td {
                                    border: 1px solid #ddd;
                                    padding: 10px;
                                    text-align: left;
                                }

                            </style>
                        </div>
                    </div>
                </div>
            </div>   
        </div>
        <!--end::Content container-->
    </div>
    <!--end::Content-->
    @include('layout.Investasi.modal')
</div>

@endsection

@push('javascript')
    @include('layout.Investasi.js')
    @include('layout.Investasi.annual-js')
@endpush
