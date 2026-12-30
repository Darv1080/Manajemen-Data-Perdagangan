<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Country;
use App\Models\DataSource;
use App\Models\Product;
use App\Models\RawImportRow;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\UploadBatch;
use App\Models\User;
use Illuminate\Database\Seeder;

class PdfSampleDataSeeder extends Seeder
{
    public static function businessKeyHash(string $reporter, string $partner, string $hsCode, int $year, string $tradeType, string $source): string
    {
        return hash('sha256', strtolower(trim($reporter)).'|'.strtolower(trim($partner)).'|'.trim($hsCode).'|'.$year.'|'.strtolower(trim($tradeType)).'|'.strtolower(trim($source)));
    }

    public static function rowFingerprint(string $reporter, string $partner, string $hsCode, int $year, string $tradeType, string $source, float $valueUsd): string
    {
        return hash('sha256', self::businessKeyHash($reporter, $partner, $hsCode, $year, $tradeType, $source).'|'.number_format($valueUsd, 2, '.', ''));
    }

    public function run(): void
    {
        $operator = User::where('email', 'operator@kemenlu.go.id')->firstOrFail();
        $operator2 = User::where('email', 'operator2@kemenlu.go.id')->firstOrFail();
        $verifikator = User::where('email', 'verifikator@kemenlu.go.id')->firstOrFail();

        $batch = UploadBatch::create([
            'uploaded_by' => $operator->id,
            'filename' => 'pdf_sample_data_awal.csv',
            'file_hash' => hash('sha256', 'pdf_sample_data_awal_kemenlu_2027'),
            'format' => 'standard_csv',
            'total_rows' => 8,
            'valid_rows' => 6,
            'duplicate_rows' => 1,
            'revision_rows' => 1,
            'invalid_rows' => 0,
            'status' => 'committed',
            'validation_summary' => [
                'note' => 'Data awal 8 baris persis sesuai tabel soal PDF Technical Test Kemenlu 2027.',
                'pdf_id_2' => 'Terdeteksi sebagai exact duplicate dari ID 1 (tidak digandakan ke tabel transaksi).',
                'pdf_id_3' => 'Sumber berbeda (UN Comtrade) — disimpan sebagai entitas terpisah untuk rekonsiliasi.',
                'pdf_id_8' => 'Usulan revisi atas ID 1 — disimpan sebagai versi 2 berstatus Pending Verification.',
            ],
        ]);

        // Helper closure for clean record creation
        $countries = Country::pluck('id', 'name');
        $products = Product::pluck('id', 'hs_code');
        $sources = DataSource::pluck('id', 'name');

        $createRecord = function (
            string $reporter,
            string $partner,
            string $hsCode,
            int $year,
            string $tradeType,
            float $valueUsd,
            string $sourceName,
            string $status,
            User $submitter,
            ?User $approver,
            int $versionNumber = 1,
            string $changeType = 'initial',
            ?string $changeNotes = null,
            ?string $rejectionReason = null,
            ?int $batchId = null,
            ?string $submittedAt = null,
            ?string $verifiedAt = null
        ) use ($countries, $products, $sources) {
            $record = TradeRecord::firstOrCreate(
                [
                    'reporter_country_id' => $countries[$reporter],
                    'partner_country_id' => $countries[$partner],
                    'product_id' => $products[$hsCode],
                    'year' => $year,
                    'trade_type' => $tradeType,
                    'data_source_id' => $sources[$sourceName],
                ],
                ['lock_version' => 1]
            );

            $isPublished = $status === TradeRecordVersion::STATUS_APPROVED;

            $version = TradeRecordVersion::create([
                'trade_record_id' => $record->id,
                'version_number' => $versionNumber,
                'value_usd' => $valueUsd,
                'status' => $status,
                'change_type' => $changeType,
                'change_notes' => $changeNotes,
                'submitted_by' => $submitter->id,
                'submitted_at' => $submittedAt ? now()->parse($submittedAt) : now()->subDays(10),
                'verified_by' => $approver?->id,
                'verified_at' => $verifiedAt ? now()->parse($verifiedAt) : ($approver ? now()->subDays(8) : null),
                'rejection_reason' => $rejectionReason,
                'upload_batch_id' => $batchId,
                'row_fingerprint' => self::rowFingerprint($reporter, $partner, $hsCode, $year, $tradeType, $sourceName, $valueUsd),
                'is_published' => $isPublished,
            ]);

            if ($isPublished) {
                $record->update([
                    'current_version_id' => $version->id,
                    'lock_version' => max($record->lock_version, $versionNumber),
                ]);
            }

            return [$record, $version];
        };

        $insertRaw = function (int $rowNum, string $reporter, string $partner, string $hsCode, int $year, string $tradeType, float $valueUsd, string $sourceName, string $classification, ?int $linkedVersionId, ?array $errors = null) use ($batch) {
            return RawImportRow::create([
                'upload_batch_id' => $batch->id,
                'source_row_number' => $rowNum,
                'reporter_name' => $reporter,
                'partner_name' => $partner,
                'hs_code' => $hsCode,
                'year' => $year,
                'trade_type' => $tradeType,
                'value_usd' => $valueUsd,
                'source_name' => $sourceName,
                'row_fingerprint' => self::rowFingerprint($reporter, $partner, $hsCode, $year, $tradeType, $sourceName, $valueUsd),
                'business_key_hash' => self::businessKeyHash($reporter, $partner, $hsCode, $year, $tradeType, $sourceName),
                'classification' => $classification,
                'validation_errors' => $errors,
                'linked_version_id' => $linkedVersionId,
            ]);
        };

        // --- EXACT 8 ROWS FROM PDF ---
        // PDF ID 1: Indonesia -> China, 1511, 2024, Export, 850000, Trade Map (Published v1)
        [$rec1, $v1] = $createRecord('Indonesia', 'China', '1511', 2024, 'export', 850000, 'Trade Map', TradeRecordVersion::STATUS_APPROVED, $operator, $verifikator, 1, 'initial', 'Data awal ekspor HS 1511 ke China 2024 (PDF ID 1)', null, $batch->id, '2026-10-01 09:00:00', '2026-10-01 11:00:00');
        $insertRaw(1, 'Indonesia', 'China', '1511', 2024, 'export', 850000, 'Trade Map', 'new', $v1->id);

        // PDF ID 2: EXACT DUPLICATE of ID 1 (NOT inserted into trade_records!)
        $insertRaw(2, 'Indonesia', 'China', '1511', 2024, 'export', 850000, 'Trade Map', 'exact_duplicate', $v1->id, ['Pengiriman ulang identik dengan baris #1 (PDF ID 2). Diblokir agar tidak terjadi penghitungan ganda.']);

        // PDF ID 3: Multi-source UN Comtrade (870000) — separate record!
        [$rec3, $v3] = $createRecord('Indonesia', 'China', '1511', 2024, 'export', 870000, 'UN Comtrade', TradeRecordVersion::STATUS_APPROVED, $operator, $verifikator, 1, 'initial', 'Data pembanding dari UN Comtrade (PDF ID 3)', null, $batch->id, '2026-10-02 09:15:00', '2026-10-02 10:30:00');
        $insertRaw(3, 'Indonesia', 'China', '1511', 2024, 'export', 870000, 'UN Comtrade', 'multi_source', $v3->id);

        // PDF ID 4: Indonesia -> Japan, 2701, 2024, Export, 750000, Trade Map
        [$rec4, $v4] = $createRecord('Indonesia', 'Japan', '2701', 2024, 'export', 750000, 'Trade Map', TradeRecordVersion::STATUS_APPROVED, $operator, $verifikator, 1, 'initial', 'Data awal ekspor HS 2701 ke Jepang 2024 (PDF ID 4)', null, $batch->id, '2026-10-03 08:30:00', '2026-10-03 10:00:00');
        $insertRaw(4, 'Indonesia', 'Japan', '2701', 2024, 'export', 750000, 'Trade Map', 'new', $v4->id);

        // PDF ID 5: Indonesia -> Japan, 2701, 2024, Import, 150000, Trade Map
        [$rec5, $v5] = $createRecord('Indonesia', 'Japan', '2701', 2024, 'import', 150000, 'Trade Map', TradeRecordVersion::STATUS_APPROVED, $operator, $verifikator, 1, 'initial', 'Data awal impor HS 2701 dari Jepang 2024 (PDF ID 5)', null, $batch->id, '2026-10-03 08:35:00', '2026-10-03 10:05:00');
        $insertRaw(5, 'Indonesia', 'Japan', '2701', 2024, 'import', 150000, 'Trade Map', 'new', $v5->id);

        // PDF ID 6: Indonesia -> China, 1511, 2023, Export, 650000, Trade Map
        // Seed an earlier superseded v1 (620000) -> approved v2 (650000) to demonstrate verified revision history!
        $createRecord('Indonesia', 'China', '1511', 2023, 'export', 620000, 'Trade Map', TradeRecordVersion::STATUS_SUPERSEDED, $operator, $verifikator, 1, 'initial', 'Rilis sementara ekspor HS 1511 ke China 2023', null, null, '2026-09-10 09:00:00', '2026-09-10 14:00:00');
        [$rec6, $v6] = $createRecord('Indonesia', 'China', '1511', 2023, 'export', 650000, 'Trade Map', TradeRecordVersion::STATUS_APPROVED, $operator2, $verifikator, 2, 'revision', 'Koreksi final tahunan HS 1511 ke China 2023 (PDF ID 6)', null, $batch->id, '2026-09-20 10:00:00', '2026-09-21 11:30:00');
        $insertRaw(6, 'Indonesia', 'China', '1511', 2023, 'export', 650000, 'Trade Map', 'new', $v6->id);

        // PDF ID 7: Indonesia -> Japan, 2701, 2023, Export, 700000, Trade Map
        [$rec7, $v7] = $createRecord('Indonesia', 'Japan', '2701', 2023, 'export', 700000, 'Trade Map', TradeRecordVersion::STATUS_APPROVED, $operator, $verifikator, 1, 'initial', 'Data awal ekspor HS 2701 ke Jepang 2023 (PDF ID 7)', null, $batch->id, '2026-10-04 09:00:00', '2026-10-04 11:00:00');
        $insertRaw(7, 'Indonesia', 'Japan', '2701', 2023, 'export', 700000, 'Trade Map', 'new', $v7->id);

        // PDF ID 8: Proposed REVISION of ID 1 (880000) — remains PENDING, ID 1 (850000) stays published!
        [, $v8] = $createRecord('Indonesia', 'China', '1511', 2024, 'export', 880000, 'Trade Map', TradeRecordVersion::STATUS_PENDING, $operator2, null, 2, 'revision', 'Usulan revisi atas data ID 1 berdasarkan pembaruan Trade Map Q4 (PDF ID 8)', null, $batch->id, '2026-12-28 14:20:00', null);
        $insertRaw(8, 'Indonesia', 'China', '1511', 2024, 'export', 880000, 'Trade Map', 'revision', $v8->id);

        // --- Additional Multi-Partner & Multi-Source Published Data (2022-2024) ---
        $additionalApproved = [
            // China additional
            ['Indonesia', 'China', '1511', 2022, 'export', 590000, 'Trade Map'],
            ['Indonesia', 'China', '1511', 2024, 'import', 180000, 'Trade Map'],
            ['Indonesia', 'China', '7202', 2023, 'export', 420000, 'Trade Map'],
            ['Indonesia', 'China', '7202', 2024, 'export', 610000, 'Trade Map'],
            ['Indonesia', 'China', '7202', 2024, 'export', 598000, 'UN Comtrade'],
            ['Indonesia', 'China', '7202', 2024, 'export', 615000, 'BPS Indonesia'],
            ['Indonesia', 'China', '8517', 2023, 'import', 510000, 'Trade Map'],
            ['Indonesia', 'China', '8517', 2024, 'import', 540000, 'Trade Map'],
            ['Indonesia', 'China', '1511', 2024, 'export', 845000, 'BPS Indonesia'],
            // Japan additional
            ['Indonesia', 'Japan', '2701', 2022, 'export', 680000, 'Trade Map'],
            ['Indonesia', 'Japan', '2701', 2024, 'export', 762000, 'UN Comtrade'],
            ['Indonesia', 'Japan', '2701', 2023, 'import', 140000, 'Trade Map'],
            ['Indonesia', 'Japan', '2603', 2023, 'export', 310000, 'Trade Map'],
            ['Indonesia', 'Japan', '2603', 2024, 'export', 365000, 'Trade Map'],
            ['Indonesia', 'Japan', '8517', 2024, 'import', 220000, 'Trade Map'],
            // Singapore
            ['Indonesia', 'Singapore', '8517', 2022, 'export', 280000, 'Trade Map'],
            ['Indonesia', 'Singapore', '8517', 2023, 'export', 310000, 'Trade Map'],
            ['Indonesia', 'Singapore', '8517', 2024, 'export', 390000, 'Trade Map'],
            ['Indonesia', 'Singapore', '8517', 2024, 'export', 382000, 'UN Comtrade'],
            ['Indonesia', 'Singapore', '8517', 2024, 'import', 410000, 'Trade Map'],
            ['Indonesia', 'Singapore', '0901', 2023, 'export', 95000, 'Trade Map'],
            ['Indonesia', 'Singapore', '0901', 2024, 'export', 142000, 'Trade Map'],
            // India
            ['Indonesia', 'India', '1511', 2022, 'export', 460000, 'Trade Map'],
            ['Indonesia', 'India', '1511', 2023, 'export', 500000, 'Trade Map'],
            ['Indonesia', 'India', '1511', 2024, 'export', 560000, 'Trade Map'],
            ['Indonesia', 'India', '1511', 2024, 'export', 548000, 'UN Comtrade'],
            ['Indonesia', 'India', '2701', 2023, 'export', 390000, 'Trade Map'],
            ['Indonesia', 'India', '2701', 2024, 'export', 415000, 'Trade Map'],
            ['Indonesia', 'India', '4001', 2024, 'import', 95000, 'Trade Map'],
            // South Korea
            ['Indonesia', 'South Korea', '2603', 2022, 'export', 220000, 'Trade Map'],
            ['Indonesia', 'South Korea', '2603', 2023, 'export', 250000, 'Trade Map'],
            ['Indonesia', 'South Korea', '2603', 2024, 'export', 310000, 'Trade Map'],
            ['Indonesia', 'South Korea', '6403', 2023, 'export', 120000, 'Trade Map'],
            ['Indonesia', 'South Korea', '6403', 2024, 'export', 165000, 'Trade Map'],
            ['Indonesia', 'South Korea', '4001', 2023, 'export', 180000, 'Trade Map'],
            ['Indonesia', 'South Korea', '4001', 2024, 'export', 205000, 'Trade Map'],
            ['Indonesia', 'South Korea', '8517', 2024, 'import', 260000, 'Trade Map'],
            ['Indonesia', 'South Korea', '2603', 2024, 'export', 302000, 'BPS Indonesia'],
        ];

        foreach ($additionalApproved as [$rep, $par, $hs, $yr, $type, $val, $src]) {
            $createRecord($rep, $par, $hs, $yr, $type, $val, $src, TradeRecordVersion::STATUS_APPROVED, $operator, $verifikator, 1, 'initial', "Data terverifikasi {$src} {$yr}", null, null, '2026-11-01 09:00:00', '2026-11-02 10:00:00');
        }

        // Additional Pending & Rejected entries so every verification status appears in Dashboard & Queue
        $createRecord('Indonesia', 'India', '0901', 2024, 'export', 118000, 'Trade Map', TradeRecordVersion::STATUS_PENDING, $operator, null, 1, 'initial', 'Input manual komoditas kopi ke India', null, null, '2026-12-27 11:10:00', null);
        $createRecord('Indonesia', 'Singapore', '6403', 2024, 'export', 92000, 'BPS Indonesia', TradeRecordVersion::STATUS_PENDING, $operator2, null, 1, 'initial', 'Pengajuan rilis BPS alas kaki Singapura', null, null, '2026-12-28 08:45:00', null);

        $createRecord(
            'Indonesia',
            'South Korea',
            '0901',
            2024,
            'export',
            9800000,
            'Trade Map',
            TradeRecordVersion::STATUS_REJECTED,
            $operator,
            $verifikator,
            1,
            'initial',
            'Usulan ekspor kopi Korea Selatan 2024',
            'Nilai USD 9.800.000 tidak wajar (diduga salah satuan ribu USD). Mohon periksa kembali dokumen sumber dan ajukan ulang.',
            null,
            '2026-12-20 10:00:00',
            '2026-12-20 15:30:00'
        );

        $createRecord(
            'Indonesia',
            'Japan',
            '4001',
            2024,
            'import',
            745000,
            'UN Comtrade',
            TradeRecordVersion::STATUS_REJECTED,
            $operator2,
            $verifikator,
            1,
            'initial',
            'Input impor karet alam Jepang 2024',
            'Referensi invoice/kode HS tidak sesuai dengan laporan resmi Bea Cukai Q3. Harap verifikasi klasifikasi HS.',
            null,
            '2026-12-22 13:15:00',
            '2026-12-22 16:40:00'
        );

        // Seed Audit Logs for the initial workflow
        $audits = [
            [$operator->id, 'upload.committed', UploadBatch::class, $batch->id, null, ['filename' => $batch->filename, 'total_rows' => 8, 'duplicates_blocked' => 1, 'revisions_queued' => 1]],
            [$operator->id, 'trade_record.created', TradeRecord::class, $rec1->id, null, ['hs_code' => '1511', 'partner' => 'China', 'year' => 2024, 'value_usd' => 850000, 'source' => 'Trade Map']],
            [$verifikator->id, 'trade_record.approved', TradeRecordVersion::class, $v1->id, ['status' => 'pending_verification'], ['status' => 'approved', 'is_published' => true, 'value_usd' => 850000]],
            [$operator->id, 'trade_record.duplicate_blocked', RawImportRow::class, 2, null, ['reason' => 'Exact duplicate of PDF ID 1', 'value_usd' => 850000]],
            [$operator2->id, 'trade_record.revision_proposed', TradeRecordVersion::class, $v8->id, ['published_value_usd' => 850000], ['proposed_value_usd' => 880000, 'status' => 'pending_verification']],
        ];

        foreach ($audits as [$uid, $action, $type, $id, $old, $new]) {
            AuditLog::create([
                'user_id' => $uid,
                'action' => $action,
                'auditable_type' => $type,
                'auditable_id' => $id,
                'old_values' => $old,
                'new_values' => $new,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'DatabaseSeeder',
                'created_at' => now()->subDays(1),
            ]);
        }
    }
}
