-- =====================================================================
-- SIM-DAGANG KEMENLU RI — 5 Query SQL Wajib (Bagian 1B)
-- Semua query agregasi memakai 1 sumber terpilih & versi terakhir APPROVED
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1. Mengidentifikasi data yang berpotensi duplikat
--    Membedakan pengiriman ulang identik (PDF ID 1 & ID 2) dari:
--    - Sumber berbeda (PDF ID 3: UN Comtrade)
--    - Usulan revisi (PDF ID 8: nilai 880.000)
-- ---------------------------------------------------------------------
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
ORDER BY duplicate_count DESC, hs_code ASC;


-- ---------------------------------------------------------------------
-- 2. Menampilkan data yang memiliki perbedaan nilai dari dua sumber atau lebih
-- ---------------------------------------------------------------------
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
ORDER BY value_diff_usd DESC;


-- ---------------------------------------------------------------------
-- 3. Menampilkan 3 produk dengan pertumbuhan nilai ekspor tertinggi
--    pada tahun 2024 dibandingkan tahun 2023 (1 sumber: Trade Map, data_source_id = 1)
-- ---------------------------------------------------------------------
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
      AND tr.data_source_id = 1 -- Trade Map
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
LIMIT 3;


-- ---------------------------------------------------------------------
-- 4. Menampilkan neraca perdagangan Indonesia berdasarkan negara mitra
--    (1 sumber terpilih: Trade Map, data_source_id = 1)
-- ---------------------------------------------------------------------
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
  AND tr.data_source_id = 1 -- Trade Map
  AND trv.status = 'approved'
  AND trv.is_published = 1
GROUP BY pc.name
ORDER BY trade_balance_usd DESC;


-- ---------------------------------------------------------------------
-- 5. Menampilkan riwayat perubahan nilai perdagangan berdasarkan
--    produk, negara, tahun, dan sumber tertentu
-- ---------------------------------------------------------------------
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
WHERE p.hs_code = '1511'
  AND pc.name = 'China'
  AND tr.year = 2024
  AND ds.name = 'Trade Map'
  AND tr.trade_type = 'export'
ORDER BY trv.version_number ASC;
