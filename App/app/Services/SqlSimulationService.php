<?php

namespace App\Services;

use App\Models\DataSource;
use Illuminate\Support\Facades\DB;

class SqlSimulationService
{
    public function getQueriesCatalog(): array
    {
        $tradeMapId = (int) (DataSource::where('code', 'trade_map')->value('id') ?? 1);

        return [
            1 => [
                'id' => 1,
                'title' => 'Query 1 — Identifikasi Data Berpotensi Duplikat',
                'description' => 'Mendeteksi baris pada staging raw_import_rows yang memiliki kombinasi bisnis (reporter, partner, kode HS, tahun, jenis, sumber) dan nilai USD identik lebih dari satu kali. Membedakan pengiriman ulang (PDF ID 2) dari data multi-sumber (PDF ID 3) dan revisi (PDF ID 8).',
                'sql' => <<<'SQL'
SELECT
    reporter_name,
    partner_name,
    hs_code,
    year,
    trade_type,
    source_name,
    value_usd,
    COUNT(*) AS duplicate_count,
    MIN(source_row_number) AS first_row_num,
    MAX(source_row_number) AS latest_row_num,
    MAX(classification) AS classification_flag
FROM raw_import_rows
WHERE classification IN ('new', 'exact_duplicate')
GROUP BY
    reporter_name,
    partner_name,
    hs_code,
    year,
    trade_type,
    source_name,
    value_usd
HAVING COUNT(*) > 1
ORDER BY duplicate_count DESC, hs_code ASC
SQL,
                'bindings' => [],
                'explanation' => 'Kunci duplikasi mencakup data_source_id / source_name dan value_usd. Oleh karena itu, PDF ID 1 & ID 2 terdeteksi sebagai duplikat persis (count = 2), sedangkan PDF ID 3 (UN Comtrade) tidak dianggap duplikat dan PDF ID 8 (880.000) diperlakukan sebagai usulan revisi.',
            ],
            2 => [
                'id' => 2,
                'title' => 'Query 2 — Perbedaan Nilai dari Dua Sumber atau Lebih',
                'description' => 'Menampilkan entitas perdagangan terpublikasi yang dilaporkan oleh minimal dua sumber data berbeda dan memiliki selisih nilai USD (MIN != MAX).',
                'sql' => <<<'SQL'
SELECT
    rc.name AS reporter,
    pc.name AS partner,
    p.hs_code,
    tr.year,
    tr.trade_type,
    COUNT(DISTINCT tr.data_source_id) AS source_count,
    MIN(trv.value_usd) AS min_value_usd,
    MAX(trv.value_usd) AS max_value_usd,
    ROUND(MAX(trv.value_usd) - MIN(trv.value_usd), 2) AS value_diff_usd,
    ROUND(((MAX(trv.value_usd) - MIN(trv.value_usd)) / NULLIF(MIN(trv.value_usd), 0)) * 100, 2) AS diff_pct
FROM trade_records tr
INNER JOIN trade_record_versions trv ON tr.current_version_id = trv.id
INNER JOIN countries rc ON tr.reporter_country_id = rc.id
INNER JOIN countries pc ON tr.partner_country_id = pc.id
INNER JOIN products p ON tr.product_id = p.id
WHERE trv.status = 'approved'
  AND trv.is_published = 1
GROUP BY
    rc.name,
    pc.name,
    p.hs_code,
    tr.year,
    tr.trade_type
HAVING COUNT(DISTINCT tr.data_source_id) >= 2
   AND MIN(trv.value_usd) <> MAX(trv.value_usd)
ORDER BY value_diff_usd DESC
SQL,
                'bindings' => [],
                'explanation' => 'Hanya menggunakan versi yang sudah disetujui dan dipublikasikan (is_published = 1). Contoh utama dari soal PDF: Indonesia → China, HS 1511, 2024 Export memiliki nilai 850.000 (Trade Map) vs 870.000 (UN Comtrade), selisih 20.000 USD.',
            ],
            3 => [
                'id' => 3,
                'title' => 'Query 3 — Tiga Produk dengan Pertumbuhan Ekspor Tertinggi (2024 vs 2023)',
                'description' => 'Menghitung pertumbuhan ekspor per kode HS antara tahun 2023 dan 2024 menggunakan SATU sumber terpilih (Trade Map) dan versi terakhir terverifikasi agar tidak terjadi penghitungan ganda.',
                'sql' => <<<'SQL'
WITH yearly_export AS (
    SELECT
        p.hs_code,
        p.name AS product_name,
        SUM(CASE WHEN tr.year = 2023 THEN trv.value_usd ELSE 0 END) AS export_2023,
        SUM(CASE WHEN tr.year = 2024 THEN trv.value_usd ELSE 0 END) AS export_2024
    FROM trade_records tr
    INNER JOIN trade_record_versions trv ON tr.current_version_id = trv.id
    INNER JOIN products p ON tr.product_id = p.id
    INNER JOIN countries rc ON tr.reporter_country_id = rc.id
    WHERE rc.name = 'Indonesia'
      AND tr.trade_type = 'export'
      AND tr.data_source_id = ?
      AND tr.year IN (2023, 2024)
      AND trv.status = 'approved'
      AND trv.is_published = 1
    GROUP BY p.hs_code, p.name
)
SELECT
    hs_code,
    product_name,
    export_2023,
    export_2024,
    ROUND(export_2024 - export_2023, 2) AS growth_usd,
    ROUND(((export_2024 - export_2023) / export_2023) * 100, 2) AS growth_pct
FROM yearly_export
WHERE export_2023 > 0
  AND export_2024 > 0
ORDER BY growth_pct DESC
LIMIT 3
SQL,
                'bindings' => [$tradeMapId],
                'explanation' => 'Filter tr.data_source_id = Trade Map dan trv.is_published = 1 menjamin zero double-counting. Baris tanpa basis tahun 2023 (export_2023 = 0) dikecualikan agar tidak memicu pembagian nol.',
            ],
            4 => [
                'id' => 4,
                'title' => 'Query 4 — Neraca Perdagangan Indonesia Berdasarkan Negara Mitra',
                'description' => 'Menghitung total ekspor, impor, neraca perdagangan (Ekspor - Impor), dan status Surplus/Defisit per negara mitra dari satu sumber data terpilih.',
                'sql' => <<<'SQL'
SELECT
    pc.name AS partner_country,
    ROUND(SUM(CASE WHEN tr.trade_type = 'export' THEN trv.value_usd ELSE 0 END), 2) AS total_export_usd,
    ROUND(SUM(CASE WHEN tr.trade_type = 'import' THEN trv.value_usd ELSE 0 END), 2) AS total_import_usd,
    ROUND(
        SUM(CASE WHEN tr.trade_type = 'export' THEN trv.value_usd ELSE 0 END)
        - SUM(CASE WHEN tr.trade_type = 'import' THEN trv.value_usd ELSE 0 END),
        2
    ) AS trade_balance_usd,
    CASE
        WHEN SUM(CASE WHEN tr.trade_type = 'export' THEN trv.value_usd ELSE 0 END)
             >= SUM(CASE WHEN tr.trade_type = 'import' THEN trv.value_usd ELSE 0 END)
        THEN 'Surplus'
        ELSE 'Defisit'
    END AS balance_status
FROM trade_records tr
INNER JOIN trade_record_versions trv ON tr.current_version_id = trv.id
INNER JOIN countries rc ON tr.reporter_country_id = rc.id
INNER JOIN countries pc ON tr.partner_country_id = pc.id
WHERE rc.name = 'Indonesia'
  AND tr.data_source_id = ?
  AND trv.status = 'approved'
  AND trv.is_published = 1
GROUP BY pc.name
ORDER BY trade_balance_usd DESC
SQL,
                'bindings' => [$tradeMapId],
                'explanation' => 'Menggunakan current_version_id yang merujuk pada versi terakhir berstatus approved sehingga revisi berstatus pending_verification (seperti PDF ID 8) belum memengaruhi angka neraca.',
            ],
            5 => [
                'id' => 5,
                'title' => 'Query 5 — Riwayat Perubahan Nilai (Audit Trail & Versioning)',
                'description' => 'Menelusuri seluruh versi nilai perdagangan beserta perubahan delta, jenis perubahan, pengaju, verifikator, dan alasan penolakan untuk produk, negara, tahun, dan sumber tertentu.',
                'sql' => <<<'SQL'
SELECT
    rc.name AS reporter,
    pc.name AS partner,
    p.hs_code,
    tr.year,
    tr.trade_type,
    ds.name AS source_name,
    trv.version_number,
    trv.value_usd,
    trv.status,
    trv.change_type,
    trv.is_published,
    su.name AS submitted_by,
    trv.submitted_at,
    vu.name AS verified_by,
    trv.verified_at,
    trv.change_notes,
    trv.rejection_reason
FROM trade_record_versions trv
INNER JOIN trade_records tr ON trv.trade_record_id = tr.id
INNER JOIN countries rc ON tr.reporter_country_id = rc.id
INNER JOIN countries pc ON tr.partner_country_id = pc.id
INNER JOIN products p ON tr.product_id = p.id
INNER JOIN data_sources ds ON tr.data_source_id = ds.id
INNER JOIN users su ON trv.submitted_by = su.id
LEFT JOIN users vu ON trv.verified_by = vu.id
WHERE p.hs_code = ?
  AND pc.name = ?
  AND tr.year = ?
  AND ds.name = ?
  AND tr.trade_type = ?
ORDER BY trv.version_number ASC
SQL,
                'bindings' => ['1511', 'China', 2024, 'Trade Map', 'export'],
                'explanation' => 'Karena setiap perubahan disimpan sebagai baris baru di trade_record_versions (append-only), seluruh histori — mulai dari v1 (850.000 approved/published) hingga usulan revisi v2 (880.000 pending_verification) — tetap utuh dan dapat diaudit.',
            ],
        ];
    }

    public function runQuery(int $id, array $overrideParams = []): array
    {
        $catalog = $this->getQueriesCatalog();
        if (! isset($catalog[$id])) {
            abort(404, 'Query tidak ditemukan.');
        }

        $meta = $catalog[$id];
        $bindings = $meta['bindings'];

        // Allow interactive parameter override for Query 3, 4 (source_id) and Query 5 (hs_code, partner, year, source)
        if (in_array($id, [3, 4], true) && ! empty($overrideParams['data_source_id'])) {
            $bindings = [(int) $overrideParams['data_source_id']];
        } elseif ($id === 5) {
            $bindings = [
                trim((string) ($overrideParams['hs_code'] ?? '1511')),
                trim((string) ($overrideParams['partner'] ?? 'China')),
                (int) ($overrideParams['year'] ?? 2024),
                trim((string) ($overrideParams['source'] ?? 'Trade Map')),
                strtolower(trim((string) ($overrideParams['trade_type'] ?? 'export'))),
            ];
        }

        $start = microtime(true);
        $rows = DB::select($meta['sql'], $bindings);
        $elapsedMs = round((microtime(true) - $start) * 1000, 2);

        $rowsArray = array_map(fn ($r) => (array) $r, $rows);

        return array_merge($meta, [
            'bindings' => $bindings,
            'rows' => $rowsArray,
            'row_count' => count($rowsArray),
            'execution_ms' => $elapsedMs,
        ]);
    }

    public function runAll(): array
    {
        $results = [];
        foreach (array_keys($this->getQueriesCatalog()) as $id) {
            $results[$id] = $this->runQuery($id);
        }

        return $results;
    }
}
