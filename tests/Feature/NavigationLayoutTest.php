<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class NavigationLayoutTest extends TestCase
{
    public function test_navigation_migration_adds_placeholder_and_preserves_existing_permissions(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('menus', function (Blueprint $table) {
            $table->string('menu_id')->primary();
            foreach (['menu_kode','menu_nama','menu_route','menu_parent','menu_icon'] as $field) $table->string($field)->nullable();
            foreach (['menu_level','menu_order','menu_has_child','menu_status'] as $field) $table->integer($field)->default(0);
            $table->timestamps();
        });
        Schema::create('role_accesses', function (Blueprint $table) {$table->string('role_access_id')->primary();$table->string('role_access_role_id');$table->string('role_access_menu_id');$table->timestamps();});
        foreach (['dashboard','riwayat','access','investasi','tata_kelola'] as $i => $code) DB::table('menus')->insert(['menu_id' => $code,'menu_kode' => $code,'menu_nama' => $code,'menu_level' => 1,'menu_order' => $i]);
        DB::table('menus')->insert(['menu_id'=>'kpi','menu_kode'=>'kpi','menu_nama'=>'KPI','menu_level'=>2,'menu_parent'=>'tata_kelola']);
        DB::table('role_accesses')->insert(['role_access_id'=>'existing','role_access_role_id'=>'field','role_access_menu_id'=>'kpi']);
        $migration = require database_path('migrations/2026_11_25_000002_add_administrasi_and_reorder_navigation.php');
        $migration->up();
        $this->assertSame(['dashboard','investasi','administrasi','tata_kelola','access','riwayat'], DB::table('menus')->where('menu_level',1)->orderBy('menu_order')->pluck('menu_kode')->all());
        $this->assertSame('Riwayat Log',DB::table('menus')->where('menu_kode','riwayat')->value('menu_nama'));
        $this->assertSame('administrasi',DB::table('menus')->where('menu_kode','administrasi')->value('menu_route'));
        $this->assertTrue(DB::table('role_accesses')->where('role_access_id','existing')->exists());
        $this->assertSame(3,DB::table('role_accesses')->count());
        $migration->up();
        $this->assertSame(3,DB::table('role_accesses')->count());
        $this->assertSame(1,DB::table('menus')->where('menu_kode','administrasi')->count());
        $this->assertSame(1,DB::table('menus')->where('menu_kode','view_administrasi')->count());
        $move = require database_path('migrations/2026_11_25_000003_move_administrasi_before_investasi.php');
        $move->up();$move->up();
        $this->assertSame(['dashboard','administrasi','investasi','tata_kelola','access','riwayat'], DB::table('menus')->where('menu_level',1)->orderBy('menu_order')->pluck('menu_kode')->all());
    }
}
