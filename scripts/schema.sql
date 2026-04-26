-- ============================================================
-- Customs Ingestion System — Database Schema
-- MySQL 8.0+
-- ============================================================

CREATE DATABASE IF NOT EXISTS customs_ingestion
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE customs_ingestion;

-- ────────────────────────────────────────────────────────────
-- Processed emails
-- ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS emails (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gmail_message_id VARCHAR(64)   NOT NULL,
    sender          VARCHAR(255)  NOT NULL,
    subject         VARCHAR(500)  DEFAULT NULL,
    body            LONGTEXT      DEFAULT NULL,
    request_id      VARCHAR(64)   DEFAULT NULL  COMMENT 'Format: REQ_\\d+',
    job_number      VARCHAR(64)   DEFAULT NULL,
    agent_name      VARCHAR(255)  DEFAULT NULL,
    importer_name   VARCHAR(255)  DEFAULT NULL,
    consignee       VARCHAR(255)  DEFAULT NULL,
    shipper         VARCHAR(255)  DEFAULT NULL,
    status          ENUM('success','partial','failed') NOT NULL DEFAULT 'success',
    error_message   TEXT          DEFAULT NULL,
    received_at     DATETIME      DEFAULT NULL  COMMENT 'Original email date',
    processed_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uq_gmail_id (gmail_message_id),
    INDEX      idx_request_id  (request_id),
    INDEX      idx_job_number  (job_number),
    INDEX      idx_sender      (sender),
    INDEX      idx_processed   (processed_at),
    INDEX      idx_status      (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ────────────────────────────────────────────────────────────
-- Email attachments stored in Azure Blob Storage
-- ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS attachments (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email_id   BIGINT UNSIGNED NOT NULL,
    file_name  VARCHAR(500)    NOT NULL,
    mime_type  VARCHAR(128)    DEFAULT 'application/octet-stream',
    file_size  BIGINT UNSIGNED DEFAULT 0   COMMENT 'Size in bytes',
    blob_path  VARCHAR(1024)   NOT NULL    COMMENT 'Path inside Azure container',
    azure_url  VARCHAR(2048)   NOT NULL    COMMENT 'Full public/SAS URL',
    created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_attachment_email
        FOREIGN KEY (email_id) REFERENCES emails (id)
        ON DELETE CASCADE,

    INDEX idx_email_id  (email_id),
    INDEX idx_file_name (file_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ────────────────────────────────────────────────────────────
-- Processing log (optional — useful for debugging)
-- ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS processing_log (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    level       VARCHAR(16)    NOT NULL DEFAULT 'info',
    message     TEXT           NOT NULL,
    context     JSON           DEFAULT NULL,
    created_at  DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_level      (level),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
