<?php

namespace App\Services;

use App\Exceptions\DuplicateTradeRecordException;
use App\Models\RawImportRow;
use App\Models\UploadBatch;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Shuchkin\SimpleXLS;
use Shuchkin\SimpleXLSX;

class FileImportService
{
    public function __construct(
        private readonly TradeDataService $tradeDataService,
        private readonly AuditLogService $auditLog
    ) {}

    public function parseFile(UploadedFile|string $file, string $originalName = '', array $options = []): array
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $filename = $originalName !== '' ? $originalName : ($file instanceof UploadedFile ? $file->getClientOriginalName() : basename($path));
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        $rawRows = match ($ext) {
            'csv', 'txt' => $this->readCsv($path),
            'xls' => $this->readXls($path),
            'xlsx' => $this->readXlsx($path),
            default => throw ValidationException::withMessages(['file' => "Format file .{$ext} tidak didukung. Gunakan CSV, XLS, atau XLSX."]),
        };

        if (count($rawRows) < 2) {
            throw ValidationException::withMessages(['file' => 'File tidak memiliki baris data (minimal header + 1 baris data).']);
        }

        $header = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($rawRows));

        // Detect Trade Map Excel format (HsCode, Label, Value in 2021..2024)
        $isTradeMap = in_array('hscode', $header, true) && count(array_filter($header, fn ($h) => str_starts_with($h, 'value in '))) > 0;

        if ($isTradeMap) {
            return [
                'format' => 'trade_map_'.$ext,
                'rows' => $this->normalizeTradeMapRows($header, $rawRows, $filename, $options),
            ];
        }

        return [
            'format' => 'standard_'.$ext,
            'rows' => $this->normalizeStandardRows($header, $rawRows),
        ];
    }

    public function previewUpload(UploadedFile|string $file, User $user, array $options = [], string $originalName = ''): array
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $filename = $originalName !== '' ? $originalName : ($file instanceof UploadedFile ? $file->getClientOriginalName() : basename($path));
        $fileHash = hash_file('sha256', $path);

        // Check for duplicate file upload (Solves Problem 4.1!)
        $existingBatch = UploadBatch::where('file_hash', $fileHash)
            ->where('status', 'committed')
            ->with('uploader:id,name')
            ->first();

        $parsed = $this->parseFile($file, $filename, $options);
        $normalizedRows = $parsed['rows'];

        $counts = [
            'total' => count($normalizedRows),
            'new' => 0,
            'multi_source' => 0,
            'revision' => 0,
            'exact_duplicate' => 0,
            'invalid' => 0,
        ];

        $seenFingerprints = [];
        $previewRows = [];

        foreach ($normalizedRows as $idx => $r) {
            $errors = [];

            if (empty($r['reporter'])) {
                $errors[] = 'Negara reporter wajib diisi.';
            }
            if (empty($r['partner'])) {
                $errors[] = 'Negara partner wajib diisi.';
            }
            if (empty($r['hs_code'])) {
                $errors[] = 'Kode HS wajib diisi.';
            }
            if (empty($r['year']) || $r['year'] < 1990 || $r['year'] > 2100) {
                $errors[] = 'Tahun tidak valid (1990–2100).';
            }
            if (! in_array($r['trade_type'], ['export', 'import'], true)) {
                $errors[] = 'Jenis perdagangan harus Export/Import (atau Ekspor/Impor).';
            }
            if ($r['value_usd'] === null || ! is_numeric($r['value_usd']) || (float) $r['value_usd'] < 0) {
                $errors[] = 'Nilai USD harus angka >= 0.';
            }
            if (empty($r['source'])) {
                $errors[] = 'Sumber data wajib diisi.';
            }

            $bizHash = null;
            $fingerprint = null;
            $classification = 'invalid';

            if (empty($errors)) {
                $bizHash = TradeDataService::computeBusinessKeyHash(
                    $r['reporter'],
                    $r['partner'],
                    $r['hs_code'],
                    (int) $r['year'],
                    $r['trade_type'],
                    $r['source']
                );
                $fingerprint = TradeDataService::computeRowFingerprint(
                    $r['reporter'],
                    $r['partner'],
                    $r['hs_code'],
                    (int) $r['year'],
                    $r['trade_type'],
                    $r['source'],
                    (float) $r['value_usd']
                );

                // Check in-file duplicate first
                if (isset($seenFingerprints[$fingerprint])) {
                    $classification = 'exact_duplicate';
                    $errors[] = 'Duplikat dengan baris #'.$seenFingerprints[$fingerprint].' di dalam file yang sama.';
                } else {
                    $seenFingerprints[$fingerprint] = $idx + 1;
                    $check = $this->tradeDataService->checkDuplicateOrConflict($r);
                    $classification = $check['classification'];
                    if ($classification === 'exact_duplicate') {
                        $errors[] = $check['message'];
                    } elseif ($classification === 'revision') {
                        $r['existing_value_usd'] = $check['existing_value_usd'] ?? null;
                    }
                }
            }

            $counts[$classification] = ($counts[$classification] ?? 0) + 1;

            $previewRows[] = [
                'source_row_number' => $idx + 1,
                'reporter_name' => $r['reporter'] ?: null,
                'partner_name' => $r['partner'] ?: null,
                'hs_code' => $r['hs_code'] ?: null,
                'product_name' => $r['product_name'] ?? null,
                'year' => $r['year'] ? (int) $r['year'] : null,
                'trade_type' => $r['trade_type'] ?: null,
                'value_usd' => $r['value_usd'] !== null && is_numeric($r['value_usd']) ? round((float) $r['value_usd'], 2) : null,
                'source_name' => $r['source'] ?: null,
                'row_fingerprint' => $fingerprint,
                'business_key_hash' => $bizHash,
                'classification' => $classification,
                'validation_errors' => $errors ?: null,
                'existing_value_usd' => $r['existing_value_usd'] ?? null,
            ];
        }

        $batch = UploadBatch::create([
            'uploaded_by' => $user->id,
            'filename' => $filename,
            'file_hash' => $fileHash,
            'format' => $parsed['format'],
            'total_rows' => $counts['total'],
            'valid_rows' => $counts['new'] + $counts['multi_source'],
            'duplicate_rows' => $counts['exact_duplicate'],
            'revision_rows' => $counts['revision'],
            'invalid_rows' => $counts['invalid'],
            'status' => $existingBatch ? 'duplicate_file_blocked' : 'previewed',
            'validation_summary' => [
                'is_duplicate_file' => (bool) $existingBatch,
                'previous_batch_id' => $existingBatch?->id,
                'previous_uploaded_at' => $existingBatch?->created_at?->toDateTimeString(),
                'previous_uploaded_by' => $existingBatch?->uploader?->name,
                'counts' => $counts,
            ],
        ]);

        // Store raw preview rows (limit persisted product_name via validation_errors meta if needed)
        foreach ($previewRows as $pr) {
            RawImportRow::create([
                'upload_batch_id' => $batch->id,
                'source_row_number' => $pr['source_row_number'],
                'reporter_name' => $pr['reporter_name'],
                'partner_name' => $pr['partner_name'],
                'hs_code' => $pr['hs_code'],
                'year' => $pr['year'],
                'trade_type' => $pr['trade_type'],
                'value_usd' => $pr['value_usd'],
                'source_name' => $pr['source_name'],
                'row_fingerprint' => $pr['row_fingerprint'],
                'business_key_hash' => $pr['business_key_hash'],
                'classification' => $pr['classification'],
                'validation_errors' => $pr['validation_errors'],
            ]);
        }

        if ($existingBatch) {
            $this->auditLog->record($user, 'upload.duplicate_file_blocked', $batch, null, [
                'filename' => $filename,
                'file_hash' => $fileHash,
                'existing_batch_id' => $existingBatch->id,
            ]);
        } else {
            $this->auditLog->record($user, 'upload.previewed', $batch, null, [
                'filename' => $filename,
                'counts' => $counts,
            ]);
        }

        return [
            'batch' => $batch->fresh(),
            'is_duplicate_file' => (bool) $existingBatch,
            'existing_batch' => $existingBatch,
            'counts' => $counts,
            'rows' => array_slice($previewRows, 0, 150),
        ];
    }

    public function commitBatch(UploadBatch $batch, User $user, bool $includeRevisions = true): array
    {
        if ($batch->status === 'duplicate_file_blocked') {
            throw ValidationException::withMessages([
                'batch' => 'File ini sudah pernah diunggah dan disimpan sebelumnya (SHA-256 identik). Commit diblokir untuk mencegah penghitungan ganda.',
            ]);
        }

        if ($batch->status === 'committed') {
            throw ValidationException::withMessages([
                'batch' => 'Batch ini sudah pernah di-commit sebelumnya.',
            ]);
        }

        // Re-check file_hash idempotency right before committing
        $alreadyCommitted = UploadBatch::where('file_hash', $batch->file_hash)
            ->where('status', 'committed')
            ->where('id', '!=', $batch->id)
            ->exists();

        if ($alreadyCommitted) {
            $batch->update(['status' => 'duplicate_file_blocked']);
            throw ValidationException::withMessages([
                'batch' => 'File dengan hash SHA-256 identik baru saja di-commit oleh batch lain.',
            ]);
        }

        $allowed = $includeRevisions
            ? ['new', 'multi_source', 'revision']
            : ['new', 'multi_source'];

        $rows = RawImportRow::where('upload_batch_id', $batch->id)
            ->whereIn('classification', $allowed)
            ->orderBy('source_row_number')
            ->get();

        $committedNew = 0;
        $committedRevisions = 0;
        $skippedDuplicates = 0;

        DB::transaction(function () use ($rows, $batch, $user, &$committedNew, &$committedRevisions, &$skippedDuplicates) {
            foreach ($rows as $row) {
                try {
                    $version = $this->tradeDataService->createOrProposeRevision([
                        'reporter' => $row->reporter_name,
                        'partner' => $row->partner_name,
                        'hs_code' => $row->hs_code,
                        'product_name' => "HS Product {$row->hs_code}",
                        'year' => $row->year,
                        'trade_type' => $row->trade_type,
                        'source' => $row->source_name,
                        'value_usd' => (float) $row->value_usd,
                        'change_notes' => "Unggah file {$batch->filename} (baris #{$row->source_row_number})",
                    ], $user, $batch->id);

                    $row->update(['linked_version_id' => $version->id]);

                    if ($version->change_type === 'revision') {
                        $committedRevisions++;
                    } else {
                        $committedNew++;
                    }
                } catch (DuplicateTradeRecordException) {
                    $skippedDuplicates++;
                }
            }

            $batch->update([
                'status' => 'committed',
                'validation_summary' => array_merge($batch->validation_summary ?? [], [
                    'committed_new' => $committedNew,
                    'committed_revisions' => $committedRevisions,
                    'skipped_duplicates_at_commit' => $skippedDuplicates,
                    'committed_at' => now()->toDateTimeString(),
                ]),
            ]);

            $this->auditLog->record($user, 'upload.committed', $batch, null, [
                'filename' => $batch->filename,
                'committed_new' => $committedNew,
                'committed_revisions' => $committedRevisions,
                'skipped_duplicates' => $skippedDuplicates,
            ]);
        });

        return [
            'committed_new' => $committedNew,
            'committed_revisions' => $committedRevisions,
            'skipped_duplicates' => $skippedDuplicates,
            'batch' => $batch->fresh(),
        ];
    }

    private function readCsv(string $path): array
    {
        $rows = [];
        $handle = fopen($path, 'r');
        if (! $handle) {
            throw ValidationException::withMessages(['file' => 'Gagal membuka file CSV.']);
        }

        // Detect BOM & delimiter (comma vs semicolon)
        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);
            return [];
        }
        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        rewind($handle);

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (count(array_filter($row, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($row[0] ?? ''));
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    private function readXls(string $path): array
    {
        $xls = SimpleXLS::parse($path);
        if (! $xls) {
            throw ValidationException::withMessages(['file' => 'Gagal membaca file .xls: '.SimpleXLS::parseError()]);
        }

        return $xls->rows();
    }

    private function readXlsx(string $path): array
    {
        $xlsx = SimpleXLSX::parse($path);
        if (! $xlsx) {
            throw ValidationException::withMessages(['file' => 'Gagal membaca file .xlsx: '.SimpleXLSX::parseError()]);
        }

        return $xlsx->rows();
    }

    private function normalizeStandardRows(array $header, array $rawRows): array
    {
        $map = [
            'reporter' => ['reporter', 'negara_reporter', 'negara reporter', 'asal'],
            'partner' => ['partner', 'negara_partner', 'negara partner', 'mitra', 'tujuan'],
            'hs_code' => ['hs_code', 'hs code', 'hscode', 'kode_hs', 'kode hs'],
            'product_name' => ['product_name', 'product', 'nama_produk', 'label', 'deskripsi'],
            'year' => ['year', 'tahun'],
            'trade_type' => ['trade_type', 'jenis', 'type', 'arus'],
            'value_usd' => ['value_usd', 'value', 'nilai', 'nilai_usd', 'nilai (usd)', 'nilai usd'],
            'source' => ['source', 'sumber', 'data_source'],
        ];

        $indices = [];
        foreach ($map as $field => $aliases) {
            foreach ($header as $i => $col) {
                if (in_array($col, $aliases, true)) {
                    $indices[$field] = $i;
                    break;
                }
            }
        }

        $result = [];
        foreach ($rawRows as $row) {
            $rawVal = isset($indices['value_usd']) ? trim((string) ($row[$indices['value_usd']] ?? '')) : '';
            // Clean thousands separators if formatted like "850.000" or "850,000"
            $cleanVal = $this->parseNumericValue($rawVal);

            $result[] = [
                'reporter' => isset($indices['reporter']) ? trim((string) ($row[$indices['reporter']] ?? '')) : '',
                'partner' => isset($indices['partner']) ? trim((string) ($row[$indices['partner']] ?? '')) : '',
                'hs_code' => isset($indices['hs_code']) ? TradeDataService::normalizeHsCode((string) ($row[$indices['hs_code']] ?? '')) : '',
                'product_name' => isset($indices['product_name']) ? trim((string) ($row[$indices['product_name']] ?? '')) : null,
                'year' => isset($indices['year']) && is_numeric(trim((string) ($row[$indices['year']] ?? ''))) ? (int) trim((string) $row[$indices['year']]) : null,
                'trade_type' => isset($indices['trade_type']) ? TradeDataService::normalizeTradeType((string) ($row[$indices['trade_type']] ?? '')) : '',
                'value_usd' => $cleanVal,
                'source' => isset($indices['source']) ? trim((string) ($row[$indices['source']] ?? '')) : '',
            ];
        }

        return $result;
    }

    private function normalizeTradeMapRows(array $header, array $rawRows, string $filename, array $options): array
    {
        $reporter = trim((string) ($options['reporter'] ?? 'Indonesia')) ?: 'Indonesia';
        $source = trim((string) ($options['source'] ?? 'Trade Map')) ?: 'Trade Map';

        // Infer partner and trade_type from filename if not explicitly provided
        $partner = trim((string) ($options['partner'] ?? ''));
        if ($partner === '') {
            $base = pathinfo($filename, PATHINFO_FILENAME);
            $base = preg_replace('/_(export|import)_clean$/i', '', $base);
            $partner = str_replace('_', ' ', $base) ?: 'Unknown Partner';
        }

        $tradeType = TradeDataService::normalizeTradeType((string) ($options['trade_type'] ?? ''));
        if (! in_array($tradeType, ['export', 'import'], true)) {
            $tradeType = str_contains(strtolower($filename), 'import') ? 'import' : 'export';
        }

        // Only take the FIRST occurrence of each "Value in YYYY" (bilateral trade cols C-F)
        $yearCols = [];
        foreach ($header as $i => $col) {
            if (preg_match('/^value in (\d{4})$/', $col, $m)) {
                $yr = (int) $m[1];
                if (! isset($yearCols[$yr])) {
                    $yearCols[$yr] = $i;
                }
            }
        }

        $result = [];
        $maxProducts = (int) ($options['max_products'] ?? 100);
        $count = 0;

        foreach ($rawRows as $row) {
            $hs = TradeDataService::normalizeHsCode((string) ($row[0] ?? ''));
            $label = trim((string) ($row[1] ?? ''));
            if ($hs === '') {
                continue;
            }

            $hasAny = false;
            foreach ($yearCols as $yr => $colIdx) {
                $valThousand = $this->parseNumericValue((string) ($row[$colIdx] ?? '0'));
                if ($valThousand !== null && $valThousand > 0) {
                    $hasAny = true;
                    $result[] = [
                        'reporter' => $reporter,
                        'partner' => $partner,
                        'hs_code' => $hs,
                        'product_name' => mb_substr($label ?: "HS Product {$hs}", 0, 500),
                        'year' => $yr,
                        'trade_type' => $tradeType,
                        'value_usd' => round($valThousand * 1000, 2),
                        'source' => $source,
                    ];
                }
            }

            if ($hasAny) {
                $count++;
                if ($maxProducts > 0 && $count >= $maxProducts) {
                    break;
                }
            }
        }

        return $result;
    }

    private function parseNumericValue(string $raw): ?float
    {
        $s = trim(str_replace(['$', 'USD', ' '], '', $raw));
        if ($s === '') {
            return null;
        }
        // Handle Indonesian style "850.000" (dot thousands, no decimal)
        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) {
            $s = str_replace('.', '', $s);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);
        } elseif (preg_match('/^\d+,\d{1,2}$/', $s)) {
            $s = str_replace(',', '.', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }
}
