<?php

namespace App\Filament\Resources\SpkResource\Pages;

use App\Filament\Resources\SpkResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateSpk extends CreateRecord
{
    protected static string $resource = SpkResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(fn() => parent::handleRecordCreation($data), 3);
    }
}
