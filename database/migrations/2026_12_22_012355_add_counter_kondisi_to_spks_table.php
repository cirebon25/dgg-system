<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('spks', function (Blueprint $t) {
            $t->unsignedInteger('counter_bw')->nullable();
            $t->unsignedInteger('counter_color')->nullable();
            $t->string('kondisi')->nullable();
            $t->string('counter_lama')->nullable();
        });

        DB::table('spks')->where('bentuk', 'Reguler')->update(['bentuk' => 'Rental']);
    }

    public function down(): void
    {
        Schema::table('spks', fn(Blueprint $t) => $t->dropColumn(['counter_bw', 'counter_color', 'kondisi', 'counter_lama']));
    }
};
