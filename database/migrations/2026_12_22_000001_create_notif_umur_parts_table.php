<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('notif_umur_parts')) {
            Schema::create('notif_umur_parts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('detail_id')->unique();
                $t->timestamp('dikirim_at');
            });
        }
    }
};