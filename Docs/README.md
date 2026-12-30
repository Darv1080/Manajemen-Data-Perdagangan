# Dokumentasi Teknis — SIM-Dagang Kemenlu RI

Folder ini berisi seluruh dokumentasi arsitektur, rancangan database, query SQL wajib, spesifikasi OpenAPI, analisis *problem solving*, dan catatan transparansi penggunaan AI untuk proyek **SIM-Dagang Kemenlu RI** (Technical Test Calon Peserta Magang 2027 — Fullstack Developer).

Aplikasi sumber berada di folder sejajar: [../App](../App/README.md).

---

## Daftar Isi

| Dokumen | Deskripsi |
|---|---|
| [DATABASE_DESIGN.md](DATABASE_DESIGN.md) | ERD (Mermaid), normalisasi 3NF, pembedaan duplikat/multi-sumber/revisi, aturan integritas (PK/FK/Unique/Index), dan penanganan data tidak lengkap. |
| [sql/schema.sql](sql/schema.sql) | DDL MySQL lengkap (`kemenlu_trade_db`) beserta komentar dan indeks komposit. |
| [sql/queries.sql](sql/queries.sql) | 5 query SQL wajib Bagian 1B (duplikat, selisih multi-sumber, top 3 pertumbuhan ekspor, neraca perdagangan, dan riwayat perubahan nilai). |
| [openapi.yaml](openapi.yaml) | Spesifikasi OpenAPI 3.0 untuk REST API v1 (termasuk endpoint *batch verification* `bulk-approve` dan `bulk-reject`). |
| [PROBLEM_SOLVING.md](PROBLEM_SOLVING.md) | Analisis 5 permasalahan operasional Bagian 4A, solusi di sistem, dan hasil aktual benchmark MySQL 100.000 baris (`12,24×`–`34,86×` speedup). |
| [AI_USAGE_LOG.md](AI_USAGE_LOG.md) | Catatan transparansi penggunaan AI sesuai instruksi umum soal. |

## Menjalankan Aplikasi

Lihat panduan instalasi, akun demo, dan contoh penggunaan cURL di [../App/README.md](../App/README.md).
