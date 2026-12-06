-- Global Free Souq — Unified Ads Dashboard (Meta + TikTok)
-- Database schema. Import once into the Hostinger MySQL database
-- (phpMyAdmin → Import, or the MySQL panel). Engine: InnoDB, utf8mb4.

CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(64)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('main','guest') NOT NULL DEFAULT 'guest',
    display_name  VARCHAR(120) NOT NULL DEFAULT '',
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_login_at TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username     VARCHAR(64) NOT NULL DEFAULT '',
    ip_address   VARCHAR(45) NOT NULL DEFAULT '',
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_attempts_user_time (username, attempted_at),
    INDEX idx_attempts_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS platform_connections (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    platform     ENUM('meta','tiktok') NOT NULL UNIQUE,
    status       ENUM('pending','connected','error') NOT NULL DEFAULT 'pending',
    account_id   VARCHAR(64) NULL,
    account_name VARCHAR(160) NULL,
    last_sync_at TIMESTAMP NULL DEFAULT NULL,
    note         VARCHAR(255) NULL,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO platform_connections (platform, status, account_id, account_name, note) VALUES
    ('meta',   'pending', '1804827687205315',  'Global Free Souq KSA',  'Waiting: owner links Facebook in Meta Accounts Center, then token is added to private config.'),
    ('tiktok', 'pending', '7715702382172422150', 'Global Free Souq1205', 'Waiting: TikTok developer app approval, then owner authorisation and token.')
ON DUPLICATE KEY UPDATE account_id = VALUES(account_id), account_name = VALUES(account_name);

CREATE TABLE IF NOT EXISTS creatives (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title         VARCHAR(160) NOT NULL,
    product       VARCHAR(160) NOT NULL DEFAULT '',
    file_name     VARCHAR(190) NOT NULL,          -- stored name inside storage/uploads
    original_name VARCHAR(190) NOT NULL DEFAULT '',
    mime          VARCHAR(64)  NOT NULL DEFAULT '',
    size_bytes    BIGINT UNSIGNED NOT NULL DEFAULT 0,
    notes         VARCHAR(255) NULL,
    uploaded_by   INT UNSIGNED NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_creatives_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS campaigns (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    platform           ENUM('meta','tiktok') NOT NULL,
    external_id        VARCHAR(64) NULL,           -- platform campaign ID, set at token phase
    name               VARCHAR(190) NOT NULL,
    product            VARCHAR(160) NOT NULL DEFAULT '',
    countries          VARCHAR(120) NOT NULL DEFAULT '',  -- comma list: SA,AE,OM,QA,KW,BH
    daily_budget       DECIMAL(12,2) NOT NULL DEFAULT 0,
    currency           VARCHAR(8) NOT NULL DEFAULT 'SAR', -- meta account SAR; tiktok account QAR
    status             ENUM('draft_local','awaiting_connection','paused','active','archived','error')
                       NOT NULL DEFAULT 'draft_local',
    creative_id        INT UNSIGNED NULL,
    landing_url        VARCHAR(255) NULL,          -- product page the ad sends people to
    ad_texts           TEXT NULL,                  -- JSON array of primary texts (Meta: up to 5; TikTok: 1)
    headlines          TEXT NULL,                  -- JSON array of headlines (Meta: up to 5)
    ad_description     TEXT NULL,
    cta                VARCHAR(40) NULL,           -- platform CTA code, e.g. SHOP_NOW
    settings           TEXT NULL,                  -- JSON: per-platform build settings + step log + external IDs
    created_by         INT UNSIGNED NULL,
    created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_campaigns_creative FOREIGN KEY (creative_id) REFERENCES creatives(id) ON DELETE SET NULL,
    CONSTRAINT fk_campaigns_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_campaigns_platform (platform),
    INDEX idx_campaigns_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS daily_stats (
    id                 BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    platform           ENUM('meta','tiktok') NOT NULL,
    campaign_id        INT UNSIGNED NULL,          -- local campaigns.id when matched
    external_campaign_id VARCHAR(64) NOT NULL DEFAULT '',
    campaign_name      VARCHAR(190) NOT NULL DEFAULT '',
    stat_date          DATE NOT NULL,
    impressions        BIGINT UNSIGNED NOT NULL DEFAULT 0,
    clicks             BIGINT UNSIGNED NOT NULL DEFAULT 0,
    spend              DECIMAL(12,2) NOT NULL DEFAULT 0,
    currency           VARCHAR(8) NOT NULL DEFAULT '',
    results            DECIMAL(12,2) NOT NULL DEFAULT 0,  -- purchases / conversions
    created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_stats_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE SET NULL,
    UNIQUE KEY uq_stats (platform, external_campaign_id, stat_date),
    INDEX idx_stats_date (stat_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS campaign_daily_stats (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    platform     VARCHAR(20) NOT NULL,
    campaign_id  VARCHAR(64) NOT NULL,           -- the platform's own campaign ID
    campaign_name VARCHAR(255) NOT NULL DEFAULT '',
    status       VARCHAR(40) NOT NULL DEFAULT '', -- platform status text, e.g. ACTIVE / PAUSED
    stat_date    DATE NOT NULL,
    spend        DECIMAL(12,2) NOT NULL DEFAULT 0,
    impressions  BIGINT NOT NULL DEFAULT 0,
    clicks       BIGINT NOT NULL DEFAULT 0,
    results      DECIMAL(12,2) NOT NULL DEFAULT 0, -- purchases / conversions
    currency     VARCHAR(8) NOT NULL DEFAULT '',
    updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_campaign_day (platform, campaign_id, stat_date),
    KEY idx_platform_date (platform, stat_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
