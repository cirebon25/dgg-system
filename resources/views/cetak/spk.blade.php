<?php
$ganti = $spk->jenis === 'Ganti';
$cek = fn($on) => '<span class="cb">' . ($on ? '✓' : '') . '</span>';
$bulan = ['', 'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI', 'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER'];
$pasang = $spk->tanggal_pasang ? $spk->tanggal_pasang->format('d') . ' ' . $bulan[(int) $spk->tanggal_pasang->format('n')] . ' ' . $spk->tanggal_pasang->format('Y') : '';
$coret = fn($on) => $on ? 'coret' : '';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title><?= e($spk->no_spk) ?></title>
    <style>
        @page {
            size: A4 portrait;
            margin: 8mm 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 10.5pt;
            width: 188mm;
            margin: 0 auto;
        }

        .kop {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .kode {
            width: 26mm;
            height: 24mm;
            border: 1px solid #000;
            text-align: center;
            padding-top: 1mm;
        }

        .kode span {
            display: inline-block;
            width: 18mm;
            border: solid #000;
            border-width: 1px 0;
            font-weight: bold;
            font-size: 9pt;
        }

        .judul {
            text-align: center;
            font-weight: bold;
            font-size: 14pt;
            line-height: 1.5;
            letter-spacing: .5px;
        }

        .no {
            margin-left: 52mm;
            height: 6mm;
        }

        .box {
            border: 1.5px solid #000;
            border-radius: 4mm;
        }

        .bagian {
            padding: 2.5mm 5mm;
        }

        .baris {
            display: flex;
            height: 7.4mm;
            align-items: flex-end;
        }

        .label {
            width: 54mm;
            white-space: nowrap;
            flex: none;
        }

        .titik {
            border-bottom: 1.5px dotted #000;
            flex: 1;
            padding-left: 3mm;
            white-space: nowrap;
            overflow: hidden;
            height: 5.2mm;
        }

        .cb {
            display: inline-block;
            width: 5mm;
            height: 4.6mm;
            border: 1px solid #000;
            text-align: center;
            line-height: 4.4mm;
            font-size: 10pt;
            margin-right: 2mm;
            vertical-align: middle;
            font-style: normal;
        }

        .pil {
            width: 34mm;
        }

        .coret {
            text-decoration: line-through;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .grid td {
            border: 1px solid #000;
            padding: 0 2mm;
        }

        h3 {
            font-size: 10.5pt;
            margin: 0 0 2mm;
        }
    </style>
</head>

<body onload="window.print()">
    <div class="kop">
        <img src="<?= asset('images/logo-spk.png') ?>" style="width:66mm">
        <div class="kode"><span>KODE</span><br><br><b><?= e($spk->kode) ?></b></div>
    </div>
    <div class="judul">
        <u>SURAT PERINTAH KIRIM MESIN (SPK)</u><br>
        (<span class="<?= $coret($ganti) ?>">Baru</span> / <span class="<?= $coret(!$ganti) ?>">Ganti</span>)*
    </div>
    <div class="no">No. <?= e($spk->no_spk) ?></div>

    <div class="box">
        <div class="bagian" style="border-bottom:1.5px solid #000">
            Harap dikirim dengan segera barang-barang tersebut dibawah ini kepada :
            <?php foreach (['Nama Perusahaan / Customer' => $spk->nama_customer, 'Alamat' => $spk->alamat, 'Nomor Tlp / HP' => $spk->telepon] as $label => $nilai): ?>
            <div class="baris"><span class="label"><?= $label ?></span>: <span class="titik"><?= e($nilai) ?></span>
            </div>
            <?php endforeach ?>
            <div class="baris"><span class="label">Nama Barang</span>: MESIN FOTOCOPY</div>
            <div class="baris"><span class="label">Merk / Type Mesin</span>: <span class="titik"
                    style="flex:0 0 60mm"><?= e($spk->merk_type) ?></span><i style="font-size:9pt">(<span
                        class="<?= $coret($spk->warna === 'COLOR') ?>">BW</span>/<span
                        class="<?= $coret($spk->warna === 'BW') ?>">COLOR</span>)*</i></div>
            <div class="baris"><span class="label">No. Serie Mesin</span>: <span
                    class="titik"><?= e($spk->no_seri) ?></span></div>
            <div class="baris"><span class="label">Counter Awal</span>: BW <span
                    class="titik"><?= e($spk->counter_bw) ?></span>COLOR <span
                    class="titik"><?= e($spk->counter_color) ?></span></div>
            <div class="baris"><span class="label">Kondisi Mesin</span>
                <?php foreach (['Eks Rental' => 'eks rental', 'Eks Luar' => 'eks luar', 'Baru' => 'Baru'] as $v => $t): ?>
                <span class="pil"><?= $cek($spk->kondisi === $v) . $t ?></span>
                <?php endforeach ?>
            </div>
            <div class="baris"><span class="label">Bentuk Pemasangan</span>:&nbsp;
                <?php foreach (['Rental', 'Short Time', 'Demo'] as $b): ?>
                <span class="pil"><?= $b ?> &nbsp;<?= $cek($spk->bentuk === $b) ?></span>
                <?php endforeach ?>
            </div>
            <div class="baris"><span class="label">Tanggal pemasangan</span>: <span
                    class="titik"><?= $pasang ?></span></div>

            <div style="display:flex;margin:4mm 0 0 5mm">
                <div style="width:118mm">
                    <h3><u>PERLENGKAPAN MESIN</u></h3>
                    <div
                        style="display:grid;grid-template-columns:1fr 1fr;grid-template-rows:repeat(4,6mm);grid-auto-flow:column">
                        <?php foreach (\App\Models\Spk::PERLENGKAPAN as $i => $x): ?>
                        <div><?= $i + 1 . '. &nbsp;' . $cek(in_array($x, $spk->perlengkapan ?? [])) . $x ?></div>
                        <?php endforeach ?>
                    </div>
                </div>
                <div>
                    <h3><u>MULTIFUNCTION</u></h3>
                    <?php foreach (\App\Models\Spk::MULTI as $i => $x): ?>
                    <div style="height:6mm">
                        <i><?= $i + 1 . '. &nbsp;' . $cek(in_array($x, $spk->multifunction ?? [])) . $x ?></i></div>
                    <?php endforeach ?>
                </div>
            </div>
        </div>

        <div class="bagian">
            <h3>DATA MESIN LAMA</h3>
            <table class="grid">
                <?php foreach ([
            'MERK / TYPE MESIN' => $spk->type_lama,
            'NO. SERIE / COUNTER' => trim($spk->no_seri_lama.($spk->counter_lama ? ' / '.$spk->counter_lama : '')),
            'KODE CUSTOMER' => $spk->kode_customer,
        ] as $label => $nilai): ?>
                <tr style="height:7.5mm">
                    <td style="width:30%"><?= $label ?></td>
                    <td><?= $ganti ? e($nilai) : '' ?></td>
                </tr>
                <?php endforeach ?>
            </table>
            <h3 style="margin-top:4mm">ALASAN MESIN DIGANTI</h3>
            <div
                style="display:grid;grid-template-columns:1fr 1fr 1fr;grid-template-rows:repeat(3,6mm);grid-auto-flow:column;font-size:9pt;font-style:italic;padding-left:2mm">
                <?php foreach (\App\Models\Spk::ALASAN as $x): ?>
                <div><?= $cek($ganti && in_array($x, $spk->alasan ?? [])) . $x ?></div>
                <?php endforeach ?>
            </div>
            <?php if ($ganti && $spk->alasan_lain): ?><div style="font-size:9pt">Lainnya: <?= e($spk->alasan_lain) ?></div>
            <?php endif ?>
        </div>
    </div>

    <div style="text-align:right;margin:4mm 8mm 0 0">Bandung, ...................................</div>
    <table class="grid" style="text-align:center">
        <tr style="height:6mm;font-weight:bold">
            <td>Diketahui,</td>
            <td>Disetujui,</td>
            <td colspan="2">Dipersiapkan,</td>
        </tr>
        <tr style="height:28mm">
            <?php foreach (['Direktur Utama' => 'Domini Budianto, SH', 'Kadiv Workshop' => null, 'Sales/ Teknisi*' => null, 'Gudang' => null] as $jabatan => $nama): ?>
            <td style="width:25%;vertical-align:top;height:28mm">
                <div style="height:23mm"><?= $jabatan ?></div>
                <?php if ($nama): ?><?= $nama ?><?php else: ?><div
                    style="display:flex;justify-content:space-between;padding:0 2mm"><span>(</span><span>)</span></div>
                <?php endif ?>
            </td>
            <?php endforeach ?>
        </tr>
    </table>
    <div style="font-size:9pt;margin-top:2mm"><i>*(Coret yang Tidak Perlu)</i></div>
</body>

</html>
