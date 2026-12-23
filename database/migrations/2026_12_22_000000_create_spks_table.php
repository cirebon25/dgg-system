<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('spks', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('urutan');
            $t->unsignedSmallInteger('tahun');
            $t->string('no_spk')->unique();
            $t->date('tanggal');
            $t->string('jenis')->default('Baru');
            $t->string('kode')->nullable();
            $t->foreignId('customer_id')->nullable();
            $t->string('nama_customer');
            $t->text('alamat')->nullable();
            $t->string('telepon')->nullable();
            $t->string('merk_type')->nullable();
            $t->string('warna')->nullable();
            $t->string('no_seri')->nullable();
            $t->string('bentuk')->default('Reguler');
            $t->date('tanggal_pasang')->nullable();
            $t->json('perlengkapan')->nullable();
            $t->json('multifunction')->nullable();
            $t->string('type_lama')->nullable();
            $t->string('no_seri_lama')->nullable();
            $t->string('kode_customer')->nullable();
            $t->json('alasan')->nullable();
            $t->string('alasan_lain')->nullable();
            $t->timestamps();
            $t->unique(['tahun', 'urutan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spks');
    }
};
