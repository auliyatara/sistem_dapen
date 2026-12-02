<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            $roots = DB::table('menus')->where('menu_level', 1)->orderBy('menu_order')->get();
            $administrasi = $roots->firstWhere('menu_kode', 'administrasi');
            if (!$administrasi || !$roots->firstWhere('menu_kode', 'investasi')) return;
            $ordered = [];
            foreach ($roots as $menu) {
                if ($menu->menu_kode === 'administrasi') continue;
                if ($menu->menu_kode === 'investasi') $ordered[] = $administrasi;
                $ordered[] = $menu;
            }
            foreach ($ordered as $index => $menu) DB::table('menus')->where('menu_id', $menu->menu_id)->update(['menu_order' => ($index+1)*10]);
            if (\Illuminate\Support\Facades\Schema::hasTable('menu_storages')) DB::table('menu_storages')->update(['menu_storage_value' => Str::lower(Str::random(16)), 'updated_at' => now()]);
        });
    }

    public function down(): void {}
};
