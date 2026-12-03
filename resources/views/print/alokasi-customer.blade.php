@extends('print.layout')

@section('title', 'Laporan Alokasi Customer')

@push('head')
    <style>
        body {
            font-family: sans-serif;
            font-size: 12px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 5px;
        }

        th,
        td {
            border: 1px solid #000;
            padding: 6px;
            text-align: left;
        }

        th {
            background: #e5e7eb;
            text-align: center;
        }

        .teknisi-header {
            font-weight: bold;
            margin-top: 15px;
            margin-bottom: 2px;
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

        @media print {
            .page-break {
                break-before: page;
                page-break-before: always;
            }

            .teknisi-block {
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
    </style>
@endpush

@section('content')
    @php
        $loopIndex = 0;
        $grandTotalHarga = 0;
        $grandTotalUnit = 0;
        $rekapRayon = [];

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
            $rayonHarga = 0;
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
            <h2 style="text-align:center; margin-bottom: 5px;">DAFTAR ALOKASI UNIT CUSTOMER</h2>
            <div style="text-align: center; font-weight: bold; margin-bottom: 10px;">
                RAYON: {{ strtoupper($namaRayon) }}
            </div>

            @foreach ($perTeknisi as $namaTeknisi => $rows)
                @php
                    $teknisiHarga = 0;
                    $no = 0;
                @endphp

                <div class="teknisi-block">
                    <div class="teknisi-header">TEKNISI: {{ strtoupper($namaTeknisi) }}</div>

                    <table>
                        <thead>
                            <tr>
                                <th style="width: 5%;">NO</th>
                                <th>NAMA CUSTOMER</th>
                                <th>TIPE MESIN</th>
                                <th>SN MESIN</th>
                                <th>TGL PASANG</th>
                                <th>HARGA SEWA</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $d)
                                @php
                                    $teknisiHarga += $d->harga_sewa ?? 0;
                                    $no++;
                                @endphp
                                <tr>
                                    <td style="text-align: center;">{{ $no }}</td>
                                    <td>{{ $d->customer->nama_customer ?? '-' }}</td>
                                    <td>{{ $d->machine->tipe_model ?? '-' }}</td>
                                    <td>{{ $d->machine->serial_number ?? '-' }}</td>
                                    <td>
                                        {{ optional($d->machine->deployment)->tanggal_instal
                                            ? \Carbon\Carbon::parse($d->machine->deployment->tanggal_instal)->format('d/m/Y')
                                            : ($d->tanggal_mulai
                                                ? $d->tanggal_mulai->format('d/m/Y')
                                                : '-') }}
                                    </td>
                                    <td style="text-align: right;">Rp {{ number_format($d->harga_sewa ?? 0, 0, ',', '.') }}
                                    </td>
                                </tr>
                            @endforeach

                            @php $rayonHarga += $teknisiHarga; @endphp

                            <tr class="subtotal-row">
                                <td colspan="5" style="text-align: right;">
                                    TOTAL TEKNISI {{ strtoupper($namaTeknisi) }} ({{ $rows->count() }} Unit):
                                </td>
                                <td style="text-align: right;">Rp {{ number_format($teknisiHarga, 0, ',', '.') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endforeach

            @php
                $grandTotalHarga += $rayonHarga;
                $rekapRayon[$namaRayon] = ['unit' => $rayonUnit, 'harga' => $rayonHarga];
            @endphp

            <table style="margin-top: 15px;">
                <tr class="rayon-total-row">
                    <td style="text-align: right;">TOTAL RAYON {{ strtoupper($namaRayon) }} ({{ $rayonUnit }} Unit):
                    </td>
                    <td style="text-align: right; width: 25%;">Rp {{ number_format($rayonHarga, 0, ',', '.') }}</td>
                </tr>
            </table>
        </div>
    @endforeach

    <!-- Rekapitulasi keseluruhan -->
    <div class="page-break" style="margin-top: 20px;">
        <h2 style="text-align:center">REKAPITULASI KESELURUHAN RAYON</h2>
        <table>
            <thead>
                <tr>
                    <th>RAYON</th>
                    <th style="width: 15%;">JUMLAH UNIT</th>
                    <th style="width: 25%;">TOTAL HARGA SEWA</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rekapRayon as $nama => $r)
                    <tr>
                        <td>{{ strtoupper($nama) }}</td>
                        <td style="text-align: center;">{{ $r['unit'] }}</td>
                        <td style="text-align: right;">Rp {{ number_format($r['harga'], 0, ',', '.') }}</td>
                    </tr>
                @endforeach
                <tr class="grand-total-row">
                    <td style="text-align: right; padding: 10px;">GRAND TOTAL KESELURUHAN</td>
                    <td style="text-align: center; padding: 10px;">{{ $grandTotalUnit }}</td>
                    <td style="text-align: right; padding: 10px;">Rp {{ number_format($grandTotalHarga, 0, ',', '.') }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
@endsection
