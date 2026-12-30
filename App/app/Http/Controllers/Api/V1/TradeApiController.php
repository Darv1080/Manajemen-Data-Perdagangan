<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DuplicateTradeRecordException;
use App\Exceptions\OptimisticLockException;
use App\Http\Controllers\Controller;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\TradeAiService;
use App\Services\TradeDataService;
use App\Services\VerificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class TradeApiController extends Controller
{
    public function __construct(
        private readonly TradeDataService $tradeDataService,
        private readonly VerificationService $verificationService,
        private readonly DashboardService $dashboardService,
        private readonly TradeAiService $aiService
    ) {}

    public function issueToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json(['message' => 'Kredensial tidak valid.'], 401);
        }

        $token = $user->createToken($validated['device_name'] ?? 'api-client')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ],
        ]);
    }

    /**
     * GET /api/v1/trade-data
     * Publicly readable published (approved) trade data with filtering, sorting & pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $query = TradeRecord::query()
            ->join('trade_record_versions as cv', 'trade_records.current_version_id', '=', 'cv.id')
            ->join('countries as rc', 'trade_records.reporter_country_id', '=', 'rc.id')
            ->join('countries as pc', 'trade_records.partner_country_id', '=', 'pc.id')
            ->join('products as p', 'trade_records.product_id', '=', 'p.id')
            ->join('data_sources as ds', 'trade_records.data_source_id', '=', 'ds.id')
            ->where('cv.status', TradeRecordVersion::STATUS_APPROVED)
            ->where('cv.is_published', 1)
            ->select([
                'trade_records.id',
                'rc.name as reporter',
                'pc.name as partner',
                'p.hs_code',
                'p.name as product_name',
                'trade_records.year',
                'trade_records.trade_type',
                'ds.name as source',
                'cv.id as published_version_id',
                'cv.version_number',
                'cv.value_usd',
                'cv.verified_at',
                'trade_records.lock_version',
            ]);

        if ($request->filled('reporter')) {
            $query->whereRaw('LOWER(rc.name) = ?', [strtolower(trim($request->string('reporter')->toString()))]);
        }
        if ($request->filled('partner')) {
            $query->whereRaw('LOWER(pc.name) = ?', [strtolower(trim($request->string('partner')->toString()))]);
        }
        if ($request->filled('year')) {
            $query->where('trade_records.year', (int) $request->input('year'));
        }
        if ($request->filled('hs_code')) {
            $query->where('p.hs_code', ltrim(trim($request->string('hs_code')->toString()), "'"));
        }
        if ($request->filled('trade_type')) {
            $query->where('trade_records.trade_type', TradeDataService::normalizeTradeType($request->string('trade_type')->toString()));
        }
        if ($request->filled('source')) {
            $query->whereRaw('LOWER(ds.name) = ?', [strtolower(trim($request->string('source')->toString()))]);
        }
        if ($request->filled('search')) {
            $term = '%'.trim($request->string('search')->toString()).'%';
            $query->where(function ($q) use ($term) {
                $q->where('pc.name', 'like', $term)
                    ->orWhere('p.hs_code', 'like', $term)
                    ->orWhere('p.name', 'like', $term);
            });
        }

        $sortBy = $request->string('sort_by', 'year')->toString();
        $sortDir = strtolower($request->string('sort_dir', 'desc')->toString()) === 'asc' ? 'asc' : 'desc';
        $sortMap = [
            'year' => 'trade_records.year',
            'partner' => 'pc.name',
            'hs_code' => 'p.hs_code',
            'value_usd' => 'cv.value_usd',
            'source' => 'ds.name',
        ];
        $query->orderBy($sortMap[$sortBy] ?? 'trade_records.year', $sortDir)
            ->orderBy('trade_records.id', 'asc');

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'published_only' => true,
            ],
            'data' => collect($paginator->items())->map(fn ($r) => [
                'id' => (int) $r->id,
                'reporter' => $r->reporter,
                'partner' => $r->partner,
                'hs_code' => $r->hs_code,
                'product_name' => $r->product_name,
                'year' => (int) $r->year,
                'trade_type' => $r->trade_type,
                'source' => $r->source,
                'value_usd' => (float) $r->value_usd,
                'version_number' => (int) $r->version_number,
                'lock_version' => (int) $r->lock_version,
                'verified_at' => $r->verified_at,
            ]),
        ]);
    }

    public function show(TradeRecord $tradeRecord): JsonResponse
    {
        $tradeRecord->load(['reporter', 'partner', 'product', 'dataSource', 'currentVersion']);

        if (! $tradeRecord->currentVersion || ! $tradeRecord->currentVersion->is_published) {
            return response()->json(['message' => 'Data belum dipublikasikan.'], 404);
        }

        $approvedHistory = $tradeRecord->versions()
            ->whereIn('status', [TradeRecordVersion::STATUS_APPROVED, TradeRecordVersion::STATUS_SUPERSEDED])
            ->get(['id', 'version_number', 'value_usd', 'status', 'change_type', 'verified_at']);

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $tradeRecord->id,
                'reporter' => $tradeRecord->reporter->name,
                'partner' => $tradeRecord->partner->name,
                'hs_code' => $tradeRecord->product->hs_code,
                'product_name' => $tradeRecord->product->name,
                'year' => $tradeRecord->year,
                'trade_type' => $tradeRecord->trade_type,
                'source' => $tradeRecord->dataSource->name,
                'value_usd' => (float) $tradeRecord->currentVersion->value_usd,
                'version_number' => $tradeRecord->currentVersion->version_number,
                'lock_version' => $tradeRecord->lock_version,
                'published_history' => $approvedHistory,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reporter' => ['required', 'string', 'max:120'],
            'partner' => ['required', 'string', 'max:120'],
            'hs_code' => ['required', 'string', 'max:20'],
            'product_name' => ['nullable', 'string', 'max:500'],
            'year' => ['required', 'integer', 'min:1990', 'max:2100'],
            'trade_type' => ['required', 'string'],
            'value_usd' => ['required', 'numeric', 'min:0'],
            'source' => ['required', 'string', 'max:120'],
            'change_notes' => ['nullable', 'string', 'max:1000'],
            'expected_lock_version' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $version = $this->tradeDataService->createOrProposeRevision($validated, $request->user());
        } catch (OptimisticLockException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'current_lock_version' => $e->currentLockVersion,
                'expected_lock_version' => $e->expectedLockVersion,
            ], 409);
        } catch (DuplicateTradeRecordException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'existing_record_id' => $e->existingRecordId,
                'existing_version_id' => $e->existingVersionId,
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Pengajuan berhasil disimpan dengan status Pending Verification.',
            'data' => $version,
        ], 201);
    }

    public function update(Request $request, TradeRecord $tradeRecord): JsonResponse
    {
        $validated = $request->validate([
            'value_usd' => ['required', 'numeric', 'min:0'],
            'change_notes' => ['nullable', 'string', 'max:1000'],
            'expected_lock_version' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $version = $this->tradeDataService->proposeRevision(
                $tradeRecord,
                (float) $validated['value_usd'],
                (int) $validated['expected_lock_version'],
                $request->user(),
                $validated['change_notes'] ?? null
            );
        } catch (OptimisticLockException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'current_lock_version' => $e->currentLockVersion,
                'expected_lock_version' => $e->expectedLockVersion,
            ], 409);
        } catch (DuplicateTradeRecordException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => "Revisi v{$version->version_number} berhasil diajukan (Pending Verification).",
            'data' => $version,
        ], 201);
    }

    public function approve(Request $request, TradeRecordVersion $version): JsonResponse
    {
        try {
            $approved = $this->verificationService->approve($version, $request->user(), $request->input('notes'));
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Validasi gagal.', 'errors' => $e->errors()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data disetujui, dipublikasikan, dan cache dashboard telah diperbarui.',
            'data' => $approved,
        ]);
    }

    public function reject(Request $request, TradeRecordVersion $version): JsonResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        try {
            $rejected = $this->verificationService->reject($version, $request->user(), $validated['rejection_reason']);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Validasi gagal.', 'errors' => $e->errors()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data ditolak beserta alasan penolakan.',
            'data' => $rejected,
        ]);
    }

    public function bulkApprove(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'version_ids' => ['required', 'array', 'min:1'],
            'version_ids.*' => ['integer', 'distinct'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $result = $this->verificationService->bulkApprove(
                $validated['version_ids'],
                $request->user(),
                $validated['notes'] ?? null
            );
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Validasi gagal.', 'errors' => $e->errors()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => "{$result['approved_count']} data disetujui, dipublikasikan, dan cache dashboard telah diperbarui.",
            'data' => $result,
        ]);
    }

    public function bulkReject(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'version_ids' => ['required', 'array', 'min:1'],
            'version_ids.*' => ['integer', 'distinct'],
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        try {
            $result = $this->verificationService->bulkReject(
                $validated['version_ids'],
                $request->user(),
                $validated['rejection_reason']
            );
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Validasi gagal.', 'errors' => $e->errors()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => "{$result['rejected_count']} data ditolak beserta alasan penolakan.",
            'data' => $result,
        ]);
    }

    public function dashboardSummary(Request $request): JsonResponse
    {
        $data = $this->dashboardService->getDashboardData(
            $request->only(['data_source_id', 'reporter_country_id', 'year', 'product_id'])
        );

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    public function askAi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:500'],
        ]);

        return response()->json($this->aiService->ask($validated['question']));
    }
}
