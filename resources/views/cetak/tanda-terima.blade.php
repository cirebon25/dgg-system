@php
    $layout = (int) ($data['layout'] ?? 2) === 4 ? 4 : 2;
    $maks = $layout === 4 ? 3 : 5;
    $itemsList = array_values($data['items'] ?? []);

    $rawPenerima = $data['penerima'] ?? [];
    $customers = is_array($rawPenerima) ? array_values(array_filter($rawPenerima)) : array_filter([$rawPenerima]);

    $slips = [];

    if (count($customers) > 1) {
        foreach ($customers as $cust) {
            $slips[] = [
                'penerima' => $cust,
                'items' => array_slice($itemsList, 0, $maks),
                'hal' => null,
                'rangkap' => null,
            ];
        }
    } else {
        $namaSatu = $customers[0] ?? '';
        $bagian = array_chunk($itemsList, $maks);

        if (count($bagian) <= 1) {
            $satuBagian = $bagian[0] ?? [];
            for ($i = 0; $i < $layout; $i++) {
                $slips[] = [
                    'penerima' => $namaSatu,
                    'items' => $satuBagian,
                    'hal' => null,
                    'rangkap' => $i % 2 ? 'Arsip' : 'Penerima',
                ];
            }
        } else {
            foreach ($bagian as $i => $items) {
                $slips[] = [
                    'penerima' => $namaSatu,
                    'items' => $items,
                    'hal' => $i + 1 . '/' . count($bagian),
                    'rangkap' => null,
                ];
            }
        }
    }

    $logoPath = public_path('images/logo-dgg.png');
    $hasLogo = file_exists($logoPath);
    $tglCarbon = !empty($data['tanggal']) ? \Carbon\Carbon::parse($data['tanggal']) : now();
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Tanda Terima {{ $data['nomor'] ?? '' }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }

        - {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #000;
        }

        .lembar {
            width: 210mm;
            height: 296mm;
            display: grid;
            overflow: hidden;
            break-after: page;
        }

        .lembar:last-of-type {
            break-after: auto;
        }

        .bagi-2 {
            grid-template-rows: repeat(2, 148mm);
            font-size: 9.5pt;
        }

        .bagi-4 {
            grid-template: repeat(2, 148mm) / repeat(2, 105mm);
            font-size: 7.6pt;
        }

        .slip {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 6mm 11mm;
            min-width: 0;
            height: 148mm;
        }

        .bagi-4 .slip {
            padding: 5.5mm 6mm 5mm;
        }

        .bagi-2 .slip:nth-child(odd),
        .bagi-4 .slip:nth-child(-n+2) {
            border-bottom: 1px dashed #888;
        }

        .bagi-4 .slip:nth-child(odd) {
            border-right: 1px dashed #888;
        }

        /* KOP SURAT RAPI */
        .kop {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 3.5mm;
            border-bottom: 2px solid #1b365d;
            padding-bottom: 2mm;
            width: 100%;
        }

        .bagi-4 .kop {
            gap: 2mm;
            border-bottom-width: 1.5px;
            padding-bottom: 1.4mm;
        }

        .kop-logo {
            width: 16mm;
            height: 16mm;
            object-fit: contain;
            flex-shrink: 0;
        }

        .bagi-4 .kop-logo {
            width: 11.5mm;
            height: 11.5mm;
        }

        .kop-text {
            text-align: left;
            min-width: 0;
        }

        .kop-pt {
            font-size: 1.55em;
            font-weight: 800;
            line-height: 1.05;
            letter-spacing: 0.5px;
        }

        .kop-sub {
            font-size: 0.7em;
            font-weight: 700;
            line-height: 1.25;
            letter-spacing: 0.4px;
            margin-top: 0.3mm;
        }

        .kop-alamat {
            font-size: 0.58em;
            font-weight: 600;
            line-height: 1.35;
            letter-spacing: 0.25px;
            margin-top: 0.8mm;
        }

        .kop-alamat span {
            display: block;
        }

        .judul {
            text-align: center;
            font-size: 1.3em;
            font-weight: 800;
            text-decoration: underline;
            text-underline-offset: 2.5px;
            margin-top: 3mm;
            letter-spacing: 0.4px;
        }

        .isi-tengah {
            text-align: center;
            margin: 3mm 0 2mm;
        }

        .terima-intro {
            font-size: 0.98em;
            margin-bottom: 1.5mm;
        }

        .item-list {
            list-style: none;
            margin: 0 auto 3.5mm;
            max-width: 92%;
        }

        .item-list li {
            font-weight: 700;
            font-size: 1.05em;
            line-height: 1.35;
        }

        .item-ket {
            font-weight: 400;
            font-size: 0.88em;
        }

        .customer-label {
            font-size: 0.98em;
            margin-top: 2mm;
            margin-bottom: 1mm;
        }

        .customer-nama {
            font-weight: 700;
            font-size: 1.08em;
            border-bottom: 1.5px solid #000;
            padding: 1mm 2mm 1.5mm;
            min-height: 6mm;
            width: 88%;
            margin: 0 auto;
            text-align: center;
        }

        .bagi-4 .customer-nama {
            width: 95%;
            min-height: 5mm;
            padding: 0.8mm 1mm 1mm;
        }

        .tanggal-baris {
            text-align: center;
            font-size: 0.98em;
            margin-top: 3mm;
        }

        .ttd {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding: 0 4mm;
            text-align: center;
        }

        .bagi-4 .ttd {
            padding: 0 1mm;
        }

        .ttd-box {
            width: 40%;
        }

        .bagi-4 .ttd-box {
            width: 46%;
        }

        .ttd-label {
            font-size: 0.98em;
        }

        .ttd-nama {
            font-size: 0.85em;
            font-weight: 600;
            min-height: 14mm;
            display: flex;
            align-items: flex-end;
            justify-content: center;
            padding-bottom: 1mm;
        }

        .bagi-4 .ttd-nama {
            min-height: 12mm;
        }

        .ttd-garis {
            border-top: 1.4px solid #000;
            width: 100%;
        }

        .kaki {
            margin-top: 1.5mm;
            font-size: 0.72em;
            color: #444;
            display: flex;
            justify-content: space-between;
        }

        @media screen {
            body {
                background: #ccc;
            }

            .lembar {
                background: #fff;
                margin: 10px auto;
            }
        }
    </style>
</head>

<body onload="window.print()">
    @foreach (array_chunk($slips, $layout) as $halaman)
        <div class="lembar bagi-{{ $layout }}">
            @foreach ($halaman as $slip)
                @php
                    $slipItems = $slip['items'] ?? [];
                    $firstItem = $slipItems[0] ?? null;
                    $singleQty = count($slipItems) === 1 && !empty($firstItem['qty']) ? $firstItem['qty'] : null;
                @endphp
                <section class="slip">
                    <div>
                        <div class="kop">
                            @if ($hasLogo)
                                <img src="{{ asset('images/logo-dgg.png') }}" alt="Logo PT DGG" class="kop-logo">
                            @endif
                            <div class="kop-text">
                                <div class="kop-pt">PT DGG</div>
                                <div class="kop-sub">PT DINAMIKA GLOBAL GEMILANG</div>
                                <div class="kop-alamat">
                                    <span>JL. GURAME NO. 20 BANDUNG &bull; JL. PULASAREN NO. 56 B CIREBON</span>
                                    <span>Telp: 022 730 8888 / 0811 231 8887 &bull; 0231 208970 / 0851 8951 5758</span>
                                </div>
                            </div>
                        </div>

                        <div class="judul">TANDA TERIMA</div>

                        <div class="isi-tengah">
                            <div class="terima-intro">
                                @if ($singleQty)
                                    Telah diterima {{ $singleQty }} buah
                                @else
                                    Telah diterima:
                                @endif
                            </div>

                            <ul class="item-list">
                                @forelse ($slipItems as $it)
                                    <li>
                                        @if (!$singleQty && !empty($it['qty']))
                                            {{ $it['qty'] }}x
                                        @endif
                                        {{ $it['nama'] ?? '' }}
                                        @if (!empty($it['ket']))
                                            <span class="item-ket">({{ $it['ket'] }})</span>
                                        @endif
                                    </li>
                                @empty
                                    <li>&nbsp;</li>
                                @endforelse
                            </ul>

                            <div class="customer-label">Nama Customer :</div>
                            <div class="customer-nama">{{ $slip['penerima'] ?? '' }}</div>

                            <div class="tanggal-baris">
                                Cirebon,
                                <strong>{{ $tglCarbon->translatedFormat('d F Y') }}</strong>
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="ttd">
                            <div class="ttd-box">
                                <div class="ttd-label">Yang Menyerahkan,</div>
                                <div class="ttd-nama">{{ $data['pengirim'] ?? '' }}</div>
                                <div class="ttd-garis"></div>
                            </div>
                            <div class="ttd-box">
                                <div class="ttd-label">Yang Menerima,</div>
                                <div class="ttd-nama"></div>
                                <div class="ttd-garis"></div>
                            </div>
                        </div>

                        <div class="kaki">
                            <span>{{ !empty($data['nomor']) ? 'No: ' . $data['nomor'] : '' }}
                                {{ $slip['rangkap'] ? '(' . $slip['rangkap'] . ')' : '' }}</span>
                            <span>{{ $slip['hal'] ? 'Lembar ' . $slip['hal'] : '' }}</span>
                        </div>
                    </div>
                </section>
            @endforeach
        </div>
    @endforeach
</body>

</html>
