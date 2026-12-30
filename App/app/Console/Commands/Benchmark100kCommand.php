<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Benchmark100kCommand extends Command
{
    protected $signature = 'trade:benchmark-100k {--rows=100000 : Jumlah baris sintetis untuk uji performa}';

    protected $description = 'Simulasi & benchmark performa query pencarian/filtering pada 100.000 baris tanpa index vs dengan composite index';

    public function handle(): int
    {
        $totalRows = max(1000, (int) $this->option('rows'));
        $driver = DB::getDriverName();
        $table = 'tmp_benchmark_trade_100k';

        $this->info("Menyiapkan benchmark {$totalRows} baris pada driver: {$driver}...");

        DB::statement("DROP TABLE IF EXISTS {$table}");

        if ($driver === 'mysql') {
            DB::statement("
                CREATE TABLE {$table} (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    reporter_country_id INT UNSIGNED NOT NULL,
                    partner_country_id INT UNSIGNED NOT NULL,
                    product_id INT UNSIGNED NOT NULL,
                    year SMALLINT UNSIGNED NOT NULL,
                    trade_type VARCHAR(10) NOT NULL,
                    data_source_id INT UNSIGNED NOT NULL,
                    value_usd DECIMAL(18,2) NOT NULL,
                    is_published TINYINT(1) NOT NULL DEFAULT 1
                ) ENGINE=InnoDB
            ");
        } else {
            DB::statement("
                CREATE TABLE {$table} (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    reporter_country_id INTEGER NOT NULL,
                    partner_country_id INTEGER NOT NULL,
                    product_id INTEGER NOT NULL,
                    year INTEGER NOT NULL,
                    trade_type TEXT NOT NULL,
                    data_source_id INTEGER NOT NULL,
                    value_usd REAL NOT NULL,
                    is_published INTEGER NOT NULL DEFAULT 1
                )
            ");
        }

        $insertStart = microtime(true);
        $batchSize = 2000;
        $inserted = 0;

        while ($inserted < $totalRows) {
            $chunk = min($batchSize, $totalRows - $inserted);
            $rows = [];
            for ($i = 0; $i < $chunk; $i++) {
                $n = $inserted + $i;
                $rows[] = [
                    'reporter_country_id' => ($n % 3) + 1,
                    'partner_country_id' => ($n % 50) + 1,
                    'product_id' => ($n % 1200) + 1,
                    'year' => 2015 + ($n % 10),
                    'trade_type' => ($n % 2 === 0) ? 'export' : 'import',
                    'data_source_id' => ($n % 3) + 1,
                    'value_usd' => ($n % 90000) * 125.50 + 1000,
                    'is_published' => ($n % 10 === 0) ? 0 : 1,
                ];
            }
            DB::table($table)->insert($rows);
            $inserted += $chunk;
        }

        $insertSec = round(microtime(true) - $insertStart, 2);
        $this->line("Insert selesai: ".number_format($totalRows)." baris dalam {$insertSec} detik.");

        $benchmarkQueries = [
            'Filter reporter+year+type+source+SUM' => "SELECT COUNT(*) AS cnt, SUM(value_usd) AS total FROM {$table} WHERE reporter_country_id = 1 AND year = 2024 AND trade_type = 'export' AND data_source_id = 1 AND is_published = 1",
            'Filter partner+year+ORDER BY value LIMIT 20' => "SELECT id, product_id, value_usd FROM {$table} WHERE partner_country_id = 7 AND year = 2023 AND is_published = 1 ORDER BY value_usd DESC LIMIT 20",
            'Filter product+year trend' => "SELECT year, SUM(value_usd) AS total FROM {$table} WHERE product_id = 155 AND is_published = 1 GROUP BY year",
        ];

        $measure = function (string $sql): float {
            // Run 3 iterations and take average
            $times = [];
            for ($i = 0; $i < 3; $i++) {
                $t0 = microtime(true);
                DB::select($sql);
                $times[] = (microtime(true) - $t0) * 1000;
            }
            return round(array_sum($times) / count($times), 2);
        };

        // 1. Measure WITHOUT composite indexes
        $withoutIdx = [];
        foreach ($benchmarkQueries as $label => $sql) {
            $withoutIdx[$label] = $measure($sql);
        }

        if ($driver === 'mysql') {
            $explainBefore = DB::select("EXPLAIN SELECT id, value_usd FROM {$table} WHERE reporter_country_id = 1 AND year = 2024 AND trade_type = 'export' AND data_source_id = 1 AND is_published = 1");
            $this->line('EXPLAIN (tanpa index): type='.$explainBefore[0]->type.', rows_scanned='.$explainBefore[0]->rows);
        }

        // 2. Add composite indexes matching trade_records schema
        $this->line('Menambahkan composite indexes...');
        $idxStart = microtime(true);
        DB::statement("CREATE INDEX idx_b_rep_yr_type_src ON {$table} (reporter_country_id, year, trade_type, data_source_id, is_published)");
        DB::statement("CREATE INDEX idx_b_par_yr_pub_val ON {$table} (partner_country_id, year, is_published, value_usd)");
        DB::statement("CREATE INDEX idx_b_prod_pub_yr ON {$table} (product_id, is_published, year)");
        $idxSec = round(microtime(true) - $idxStart, 2);
        $this->line("Pembuatan index selesai dalam {$idxSec} detik.");

        // 3. Measure WITH composite indexes
        $withIdx = [];
        foreach ($benchmarkQueries as $label => $sql) {
            $withIdx[$label] = $measure($sql);
        }

        if ($driver === 'mysql') {
            $explainAfter = DB::select("EXPLAIN SELECT id, value_usd FROM {$table} WHERE reporter_country_id = 1 AND year = 2024 AND trade_type = 'export' AND data_source_id = 1 AND is_published = 1");
            $this->line('EXPLAIN (dengan index): type='.$explainAfter[0]->type.', key='.$explainAfter[0]->key.', rows_scanned='.$explainAfter[0]->rows);
        }

        // Display comparison table
        $tableRows = [];
        foreach ($benchmarkQueries as $label => $_) {
            $before = $withoutIdx[$label];
            $after = $withIdx[$label];
            $speedup = $after > 0 ? round($before / $after, 2).'x' : 'N/A';
            $tableRows[] = [$label, "{$before} ms", "{$after} ms", $speedup];
        }

        $this->table(
            ['Skenario Query', 'Tanpa Index (avg)', 'Dengan Composite Index (avg)', 'Speedup'],
            $tableRows
        );

        // Cleanup temporary benchmark table
        DB::statement("DROP TABLE IF EXISTS {$table}");
        $this->info("Tabel sementara {$table} telah dibersihkan.");

        return self::SUCCESS;
    }
}
