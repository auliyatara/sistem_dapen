<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema, Route};
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ApplicationActivityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','activitylog.enabled'=>true]);
        DB::purge('sqlite');
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            foreach (['log_name','description','event','subject_type','subject_id','causer_type','causer_id','batch_uuid'] as $field) $table->string($field)->nullable();
            $table->text('properties')->nullable();$table->timestamps();
        });
        $this->actingAs(new User(['user_id'=>'actor','user_nama'=>'Penguji','user_username'=>'tester']));
    }

    public function test_successful_import_is_recorded_without_password_or_uploaded_contents(): void
    {
        Route::middleware('web')->post('/audit-fixture/success',fn()=>response()->json(['message'=>'Berhasil']))->name('keuangan.import.commit');
        $this->postJson('/audit-fixture/success',['password'=>'jangan-disimpan','nik'=>'privat'])->assertOk();
        $log=Activity::first();
        $this->assertSame('Mengimpor data keuangan',$log->description);
        $this->assertSame('actor',$log->causer_id);
        $this->assertStringNotContainsString('jangan-disimpan',$log->properties->toJson());
        $this->assertStringNotContainsString('privat',$log->properties->toJson());
    }

    public function test_failed_actions_previews_and_reads_are_not_reported_as_successful_changes(): void
    {
        Route::middleware('web')->post('/audit-fixture/failure',fn()=>response()->json(['status'=>false]))->name('keuangan_api.store');
        Route::middleware('web')->post('/audit-fixture/preview',fn()=>response()->json(['token'=>'test']))->name('keuangan.import.preview');
        Route::middleware('web')->get('/audit-fixture/read',fn()=>response()->json(['snapshot'=>[]]))->name('investasi.spreadsheet');
        $this->postJson('/audit-fixture/failure')->assertOk();
        $this->postJson('/audit-fixture/preview')->assertOk();
        $this->getJson('/audit-fixture/read')->assertOk();
        $this->assertSame(0,Activity::count());
    }

    public function test_existing_model_activity_is_not_duplicated(): void
    {
        Route::middleware('web')->post('/audit-fixture/model',function(){
            Activity::create(['description'=>'Diubah','log_name'=>'kpi-history','subject_type'=>User::class,'subject_id'=>'actor','causer_type'=>User::class,'causer_id'=>'actor','properties'=>[]]);
            return response()->json(['status'=>true]);
        })->name('kpi.tasks.update');
        $this->postJson('/audit-fixture/model')->assertOk();
        $this->assertSame(1,Activity::count());
        $this->assertSame('kpi-history',Activity::first()->log_name);
    }

    public function test_spreadsheet_sync_is_recorded(): void
    {
        Route::middleware('web')->post('/audit-fixture/sync',fn()=>response()->json(['rows'=>[]]))->name('investasi.spreadsheet.sync');
        $this->postJson('/audit-fixture/sync')->assertOk();
        $this->assertSame('Menyinkronkan spreadsheet investasi',Activity::first()->description);
    }
}
