<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use Database\Seeders\DatasetImportSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\PdfSampleDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacAndVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        $this->seed(PdfSampleDataSeeder::class);
    }

    public function test_operator_cannot_access_verification_or_approve_own_submission(): void
    {
        $operator = User::where('email', 'operator@kemenlu.go.id')->firstOrFail();
        $pending = TradeRecordVersion::where('status', 'pending_verification')->firstOrFail();

        $this->actingAs($operator)->get('/verification')->assertForbidden();
        $this->actingAs($operator)->post("/verification/{$pending->id}/approve")->assertForbidden();

        $this->assertTrue(AuditLog::where('user_id', $operator->id)->where('action', 'web.unauthorized_attempt')->exists());
    }

    public function test_viewer_cannot_create_or_revise_trade_data(): void
    {
        $viewer = User::where('email', 'viewer@kemenlu.go.id')->firstOrFail();
        $record = TradeRecord::firstOrFail();

        $this->actingAs($viewer)->get('/trade-data/create')->assertForbidden();
        $this->actingAs($viewer)->get('/upload')->assertForbidden();
        $this->actingAs($viewer)->get("/trade-data/{$record->id}/revise")->assertForbidden();
        $this->actingAs($viewer)->post('/trade-data', [
            'reporter' => 'Indonesia',
            'partner' => 'China',
            'hs_code' => '1511',
            'year' => 2024,
            'trade_type' => 'export',
            'value_usd' => 999999,
            'source' => 'Trade Map',
        ])->assertForbidden();
    }

    public function test_revision_does_not_overwrite_published_value_until_approved(): void
    {
        $verifikator = User::where('email', 'verifikator@kemenlu.go.id')->firstOrFail();

        // PDF ID 1 (850,000 published) has PDF ID 8 (880,000 pending_verification)
        $record = TradeRecord::whereHas('product', fn ($q) => $q->where('hs_code', '1511'))
            ->whereHas('partner', fn ($q) => $q->where('name', 'China'))
            ->whereHas('dataSource', fn ($q) => $q->where('name', 'Trade Map'))
            ->where('year', 2024)
            ->where('trade_type', 'export')
            ->firstOrFail();

        $this->assertEquals(850000.00, (float) $record->currentVersion->value_usd);

        $pendingV2 = TradeRecordVersion::where('trade_record_id', $record->id)
            ->where('version_number', 2)
            ->where('status', 'pending_verification')
            ->firstOrFail();

        // Approve v2
        $this->actingAs($verifikator)
            ->post("/verification/{$pendingV2->id}/approve", ['notes' => 'Terverifikasi Q4'])
            ->assertRedirect();

        $record->refresh();
        $this->assertEquals(880000.00, (float) $record->currentVersion->value_usd);
        $this->assertEquals('superseded', TradeRecordVersion::where('trade_record_id', $record->id)->where('version_number', 1)->value('status'));
        $this->assertEquals('approved', $pendingV2->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'trade_record.approved')->where('auditable_id', $pendingV2->id)->exists());
    }

    public function test_verifikator_must_provide_rejection_reason_and_operator_can_resubmit(): void
    {
        $verifikator = User::where('email', 'verifikator@kemenlu.go.id')->firstOrFail();
        $operator = User::where('email', 'operator@kemenlu.go.id')->firstOrFail();

        $pending = TradeRecordVersion::where('status', 'pending_verification')
            ->where('submitted_by', '!=', $verifikator->id)
            ->firstOrFail();

        // Reject without reason fails validation
        $this->actingAs($verifikator)
            ->post("/verification/{$pending->id}/reject", ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');

        // Reject with reason succeeds
        $this->actingAs($verifikator)
            ->post("/verification/{$pending->id}/reject", ['rejection_reason' => 'Tidak sesuai laporan resmi Bea Cukai.'])
            ->assertRedirect();

        $this->assertEquals('rejected', $pending->fresh()->status);
        $this->assertEquals('Tidak sesuai laporan resmi Bea Cukai.', $pending->fresh()->rejection_reason);

        // Operator resubmits corrected version
        $this->actingAs($operator)
            ->post("/trade-data/versions/{$pending->id}/resubmit", [
                'value_usd' => 875000,
                'change_notes' => 'Sudah dikoreksi sesuai dokumen Bea Cukai.',
            ])
            ->assertRedirect();

        $resub = TradeRecordVersion::where('trade_record_id', $pending->trade_record_id)
            ->where('change_type', 'resubmission')
            ->first();

        $this->assertNotNull($resub);
        $this->assertEquals(875000.00, (float) $resub->value_usd);
        $this->assertEquals('pending_verification', $resub->status);
    }

    public function test_verifikator_cannot_approve_own_submission(): void
    {
        $verifikator = User::where('email', 'verifikator@kemenlu.go.id')->firstOrFail();
        $record = TradeRecord::firstOrFail();

        $ownSubmission = TradeRecordVersion::create([
            'trade_record_id' => $record->id,
            'version_number' => 99,
            'value_usd' => 123456,
            'status' => 'pending_verification',
            'change_type' => 'revision',
            'submitted_by' => $verifikator->id,
            'submitted_at' => now(),
            'row_fingerprint' => hash('sha256', 'own-sub-test'),
            'is_published' => false,
        ]);

        $this->actingAs($verifikator)
            ->post("/verification/{$ownSubmission->id}/approve")
            ->assertSessionHasErrors('verification');

        $this->assertEquals('pending_verification', $ownSubmission->fresh()->status);
    }

    public function test_verifikator_can_bulk_approve_pending_versions_and_skips_self_submitted(): void
    {
        $verifikator = User::where('email', 'verifikator@kemenlu.go.id')->firstOrFail();
        $pendingIds = TradeRecordVersion::where('status', 'pending_verification')
            ->where('submitted_by', '!=', $verifikator->id)
            ->pluck('id')
            ->all();

        $this->assertGreaterThanOrEqual(2, count($pendingIds));

        $record = TradeRecord::firstOrFail();
        $ownSubmission = TradeRecordVersion::create([
            'trade_record_id' => $record->id,
            'version_number' => 98,
            'value_usd' => 55555,
            'status' => 'pending_verification',
            'change_type' => 'revision',
            'submitted_by' => $verifikator->id,
            'submitted_at' => now(),
            'row_fingerprint' => hash('sha256', 'bulk-own-sub-test'),
            'is_published' => false,
        ]);

        $cacheVerBefore = \App\Services\DashboardService::getCacheVersion();

        $this->actingAs($verifikator)
            ->post('/verification/bulk-approve', [
                'version_ids' => array_merge($pendingIds, [$ownSubmission->id]),
                'notes' => 'Disetujui massal Q4',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        foreach ($pendingIds as $id) {
            $v = TradeRecordVersion::findOrFail($id);
            $this->assertEquals('approved', $v->status);
            $this->assertTrue($v->is_published);
            $this->assertEquals($v->id, $v->tradeRecord->current_version_id);
        }

        // Self-submitted must be skipped
        $this->assertEquals('pending_verification', $ownSubmission->fresh()->status);

        // Dashboard cache invalidated exactly ONCE
        $this->assertEquals($cacheVerBefore + 1, \App\Services\DashboardService::getCacheVersion());

        // Summary audit log exists
        $this->assertTrue(AuditLog::where('user_id', $verifikator->id)->where('action', 'trade_record.bulk_approved')->exists());
    }

    public function test_verifikator_can_bulk_reject_pending_versions_with_mandatory_reason(): void
    {
        $verifikator = User::where('email', 'verifikator@kemenlu.go.id')->firstOrFail();
        $pendingIds = TradeRecordVersion::where('status', 'pending_verification')
            ->where('submitted_by', '!=', $verifikator->id)
            ->pluck('id')
            ->all();

        // Missing reason -> validation error
        $this->actingAs($verifikator)
            ->post('/verification/bulk-reject', [
                'version_ids' => $pendingIds,
                'rejection_reason' => '',
            ])
            ->assertSessionHasErrors('rejection_reason');

        // Valid reason -> all rejected
        $this->actingAs($verifikator)
            ->post('/verification/bulk-reject', [
                'version_ids' => $pendingIds,
                'rejection_reason' => 'Nilai batch perlu diverifikasi ulang dengan dokumen pabean.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        foreach ($pendingIds as $id) {
            $v = TradeRecordVersion::findOrFail($id);
            $this->assertEquals('rejected', $v->status);
            $this->assertFalse($v->is_published);
            $this->assertEquals('Nilai batch perlu diverifikasi ulang dengan dokumen pabean.', $v->rejection_reason);
        }

        $this->assertTrue(AuditLog::where('user_id', $verifikator->id)->where('action', 'trade_record.bulk_rejected')->exists());
    }

    public function test_operator_and_viewer_cannot_access_bulk_verification_web_or_api(): void
    {
        $operator = User::where('email', 'operator@kemenlu.go.id')->firstOrFail();
        $viewer = User::where('email', 'viewer@kemenlu.go.id')->firstOrFail();
        $pendingId = TradeRecordVersion::where('status', 'pending_verification')->value('id');

        foreach ([$operator, $viewer] as $user) {
            $this->actingAs($user)->post('/verification/bulk-approve', ['version_ids' => [$pendingId]])->assertForbidden();
            $this->actingAs($user)->post('/verification/bulk-reject', [
                'version_ids' => [$pendingId],
                'rejection_reason' => 'Unauthorized test',
            ])->assertForbidden();

            $token = $user->createToken('test-bulk-unauth')->plainTextToken;
            $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson('/api/v1/verification/bulk-approve', ['version_ids' => [$pendingId]])
                ->assertForbidden();
            $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson('/api/v1/verification/bulk-reject', [
                    'version_ids' => [$pendingId],
                    'rejection_reason' => 'Unauthorized test',
                ])
                ->assertForbidden();
        }
    }

    public function test_verifikator_can_bulk_verify_via_api(): void
    {
        $verifikator = User::where('email', 'verifikator@kemenlu.go.id')->firstOrFail();
        $token = $verifikator->createToken('verif-bulk')->plainTextToken;
        $pendingIds = TradeRecordVersion::where('status', 'pending_verification')
            ->where('submitted_by', '!=', $verifikator->id)
            ->pluck('id')
            ->all();

        $approveId = [$pendingIds[0]];
        $rejectIds = array_slice($pendingIds, 1);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/verification/bulk-approve', [
                'version_ids' => $approveId,
                'notes' => 'API bulk approve',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.approved_count', 1);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/verification/bulk-reject', [
                'version_ids' => $rejectIds,
                'rejection_reason' => 'API bulk reject reason valid',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.rejected_count', count($rejectIds));
    }
}
