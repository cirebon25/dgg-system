<?php

namespace App\Http\Controllers;

use App\Models\PartUsageHeader;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrintRekapSparepartController extends Controller
{
    // dipindah dari: Route::get('/cetak-rekap-sparepart', ...)->name('cetak.rekap-sparepart')
    // dipindah dari: Route::get('/cetak-rekap-sparepart', ...)->name('cetak.rekap-sparepart')
    public function index(Request $request)
    {
        $month = str_pad((string) $request->query('bulan', $request->query('month', date('m'))), 2, '0', STR_PAD_LEFT);
        $year  = trim((string) $request->query('tahun', $request->query('year', date('Y'))));

        // Supaya view yang membaca request('month') / request('year') ikut memakai periode yang dipilih
        $request->merge([
            'month' => (int) $month,
            'year'  => (int) $year,
            'bulan' => (int) $month,
            'tahun' => (int) $year,
        ]);

        $masterUsages = collect();

        /*
        |--------------------------------------------------------------------------
        | KANAL 1 — SERVICE LOG SPAREPART
        |--------------------------------------------------------------------------
        */
        $serviceLogs = DB::table('service_logs')
            ->leftJoin('customers', 'service_logs.customer_id', '=', 'customers.id')
            ->leftJoin('machines', 'service_logs.machine_id', '=', 'machines.id')
            ->leftJoin('technicians', 'service_logs.technician_id', '=', 'technicians.id')
            ->leftJoin('rayons', 'technicians.rayon_id', '=', 'rayons.id')
            ->join('service_log_spareparts', 'service_logs.id', '=', 'service_log_spareparts.service_log_id')
            ->join('spareparts', 'service_log_spareparts.sparepart_id', '=', 'spareparts.id')
            ->whereYear('service_logs.tanggal', $year)
            ->whereMonth('service_logs.tanggal', (int) $month)
            ->select([
                'service_logs.tanggal',
                'customers.nama_customer',
                'machines.tipe_model',
                'machines.serial_number',
                'spareparts.nama_sparepart',
                'spareparts.nama_alias',
                'service_log_spareparts.jumlah',
                'service_logs.usage_bw',
                'service_logs.usage_color',
                'service_logs.counter_bw',
                'service_logs.counter_color',
                'technicians.nama_technician',
                'rayons.nama_rayon',
            ])
            ->orderBy('service_logs.tanggal', 'asc')
            ->get();

        foreach ($serviceLogs as $log) {
            $masterUsages->push((object) [
                'tanggal'         => $log->tanggal,
                'nama_customer'   => $log->nama_customer ?? '-',
                'tipe_model'      => $log->tipe_model ?? '-',
                'serial_number'   => $log->serial_number ?? '-',
                'nama_part'       => ($log->nama_alias ? $log->nama_alias : ($log->nama_sparepart ?? '-')) . ' (' . ($log->jumlah ?? 0) . ' pcs)',
                'usage_bw'        => $log->usage_bw ?? 0,
                'usage_color'     => $log->usage_color ?? 0,
                'counter_bw'      => $log->counter_bw ?? 0,
                'counter_color'   => $log->counter_color ?? 0,
                'nama_technician' => $log->nama_technician ?? '-',
                'nama_rayon'      => $log->nama_rayon ?? 'WILAYAH LAIN',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | KANAL 2 — DEPLOYMENT SPAREPART
        |--------------------------------------------------------------------------
        */
        $deploymentLogs = DB::table('deployments')
            ->leftJoin('customers', 'deployments.customer_id', '=', 'customers.id')
            ->leftJoin('machines', 'deployments.machine_id', '=', 'machines.id')
            ->leftJoin('technicians', 'deployments.technician_id', '=', 'technicians.id')
            ->leftJoin('rayons', 'technicians.rayon_id', '=', 'rayons.id')
            ->join('deployment_sparepart', 'deployments.id', '=', 'deployment_sparepart.deployment_id')
            ->join('spareparts', 'deployment_sparepart.sparepart_id', '=', 'spareparts.id')
            ->whereYear('deployments.tanggal_instal', $year)
            ->whereMonth('deployments.tanggal_instal', (int) $month)
            ->select([
                'deployments.tanggal_instal as tanggal',
                'customers.nama_customer',
                'machines.tipe_model',
                'machines.serial_number',
                'spareparts.nama_sparepart',
                'spareparts.nama_alias',
                'deployment_sparepart.jumlah',
                'deployments.counter_bw',
                'deployments.counter_color',
                'technicians.nama_technician',
                'rayons.nama_rayon',
            ])
            ->orderBy('deployments.tanggal_instal', 'asc')
            ->get();

        foreach ($deploymentLogs as $log) {
            $masterUsages->push((object) [
                'tanggal'         => $log->tanggal,
                'nama_customer'   => $log->nama_customer ?? '-',
                'tipe_model'      => $log->tipe_model ?? '-',
                'serial_number'   => $log->serial_number ?? '-',
                'nama_part'       => ($log->nama_alias ? $log->nama_alias : ($log->nama_sparepart ?? '-')) . ' (' . ($log->jumlah ?? 0) . ' pcs) [New Install]',
                'usage_bw'        => 0,
                'usage_color'     => 0,
                'counter_bw'      => $log->counter_bw ?? 0,
                'counter_color'   => $log->counter_color ?? 0,
                'nama_technician' => $log->nama_technician ?? '-',
                'nama_rayon'      => $log->nama_rayon ?? 'WILAYAH LAIN',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | KANAL 3 — PEMAKAIAN PART WS (Transaksi > Pemakaian Part Ws)
        |--------------------------------------------------------------------------
        */
        $teknisi = DB::table('technicians')
            ->leftJoin('rayons', 'technicians.rayon_id', '=', 'rayons.id')
            ->select('technicians.id', 'technicians.nama_technician', 'rayons.nama_rayon')
            ->get()
            ->keyBy('id');

        $wsHeaders = PartUsageHeader::query()
            ->with(['items.sparepart', 'items.machine.customer'])
            ->whereYear('tanggal', $year)
            ->whereMonth('tanggal', (int) $month)
            ->orderBy('tanggal', 'asc')
            ->get();

        foreach ($wsHeaders as $header) {
            $tek = $teknisi[$header->technician_id] ?? null;

            foreach ($header->items as $item) {
                $sp      = $item->sparepart;
                $machine = $item->machine;

                $masterUsages->push((object) [
                    'tanggal'         => Carbon::parse($header->tanggal)->format('Y-m-d'),
                    'nama_customer'   => $machine?->customer?->nama_customer ?? '-',
                    'tipe_model'      => $machine?->tipe_model ?? '-',
                    'serial_number'   => $machine?->serial_number ?? '-',
                    'nama_part'       => (($sp?->nama_alias) ? $sp->nama_alias : ($sp?->nama_sparepart ?? '-')) . ' (' . ($item->jumlah ?? 0) . ' pcs) [Part WS]',
                    'usage_bw'        => 0,
                    'usage_color'     => 0,
                    'counter_bw'      => 0,
                    'counter_color'   => 0,
                    'nama_technician' => $tek->nama_technician ?? '-',
                    'nama_rayon'      => $tek->nama_rayon ?? 'WILAYAH LAIN',
                ]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | GROUPING RAYON
        |--------------------------------------------------------------------------
        */
        $groupedUsages = $masterUsages
            ->sortBy('tanggal')
            ->groupBy('nama_rayon');

        return view('print.sparepart-outflow')
            ->with('groupedUsages', $groupedUsages)
            ->with('month', $month)
            ->with('year', $year);
    }

    public function pemakaianMatrix(Request $request)
    {
        $tahun = (int) $request->query('tahun', $request->query('year', date('Y')));

        $bulanLabel = [
            1 => 'Jan',
            2 => 'Feb',
            3 => 'Mar',
            4 => 'Apr',
            5 => 'Mei',
            6 => 'Jun',
            7 => 'Jul',
            8 => 'Agu',
            9 => 'Sep',
            10 => 'Okt',
            11 => 'Nov',
            12 => 'Des',
        ];

        $namaPart = 'COALESCE(NULLIF(spareparts.nama_alias, ""), spareparts.nama_sparepart)';

        // Kanal 1 — Service log
        $kanal1 = DB::table('service_log_spareparts')
            ->join('service_logs', 'service_logs.id', '=', 'service_log_spareparts.service_log_id')
            ->join('spareparts', 'spareparts.id', '=', 'service_log_spareparts.sparepart_id')
            ->whereYear('service_logs.tanggal', $tahun)
            ->selectRaw("$namaPart as part, MONTH(service_logs.tanggal) as bulan, SUM(service_log_spareparts.jumlah) as total")
            ->groupByRaw("$namaPart, MONTH(service_logs.tanggal)")
            ->get();

        // Kanal 2 — Deployment (pasang baru)
        $kanal2 = DB::table('deployment_sparepart')
            ->join('deployments', 'deployments.id', '=', 'deployment_sparepart.deployment_id')
            ->join('spareparts', 'spareparts.id', '=', 'deployment_sparepart.sparepart_id')
            ->whereYear('deployments.tanggal_instal', $tahun)
            ->selectRaw("$namaPart as part, MONTH(deployments.tanggal_instal) as bulan, SUM(deployment_sparepart.jumlah) as total")
            ->groupByRaw("$namaPart, MONTH(deployments.tanggal_instal)")
            ->get();

        // Kanal 3 — Pemakaian Part WS
        $kanal3 = collect();
        $wsHeaders = PartUsageHeader::query()
            ->with('items.sparepart')
            ->whereYear('tanggal', $tahun)
            ->get();

        foreach ($wsHeaders as $header) {
            $bulan = (int) Carbon::parse($header->tanggal)->format('n');
            foreach ($header->items as $item) {
                $sp = $item->sparepart;
                $kanal3->push((object) [
                    'part'  => ($sp?->nama_alias ?: $sp?->nama_sparepart) ?? '-',
                    'bulan' => $bulan,
                    'total' => (int) ($item->jumlah ?? 0),
                ]);
            }
        }

        // Susun matrix: tiap baris = ['sparepart' => objek, 'bulanan' => [bulan => jumlah], 'total' => n]
        $matrix = [];
        $totalPerBulan = array_fill(1, 12, 0);

        foreach ($kanal1->concat($kanal2)->concat($kanal3) as $r) {
            $part  = $r->part ?: '-';
            $bulan = (int) $r->bulan;
            $jumlah = (int) $r->total;

            if (!isset($matrix[$part])) {
                $matrix[$part] = [
                    'sparepart' => (object) ['nama_sparepart' => $part],
                    'bulanan'   => array_fill(1, 12, 0),
                    'total'     => 0,
                ];
            }

            $matrix[$part]['bulanan'][$bulan] += $jumlah;
            $matrix[$part]['total']           += $jumlah;
            $totalPerBulan[$bulan]            += $jumlah;
        }

        ksort($matrix);
        $matrix = array_values($matrix);

        return view('reports.sparepart-pemakaian-matrix', [
            'tahun'         => $tahun,
            'bulanLabel'    => $bulanLabel,
            'matrix'        => $matrix,
            'totalPerBulan' => $totalPerBulan,
        ]);
    }
    // sparepart traking bulanan
    public function pemakaianBulanan(\Illuminate\Http\Request $request)
    {
        $bulan = $request->query('bulan', date('m'));
        $tahun = $request->query('tahun', date('Y'));

        // Hitung bulan & tahun sebelumnya
        $tanggalIni = \Carbon\Carbon::createFromDate($tahun, $bulan, 1);
        $bulanLalu  = $tanggalIni->copy()->subMonth()->month;
        $tahunLalu  = $tanggalIni->copy()->subMonth()->year;

        // Ambil semua sparepart beserta snapshot bulan ini & bulan lalu
        $spareparts = \App\Models\Sparepart::all();

        $snapshotBulanIni = \App\Models\SparepartStockSnapshot::where('bulan', $bulan)
            ->where('tahun', $tahun)
            ->get()
            ->keyBy('sparepart_id');

        $snapshotBulanLalu = \App\Models\SparepartStockSnapshot::where('bulan', $bulanLalu)
            ->where('tahun', $tahunLalu)
            ->get()
            ->keyBy('sparepart_id');

        $data = $spareparts->map(function ($sp) use ($snapshotBulanIni, $snapshotBulanLalu) {
            $stokAwal  = $snapshotBulanLalu[$sp->id]->stok_akhir ?? null;
            $stokAkhir = $snapshotBulanIni[$sp->id]->stok_akhir ?? $sp->stok; // fallback stok realtime kalau snapshot bulan ini belum ada

            $pemakaian = ($stokAwal !== null) ? max(0, $stokAwal - $stokAkhir) : null;

            return [
                'sparepart'  => $sp,
                'stok_awal'  => $stokAwal,
                'stok_akhir' => $stokAkhir,
                'pemakaian'  => $pemakaian,
            ];
        })->filter(fn($d) => $d['pemakaian'] !== null && $d['pemakaian'] > 0)
            ->sortByDesc('pemakaian')
            ->values();

        $bulanNama = [
            '01' => 'Januari',
            '02' => 'Februari',
            '03' => 'Maret',
            '04' => 'April',
            '05' => 'Mei',
            '06' => 'Juni',
            '07' => 'Juli',
            '08' => 'Agustus',
            '09' => 'September',
            '10' => 'Oktober',
            '11' => 'November',
            '12' => 'Desember',
        ];

        return view('reports.sparepart-pemakaian-bulanan', [
            'data'  => $data,
            'bulan' => $bulanNama[str_pad($bulan, 2, '0', STR_PAD_LEFT)] ?? $bulan,
            'tahun' => $tahun,
        ]);
    }
}
