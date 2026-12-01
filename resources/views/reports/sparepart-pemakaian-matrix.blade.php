<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Pemakaian Sparepart per Bulan - {{ $tahun }}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            color: #000;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .page {
            width: 297mm;
            min-height: 210mm;
            padding: 10mm;
            margin: 0 auto;
        }

        h2 {
            font-size: 18px;
        }

        .info {
            margin: 4px 0 12px;
            font-size: 11px;
            color: #444;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            border: 1px solid #000;
            padding: 6px 4px;
            text-align: center;
        }

        th {
            background: #e5e5e5;
        }

        td.nama,
        th.nama {
            text-align: left;
            padding-left: 8px;
        }

        td.merah {
            background: #ff3b3b;
            color: #fff;
            font-weight: bold;
        }

        td.total {
            font-weight: bold;
        }

        tfoot td {
            font-weight: bold;
            background: #e5e5e5;
        }

        thead {
            display: table-header-group;
        }

        tr {
            page-break-inside: avoid;
        }

        .ket {
            margin-top: 10px;
            font-size: 11px;
        }

        .ket .kotak {
            display: inline-block;
            width: 14px;
            height: 10px;
            background: #ff3b3b;
            vertical-align: middle;
            margin-right: 4px;
        }

        .no-print {
            width: 297mm;
            margin: 10px auto 0;
            padding: 0 10mm;
        }

        @media print {
            .no-print {
                display: none;
            }

            .page {
                margin: 0;
            }

            @page {
                size: A4 landscape;
                margin: 0;
            }
        }
    </style>
</head>

<body>

    <div class="no-print">
        <button onclick="window.print()"
            style="padding:7px 18px; background:#2563eb; color:#fff; border:none; border-radius:4px; cursor:pointer;">
            Cetak
        </button>
        <button onclick="window.close()"
            style="padding:7px 18px; background:#6b7280; color:#fff; border:none; border-radius:4px; cursor:pointer; margin-left:8px;">
            Tutup
        </button>
    </div>

    <div class="page">
        <h2>Pemakaian Sparepart per Bulan - Tahun {{ $tahun }}</h2>
        <div class="info">Dicetak: {{ \Carbon\Carbon::now()->isoFormat('D MMMM YYYY, HH:mm') }} WIB</div>

        <table>
            <thead>
                <tr>
                    <th class="nama">Nama Sparepart</th>
                    @foreach ($bulanLabel as $label)
                        <th style="width:42px;">{{ $label }}</th>
                    @endforeach
                    <th style="width:55px;">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($matrix as $row)
                    <tr>
                        <td class="nama">{{ $row['sparepart']->nama_sparepart }}</td>
                        @foreach (range(1, 12) as $bulan)
                            @php $nilai = $row['bulanan'][$bulan] ?? 0; @endphp
                            <td class="{{ $nilai > 7 ? 'merah' : '' }}">{{ $nilai ?: '-' }}</td>
                        @endforeach
                        <td class="total">{{ $row['total'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="14" style="padding:20px;">Tidak ada data.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td class="nama">TOTAL</td>
                    @foreach (range(1, 12) as $bulan)
                        <td>{{ $totalPerBulan[$bulan] }}</td>
                    @endforeach
                    <td>{{ array_sum($totalPerBulan) }}</td>
                </tr>
            </tfoot>
        </table>

        <div class="ket"><span class="kotak"></span> Merah = pemakaian lebih dari 7 dalam 1 bulan</div>
    </div>

</body>

</html>
