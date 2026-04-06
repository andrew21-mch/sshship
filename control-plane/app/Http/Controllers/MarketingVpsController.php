<?php

namespace App\Http\Controllers;

use App\Services\VpsCatalogService;
use Illuminate\View\View;

class MarketingVpsController extends Controller
{
    public function __construct(
        private readonly VpsCatalogService $catalog,
    ) {}

    public function show(): View
    {
        return view('marketing.vps', [
            'catalog' => $this->catalog->getCatalog(),
        ]);
    }
}
