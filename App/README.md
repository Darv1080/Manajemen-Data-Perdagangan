# SIM-Dagang Kemenlu RI — Aplikasi Web Fullstack

Prototipe sistem informasi manajemen data perdagangan internasional untuk **Technical Test Calon Peserta Magang 2027 — Posisi Fullstack Developer (Kementerian Luar Negeri RI)**.

> Dokumentasi teknis lengkap (ERD, SQL DDL, 5 Query SQL, OpenAPI spec, analisis *problem solving*, dan log transparansi AI) dipisahkan di folder sejajar: **[../Docs/](../Docs/README.md)**.

---

## Tech Stack
- **Backend:** PHP 8.2.12 · Laravel 12 · Laravel Sanctum (API Auth)
- **Database:** MySQL (XAMPP `kemenlu_trade_db`) + SQLite `:memory:` untuk automated testing
- **Import Excel/CSV:** `shuchkin/simplexls` (`.xls`), `shuchkin/simplexlsx` (`.xlsx`), dan native CSV parser
- **Frontend:** Blade + Tailwind CSS (CDN) + Alpine.js 3 (CDN) + Chart.js 4 (CDN)

---

## Ringkasan Fitur
- **RBAC Frontend & Backend:** `Operator` (input, upload, revisi), `Verifikator` (approve/reject satuan & **batch**, wajib alasan penolakan, blokir *self-approval*), `Viewer` (*read-only* data terpublikasi).
- **Data Versioning & Anti-Duplikasi:** *Append-only* `trade_record_versions`, deteksi SHA-256 `file_hash`, *optimistic locking* (`lock_version` → `409 Conflict`), serta pembedaan duplikat persis (PDF ID 2), multi-sumber (PDF ID 3), dan revisi (PDF ID 8).
- **Dashboard Eksekutif (`/dashboard`):** 5 visualisasi Chart.js dinamis dari database menggunakan 1 sumber agregasi terpilih & *versioned cache invalidation*.
- **REST API v1 (`/api/v1/...`):** Filter `reporter`, `partner`, `year`, `hs_code`, `trade_type`, `source`, `search`, sorting, pagination, serta endpoint tulis/verifikasi satuan & batch terproteksi Sanctum.
- **SQL Explorer (`/sql-explorer`), Simulasi Evaluasi (`/simulations`), & AI Asisten (`/ai-assistant`).**

---

## Cara Menjalankan Secara Lokal

### Prasyarat
- PHP 8.2+ (mis. XAMPP di `C:\xampp\php\php.exe`)
- MySQL berjalan (service `mysql` di XAMPP)

### Langkah Instalasi
```powershell
# 1. Buat database MySQL
& "C:\xampp\mysql\bin\mysql.exe" -u root -e "CREATE DATABASE IF NOT EXISTS kemenlu_trade_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 2. Jalankan migrasi & seeder (8 baris soal PDF + data multi-sumber + sampel Dataset/*.xls)
& "C:\xampp\php\php.exe" artisan migrate:fresh --seed

# 3. (Opsional) Impor SELURUH baris dari keempat file Dataset/*.xls
& "C:\xampp\php\php.exe" artisan trade:import-dataset --limit=0

# 4. Jalankan server pengembangan
& "C:\xampp\php\php.exe" artisan serve
```
Buka browser di **http://127.0.0.1:8000**

---

## Akun Demo (Password: `password123`)

| Role | Email | Hak Akses |
|---|---|---|
| **Operator** | `operator@kemenlu.go.id` | Input manual, Upload CSV/Excel, Ajukan Revisi, Ajukan Ulang Rejected |
| **Operator 2** | `operator2@kemenlu.go.id` | Uji konflik edit bersamaan (*Optimistic Locking*) |
| **Verifikator** | `verifikator@kemenlu.go.id` | Approve & Reject (satuan maupun **batch**; wajib alasan penolakan) |
| **Viewer** | `viewer@kemenlu.go.id` | Read-only data yang telah dipublikasikan |

---

## Contoh Penggunaan REST API (`cURL`)

```bash
# 1. Ambil data terpublikasi (Indonesia -> Japan, 2024, HS 2701)
curl "http://127.0.0.1:8000/api/v1/trade-data?reporter=Indonesia&partner=Japan&year=2024&hs_code=2701&per_page=10"

# 2. Terbitkan token Sanctum
curl -X POST "http://127.0.0.1:8000/api/v1/auth/token" \
  -H "Content-Type: application/json" \
  -d '{"email":"verifikator@kemenlu.go.id","password":"password123"}'

# 3. Batch Approve (khusus Verifikator)
curl -X POST "http://127.0.0.1:8000/api/v1/verification/bulk-approve" \
  -H "Authorization: Bearer <TOKEN_VERIFIKATOR>" \
  -H "Content-Type: application/json" \
  -d '{"version_ids":[1,2,3],"notes":"Disetujui massal Q4"}'

# 4. Batch Reject (khusus Verifikator, alasan wajib)
curl -X POST "http://127.0.0.1:8000/api/v1/verification/bulk-reject" \
  -H "Authorization: Bearer <TOKEN_VERIFIKATOR>" \
  -H "Content-Type: application/json" \
  -d '{"version_ids":[4,5],"rejection_reason":"Satuan nilai perlu diperiksa ulang"}'
```

---

## Pengujian Otomatis & Benchmark

```powershell
# Jalankan seluruh PHPUnit feature tests (SQLite :memory:)
& "C:\xampp\php\php.exe" artisan test

# Jalankan benchmark performa 100.000 baris pada MySQL
& "C:\xampp\php\php.exe" artisan trade:benchmark-100k --rows=100000
```

---

## Tautan Dokumentasi (`../Docs/`)
- [../Docs/README.md](../Docs/README.md) — Indeks dokumentasi lengkap
- [../Docs/DATABASE_DESIGN.md](../Docs/DATABASE_DESIGN.md) — ERD (Mermaid), normalisasi, dan integritas data
- [../Docs/sql/schema.sql](../Docs/sql/schema.sql) — DDL MySQL lengkap
- [../Docs/sql/queries.sql](../Docs/sql/queries.sql) — 5 Query SQL wajib Bagian 1B
- [../Docs/PROBLEM_SOLVING.md](../Docs/PROBLEM_SOLVING.md) — Analisis & hasil benchmark 5 masalah sistem (Bagian 4A)
- [../Docs/openapi.yaml](../Docs/openapi.yaml) — Spesifikasi OpenAPI 3.0
- [../Docs/AI_USAGE_LOG.md](../Docs/AI_USAGE_LOG.md) — Catatan transparansi penggunaan AI
