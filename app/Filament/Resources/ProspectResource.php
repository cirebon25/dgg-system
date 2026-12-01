<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProspectResource\Pages;
use App\Filament\Traits\HasRoleAccess;
use App\Models\Prospect;
use App\Models\TypeModel;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProspectResource extends Resource
{
    use HasRoleAccess;

    protected static array $allowedRoles = ['admin', 'manager', 'teknisi', 'admin_teknik'];
    protected static ?string $model = Prospect::class;
    protected static ?string $navigationIcon  = 'heroicon-o-building-storefront';
    protected static ?string $navigationLabel = 'Kunjungan Sales';
    protected static ?string $navigationGroup = 'Marketing';

    /**
     * Form pilih bulan & tahun, dipakai bersama oleh tombol
     * "Cetak Laporan Sales" dan "Rincian Laporan Sales".
     */
    protected static function laporanForm(): array
    {
        return [
            Forms\Components\Select::make('month')
                ->label('Bulan')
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
                ->label('Tahun')
                ->options(array_combine(range(date('Y'), 2024), range(date('Y'), 2024)))
                ->required()
                ->default(date('Y')),
        ];
    }

    /**
     * Normalisasi nama untuk perbandingan: buang spasi di ujung,
     * ubah spasi ganda menjadi satu, dan samakan huruf kecil.
     */
    protected static function normalisasiNama(string $nama): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($nama)));
    }

    /**
     * Cari perusahaan yang namanya sama setelah dinormalisasi.
     * Dipakai bersama oleh validasi, pembuatan data baru, dan autofill.
     */
    protected static function cariDuplikat(string $nama, ?int $abaikanId = null): ?Prospect
    {
        $normal = static::normalisasiNama($nama);

        return Prospect::query()
            ->whereRaw("LOWER(TRIM(REPLACE(nama_perusahaan, '  ', ' '))) = ?", [$normal])
            ->when($abaikanId, fn(Builder $q) => $q->whereKeyNot($abaikanId))
            ->with(['visits.marketing'])
            ->first();
    }

    /**
     * Hasil pencarian nama perusahaan untuk dropdown (dibatasi agar ringan).
     */
    protected static function cariNamaPerusahaan(?string $search): array
    {
        return Prospect::query()
            ->when(filled($search), fn(Builder $q) => $q->where('nama_perusahaan', 'like', '%' . $search . '%'))
            ->select('nama_perusahaan')
            ->distinct()
            ->orderBy('nama_perusahaan')
            ->limit(50)
            ->pluck('nama_perusahaan', 'nama_perusahaan')
            ->all();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Informasi Perusahaan')
                    ->schema([
                        Forms\Components\Select::make('nama_perusahaan')
                            ->label('Nama Perusahaan')
                            ->required()
                            ->searchable()
                            ->native(false)
                            ->getSearchResultsUsing(fn(string $search): array => static::cariNamaPerusahaan($search))
                            ->getOptionLabelUsing(fn(?string $value): ?string => $value)
                            ->placeholder('Cari atau tambah perusahaan')
                            ->noSearchResultsMessage('Perusahaan belum ada. Gunakan tombol tambah.')
                            ->createOptionForm([
                                Forms\Components\TextInput::make('nama_perusahaan')
                                    ->label('Nama Perusahaan Baru')
                                    ->required()
                                    ->maxLength(150),
                            ])
                            ->createOptionUsing(function (array $data): string {
                                $nama = trim((string) $data['nama_perusahaan']);
                                $existing = static::cariDuplikat($nama);

                                if ($existing) {
                                    Notification::make()
                                        ->title('Perusahaan sudah ada, data lama dipakai.')
                                        ->warning()
                                        ->send();

                                    return $existing->nama_perusahaan;
                                }

                                return $nama;
                            })
                            ->live()
                            ->afterStateUpdated(function ($state, $set, ?Prospect $record) {
                                if (blank($state)) {
                                    return;
                                }

                                $existing = static::cariDuplikat((string) $state, $record?->getKey());

                                if (! $existing) {
                                    return;
                                }

                                $set('kota', $existing->kota);
                                $set('alamat', $existing->alamat);
                                $set('pic_nama', $existing->pic_nama);
                                $set('pic_jabatan', $existing->pic_jabatan);
                                $set('pic_telp', $existing->pic_telp);
                                $set('status', $existing->status);

                                if ($existing->visits->isNotEmpty()) {
                                    $histori = $existing->visits->map(function ($v) {
                                        return "{$v->marketing?->nama_marketing} ({$v->tanggal_kunjungan?->format('d/m/Y')}) — {$v->hasil_kunjungan}";
                                    })->implode(' | ');

                                    Notification::make()
                                        ->title('⚠️ Perusahaan sudah terdaftar & di-autofill!')
                                        ->body("Histori kunjungan sebelumnya: {$histori}")
                                        ->warning()
                                        ->persistent()
                                        ->send();
                                }
                            }),

                        Forms\Components\TextInput::make('kota')
                            ->label('Kota')
                            ->nullable(),

                        Forms\Components\Textarea::make('alamat')
                            ->label('Alamat')
                            ->nullable()
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('pic_nama')
                            ->label('Nama PIC')
                            ->nullable(),

                        Forms\Components\TextInput::make('pic_jabatan')
                            ->label('Jabatan PIC')
                            ->nullable(),

                        Forms\Components\TextInput::make('pic_telp')
                            ->label('No Telp PIC')
                            ->nullable(),

                        Forms\Components\Select::make('status')
                            ->label('Status Prospek')
                            ->options([
                                'Baru'    => 'Baru',
                                'Proses'  => 'Proses',
                                'Closing' => 'Closing',
                                'Gagal'   => 'Gagal',
                            ])
                            ->default('Baru')
                            ->required(),
                    ])->columns(2),

                Forms\Components\Section::make('Riwayat Kunjungan')
                    ->schema([
                        Forms\Components\Repeater::make('visits')
                            ->relationship()
                            ->schema([
                                Forms\Components\Select::make('marketing_id')
                                    ->relationship('marketing', 'nama_marketing')
                                    ->label('Marketing')
                                    ->required()
                                    ->searchable(),

                                Forms\Components\DatePicker::make('tanggal_kunjungan')
                                    ->label('Tanggal Kunjungan')
                                    ->default(now())
                                    ->required(),

                                Forms\Components\TextInput::make('jenis_mesin_existing')
                                    ->label('Jenis Mesin')
                                    ->default('Fotocopy')
                                    ->placeholder('Contoh: Fotocopy A3'),

                                Forms\Components\Select::make('merk_mesin_existing')
                                    ->label('Merk / Tipe Mesin Existing')
                                    ->options(fn() => TypeModel::query()
                                        ->orderBy('nama_tipe')
                                        ->pluck('nama_tipe', 'nama_tipe')
                                        ->toArray())
                                    ->searchable()
                                    ->getOptionLabelUsing(fn($value) => $value)
                                    ->createOptionForm([
                                        Forms\Components\TextInput::make('nama_tipe')
                                            ->label('Nama Tipe')
                                            ->required()
                                            ->unique('type_models', 'nama_tipe'),
                                    ])
                                    ->createOptionUsing(fn(array $data) => TypeModel::create($data)->nama_tipe)
                                    ->placeholder('Pilih atau cari tipe mesin'),

                                Forms\Components\Select::make('hasil_kunjungan')
                                    ->label('Hasil Kunjungan')
                                    ->options([
                                        'Interest'  => 'Kunjungan awal',
                                        'Follow Up' => 'Follow Up',
                                        'Closing'   => 'Closing',
                                        'Gagal'     => 'Gagal',
                                    ])
                                    ->default('Follow Up')
                                    ->required()
                                    ->live(),

                                Forms\Components\DatePicker::make('tanggal_followup')
                                    ->label('Tanggal Follow-up')
                                    ->helperText('Marketing akan menerima WA pengingat pada tanggal ini.')
                                    ->native(false)
                                    ->displayFormat('d/m/Y')
                                    ->afterOrEqual('tanggal_kunjungan')
                                    ->required(fn(Get $get): bool => $get('hasil_kunjungan') === 'Follow Up'),

                                Forms\Components\Textarea::make('catatan')
                                    ->label('Catatan')
                                    ->columnSpanFull(),
                            ])
                            ->columns(2)
                            ->addActionLabel('+ Tambah Kunjungan')
                            ->defaultItems(1)
                            ->collapsible(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('nama_perusahaan')
                    ->label('Perusahaan')
                    ->searchable()
                    ->description(fn($record) => $record->kota ?? '-'),

                Tables\Columns\TextColumn::make('pic_nama')
                    ->label('PIC')
                    ->searchable()
                    ->description(fn($record) => $record->pic_jabatan ?? '-'),

                Tables\Columns\TextColumn::make('pic_telp')
                    ->label('No. Telp PIC')
                    ->searchable(),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn($state) => match ($state) {
                        'Baru'    => 'gray',
                        'Proses'  => 'warning',
                        'Closing' => 'success',
                        'Gagal'   => 'danger',
                        default   => 'gray',
                    }),

                Tables\Columns\TextColumn::make('visits_count')
                    ->label('Jumlah Visit')
                    ->counts('visits')
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('lastVisit.marketing.nama_marketing')
                    ->label('Visit Terakhir Oleh'),

                Tables\Columns\TextColumn::make('lastVisit.tanggal_kunjungan')
                    ->label('Tgl Visit Terakhir')
                    ->date('d/m/Y'),

                Tables\Columns\TextColumn::make('lastVisit.tanggal_followup')
                    ->label('Follow-up Berikutnya')
                    ->date('d/m/Y')
                    ->placeholder('-'),
            ])
            ->headerActions([
                // Ringkasan eksekutif untuk keputusan manajemen
                Tables\Actions\Action::make('cetakLaporan')
                    ->label('Cetak Laporan Sales')
                    ->icon('heroicon-o-printer')
                    ->color('success')
                    ->form(static::laporanForm())
                    ->action(fn(array $data) => redirect()->route('prospect.laporan', $data)),

                // Daftar kunjungan lengkap per marketing
                Tables\Actions\Action::make('rincianLaporan')
                    ->label('Rincian Laporan Sales')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->form(static::laporanForm())
                    ->action(fn(array $data) => redirect()->route('prospect.laporan.rincian', $data)),

                Tables\Actions\CreateAction::make(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'Baru'    => 'Baru',
                        'Proses'  => 'Proses',
                        'Closing' => 'Closing',
                        'Gagal'   => 'Gagal',
                    ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->defaultSort('updated_at', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withCount('visits')
            ->with(['lastVisit.marketing']);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListProspects::route('/'),
            'create' => Pages\CreateProspect::route('/create'),
            'edit'   => Pages\EditProspect::route('/{record}/edit'),
        ];
    }
}
