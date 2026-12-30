<?php

namespace App\Services;

use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VerificationService
{
    public function __construct(private readonly AuditLogService $auditLog) {}

    public function approve(TradeRecordVersion $version, User $verifikator, ?string $notes = null, bool $invalidateCache = true): TradeRecordVersion
    {
        if (! $verifikator->isVerifikator()) {
            $this->auditLog->record($verifikator, 'verification.unauthorized_approve', $version);
            throw new AuthorizationException('Hanya Verifikator yang berhak menyetujui data.');
        }

        if ((int) $version->submitted_by === (int) $verifikator->id) {
            $this->auditLog->record($verifikator, 'verification.self_approve_blocked', $version);
            throw new AuthorizationException('Pemisahan tugas: pengguna tidak diperbolehkan menyetujui data yang diajukan sendiri.');
        }

        if ($version->status !== TradeRecordVersion::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'status' => "Versi ini tidak dapat disetujui karena berstatus {$version->statusLabel()}.",
            ]);
        }

        $approved = DB::transaction(function () use ($version, $verifikator, $notes) {
            $record = TradeRecord::lockForUpdate()->findOrFail($version->trade_record_id);

            $previousPublished = TradeRecordVersion::where('trade_record_id', $record->id)
                ->where('is_published', true)
                ->where('id', '!=', $version->id)
                ->get();

            $oldValue = $previousPublished->first()?->value_usd;

            foreach ($previousPublished as $prev) {
                $prev->update([
                    'status' => TradeRecordVersion::STATUS_SUPERSEDED,
                    'is_published' => false,
                ]);
            }

            $version->update([
                'status' => TradeRecordVersion::STATUS_APPROVED,
                'is_published' => true,
                'verified_by' => $verifikator->id,
                'verified_at' => now(),
                'rejection_reason' => null,
                'change_notes' => $notes ? trim(($version->change_notes ? $version->change_notes.' | ' : '').'Verifikator: '.$notes) : $version->change_notes,
            ]);

            $record->update([
                'current_version_id' => $version->id,
                'lock_version' => $record->lock_version + 1,
            ]);

            $this->auditLog->record($verifikator, 'trade_record.approved', $version, [
                'status' => TradeRecordVersion::STATUS_PENDING,
                'previous_published_value_usd' => $oldValue !== null ? (float) $oldValue : null,
            ], [
                'status' => TradeRecordVersion::STATUS_APPROVED,
                'is_published' => true,
                'new_published_value_usd' => (float) $version->value_usd,
                'version_number' => $version->version_number,
                'cache_invalidated' => true,
            ]);

            return $version->fresh(['tradeRecord', 'submitter', 'verifier']);
        });

        // Immediately invalidate Dashboard cache (Solves Problem 4.5!)
        if ($invalidateCache) {
            DashboardService::invalidateCache();
        }

        return $approved;
    }

    public function bulkApprove(array $versionIds, User $verifikator, ?string $notes = null): array
    {
        if (! $verifikator->isVerifikator()) {
            $this->auditLog->record($verifikator, 'verification.unauthorized_bulk_approve', null, null, [
                'version_ids' => $versionIds,
            ]);
            throw new AuthorizationException('Hanya Verifikator yang berhak menyetujui data.');
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $versionIds), fn (int $id) => $id > 0)));
        if (empty($ids)) {
            throw ValidationException::withMessages([
                'version_ids' => 'Pilih minimal satu data untuk disetujui.',
            ]);
        }

        $versions = TradeRecordVersion::whereIn('id', $ids)
            ->orderBy('version_number')
            ->get()
            ->keyBy('id');

        $orderedIds = $versions->keys()->all();
        $missingIds = array_diff($ids, $orderedIds);

        $processedIds = [];
        $skipped = [];

        foreach ($orderedIds as $id) {
            $version = $versions->get($id);

            if ($version->status !== TradeRecordVersion::STATUS_PENDING) {
                $skipped[] = [
                    'id' => $id,
                    'reason' => "Status saat ini: {$version->statusLabel()}.",
                ];
                continue;
            }

            if ((int) $version->submitted_by === (int) $verifikator->id) {
                $this->auditLog->record($verifikator, 'verification.self_approve_blocked', $version);
                $skipped[] = [
                    'id' => $id,
                    'reason' => 'Pemisahan tugas: tidak boleh menyetujui pengajuan sendiri.',
                ];
                continue;
            }

            $this->approve($version, $verifikator, $notes, invalidateCache: false);
            $processedIds[] = $id;
        }

        foreach ($missingIds as $missingId) {
            $skipped[] = [
                'id' => $missingId,
                'reason' => 'Data versi tidak ditemukan.',
            ];
        }

        if (count($processedIds) > 0) {
            DashboardService::invalidateCache();
            $this->auditLog->record($verifikator, 'trade_record.bulk_approved', null, null, [
                'approved_ids' => $processedIds,
                'approved_count' => count($processedIds),
                'skipped' => $skipped,
                'notes' => $notes,
                'cache_invalidated' => true,
            ]);
        }

        return [
            'approved_count' => count($processedIds),
            'approved_ids' => $processedIds,
            'skipped_count' => count($skipped),
            'skipped' => $skipped,
        ];
    }

    public function bulkReject(array $versionIds, User $verifikator, string $reason): array
    {
        if (! $verifikator->isVerifikator()) {
            $this->auditLog->record($verifikator, 'verification.unauthorized_bulk_reject', null, null, [
                'version_ids' => $versionIds,
            ]);
            throw new AuthorizationException('Hanya Verifikator yang berhak menolak data.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'Verifikator wajib memberikan alasan penolakan.',
            ]);
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $versionIds), fn (int $id) => $id > 0)));
        if (empty($ids)) {
            throw ValidationException::withMessages([
                'version_ids' => 'Pilih minimal satu data untuk ditolak.',
            ]);
        }

        $versions = TradeRecordVersion::whereIn('id', $ids)->get()->keyBy('id');

        $processedIds = [];
        $skipped = [];

        foreach ($ids as $id) {
            $version = $versions->get($id);

            if (! $version) {
                $skipped[] = [
                    'id' => $id,
                    'reason' => 'Data versi tidak ditemukan.',
                ];
                continue;
            }

            if ($version->status !== TradeRecordVersion::STATUS_PENDING) {
                $skipped[] = [
                    'id' => $id,
                    'reason' => "Status saat ini: {$version->statusLabel()}.",
                ];
                continue;
            }

            if ((int) $version->submitted_by === (int) $verifikator->id) {
                $skipped[] = [
                    'id' => $id,
                    'reason' => 'Pemisahan tugas: tidak boleh menolak pengajuan sendiri.',
                ];
                continue;
            }

            $this->reject($version, $verifikator, $reason);
            $processedIds[] = $id;
        }

        if (count($processedIds) > 0) {
            $this->auditLog->record($verifikator, 'trade_record.bulk_rejected', null, null, [
                'rejected_ids' => $processedIds,
                'rejected_count' => count($processedIds),
                'skipped' => $skipped,
                'rejection_reason' => $reason,
            ]);
        }

        return [
            'rejected_count' => count($processedIds),
            'rejected_ids' => $processedIds,
            'skipped_count' => count($skipped),
            'skipped' => $skipped,
        ];
    }

    public function reject(TradeRecordVersion $version, User $verifikator, string $reason): TradeRecordVersion
    {
        if (! $verifikator->isVerifikator()) {
            $this->auditLog->record($verifikator, 'verification.unauthorized_reject', $version);
            throw new AuthorizationException('Hanya Verifikator yang berhak menolak data.');
        }

        if ((int) $version->submitted_by === (int) $verifikator->id) {
            throw new AuthorizationException('Pengguna tidak diperbolehkan memverifikasi data yang diajukan sendiri.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'Verifikator wajib memberikan alasan penolakan.',
            ]);
        }

        if ($version->status !== TradeRecordVersion::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'status' => "Versi ini tidak dapat ditolak karena berstatus {$version->statusLabel()}.",
            ]);
        }

        return DB::transaction(function () use ($version, $verifikator, $reason) {
            $version->update([
                'status' => TradeRecordVersion::STATUS_REJECTED,
                'is_published' => false,
                'verified_by' => $verifikator->id,
                'verified_at' => now(),
                'rejection_reason' => $reason,
            ]);

            $this->auditLog->record($verifikator, 'trade_record.rejected', $version, [
                'status' => TradeRecordVersion::STATUS_PENDING,
            ], [
                'status' => TradeRecordVersion::STATUS_REJECTED,
                'rejection_reason' => $reason,
                'value_usd' => (float) $version->value_usd,
            ]);

            return $version->fresh(['tradeRecord', 'submitter', 'verifier']);
        });
    }
}
