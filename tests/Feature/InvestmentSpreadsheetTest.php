<?php

namespace Tests\Feature;

use App\Services\InvestmentSpreadsheet;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InvestmentSpreadsheetTest extends TestCase
{
    public function test_stock_uses_latest_snapshot_in_selected_year_and_preserves_broker_sheet(): void
    {
        $csv = "SAHAM,TANGGAL,NILAI PEROLEHAN,HARGA WAJAR\nMBMA,23/10/26,\"302.114.680\",\"184.157.400\"\nMBMA,01/01/25,100,200\nMBMA,01/02/26,300,400\n";
        $reader = new InvestmentSpreadsheet;
        $rows = $reader->parse($csv, 'saham', 'Saham MBMA', 2026);
        $this->assertCount(1, $rows);
        $this->assertSame('2026-10-23', $rows[0]['date']);
        $this->assertSame(302114680.0, $rows[0]['cost']);
        $this->assertNull($rows[0]['value']);
        $this->assertSame(184157400.0, $rows[0]['current_value']);
        $this->assertSame('current', $rows[0]['value_basis']);
        $this->assertSame('Saham MBMA', $rows[0]['group']);
        $this->assertSame('Saham', $rows[0]['source_group']);
        $this->assertCount(2, $rows[0]['history']);
        $this->assertSame('2026-02-01', $rows[0]['history'][0]['date']);
        $this->assertSame('2026-10-23', $rows[0]['history'][1]['date']);
        $this->assertSame('302.114.680', $rows[0]['history'][1]['cells'][2]['value']);
        $this->assertSame([], $reader->parse($csv, 'saham', 'Saham MBMA', 2027));
    }

    public function test_bond_dates_and_numbers_use_source_specific_formats(): void
    {
        $csv = "Tanggal Transaksi,Kode Obligasi,Saldo Nilai Buku (Rp),Nilai Pasar (Rp),Tanggal Harga Pasar\n2/20/2026,BVIC04CN2,\"1,500,000.25\",\"1,600,000.50\",30/09/2026\n";
        $rows = (new InvestmentSpreadsheet)->parse($csv, 'obligasi', 'BVI04CN2', 2026);
        $this->assertSame('2026-02-20', $rows[0]['date']);
        $this->assertSame(1500000.25, $rows[0]['cost']);
        $this->assertSame('2026-09-30', $rows[0]['value_date']);
        $this->assertSame('Obligasi', $rows[0]['source_group']);
    }

    public function test_first_workbook_keeps_bonds_and_sukuk_in_stock_source_group(): void
    {
        $csv = "ID EFEK,NAMA EFEK,JENIS INSTRUMEN,TANGGAL BELI,HARGA PEROLEHAN\n001,BUMI,Obligasi,16/07/2026,100\n005,MEDCO,Sukuk,24/07/2026,\"1.953.600.000\"\n";
        $rows = (new InvestmentSpreadsheet)->parse($csv, 'saham', 'PORTOFOLIO', 2026);
        $this->assertCount(2, $rows);
        $this->assertSame('Obligasi', $rows[0]['kind']);
        $this->assertSame('Sukuk', $rows[1]['kind']);
        $this->assertSame('Saham', $rows[0]['source_group']);
        $this->assertSame('Saham', $rows[1]['source_group']);
        $this->assertCount(1, $rows[0]['history']);
        $this->assertCount(1, $rows[1]['history']);
        $this->assertSame(1953600000.0, $rows[1]['cost']);
        $this->assertNull($rows[1]['value']);
    }

    public function test_reads_discovered_tabs_and_reports_a_failed_sheet(): void
    {
        config(['investasi.spreadsheets' => ['saham' => 'test']]);
        Http::preventStrayRequests();
        Http::fake(fn ($request) => str_contains($request->url(), '/edit')
            ? Http::response('<span class="docs-sheet-tab-caption">Saham BARU</span><span class="docs-sheet-tab-caption">Saham GAGAL</span>')
            : (str_contains(urldecode($request->url()), 'GAGAL') ? Http::response('Error', 503)
                : Http::response("SAHAM,TANGGAL,NILAI PEROLEHAN,HARGA WAJAR\nBARU,01/01/2026,100,120\n")));
        $result = (new InvestmentSpreadsheet)->read(2026);
        $this->assertCount(1, $result['rows']);
        $this->assertCount(1, $result['warnings']);
    }
}
