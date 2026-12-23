<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Spk extends Model
{
    const PERLENGKAPAN = ['ADF', 'TRAFO', 'STABILIZER', 'PAPER TRAY', 'TONER', 'FULL CASETTE', 'MEJA', 'FINISHER'];
    const MULTI = ['PRINT', 'FAX', 'SEND', 'WIFI'];
    const ALASAN = ['SERING PAPER JAM', 'SERING ERROR', 'HASIL TIDAK STABIL', 'COVER BODY JELEK', 'COUNTER RUSAK', 'SERING LOADING', 'PEREMAJAAN MESIN', 'CUSTOMER MINTA GANTI', 'GANTI TYPE MESIN'];

    protected $guarded = ['id'];

    protected $casts = [
        'tanggal' => 'date',
        'tanggal_pasang' => 'date',
        'perlengkapan' => 'array',
        'multifunction' => 'array',
        'alasan' => 'array',
    ];

    // Nomor otomatis, mulai dari 001 lagi tiap tahun
    protected static function booted(): void
    {
        static::creating(function (Spk $spk) {
            $tgl = $spk->tanggal ?? now();
            $spk->tahun = $tgl->year;
            $spk->urutan = (int) static::where('tahun', $tgl->year)->lockForUpdate()->max('urutan') + 1;
            $romawi = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$tgl->month - 1];
            $spk->no_spk = sprintf('%03d/SPK/DGG-CRB/%s/%d', $spk->urutan, $romawi, $tgl->year);
        });
    }
}
