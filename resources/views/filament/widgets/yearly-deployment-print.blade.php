<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Laporan Tahunan ({{ $startYear }} - {{ $endYear }})</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm;
        }

        body {
            font-family: Arial, sans-serif;
            color: #333;
            padding: 20px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            font-size: 12px;
        }

        th,
        td {
            border: 1px solid #999;
            padding: 8px 4px;
            text-align: center;
        }

        th {
            background-color: #f4f4f4;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .total {
            font-weight: bold;
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
        }

        @media print {
            body {
                padding: 0;
            }
        }
    </style>
</head>

<body onload="window.print()">

    @php
        $namaBulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    @endphp

    <div class="header">
        <h2>LAPORAN TREN PENEMPATAN MESIN TAHUNAN</h2>
        <p>Periode: Tahun {{ $startYear }} s/d {{ $endYear }}</p>
    </div>

    <table>
        <thead>
            <tr>
                <th>Tahun</th>
                @foreach ($namaBulan as $bulan)
                    <th>{{ $bulan }}</th>
                @endforeach
                <th>Total (Unit)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($reportData as $year => $months)
                <tr>
                    <td class="total">{{ $year }}</td>
                    @for ($m = 1; $m <= 12; $m++)
                        <td>{{ $months[$m] ?? 0 }}</td>
                    @endfor
                    <td class="total">{{ array_sum($months) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="total">
                <td>Total</td>
                @for ($m = 1; $m <= 12; $m++)
                    <td>{{ collect($reportData)->sum(fn($months) => $months[$m] ?? 0) }}</td>
                @endfor
                <td>{{ collect($reportData)->sum(fn($months) => array_sum($months)) }}</td>
            </tr>
        </tfoot>
    </table>

</body>

</html>
