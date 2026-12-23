<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class NotifUmurPart extends Command
{
    protected $signature = 'notif:umur-part {--dry : hanya tampilkan} {--hari= : batas hari untuk tes} {--teknisi= : hanya teknisi ini} {--ke= : kirim ke nomor tes} {--seri= : tes satu no seri, abaikan batas H-7}';
    protected $description = 'Notif WA ke teknisi jika part mendekati umur pakai';

    // !! SESUAIKAN dengan nama tabel/kolom di database
    private const DETAIL = 'service_log_spareparts';
    private const TGL = 'tanggal';
    private const BW = 'counter_bw';
    private const COLOR = 'counter_color';
    private const HP = 'nomor_hp';

    private const HARI_SEBELUM = 7;   // notif H-7
    private const MAKS_LEWAT = 30;    // abaikan yang sudah lewat > 30 hari

    public function handle(): int
    {
        $rows = DB::table(self::DETAIL . ' as d')
            ->join('service_logs as s', 's.id', '=', 'd.service_log_id')
            ->join('spareparts as p', 'p.id', '=', 'd.sparepart_id')
            ->whereNull('s.deleted_at')
            ->orderBy('s.' . self::TGL)
            ->get([
                'd.id',
                'd.sparepart_id',
                'p.nama_sparepart as nama_part',
                'p.umur_lembar',
                's.machine_id',
                's.technician_id',
                's.' . self::TGL . ' as tgl',
                's.' . self::BW . ' as bw',
                's.' . self::COLOR . ' as color',
            ])
            ->map(function ($r) {
                $warna = preg_match('/cyan|magenta|yellow|colou?r|warna/i', $r->nama_part);
                $r->kolom = $warna ? 'color' : 'bw';
                $r->counter = (int) $r->{$r->kolom};
                return $r;
            });

        $grup = $rows->groupBy(fn($r) => $r->machine_id . '-' . $r->sparepart_id);

        // Umur part (lembar) = selisih counter antar pergantian di mesin yang sama
        $umurMesin = [];
        $umurSemua = [];
        foreach ($grup as $key => $list) {
            $list = $list->values();
            for ($i = 1; $i < $list->count(); $i++) {
                $selisih = $list[$i]->counter - $list[$i - 1]->counter;
                if ($list[$i - 1]->counter > 0 && $selisih >= 500) {
                    $umurMesin[$key][] = $selisih;
                    $umurSemua[$list[$i]->sparepart_id][] = $selisih;
                }
            }
        }

        $hariIni = Carbon::today();
        $pesan = [];

        $seri = $this->option('seri');
        if ($seri && ! $this->option('ke') && ! $this->option('dry')) {
            $this->error('--seri harus dipakai bersama --ke atau --dry');
            return self::FAILURE;
        }
        if ($seri) {
            $id = DB::table('machines')->where('serial_number', $seri)->value('id');
            $grup = $grup->filter(fn($l) => $l->first()->machine_id == $id);
            if (! $id || $grup->isEmpty()) {
                $this->error("No seri {$seri} tidak ditemukan atau belum ada part di Service Log");
                return self::FAILURE;
            }
        }

        foreach ($grup as $key => $list) {
            $akhir = $list->last(); // pergantian terakhir
            if (! DB::table('machines')->where('id', $akhir->machine_id)->whereNull('deleted_at')->where('status', 'like', 'rent%')->exists()) {
                continue;
            }
            $umur = $akhir->umur_lembar ?: collect($umurMesin[$key] ?? $umurSemua[$akhir->sparepart_id] ?? [])->median(); // manual didahulukan

            $log = DB::table('service_logs')
                ->where('machine_id', $akhir->machine_id)
                ->whereNull('deleted_at')
                ->where($akhir->kolom === 'bw' ? self::BW : self::COLOR, '>', 0)
                ->orderBy(self::TGL)
                ->get([self::TGL . ' as tgl', ($akhir->kolom === 'bw' ? self::BW : self::COLOR) . ' as counter']);

            if (! $umur || $akhir->counter <= 0 || $log->count() < 2) {
                if ($this->option('dry') || $seri) {
                    $this->line("LEWATI (data kurang): mesin {$akhir->machine_id} - {$akhir->nama_part}");
                }
                continue;
            }

            $awal = $log->first();
            $baru = $log->last();
            $hari = Carbon::parse($awal->tgl)->diffInDays(Carbon::parse($baru->tgl));
            $perHari = $hari > 0 ? ($baru->counter - $awal->counter) / $hari : 0;
            if ($perHari <= 0) {
                if ($seri) {
                    $this->line("LEWATI (counter tidak naik): {$akhir->nama_part}");
                }
                continue;
            }

            $sisa = $umur - ($baru->counter - $akhir->counter);
            $habis = Carbon::parse($baru->tgl)->startOfDay()->addDays((int) floor($sisa / $perHari));
            $selisihHari = (int) $hariIni->diffInDays($habis, false);

            if (! $seri && ($selisihHari > (($this->option('ke') || $this->option('dry')) ? (int) ($this->option('hari') ?: self::HARI_SEBELUM) : self::HARI_SEBELUM) || $selisihHari < -self::MAKS_LEWAT)) {
                continue;
            }
            if (! $seri && DB::table('notif_umur_parts')->where('detail_id', $akhir->id)->exists()) {
                continue;
            }

            $mesin = DB::table('machines as m')
                ->leftJoin('customers as c', 'c.id', '=', 'm.customer_id')
                ->where('m.id', $akhir->machine_id)
                ->first(['m.serial_number as no_seri', 'c.nama_customer as nama', 'c.id as cid', 'c.technician_id as pj']);

            $kunci = $mesin?->cid ?? 'm'.$akhir->machine_id;
            $penerima[$kunci] = $mesin?->pj ?: $akhir->technician_id;
            $pesan[$kunci][$akhir->id] = [
                "*{$mesin?->nama}* ({$mesin?->no_seri})",
                "{$akhir->nama_part}\nTerakhir ganti: ".Carbon::parse($akhir->tgl)->format('d/m/y')."\nPerkiraan habis: ".$habis->format('d/m/y').' (umur ±'.number_format($umur, 0, ',', '.').' lbr)',
            ];
        }

        foreach ($pesan as $kunci => $item) {
            $teknisiId = $penerima[$kunci]; if ($this->option('teknisi') && $teknisiId != $this->option('teknisi')) { continue; }
            $teks = collect($item)->groupBy(0)->map(fn ($b, $h) => $h."\n".$b->pluck(1)->implode("\n\n"))->implode("\n\n");
            $nomor = $this->option('ke') ?: DB::table('technicians')->where('id', $teknisiId)->value(self::HP);

            if ($this->option('dry') || ! $nomor) {
                $this->line("--- Teknisi {$teknisiId} ({$nomor})\n{$teks}");
                continue;
            }

            sleep(3); $res = Http::timeout(15)->post('http://localhost:3001/send', [
                'number' => $nomor,
                'message' => $teks,
            ]);

            // Catat agar tidak terkirim dobel (tes --ke tidak dicatat)
            if ($res->successful() && ! $this->option('ke')) {
                foreach (array_keys($item) as $detailId) {
                    DB::table('notif_umur_parts')->insert(['detail_id' => $detailId, 'dikirim_at' => now()]);
                }
            }
            $this->info("Teknisi {$teknisiId}: " . ($res->successful() ? 'terkirim' : 'GAGAL'));
        }

        if (! $pesan) {
            $this->warn('Tidak ada notif untuk dikirim');
        }

        return self::SUCCESS;
    }
}
