<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\DataSource;
use App\Models\Product;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\UploadBatch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Shuchkin\SimpleXLS;

class DatasetImportSeeder extends Seeder
{
    public static int $limitProductsPerFile = 25;

    public function run(): void
    {
        $datasetDir = base_path('Dataset');
        if (! is_dir($datasetDir)) {
            return;
        }

        $operator = User::where('email', 'operator@kemenlu.go.id')->first();
        $verifikator = User::where('email', 'verifikator@kemenlu.go.id')->first();
        $indonesia = Country::where('name', 'Indonesia')->first();
        $tradeMap = DataSource::where('code', 'trade_map')->first();

        if (! $operator || ! $verifikator || ! $indonesia || ! $tradeMap) {
            return;
        }

        $files = [
            'United_Kingdom_export_clean.xls' => ['partner' => 'United Kingdom', 'type' => 'export'],
            'United_Kingdom_import_clean.xls' => ['partner' => 'United Kingdom', 'type' => 'import'],
            'United_States_of_America_export_clean.xls' => ['partner' => 'United States of America', 'type' => 'export'],
            'United_States_of_America_import_clean.xls' => ['partner' => 'United States of America', 'type' => 'import'],
        ];

        $limit = self::$limitProductsPerFile;

        foreach ($files as $filename => $meta) {
            $path = $datasetDir.DIRECTORY_SEPARATOR.$filename;
            if (! file_exists($path)) {
                continue;
            }

            $fileHash = hash_file('sha256', $path);
            if (UploadBatch::where('file_hash', $fileHash)->where('status', 'committed')->exists()) {
                continue;
            }

            $xls = SimpleXLS::parse($path);
            if (! $xls) {
                continue;
            }

            $partner = Country::firstOrCreate(['name' => $meta['partner']]);
            $rows = $xls->rows();
            $header = array_shift($rows);

            // Columns 2..5 are bilateral trade Value in 2021..2024 (in USD thousand)
            $years = [2 => 2021, 3 => 2022, 4 => 2023, 5 => 2024];

            // Collect non-zero rows and sort by 2024 value desc when limited
            $candidates = [];
            foreach ($rows as $row) {
                $hs = ltrim(trim((string) ($row[0] ?? '')), "'");
                $label = trim((string) ($row[1] ?? ''));
                if ($hs === '' || $label === '') {
                    continue;
                }
                $total = 0;
                $vals = [];
                foreach ($years as $colIdx => $yr) {
                    $num = (float) ($row[$colIdx] ?? 0);
                    $vals[$yr] = $num;
                    $total += $num;
                }
                if ($total <= 0) {
                    continue;
                }
                $candidates[] = [
                    'hs' => $hs,
                    'label' => mb_substr($label, 0, 500),
                    'vals' => $vals,
                    'sort_val' => $vals[2024] + $total * 0.1,
                ];
            }

            if ($limit > 0) {
                usort($candidates, fn ($a, $b) => $b['sort_val'] <=> $a['sort_val']);
                $candidates = array_slice($candidates, 0, $limit);
            }

            $batch = UploadBatch::create([
                'uploaded_by' => $operator->id,
                'filename' => $filename,
                'file_hash' => $fileHash,
                'format' => 'trade_map_xls',
                'total_rows' => count($candidates) * 4,
                'valid_rows' => 0,
                'duplicate_rows' => 0,
                'revision_rows' => 0,
                'invalid_rows' => 0,
                'status' => 'committed',
                'validation_summary' => [
                    'source_file' => $filename,
                    'partner' => $meta['partner'],
                    'trade_type' => $meta['type'],
                    'unit_conversion' => 'Nilai Trade Map (ribu USD) dikonversi x1.000 menjadi USD.',
                    'imported_products' => count($candidates),
                ],
            ]);

            $inserted = 0;
            $skipped = 0;

            DB::transaction(function () use ($candidates, $indonesia, $partner, $tradeMap, $meta, $operator, $verifikator, $batch, &$inserted, &$skipped) {
                foreach ($candidates as $item) {
                    $product = Product::firstOrCreate(
                        ['hs_code' => $item['hs']],
                        [
                            'name' => $item['label'],
                            'chapter' => substr($item['hs'], 0, 2),
                        ]
                    );

                    foreach ($item['vals'] as $year => $valThousand) {
                        $valueUsd = round($valThousand * 1000, 2);
                        if ($valueUsd <= 0) {
                            continue;
                        }

                        $exists = TradeRecord::where([
                            'reporter_country_id' => $indonesia->id,
                            'partner_country_id' => $partner->id,
                            'product_id' => $product->id,
                            'year' => $year,
                            'trade_type' => $meta['type'],
                            'data_source_id' => $tradeMap->id,
                        ])->exists();

                        if ($exists) {
                            $skipped++;
                            continue;
                        }

                        $record = TradeRecord::create([
                            'reporter_country_id' => $indonesia->id,
                            'partner_country_id' => $partner->id,
                            'product_id' => $product->id,
                            'year' => $year,
                            'trade_type' => $meta['type'],
                            'data_source_id' => $tradeMap->id,
                            'lock_version' => 1,
                        ]);

                        $fingerprint = PdfSampleDataSeeder::rowFingerprint(
                            'Indonesia',
                            $meta['partner'],
                            $item['hs'],
                            $year,
                            $meta['type'],
                            'Trade Map',
                            $valueUsd
                        );

                        $version = TradeRecordVersion::create([
                            'trade_record_id' => $record->id,
                            'version_number' => 1,
                            'value_usd' => $valueUsd,
                            'status' => TradeRecordVersion::STATUS_APPROVED,
                            'change_type' => 'initial',
                            'change_notes' => "Impor dataset nyata {$batch->filename} (konversi USD x1.000)",
                            'submitted_by' => $operator->id,
                            'submitted_at' => now()->subDays(5),
                            'verified_by' => $verifikator->id,
                            'verified_at' => now()->subDays(4),
                            'upload_batch_id' => $batch->id,
                            'row_fingerprint' => $fingerprint,
                            'is_published' => true,
                        ]);

                        $record->update(['current_version_id' => $version->id]);
                        $inserted++;
                    }
                }
            });

            $batch->update([
                'valid_rows' => $inserted,
                'duplicate_rows' => $skipped,
            ]);
        }
    }
}
