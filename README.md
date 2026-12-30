# SIM-Dagang Kemenlu RI — Sistem Informasi Manajemen Data Perdagangan Internasional

Prototipe aplikasi web fullstack untuk **Technical Test Calon Peserta Magang 2027 — Posisi Fullstack Developer (Kementerian Luar Negeri RI)**.

> Dokumentasi teknis tambahan (SQL DDL, 5 query SQL wajib, spesifikasi OpenAPI 3.0, analisis *problem solving*, dan log transparansi AI) juga tersedia di folder **[App/docs/](App/docs/README.md)**.

---

## Tech Stack
- **Backend:** PHP 8.2.12 · Laravel 12 · Laravel Sanctum (API Token Auth)
- **Database:** MySQL (XAMPP `kemenlu_trade_db`) + SQLite `:memory:` untuk automated testing
- **Import Excel/CSV:** `shuchkin/simplexls` (`.xls`), `shuchkin/simplexlsx` (`.xlsx`, pure-PHP tanpa butuh `ext-zip`), dan native CSV parser
- **Frontend:** Blade + Tailwind CSS (CDN) + Alpine.js 3 (CDN) + Chart.js 4 (CDN)

---

## 1. Petunjuk Menjalankan Aplikasi

### Prasyarat
- **PHP 8.2+** (ekstensi aktif: `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `curl`, `fileinfo`, `zlib`, `xml`)
- **Composer 2+** (tersedia juga `composer.phar` lokal di root proyek jika diperlukan)
- **MySQL** berjalan (mis. service `mysql` di XAMPP) — atau dapat menggunakan **SQLite**

### Langkah Instalasi Lengkap (Dari Clone Repository)

```powershell
# 1. Masuk ke direktori proyek
cd "c:\Kemenlu\Fullstack Developer\App"

# 2. Pasang dependensi PHP (jika folder vendor/ belum ada)
& "C:\xampp\php\php.exe" composer.phar install

# 3. Salin file konfigurasi environment dan buat APP_KEY (jika .env belum ada)
Copy-Item .env.example .env
& "C:\xampp\php\php.exe" artisan key:generate

# 4. Pastikan konfigurasi database pada .env sesuai MySQL lokal:
#    DB_CONNECTION=mysql
#    DB_HOST=127.0.0.1
#    DB_PORT=3306
#    DB_DATABASE=kemenlu_trade_db
#    DB_USERNAME=root
#    DB_PASSWORD=

# 5. Buat database MySQL
& "C:\xampp\mysql\bin\mysql.exe" -u root -e "CREATE DATABASE IF NOT EXISTS kemenlu_trade_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 6. Jalankan migrasi & seeder (8 baris soal PDF + data multi-sumber + sampel Dataset/*.xls)
& "C:\xampp\php\php.exe" artisan migrate:fresh --seed

# 7. (Opsional) Impor SELURUH baris dari keempat file Dataset/*.xls
& "C:\xampp\php\php.exe" artisan trade:import-dataset --limit=0

# 8. Jalankan server pengembangan lokal
& "C:\xampp\php\php.exe" artisan serve
```

Buka browser di **http://127.0.0.1:8000**

#### Konfigurasi Opsional AI Asisten (`.env`)
Secara default AI Asisten (`/ai-assistant`) berjalan menggunakan **Deterministic SQL-Grounded Engine** (*zero-hallucination*, tanpa perlu API key). Jika ingin mengaktifkan pengayaan bahasa LLM (tetap diverifikasi ulang oleh *numeric cross-verification guard*):
```env
GEMINI_API_KEY=your_gemini_api_key_here
# atau
OPENAI_API_KEY=your_openai_api_key_here
```

### Akun Demo (Password: `password123`)

Tersedia tombol isi cepat untuk setiap peran di halaman `/login`:

| Role | Email | Hak Akses |
|---|---|---|
| **Operator** | `operator@kemenlu.go.id` | Input manual, Upload CSV/Excel, Ajukan Revisi, Ajukan Ulang data `rejected` |
| **Operator 2** | `operator2@kemenlu.go.id` | Simulasi konflik edit bersamaan (*Optimistic Locking*) |
| **Verifikator** | `verifikator@kemenlu.go.id` | Approve & Reject satuan maupun **batch** (`bulk-approve` / `bulk-reject`); wajib alasan penolakan; dilarang *self-approval* |
| **Viewer** | `viewer@kemenlu.go.id` | *Read-only* hanya untuk data yang telah dipublikasikan (`approved` & `is_published = 1`) |

### Pengujian Otomatis & Benchmark Performa

```powershell
# Jalankan seluruh PHPUnit feature tests (SQLite :memory:)
& "C:\xampp\php\php.exe" artisan test

# Jalankan benchmark performa 100.000 baris pada MySQL
& "C:\xampp\php\php.exe" artisan trade:benchmark-100k --rows=100000
```

Hasil verifikasi terakhir: **22 passed (160 assertions), 0 failed**.

---

## 2. Database Schema & Contoh Data

### Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    users ||--o{ upload_batches : "mengunggah"
    users ||--o{ trade_record_versions : "mengajukan (submitted_by)"
    users ||--o{ trade_record_versions : "memverifikasi (verified_by)"
    users ||--o{ audit_logs : "melakukan aksi"

    countries ||--o{ trade_records : "reporter_country_id"
    countries ||--o{ trade_records : "partner_country_id"
    products ||--o{ trade_records : "product_id"
    data_sources ||--o{ trade_records : "data_source_id"

    trade_records ||--o{ trade_record_versions : "memiliki versi (append-only)"
    trade_records }o--o| trade_record_versions : "current_version_id (published)"

    upload_batches ||--o{ raw_import_rows : "memuat baris staging"
    upload_batches ||--o{ trade_record_versions : "sumber batch"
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
        string status "pending_verification | approved | rejected | superseded"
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
        int total_rows
        int valid_rows
        int duplicate_rows
        int revision_rows
        int invalid_rows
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
        string classification "new | exact_duplicate | revision | multi_source | invalid"
        json validation_errors
        bigint linked_version_id FK "nullable"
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
        string user_agent
        timestamp created_at
    }
```

### Ringkasan Struktur Tabel & Integritas Data

| Tabel | Primary Key | Unique / Foreign Key & Index Utama | Peran |
|---|---|---|---|
| `users` | `id` | `UNIQUE(email)`, `INDEX(role)` | Akun pengguna & peran RBAC (`operator`, `verifikator`, `viewer`). |
| `countries` | `id` | `UNIQUE(iso_code)`, `UNIQUE(name)` | Master negara reporter & partner (normalisasi 3NF). |
| `products` | `id` | `UNIQUE(hs_code)`, `INDEX(chapter)` | Master produk / kode HS. |
| `data_sources` | `id` | `UNIQUE(code)`, `UNIQUE(name)` | Master sumber data (`Trade Map`, `UN Comtrade`, `BPS Indonesia`). Sumber baru dapat ditambah via `INSERT` tanpa `ALTER TABLE`. |
| `trade_records` | `id` | `UNIQUE uq_trade_business_key(reporter_country_id, partner_country_id, product_id, year, trade_type, data_source_id)`, FK master (`RESTRICT`), `current_version_id` (`SET NULL`), composite index `(reporter, year, trade_type, data_source)`, `(partner, year)`, `(product, year)` | Identitas unik seri perdagangan per sumber data + pointer ke versi terpublikasi & kolom `lock_version` (*optimistic locking*). |
| `trade_record_versions` | `id` | `UNIQUE uq_record_version(trade_record_id, version_number)`, FK `trade_record_id` (`CASCADE`), `submitted_by` (`RESTRICT`), `verified_by` (`SET NULL`), `INDEX(row_fingerprint)`, `INDEX(is_published, trade_record_id)` | Riwayat versi nilai secara *append-only* beserta status verifikasi, pengaju, verifikator, waktu, dan alasan penolakan. |
| `upload_batches` | `id` | FK `uploaded_by`, `INDEX(file_hash)`, `INDEX(status)` | Metadata unggahan file & proteksi *double upload* via SHA-256 `file_hash`. |
| `raw_import_rows` | `id` | FK `upload_batch_id` (`SET NULL`), `linked_version_id` (`SET NULL`), `INDEX(row_fingerprint)`, `INDEX(classification)` | Area *staging* validasi baris mentah sebelum masuk tabel inti. |
| `audit_logs` | `id` | FK `user_id` (`SET NULL`), `INDEX(action)`, `INDEX(created_at)`, `INDEX(auditable_type, auditable_id)` | Rekam jejak aktivitas sistem (`old_values` & `new_values` JSON, IP, User-Agent). |

**Aturan Integritas & Anti Penghitungan Ganda:**
- Nilai uang menggunakan `DECIMAL(18, 2)` (`>= 0`); `trade_type` dibatasi `export` / `import`; `year` `1990–2100`.
- Seluruh agregasi (Dashboard, REST API, SQL Query #3 & #4, AI Asisten) **hanya** menggunakan **1 sumber terpilih** (`data_source_id`) dan versi terakhir terpublikasi (`JOIN trade_record_versions ON tr.current_version_id = trv.id WHERE trv.status = 'approved' AND trv.is_published = 1`).
- Pemisahan tugas: `verified_by !== submitted_by` pada proses persetujuan/penolakan.
- DDL lengkap tersedia di [App/docs/sql/schema.sql](App/docs/sql/schema.sql) dan 5 query wajib di [App/docs/sql/queries.sql](App/docs/sql/queries.sql).

### Contoh Data Awal (8 Baris Uji Soal PDF)

| ID PDF | Reporter | Partner | HS Code | Tahun | Jenis | Nilai (USD) | Sumber | Klasifikasi & Status di Database |
|---:|---|---|---|---:|---|---:|---|---|
| 1 | Indonesia | China | `1511` | 2024 | Export | `850.000` | Trade Map | `new` → `trade_record_versions` **v1** (`approved`, `is_published = 1`) |
| 2 | Indonesia | China | `1511` | 2024 | Export | `850.000` | Trade Map | `exact_duplicate` → hanya di `raw_import_rows`, **diblokir** masuk ke `trade_records` |
| 3 | Indonesia | China | `1511` | 2024 | Export | `870.000` | UN Comtrade | `multi_source` → baris `trade_records` terpisah (`approved`, `is_published = 1`) |
| 4 | Indonesia | Japan | `2701` | 2024 | Export | `750.000` | Trade Map | `new` → `trade_record_versions` **v1** (`approved`, `is_published = 1`) |
| 5 | Indonesia | Japan | `2701` | 2024 | Import | `150.000` | Trade Map | `new` → `trade_record_versions` **v1** (`approved`, `is_published = 1`) |
| 6 | Indonesia | China | `1511` | 2023 | Export | `650.000` | Trade Map | `new` → `approved` **v2** (v1 `620.000` berstatus `superseded` untuk uji histori) |
| 7 | Indonesia | Japan | `2701` | 2023 | Export | `700.000` | Trade Map | `new` → `trade_record_versions` **v1** (`approved`, `is_published = 1`) |
| 8 | Indonesia | China | `1511` | 2024 | Export | `880.000` | Trade Map | `revision` → **v2** atas ID 1 (`pending_verification`, `is_published = 0`; **tidak menggantikan** `850.000` sampai disetujui) |

**Dataset Tambahan yang Di-*seed*:**
- Data multi-mitra & multi-sumber (2022–2024) untuk `China`, `Japan`, `Singapore`, `India`, dan `South Korea` (termasuk entri `pending_verification` & `rejected` beserta alasan penolakan).
- Top 25 produk non-nol per file dari keempat dataset nyata di `Dataset/*.xls` (`United_Kingdom_export_clean.xls`, `United_Kingdom_import_clean.xls`, `United_States_of_America_export_clean.xls`, `United_States_of_America_import_clean.xls`, tahun 2021–2024; konversi nilai ribu USD × 1.000 → USD).

---

## 3. Dokumentasi REST API v1

- **Base URL:** `http://127.0.0.1:8000/api/v1`
- **Autentikasi:** Bearer Token (**Laravel Sanctum**) via header `Authorization: Bearer <TOKEN>` untuk endpoint tulis & verifikasi.
- **UI Uji Interaktif:** Tersedia di halaman `/api-docs`.
- **Spesifikasi OpenAPI 3.0:** [App/docs/openapi.yaml](App/docs/openapi.yaml).

### Daftar Endpoint

| Method | Endpoint | Auth / Role | Deskripsi |
|---|---|---|---|
| `POST` | `/auth/token` | Publik | Menerbitkan Sanctum Bearer Token dari email & password |
| `GET` | `/trade-data` | Publik | Mengambil daftar data perdagangan **terpublikasi** (filter, sorting, pagination) |
| `GET` | `/trade-data/{id}` | Publik | Detail 1 rekam terpublikasi beserta histori versi `approved` / `superseded` |
| `POST` | `/trade-data` | `Sanctum` + `operator` | Menambah data baru (v1) atau mengusulkan revisi ke antrean `pending_verification` |
| `PUT` | `/trade-data/{id}` | `Sanctum` + `operator` | Mengajukan revisi dengan *optimistic locking* (`expected_lock_version`) |
| `POST` | `/verification/{version}/approve` | `Sanctum` + `verifikator` | Menyetujui & mempublikasikan 1 versi + invalidasi cache dashboard |
| `POST` | `/verification/{version}/reject` | `Sanctum` + `verifikator` | Menolak 1 versi (`rejection_reason` wajib minimal 5 karakter) |
| `POST` | `/verification/bulk-approve` | `Sanctum` + `verifikator` | Menyetujui & mempublikasikan beberapa versi sekaligus (cache invalidated 1×) |
| `POST` | `/verification/bulk-reject` | `Sanctum` + `verifikator` | Menolak beberapa versi sekaligus (`rejection_reason` wajib) |
| `GET` | `/dashboard/summary` | Publik | Ringkasan KPI, Top 5 mitra, tren produk/tahun, perbandingan sumber, & status verifikasi |
| `POST` | `/ai/ask` | Publik | Tanya jawab bahasa natural berbasis SQL *read-only* terverifikasi |

### Query Parameters `GET /api/v1/trade-data`

| Parameter | Contoh | Keterangan |
|---|---|---|
| `reporter` | `Indonesia` | Filter nama negara reporter |
| `partner` | `Japan` | Filter nama negara mitra |
| `year` | `2024` | Filter tahun perdagangan |
| `hs_code` | `2701` | Filter kode HS (tanda kutip `'` otomatis dibersihkan) |
| `trade_type` | `export` / `import` | Filter arus perdagangan (`ekspor`/`impor` juga diterima) |
| `source` | `Trade Map` | Filter nama sumber data |
| `search` | `coal` | Pencarian bebas pada negara mitra, kode HS, atau nama produk |
| `sort_by` | `year` / `partner` / `hs_code` / `value_usd` / `source` | Kolom pengurutan (default: `year`) |
| `sort_dir` | `asc` / `desc` | Arah pengurutan (default: `desc`) |
| `per_page` | `15` | Jumlah item per halaman (1–100, default: `15`) |
| `page` | `1` | Nomor halaman |

### Contoh Request & Response

#### A. Ambil Data Terpublikasi (`GET /api/v1/trade-data`)
```bash
curl "http://127.0.0.1:8000/api/v1/trade-data?reporter=Indonesia&partner=Japan&year=2024&hs_code=2701&per_page=10"
```
Contoh response (`200 OK`):
```json
{
  "status": "success",
  "meta": {
    "current_page": 1,
    "per_page": 10,
    "total": 3,
    "last_page": 1,
    "published_only": true
  },
  "data": [
    {
      "id": 3,
      "reporter": "Indonesia",
      "partner": "Japan",
      "hs_code": "2701",
      "product_name": "Coal; briquettes, ovoids and similar solid fuels (Batu Bara)",
      "year": 2024,
      "trade_type": "export",
      "source": "Trade Map",
      "value_usd": 750000,
      "version_number": 1,
      "lock_version": 1,
      "verified_at": "2026-10-03T10:00:00.000000Z"
    }
  ]
}
```

#### B. Terbitkan Sanctum Bearer Token (`POST /api/v1/auth/token`)
```bash
curl -X POST "http://127.0.0.1:8000/api/v1/auth/token" \
  -H "Content-Type: application/json" \
  -d '{"email":"operator@kemenlu.go.id","password":"password123","device_name":"curl-client"}'
```
Contoh response (`200 OK`):
```json
{
  "token": "1|abc123xyz...",
  "token_type": "Bearer",
  "user": {
    "id": 1,
    "name": "Budi Santoso",
    "email": "operator@kemenlu.go.id",
    "role": "operator"
  }
}
```

#### C. Tambah Data Baru / Revisi (`POST` & `PUT /api/v1/trade-data` — Operator)
```bash
# Tambah data baru (Operator)
curl -X POST "http://127.0.0.1:8000/api/v1/trade-data" \
  -H "Authorization: Bearer <TOKEN_OPERATOR>" \
  -H "Content-Type: application/json" \
  -d '{"reporter":"Indonesia","partner":"Japan","hs_code":"2701","year":2024,"trade_type":"export","value_usd":765000,"source":"Trade Map","change_notes":"Koreksi Q4"}'

# Revisi dengan optimistic locking (Operator)
curl -X PUT "http://127.0.0.1:8000/api/v1/trade-data/3" \
  -H "Authorization: Bearer <TOKEN_OPERATOR>" \
  -H "Content-Type: application/json" \
  -d '{"value_usd":765000,"expected_lock_version":1,"change_notes":"Revisi nilai"}'
```
Jika `expected_lock_version` sudah usang karena diedit operator lain → `409 Conflict`.
Jika request yang sama dilakukan menggunakan token **Viewer** → `403 Forbidden` (otomatis dicatat ke `audit_logs` sebagai `api.unauthorized_attempt`):
```json
{
  "message": "Akses ditolak. Role Anda (Viewer) tidak memiliki kewenangan untuk melakukan tindakan ini.",
  "required_roles": ["operator"],
  "your_role": "viewer"
}
```

#### D. Batch Verifikasi (`bulk-approve` & `bulk-reject` — Verifikator)
```bash
# Batch Approve
curl -X POST "http://127.0.0.1:8000/api/v1/verification/bulk-approve" \
  -H "Authorization: Bearer <TOKEN_VERIFIKATOR>" \
  -H "Content-Type: application/json" \
  -d '{"version_ids":[7,8,9],"notes":"Disetujui massal Q4"}'

# Batch Reject (rejection_reason wajib)
curl -X POST "http://127.0.0.1:8000/api/v1/verification/bulk-reject" \
  -H "Authorization: Bearer <TOKEN_VERIFIKATOR>" \
  -H "Content-Type: application/json" \
  -d '{"version_ids":[10,11],"rejection_reason":"Satuan nilai perlu diperiksa ulang"}'
```
Contoh response `bulk-approve` (`200 OK`):
```json
{
  "status": "success",
  "message": "3 data disetujui, dipublikasikan, dan cache dashboard telah diperbarui.",
  "data": {
    "approved_count": 3,
    "approved_ids": [7, 8, 9],
    "skipped_count": 0,
    "skipped": []
  }
}
```

#### E. AI Asisten (`POST /api/v1/ai/ask`)
```bash
curl -X POST "http://127.0.0.1:8000/api/v1/ai/ask" \
  -H "Content-Type: application/json" \
  -d '{"question":"Berapa nilai ekspor Indonesia ke Jepang pada 2024?"}'
```
Respons menyertakan `status` (`verified_from_db` | `no_supporting_data` | `out_of_scope`), `answer`, `executed_sql`, `bindings`, `evidence_rows`, dan hasil verifikasi angka `verification.passed`.

### Kode Status HTTP

| Status | Arti |
|---|---|
| `200 OK` | Permintaan berhasil (`GET`, `auth/token`, `approve`/`reject`, `ai/ask`) |
| `201 Created` | Data baru atau usulan revisi berhasil disimpan (`pending_verification`) |
| `401 Unauthorized` | Token Sanctum tidak dikirim / tidak valid |
| `403 Forbidden` | Peran tidak memiliki izin atau percobaan *self-approval* |
| `404 Not Found` | Data tidak ditemukan atau belum dipublikasikan |
| `409 Conflict` | Konflik *optimistic locking* (`expected_lock_version` tidak sesuai) |
| `422 Unprocessable Entity` | Validasi gagal, duplikasi persis, atau alasan penolakan kosong |

---

## Tautan Dokumentasi Lengkap (`App/docs/`)
- [App/docs/README.md](App/docs/README.md) — Indeks dokumentasi
- [App/docs/DATABASE_DESIGN.md](App/docs/DATABASE_DESIGN.md) — ERD, normalisasi 3NF, dan aturan integritas
- [App/docs/sql/schema.sql](App/docs/sql/schema.sql) — DDL MySQL lengkap
- [App/docs/sql/queries.sql](App/docs/sql/queries.sql) — 5 Query SQL wajib Bagian 1B
- [App/docs/PROBLEM_SOLVING.md](App/docs/PROBLEM_SOLVING.md) — Analisis & hasil benchmark 100.000 baris (Bagian 4A)
- [App/docs/openapi.yaml](App/docs/openapi.yaml) — Spesifikasi OpenAPI 3.0
- [App/docs/AI_USAGE_LOG.md](App/docs/AI_USAGE_LOG.md) — Catatan transparansi penggunaan AI
