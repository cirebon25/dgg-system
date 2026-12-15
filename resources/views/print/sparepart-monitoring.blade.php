@php
    $minHari = 7; // diganti lagi kurang dari ini = "terlalu singkat", tidak ikut rata-rata (biasanya tambah stok)

    // Parse tanggal dengan aman
    $tgl = function ($raw) {
        if (!$raw) {
            return null;
        }
        try {
            return \Carbon\Carbon::parse($raw)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    };
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Monitoring Umur Sparepart - {{ $machine->serial_number }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 11px;
            color: #333;
            margin: 0;
            padding: 20px;
            background-color: #fff;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Header Laporan */
        .header {
            margin-bottom: 20px;
            border-bottom: 2px solid #2d3748;
            padding-bottom: 12px;
        }

        .header h2 {
            margin: 0 0 8px 0;
            color: #1a202c;
            font-size: 18px;
            letter-spacing: 0.5px;
        }

        .header p {
            margin: 4px 0;
            color: #4a5568;
            font-size: 12px;
        }

        /* Satu kelompok part */
        .part-section {
            margin-bottom: 22px;
            page-break-inside: avoid;
        }

        .part-title {
            padding: 4px 0;
            font-weight: bold;
            font-size: 13px;
            color: #000;
            border-bottom: 2px solid #333;
        }

        .part-title small {
            font-weight: normal;
            color: #555;
            font-size: 11px;
            margin-left: 8px;
        }

        /* Ringkasan: 1 qty = berapa lembar */
        .ringkas {
            display: flex;
            align-items: baseline;
            gap: 16px;
            padding: 6px 0;
            margin-bottom: 4px;
            border-bottom: 1px solid #ccc;
        }

        .ringkas .besar {
            font-size: 16px;
            font-weight: bold;
            color: #000;
        }

        .ringkas .rinci {
            font-size: 10px;
            color: #333;
        }

        /* Tabel polos, hanya kolom Terpakai yang berwarna */
        table {
            width: 100%;
            border-collapse: collapse;
            background-color: #fff;
            margin-bottom: 6px;
        }

        th,
        td {
            padding: 6px 8px;
            border-bottom: 1px solid #e3e3e3;
            vertical-align: middle;
            text-align: left;
        }

        th {
            background: #fff;
            color: #000;
            font-weight: bold;
            font-size: 10px;
            text-align: center;
            border-bottom: 1px solid #333;
        }

        th.sel {
            background: #ddebf7;
            color: #1f4e79;
            border-bottom: 1px solid #1f4e79;
        }

        td.pakai {
            text-align: right;
            font-weight: bold;
            font-size: 12px;
            color: #1f4e79;
            background: #ddebf7;
        }

        td.perqty {
            text-align: right;
            font-weight: bold;
            font-size: 12px;
        }

        td.perqty.pendek {
            color: #888;
            font-weight: normal;
            font-style: italic;
            font-size: 10px;
        }

        tr.berjalan td {
            color: #777;
        }

        tr.berjalan td.pakai {
            color: #1f4e79;
        }

        .kecil {
            display: block;
            font-size: 9px;
            color: #777;
        }

        .text-center {
            text-align: center;
        }

        .text-right {
            text-align: right;
        }

        .catatan {
            font-size: 9px;
            color: #555;
            margin-top: 4px;
        }

        tr {
            page-break-inside: avoid;
        }

        thead {
            display: table-header-group;
        }
    </style>
</head>

<body onload="window.print()">
    <div class="header">
        <h2>MONITORING UMUR PAKAI SPAREPART</h2>
        <p>
            <strong>Customer:</strong> {{ $machine->deployment->customer->nama_customer ?? '-' }} &nbsp;|&nbsp;
            <strong>SN:</strong> {{ $machine->serial_number }} &nbsp;|&nbsp;
            <strong>Model:</strong> {{ $machine->model_mesin ?? '-' }}
        </p>
        <p>
            <strong>Counter Mesin Saat Ini:</strong>
            BW: {{ number_format($counterSekarangBW) }} &nbsp;|&nbsp;
            Color: {{ number_format($counterSekarangCL) }}
        </p>
    </div>

    @forelse ($partHistories as $sparepartId => $histories)
        @php
            $sampleSparepart = $histories->first()->sparepart;
            $namaSparepart = $sampleSparepart->nama_sparepart ?? 'Sparepart Tidak Dikenal';
            $targetUmur = $sampleSparepart->target_umur ?? 150000;
            $isColor = isset($sampleSparepart->tipe_counter) && strtolower($sampleSparepart->tipe_counter) == 'cl';
            $counterSekarang = $isColor ? $counterSekarangCL : $counterSekarangBW;

            // Urutkan dari pemasangan terlama ke terbaru
            $list = $histories
                ->values()
                ->sortBy(fn($h) => optional($tgl(optional($h->serviceLog)->tanggal))->timestamp ?? 0)
                ->values();

            // Bentuk siklus: 1 baris = 1 pemasangan sampai part yang sama diganti lagi
            $siklus = collect();
            foreach ($list as $i => $h) {
                $log = optional($h->serviceLog);
                $awal = $isColor ? $log->counter_color : $log->counter_bw;
                $awal = $awal ?: null; // 0 / kosong = counter tidak tercatat

                $qty = (int) ($h->jumlah ?? ($h->qty ?? 1));
                $qty = $qty > 0 ? $qty : 1;

                $tglPasang = $tgl($log->tanggal);
                $next = $list[$i + 1] ?? null;

                if ($next) {
                    $nextLog = optional($next->serviceLog);
                    $akhir = $isColor ? $nextLog->counter_color : $nextLog->counter_bw;
                    $akhir = $akhir ?: null;
                    $tglAkhir = $tgl($nextLog->tanggal);
                    $hari = $tglPasang && $tglAkhir ? (int) abs($tglPasang->diffInDays($tglAkhir)) : null;
                } else {
                    // Belum ada pengganti: pakai counter mesin saat ini
                    $akhir = $counterSekarang ?: null;
                    $tglAkhir = null;
                    $hari = $tglPasang ? (int) abs($tglPasang->diffInDays(now()->startOfDay())) : null;
                }

                $pakai = $awal !== null && $akhir !== null && $akhir >= $awal ? $akhir - $awal : null;
                $perQty = $pakai !== null ? $pakai / $qty : null;
                $berjalan = $next === null;
                $pendek = !$berjalan && $hari !== null && $hari < $minHari;

                // Sisa umur dihitung per 1 qty terhadap target umur
                $sisaPersen =
                    $perQty !== null && $targetUmur > 0 && !$pendek
                        ? max(0, min(100, round((1 - $perQty / $targetUmur) * 100)))
                        : null;

                $customerName =
                    optional(optional(optional($log->machine)->deployment)->customer)->nama_customer ??
                    'Workshop/Internal';

                $siklus->push(
                    (object) [
                        'tgl_pasang' => $tglPasang,
                        'tgl_ganti' => $tglAkhir,
                        'qty' => $qty,
                        'awal' => $awal,
                        'akhir' => $akhir,
                        'pakai' => $pakai,
                        'hari' => $hari,
                        'per_qty' => $perQty,
                        'sisa' => $sisaPersen,
                        'berjalan' => $berjalan,
                        'pendek' => $pendek,
                        'customer' => $customerName,
                    ],
                );
            }

            // Rata-rata hanya dari pemasangan yang sudah selesai dan tidak terlalu singkat
            $valid = $siklus->filter(fn($s) => !$s->berjalan && $s->pakai !== null && !$s->pendek);
            $sumLembar = $valid->sum('pakai');
            $sumQty = $valid->sum('qty');
            $rataPerQty = $sumQty > 0 ? $sumLembar / $sumQty : null;
        @endphp

        <div class="part-section">
            <div class="part-title">
                {{ $namaSparepart }}
                <small>Target umur: {{ number_format($targetUmur) }} lembar / 1 qty</small>
            </div>

            <div class="ringkas">
                <div>
                    <div class="rinci">1 Qty rata-rata kira-kira</div>
                    <span class="besar">{{ $rataPerQty !== null ? number_format($rataPerQty) . ' lembar' : '-' }}</span>
                </div>
                <div class="rinci">
                    @if ($rataPerQty !== null)
                        Dari {{ $valid->count() }} pemasangan, {{ number_format($sumQty) }} qty terpasang,
                        {{ number_format($sumLembar) }} lembar terpakai.
                    @else
                        Belum cukup data (butuh minimal 1 pemasangan yang sudah diganti lagi).
                    @endif
                </div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th style="width:30px">No</th>
                        <th style="width:80px">Dipasang</th>
                        <th style="width:45px">Qty</th>
                        <th style="width:95px">Counter Saat Dipasang</th>
                        <th style="width:80px">Diganti Lagi</th>
                        <th style="width:95px">Counter Saat Diganti</th>
                        <th class="sel" style="width:100px">Terpakai (lembar)</th>
                        <th style="width:65px">Lama</th>
                        <th style="width:105px">Lembar / 1 Qty</th>
                        <th style="width:75px">Sisa Umur</th>
                        <th>Lokasi / Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($siklus as $s)
                        <tr class="{{ $s->berjalan ? 'berjalan' : '' }}">
                            <td class="text-center">{{ $loop->iteration }}</td>
                            <td class="text-center">{{ $s->tgl_pasang ? $s->tgl_pasang->format('d/m/Y') : '-' }}</td>
                            <td class="text-center"><strong>{{ $s->qty }}</strong></td>
                            <td class="text-right">{{ $s->awal !== null ? number_format($s->awal) : '-' }}</td>

                            @if ($s->berjalan)
                                <td class="text-center"><em>masih terpasang</em></td>
                                <td class="text-right">
                                    {{ $s->akhir !== null ? number_format($s->akhir) : '-' }}
                                    <span class="kecil">counter saat ini</span>
                                </td>
                            @else
                                <td class="text-center">{{ $s->tgl_ganti ? $s->tgl_ganti->format('d/m/Y') : '-' }}</td>
                                <td class="text-right">{{ $s->akhir !== null ? number_format($s->akhir) : '-' }}</td>
                            @endif

                            <td class="pakai">
                                {{ $s->pakai !== null ? number_format($s->pakai) : '-' }}
                                @if ($s->berjalan && $s->pakai !== null)
                                    <span class="kecil">sampai saat ini</span>
                                @endif
                            </td>
                            <td class="text-right">{{ $s->hari !== null ? $s->hari . ' hari' : '-' }}</td>

                            @if ($s->pendek)
                                <td class="perqty pendek">terlalu singkat</td>
                            @else
                                <td class="perqty">{{ $s->per_qty !== null ? number_format($s->per_qty) : '-' }}</td>
                            @endif

                            <td class="text-center">
                                @if ($s->sisa !== null)
                                    <strong>{{ $s->sisa }}%</strong>
                                    @if ($s->per_qty >= $targetUmur)
                                        <span class="kecil">(Habis)</span>
                                    @endif
                                @else
                                    -
                                @endif
                            </td>
                            <td>{{ $s->customer }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="catatan">
                1 baris = 1 pemasangan. Terpakai = counter saat diganti lagi dikurangi counter saat dipasang
                (baris terakhir memakai counter mesin saat ini). Lembar / 1 Qty = Terpakai dibagi Qty.
                Sisa Umur dihitung dari Lembar / 1 Qty terhadap target umur. Diganti lagi kurang dari
                {{ $minHari }} hari ditandai "terlalu singkat" dan tidak ikut rata-rata.
            </div>
        </div>
    @empty
        <p class="text-center" style="padding: 30px; color: #718096;">Belum ada riwayat penggantian sparepart untuk
            mesin ini.</p>
    @endforelse
</body>

</html>
