<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class SparepartUsageRo extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function ($usage) {
            $part = SparepartRo::lockForUpdate()->find($usage->sparepart_ro_id);

            if (! $part || $part->stok < $usage->jumlah_pakai) {
                throw new \RuntimeException(
                    'Stok ' . ($part->nama_sparepart ?? 'sparepart') . ' tidak cukup (sisa: ' . ($part->stok ?? 0) . ')'
                );
            }
        });

        static::created(function ($usage) {
            SparepartRo::whereKey($usage->sparepart_ro_id)
                ->decrement('stok', $usage->jumlah_pakai);
        });

        static::updating(function ($usage) {
            DB::transaction(function () use ($usage) {
                // kembalikan stok lama, lalu potong stok baru
                SparepartRo::whereKey($usage->getOriginal('sparepart_ro_id'))
                    ->increment('stok', $usage->getOriginal('jumlah_pakai'));

                $part = SparepartRo::lockForUpdate()->find($usage->sparepart_ro_id);

                if (! $part || $part->stok < $usage->jumlah_pakai) {
                    throw new \RuntimeException('Stok tidak cukup untuk perubahan ini.');
                }

                $part->decrement('stok', $usage->jumlah_pakai);
            });
        });

        static::deleted(function ($usage) {
            SparepartRo::whereKey($usage->sparepart_ro_id)
                ->increment('stok', $usage->jumlah_pakai);
        });
    }

    public function machineAirRo()
    {
        return $this->belongsTo(MachineAirRo::class);
    }

    public function sparepartRo()
    {
        return $this->belongsTo(SparepartRo::class);
    }
}