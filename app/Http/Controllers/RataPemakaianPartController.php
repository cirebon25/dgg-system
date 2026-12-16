<?php

namespace App\Http\Controllers;

use App\Http\Requests\RataPemakaianPartRequest;
use App\Services\RataPemakaianPartService;
use Illuminate\Contracts\View\View;

final class RataPemakaianPartController extends Controller
{
    public function __construct(private readonly RataPemakaianPartService $service) {}

    public function index(RataPemakaianPartRequest $request): View
    {
        return view(
            'cetak.rata-pemakaian-part',
            $this->service->laporan($request->periode(), $request->sparepartIds()),
        );
    }
}
