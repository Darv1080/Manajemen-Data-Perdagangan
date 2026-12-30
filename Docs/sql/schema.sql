-- =====================================================================
-- SIM-DAGANG KEMENLU RI — MySQL Database Schema (DDL)
-- Sistem Informasi Manajemen Data Perdagangan Internasional
-- =====================================================================

CREATE DATABASE IF NOT EXISTS kemenlu_trade_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE kemenlu_trade_db;

-- 1. Master Pengguna & RBAC (operator | verifikator | viewer)
CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    email_verified_at TIMESTAMP NULL,
    password VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'viewer',
    remember_token VARCHAR(100) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_users_role (role)
) ENGINE=InnoDB;

-- 2. Master Negara (Reporter & Partner)
CREATE TABLE countries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    iso_code VARCHAR(10) NULL UNIQUE,
    name VARCHAR(120) NOT NULL UNIQUE,
    region VARCHAR(80) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB;

-- 3. Master Produk (HS Code)
CREATE TABLE products (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hs_code VARCHAR(20) NOT NULL UNIQUE,
    name VARCHAR(500) NOT NULL,
    chapter VARCHAR(10) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_products_chapter (chapter)
) ENGINE=InnoDB;

-- 4. Master Sumber Data (Ekstensibel tanpa ALTER TABLE trade_records)
CREATE TABLE data_sources (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL UNIQUE,
    priority INT UNSIGNED NOT NULL DEFAULT 100,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB;

-- 5. Batch Unggahan File CSV / Excel (Idempotency via SHA-256 file_hash)
CREATE TABLE upload_batches (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    filename VARCHAR(255) NOT NULL,
    file_hash CHAR(64) NOT NULL,
    format VARCHAR(30) NOT NULL,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    valid_rows INT UNSIGNED NOT NULL DEFAULT 0,
    duplicate_rows INT UNSIGNED NOT NULL DEFAULT 0,
    revision_rows INT UNSIGNED NOT NULL DEFAULT 0,
    invalid_rows INT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(30) NOT NULL DEFAULT 'previewed',
    validation_summary JSON NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_upload_file_hash (file_hash),
    INDEX idx_upload_status (status),
    CONSTRAINT fk_upload_user FOREIGN KEY (uploaded_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- 6. Identitas Unik Entitas Data Perdagangan (per Sumber Data)
CREATE TABLE trade_records (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reporter_country_id BIGINT UNSIGNED NOT NULL,
    partner_country_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    year SMALLINT UNSIGNED NOT NULL,
    trade_type VARCHAR(10) NOT NULL COMMENT 'export | import',
    data_source_id BIGINT UNSIGNED NOT NULL,
    current_version_id BIGINT UNSIGNED NULL COMMENT 'Pointer versi terakhir yang APPROVED & PUBLISHED',
    lock_version INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Optimistic locking untuk cegah lost update',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_trade_business_key (reporter_country_id, partner_country_id, product_id, year, trade_type, data_source_id),
    INDEX idx_tr_reporter_year_type (reporter_country_id, year, trade_type, data_source_id),
    INDEX idx_tr_partner_year (partner_country_id, year),
    INDEX idx_tr_product_year (product_id, year),
    INDEX idx_tr_current_version (current_version_id),
    CONSTRAINT fk_tr_reporter FOREIGN KEY (reporter_country_id) REFERENCES countries(id),
    CONSTRAINT fk_tr_partner FOREIGN KEY (partner_country_id) REFERENCES countries(id),
    CONSTRAINT fk_tr_product FOREIGN KEY (product_id) REFERENCES products(id),
    CONSTRAINT fk_tr_source FOREIGN KEY (data_source_id) REFERENCES data_sources(id)
) ENGINE=InnoDB;

-- 7. Riwayat Versi Nilai (Append-Only Versioning & Verification Workflow)
CREATE TABLE trade_record_versions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    trade_record_id BIGINT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    value_usd DECIMAL(18, 2) NOT NULL,
    status VARCHAR(30) NOT NULL COMMENT 'pending_verification | approved | rejected | superseded',
    change_type VARCHAR(20) NOT NULL DEFAULT 'initial' COMMENT 'initial | revision | resubmission',
    change_notes TEXT NULL,
    submitted_by BIGINT UNSIGNED NOT NULL,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    verified_by BIGINT UNSIGNED NULL,
    verified_at TIMESTAMP NULL,
    rejection_reason TEXT NULL,
    upload_batch_id BIGINT UNSIGNED NULL,
    row_fingerprint CHAR(64) NOT NULL,
    is_published TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_record_version (trade_record_id, version_number),
    INDEX idx_trv_status (status),
    INDEX idx_trv_fingerprint (row_fingerprint),
    INDEX idx_trv_published (is_published, trade_record_id),
    CONSTRAINT fk_trv_record FOREIGN KEY (trade_record_id) REFERENCES trade_records(id) ON DELETE CASCADE,
    CONSTRAINT fk_trv_submitter FOREIGN KEY (submitted_by) REFERENCES users(id),
    CONSTRAINT fk_trv_verifier FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_trv_batch FOREIGN KEY (upload_batch_id) REFERENCES upload_batches(id) ON DELETE SET NULL
) ENGINE=InnoDB;

ALTER TABLE trade_records
    ADD CONSTRAINT fk_tr_current_version
    FOREIGN KEY (current_version_id) REFERENCES trade_record_versions(id) ON DELETE SET NULL;

-- 8. Staging Baris Mentah Unggahan (Deteksi Duplikat & Validasi Sebelum Commit)
CREATE TABLE raw_import_rows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    upload_batch_id BIGINT UNSIGNED NULL,
    source_row_number INT UNSIGNED NULL,
    reporter_name VARCHAR(120) NULL,
    partner_name VARCHAR(120) NULL,
    hs_code VARCHAR(20) NULL,
    year SMALLINT UNSIGNED NULL,
    trade_type VARCHAR(20) NULL,
    value_usd DECIMAL(18, 2) NULL,
    source_name VARCHAR(120) NULL,
    row_fingerprint CHAR(64) NULL,
    business_key_hash CHAR(64) NULL,
    classification VARCHAR(30) NOT NULL COMMENT 'new | exact_duplicate | revision | multi_source | invalid',
    validation_errors JSON NULL,
    linked_version_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_raw_fingerprint (row_fingerprint),
    INDEX idx_raw_biz_hash (business_key_hash),
    INDEX idx_raw_classification (classification),
    CONSTRAINT fk_raw_batch FOREIGN KEY (upload_batch_id) REFERENCES upload_batches(id) ON DELETE SET NULL,
    CONSTRAINT fk_raw_version FOREIGN KEY (linked_version_id) REFERENCES trade_record_versions(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 9. Audit Log Aktivitas Sistem
CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    action VARCHAR(60) NOT NULL,
    auditable_type VARCHAR(120) NULL,
    auditable_id BIGINT UNSIGNED NULL,
    old_values JSON NULL,
    new_values JSON NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_action (action),
    INDEX idx_audit_created (created_at),
    INDEX idx_audit_target (auditable_type, auditable_id),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
