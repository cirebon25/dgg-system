<?php

namespace App\Http\Controllers;

use App\Models\AttendanceEmployee;
use App\Models\AttendanceLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AbsensiCetakController extends Controller
{
    // ===== Sesuaikan dengan jam kerja kantor =====
    private const PERUSAHAAN  = 'PT. DGG';
    private const JAM_MASUK   = '08:00';
    private const JAM_KELUAR  = '16:00';
    private const LIBUR_RUTIN = [0, 6]; // 0 = Minggu, 6 = Sabtu (5 hari kerja: Senin-Jumat)

    // Maksimal baris tanggal per halaman (1 karyawan = 1 halaman A4 landscape)
    private const BARIS_PER_HALAMAN = 31;

    public function __invoke(Request $request)
    {
        $request->validate([
            'dari'   => 'nullable|date',
            'sampai' => 'nullable|date|after_or_equal:dari',
        ]);

        $dari   = Carbon::parse($request->query('dari') ?: now()->startOfMonth())->startOfDay();
        $sampai = Carbon::parse($request->query('sampai') ?: now())->endOfDay();

        $employees = AttendanceEmployee::all()->keyBy('pin');

        $logs = AttendanceLog::query()
            ->whereBetween('scan_at', [$dari, $sampai])
            ->orderBy('scan_at')
            ->get()
            ->groupBy('pin')
            ->map(fn($g) => $g->groupBy(fn($l) => $l->scan_at->toDateString()));

        $pins = $logs->keys()->sort()->values();

        // Satu halaman = satu karyawan (dipecah tiap 31 hari jika periode lebih panjang)
        $pages = collect();
        foreach ($pins as $pin) {
            $emp = $employees[$pin] ?? (object) [
                'pin' => $pin,
                'name' => '-',
                'departemen' => '',
                'nip' => '',
                'jabatan' => '',
                'kantor' => '',
            ];

            $rows = [];
            for ($d = $dari->copy()->startOfDay(); $d->lte($sampai); $d->addDay()) {
                $rows[] = $this->buatBaris($d->copy(), $logs[$pin][$d->toDateString()] ?? null);
            }

            foreach (array_chunk($rows, self::BARIS_PER_HALAMAN) as $chunk) {
                $pages->push(collect([['emp' => $emp, 'rows' => $chunk]]));
            }
        }

        if ($pages->isEmpty()) {
            $pages->push(collect());
        }

        return view('cetak.rincian-harian', [
            'pages'      => $pages,
            'perusahaan' => self::PERUSAHAAN,
            'dari'       => $dari,
            'sampai'     => $sampai,
            'dicetak'    => now(),
            'oleh'       => optional(auth()->user())->name ?? '-',
        ]);
    }

    private function buatBaris(Carbon $tgl, $scans): array
    {
        $liburRutin = in_array($tgl->dayOfWeek, self::LIBUR_RUTIN, true);
        $adaScan    = $scans && $scans->isNotEmpty();

        // Nama Shift hanya: Hadir / Tidak Hadir (kosong pada hari libur tanpa scan)
        if ($adaScan) {
            $shift = 'Hadir';
        } elseif ($liburRutin) {
            $shift = '';
        } else {
            $shift = 'Tidak Hadir';
        }

        $tampilJam = !$liburRutin;

        $row = [
            'tanggal'      => $tgl->format('d/m/Y'),
            'shift'        => $shift,
            'jam_masuk'    => $tampilJam ? self::JAM_MASUK : '',
            'scan_masuk'   => '',
            'terlambat'    => '',
            'jam_keluar'   => $tampilJam ? self::JAM_KELUAR : '',
            'scan_keluar'  => '',
            'pulang_awal'  => '',
            'durasi'       => '',
            'ist_durasi'   => '',
            'ist_lebih'    => '',
            'lembur_akhir' => '',
            'libur_umum'   => false,
            'libur_rutin'  => $liburRutin,
            'shift_lembur' => false,
            'keterangan'   => '',
            'cyan_masuk'   => false,
            'cyan_keluar'  => false,
        ];

        if (!$adaScan) {
            if (!$liburRutin) {
                $row['keterangan'] = 'Tidak ada scan';
            }
            return $row;
        }

        $first = $scans->first()->scan_at;
        $last  = $scans->last()->scan_at;

        // Hari libur (Sabtu/Minggu) tapi ada scan: tampilkan scan & durasi saja
        if ($liburRutin) {
            $row['scan_masuk'] = $first->format('H:i');
            if ($scans->count() > 1) {
                $row['scan_keluar'] = $last->format('H:i');
                $row['durasi']      = $this->selisih($first, $last);
            }
            $row['keterangan'] = 'Masuk hari libur';
            return $row;
        }

        $jamMasuk  = $tgl->copy()->setTimeFromTimeString(self::JAM_MASUK);
        $jamKeluar = $tgl->copy()->setTimeFromTimeString(self::JAM_KELUAR);

        if ($scans->count() === 1) {
            if ($first->hour < 12) {
                $row['scan_masuk']  = $first->format('H:i');
                $row['cyan_keluar'] = true;
                $row['keterangan']  = 'Tidak scan keluar';
                if ($first->gt($jamMasuk)) {
                    $row['terlambat']  = $this->selisih($jamMasuk, $first);
                    $row['cyan_masuk'] = true;
                }
            } else {
                $row['scan_keluar'] = $first->format('H:i');
                $row['cyan_masuk']  = true;
                $row['keterangan']  = 'Tidak scan masuk';
            }
            return $row;
        }

        $row['scan_masuk']  = $first->format('H:i');
        $row['scan_keluar'] = $last->format('H:i');
        $row['durasi']      = $this->selisih($first, $last);

        if ($first->gt($jamMasuk)) {
            $row['terlambat']  = $this->selisih($jamMasuk, $first);
            $row['cyan_masuk'] = true;
        }
        if ($last->lt($jamKeluar)) {
            $row['pulang_awal'] = $this->selisih($last, $jamKeluar);
            $row['cyan_keluar'] = true;
        }
        if ($last->gt($jamKeluar)) {
            $row['lembur_akhir'] = $this->selisih($jamKeluar, $last);
        }

        return $row;
    }

    private function selisih(Carbon $a, Carbon $b): string
    {
        $menit = $a->diffInMinutes($b);
        return sprintf('%02d:%02d', intdiv($menit, 60), $menit % 60);
    }
}
