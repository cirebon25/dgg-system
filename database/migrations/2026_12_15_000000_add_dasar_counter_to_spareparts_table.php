<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spareparts', function (Blueprint $table) {
            $table->string('dasar_counter', 10)->default('total');
        });

        // Toner CMY hanya terpakai saat cetak warna.
        DB::table('spareparts')
            ->where(function ($q) {
                $q->where('nama_sparepart', 'like', '%CYAN%')
                    ->orWhere('nama_sparepart', 'like', '%MAGENTA%')
                    ->orWhere('nama_sparepart', 'like', '%YELLOW%');
            })
            ->update(['dasar_counter' => 'color']);
    }

    public function down(): void
    {
        Schema::table('spareparts', function (Blueprint $table) {
            $table->dropColumn('dasar_counter');
        });
    }
};
