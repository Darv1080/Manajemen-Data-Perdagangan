<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\TradeRecord;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\PdfSampleDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        $this->seed(PdfSampleDataSeeder::class);
    }

    public function test_get_trade_data_returns_only_published_with_filters_and_pagination(): void
    {
        $res = $this->getJson('/api/v1/trade-data?reporter=Indonesia&partner=Japan&year=2024&hs_code=2701&per_page=10');

        $res->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('meta.published_only', true)
            ->assertJsonPath('meta.per_page', 10);

        $items = $res->json('data');
        $this->assertNotEmpty($items);
        foreach ($items as $item) {
            $this->assertEquals('Indonesia', $item['reporter']);
            $this->assertEquals('Japan', $item['partner']);
            $this->assertEquals(2024, $item['year']);
            $this->assertEquals('2701', $item['hs_code']);
        }

        // Ensure unpublished pending item (PDF ID 8: 880,000 China 1511 2024 Trade Map) is NOT returned!
        $chinaRes = $this->getJson('/api/v1/trade-data?reporter=Indonesia&partner=China&year=2024&hs_code=1511&source=Trade%20Map');
        $chinaRes->assertOk();
        $this->assertEquals(850000.0, (float) $chinaRes->json('data.0.value_usd'));
    }

    public function test_viewer_attempting_api_write_gets_403_and_is_logged(): void
    {
        $viewer = User::where('email', 'viewer@kemenlu.go.id')->firstOrFail();
        $token = $viewer->createToken('test-viewer')->plainTextToken;

        $res = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/trade-data', [
                'reporter' => 'Indonesia',
                'partner' => 'Japan',
                'hs_code' => '2701',
                'year' => 2024,
                'trade_type' => 'export',
                'value_usd' => 999999,
                'source' => 'Trade Map',
            ]);

        $res->assertStatus(403);
        $this->assertTrue(AuditLog::where('user_id', $viewer->id)->where('action', 'api.unauthorized_attempt')->exists());
    }

    public function test_operator_can_issue_token_and_propose_revision_via_api(): void
    {
        $tokenRes = $this->postJson('/api/v1/auth/token', [
            'email' => 'operator@kemenlu.go.id',
            'password' => 'password123',
        ]);
        $tokenRes->assertOk();
        $token = $tokenRes->json('token');

        $record = TradeRecord::whereHas('product', fn ($q) => $q->where('hs_code', '2701'))
            ->whereHas('partner', fn ($q) => $q->where('name', 'Japan'))
            ->whereHas('dataSource', fn ($q) => $q->where('name', 'Trade Map'))
            ->where('year', 2024)
            ->where('trade_type', 'export')
            ->firstOrFail();

        $res = $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson("/api/v1/trade-data/{$record->id}", [
                'value_usd' => 765000,
                'expected_lock_version' => $record->lock_version,
                'change_notes' => 'Revisi API test',
            ]);

        $res->assertStatus(201)->assertJsonPath('data.status', 'pending_verification');
    }
}
