<?php

namespace App\Console\Commands;

use App\Models\PartUsageHeader;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RekapPartHarian extends Command
{
    protected $signature = 'rekap:part-harian
        {tanggal? : Format Y-m-d, default hari ini}
        {--dry : Tampilkan pesan saja, tidak mengirim}
        {--only= : Hanya teknisi dengan ID ini}
        {--ke= : Kirim semua pesan ke nomor ini (untuk tes)}';

    protected $description = 'Rekap part keluar harian per teknisi, dikirim lewat WA';

    public function handle(): int
    {
        $tanggal = Carbon::parse($this->argument('tanggal') ?? now()->toDateString())->toDateString();
        $rows = collect();

        // KANAL 1: service log
        $logs = DB::table('service_logs')
            ->leftJoin('customers', 'service_logs.customer_id', '=', 'customers.id')
            ->leftJoin('machines', 'service_logs.machine_id', '=', 'machines.id')
            ->join('service_log_spareparts', 'service_logs.id', '=', 'service_log_spareparts.service_log_id')
            ->join('spareparts', 'service_log_spareparts.sparepart_id', '=', 'spareparts.id')
            ->whereDate('service_logs.tanggal', $tanggal)
            ->select('service_logs.technician_id', 'customers.nama_customer', 'machines.serial_number',
                'spareparts.nama_sparepart', 'spareparts.nama_alias', 'service_log_spareparts.jumlah')
            ->get();
        foreach ($logs as $l) {
            $rows->push((object) [
                'technician_id' => $l->technician_id,
                'customer' => $l->nama_customer ?? '-',
                'serial' => $l->serial_number ?? '-',
                'part' => $l->nama_alias ?: ($l->nama_sparepart ?? '-'),
                'qty' => (int) ($l->jumlah ?? 0),
            ]);
        }

        // KANAL 2: deployment (pemasangan baru)
        $deps = DB::table('deployments')
            ->leftJoin('customers', 'deployments.customer_id', '=', 'customers.id')
            ->leftJoin('machines', 'deployments.machine_id', '=', 'machines.id')
            ->join('deployment_sparepart', 'deployments.id', '=', 'deployment_sparepart.deployment_id')
            ->join('spareparts', 'deployment_sparepart.sparepart_id', '=', 'spareparts.id')
            ->whereDate('deployments.tanggal_instal', $tanggal)
            ->select('deployments.technician_id', 'customers.nama_customer', 'machines.serial_number',
                'spareparts.nama_sparepart', 'spareparts.nama_alias', 'deployment_sparepart.jumlah')
            ->get();
        foreach ($deps as $l) {
            $rows->push((object) [
                'technician_id' => $l->technician_id,
                'customer' => $l->nama_customer ?? '-',
                'serial' => $l->serial_number ?? '-',
                'part' => ($l->nama_alias ?: ($l->nama_sparepart ?? '-')) . ' [New Install]',
                'qty' => (int) ($l->jumlah ?? 0),
            ]);
        }

        // KANAL 3: pemakaian part WS
        $headers = PartUsageHeader::query()
            ->with(['items.sparepart', 'items.machine.customer'])
            ->whereDate('tanggal', $tanggal)
            ->get();
        foreach ($headers as $h) {
            foreach ($h->items as $it) {
                $sp = $it->sparepart;
                $mc = $it->machine;
                $rows->push((object) [
                    'technician_id' => $h->technician_id,
                    'customer' => $mc?->customer?->nama_customer ?? '-',
                    'serial' => $mc?->serial_number ?? '-',
                    'part' => (($sp?->nama_alias) ?: ($sp?->nama_sparepart ?? '-')) . ' [Part WS]',
                    'qty' => (int) ($it->jumlah ?? 0),
                ]);
            }
        }

        $rows = $rows->filter(fn ($r) => $r->technician_id && $r->qty > 0);

        if ($only = $this->option('only')) {
            $rows = $rows->where('technician_id', (int) $only);
        }

        if ($rows->isEmpty()) {
            $this->info("Tidak ada part keluar pada {$tanggal}.");
            return self::SUCCESS;
        }

        $teknisi = DB::table('technicians')
            ->whereIn('id', $rows->pluck('technician_id')->unique())
            ->get()
            ->keyBy('id');

        $label = Carbon::parse($tanggal)->locale('id')->translatedFormat('d F Y');
        $dry = (bool) $this->option('dry');
        $ke = $this->option('ke');
        $sukses = 0;
        $gagal = 0;

        foreach ($rows->groupBy('technician_id') as $techId => $items) {
            $tek = $teknisi[$techId] ?? null;
            if (!$tek) {
                continue;
            }

            $keluar = $items->groupBy('part')
                ->map(fn ($g, $nama) => $nama . ' keluar ' . $g->sum('qty'))
                ->implode("\n");

            $stokTas = \App\Models\TechnicianStock::with('sparepart')
                ->where('technician_id', $techId)
                ->where('jumlah', '>', 0)
                ->get();
            $sisa = $stokTas
                ->map(fn ($s) => ($s->sparepart?->nama_alias ?: ($s->sparepart?->nama_sparepart ?? '-')) . ' ' . $s->jumlah)
                ->implode("\n");

            $pesan = "Halo {$tek->nama_technician},\n\n"
                . "*REKAP PART KELUAR* ({$label})\n"
                . $keluar . "\n\n"
                . "*SISA DI TAS ANDA*\n"
                . ($sisa ?: '- kosong');

            if ($dry) {
                $this->line("=== {$tek->nama_technician} (ID {$techId}, HP: " . ($tek->nomor_hp ?: 'KOSONG') . ") ===");
                $this->line($pesan);
                $this->line('');
                continue;
            }

            $nomor = $ke ?: $tek->nomor_hp;
            if (empty($nomor)) {
                Log::warning("Rekap part harian: nomor HP kosong untuk {$tek->nama_technician}");
                $this->warn("Lewati {$tek->nama_technician}: nomor HP kosong");
                $gagal++;
                continue;
            }

            try {
                Http::timeout(15)->post('http://localhost:3001/send', [
                    'number' => $nomor,
                    'message' => $pesan,
                ])->throw();
                $this->info("Terkirim: {$tek->nama_technician}");
                $sukses++;
            } catch (\Throwable $e) {
                Log::warning("Rekap part harian gagal untuk {$tek->nama_technician}: " . $e->getMessage());
                $this->error("Gagal: {$tek->nama_technician}");
                $gagal++;
            }

            sleep(3);
        }

        if (!$dry) {
            $this->info("Selesai. Terkirim: {$sukses}, gagal/dilewati: {$gagal}");
        }

        return self::SUCCESS;
    }
}