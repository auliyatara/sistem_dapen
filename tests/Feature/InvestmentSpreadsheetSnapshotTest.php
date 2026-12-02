<?php

namespace Tests\Feature;

use App\Services\InvestmentSpreadsheetSnapshot;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvestmentSpreadsheetSnapshotTest extends TestCase
{
    public function test_saved_snapshot_survives_a_new_service_instance_without_leaking_to_another_year(): void
    {
        Storage::fake('local');
        $data = ['rows' => [['name' => 'BUMI', 'history' => [['date' => '2026-07-16']]]], 'warnings' => [], 'read_at' => '16-11-2026 15:00:00'];
        (new InvestmentSpreadsheetSnapshot)->save(2026, $data);
        $this->assertSame($data, (new InvestmentSpreadsheetSnapshot)->read(2026));
        $this->assertNull((new InvestmentSpreadsheetSnapshot)->read(2027));
    }

    public function test_failed_partial_sync_keeps_previous_snapshot_and_successful_sync_replaces_it(): void
    {
        Storage::fake('local');
        $snapshot = new InvestmentSpreadsheetSnapshot;
        $original = ['rows' => [['name' => 'BUMI']], 'warnings' => []];
        $snapshot->save(2026, $original);
        try {
            $snapshot->save(2026, ['rows' => [], 'warnings' => ['Sheet gagal dibaca']]);
            $this->fail('Partial results must not overwrite the previous snapshot.');
        } catch (\RuntimeException $exception) {
            $this->assertSame($original, $snapshot->read(2026));
        }
        $new = ['rows' => [['name' => 'MEDCO']], 'warnings' => []];
        $snapshot->save(2026, $new);
        $this->assertSame($new, $snapshot->read(2026));
    }
}
