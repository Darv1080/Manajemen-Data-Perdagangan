# Analisis Problem Solving & Evaluasi Sistem (Bagian 4A)

Dokumen ini menganalisis 5 permasalahan operasional yang dilaporkan setelah sistem digunakan, solusi pencegahan pada SIM-Dagang Kemenlu RI, bukti simulasi, serta pendekatan lanjutan untuk skala produksi.

---

## Kasus 1: Operator mengunggah file yang sama dua kali sehingga nilai dashboard berlipat ganda

- **Kemungkinan Penyebab**:
  - Endpoint upload langsung melakukan `INSERT` tanpa pengecekan *idempotency* (hash file) atau constraint unik pada level database.
  - Tidak ada pemisahan antara tabel staging dan tabel transaksi terpublikasi.
  - Agregasi dashboard tidak memfilter duplikasi atau versi aktif.
- **Solusi yang Diterapkan di Sistem**:
  1. Menghitung `SHA-256 file_hash` saat upload dan memeriksa `upload_batches` yang sudah berstatus `committed`. Jika sama → batch otomatis ditandai `duplicate_file_blocked` dan tombol commit dinonaktifkan.
  2. Validasi `row_fingerprint` (hash business key + `value_usd`) mendeteksi duplikat intra-file maupun duplikat terhadap database.
  3. Constraint database `UNIQUE uq_trade_business_key` menjadi benteng terakhir.
- **Simulasi**: Dapat diuji di halaman `/simulations` (**Kasus #1**), di `UploadAndDeduplicationTest`, dan `ProblemSimulationTest`.
- **Pendekatan Lanjutan (Enterprise)**: Gunakan *idempotency key* berbasis Redis untuk mencegah *race condition* upload file identik secara simultan di beberapa node, serta *normalized semantic hashing* apabila file yang sama disimpan ulang dalam format berbeda (`.csv` vs `.xlsx`).

---

## Kasus 2: Dua operator memperbarui data yang sama dalam waktu hampir bersamaan

- **Kemungkinan Penyebab**:
  - Tidak ada mekanisme *concurrency control* (optimistic/pessimistic locking), sehingga terjadi *lost update* — operator kedua diam-diam menimpa perubahan operator pertama.
- **Solusi yang Diterapkan di Sistem**:
  1. Kolom `lock_version` pada `trade_records`.
  2. Form revisi (`/trade-data/{id}/revise`) dan API (`PUT /api/v1/trade-data/{id}`) wajib mengirimkan `expected_lock_version`.
  3. Di dalam `DB::transaction` dengan `lockForUpdate()`, sistem memverifikasi `record.lock_version === expected_lock_version`. Jika sudah berubah → lempar `OptimisticLockException` (**HTTP 409 Conflict**) dan catat `trade_record.concurrent_conflict` ke `audit_logs`.
- **Simulasi**: Dapat diuji di `/simulations` (**Kasus #2**) dan terverifikasi otomatis oleh `ProblemSimulationTest`.
- **Pendekatan Lanjutan**: Tambahkan mekanisme *merge/diff UI* sehingga operator kedua dapat membandingkan nilai baru dari operator pertama berdampingan sebelum memutuskan menyimpan ulang.

---

## Kasus 3: Viewer mencoba mengakses API untuk mengubah data

- **Kemungkinan Penyebab**:
  - Pembatasan hak akses hanya diterapkan pada tampilan antarmuka (menyembunyikan tombol di frontend), sementara endpoint REST API tidak dilindungi middleware autentikasi dan otorisasi peran (RBAC).
- **Solusi yang Diterapkan di Sistem**:
  1. Seluruh endpoint tulis (`POST/PUT /api/v1/trade-data`, `POST /api/v1/verification/...`) wajib melalui `auth:sanctum` + `role:operator` (atau `role:verifikator`).
  2. `EnsureRole` middleware langsung mengembalikan **HTTP 403 Forbidden** dan mencatat kejadian `api.unauthorized_attempt` ke `audit_logs`.
  3. Pembatasan ganda juga diterapkan di web routes, Blade UI, dan `TradeRecordPolicy`.
- **Simulasi**: Terbukti melalui `RestApiTest` & `ProblemSimulationTest` (Viewer mengirim `POST /api/v1/trade-data` dengan token valid → `403 Forbidden` + audit log tercatat), serta simulasi interaktif di `/simulations` (**Kasus #3**).
- **Pendekatan Lanjutan**: Tambahkan Sanctum *token abilities/scopes* (`trade:read`, `trade:write`, `trade:verify`), *rate limiting* per user/IP, dan integrasi SSO/OAuth2 instansi (Keycloak/SAML).

---

## Kasus 4: Setelah jumlah data mencapai 100.000 baris, pencarian & filtering lambat

- **Kemungkinan Penyebab**:
  - Query melakukan *full table scan* karena ketiadaan composite index pada kolom filter utama (`reporter`, `partner`, `product`, `year`, `trade_type`, `data_source`).
  - Memuat seluruh baris ke memori PHP/browser (*client-side pagination*).
  - Pola `LIKE '%keyword%'` tanpa index teks atau *N+1 query* saat mengambil relasi.
- **Solusi yang Diterapkan di Sistem**:
  1. Composite indexes pada `trade_records` (`idx_tr_reporter_year_type`, `idx_tr_partner_year`, `idx_tr_product_year`, `idx_tr_current_version`) dan `trade_record_versions` (`idx_trv_published`).
  2. Server-side pagination (`paginate(15)`) dan *eager loading* (`with(...)`) untuk mencegah N+1.
- **Simulasi (Benchmark 100.000 Baris)**:
  Jalankan:
  ```bash
  php artisan trade:benchmark-100k --rows=100000
  ```
  Command ini membuat tabel benchmark sementara, mengisi 100.000 baris, membandingkan `EXPLAIN` & rata-rata latensi tanpa index vs dengan composite index, lalu membersihkan tabel sementara tersebut.

  **Hasil Eksekusi Aktual (MySQL XAMPP, 100.000 baris — insert 1,9 detik, index build 0,47 detik):**
  - `EXPLAIN` tanpa index: `type=ALL`, `rows_scanned=100000`
  - `EXPLAIN` dengan composite index: `type=ref`, `key=idx_b_rep_yr_type_src`, `rows_scanned=1`

  | Skenario Query | Tanpa Index (avg) | Dengan Composite Index (avg) | Speedup |
  |---|---:|---:|---:|
  | Filter `reporter+year+type+source+SUM` | 23,37 ms | 1,91 ms | **12,24×** |
  | Filter `partner+year+ORDER BY value LIMIT 20` | 20,22 ms | 0,58 ms | **34,86×** |
  | Filter `product+year` trend | 18,12 ms | 2,35 ms | **7,71×** |
- **Pendekatan Lanjutan (>10 juta baris)**: Partisi tabel berdasarkan `year`, *materialized summary table* / *read replica*, serta *search engine* (OpenSearch/Meilisearch) untuk pencarian teks bebas.

---

## Kasus 5: Data telah disetujui, tetapi nilai pada dashboard belum berubah

- **Kemungkinan Penyebab**:
  - Dashboard membaca cache dengan TTL statis yang tidak di-*invalidate* saat event *approval* terjadi.
  - Tidak ada *single source of truth* (mis. dashboard membaca tabel agregat lama atau browser melakukan HTTP caching).
- **Solusi yang Diterapkan di Sistem**:
  1. `DashboardService` menggunakan **versioned cache key**: `dashboard:v{cache_version}:src:{id}:rep:{id}:yr:{year}:prod:{id}`.
  2. Tepat setelah transaksi `DB::transaction` pada `VerificationService::approve()` sukses di-commit, sistem memanggil `DashboardService::invalidateCache()` yang menaikkan `dashboard_cache_version` secara atomik.
  3. Permintaan dashboard berikutnya otomatis membentuk key baru dan membaca angka terbaru langsung dari database.
- **Simulasi**: Dapat diuji langsung di `/simulations` (**Kasus #5**), juga dengan menyetujui data PDF ID 8 di `/verification` dan langsung mengecek nilai ekspor China di `/dashboard`, serta terverifikasi otomatis oleh `ProblemSimulationTest`.
- **Pendekatan Lanjutan**: Pada arsitektur terdistribusi, gunakan Redis + Laravel Event (`TradeVersionApproved`) / Broadcast WebSocket (Reverb) agar dashboard pimpinan otomatis memperbarui tampilan secara *real-time* tanpa perlu refresh.
