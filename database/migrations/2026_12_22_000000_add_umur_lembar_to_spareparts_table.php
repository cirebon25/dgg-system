<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('spareparts', 'umur_lembar')) {
            Schema::table('spareparts', fn (Blueprint $t) => $t->unsignedInteger('umur_lembar')->nullable());
        }
    }
};