<?php

namespace Tests\Feature;

use App\Models\TradeRecord;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\PdfSampleDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        $this->seed(PdfSampleDataSeeder::class);
    }

    public function test_all_blade_views_render_200_for_authorized_roles(): void
    {
        $operator = User::where('email', 'operator@kemenlu.go.id')->firstOrFail();
        $verifikator = User::where('email', 'verifikator@kemenlu.go.id')->firstOrFail();
        $viewer = User::where('email', 'viewer@kemenlu.go.id')->firstOrFail();
        $record = TradeRecord::firstOrFail();

        // Guest login page
        $this->get('/login')->assertOk();

        // Shared authenticated pages (Viewer)
        foreach (['/dashboard', '/trade-data', "/trade-data/{$record->id}/history", '/simulations', '/ai-assistant', '/api-docs'] as $url) {
            $this->actingAs($viewer)->get($url)->assertOk();
        }

        // SQL Explorer for all 5 required queries
        foreach ([1, 2, 3, 4, 5] as $qId) {
            $this->actingAs($viewer)->get("/sql-explorer?query_id={$qId}")->assertOk();
        }

        // Operator pages
        foreach (['/trade-data/create', "/trade-data/{$record->id}/revise", '/upload', '/audit-logs'] as $url) {
            $this->actingAs($operator)->get($url)->assertOk();
        }

        // Verifikator pages
        foreach (['/verification', '/audit-logs'] as $url) {
            $this->actingAs($verifikator)->get($url)->assertOk();
        }
    }
}
