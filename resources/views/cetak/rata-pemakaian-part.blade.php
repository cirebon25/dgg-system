<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Rata-rata Pemakaian Part</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 11px;
            color: #111;
            margin: 0;
            padding: 12px;
        }

        h1 {
            font-size: 16px;
            margin: 0 0 2px;
        }

        .sub {
            color: #555;
            margin-bottom: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            border: 1px solid #999;
            padding: 4px 5px;
        }

        th {
            background: #e9eef5;
            text-align: center;
        }

        td.num {
            text-align: right;
        }

        td.ctr {
            text-align: center;
        }

        .alias {
            color: #666;
            font-size: 9px;
        }

        .rata {
            font-weight: bold;
            background: #f4f8ff;
        }

        .lembar {
            background: #f1faf3;
        }

        .pack {
            font-weight: bold;
            font-size: 12px;
            background: #dff3e4;
        }

        .kecil {
            color: #666;
            font-size: 9px;
            font-weight: normal;
        }

        .alasan {
            color: #a05a00;
            font-size: 9px;
            font-weight: normal;
        }

        .danger {
            background: #fde2e2;
            color: #b00020;
            font-weight: bold;
        }

        .warning {
            background: #fff3cd;
            color: #8a6d00;
            font-weight: bold;
        }

        .ok {
            color: #1b6e2d;
        }

        .legend {
            margin-top: 8px;
            font-size: 10px;
            color: #444;
            line-height: 1.5;
        }

        .btn {
            padding: 6px 12px;
            margin-bottom: 10px;
            cursor: pointer;
        }

        @media print {
            .no-print {
                display: none;
            }

            body {
                padding: 0;
            }
        }
    </style>
</head>

<body>
    @php
        $fmt = fn($v, $d = 0) => number_format($v, $d, ',', '.');
        $unit = fn($v) => floor($v) == $v ? number_format($v, 0, ',', '.') : number_format($v, 1, ',', '.');
        $jenis = ['bw' => 'BW', 'color' => 'Color'];
    @endphp

    <button class="btn no-print" onclick="window.print()">Cetak</button>

    <h1>Rata-rata Pemakaian Sparepart per Bulan</h1>
    <div class="sub">
        PT DGG Cirebon &middot; Periode {{ $n }} bulan:
        {{ $awal->translatedFormat('F Y') }} s/d {{ $akhir->translatedFormat('F Y') }}
        &middot; Dicetak {{ now()->format('d/m/Y H:i') }}
    </div>

    <table>
        <thead>
            <tr>
                <th rowspan="2">No</th>
                <th rowspan="2">No Part</th>
                <th rowspan="2">Nama Part</th>
                <th colspan="{{ count($bulanList) }}">Pemakaian per Bulan (unit/pack)</th>
                <th rowspan="2">Total</th>
                <th rowspan="2">Rata-rata<br>/ Bulan</th>
                <th colspan="2">1 Pack Cukup (lembar)</th>
                <th colspan="2">Lembar Tercetak / Bulan<br>(terukur dari counter)</th>
                <th rowspan="2">Stok</th>
                <th rowspan="2">Stok Cukup<br>(bulan)</th>
            </tr>
            <tr>
                @foreach ($bulanList as $b)
                    <th>{{ \Carbon\Carbon::createFromFormat('Y-m', $b)->translatedFormat('M y') }}</th>
                @endforeach
                <th>BW</th>
                <th>Color</th>
                <th>BW</th>
                <th>Color</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($data as $i => $row)
                <tr>
                    <td class="ctr">{{ $i + 1 }}</td>
                    <td>{{ $row->no_part ?? '-' }}</td>
                    <td>
                        {{ $row->nama }}
                        @if ($row->alias)
                            <div class="alias">{{ $row->alias }}</div>
                        @endif
                    </td>
                    @foreach ($row->perBulan as $qty)
                        <td class="num">{{ $qty ? $unit($qty) : '-' }}</td>
                    @endforeach
                    <td class="num">{{ $unit($row->total) }}</td>
                    <td class="num rata">{{ $fmt($row->rata, 1) }}</td>

                    {{-- 1 pack cukup berapa lembar: BW lalu Color --}}
                    @foreach ($jenis as $k => $label)
                        @php $u = $row->{$k}; @endphp
                        <td class="num pack">
                            @if ($u)
                                {{ $fmt($u['rata']) }}
                                <div class="kecil">{{ $fmt($u['min']) }} - {{ $fmt($u['maks']) }} &middot;
                                    {{ $u['sampel'] }}x</div>
                            @else
                                -
                                <div class="alasan">{{ $row->{'alasan_' . $k} }}</div>
                            @endif
                        </td>
                    @endforeach

                    {{-- lembar tercetak per bulan (terukur): BW lalu Color --}}
                    @foreach ($jenis as $k => $label)
                        @php $l = $row->{'lembar_' . $k}; @endphp
                        <td class="num lembar">{{ $l ? $fmt($l) : '-' }}</td>
                    @endforeach

                    <td class="num">{{ $unit($row->stok) }}</td>
                    @php
                        $c = $row->cukup;
                        $cls = is_null($c) ? '' : ($c < 1 ? 'danger' : ($c < 2 ? 'warning' : 'ok'));
                    @endphp
                    <td class="num {{ $cls }}">
                        {{ is_null($c) ? '-' : $fmt($c, 1) }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($bulanList) + 11 }}" class="ctr">
                        Tidak ada data pemakaian pada periode ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="legend">
        <b>Rata-rata / Bulan</b> = total unit/pack terpakai dibagi {{ $n }} bulan (bulan berjalan tidak
        dihitung).<br>
        <b>1 Pack Cukup (lembar)</b> = total lembar tercetak dibagi total pack yang dipasang, dihitung dari selisih
        counter
        antar pergantian part yang sama di mesin yang sama (data Service Log,
        {{ $umurBulan ? 'pergantian ' . $umurBulan . ' bulan terakhir' : 'seluruh riwayat' }}),
        dihitung terpisah untuk counter BW dan counter Color. Teks kecil di bawah angka = hasil terendah - tertinggi per
        pack
        &middot; jumlah pergantian yang dihitung (sampel).
        Tanda "-" berarti belum bisa dihitung; teks oranye menjelaskan alasannya.<br>
        <b>Lembar Tercetak / Bulan</b> = total selisih counter dari pergantian yang terjadi pada periode laporan, dibagi
        {{ $n }} bulan. Ini angka terukur dari counter mesin, bukan perkalian dengan jumlah unit.<br>
        <b>Stok Cukup</b> = stok dibagi rata-rata per bulan.
        <span class="danger">Merah</span> = kurang dari 1 bulan,
        <span class="warning">Kuning</span> = kurang dari 2 bulan.
    </div>
</body>

</html>
