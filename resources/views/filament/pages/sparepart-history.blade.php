<x-filament-panels::page>
    @php
        $summary = $this->summary;
        $grouped = $this->groupedHistory;
        $tipeList = ['MASUK', 'PINJAM', 'PAKAI', 'DEPLOY', 'RETUR', 'ROLLING'];
        $tahunSekarang = (int) now()->format('Y');
    @endphp

    {{-- ============ FILTER ============ --}}
    <x-filament::section>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div>
                <label class="mb-1 block text-sm font-medium">Bulan</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="month">
                        <option value="">Semua Bulan</option>
                        @foreach ($this->namaBulan as $num => $nama)
                            <option value="{{ str_pad($num, 2, '0', STR_PAD_LEFT) }}">{{ $nama }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium">Tahun</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="year">
                        @for ($t = $tahunSekarang + 1; $t >= 2020; $t--)
                            <option value="{{ $t }}">{{ $t }}</option>
                        @endfor
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium">Teknisi</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="technician_id">
                        <option value="">Semua Teknisi</option>
                        @foreach ($this->technicians as $id => $nama)
                            <option value="{{ $id }}">{{ $nama }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium">Sparepart</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="sparepart_id">
                        <option value="">Semua Sparepart</option>
                        @foreach ($this->spareparts as $id => $nama)
                            <option value="{{ $id }}">{{ $nama }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
        </div>
    </x-filament::section>

    {{-- ============ RINGKASAN ============ --}}
    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <x-filament::section>
            <div class="flex items-center gap-4">
                <x-filament::icon icon="heroicon-o-arrow-down-circle" class="h-10 w-10 text-success-500" />
                <div>
                    <div class="text-sm text-gray-500 dark:text-gray-400">Stok Masuk ke Gudang</div>
                    <div class="text-2xl font-bold text-success-500">+{{ number_format($summary['masuk']) }}</div>
                </div>
            </div>
            <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                Barang baru dari supplier + part yang diretur teknisi
            </p>
        </x-filament::section>

        <x-filament::section>
            <div class="flex items-center gap-4">
                <x-filament::icon icon="heroicon-o-arrow-right-circle" class="h-10 w-10 text-info-500" />
                <div>
                    <div class="text-sm text-gray-500 dark:text-gray-400">Sedang Dipinjam Teknisi</div>
                    <div class="text-2xl font-bold text-info-500">{{ number_format($summary['dipinjamkan']) }}</div>
                </div>
            </div>
            <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                Masih milik perusahaan, belum tentu terpakai
            </p>
        </x-filament::section>

        <x-filament::section>
            <div class="flex items-center gap-4">
                <x-filament::icon icon="heroicon-o-wrench-screwdriver" class="h-10 w-10 text-danger-500" />
                <div>
                    <div class="text-sm text-gray-500 dark:text-gray-400">Terpakai Permanen</div>
                    <div class="text-2xl font-bold text-danger-500">-{{ number_format($summary['terpakai']) }}</div>
                </div>
            </div>
            <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                Habis dipakai servis atau terpasang di mesin baru
            </p>
        </x-filament::section>
    </div>

    {{-- ============ KETERANGAN JENIS TRANSAKSI ============ --}}
    <x-filament::section>
        <x-slot name="heading">Keterangan Jenis Transaksi</x-slot>

        <div class="flex flex-wrap gap-2">
            @foreach ($tipeList as $tipe)
                @php $meta = $this->typeMeta($tipe); @endphp
                <x-filament::badge :color="$meta['color']" :icon="$meta['icon']">
                    {{ $meta['label'] }}
                </x-filament::badge>
            @endforeach
        </div>
    </x-filament::section>

    {{-- ============ PILIH PENGELOMPOKAN ============ --}}
    <div class="flex flex-wrap items-center gap-2">
        <span class="text-sm text-gray-500 dark:text-gray-400">Kelompokkan:</span>

        <x-filament::button size="sm" wire:click="setGroupBy('tanggal')" :color="$groupBy === 'tanggal' ? 'primary' : 'gray'">
            Per Tanggal
        </x-filament::button>
        <x-filament::button size="sm" wire:click="setGroupBy('teknisi')" :color="$groupBy === 'teknisi' ? 'primary' : 'gray'">
            Per Teknisi
        </x-filament::button>
        <x-filament::button size="sm" wire:click="setGroupBy('kategori')" :color="$groupBy === 'kategori' ? 'primary' : 'gray'">
            Per Kategori
        </x-filament::button>

        <span class="ml-auto text-sm text-gray-500 dark:text-gray-400">
            {{ number_format($summary['total_transaksi']) }} transaksi
        </span>
    </div>

    {{-- ============ DAFTAR RIWAYAT ============ --}}
    @forelse ($grouped as $key => $items)
        <x-filament::section>
            <x-slot name="heading">
                @if ($groupBy === 'tanggal')
                    {{ $this->formatTanggalIndonesia($key) }}
                @elseif ($groupBy === 'kategori')
                    {{ $this->typeMeta($key)['label'] }}
                @else
                    {{ $key }}
                @endif
            </x-slot>

            @if ($groupBy !== 'tanggal')
                @php $gs = $this->groupSummary($items); @endphp
                <x-slot name="description">
                    {{ $gs['jumlah_transaksi'] }} transaksi
                    · Masuk {{ $gs['masuk'] }}
                    · Pinjam {{ $gs['pinjam'] }}
                    · Pakai {{ $gs['pakai'] }}
                    · Retur {{ $gs['retur'] }}
                </x-slot>
            @endif

            <div class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach ($items as $item)
                    @php $meta = $this->typeMeta($item->tipe); @endphp

                    <div class="flex items-start gap-4 py-4">
                        <x-filament::icon :icon="$meta['icon']"
                            class="mt-1 h-6 w-6 shrink-0 text-{{ $meta['color'] }}-500" />

                        <div class="min-w-0 flex-1">
                            <div class="text-base font-semibold">{{ $item->part }}</div>

                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <x-filament::badge :color="$meta['color']">{{ $meta['label'] }}</x-filament::badge>

                                @if ($item->nama_teknisi && $item->nama_teknisi !== '-')
                                    <x-filament::badge color="gray" icon="heroicon-o-user">
                                        {{ $item->nama_teknisi }}
                                    </x-filament::badge>
                                @endif

                                @if ($groupBy !== 'tanggal')
                                    <span class="text-xs text-gray-500 dark:text-gray-400">
                                        {{ $this->formatTanggalSingkatIndonesia($item->tanggal) }}
                                    </span>
                                @endif
                            </div>

                            @if ($item->keterangan)
                                <div class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $item->keterangan }}
                                </div>
                            @endif
                        </div>

                        @if ($item->tipe !== 'ROLLING')
                            <div class="shrink-0 text-lg font-bold text-{{ $meta['color'] }}-500">
                                {{ $meta['sign'] }}{{ number_format($item->jumlah) }}
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @empty
        <x-filament::section>
            <div class="py-8 text-center text-gray-500 dark:text-gray-400">
                Tidak ada mutasi sparepart pada filter yang dipilih.
            </div>
        </x-filament::section>
    @endforelse

    {{-- ============ LOAD MORE ============ --}}
    @if ($this->hasMore)
        <div class="flex justify-center">
            <x-filament::button color="gray" wire:click="loadMore" wire:loading.attr="disabled">
                Tampilkan lebih banyak
            </x-filament::button>
        </div>
    @endif
</x-filament-panels::page>
