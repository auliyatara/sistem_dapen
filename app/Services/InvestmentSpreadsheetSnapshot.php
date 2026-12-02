<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;

class InvestmentSpreadsheetSnapshot
{
    public function read(int $year): ?array
    {
        $path = "investment-spreadsheets/{$year}.json";
        if (!Storage::disk('local')->exists($path)) return null;
        $data = json_decode(Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
        return is_array($data) ? $data : null;
    }

    public function save(int $year, array $data): void
    {
        // Jangan mengganti hasil lengkap dengan hasil baca sebagian karena koneksi gagal.
        if (!empty($data['warnings'])) {
            throw new \RuntimeException('Sebagian sheet gagal dibaca. Hasil sinkronisasi sebelumnya tetap tersimpan.');
        }
        if (!Storage::disk('local')->put("investment-spreadsheets/{$year}.json", json_encode($data, JSON_THROW_ON_ERROR))) {
            throw new \RuntimeException('Hasil sinkronisasi tidak dapat disimpan.');
        }
    }
}
