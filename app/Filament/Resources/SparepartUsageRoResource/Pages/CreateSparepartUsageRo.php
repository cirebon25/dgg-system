<?php

namespace App\Filament\Resources\SparepartUsageRoResource\Pages;

use App\Filament\Resources\SparepartUsageRoResource;
use App\Models\SparepartUsageRo;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateSparepartUsageRo extends CreateRecord
{
    protected static string $resource = SparepartUsageRoResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $first = null;

            foreach ($data['items'] as $item) {
                $record = SparepartUsageRo::create([
                    'machine_air_ro_id' => $data['machine_air_ro_id'],
                    'sparepart_ro_id'   => $item['sparepart_ro_id'],
                    'jumlah_pakai'      => $item['jumlah_pakai'],
                    'tanggal_pakai'     => $data['tanggal_pakai'],
                    'keterangan'        => $data['keterangan'] ?? null,
                ]);

                $first ??= $record;
            }

            return $first;
        });
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}