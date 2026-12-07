-- Global Free Souq — Unified Ads Dashboard (Meta + TikTok)
-- Migration 2026-12-07: Creative Library product association (SAFETY NET).
--
-- Normally there is NOTHING to run here: the creatives table already has
-- a `product` column in sql/schema.sql, and the live database was built
-- from that schema — the product filter in the New Campaign form and the
-- Creative Library works on that column as it stands.
--
-- Run this file ONCE in phpMyAdmin ONLY if a database was ever created
-- from an older schema without the column (the library upload would then
-- fail with "Unknown column 'product'"). MariaDB (Hostinger) syntax: the
-- IF NOT EXISTS makes it a no-op when the column is already there.

ALTER TABLE creatives
    ADD COLUMN IF NOT EXISTS product VARCHAR(160) NOT NULL DEFAULT '' AFTER title;
