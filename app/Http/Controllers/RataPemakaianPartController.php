<?php

namespace App\Http\Controllers;

use App\Models\Deployment;
use App\Models\PartUsageHeader;
use App\Models\ServiceLogSparepart;
use App\Models\Sparepart;
use Carbon\Carbon;
use Illuminate\Http\Request;

class RataPemakaianPartController extends Controller
{
    // ===== PENGATURAN =====
    // false = pemakaian hanya dari Service Log (ServiceLog + ServiceLogSparepart)
    // true  = ikut menghitung Pemakaian Part WS dan Deployment
    private const PAKAI_SUMBER_LAIN = false;

    private const REL_ITEM_WS = 'items';
    private const REL_SPAREPART_DEPLOY = 'spareparts';
    private const EXCLUDE_ROLLING = false;

    // Umur pakai dihitung dari pergantian N bulan terakhir.
    // null = pakai semua riwayat Service Log.
    private const UMUR_BULAN_RIWAYAT = null;
    // ======================

    public function index(Request $request)
    {
        $request->validate([
            'periode'         => 'nullable|in:3,6,12',
            'sparepart_ids'   => 'nullable|array',
            'sparepart_ids.*' => 'integer',
        ]);

        $n   = (int) $request->input('periode', 6);
        $ids = array_filter((array) $request->input('sparepart_ids', []));

        // N bulan penuh terakhir (bulan berjalan tidak ikut)
        $akhir = now()->subMonthNoOverflow()->endOfMonth();
        $awal  = $akhir->copy()->subMonthsNoOverflow($n - 1)->startOfMonth();

        $bulanList = [];
        for ($i = 0; $i < $n; $i++) {
            $bulanList[] = $awal->copy()->addMonthsNoOverflow($i)->format('Y-m');
        }

        $rows = $this->ambilPemakaian($awal, $akhir, $ids);
        [$umur, $alasan] = $this->hitungUmurPakai($ids, $awal, $akhir);

        $spareparts = Sparepart::whereIn('id', $rows->pluck('sparepart_id')->unique())
            ->get()
            ->keyBy('id');

        $data = $rows->groupBy('sparepart_id')->map(function ($items, $spId) use ($spareparts, $bulanList, $n, $umur, $alasan) {
            $sp = $spareparts[$spId] ?? null;
            if (! $sp) {
                return null;
            }

            $perBulan = $items->groupBy('ym')->map(fn($g) => (float) $g->sum('qty'));
            $total    = (float) $perBulan->sum();
            $rata     = $total / $n;
            $stok     = (float) $sp->stok;

            $u = $umur[$spId] ?? [];
            $a = $alasan[$spId] ?? [];

            $bw    = $u['bw'] ?? null;
            $color = $u['color'] ?? null;

            return (object) [
                'no_part'      => $sp->no_part,
                'nama'         => $sp->nama_sparepart,
                'alias'        => $sp->nama_alias,
                'perBulan'     => collect($bulanList)->mapWithKeys(fn($b) => [$b => $perBulan[$b] ?? 0]),
                'total'        => $total,
                'rata'         => $rata,
                'stok'         => $stok,
                'cukup'        => $rata > 0 ? $stok / $rata : null,

                // 1 pack cukup berapa lembar (dari selisih counter), BW dan Color terpisah
                'bw'           => $bw,
                'color'        => $color,
                'alasan_bw'    => $a['bw'] ?? 'Tidak ada di Service Log',
                'alasan_color' => $a['color'] ?? 'Tidak ada di Service Log',

                // lembar yang benar-benar terukur dari counter pada periode laporan, per bulan
                'lembar_bw'    => ($bw && $bw['periode'] > 0) ? $bw['periode'] / $n : null,
                'lembar_color' => ($color && $color['periode'] > 0) ? $color['periode'] / $n : null,
            ];
        })
            ->filter()
            ->sort(function ($a, $b) {
                $kodeA = trim((string) ($a->no_part ?? ''));
                $kodeB = trim((string) ($b->no_part ?? ''));

                // Taruh no_part kosong di paling bawah
                if ($kodeA === '' && $kodeB === '') {
                    return 0;
                }
                if ($kodeA === '') {
                    return 1;
                }
                if ($kodeB === '') {
                    return -1;
                }

                return strnatcasecmp($kodeA, $kodeB);
            })
            ->values();

        return view('cetak.rata-pemakaian-part', [
            'data'      => $data,
            'bulanList' => $bulanList,
            'n'         => $n,
            'awal'      => $awal,
            'akhir'     => $akhir,
            'umurBulan' => self::UMUR_BULAN_RIWAYAT,
        ]);
    }

    /**
     * Hitung 1 pack cukup berapa lembar, untuk counter BW dan Color terpisah.
     * Selisih counter antar pergantian part yang sama di mesin yang sama;
     * hasil = total lembar / total unit dari semua mesin (rata-rata berbobot).
     * Service Log yang sudah dihapus (soft delete) tidak ikut dihitung.
     *
     * Return: [hasil, alasan]
     */
    private function hitungUmurPakai(array $ids, Carbon $awal, Carbon $akhir): array
    {
        $mulai = self::UMUR_BULAN_RIWAYAT
            ? now()->subMonthsNoOverflow(self::UMUR_BULAN_RIWAYAT)->startOfDay()
            : null;

        $kolomList = ['bw' => 'counter_bw', 'color' => 'counter_color'];
        $labelList = ['bw' => 'BW', 'color' => 'Color'];

        // with/whereHas pada relasi serviceLog otomatis membuang log yang sudah dihapus
        $events = ServiceLogSparepart::query()
            ->with(['serviceLog', 'sparepart'])
            ->whereHas('serviceLog')
            ->when($ids, fn($q) => $q->whereIn('sparepart_id', $ids))
            ->get()
            ->filter(fn($e) => $e->serviceLog
                && $e->serviceLog->tanggal
                && $e->serviceLog->machine_id
                && $e->sparepart);

        $hasil  = [];
        $alasan = [];

        foreach ($events->groupBy('sparepart_id') as $spId => $perPart) {
            $acc = [];
            foreach ($kolomList as $k => $_) {
                $acc[$k] = [
                    'lembar'     => 0.0,
                    'unit'       => 0.0,
                    'perUnit'    => [],
                    'periode'    => 0.0,
                    'adaPeriode' => false,
                    'adaCounter' => false,
                ];
            }
            $adaPasangan = false; // ada mesin dengan >= 2 pergantian

            foreach ($perPart->groupBy(fn($e) => $e->serviceLog->machine_id) as $perMesin) {
                $urut = $perMesin
                    ->sortBy(fn($e) => Carbon::parse($e->serviceLog->tanggal)->format('Y-m-d')
                        . '-' . str_pad((string) $e->id, 10, '0', STR_PAD_LEFT))
                    ->values();

                for ($i = 1; $i < $urut->count(); $i++) {
                    $adaPasangan = true;
                    $prev = $urut[$i - 1];
                    $cur  = $urut[$i];

                    $tglCur = Carbon::parse($cur->serviceLog->tanggal);

                    if ($mulai && $tglCur->lt($mulai)) {
                        continue;
                    }

                    $dalamPeriode = $tglCur->between($awal, $akhir);

                    foreach ($kolomList as $k => $kolom) {
                        $acc[$k]['adaPeriode'] = true;

                        $a = (float) $prev->serviceLog->{$kolom};
                        $b = (float) $cur->serviceLog->{$kolom};

                        // counter kosong/0 dianggap belum diisi
                        if ($a <= 0 || $b <= 0) {
                            continue;
                        }
                        $acc[$k]['adaCounter'] = true;

                        $selisih = $b - $a;
                        $unit    = (float) $prev->jumlah;

                        if ($selisih <= 0 || $unit <= 0) {
                            continue;
                        }

                        $acc[$k]['lembar']   += $selisih;
                        $acc[$k]['unit']     += $unit;
                        $acc[$k]['perUnit'][] = $selisih / $unit;

                        if ($dalamPeriode) {
                            $acc[$k]['periode'] += $selisih;
                        }
                    }
                }
            }

            foreach ($kolomList as $k => $_) {
                $x = $acc[$k];

                if ($x['unit'] <= 0) {
                    $alasan[$spId][$k] = match (true) {
                        ! $adaPasangan      => 'Baru 1 pergantian per mesin',
                        ! $x['adaPeriode']  => 'Pergantian lebih dari ' . self::UMUR_BULAN_RIWAYAT . ' bln lalu',
                        ! $x['adaCounter']  => 'Counter ' . $labelList[$k] . ' kosong',
                        default             => 'Selisih counter tidak valid',
                    };
                    continue;
                }

                $c = collect($x['perUnit']);

                $hasil[$spId][$k] = [
                    'rata'    => $x['lembar'] / $x['unit'],
                    'min'     => $c->min(),
                    'maks'    => $c->max(),
                    'sampel'  => $c->count(),
                    'periode' => $x['periode'],
                ];
            }
        }

        return [$hasil, $alasan];
    }

    /**
     * Pemakaian unit part per bulan: sparepart_id, ym (Y-m), qty
     * Utama: Service Log. Sumber lain hanya jika PAKAI_SUMBER_LAIN = true.
     */
    private function ambilPemakaian(Carbon $awal, Carbon $akhir, array $ids)
    {
        $dari   = $awal->copy()->startOfDay();
        $sampai = $akhir->copy()->endOfDay();

        // 1) Service Log (log yang sudah dihapus otomatis tidak ikut)
        $dariService = ServiceLogSparepart::query()
            ->with('serviceLog')
            ->whereHas('serviceLog', fn($q) => $q->whereBetween('tanggal', [$dari, $sampai]))
            ->when($ids, fn($q) => $q->whereIn('sparepart_id', $ids))
            ->get()
            ->filter(fn($l) => $l->serviceLog && $l->serviceLog->tanggal)
            ->map(fn($l) => (object) [
                'sparepart_id' => $l->sparepart_id,
                'ym'           => Carbon::parse($l->serviceLog->tanggal)->format('Y-m'),
                'qty'          => (float) $l->jumlah,
            ]);

        if (! self::PAKAI_SUMBER_LAIN) {
            return $dariService;
        }

        // 2) Pemakaian Part Workshop
        $dariWs = PartUsageHeader::query()
            ->with(self::REL_ITEM_WS)
            ->whereBetween('tanggal', [$dari, $sampai])
            ->get()
            ->flatMap(function ($h) use ($ids) {
                $items = $h->{self::REL_ITEM_WS};
                if ($ids) {
                    $items = $items->whereIn('sparepart_id', $ids);
                }

                return $items->map(fn($i) => (object) [
                    'sparepart_id' => $i->sparepart_id,
                    'ym'           => Carbon::parse($h->tanggal)->format('Y-m'),
                    'qty'          => (float) $i->jumlah,
                ]);
            });

        // 3) Deployment (part yang dipasang saat instal)
        $deployQuery = Deployment::query()
            ->with(self::REL_SPAREPART_DEPLOY)
            ->whereBetween('tanggal_instal', [$dari, $sampai]);

        if (self::EXCLUDE_ROLLING) {
            $deployQuery->excludeRolling();
        }

        $dariDeploy = $deployQuery
            ->get()
            ->flatMap(function ($d) use ($ids) {
                $parts = $d->{self::REL_SPAREPART_DEPLOY};
                if ($ids) {
                    $parts = $parts->whereIn('id', $ids);
                }

                return $parts->map(fn($s) => (object) [
                    'sparepart_id' => $s->id,
                    'ym'           => Carbon::parse($d->tanggal_instal)->format('Y-m'),
                    'qty'          => (float) $s->pivot->jumlah,
                ]);
            });

        return $dariService->concat($dariWs)->concat($dariDeploy);
    }
}