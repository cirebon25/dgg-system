<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SpkResource\Pages;
use App\Models\{Customer, Machine, Spk};
use Filament\Forms\Components as F;
use Filament\Forms\{Form, Get, Set};
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class SpkResource extends Resource
{
    protected static ?string $model = Spk::class;
    protected static ?string $navigationIcon = 'heroicon-o-truck';
    protected static ?string $navigationLabel = 'Surat Perintah Kirim';
    protected static ?string $modelLabel = 'SPK Mesin';
    protected static ?string $pluralModelLabel = 'SPK Mesin';

    // Mesin yang bisa dikirim (status selain Rented)
    protected static function seriTersedia(?string $terpilih): array
    {
        return self::labelSeri(Machine::query()->where(fn($q) => $q
            ->where('status', '!=', 'Rented')
            ->orWhere('serial_number', $terpilih)));
    }

    // Mesin lama: milik customer terpilih; kalau tidak ketemu, semua yang Rented
    protected static function seriLama($customerId, ?string $terpilih): array
    {
        $rented = fn() => Machine::query()->where('status', 'Rented');

        $milik = $customerId ? self::labelSeri($rented()->where(fn($q) => $q
            ->where('customer_id', $customerId)
            ->orWhereHas('deployment', fn($d) => $d->where('customer_id', $customerId)))) : [];

        $opsi = $milik ?: self::labelSeri($rented());

        return $terpilih ? $opsi + [$terpilih => $terpilih] : $opsi;
    }

    protected static function labelSeri($query): array
    {
        return $query->whereNotNull('serial_number')->orderBy('serial_number')->get()
            ->mapWithKeys(fn(Machine $m) => [$m->serial_number => trim("{$m->serial_number} - {$m->tipe_model}", ' -')])
            ->all();
    }

    protected static function opsi(array $a): array
    {
        return array_combine($a, $a);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            F\Section::make('Data Surat')->columns(['default' => 1, 'md' => 4])->schema([
                F\TextInput::make('no_spk')->label('No.')->placeholder('Otomatis')->disabled()->dehydrated(false),
                F\DatePicker::make('tanggal')->default(now())->required(),
                F\ToggleButtons::make('jenis')->options(self::opsi(['Baru', 'Ganti']))->default('Baru')->inline()->grouped()->live()->required(),
                F\TextInput::make('kode')->label('Kode (kotak kanan atas)'),
            ]),
            F\Section::make('Kirim Kepada')->columns(['default' => 1, 'md' => 2])->schema([
                F\Select::make('customer_id')->label('Pilih Customer')
                    ->options(fn() => Customer::orderBy('nama_customer')->pluck('nama_customer', 'id'))
                    ->searchable()->live()
                    ->afterStateUpdated(function ($state, Set $set) {
                        $c = Customer::find($state);
                        $set('nama_customer', $c?->nama_customer);
                        $set('alamat', $c?->alamat);
                        $set('telepon', $c?->no_telp);
                        $set('no_seri_lama', null);
                        $set('type_lama', null);
                        $set('counter_lama', null);
                    }),
                F\TextInput::make('nama_customer')->label('Nama Perusahaan / Customer')->required(),
                F\TextInput::make('telepon')->label('Nomor Tlp / HP'),
                F\Textarea::make('alamat')->rows(2),
            ]),
            F\Section::make('Mesin Fotocopy')->columns(['default' => 1, 'md' => 6])->schema([
                F\Select::make('no_seri')->columnSpan(['md' => 3])->label('No. Seri Mesin')
                    ->options(fn(Get $get) => self::seriTersedia($get('no_seri')))
                    ->searchable()->live()->required()
                    ->afterStateUpdated(function ($state, Set $set) {
                        $m = Machine::where('serial_number', $state)->first();
                        $set('merk_type', $m?->tipe_model);
                        $set('counter_bw', $m?->counter_bw);
                        $set('counter_color', $m?->counter_color);
                    }),
                F\TextInput::make('merk_type')->columnSpan(['md' => 3])->label('Merk / Type Mesin'),
                F\ToggleButtons::make('warna')->columnSpan(['md' => 2])->label('BW / Color')->options(self::opsi(['BW', 'COLOR']))->inline()->grouped(),
                F\TextInput::make('counter_bw')->columnSpan(['md' => 2])->label('Counter Awal BW')->numeric()->minValue(0),
                F\TextInput::make('counter_color')->columnSpan(['md' => 2])->label('Counter Awal Color')->numeric()->minValue(0),
                F\ToggleButtons::make('kondisi')->columnSpan(['md' => 2])->label('Kondisi Mesin')->options(self::opsi(['Eks Rental', 'Eks Luar', 'Baru']))->inline()->grouped(),
                F\ToggleButtons::make('bentuk')->columnSpan(['md' => 2])->label('Bentuk Pemasangan')->options(self::opsi(['Rental', 'Short Time', 'Demo']))->default('Rental')->inline()->grouped()->required(),
                F\DatePicker::make('tanggal_pasang')->columnSpan(['md' => 2])->label('Tanggal Pemasangan'),
            ]),
            F\Section::make('Perlengkapan')->columns(['default' => 1, 'md' => 3])->schema([
                F\CheckboxList::make('perlengkapan')->label('Perlengkapan Mesin')->options(self::opsi(Spk::PERLENGKAPAN))->columns(2)->columnSpan(['md' => 2]),
                F\CheckboxList::make('multifunction')->options(self::opsi(Spk::MULTI)),
            ]),
            F\Section::make('Data Mesin Lama')->columns(3)->visible(fn(Get $get) => $get('jenis') === 'Ganti')->schema([
                F\Select::make('no_seri_lama')->label('No. Seri Lama')
                    ->options(fn(Get $get) => self::seriLama($get('customer_id'), $get('no_seri_lama')))
                    ->searchable()->live()->required()
                    ->afterStateUpdated(function ($state, Set $set) {
                        $m = Machine::where('serial_number', $state)->first();
                        $set('type_lama', $m?->tipe_model);
                        $set('counter_lama', $m?->counter_bw);
                    }),
                F\TextInput::make('type_lama')->label('Type Mesin Lama'),
                F\TextInput::make('counter_lama')->label('Counter Lama'),
                F\TextInput::make('kode_customer'),
                F\CheckboxList::make('alasan')->label('Alasan Mesin Diganti')->options(self::opsi(Spk::ALASAN))->columns(3)->columnSpanFull(),
                F\TextInput::make('alasan_lain')->label('DLL')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('no_spk')->label('No.')->searchable(),
            Tables\Columns\TextColumn::make('tanggal')->date('d/m/Y')->sortable(),
            Tables\Columns\TextColumn::make('jenis')->badge(),
            Tables\Columns\TextColumn::make('nama_customer')->searchable(),
            Tables\Columns\TextColumn::make('no_seri')->label('No. Seri')->searchable(),
        ])->defaultSort('id', 'desc')->actions([
            Tables\Actions\Action::make('cetak')->icon('heroicon-o-printer')
                ->url(fn(Spk $record) => route('cetak.spk', $record))->openUrlInNewTab(),
            Tables\Actions\EditAction::make(),
            Tables\Actions\DeleteAction::make(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSpks::route('/'),
            'create' => Pages\CreateSpk::route('/create'),
            'edit' => Pages\EditSpk::route('/{record}/edit'),
        ];
    }
}
