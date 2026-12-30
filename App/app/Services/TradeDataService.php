<?php

namespace App\Services;

use App\Exceptions\DuplicateTradeRecordException;
use App\Exceptions\OptimisticLockException;
use App\Models\Country;
use App\Models\DataSource;
use App\Models\Product;
use App\Models\RawImportRow;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TradeDataService
{
    public function __construct(private readonly AuditLogService $auditLog) {}

    public static function normalizeHsCode(string $hsCode): string
    {
        return ltrim(trim($hsCode), "'");
    }

    public static function normalizeTradeType(string $tradeType): string
    {
        $val = strtolower(trim($tradeType));

        return match ($val) {
            'ekspor', 'export', 'exp' => 'export',
            'impor', 'import', 'imp' => 'import',
            default => $val,
        };
    }

    public static function computeBusinessKeyHash(
        string $reporter,
        string $partner,
        string $hsCode,
        int $year,
        string $tradeType,
        string $source
    ): string {
        $payload = implode('|', [
            strtolower(trim($reporter)),
            strtolower(trim($partner)),
            self::normalizeHsCode($hsCode),
            $year,
            self::normalizeTradeType($tradeType),
            strtolower(trim($source)),
        ]);

        return hash('sha256', $payload);
    }

    public static function computeRowFingerprint(
        string $reporter,
        string $partner,
        string $hsCode,
        int $year,
        string $tradeType,
        string $source,
        float $valueUsd
    ): string {
        $biz = self::computeBusinessKeyHash($reporter, $partner, $hsCode, $year, $tradeType, $source);

        return hash('sha256', $biz.'|'.number_format($valueUsd, 2, '.', ''));
    }

    /**
     * Check whether an incoming trade row is: new, exact_duplicate, revision, or multi_source.
     */
    public function checkDuplicateOrConflict(array $data): array
    {
        $reporterName = trim((string) ($data['reporter'] ?? ''));
        $partnerName = trim((string) ($data['partner'] ?? ''));
        $hsCode = self::normalizeHsCode((string) ($data['hs_code'] ?? ''));
        $year = (int) ($data['year'] ?? 0);
        $tradeType = self::normalizeTradeType((string) ($data['trade_type'] ?? ''));
        $sourceName = trim((string) ($data['source'] ?? ''));
        $valueUsd = (float) ($data['value_usd'] ?? 0);

        $reporter = Country::whereRaw('LOWER(name) = ?', [strtolower($reporterName)])->first();
        $partner = Country::whereRaw('LOWER(name) = ?', [strtolower($partnerName)])->first();
        $product = Product::where('hs_code', $hsCode)->first();
        $source = DataSource::whereRaw('LOWER(name) = ?', [strtolower($sourceName)])->first();

        if (! $reporter || ! $partner || ! $product) {
            return [
                'classification' => 'new',
                'message' => 'Data baru — belum terdapat pada database.',
                'existing_record' => null,
            ];
        }

        // Check if same business key exists in the SAME source
        if ($source) {
            $sameSourceRecord = TradeRecord::with(['currentVersion', 'latestVersion'])
                ->where('reporter_country_id', $reporter->id)
                ->where('partner_country_id', $partner->id)
                ->where('product_id', $product->id)
                ->where('year', $year)
                ->where('trade_type', $tradeType)
                ->where('data_source_id', $source->id)
                ->first();

            if ($sameSourceRecord) {
                $fingerprint = self::computeRowFingerprint($reporterName, $partnerName, $hsCode, $year, $tradeType, $sourceName, $valueUsd);
                $matchingVersion = TradeRecordVersion::where('trade_record_id', $sameSourceRecord->id)
                    ->where('row_fingerprint', $fingerprint)
                    ->whereIn('status', [TradeRecordVersion::STATUS_APPROVED, TradeRecordVersion::STATUS_PENDING])
                    ->first();

                if ($matchingVersion) {
                    return [
                        'classification' => 'exact_duplicate',
                        'message' => 'Terdeteksi duplikasi persis (sama negara, produk, tahun, jenis, sumber, dan nilai USD).',
                        'existing_record_id' => $sameSourceRecord->id,
                        'existing_version_id' => $matchingVersion->id,
                        'existing_value_usd' => (float) $matchingVersion->value_usd,
                        'existing_status' => $matchingVersion->status,
                        'lock_version' => $sameSourceRecord->lock_version,
                    ];
                }

                $publishedVal = $sameSourceRecord->currentVersion?->value_usd ?? $sameSourceRecord->latestVersion?->value_usd;

                return [
                    'classification' => 'revision',
                    'message' => 'Kombinasi data sudah ada pada sumber ini dengan nilai berbeda — akan diajukan sebagai REVISI (versi baru).',
                    'existing_record_id' => $sameSourceRecord->id,
                    'existing_value_usd' => $publishedVal !== null ? (float) $publishedVal : null,
                    'lock_version' => $sameSourceRecord->lock_version,
                ];
            }
        }

        // Check if same entity exists in a DIFFERENT source
        $otherSourceCount = TradeRecord::where('reporter_country_id', $reporter->id)
            ->where('partner_country_id', $partner->id)
            ->where('product_id', $product->id)
            ->where('year', $year)
            ->where('trade_type', $tradeType)
            ->when($source, fn ($q) => $q->where('data_source_id', '!=', $source->id))
            ->count();

        if ($otherSourceCount > 0) {
            return [
                'classification' => 'multi_source',
                'message' => 'Data dari sumber berbeda — bukan duplikat, akan disimpan terpisah untuk perbandingan antar-sumber.',
                'other_source_count' => $otherSourceCount,
            ];
        }

        return [
            'classification' => 'new',
            'message' => 'Data baru — siap diajukan untuk verifikasi.',
            'existing_record' => null,
        ];
    }

    /**
     * Create a new trade record (v1) or propose a revision (vN+1) as pending_verification.
     * Supports optimistic locking via `expected_lock_version`.
     */
    public function createOrProposeRevision(array $data, User $operator, ?int $uploadBatchId = null): TradeRecordVersion
    {
        $reporterName = trim((string) $data['reporter']);
        $partnerName = trim((string) $data['partner']);
        $hsCode = self::normalizeHsCode((string) $data['hs_code']);
        $productName = trim((string) ($data['product_name'] ?? "HS Product {$hsCode}"));
        $year = (int) $data['year'];
        $tradeType = self::normalizeTradeType((string) $data['trade_type']);
        $sourceName = trim((string) $data['source']);
        $valueUsd = round((float) $data['value_usd'], 2);
        $changeNotes = trim((string) ($data['change_notes'] ?? '')) ?: null;
        $expectedLockVersion = isset($data['expected_lock_version']) ? (int) $data['expected_lock_version'] : null;

        if (! in_array($tradeType, ['export', 'import'], true)) {
            throw ValidationException::withMessages(['trade_type' => 'Jenis perdagangan harus export atau import.']);
        }

        if ($valueUsd < 0) {
            throw ValidationException::withMessages(['value_usd' => 'Nilai perdagangan tidak boleh negatif.']);
        }

        return DB::transaction(function () use (
            $reporterName, $partnerName, $hsCode, $productName, $year,
            $tradeType, $sourceName, $valueUsd, $changeNotes,
            $expectedLockVersion, $operator, $uploadBatchId
        ) {
            $reporter = Country::firstOrCreate(['name' => $reporterName]);
            $partner = Country::firstOrCreate(['name' => $partnerName]);
            $product = Product::firstOrCreate(
                ['hs_code' => $hsCode],
                ['name' => $productName, 'chapter' => substr($hsCode, 0, 2)]
            );
            $source = DataSource::firstOrCreate(
                ['name' => $sourceName],
                ['code' => Str::slug($sourceName, '_'), 'priority' => 50, 'is_active' => true]
            );

            $fingerprint = self::computeRowFingerprint($reporter->name, $partner->name, $product->hs_code, $year, $tradeType, $source->name, $valueUsd);
            $bizHash = self::computeBusinessKeyHash($reporter->name, $partner->name, $product->hs_code, $year, $tradeType, $source->name);

            $record = TradeRecord::where('reporter_country_id', $reporter->id)
                ->where('partner_country_id', $partner->id)
                ->where('product_id', $product->id)
                ->where('year', $year)
                ->where('trade_type', $tradeType)
                ->where('data_source_id', $source->id)
                ->lockForUpdate()
                ->first();

            if ($record) {
                // Optimistic Locking check (Solves Problem 4.2: concurrent edits by two operators)
                if ($expectedLockVersion !== null && (int) $record->lock_version !== $expectedLockVersion) {
                    $this->auditLog->record($operator, 'trade_record.concurrent_conflict', $record, [
                        'expected_lock_version' => $expectedLockVersion,
                        'actual_lock_version' => $record->lock_version,
                    ], [
                        'attempted_value_usd' => $valueUsd,
                    ]);

                    throw new OptimisticLockException(
                        "Konflik pembaruan konkuren terdeteksi (expected lock_version={$expectedLockVersion}, current={$record->lock_version}). Operator lain baru saja memperbarui data ini.",
                        (int) $record->lock_version,
                        $expectedLockVersion
                    );
                }

                // Exact duplicate check (against active approved/pending versions)
                $dup = TradeRecordVersion::where('trade_record_id', $record->id)
                    ->where('row_fingerprint', $fingerprint)
                    ->whereIn('status', [TradeRecordVersion::STATUS_APPROVED, TradeRecordVersion::STATUS_PENDING])
                    ->first();

                if ($dup) {
                    $this->auditLog->record($operator, 'trade_record.duplicate_blocked', $record, null, [
                        'value_usd' => $valueUsd,
                        'duplicate_of_version_id' => $dup->id,
                    ]);

                    throw new DuplicateTradeRecordException(
                        "Data identik (USD ".number_format($valueUsd, 2).") sudah tercatat sebagai versi #{$dup->version_number} berstatus {$dup->statusLabel()}.",
                        $record->id,
                        $dup->id
                    );
                }

                $nextVersionNumber = (int) TradeRecordVersion::where('trade_record_id', $record->id)->max('version_number') + 1;

                $version = TradeRecordVersion::create([
                    'trade_record_id' => $record->id,
                    'version_number' => $nextVersionNumber,
                    'value_usd' => $valueUsd,
                    'status' => TradeRecordVersion::STATUS_PENDING,
                    'change_type' => 'revision',
                    'change_notes' => $changeNotes ?? "Usulan revisi nilai ke USD ".number_format($valueUsd, 2),
                    'submitted_by' => $operator->id,
                    'submitted_at' => now(),
                    'upload_batch_id' => $uploadBatchId,
                    'row_fingerprint' => $fingerprint,
                    'is_published' => false,
                ]);

                // Bump lock_version without replacing current_version_id!
                $oldLock = $record->lock_version;
                $record->update(['lock_version' => $oldLock + 1]);

                RawImportRow::create([
                    'upload_batch_id' => $uploadBatchId,
                    'reporter_name' => $reporter->name,
                    'partner_name' => $partner->name,
                    'hs_code' => $product->hs_code,
                    'year' => $year,
                    'trade_type' => $tradeType,
                    'value_usd' => $valueUsd,
                    'source_name' => $source->name,
                    'row_fingerprint' => $fingerprint,
                    'business_key_hash' => $bizHash,
                    'classification' => 'revision',
                    'linked_version_id' => $version->id,
                ]);

                $this->auditLog->record($operator, 'trade_record.revision_proposed', $version, [
                    'published_value_usd' => $record->currentVersion?->value_usd,
                    'lock_version' => $oldLock,
                ], [
                    'version_number' => $nextVersionNumber,
                    'proposed_value_usd' => $valueUsd,
                    'status' => TradeRecordVersion::STATUS_PENDING,
                    'lock_version' => $oldLock + 1,
                ]);

                return $version;
            }

            // New trade record
            $hasOtherSource = TradeRecord::where('reporter_country_id', $reporter->id)
                ->where('partner_country_id', $partner->id)
                ->where('product_id', $product->id)
                ->where('year', $year)
                ->where('trade_type', $tradeType)
                ->exists();

            $record = TradeRecord::create([
                'reporter_country_id' => $reporter->id,
                'partner_country_id' => $partner->id,
                'product_id' => $product->id,
                'year' => $year,
                'trade_type' => $tradeType,
                'data_source_id' => $source->id,
                'lock_version' => 1,
            ]);

            $version = TradeRecordVersion::create([
                'trade_record_id' => $record->id,
                'version_number' => 1,
                'value_usd' => $valueUsd,
                'status' => TradeRecordVersion::STATUS_PENDING,
                'change_type' => 'initial',
                'change_notes' => $changeNotes ?? 'Pengajuan data baru',
                'submitted_by' => $operator->id,
                'submitted_at' => now(),
                'upload_batch_id' => $uploadBatchId,
                'row_fingerprint' => $fingerprint,
                'is_published' => false,
            ]);

            RawImportRow::create([
                'upload_batch_id' => $uploadBatchId,
                'reporter_name' => $reporter->name,
                'partner_name' => $partner->name,
                'hs_code' => $product->hs_code,
                'year' => $year,
                'trade_type' => $tradeType,
                'value_usd' => $valueUsd,
                'source_name' => $source->name,
                'row_fingerprint' => $fingerprint,
                'business_key_hash' => $bizHash,
                'classification' => $hasOtherSource ? 'multi_source' : 'new',
                'linked_version_id' => $version->id,
            ]);

            $this->auditLog->record($operator, 'trade_record.created', $version, null, [
                'trade_record_id' => $record->id,
                'reporter' => $reporter->name,
                'partner' => $partner->name,
                'hs_code' => $product->hs_code,
                'year' => $year,
                'trade_type' => $tradeType,
                'source' => $source->name,
                'value_usd' => $valueUsd,
                'status' => TradeRecordVersion::STATUS_PENDING,
                'classification' => $hasOtherSource ? 'multi_source' : 'new',
            ]);

            return $version;
        });
    }

    /**
     * Propose a revision directly against an existing TradeRecord with optimistic locking.
     */
    public function proposeRevision(TradeRecord $record, float $newValueUsd, int $expectedLockVersion, User $operator, ?string $notes = null): TradeRecordVersion
    {
        $record->loadMissing(['reporter', 'partner', 'product', 'dataSource']);

        return $this->createOrProposeRevision([
            'reporter' => $record->reporter->name,
            'partner' => $record->partner->name,
            'hs_code' => $record->product->hs_code,
            'product_name' => $record->product->name,
            'year' => $record->year,
            'trade_type' => $record->trade_type,
            'source' => $record->dataSource->name,
            'value_usd' => $newValueUsd,
            'change_notes' => $notes,
            'expected_lock_version' => $expectedLockVersion,
        ], $operator);
    }

    /**
     * Resubmit a rejected version with corrected value/notes.
     */
    public function resubmitRejected(TradeRecordVersion $rejectedVersion, float $valueUsd, User $operator, ?string $notes = null): TradeRecordVersion
    {
        if ($rejectedVersion->status !== TradeRecordVersion::STATUS_REJECTED) {
            throw ValidationException::withMessages(['version' => 'Hanya data berstatus Rejected yang dapat diajukan ulang.']);
        }

        return DB::transaction(function () use ($rejectedVersion, $valueUsd, $operator, $notes) {
            $record = TradeRecord::with(['reporter', 'partner', 'product', 'dataSource'])
                ->lockForUpdate()
                ->findOrFail($rejectedVersion->trade_record_id);

            $valueUsd = round($valueUsd, 2);
            $nextVer = (int) TradeRecordVersion::where('trade_record_id', $record->id)->max('version_number') + 1;

            $fingerprint = self::computeRowFingerprint(
                $record->reporter->name,
                $record->partner->name,
                $record->product->hs_code,
                $record->year,
                $record->trade_type,
                $record->dataSource->name,
                $valueUsd
            );

            $newVersion = TradeRecordVersion::create([
                'trade_record_id' => $record->id,
                'version_number' => $nextVer,
                'value_usd' => $valueUsd,
                'status' => TradeRecordVersion::STATUS_PENDING,
                'change_type' => 'resubmission',
                'change_notes' => $notes ?: "Perbaikan & pengajuan ulang atas versi #{$rejectedVersion->version_number}",
                'submitted_by' => $operator->id,
                'submitted_at' => now(),
                'row_fingerprint' => $fingerprint,
                'is_published' => false,
            ]);

            $record->update(['lock_version' => $record->lock_version + 1]);

            $this->auditLog->record($operator, 'trade_record.resubmitted', $newVersion, [
                'rejected_version_id' => $rejectedVersion->id,
                'rejected_value_usd' => (float) $rejectedVersion->value_usd,
                'rejection_reason' => $rejectedVersion->rejection_reason,
            ], [
                'version_number' => $nextVer,
                'value_usd' => $valueUsd,
                'status' => TradeRecordVersion::STATUS_PENDING,
            ]);

            return $newVersion;
        });
    }
}
