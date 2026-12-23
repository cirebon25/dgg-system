<?php

namespace App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TandaTerima extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-document-check';
    protected static ?string $title = 'Tanda Terima';
    protected static string $view = 'filament.pages.tanda-terima';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('buat')
                ->label('Buat tanda terima')
                ->icon('heroicon-o-printer')
                ->form([
                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\Select::make('layout')->label('Ukuran cetak')
                            ->options([2 => 'A4 bagi 2', 4 => 'A4 bagi 4'])
                            ->default(2)->required(),
                        Forms\Components\Select::make('jenis')
                            ->options(['Barang' => 'Barang', 'Sparepart' => 'Sparepart', 'Mesin' => 'Mesin', 'Dokumen' => 'Dokumen'])
                            ->default('Barang')->required(),
                        Forms\Components\TextInput::make('nomor')->label('Nomor'),
                        Forms\Components\DatePicker::make('tanggal')->default(now())->required(),

                        Forms\Components\Select::make('penerima')
                            ->label('Kepada (bisa pilih lebih dari 1)')
                            ->helperText('Pilih 1 customer untuk rangkap, atau pilih beberapa customer (misal 4) agar tiap kotak berbeda customer.')
                            ->multiple()
                            ->options(fn() => DB::table('customers')
                                ->whereNull('deleted_at')
                                ->orderBy('nama_customer')
                                ->pluck('nama_customer', 'nama_customer'))
                            ->searchable()
                            ->preload()
                            ->required()
                            ->createOptionForm([
                                Forms\Components\TextInput::make('nama_customer')
                                    ->label('Nama Customer')
                                    ->required(),
                                Forms\Components\TextInput::make('nomor_telp')
                                    ->label('No. Telepon'),
                                Forms\Components\TextInput::make('kota')
                                    ->label('Kota'),
                                Forms\Components\TextInput::make('alamat')
                                    ->label('Alamat'),
                            ])
                            ->createOptionUsing(function (array $data): string {
                                $nama = strtoupper(trim($data['nama_customer']));
                                $now = now();

                                DB::table('customers')->insert([
                                    'nama_customer' => $nama,
                                    'nomor_telp' => isset($data['nomor_telp']) && $data['nomor_telp'] !== '' ? strtoupper(trim($data['nomor_telp'])) : null,
                                    'kota' => isset($data['kota']) && $data['kota'] !== '' ? strtoupper(trim($data['kota'])) : null,
                                    'alamat' => isset($data['alamat']) && $data['alamat'] !== '' ? strtoupper(trim($data['alamat'])) : null,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ]);

                                return $nama;
                            }),

                        Forms\Components\TextInput::make('pengirim')->label('Yang menyerahkan'),
                    ]),
                    Forms\Components\Repeater::make('items')->label('Daftar item')
                        ->schema([
                            Forms\Components\TextInput::make('nama')->required()->columnSpan(2),
                            Forms\Components\TextInput::make('qty')->numeric()->default(1)->required(),
                            Forms\Components\TextInput::make('ket')->label('No. seri / keterangan')->columnSpan(2),
                        ])->columns(5)->minItems(1),
                ])
                ->action(function (array $data) {
                    $key = (string) Str::uuid();
                    Cache::put("tanda-terima:$key", $data, now()->addHour());

                    return redirect()->route('cetak.tanda-terima', $key);
                }),
        ];
    }
}
