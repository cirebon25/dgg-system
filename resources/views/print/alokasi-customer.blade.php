@extends('print.layout')

@section('title', 'Laporan Alokasi Customer')

@push('head')
    <style>
        @page {
            margin: 12mm 10mm;
        }

        body {
            font-family: sans-serif;
            font-size: 11px;
            color: #111827;
        }

        .report-header {
            text-align: center;
            margin-bottom: 10px;
        }

        .report-title {
            font-size: 16px;
            font-weight: bold;
            margin: 0 0 3px 0;
        }

        .rayon-subtitle {
            font-size: 12px;
            font-weight: bold;
            margin: 0;
        }

        .teknisi-header {
            font-weight: bold;
            font-size: 11.5px;
            margin-top: 12px;
            margin-bottom: 4px;
            page-break-after: avoid;
            break-after: avoid;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 0;
            table-layout: fixed;
        }

        thead {
            display: table-header-group;
        }

        tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        th,
        td {
            border: 1px solid #000;
            padding: 5px 6px;
            text-align: left;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        th {
            background: #e5e7eb;
            text-align: center;
            font-weight: bold;
        }

        .text-center {
            text-align: center;
        }

        .text-right {
            text-align: right;
        }

        .nowrap {
            white-space: nowrap;
        }

        .subtotal-row {
            background: #f9fafb;
            font-weight: bold;
        }

        .rayon-total-row {
            background: #f3f4f6;
            font-weight: bold;
        }

        .grand-total-row {
            background: #e5e7eb;
            font-weight: bold;
        }

        .rayon-total-box {
            margin-top: 12px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        @media print {
            .page-break {
                break-before: page;
                page-break-before: always;
            }
        }
    </style>
@endpush

@section('content')
    @php
        $loopIndex = 0;
        // $grandTotalHarga = 0;
        $grandTotalUnit = 0;
        $rekapRayon = [];

        // Helper ambil nama kota customer (sesuaikan field jika berbeda, misal: kota / city / kabupaten)
        $getKota = function ($d) {
            $customer = $d->customer;
            $kota =
                data_get($customer, 'kota') ??
                (data_get($customer, 'city') ?? (data_get($customer, 'kabupaten') ?? ''));

            $kota = trim((string) $kota);
            return $kota !== '' ? $kota : 'Tanpa Kota';
        };

        // Ambil nama teknisi terakhir per mesin dari Service Log (1 query saja)
        $machineIds = collect($rayons)->flatten(1)->pluck('machine_id')->filter()->unique()->values();

        $teknisiByMachine = \App\Models\ServiceLog::with('technician')
            ->whereIn('machine_id', $machineIds)
            ->whereNotNull('technician_id')
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get()
            ->groupBy('machine_id')
            ->map(fn($logs) => optional($logs->last()->technician)->nama_technician);
    @endphp

    @foreach ($rayons as $namaRayon => $items)
        @php
            $loopIndex++;
            // $rayonHarga = 0;
            $rayonUnit = $items->count();
            $grandTotalUnit += $rayonUnit;

            $perTeknisi = $items
                ->groupBy(function ($d) use ($teknisiByMachine) {
                    return optional($d->technician)->nama_technician ??
                        (optional(optional($d->customer)->technician)->nama_technician ??
                            ($teknisiByMachine[$d->machine_id] ?? 'Tanpa Teknisi'));
                })
                ->sortKeys();
        @endphp

        <div class="{{ $loopIndex > 1 ? 'page-break' : '' }}">
            <div class="report-header">
                <div class="report-title">DAFTAR ALOKASI UNIT CUSTOMER</div>
                <div class="rayon-subtitle">RAYON: {{ strtoupper($namaRayon) }}</div>
            </div>

            @foreach ($perTeknisi as $namaTeknisi => $rows)
                @php
                    // Urutkan baris di dalam 1 teknisi berdasarkan kota (tanpa memecah tabel/blok)
                    $sortedRows = $rows->sortBy(
                        fn($d) => mb_strtolower($getKota($d)) . '|' . mb_strtolower($d->customer->nama_customer ?? ''),
                        SORT_NATURAL,
                    );

                    // $teknisiHarga = 0;
                    $no = 0;
                @endphp

                <div class="teknisi-section">
                    <div class="teknisi-header">TEKNISI: {{ strtoupper($namaTeknisi) }}</div>

                    <table>
                        <colgroup>
                            <col style="width: 5%;">
                            <col style="width: 34%;">
                            <col style="width: 16%;">
                            <col style="width: 16%;">
                            <col style="width: 17%;">
                            <col style="width: 12%;">
                            {{-- <col style="width: 13%;"> --}}
                        </colgroup>
                        <thead>
                            <tr>
                                <th>NO</th>
                                <th>NAMA CUSTOMER</th>
                                <th>KOTA</th>
                                <th>TIPE MESIN</th>
                                <th>SN MESIN</th>
                                <th>TGL PASANG</th>
                                {{-- <th>HARGA SEWA</th> --}}
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sortedRows as $d)
                                @php
                                    // $teknisiHarga += $d->harga_sewa ?? 0;
                                    $no++;
                                    $kotaCustomer = $getKota($d);
                                    $tglPasang = optional($d->machine->deployment)->tanggal_instal
                                        ? \Carbon\Carbon::parse($d->machine->deployment->tanggal_instal)->format(
                                            'd/m/Y',
                                        )
                                        : ($d->tanggal_mulai
                                            ? $d->tanggal_mulai->format('d/m/Y')
                                            : '-');
                                @endphp
                                <tr>
                                    <td class="text-center">{{ $no }}</td>
                                    <td>{{ $d->customer->nama_customer ?? '-' }}</td>
                                    <td>{{ strtoupper($kotaCustomer) }}</td>
                                    <td>{{ $d->machine->tipe_model ?? '-' }}</td>
                                    <td>{{ $d->machine->serial_number ?? '-' }}</td>
                                    <td class="text-center nowrap">{{ $tglPasang }}</td>
                                    {{-- <td class="text-right nowrap">
                                        Rp {{ number_format($d->harga_sewa ?? 0, 0, ',', '.') }}
                                    </td> --}}
                                </tr>
                            @endforeach

                            {{-- @php $rayonHarga += $teknisiHarga; @endphp --}}

                            <tr class="subtotal-row">
                                <td colspan="6" class="text-right">
                                    TOTAL TEKNISI {{ strtoupper($namaTeknisi) }} ({{ $sortedRows->count() }} Unit)
                                </td>
                                {{-- <td class="text-right nowrap">Rp {{ number_format($teknisiHarga, 0, ',', '.') }}</td> --}}
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endforeach

            @php
                // $grandTotalHarga += $rayonHarga;
                // $rekapRayon[$namaRayon] = ['unit' => $rayonUnit, 'harga' => $rayonHarga];
                $rekapRayon[$namaRayon] = ['unit' => $rayonUnit];
            @endphp

            <div class="rayon-total-box">
                <table>
                    {{-- <colgroup>
                        <col style="width: 87%;">
                        <col style="width: 13%;">
                    </colgroup> --}}
                    <tr class="rayon-total-row">
                        <td class="text-right">
                            TOTAL RAYON {{ strtoupper($namaRayon) }} ({{ $rayonUnit }} Unit)
                        </td>
                        {{-- <td class="text-right nowrap">Rp {{ number_format($rayonHarga, 0, ',', '.') }}</td> --}}
                    </tr>
                </table>
            </div>
        </div>
    @endforeach

    <!-- Rekapitulasi keseluruhan -->
    <div class="page-break">
        <div class="report-header">
            <div class="report-title">REKAPITULASI KESELURUHAN RAYON</div>
        </div>
        <table>
            <colgroup>
                <col style="width: 75%;">
                <col style="width: 25%;">
                {{-- <col style="width: 25%;"> --}}
            </colgroup>
            <thead>
                <tr>
                    <th>RAYON</th>
                    <th>JUMLAH UNIT</th>
                    {{-- <th>TOTAL HARGA SEWA</th> --}}
                </tr>
            </thead>
            <tbody>
                @foreach ($rekapRayon as $nama => $r)
                    <tr>
                        <td>{{ strtoupper($nama) }}</td>
                        <td class="text-center">{{ $r['unit'] }}</td>
                        {{-- <td class="text-right nowrap">Rp {{ number_format($r['harga'], 0, ',', '.') }}</td> --}}
                    </tr>
                @endforeach
                <tr class="grand-total-row">
                    <td class="text-right" style="padding: 8px;">GRAND TOTAL KESELURUHAN</td>
                    <td class="text-center" style="padding: 8px;">{{ $grandTotalUnit }}</td>
                    {{-- <td class="text-right nowrap" style="padding: 8px;">
                        Rp {{ number_format($grandTotalHarga, 0, ',', '.') }}
                    </td> --}}
                </tr>
            </tbody>
        </table>
    </div>
@endsection
