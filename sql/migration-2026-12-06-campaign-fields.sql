-- Global Free Souq — Unified Ads Dashboard (Meta + TikTok)
-- Migration 2026-12-06: full New Campaign form fields.
--
-- Run this file ONCE in phpMyAdmin (select the dashboard database first),
-- BEFORE using the upgraded campaign form (public/campaign_new.php).
-- It adds the brief columns the full form persists: landing page URL,
-- ad texts / headlines (JSON), description, CTA, and a settings JSON
-- (per-platform build settings + step log + external IDs).
--
-- Fresh installs do NOT need this file: sql/schema.sql already contains
-- these columns. Running it twice will fail with "Duplicate column name" —
-- that simply means it has already been applied.

ALTER TABLE campaigns
    ADD COLUMN landing_url    VARCHAR(255) NULL,
    ADD COLUMN ad_texts       TEXT NULL,
    ADD COLUMN headlines      TEXT NULL,
    ADD COLUMN ad_description TEXT NULL,
    ADD COLUMN cta            VARCHAR(40) NULL,
    ADD COLUMN settings       TEXT NULL;
