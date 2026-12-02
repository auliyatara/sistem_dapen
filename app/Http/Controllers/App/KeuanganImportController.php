<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Controllers\BaseController;
use App\Models\{KeuanganDetail, KeuanganBulan};
use App\Services\KeuanganImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Cache};
use Illuminate\Support\Str;

class KeuanganImportController extends Controller
{
    public function preview(Request $request, BaseController $base, KeuanganImport $import)
    {
        abort_unless($base->UserAccess('keuangan')['edit'], 403);
        $request->session()->forget('keuangan_import');
        $data = $request->validate(['file' => 'required|file|mimes:xlsx|max:10240', 'year' => 'required|integer|between:1900,2099', 'month' => 'nullable|integer|between:1,12', 'unit' => 'nullable|in:Rp,%']);
        abort_unless(strtolower($request->file('file')->getClientOriginalExtension()) === 'xlsx', 422, 'Gunakan file XLSX.');
        $catalog = KeuanganDetail::with('keuangan')->get()->map(fn ($item) => ['id' => $item->keuangan_detail_id, 'name' => $item->keuangan_detail_nama, 'group' => $item->keuangan?->keuangan_nama ?? ''])->all();
        $existing = [];
        foreach (KeuanganBulan::where('keuangan_bulan_tahun', $data['year'])->get() as $item) {
            $key = $item->keuangan_bulan_keuangan_detail_id.':'.$item->keuangan_bulan_bulan;
            abort_if(isset($existing[$key]), 422, 'Ada data bulanan ganda di SIDIG. Rapikan data ganda sebelum impor.');
            $existing[$key] = ['id' => $item->keuangan_bulan_id, 'value' => $item->keuangan_bulan_jumlah, 'unit' => $item->keuangan_bulan_satuan];
        }
        try {
            $sheets = $import->read($request->file('file')->getPathname());
            $plan = $import->plan($sheets, $catalog, $existing, (int) $data['year'], empty($data['month']) ? null : (int) $data['month'], $data['unit'] ?? '');
        } catch (\Throwable $exception) {
            report($exception);
            return response()->json(['message' => $exception instanceof \RuntimeException ? $exception->getMessage() : 'File belum dapat dibaca. Pastikan formatnya XLSX yang valid dan simpan ulang file dari Excel.'], 422);
        }
        $token = (string) Str::uuid();
        $request->session()->put('keuangan_import', ['token' => $token, 'expires' => time() + 1800, 'plan' => $plan]);
        return response()->json(['token' => $token, 'html' => view('layout.Keuangan.import-preview', ['plan' => $plan])->render()]);
    }

    public function commit(Request $request, BaseController $base)
    {
        abort_unless($base->UserAccess('keuangan')['edit'], 403);
        $data = $request->validate(['token' => 'required|string', 'confirmed' => 'required|accepted', 'selected' => 'required|array|min:1|max:2000', 'selected.*' => 'integer|min:0|distinct']);
        return Cache::lock('keuangan-import:'.hash('sha256', $request->session()->getId().$data['token']), 60)->block(3, function () use ($request, $data) {
            $pending = $request->session()->get('keuangan_import');
            abort_unless($pending && hash_equals($pending['token'], $data['token']) && $pending['expires'] >= time(), 409, 'Preview kedaluwarsa. Bandingkan file kembali.');
            $plan = $pending['plan'];
            foreach ($data['selected'] as $index) {
                $row = $plan['rows'][$index] ?? null;
                abort_unless($row && !$row['error'] && $row['changed'], 422, 'Pilihan mengandung data yang tidak dapat diimpor.');
            }
            DB::transaction(function () use ($data, $plan) {
                foreach ($data['selected'] as $index) {
                    $row = $plan['rows'][$index];
                    abort_unless(KeuanganDetail::whereKey($row['id'])->exists(), 409, 'Indikator sudah berubah. Bandingkan file kembali.');
                    $matches = KeuanganBulan::where('keuangan_bulan_keuangan_detail_id', $row['id'])->where('keuangan_bulan_tahun', $plan['year'])->where('keuangan_bulan_bulan', $row['month'])->lockForUpdate()->get();
                    abort_if($matches->count() > 1, 409, 'Ada data bulanan ganda. Periksa sebelum impor.');
                    $current = $matches->first();
                    abort_unless(($current?->keuangan_bulan_id ?? null) === ($row['old']['id'] ?? null)
                        && (string) ($current?->keuangan_bulan_jumlah ?? '') === (string) ($row['old']['value'] ?? '')
                        && (string) ($current?->keuangan_bulan_satuan ?? '') === (string) ($row['old']['unit'] ?? ''), 409, 'Data SIDIG berubah setelah preview. Bandingkan kembali agar perubahan terbaru tidak tertimpa.');
                    $current ??= new KeuanganBulan;
                    $current->fill(['keuangan_bulan_keuangan_detail_id' => $row['id'], 'keuangan_bulan_tahun' => $plan['year'], 'keuangan_bulan_bulan' => $row['month'], 'keuangan_bulan_jumlah' => $row['value'], 'keuangan_bulan_satuan' => $row['unit']])->save();
                }
            });
            $request->session()->forget('keuangan_import');
            return response()->json(['message' => count($data['selected']).' nilai keuangan berhasil diimpor.', 'year' => $plan['year']]);
        });
    }
}
