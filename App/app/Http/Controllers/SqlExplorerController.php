<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\DataSource;
use App\Models\Product;
use App\Services\SqlSimulationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SqlExplorerController extends Controller
{
    public function __construct(private readonly SqlSimulationService $sqlService) {}

    public function index(Request $request): View
    {
        $selectedId = (int) $request->input('query_id', 1);
        $catalog = $this->sqlService->getQueriesCatalog();

        if (! isset($catalog[$selectedId])) {
            $selectedId = 1;
        }

        $result = $this->sqlService->runQuery($selectedId, $request->only([
            'data_source_id', 'hs_code', 'partner', 'year', 'source',
        ]));

        $sources = DataSource::orderBy('priority')->get();
        $partners = Country::where('name', '!=', 'Indonesia')->orderBy('name')->get();
        $products = Product::orderBy('hs_code')->limit(50)->get();

        return view('sql-explorer.index', compact('catalog', 'selectedId', 'result', 'sources', 'partners', 'products'));
    }
}
