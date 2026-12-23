<?php

namespace App\Http\Controllers;

use App\Models\Deployment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;

class DeploymentPrintController extends Controller
{
    // [PENJELASAN] Memproses request cetak HTTP murni tanpa komponen Livewire
    // [ALUR] Dipanggil dari route GET /admin/deployments/print-yearly
    public function printYearly(Request $request)
    {
        $request->validate([
            'year' => ['required', 'integer', 'digits:4', 'min:2000', 'max:' . (date('Y') + 1)],
        ]);

        $endYear = (int) $request->query('year');
        $startYear = $endYear - 4;

        $data = Deployment::query()
            ->whereYear('tanggal_instal', '>=', $startYear)
            ->whereYear('tanggal_instal', '<=', $endYear)
            ->whereNotIn('id', function ($query) {
                $query->select('deployment_id')->from('machine_replacements')->whereNotNull('deployment_id');
            })
            ->get(['id', 'tanggal_instal']);

        // Isi 0 untuk semua bulan di tiap tahun
        $reportData = [];
        for ($year = $startYear; $year <= $endYear; $year++) {
            $reportData[$year] = array_fill(1, 12, 0);
        }

        foreach ($data as $row) {
            $reportData[$row->tanggal_instal->year][$row->tanggal_instal->month]++;
        }

        return view('filament.widgets.yearly-deployment-print', [
            'reportData' => $reportData,
            'startYear'  => $startYear,
            'endYear'    => $endYear,
        ]);
    }

    public function printServiceCard(Deployment $deployment)
    {
        $deployment->loadMissing(['customer', 'machine']);

        $pdf = Pdf::loadView('pdf.service-card', [
            'nama_perusahaan' => $deployment->customer->nama_customer,
            'alamat'          => $deployment->customer->alamat,
            'tgl_instal'      => $deployment->tanggal_instal?->format('d/m/Y'),
            'merk_type'       => $deployment->machine->tipe_model,
            'no_seri'         => $deployment->machine->serial_number,
            'voltage'         => $deployment->volt,
        ])->setPaper('a4', 'landscape');

        // Buat file base64 di sini, BUKAN di view service-card
        return view('pdf.print-wrapper', [
            'base64' => base64_encode($pdf->output()),
        ]);
    }
}
