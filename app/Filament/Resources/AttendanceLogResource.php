<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AttendanceLogResource\Pages;
use App\Models\AttendanceLog;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Traits\HasRoleAccess;

class AttendanceLogResource extends Resource
{
    use HasRoleAccess;

    protected static array $allowedRoles = ['admin'];
    protected static ?string $model = AttendanceLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-finger-print';

    protected static ?string $navigationGroup = 'Kepegawaian';

    protected static ?string $navigationLabel = 'Log Absensi';

    protected static ?string $modelLabel = 'Log Absensi';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn(Builder $query) => $query->with('employee'))
            ->columns([
                Tables\Columns\TextColumn::make('employee.name')
                    ->label('Nama')
                    ->placeholder('-')
                    ->searchable(),
                Tables\Columns\TextColumn::make('pin')
                    ->label('PIN')
                    ->searchable(),
                Tables\Columns\TextColumn::make('scan_at')
                    ->label('Waktu Scan')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
            ])
            ->defaultSort('scan_at', 'desc')
            ->filters([
                Tables\Filters\Filter::make('tanggal')
                    ->form([
                        DatePicker::make('dari')->label('Dari')->default(now()->startOfMonth()),
                        DatePicker::make('sampai')->label('Sampai')->default(now()),
                    ])
                    ->query(fn(Builder $query, array $data): Builder => $query
                        ->when($data['dari'] ?? null, fn($q, $d) => $q->whereDate('scan_at', '>=', $d))
                        ->when($data['sampai'] ?? null, fn($q, $d) => $q->whereDate('scan_at', '<=', $d))),
            ])
            ->headerActions([
                Tables\Actions\Action::make('cetak')
                    ->label('Cetak')
                    ->icon('heroicon-o-printer')
                    ->modalHeading('Cetak Laporan Rincian Harian')
                    ->modalSubmitActionLabel('Cetak')
                    ->form([
                        DatePicker::make('dari')
                            ->label('Dari')
                            ->default(now()->startOfMonth())
                            ->required(),
                        DatePicker::make('sampai')
                            ->label('Sampai')
                            ->default(now())
                            ->required()
                            ->afterOrEqual('dari'),
                    ])
                    ->action(function (array $data, $livewire) {
                        $url = route('cetak.rincian-harian', [   // ganti dengan nama dari route:list
                            'dari'   => $data['dari'],
                            'sampai' => $data['sampai'],
                        ]);
                        $livewire->js("window.open('{$url}', '_blank')");
                    }),
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAttendanceLogs::route('/'),
        ];
    }
}
