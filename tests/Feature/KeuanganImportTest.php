<?php

namespace Tests\Feature;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\CheckAuth;
use App\Services\KeuanganImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Database\Schema\Blueprint;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class KeuanganImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        $this->withoutMiddleware(CheckAuth::class);
        $this->mock(BaseController::class, fn ($mock) => $mock->shouldReceive('UserAccess')->with('keuangan')->andReturn(['view' => true, 'edit' => true]));
        Schema::create('keuangans', function (Blueprint $table) {$table->string('keuangan_id')->primary(); $table->string('keuangan_nama'); $table->timestamps();});
        Schema::create('keuangan_details', function (Blueprint $table) {$table->string('keuangan_detail_id')->primary(); $table->string('keuangan_detail_keuangan_id'); $table->string('keuangan_detail_nama'); $table->timestamps();});
        Schema::create('keuangan_bulans', function (Blueprint $table) {$table->string('keuangan_bulan_id')->primary(); $table->string('keuangan_bulan_keuangan_detail_id'); $table->integer('keuangan_bulan_tahun'); $table->integer('keuangan_bulan_bulan'); $table->decimal('keuangan_bulan_jumlah', 24, 4)->nullable(); $table->string('keuangan_bulan_satuan')->nullable(); $table->timestamps();});
        DB::table('keuangans')->insert(['keuangan_id' => 'group', 'keuangan_nama' => 'Indikator Keuangan']);
        DB::table('keuangan_details')->insert(['keuangan_detail_id' => 'aset', 'keuangan_detail_keuangan_id' => 'group', 'keuangan_detail_nama' => 'Aset Neto']);
    }

    private function file(): UploadedFile
    {
        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray([['Indikator', 'Satuan', 'Januari', 'Februari'], ['Aset Neto', 'Rp', 15000000, null], ['Tidak ada di SIDIG', 'Rp', 900, null]]);
        $file = tempnam(sys_get_temp_dir(), 'finance-xlsx');
        (new Xlsx($sheet))->save($file); $sheet->disconnectWorksheets();
        $upload = new UploadedFile($file, 'keuangan.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->beforeApplicationDestroyed(fn () => is_file($file) ? unlink($file) : null);
        return $upload;
    }

    public function test_preview_is_read_only_and_commit_only_updates_selected_month_then_expires(): void
    {
        DB::table('keuangan_bulans')->insert([
            ['keuangan_bulan_id' => 'jan', 'keuangan_bulan_keuangan_detail_id' => 'aset', 'keuangan_bulan_tahun' => 2026, 'keuangan_bulan_bulan' => 1, 'keuangan_bulan_jumlah' => 100, 'keuangan_bulan_satuan' => 'Rp'],
            ['keuangan_bulan_id' => 'feb', 'keuangan_bulan_keuangan_detail_id' => 'aset', 'keuangan_bulan_tahun' => 2026, 'keuangan_bulan_bulan' => 2, 'keuangan_bulan_jumlah' => 200, 'keuangan_bulan_satuan' => 'Rp'],
        ]);
        $response = $this->post(route('keuangan.import.preview'), ['file' => $this->file(), 'year' => 2026], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(100, (int) DB::table('keuangan_bulans')->where('keuangan_bulan_id', 'jan')->value('keuangan_bulan_jumlah'));
        $this->assertStringContainsString('Januari', $response->json('html'));
        $this->assertStringContainsString('tidak cocok', $response->json('html'));
        $payload = ['token' => $response->json('token'), 'confirmed' => true, 'selected' => [0]];
        $this->postJson(route('keuangan.import.commit'), $payload)->assertOk()->assertJsonPath('year', 2026);
        $this->assertSame(15000000, (int) DB::table('keuangan_bulans')->where('keuangan_bulan_id', 'jan')->value('keuangan_bulan_jumlah'));
        $this->assertSame(200, (int) DB::table('keuangan_bulans')->where('keuangan_bulan_id', 'feb')->value('keuangan_bulan_jumlah'));
        $this->assertSame(2, DB::table('keuangan_bulans')->count());
        $this->postJson(route('keuangan.import.commit'), $payload)->assertStatus(409);
    }

    public function test_changed_data_since_preview_cannot_be_overwritten(): void
    {
        $response = $this->post(route('keuangan.import.preview'), ['file' => $this->file(), 'year' => 2026], ['Accept' => 'application/json'])->assertOk();
        DB::table('keuangan_bulans')->insert(['keuangan_bulan_id' => 'new', 'keuangan_bulan_keuangan_detail_id' => 'aset', 'keuangan_bulan_tahun' => 2026, 'keuangan_bulan_bulan' => 1, 'keuangan_bulan_jumlah' => 999, 'keuangan_bulan_satuan' => 'Rp']);
        $this->postJson(route('keuangan.import.commit'), ['token' => $response->json('token'), 'confirmed' => true, 'selected' => [0]])->assertStatus(409);
        $this->assertSame(999, (int) DB::table('keuangan_bulans')->value('keuangan_bulan_jumlah'));
    }

    public function test_view_only_users_cannot_preview_or_commit(): void
    {
        $this->mock(BaseController::class, fn ($mock) => $mock->shouldReceive('UserAccess')->andReturn(['view' => true, 'edit' => false]));
        $this->postJson(route('keuangan.import.preview'), [])->assertForbidden();
        $this->postJson(route('keuangan.import.commit'), [])->assertForbidden();
    }

    public function test_percent_cells_and_indonesian_numbers_are_read_without_losing_zero_or_negative_values(): void
    {
        $import = new KeuanganImport;
        $this->assertSame('8.5', $import->number(0.085, true));
        $this->assertSame('1234567.89', $import->number('Rp 1.234.567,89'));
        $this->assertSame('-2500', $import->number('(2.500)'));
        $this->assertSame('0', $import->number(0));
        $this->assertNull($import->number(''));
        $this->expectException(\InvalidArgumentException::class);
        $import->number('#DIV/0!');
    }

    public function test_duplicate_months_are_flagged_and_unknown_indicators_are_not_created(): void
    {
        $cell = fn ($value) => ['value' => $value, 'percent' => false];
        $rows = array_map(fn ($row) => array_map($cell, $row), [['Indikator', 'Bulan', 'Nilai', 'Satuan', 'Tahun'], ['Aset Neto', 'Mei', 100, 'Rp', 2026], ['Aset Neto', 'Mei', 200, 'Rp', 2026], ['Aset Neto', 'Juni', 300, 'Rp', 2025], ['Nama lain', 'Mei', 400, 'Rp', 2026]]);
        $plan = (new KeuanganImport)->plan(['Laporan' => $rows], [['id' => 'aset', 'name' => 'Aset Neto', 'group' => 'Indikator Keuangan']], [], 2026, null, '');
        $this->assertCount(2, $plan['rows']);
        $this->assertNotNull($plan['rows'][0]['error']);
        $this->assertNotNull($plan['rows'][1]['error']);
        $this->assertCount(1, $plan['ignored']);
    }
}
