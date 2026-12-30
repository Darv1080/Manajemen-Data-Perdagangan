<?php

namespace Tests\Feature;

use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\FileImportService;
use App\Services\VerificationService;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\PdfSampleDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProblemSimulationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        $this->seed(PdfSampleDataSeeder::class);
    }

    /** Problem 1: Double upload does NOT double dashboard totals */
    public function test_problem_1_double_upload_is_blocked_and_dashboard_remains_1x(): void
    {
        $operator = User::where('email', 'operator@kemenlu.go.id')->firstOrFail();
        $importService = app(FileImportService::class);
        $dashService = app(DashboardService::class);

        $beforeTotal = $dashService->getDashboardData()['kpis']['total_export'];

        $csv = "reporter,partner,hs_code,year,trade_type,value_usd,source\nIndonesia,Singapore,9101,2024,Export,100000,Trade Map\n";
        $first = $importService->previewUpload(UploadedFile::fake()->createWithContent('batch.csv', $csv), $operator);
        $importService->commitBatch($first['batch'], $operator);

        $second = $importService->previewUpload(UploadedFile::fake()->createWithContent('batch_repeat.csv', $csv), $operator);
        $this->assertTrue($second['is_duplicate_file']);
        $this->assertEquals('duplicate_file_blocked', $second['batch']->status);

        $afterTotal = $dashService->getDashboardData()['kpis']['total_export'];
        $this->assertEquals($beforeTotal, $afterTotal); // Still pending & not duplicated!
    }

    /** Problem 2: Concurrent edits by two operators trigger HTTP 409 Conflict */
    public function test_problem_2_concurrent_edit_triggers_409_optimistic_lock_conflict(): void
    {
        $op1 = User::where('email', 'operator@kemenlu.go.id')->firstOrFail();
        $op2 = User::where('email', 'operator2@kemenlu.go.id')->firstOrFail();
        $tok1 = $op1->createToken('op1')->plainTextToken;
        $tok2 = $op2->createToken('op2')->plainTextToken;

        $record = TradeRecord::whereHas('product', fn ($q) => $q->where('hs_code', '2701'))
            ->whereHas('partner', fn ($q) => $q->where('name', 'Japan'))
            ->where('year', 2024)
            ->where('trade_type', 'export')
            ->firstOrFail();

        $initialLock = $record->lock_version;

        // Operator 1 saves first -> succeeds (201) and bumps lock_version
        $this->withHeader('Authorization', "Bearer {$tok1}")
            ->putJson("/api/v1/trade-data/{$record->id}", [
                'value_usd' => 760000,
                'expected_lock_version' => $initialLock,
            ])
            ->assertStatus(201);

        // Operator 2 saves with stale lock_version -> blocked (409 Conflict!)
        $this->withHeader('Authorization', "Bearer {$tok2}")
            ->putJson("/api/v1/trade-data/{$record->id}", [
                'value_usd' => 775000,
                'expected_lock_version' => $initialLock,
            ])
            ->assertStatus(409);
    }

    /** Problem 5: Approving data immediately invalidates dashboard cache and reflects new value */
    public function test_problem_5_approval_invalidates_dashboard_cache_immediately(): void
    {
        $verifikator = User::where('email', 'verifikator@kemenlu.go.id')->firstOrFail();
        $dashService = app(DashboardService::class);
        $verService = app(VerificationService::class);

        $before = $dashService->getDashboardData();
        $cacheVerBefore = $before['cache_meta']['cache_version'];
        $exportBefore = $before['kpis']['total_export'];

        // Approve PDF ID 8 (880,000 replaces 850,000 -> +30,000 delta!)
        $pending = TradeRecordVersion::where('value_usd', 880000)
            ->where('status', 'pending_verification')
            ->firstOrFail();

        $verService->approve($pending, $verifikator, 'Disetujui untuk simulasi cache invalidation');

        $after = $dashService->getDashboardData();
        $this->assertEquals($cacheVerBefore + 1, $after['cache_meta']['cache_version']);
        $this->assertEquals($exportBefore + 30000.0, $after['kpis']['total_export']);
    }
}
