<?php

namespace Tests\Feature;

use App\Services\SqlSimulationService;
use App\Services\TradeAiService;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\PdfSampleDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SqlQueriesAndAiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        $this->seed(PdfSampleDataSeeder::class);
    }

    public function test_all_5_required_sql_queries_execute_and_return_expected_pdf_results(): void
    {
        $sqlService = app(SqlSimulationService::class);

        // Q1: Potential duplicate (PDF ID 1 & ID 2)
        $q1 = $sqlService->runQuery(1);
        $this->assertGreaterThanOrEqual(1, $q1['row_count']);
        $this->assertEquals('1511', $q1['rows'][0]['hs_code']);
        $this->assertEquals(2, (int) $q1['rows'][0]['duplicate_count']);

        // Q2: Multi-source discrepancies (PDF ID 1 vs ID 3)
        $q2 = $sqlService->runQuery(2);
        $this->assertGreaterThanOrEqual(1, $q2['row_count']);
        $hasChina1511 = collect($q2['rows'])->contains(fn ($r) => $r['partner'] === 'China' && $r['hs_code'] === '1511' && (int) $r['year'] === 2024);
        $this->assertTrue($hasChina1511);

        // Q3: Top 3 export growth 2024 vs 2023
        $q3 = $sqlService->runQuery(3);
        $this->assertEquals(3, $q3['row_count']);

        // Q4: Indonesia trade balance by partner
        $q4 = $sqlService->runQuery(4);
        $this->assertGreaterThanOrEqual(2, $q4['row_count']);

        // Q5: Change history HS 1511 China 2024 Trade Map (v1=850k approved, v2=880k pending)
        $q5 = $sqlService->runQuery(5, ['hs_code' => '1511', 'partner' => 'China', 'year' => 2024, 'source' => 'Trade Map']);
        $this->assertEquals(2, $q5['row_count']);
        $this->assertEquals(850000.0, (float) $q5['rows'][0]['value_usd']);
        $this->assertEquals(880000.0, (float) $q5['rows'][1]['value_usd']);
    }

    public function test_ai_assistant_grounds_answers_and_guards_against_hallucinations(): void
    {
        $ai = app(TradeAiService::class);

        // 1. Specific trade value: Japan 2024 export (PDF ID 4 = 750,000 + HS 2603 = 365,000)
        $res1 = $ai->ask('Berapa nilai ekspor Indonesia ke Jepang pada 2024?');
        $this->assertEquals('verified_from_db', $res1['status']);
        $this->assertTrue($res1['verification']['passed']);
        $this->assertStringContainsString('750.000', $res1['answer']);

        // 2. Top export growth
        $res2 = $ai->ask('Produk apa yang pertumbuhan ekspornya tertinggi?');
        $this->assertEquals('verified_from_db', $res2['status']);
        $this->assertTrue($res2['verification']['passed']);

        // 3. Multi-source discrepancy
        $res3 = $ai->ask('Apakah terdapat perbedaan nilai antar-sumber?');
        $this->assertEquals('verified_from_db', $res3['status']);
        $this->assertTrue($res3['verification']['passed']);

        // 4. Out-of-scope question
        $res4 = $ai->ask('Bagaimana prediksi cuaca di Jakarta besok?');
        $this->assertEquals('out_of_scope', $res4['status']);

        // 5. Missing supporting data
        $res5 = $ai->ask('Berapa nilai ekspor Indonesia ke Mars pada 2024?');
        $this->assertEquals('no_supporting_data', $res5['status']);

        // 6. Numeric verification guard catches fabricated number!
        $guardCheck = $ai->verifyAnswerAgainstFacts('Nilai ekspor adalah USD 9.999.999 pada tahun 2024.', [
            ['year' => 2024, 'value_usd' => 750000],
        ]);
        $this->assertFalse($guardCheck['passed']);
        $this->assertContains('9.999.999', $guardCheck['unmatched_numbers']);
    }
}
