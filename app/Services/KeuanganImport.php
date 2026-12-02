<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

class KeuanganImport
{
    public const MONTHS = ['jan', 'feb', 'mar', 'apr', 'mei', 'jun', 'jul', 'agu', 'sep', 'okt', 'nov', 'des'];

    public function normalize(string $text): string
    {
        return trim(preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($text)));
    }

    public function number(mixed $value, bool $percentCell = false): ?string
    {
        if ($value === null || trim((string) $value) === '' || trim((string) $value) === '-') return null;
        if (is_bool($value)) throw new \InvalidArgumentException('Nilai bukan angka.');
        if (is_int($value) || is_float($value)) {
            $text = is_int($value) && !$percentCell ? (string) $value : rtrim(rtrim(sprintf('%.8F', (float) $value * ($percentCell ? 100 : 1)), '0'), '.');
        } else {
            $text = preg_replace('/\s+/u', '', trim((string) $value));
            $text = preg_replace('/^Rp\.?/i', '', $text);
            $text = preg_replace('/%$/', '', $text);
            if (preg_match('/^\((.+)\)$/', $text, $match)) $text = '-'.$match[1];
            if (str_contains($text, ',') && str_contains($text, '.')) {
                $text = strrpos($text, ',') > strrpos($text, '.')
                    ? str_replace(',', '.', str_replace('.', '', $text)) : str_replace(',', '', $text);
            } elseif (str_contains($text, ',')) {
                $text = substr_count($text, ',') > 1 ? str_replace(',', '', $text) : str_replace(',', '.', $text);
            } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $text)) {
                $text = str_replace('.', '', $text);
            }
        }
        if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D', $text, $match)) throw new \InvalidArgumentException('Nilai tidak dapat dibaca sebagai angka.');
        $whole = ltrim($match[2], '0') ?: '0';
        $fraction = rtrim($match[3] ?? '', '0');
        if (strlen($whole) > 20 || strlen($fraction) > 4) throw new \InvalidArgumentException('Nilai maksimal 20 digit dan 4 angka di belakang koma.');
        return ($whole === '0' && $fraction === '' ? '' : $match[1]).$whole.($fraction !== '' ? '.'.$fraction : '');
    }

    public function read(string $path): array
    {
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('Impor XLSX membutuhkan ekstensi ZIP PHP.');
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadEmptyCells(false);
        $reader->setReadFilter(new class implements IReadFilter {
            public function readCell($column, $row, $worksheetName = ''): bool
            {
                return $row <= 5000 && \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($column) <= 40;
            }
        });
        $info = $reader->listWorksheetInfo($path);
        foreach ($info as $sheet) {
            if ($sheet['totalRows'] > 5000 || $sheet['totalColumns'] > 40) throw new \RuntimeException('Gunakan file maksimal 5.000 baris dan 40 kolom per sheet. Salin bagian indikator/rasio ke file terpisah bila perlu.');
        }
        $workbook = $reader->load($path);
        $sheets = [];
        try {
            foreach ($workbook->getWorksheetIterator() as $sheet) {
                $rows = [];
                foreach ($sheet->getRowIterator() as $row) {
                    $cells = [];
                    foreach ($row->getCellIterator() as $cell) {
                        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();
                        if ($cell->isFormula() && $value === null) $value = '#FORMULA_BELUM_TERSIMPAN';
                        if ($value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) $value = $value->getPlainText();
                        $cells[] = ['value' => $value, 'percent' => str_contains($cell->getStyle()->getNumberFormat()->getFormatCode(), '%')];
                    }
                    $rows[$row->getRowIndex()] = $cells;
                }
                $sheets[$sheet->getTitle()] = $rows;
            }
        } finally { $workbook->disconnectWorksheets(); }
        return $sheets;
    }

    public function plan(array $sheets, array $catalog, array $existing, int $year, ?int $defaultMonth, string $defaultUnit): array
    {
        $names = [];
        foreach ($catalog as $item) $names[$this->normalize($item['name'])][] = $item;
        $result = []; $ignored = []; $seen = [];
        foreach ($sheets as $sheet => $source) {
            $months = []; $headers = []; $group = '';
            foreach ($source as $line => $cells) {
                $values = array_map(fn ($cell) => trim((string) ($cell['value'] ?? '')), $cells);
                $newMonths = []; $newHeaders = [];
                foreach ($values as $column => $text) {
                    $label = $this->normalize($text);
                    foreach (['name' => ['indikator', 'nama indikator', 'deskripsi', 'uraian', 'indikator keuangan', 'rasio keuangan'], 'month' => ['bulan'], 'value' => ['nilai', 'jumlah'], 'unit' => ['satuan'], 'year' => ['tahun'], 'group' => ['kelompok', 'kategori']] as $key => $aliases) {
                        if (in_array($label, $aliases, true)) $newHeaders[$key] = $column;
                    }
                    if (preg_match('/^(januari|jan|februari|feb|maret|mar|april|apr|mei|juni|jun|juli|jul|agustus|agu|agt|september|sep|sept|oktober|okt|november|nov|desember|des)(?:\s+(\d{4}))?$/', $label, $match)) {
                        $month = $this->month($match[1]);
                        if ($month && (!isset($match[2]) || (int) $match[2] === $year)) $newMonths[$column] = $month;
                    }
                }
                $hasIndicator = count(array_filter($values, fn ($text) => isset($names[$this->normalize($text)]))) > 0;
                if (($newMonths && !$hasIndicator && !isset($headers['value'])) || (isset($newHeaders['name']) && (isset($newHeaders['value']) || $newMonths))) {
                    $months = $newMonths; $headers = $newHeaders; continue;
                }
                $rowYear = isset($headers['year']) ? ($values[$headers['year']] ?? '') : '';
                if ($rowYear !== '' && (int) $rowYear !== $year) continue;
                $candidate = null; $name = '';
                foreach ($values as $text) {
                    $matches = $names[$this->normalize($text)] ?? [];
                    if ($matches) { $candidate = $matches; $name = $text; break; }
                }
                if (!$candidate) {
                    foreach ($catalog as $item) if (in_array($this->normalize($item['group']), array_map(fn ($v) => $this->normalize($v), $values), true)) $group = $item['group'];
                    if (isset($headers['name']) && ($values[$headers['name']] ?? '') !== '') $ignored[] = "$sheet baris $line: {$values[$headers['name']]} tidak cocok dengan indikator SIDIG.";
                    continue;
                }
                $sourceGroup = isset($headers['group']) ? ($values[$headers['group']] ?? '') : $group;
                if (count($candidate) > 1) $candidate = array_values(array_filter($candidate, fn ($item) => $this->normalize($item['group']) === $this->normalize($sourceGroup)));
                if (count($candidate) !== 1) { $ignored[] = "$sheet baris $line: nama $name cocok dengan beberapa indikator. Tambahkan kolom Kelompok."; continue; }
                $target = $candidate[0];
                $columns = $months;
                if (!$columns && isset($headers['value'])) {
                    $month = isset($headers['month']) ? $this->month($values[$headers['month']] ?? '') : $defaultMonth;
                    if ($month) $columns[$headers['value']] = $month;
                }
                if (!$columns) { $ignored[] = "$sheet baris $line: kolom bulan/nilai belum dikenali."; continue; }
                foreach ($columns as $column => $month) {
                    $cell = $cells[$column] ?? ['value' => null, 'percent' => false];
                    if ($cell['value'] === null || trim((string) $cell['value']) === '' || trim((string) $cell['value']) === '-') continue;
                    $key = $target['id'].':'.$month;
                    $old = $existing[$key] ?? ['value' => null, 'unit' => null];
                    $unit = isset($headers['unit']) ? ($values[$headers['unit']] ?? '') : '';
                    if ($cell['percent'] || str_ends_with(trim((string) $cell['value']), '%')) $unit = '%';
                    if (preg_match('/^Rp/i', trim((string) $cell['value']))) $unit = 'Rp';
                    if ($unit === '') $unit = $old['unit'] ?: $defaultUnit;
                    $unit = strtolower($unit) === 'rp' ? 'Rp' : $unit;
                    $error = null; $number = null;
                    try { $number = $this->number($cell['value'], $cell['percent']); } catch (\InvalidArgumentException $exception) { $error = $exception->getMessage(); }
                    if (!in_array($unit, ['Rp', '%'], true)) $error = 'Satuan belum diketahui. Isi kolom Satuan (Rp/%) atau pilih satuan saat unggah.';
                    // Nilai dari database sudah memakai titik sebagai pemisah desimal.
                    $oldNumber = $old['value'] === null ? null : (string) $old['value'];
                    if ($oldNumber !== null && str_contains($oldNumber, '.')) $oldNumber = rtrim(rtrim($oldNumber, '0'), '.');
                    $changed = $oldNumber !== $number || ($old['unit'] ?? '') !== $unit;
                    $result[] = ['id' => $target['id'], 'name' => $target['name'], 'group' => $target['group'], 'month' => $month, 'value' => $number, 'unit' => $unit, 'old' => $old, 'sheet' => $sheet, 'line' => $line, 'error' => $error, 'changed' => $changed];
                    $seen[$key][] = array_key_last($result);
                }
            }
        }
        foreach ($seen as $indexes) if (count($indexes) > 1) foreach ($indexes as $index) $result[$index]['error'] = 'Indikator dan bulan yang sama muncul lebih dari sekali dalam file. Pilih satu sumber pada file, lalu unggah ulang.';
        if (count($result) > 2000) throw new \RuntimeException('Preview maksimal 2.000 nilai. Pisahkan file per tahun atau kelompok.');
        return ['year' => $year, 'rows' => $result, 'ignored' => array_values(array_unique($ignored))];
    }

    private function month(string $value): ?int
    {
        $value = $this->normalize($value);
        if (ctype_digit($value)) return (int) $value >= 1 && (int) $value <= 12 ? (int) $value : null;
        $prefix = substr($value, 0, 3);
        if ($prefix === 'agt') $prefix = 'agu';
        $index = array_search($prefix, self::MONTHS, true);
        return $index === false ? null : $index + 1;
    }
}
