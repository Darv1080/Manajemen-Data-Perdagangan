# Desain Database — SIM-Dagang Kemenlu RI

Dokumen ini menjelaskan rancangan skema relasional database yang memenuhi seluruh kebutuhan **Bagian 1A (Database Design)** dan **Bagian 1B (Penanganan Kualitas Data)**.

## 1. Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    users ||--o{ upload_batches : "uploads"
    users ||--o{ trade_record_versions : "submits (submitted_by)"
    users ||--o{ trade_record_versions : "verifies (verified_by)"
    users ||--o{ audit_logs : "performs"

    countries ||--o{ trade_records : "reporter_country_id"
    countries ||--o{ trade_records : "partner_country_id"
    products ||--o{ trade_records : "product_id"
    data_sources ||--o{ trade_records : "data_source_id"

    trade_records ||--o{ trade_record_versions : "has versions (append-only)"
    trade_records }o--o| trade_record_versions : "current_version_id (published)"

    upload_batches ||--o{ raw_import_rows : "contains staging rows"
    upload_batches ||--o{ trade_record_versions : "originated from"
    trade_record_versions ||--o{ raw_import_rows : "linked_version_id"

    users {
        bigint id PK
        string name
        string email UK
        string password
        string role "operator | verifikator | viewer"
    }

    countries {
        bigint id PK
        string iso_code UK
        string name UK
        string region
    }

    products {
        bigint id PK
        string hs_code UK
        string name
        string chapter
    }

    data_sources {
        bigint id PK
        string code UK
        string name UK
        int priority
        boolean is_active
    }

    trade_records {
        bigint id PK
        bigint reporter_country_id FK
        bigint partner_country_id FK
        bigint product_id FK
        smallint year
        string trade_type "export | import"
        bigint data_source_id FK
        bigint current_version_id FK "nullable"
        int lock_version "optimistic lock"
    }

    trade_record_versions {
        bigint id PK
        bigint trade_record_id FK
        int version_number
        decimal value_usd
        string status "pending | approved | rejected | superseded"
        string change_type "initial | revision | resubmission"
        text change_notes
        bigint submitted_by FK
        timestamp submitted_at
        bigint verified_by FK "nullable"
        timestamp verified_at "nullable"
        text rejection_reason "nullable"
        bigint upload_batch_id FK "nullable"
        char64 row_fingerprint
        boolean is_published
    }

    upload_batches {
        bigint id PK
        bigint uploaded_by FK
        string filename
        char64 file_hash "SHA-256"
        string format
        string status
        json validation_summary
    }

    raw_import_rows {
        bigint id PK
        bigint upload_batch_id FK
        int source_row_number
        string reporter_name
        string partner_name
        string hs_code
        smallint year
        string trade_type
        decimal value_usd
        string source_name
        char64 row_fingerprint
        char64 business_key_hash
        string classification
        json validation_errors
    }

    audit_logs {
        bigint id PK
        bigint user_id FK
        string action
        string auditable_type
        bigint auditable_id
        json old_values
        json new_values
        string ip_address
        timestamp created_at
    }
```

## 2. Alasan Pemilihan Struktur & Normalisasi (3NF)

1. **Pemisahan Tabel Master (`countries`, `products`, `data_sources`)**
   - Menghindari anomali penulisan (mis. `"China"` vs `"china"` vs `"Tiongkok"`).
   - **Ekstensibilitas sumber data:** Menambah sumber baru (mis. *World Bank*, *Eurostat*, *IMF*) cukup dengan `INSERT INTO data_sources` tanpa perlu mengubah struktur tabel `trade_records` (`ALTER TABLE`).
2. **Pemisahan Identitas (`trade_records`) dari Riwayat Nilai (`trade_record_versions`)**
   - Satu entitas bisnis `(reporter, partner, hs_code, year, trade_type, data_source)` hanya memiliki **1 baris** di `trade_records`.
   - Setiap perubahan nilai/revisi ditambahkan sebagai baris baru di `trade_record_versions` (*append-only*), sehingga riwayat lama **tidak pernah hilang/tertimpa**.
   - Kolom `current_version_id` menunjuk **hanya** ke versi terakhir berstatus `approved` (`is_published = 1`), menjamin data revisi yang masih `pending_verification` tidak merusak angka di dashboard.
3. **Staging Table (`upload_batches` & `raw_import_rows`)**
   - Seluruh baris mentah dari CSV/Excel divalidasi di area *staging* terlebih dahulu sebelum menyentuh tabel transaksi utama.

## 3. Perbedaan Data Duplikat, Multi-Sumber, dan Revisi

Mengacu pada contoh data soal PDF (ID 1–8):

| Kasus | Contoh PDF | Kunci Sama? (`reporter, partner, hs, year, type`) | `data_source_id` Sama? | `value_usd` Sama? | Perlakuan Sistem |
|---|---|---|---|---|---|
| **Data Baru** | ID 1 (850.000, Trade Map) | Belum ada | — | — | Insert `trade_records` + `v1` (`pending` → `approved`). |
| **Duplikat Persis** | ID 2 (850.000, Trade Map) | Ya | **Ya** | **Ya** | Disimpan di `raw_import_rows` (`classification = 'exact_duplicate'`), **diblokir** agar tidak masuk ke `trade_records`. |
| **Sumber Berbeda** | ID 3 (870.000, UN Comtrade) | Ya | **Tidak** | Berbeda | Disimpan sebagai baris terpisah di `trade_records` (`classification = 'multi_source'`) untuk perbandingan antar-sumber. |
| **Revisi** | ID 8 (880.000, Trade Map) | Ya | **Ya** | **Berbeda** | Tidak menimpa ID 1! Dibuat `v2` baru (`status = 'pending_verification'`, `is_published = 0`). |

## 4. Aturan Integritas Data (PK, FK, Unique, Index)

- **Primary Key (`id`)**: Surrogate key `BIGINT UNSIGNED AUTO_INCREMENT` untuk performa join dan stabilitas referensi.
- **Unique Business Key (`uq_trade_business_key`)**: `(reporter_country_id, partner_country_id, product_id, year, trade_type, data_source_id)` — mencegah duplikasi entitas bisnis pada level database.
- **Unique Version Key (`uq_record_version`)**: `(trade_record_id, version_number)` — menjamin urutan versi tidak pernah bentrok.
- **Foreign Key Integrity**:
  - `ON DELETE RESTRICT` pada tabel master agar referensi negara/produk/sumber tidak terhapus secara tidak sengaja.
  - `ON DELETE SET NULL` pada `verified_by`, `upload_batch_id`, `current_version_id`, dan `user_id` di `audit_logs` agar histori audit tetap aman.
- **Composite Indexes** untuk performa ≥100.000 baris:
  - `idx_tr_reporter_year_type (reporter_country_id, year, trade_type, data_source_id)`
  - `idx_tr_partner_year (partner_country_id, year)`
  - `idx_tr_product_year (product_id, year)`
  - `idx_trv_published (is_published, trade_record_id)`

## 5. Penanganan Data Tidak Lengkap, Duplikat, dan Multi-Versi

1. **Data Tidak Lengkap**: Validasi pada `FileImportService` dan FormRequest menolak baris tanpa `reporter`, `partner`, `hs_code`, `year` (1990–2100), `trade_type` (`export`/`import`), `value_usd` (`>= 0`), atau `source`. Baris ditandai `invalid` beserta pesan error spesifik di `raw_import_rows.validation_errors`.
2. **Data Duplikat**: Deteksi berlapis: (a) SHA-256 `file_hash` pada `upload_batches`, (b) duplikat intra-file via `row_fingerprint`, (c) duplikat terhadap DB via `row_fingerprint`, dan (d) constraint `UNIQUE` di level database.
3. **Data Multi-Versi & Agregasi Tanpa Penghitungan Ganda**: Seluruh query agregasi (Dashboard, REST API, Query #3, Query #4, dan AI Asisten) **wajib** memakai:
   - `INNER JOIN trade_record_versions trv ON tr.current_version_id = trv.id`
   - `WHERE trv.status = 'approved' AND trv.is_published = 1`
   - `AND tr.data_source_id = <1 sumber terpilih>` (default: *Trade Map*).
