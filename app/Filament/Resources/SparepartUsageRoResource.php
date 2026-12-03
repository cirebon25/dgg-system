<?php

namespace App\Filament\Resources;

use App\Filament\Traits\HasRoleAccess;
use App\Models\MachineAirRo;
use App\Models\SparepartRo;
use App\Models\SparepartUsageRo;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SparepartUsageRoResource extends Resource
{
    use HasRoleAccess;

    protected static array $allowedRoles = ['admin'];

    protected static ?string $model = SparepartUsageRo::class;

    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static ?string $navigationLabel = 'Pemakaian Sparepart RO';

    protected static ?string $navigationGroup = 'Manajemen Mesin RO';

    public static function customerNama($machineId): string
    {
        if (! $machineId) {
            return '';
        }

        $customer = MachineAirRo::with('customerRo')->find($machineId)?->customerRo;

        return $customer
            ? "{$customer->nama_customer} ({$customer->lokasi})"
            : '- (mesin belum terpasang di customer)';
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('machine_air_ro_id')
                    ->label('Mesin RO (sudah terpasang)')
                    ->relationship(
                        name: 'machineAirRo',
                        titleAttribute: 'serial_number',
                        modifyQueryUsing: fn(Builder $query) => $query
                            ->where('status', 'Rental')
                            ->whereNotNull('customer_ro_id'),
                    )
                    ->getOptionLabelFromRecordUsing(fn($record) => "{$record->serial_number} - {$record->tipe_mesin}")
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn($state, Forms\Set $set) => $set('customer_nama', static::customerNama($state))),
                Forms\Components\TextInput::make('customer_nama')
                    ->label('Customer')
                    ->disabled()
                    ->dehydrated(false)
                    ->placeholder('Terisi otomatis setelah pilih mesin')
                    ->afterStateHydrated(
                        fn(Forms\Get $get, Forms\Set $set) =>
                        $set('customer_nama', static::customerNama($get('machine_air_ro_id')))
                    ),

                Forms\Components\DatePicker::make('tanggal_pakai')
                    ->label('Tanggal Pakai')
                    ->default(now())
                    ->required(),

                // ===== CREATE: banyak part sekaligus (maks 10) =====
                Forms\Components\Repeater::make('items')
                    ->label('Sparepart yang Dipakai')
                    ->visibleOn('create')
                    ->schema([
                        Forms\Components\Select::make('sparepart_ro_id')
                            ->label('Sparepart')
                            ->options(fn() => SparepartRo::orderBy('nama_sparepart')->get()
                                ->mapWithKeys(fn($p) => [$p->id => "{$p->nama_sparepart} (stok: {$p->stok})"]))
                            ->searchable()
                            ->required()
                            ->distinct()
                            ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                            ->columnSpan(3),

                        Forms\Components\TextInput::make('jumlah_pakai')
                            ->label('Jumlah')
                            ->numeric()
                            ->minValue(1)
                            ->default(1)
                            ->required()
                            ->rules([
                                fn(Forms\Get $get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                                    $stok = SparepartRo::find($get('sparepart_ro_id'))?->stok ?? 0;
                                    if ($value > $stok) {
                                        $fail("Stok tidak cukup (sisa: {$stok}).");
                                    }
                                },
                            ]),
                    ])
                    ->columns(4)
                    ->defaultItems(1)
                    ->minItems(1)
                    ->maxItems(10)
                    ->addActionLabel('+ Tambah Part')
                    ->columnSpanFull(),

                // ===== EDIT: satu part per record =====
                Forms\Components\Select::make('sparepart_ro_id')
                    ->label('Sparepart')
                    ->relationship('sparepartRo', 'nama_sparepart')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->visibleOn('edit'),

                Forms\Components\TextInput::make('jumlah_pakai')
                    ->label('Jumlah Pakai')
                    ->numeric()
                    ->minValue(1)
                    ->default(1)
                    ->required()
                    ->visibleOn('edit'),

                Forms\Components\Textarea::make('keterangan')
                    ->label('Keterangan / Penggantian')
                    ->maxLength(65535)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('tanggal_pakai')
                    ->label('Tanggal')
                    ->date()
                    ->sortable(),

                Tables\Columns\TextColumn::make('machineAirRo.serial_number')
                    ->label('Serial Number Mesin')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('machineAirRo.customerRo.nama_customer')
                    ->label('Customer')
                    ->placeholder('-')
                    ->searchable(),

                Tables\Columns\TextColumn::make('sparepartRo.nama_sparepart')
                    ->label('Sparepart')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('jumlah_pakai')
                    ->label('Jumlah')
                    ->sortable(),

                Tables\Columns\TextColumn::make('keterangan')
                    ->label('Keterangan')
                    ->limit(50),
            ])
            ->filters([])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('tanggal_pakai', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => \App\Filament\Resources\SparepartUsageRoResource\Pages\ListSparepartUsageRos::route('/'),
            'create' => \App\Filament\Resources\SparepartUsageRoResource\Pages\CreateSparepartUsageRo::route('/create'),
            'edit' => \App\Filament\Resources\SparepartUsageRoResource\Pages\EditSparepartUsageRo::route('/{record}/edit'),
        ];
    }
}