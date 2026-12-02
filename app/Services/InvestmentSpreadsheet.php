<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Pool;

class InvestmentSpreadsheet
{
    private function connectionOptions(): array
    {
        // XAMPP menyediakan CA bundle Apache, tetapi PHP kadang belum menunjuk ke berkas ini.
        $bundle = config('investasi.ca_bundle');
        if (!$bundle && PHP_OS_FAMILY === 'Windows' && !ini_get('curl.cainfo') && !ini_get('openssl.cafile')) {
            // Di Apache PHP_BINARY menunjuk httpd.exe, bukan php.exe.
            $candidates = [
                dirname(php_ini_loaded_file() ?: PHP_BINARY, 2).'/apache/bin/curl-ca-bundle.crt',
                dirname(PHP_BINARY).'/curl-ca-bundle.crt',
                dirname(PHP_BINARY, 2).'/apache/bin/curl-ca-bundle.crt',
            ];
            foreach ($candidates as $candidate) {
                if (is_readable($candidate)) { $bundle = $candidate; break; }
            }
        }
        return $bundle && is_file($bundle) ? ['verify' => $bundle] : [];
    }

    public function read(int $year): array
    {
        $options = $this->connectionOptions();
        $sources = [];
        foreach (config('investasi.spreadsheets') as $type => $id) {
            $response = Http::withOptions($options)->connectTimeout(8)->timeout(20)->get("https://docs.google.com/spreadsheets/d/{$id}/edit");
            $response->throw();
            preg_match_all('/docs-sheet-tab-caption[^>]*>([^<]+)/', $response->body(), $matches);
            if (!$matches[1]) {
                throw new \RuntimeException('Daftar sheet tidak terbaca. Pastikan spreadsheet dapat dilihat melalui tautan.');
            }
            foreach (array_unique($matches[1]) as $name) {
                $name = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($type === 'saham' && !preg_match('/^Saham\s|^PORTOFOLIO$/i', $name)) continue;
                $sources[] = compact('id', 'name', 'type');
            }
        }
        $responses = Http::pool(function (Pool $pool) use ($sources, $options) {
            return array_map(fn ($source) => $pool->withOptions($options)->connectTimeout(8)->timeout(25)->get(
                "https://docs.google.com/spreadsheets/d/{$source['id']}/gviz/tq",
                ['tqx' => 'out:csv', 'sheet' => $source['name']]
            ), $sources);
        });
        $rows = []; $warnings = [];
        foreach ($sources as $i => $source) {
            $response = $responses[$i] ?? null;
            if (!$response instanceof \Illuminate\Http\Client\Response || !$response->successful()
                || preg_match('/^\s*</', $response->body())) {
                $warnings[] = "Sheet {$source['name']} gagal dibaca; data sheet ini belum ditampilkan.";
                continue;
            }
            $rows = array_merge($rows, $this->parse($response->body(), $source['type'], $source['name'], $year));
        }
        if (count($warnings) === count($sources)) throw new \RuntimeException('Semua sheet gagal dibaca. Coba kembali setelah koneksi tersedia.');
        return ['rows' => $rows, 'warnings' => $warnings, 'read_at' => now()->timezone('Asia/Jakarta')->format('d-m-Y H:i:s')];
    }

    public function parse(string $csv, string $type, string $sheet, int $year): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv); rewind($stream);
        $headers = fgetcsv($stream, 0, ',', '"', '') ?: [];
        $headers = array_map(fn ($h) => trim(preg_replace('/\s+/u', ' ', ltrim($h, "\xEF\xBB\xBF"))), $headers);
        $rows = []; $history = []; $line = 1;
        while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $line++;
            $data = array_combine($headers, array_pad(array_slice($values, 0, count($headers)), count($headers), ''));
            $get = fn ($key) => trim((string) ($data[$key] ?? ''));
            $portfolio = strtoupper($sheet) === 'PORTOFOLIO';
            $stock = $type === 'saham' && !$portfolio;
            $date = $this->date($get($stock ? 'TANGGAL' : ($portfolio ? 'TANGGAL BELI' : 'Tanggal Transaksi')), !$stock && !$portfolio);
            if (!$date || (int) substr($date, 0, 4) !== $year) continue;
            $name = $get($stock ? 'SAHAM' : ($portfolio ? 'NAMA EFEK' : 'Kode Obligasi'));
            if ($name === '') continue;
            // Kelompok mengikuti workbook sumber, bukan jenis instrumennya.
            $instrument = strtolower($get('JENIS INSTRUMEN'));
            $kind = $portfolio
                ? (str_contains($instrument, 'sukuk') ? 'Sukuk' : (str_contains($instrument, 'obligasi') ? 'Obligasi' : (str_contains($instrument, 'saham') ? 'Saham' : 'Lainnya')))
                : ($stock ? 'Saham' : 'Obligasi');
            $key = $portfolio ? $get('ID EFEK') : $sheet;
            $history[$key][] = ['date' => $date, 'line' => $line, 'cells' => array_values(array_map(
                fn ($header) => ['label' => $header, 'value' => $get($header)],
                array_values(array_filter($headers, fn ($header) => $header !== ''))
            ))];
            if (isset($rows[$key]) && $rows[$key]['date'] > $date) continue;
            $rows[$key] = [
                'name' => $name, 'kind' => $kind,
                'source_group' => $type === 'saham' ? 'Saham' : 'Obligasi',
                'date' => $date, 'group' => $sheet,
                'cost' => $this->number($get($stock ? 'NILAI PEROLEHAN' : ($portfolio ? 'HARGA PEROLEHAN' : 'Saldo Nilai Buku (Rp)')), $type === 'saham'),
                'value' => $portfolio || $stock ? null : $this->number($get('Nilai Pasar (Rp)'), false),
                'current_value' => $stock ? $this->number($get('HARGA WAJAR'), true) : null,
                'value_basis' => $stock ? 'current' : ($portfolio ? 'unavailable' : 'dated'),
                'value_date' => $stock ? null : $this->date($get('Tanggal Harga Pasar'), false),
                'month' => (int) substr($date, 5, 2),
                'note' => $portfolio ? 'Nilai perolehan dari PORTOFOLIO; nilai wajar belum tersedia.' : 'Posisi pada transaksi terakhir tahun pilihan. Harga pasar mengikuti tanggal/sumber spreadsheet.',
            ];
        }
        fclose($stream);
        foreach ($rows as $key => &$row) {
            usort($history[$key], fn ($a, $b) => strcmp($a['date'], $b['date']) ?: $a['line'] <=> $b['line']);
            $row['history'] = $history[$key];
        }
        unset($row);
        return array_values($rows);
    }

    private function number(string $value, bool $indonesian): ?float
    {
        if ($value === '' || $value === '-') return null;
        $value = preg_replace('/[^\d.,()\-]/', '', $value);
        $negative = str_contains($value, '(');
        $value = str_replace(['(', ')'], '', $value);
        $value = $indonesian ? str_replace(',', '.', str_replace('.', '', $value)) : str_replace(',', '', $value);
        return is_numeric($value) ? (float) $value * ($negative ? -1 : 1) : null;
    }

    private function date(string $value, bool $american): ?string
    {
        if (!preg_match('~^(\d{1,2})/(\d{1,2})/(\d{2}|\d{4})$~', $value, $m)) return null;
        $year = (int) $m[3]; if ($year < 100) $year += 2000;
        $month = (int) $m[$american ? 1 : 2]; $day = (int) $m[$american ? 2 : 1];
        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }
}
