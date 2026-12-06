-- Global Free Souq — Unified Ads Dashboard (Meta + TikTok)
-- Migration 2026-12-06: per-campaign daily stats.
--
-- Run this file ONCE in phpMyAdmin (select the dashboard database first),
-- BEFORE the next stats sync after the campaign-stats code is deployed.
-- It creates the table cron/pull_stats.php fills from each platform's
-- per-campaign report and public/campaigns.php displays.
--
-- Fresh installs do NOT need this file: sql/schema.sql already contains
-- the table. The CREATE uses IF NOT EXISTS, so running this file twice is
-- harmless — the second run simply changes nothing.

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
