<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\DataSource;
use App\Models\Product;
use App\Models\TradeRecord;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboardService) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['data_source_id', 'reporter_country_id', 'year', 'product_id']);
        $data = $this->dashboardService->getDashboardData($filters);

        $sources = DataSource::orderBy('priority')->get();
        $reporters = Country::orderBy('name')->get();
        $years = TradeRecord::distinct()->orderByDesc('year')->pluck('year');
        $products = Product::orderBy('hs_code')->get();

        return view('dashboard.index', compact('data', 'sources', 'reporters', 'years', 'products'));
    }
}
