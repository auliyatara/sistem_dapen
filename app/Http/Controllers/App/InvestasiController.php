<?php

namespace App\Http\Controllers\App;
use App\Http\Controllers\Controller;
use App\Http\Controllers\BaseController as Base;
use Illuminate\Http\Request;

class InvestasiController extends Controller
{
    public function spreadsheet(Request $request, Base $base, \App\Services\InvestmentSpreadsheet $reader, \App\Services\InvestmentSpreadsheetSnapshot $snapshot)
    {
        abort_unless($base->UserAccess('investasi')['view'], 403);
        $validated = $request->validate(['year' => 'required|integer|min:2026|max:2099']);
        try {
            if ($request->isMethod('get')) return response()->json(['snapshot' => $snapshot->read((int) $validated['year'])]);
            if (function_exists('set_time_limit')) @set_time_limit(90);
            $data = $reader->read((int) $validated['year']);
            $snapshot->save((int) $validated['year'], $data);
            return response()->json($data);
        } catch (\Throwable $exception) {
            report($exception);
            return response()->json(['message' => 'Spreadsheet belum berhasil dibaca. Periksa koneksi internet dan akses tautan Sheets, lalu coba lagi.'], 502);
        }
    }

    public function index(Base $Base){
        $operation = $Base->UserAccess('investasi');
        if($operation['view']){
            return view('layout.Investasi.index',$operation);
        }
        return abort(403);
    }
}
