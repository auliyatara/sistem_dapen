<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            $administrasi = DB::table('menus')->where('menu_kode', 'administrasi')->first();
            if (!$administrasi) {
                $id = Str::lower(Str::random(16));
                DB::table('menus')->insert([
                    'menu_id' => $id, 'menu_kode' => 'administrasi', 'menu_nama' => 'Administrasi',
                    'menu_route' => 'administrasi', 'menu_level' => 1, 'menu_parent' => '',
                    'menu_order' => 150, 'menu_has_child' => false, 'menu_status' => 1, 'menu_icon' => '',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $administrasi = DB::table('menus')->where('menu_id', $id)->first();
            }
            $view = DB::table('menus')->where('menu_parent', $administrasi->menu_id)->where('menu_nama', 'View Data')->first();
            if (!$view) {
                $id = Str::lower(Str::random(16));
                DB::table('menus')->insert([
                    'menu_id' => $id, 'menu_kode' => 'view_administrasi', 'menu_nama' => 'View Data',
                    'menu_route' => 'view_administrasi', 'menu_level' => 3, 'menu_parent' => $administrasi->menu_id,
                    'menu_order' => 1, 'menu_has_child' => false, 'menu_status' => 1, 'menu_icon' => '',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $view = DB::table('menus')->where('menu_id', $id)->first();
            }
            // Halaman kosong mengikuti siapa yang sudah dapat melihat Tata Kelola.
            $tata = DB::table('menus')->where('menu_kode', 'tata_kelola')->first();
            if ($tata) {
                $children = DB::table('menus')->where('menu_parent', $tata->menu_id)->pluck('menu_id')->all();
                $actions = DB::table('menus')->whereIn('menu_parent', $children)->pluck('menu_id')->all();
                $roles = DB::table('role_accesses')->whereIn('role_access_menu_id', array_merge([$tata->menu_id], $children, $actions))->distinct()->pluck('role_access_role_id');
                foreach ($roles as $role) foreach ([$administrasi->menu_id, $view->menu_id] as $menuId) {
                    $key = ['role_access_role_id' => $role, 'role_access_menu_id' => $menuId];
                    if (!DB::table('role_accesses')->where($key)->exists()) DB::table('role_accesses')->insert(array_merge($key, [
                        'role_access_id' => Str::lower(Str::random(16)), 'created_at' => now(), 'updated_at' => now(),
                    ]));
                }
            }
            DB::table('menus')->where('menu_kode', 'riwayat')->update(['menu_nama' => 'Riwayat Log', 'updated_at' => now()]);
            $roots = DB::table('menus')->where('menu_level', 1)->orderBy('menu_order')->orderBy('created_at')->get();
            $access = $roots->firstWhere('menu_kode', 'access');
            $history = $roots->firstWhere('menu_kode', 'riwayat');
            $ordered = [];
            foreach ($roots as $menu) {
                if (in_array($menu->menu_kode, ['access', 'riwayat', 'administrasi'], true)) continue;
                if ($menu->menu_kode === 'tata_kelola') $ordered[] = $administrasi;
                $ordered[] = $menu;
                if ($menu->menu_kode === 'tata_kelola' && $access) $ordered[] = $access;
            }
            if (!$tata) { $ordered[] = $administrasi; if ($access) $ordered[] = $access; }
            if ($history) $ordered[] = $history;
            foreach ($ordered as $index => $menu) DB::table('menus')->where('menu_id', $menu->menu_id)->update(['menu_order' => ($index + 1) * 10]);
            if (\Illuminate\Support\Facades\Schema::hasTable('menu_storages')) DB::table('menu_storages')->update(['menu_storage_value' => Str::lower(Str::random(16)), 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // Tidak menghapus menu atau izin pengguna ketika rollback.
    }
};
