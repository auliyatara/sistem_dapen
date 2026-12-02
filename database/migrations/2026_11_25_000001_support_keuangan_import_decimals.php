<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // MySQL FLOAT dapat dikonversi ke bilangan biner yang berbeda saat ALTER.
        // Pertahankan nilai yang dibaca aplikasi sebelum perubahan tipe.
        $original = DB::table('keuangan_bulans')->select('keuangan_bulan_id', 'keuangan_bulan_jumlah')->get();
        foreach ($original as $row) {
            if ($row->keuangan_bulan_jumlah !== null && abs((float) $row->keuangan_bulan_jumlah - round((float) $row->keuangan_bulan_jumlah, 4)) > 0.00000001) {
                throw new RuntimeException('Ada nilai dengan lebih dari 4 desimal. Tinjau presisinya sebelum migrasi.');
            }
        }
        if (!Schema::hasColumn('keuangan_bulans', 'keuangan_bulan_satuan')) {
            Schema::table('keuangan_bulans', fn (Blueprint $table) => $table->string('keuangan_bulan_satuan', 4)->nullable());
        }
        Schema::table('keuangan_bulans', fn (Blueprint $table) => $table->decimal('keuangan_bulan_jumlah', 24, 4)->nullable()->change());
        DB::transaction(function () use ($original) {
            foreach ($original as $row) {
                $value = $row->keuangan_bulan_jumlah;
                DB::table('keuangan_bulans')->where('keuangan_bulan_id', $row->keuangan_bulan_id)->update([
                    'keuangan_bulan_jumlah' => is_float($value) ? sprintf('%.4F', $value) : $value,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Pertahankan presisi dan satuan agar rollback tidak membuang data keuangan.
    }
};
