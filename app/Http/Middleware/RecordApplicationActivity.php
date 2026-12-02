<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class RecordApplicationActivity
{
    public function handle(Request $request, Closure $next)
    {
        $request->attributes->set('application_activity_recorded', false);
        $actor = auth()->user();
        $response = $next($request);
        $actor ??= auth()->user();
        $route = $request->route();
        $name = $route?->getName() ?? '';
        $action = $route?->getActionMethod() ?? '';
        if (!$actor || !$route || !config('activitylog.enabled') || $request->isMethod('get') || $request->isMethod('head')) return $response;
        if (in_array($action, ['index','show','read','count','programList','generatepdf','generateexcel','export'], true)) return $response;
        if (preg_match('/\.(preview|page|resolve)$/', $name)) return $response;
        if (!$response->isSuccessful() && !($response->isRedirection() && (in_array($action, ['login','logout'], true) || ($request->hasSession() && $request->session()->has('success'))))) return $response;
        if ($response instanceof \Illuminate\Http\JsonResponse) {
            $data = $response->getData(true);
            if (is_array($data) && array_key_exists('status', $data) && in_array($data['status'], [false, 0, 'false'], true)) return $response;
        }
        // Log model/KPI yang sudah dibuat dalam request ini tetap dipakai, tidak digandakan.
        if ($request->attributes->get('application_activity_recorded')) return $response;
        $module = [
            'users' => 'pengguna', 'roleaccess' => 'hak akses', 'role' => 'role', 'menu' => 'menu',
            'keuangan' => 'keuangan', 'keuangan_bulan' => 'keuangan bulanan', 'investasi' => 'investasi',
            'investasi_subdata' => 'rincian investasi', 'kepesertaan' => 'kepesertaan',
            'kepesertaan_dokumen' => 'dokumen kepesertaan', 'kepesertaan_link' => 'tautan kepesertaan',
            'kepegawaian' => 'kepegawaian', 'aktifitas' => 'aktifitas', 'riwayat' => 'riwayat log',
            'kpi' => 'KPI', 'informasi_tambahan' => 'informasi umum', 'notifikasi' => 'notifikasi',
        ];
        $prefix = preg_replace('/_api$/', '', explode('.', $name)[0]);
        $label = $module[$prefix] ?? $prefix;
        $verb = match ($action) {
            'store', 'storeForRole', 'storePeriod' => 'Menambahkan',
            'destroy' => 'Menghapus', 'login', 'loginapi' => 'Login', 'logout' => 'Logout',
            default => 'Memperbarui',
        };
        $description = match (true) {
            str_ends_with($name, '.import.commit') => 'Mengimpor data '.$label,
            $name === 'investasi.spreadsheet.sync' => 'Menyinkronkan spreadsheet investasi',
            in_array($action, ['login','loginapi','logout'], true) => $verb,
            default => trim($verb.' data '.$label),
        };
        try {
            $log = new Activity;
            $log->log_name = 'application-audit';
            $log->description = $description;
            $log->event = $action;
            $log->causer_type = $actor->getMorphClass();
            $log->causer_id = (string) $actor->getAuthIdentifier();
            $log->subject_type = $actor->getMorphClass();
            $log->subject_id = (string) $actor->getAuthIdentifier();
            $log->properties = collect(['actor' => $actor->user_nama ?: $actor->user_username, 'route' => $name, 'method' => $request->method()]);
            $log->save();
        } catch (\Throwable $exception) {
            // Kegagalan pencatatan tidak mengubah aksi yang sudah berhasil menjadi error palsu.
            report($exception);
        }
        return $response;
    }
}
