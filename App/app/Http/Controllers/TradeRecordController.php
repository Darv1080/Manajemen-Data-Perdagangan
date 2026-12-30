<?php

namespace App\Http\Controllers;

use App\Exceptions\DuplicateTradeRecordException;
use App\Exceptions\OptimisticLockException;
use App\Models\Country;
use App\Models\DataSource;
use App\Models\Product;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Services\TradeDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TradeRecordController extends Controller
{
    public function __construct(private readonly TradeDataService $tradeDataService) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $isViewer = $user->isViewer();

        $query = TradeRecord::query()
            ->with([
                'reporter:id,name',
                'partner:id,name',
                'product:id,hs_code,name',
                'dataSource:id,name',
                'currentVersion.submitter:id,name',
                'currentVersion.verifier:id,name',
                'latestVersion.submitter:id,name',
                'pendingVersion',
            ])
            ->join('countries as rc', 'trade_records.reporter_country_id', '=', 'rc.id')
            ->join('countries as pc', 'trade_records.partner_country_id', '=', 'pc.id')
            ->join('products as p', 'trade_records.product_id', '=', 'p.id')
            ->join('data_sources as ds', 'trade_records.data_source_id', '=', 'ds.id')
            ->leftJoin('trade_record_versions as cv', 'trade_records.current_version_id', '=', 'cv.id')
            ->select('trade_records.*');

        // Viewer ONLY sees published (approved) records!
        if ($isViewer) {
            $query->whereNotNull('trade_records.current_version_id')
                ->where('cv.status', TradeRecordVersion::STATUS_APPROVED)
                ->where('cv.is_published', 1);
        } elseif ($request->filled('status')) {
            $statusFilter = $request->string('status')->toString();
            if ($statusFilter === 'published') {
                $query->whereNotNull('trade_records.current_version_id')->where('cv.is_published', 1);
            } else {
                $query->whereHas('versions', fn ($q) => $q->where('status', $statusFilter));
            }
        }

        if ($request->filled('reporter')) {
            $query->where('rc.name', $request->string('reporter')->toString());
        }
        if ($request->filled('partner')) {
            $query->where('pc.name', $request->string('partner')->toString());
        }
        if ($request->filled('year')) {
            $query->where('trade_records.year', (int) $request->input('year'));
        }
        if ($request->filled('trade_type')) {
            $query->where('trade_records.trade_type', $request->string('trade_type')->toString());
        }
        if ($request->filled('source')) {
            $query->where('ds.name', $request->string('source')->toString());
        }
        if ($request->filled('hs_code')) {
            $query->where('p.hs_code', 'like', '%'.trim($request->string('hs_code')->toString()).'%');
        }
        if ($request->filled('search')) {
            $term = '%'.trim($request->string('search')->toString()).'%';
            $query->where(function ($q) use ($term) {
                $q->where('pc.name', 'like', $term)
                    ->orWhere('rc.name', 'like', $term)
                    ->orWhere('p.hs_code', 'like', $term)
                    ->orWhere('p.name', 'like', $term)
                    ->orWhere('ds.name', 'like', $term);
            });
        }

        $sortBy = $request->string('sort_by', 'year')->toString();
        $sortDir = strtolower($request->string('sort_dir', 'desc')->toString()) === 'asc' ? 'asc' : 'desc';

        $sortMap = [
            'year' => 'trade_records.year',
            'partner' => 'pc.name',
            'hs_code' => 'p.hs_code',
            'source' => 'ds.name',
            'value_usd' => DB::raw('COALESCE(cv.value_usd, 0)'),
            'updated_at' => 'trade_records.updated_at',
        ];
        $query->orderBy($sortMap[$sortBy] ?? 'trade_records.year', $sortDir)
            ->orderBy('trade_records.id', 'desc');

        $records = $query->paginate(15)->withQueryString();

        $countries = Country::orderBy('name')->get();
        $sources = DataSource::orderBy('priority')->get();
        $years = TradeRecord::distinct()->orderByDesc('year')->pluck('year');

        return view('trade-data.index', compact('records', 'countries', 'sources', 'years', 'isViewer', 'sortBy', 'sortDir'));
    }

    public function create(): View
    {
        $countries = Country::orderBy('name')->get();
        $products = Product::orderBy('hs_code')->get();
        $sources = DataSource::orderBy('priority')->get();

        return view('trade-data.create', compact('countries', 'products', 'sources'));
    }

    public function checkDuplicate(Request $request): JsonResponse
    {
        $result = $this->tradeDataService->checkDuplicateOrConflict($request->all());

        return response()->json($result);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'reporter' => ['required', 'string', 'max:120'],
            'partner' => ['required', 'string', 'max:120'],
            'hs_code' => ['required', 'string', 'max:20'],
            'product_name' => ['nullable', 'string', 'max:500'],
            'year' => ['required', 'integer', 'min:1990', 'max:2100'],
            'trade_type' => ['required', 'in:export,import,Export,Import,ekspor,impor'],
            'value_usd' => ['required', 'numeric', 'min:0'],
            'source' => ['required', 'string', 'max:120'],
            'change_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $version = $this->tradeDataService->createOrProposeRevision($validated, $request->user());
        } catch (DuplicateTradeRecordException $e) {
            return back()->withInput()->withErrors(['value_usd' => $e->getMessage()]);
        } catch (OptimisticLockException $e) {
            return back()->withInput()->withErrors(['lock_version' => $e->getMessage()]);
        }

        $msg = $version->change_type === 'revision'
            ? "Usulan revisi (v{$version->version_number}) berhasil diajukan dan berstatus Pending Verification. Data lama yang sudah terpublikasi tetap utuh sampai disetujui."
            : 'Data baru berhasil diajukan dan masuk antrean Pending Verification.';

        return redirect()->route('trade-data.history', $version->trade_record_id)->with('success', $msg);
    }

    public function showRevise(TradeRecord $tradeRecord): View
    {
        $tradeRecord->load(['reporter', 'partner', 'product', 'dataSource', 'currentVersion', 'latestVersion']);

        return view('trade-data.revise', compact('tradeRecord'));
    }

    public function submitRevise(Request $request, TradeRecord $tradeRecord): RedirectResponse
    {
        $validated = $request->validate([
            'value_usd' => ['required', 'numeric', 'min:0'],
            'change_notes' => ['required', 'string', 'max:1000'],
            'expected_lock_version' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $version = $this->tradeDataService->proposeRevision(
                $tradeRecord,
                (float) $validated['value_usd'],
                (int) $validated['expected_lock_version'],
                $request->user(),
                $validated['change_notes']
            );
        } catch (OptimisticLockException $e) {
            return back()->withInput()->withErrors(['expected_lock_version' => $e->getMessage()]);
        } catch (DuplicateTradeRecordException $e) {
            return back()->withInput()->withErrors(['value_usd' => $e->getMessage()]);
        }

        return redirect()
            ->route('trade-data.history', $tradeRecord->id)
            ->with('success', "Revisi v{$version->version_number} berhasil diajukan (Pending Verification). Versi terpublikasi tidak berubah sampai Verifikator menyetujui.");
    }

    public function resubmit(Request $request, TradeRecordVersion $version): RedirectResponse
    {
        $validated = $request->validate([
            'value_usd' => ['required', 'numeric', 'min:0'],
            'change_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $newVersion = $this->tradeDataService->resubmitRejected(
            $version,
            (float) $validated['value_usd'],
            $request->user(),
            $validated['change_notes'] ?? null
        );

        return redirect()
            ->route('trade-data.history', $version->trade_record_id)
            ->with('success', "Data perbaikan berhasil diajukan ulang sebagai v{$newVersion->version_number} (Pending Verification).");
    }

    public function history(TradeRecord $tradeRecord): View
    {
        $tradeRecord->load([
            'reporter',
            'partner',
            'product',
            'dataSource',
            'currentVersion',
            'versions.submitter',
            'versions.verifier',
            'versions.uploadBatch',
        ]);

        return view('trade-data.history', compact('tradeRecord'));
    }
}
