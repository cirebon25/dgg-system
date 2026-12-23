<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SparepartResource\Pages;
use App\Models\Sparepart;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use App\Filament\Traits\HasRoleAccess;

use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Maatwebsite\Excel\Facades\Excel;

class SparepartResource extends Resource
{
    use HasRoleAccess;

    protected static array $allowedRoles = ['admin'];

    protected static ?string $model = Sparepart::class;

    protected static ?string $navigationIcon = 'heroicon-o-squares-plus';
    protected static ?string $navigationGroup = 'Master Data';
    protected static ?int $navigationSort = 3;
    // ===== GLOBAL SEARCH =====
    protected static bool $globallySearchable = true;

    public static function getGloballySearchableAttributes(): array
    {
        return ['nama_sparepart', 'nama_alias', 'no_part', 'code_part'];
    }

    public static function getGlobalSearchResultTitle(\Illuminate\Database\Eloquent\Model $record): string
    {
        return $record->nama_sparepart;
    }

    public static function getGlobalSearchResultDetails(\Illuminate\Database\Eloquent\Model $record): array
    {
        return [
            'No Part' => $record->no_part ?? '-',
            'Alias'   => $record->nama_alias ?? '-',
            'Stok'    => $record->stok . ' pcs',
        ];
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Informasi Barang')
                    ->schema([
                        Forms\Components\TextInput::make('nama_sparepart')
                            ->label('Nama Sparepart')
                            ->placeholder('Contoh: Toner Super Silver Yellow Polos 500gr')
                            ->required()
                            ->columnSpan(2),

                        Forms\Components\TextInput::make('nama_alias')
                            ->label('Nama Alias / Nama Teknisi')
                            ->placeholder('Contoh: toner blue, toner kuning')
                            ->helperText('Nama yang dikenal teknisi. Pisahkan koma jika lebih dari satu.')
                            ->nullable()
                            ->columnSpan(2),

                        Forms\Components\TextInput::make('code_part')
                            ->label('Code Part')
                            ->nullable()
                            ->required(false),

                        Forms\Components\TextInput::make('no_part')
                            ->label('No Part')
                            ->required(),

                        // Ditambahkan agar stok bisa diisi/diubah juga melalui halaman Form Edit/Create
                        Forms\Components\TextInput::make('stok')
                            ->label('Stok Gudang')
                            ->numeric()
                            ->required()
                            ->default(0),

                        // Batas stok minimum untuk Order Part otomatis
                        Forms\Components\TextInput::make('stok_minimum')
                            ->label('Stok Minimum')
                            ->helperText('Di bawah/sama dengan angka ini, part masuk daftar order otomatis.')
                            ->numeric()
                            ->required()
                            ->default(5),

                        // Pengecualian: matikan untuk part yang jarang keluar
                        Forms\Components\Toggle::make('auto_order')
                            ->label('Ikut Order Otomatis')
                            ->helperText('Matikan untuk part yang jarang terpakai (mis. setahun sekali), agar tidak muncul di draft Order Part.')
                            ->default(true)
                            ->inline(false),

                        Forms\Components\TextInput::make('umur_lembar')
                            ->label('Umur Pakai (lembar)')
                            ->numeric()
                            ->minValue(1)
                            ->helperText('Kosongkan agar dihitung otomatis'),

                        Forms\Components\Textarea::make('keterangan')
                            ->label('Keterangan')
                            ->nullable()
                            ->columnSpanFull(),
                    ])->columns(4),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('no_part', 'asc')
            ->columns([
                TextColumn::make('nama_sparepart')
                    ->label('Nama Sparepart')
                    ->searchable()
                    ->sortable()
                    ->description(
                        fn(Sparepart $record): string => $record->nama_alias
                            ? ' Alias: ' . $record->nama_alias
                            : ''
                    ),

                TextColumn::make('code_part')
                    ->label('Kode Part')
                    ->searchable()
                    ->placeholder('-'),

                TextColumn::make('no_part')
                    ->label('No Part')
                    ->searchable()
                    ->sortable()
                    ->placeholder('-'),

                TextColumn::make('harga_beli')
                    ->label('Harga Beli')
                    ->money('IDR')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('stok')
                    ->label('Stok Gudang')
                    ->badge()
                    ->color(fn(int $state): string => match (true) {
                        $state <= 2 => 'danger',
                        $state <= 5 => 'warning',
                        default     => 'success',
                    })
                    ->weight('bold')
                    ->sortable(),

                TextColumn::make('stok_minimum')
                    ->label('Min')
                    ->sortable()
                    ->toggleable(),

                IconColumn::make('auto_order')
                    ->label('Auto Order')
                    ->boolean()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('auto_order')
                    ->label('Order Otomatis')
                    ->trueLabel('Ikut order otomatis')
                    ->falseLabel('Dikecualikan'),
            ])
            ->headerActions([
                // ===== CETAK PART KELUAR BULANAN (dari Service Log) =====
                Tables\Actions\Action::make('cetakPartKeluar')
                    ->label('Hitung/keluar Part')
                    ->color('primary')
                    ->icon('heroicon-o-printer')
                    ->form([
                        Forms\Components\Select::make('month')
                            ->label('Bulan')
                            ->options([
                                'all' => 'Satu Tahun Penuh',
                                '01' => 'Januari',
                                '02' => 'Februari',
                                '03' => 'Maret',
                                '04' => 'April',
                                '05' => 'Mei',
                                '06' => 'Juni',
                                '07' => 'Juli',
                                '08' => 'Agustus',
                                '09' => 'September',
                                '10' => 'Oktober',
                                '11' => 'November',
                                '12' => 'Desember',
                            ])
                            ->required()
                            ->default(date('m')),
                        Forms\Components\Select::make('year')
                            ->label('Tahun')
                            ->options(array_combine(range(date('Y'), 2024), range(date('Y'), 2024)))
                            ->required()
                            ->default(date('Y')),

                        // Forms\Components\Select::make('customer_id')
                        //     ->label('Customer (opsional)')
                        //     ->options(fn() => \App\Models\Customer::orderBy('nama_customer')->pluck('nama_customer', 'id'))
                        //     ->searchable()
                        //     ->placeholder('Semua customer'),

                        // Bisa pilih lebih dari 1 part. Kosong = semua part.
                        Forms\Components\Select::make('sparepart_ids')
                            ->label('Part (bisa pilih lebih dari 1)')
                            ->options(fn() => static::getOptionsWithAlias())
                            ->multiple()
                            ->searchable()
                            ->placeholder('Semua part'),

                        // Forms\Components\Select::make('customer_id')
                        //     ->label('Customer (opsional)')
                        //     ->options(fn() => \App\Models\Customer::orderBy('nama_customer')->pluck('nama_customer', 'id'))
                        //     ->searchable()
                        //     ->placeholder('Semua customer'),
                    ])
                    ->action(fn(array $data) => redirect()->route('part-keluar.cetak', array_filter($data))),

                Tables\Actions\Action::make('rekapKeluar')
                    ->label('Rekap Part Terpakai')
                    ->color('danger')
                    ->icon('heroicon-o-printer')
                    ->form([
                        Forms\Components\Select::make('month')
                            ->label('Pilih Bulan')
                            ->options([
                                '01' => 'Januari',
                                '02' => 'Februari',
                                '03' => 'Maret',
                                '04' => 'April',
                                '05' => 'Mei',
                                '06' => 'Juni',
                                '07' => 'Juli',
                                '08' => 'Agustus',
                                '09' => 'September',
                                '10' => 'Oktober',
                                '11' => 'November',
                                '12' => 'Desember',
                            ])
                            ->required()
                            ->default(date('m')),
                        Forms\Components\Select::make('year')
                            ->label('Pilih Tahun')
                            ->options(array_combine(range(date('Y'), 2024), range(date('Y'), 2024)))
                            ->required()
                            ->default(date('Y')),
                    ])
                    ->action(fn(array $data) => redirect()->route('sparepart.report.outflow', $data)),

                Tables\Actions\Action::make('cetakRealtime')
                    ->label('Saldo Teknisi&Gudang')
                    ->color('warning')
                    ->icon('heroicon-o-printer')
                    ->url(fn() => route('saldo-sparepart'))
                    ->openUrlInNewTab(),

                Tables\Actions\Action::make('rataPemakaian')
                    ->label('Rata-rata Part')
                    ->icon('heroicon-o-chart-bar')
                    ->form([
                        Forms\Components\Select::make('tahun')
                            ->label('Tahun')
                            ->options(array_combine(range(date('Y'), 2024), range(date('Y'), 2024)))
                            ->default(date('Y'))
                            ->required(),

                        Forms\Components\Select::make('sparepart_ids')
                            ->label('Part (kosong = semua part yang bergerak)')
                            ->options(fn() => static::getOptionsWithAlias())
                            ->multiple()
                            ->searchable()
                            ->placeholder('Semua part'),
                    ])
                    ->action(fn(array $data) => redirect()->route('rata-pemakaian-part', array_filter($data))),

                Tables\Actions\Action::make('cetakLapPartBdg')
                    ->label('Lap Part BDG')
                    ->color('success')
                    ->icon('heroicon-o-printer')
                    ->form([
                        Forms\Components\Select::make('month')
                            ->label('Pilih Bulan')
                            ->options([
                                '01' => 'Januari',
                                '02' => 'Februari',
                                '03' => 'Maret',
                                '04' => 'April',
                                '05' => 'Mei',
                                '06' => 'Juni',
                                '07' => 'Juli',
                                '08' => 'Agustus',
                                '09' => 'September',
                                '10' => 'Oktober',
                                '11' => 'November',
                                '12' => 'Desember',
                            ])
                            ->required()
                            ->default(date('m')),
                        Forms\Components\Select::make('year')
                            ->label('Pilih Tahun')
                            ->options(array_combine(range(date('Y'), 2024), range(date('Y'), 2024)))
                            ->required()
                            ->default(date('Y')),
                    ])
                    ->action(fn(array $data) => redirect()->route('lap-part-bdg', $data)),

                Tables\Actions\CreateAction::make(),
            ])
            ->actions([
                // Tombol cepat untuk edit stok langsung dari tabel baris data
                Tables\Actions\Action::make('editStok')
                    ->label('Edit Stok')
                    ->icon('heroicon-o-pencil-square')
                    ->color('warning')
                    ->form([
                        Forms\Components\TextInput::make('stok')
                            ->label('Jumlah Stok Baru')
                            ->numeric()
                            ->required(),
                    ])
                    ->fillForm(fn(Sparepart $record): array => [
                        'stok' => $record->stok,
                    ])
                    ->action(function (Sparepart $record, array $data): void {
                        $record->update([
                            'stok' => $data['stok'],
                        ]);

                        \Filament\Notifications\Notification::make()
                            ->title('Stok Berhasil Diperbarui')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),

                Tables\Actions\Action::make('kartuStok')
                    ->label('Kartu Stok')
                    ->icon('heroicon-o-document-chart-bar')
                    ->color('info')
                    ->url(fn($record) => route('cetak.kartu-stok-sparepart', $record->id))
                    ->openUrlInNewTab(),

            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    // Pengecualian massal: pilih banyak part sekaligus
                    Tables\Actions\BulkAction::make('matikanAutoOrder')
                        ->label('Kecualikan dari Order Otomatis')
                        ->icon('heroicon-o-bell-slash')
                        ->color('gray')
                        ->requiresConfirmation()
                        ->action(fn(Collection $records) => $records->each->update(['auto_order' => false]))
                        ->deselectRecordsAfterCompletion(),

                    Tables\Actions\BulkAction::make('aktifkanAutoOrder')
                        ->label('Ikutkan ke Order Otomatis')
                        ->icon('heroicon-o-bell')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(fn(Collection $records) => $records->each->update(['auto_order' => true]))
                        ->deselectRecordsAfterCompletion(),

                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListSpareparts::route('/'),
            'create' => Pages\CreateSparepart::route('/create'),
            'edit'   => Pages\EditSparepart::route('/{record}/edit'),
        ];
    }

    public static function getOptionsWithAlias(): array
    {
        return Sparepart::all()
            ->mapWithKeys(fn($s) => [
                $s->id => $s->nama_sparepart . ($s->nama_alias ? " — {$s->nama_alias}" : '')
            ])
            ->toArray();
    }
}
