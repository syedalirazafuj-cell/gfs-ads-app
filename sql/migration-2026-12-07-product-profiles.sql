-- Global Free Souq — Unified Ads Dashboard (Meta + TikTok)
-- Migration 2026-12-07: Auto-fill product profiles for the New Campaign form.
--
-- Creates ONE new table, `product_profiles`: the saved per-product defaults
-- the New Campaign form's AUTO mode fills in from (landing page, countries,
-- per-platform budgets / age / gender / placements / bid / CTA, and the
-- Meta ad texts + headlines + description and the TikTok ad text).
--
-- It also SEEDS the seven store products:
--   * Ginseng Five Treasure Tea and Dr. Melaxin Eye Cream get their full
--     profiles from the campaigns actually run in Dec 2026 (see the notes
--     inside the INSERTs below).
--   * The other five products get ONLY their country lists (the countries
--     each product is actually sold in) — every other field stays at the
--     form defaults / empty for the owner to complete on the dashboard's
--     Product Profiles page. No ad text is invented for them.
--
-- Seeds use INSERT IGNORE: running this file again never overwrites a
-- profile the owner has since edited on the Product Profiles page.
--
-- Run ONCE in phpMyAdmin (select the dashboard database → Import).
-- Until it is run, the dashboard keeps working exactly as before: the
-- New Campaign form's Auto mode simply shows "setup pending" and Manual
-- mode is untouched. Fresh installs don't need this file — sql/schema.sql
-- already contains the table and the same seeds.

CREATE TABLE IF NOT EXISTS product_profiles (
    id                             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product                        VARCHAR(160) NOT NULL UNIQUE,   -- exact product name, as in campaigns/creatives
    landing_url                    VARCHAR(255) NULL,              -- product page the ad sends people to
    countries                      VARCHAR(120) NOT NULL DEFAULT '', -- comma list: SA,AE,OM,QA,KW,BH
    -- Meta defaults
    meta_daily_budget              DECIMAL(12,2) NULL,             -- SAR/day; NULL = leave the form field empty
    meta_advantage_campaign_budget TINYINT(1) NOT NULL DEFAULT 0,
    meta_age_min                   SMALLINT NOT NULL DEFAULT 18,
    meta_age_max                   SMALLINT NOT NULL DEFAULT 65, -- 65 = 65+
    meta_gender                    VARCHAR(10) NOT NULL DEFAULT 'all', -- all | male | female
    meta_advantage_placements      TINYINT(1) NOT NULL DEFAULT 1,
    meta_placement_facebook        TINYINT(1) NOT NULL DEFAULT 1,
    meta_placement_instagram       TINYINT(1) NOT NULL DEFAULT 1,
    meta_catalogue_ads             TINYINT(1) NOT NULL DEFAULT 0,  -- owner's rule: catalogue OFF
    meta_bid_strategy              VARCHAR(40) NOT NULL DEFAULT 'LOWEST_COST_WITHOUT_CAP',
    meta_cost_goal                 DECIMAL(12,2) NULL,
    meta_interests                 TEXT NULL,                      -- comma-separated interest names
    meta_ad_texts                  TEXT NULL,                      -- JSON array, up to 5 primary texts
    meta_headlines                 TEXT NULL,                      -- JSON array, up to 5 headlines
    meta_description               TEXT NULL,
    meta_cta                       VARCHAR(40) NOT NULL DEFAULT 'SHOP_NOW',
    -- TikTok defaults
    tiktok_daily_budget            DECIMAL(12,2) NULL,             -- QAR/day; NULL = leave the form field empty
    tiktok_age_groups              VARCHAR(160) NOT NULL DEFAULT '', -- comma list of AGE_* codes
    tiktok_gender                  VARCHAR(10) NOT NULL DEFAULT 'all',
    tiktok_catalogue_ads           TINYINT(1) NOT NULL DEFAULT 0,  -- owner's rule: catalogue OFF
    tiktok_bid_type                VARCHAR(40) NOT NULL DEFAULT 'BID_TYPE_NO_BID', -- Maximum results
    tiktok_bid_price               DECIMAL(12,2) NULL,
    tiktok_interest_note           VARCHAR(255) NULL,
    tiktok_ad_text                 VARCHAR(255) NULL,              -- TikTok shows ONE ad text (100 chars)
    tiktok_cta                     VARCHAR(40) NOT NULL DEFAULT 'SHOP_NOW',
    created_at                     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at                     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Seed: Ginseng Five Treasure Tea — FULL profile.
-- Sources: the product's real campaigns (Meta "Ginseng Five Treasure Tea
-- 28-11-26" and the TikTok Sales campaign, Dec 2026). Landing page is the
-- destination those campaigns actually used. The ad text below is the
-- product's proven Arabic text (used on TikTok; it is also the example
-- text the New Campaign form itself shows for this product), seeded as
-- TikTok's ad text and as Meta primary text 1. Meta budget 80 = the total
-- SAR/day the proven Meta campaign runs at; TikTok budget 80 QAR/day as
-- run. Everything else = the form's standing defaults.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO product_profiles
    (product, landing_url, countries,
     meta_daily_budget, meta_ad_texts, meta_cta,
     tiktok_daily_budget, tiktok_age_groups, tiktok_ad_text, tiktok_cta)
VALUES
    ('Ginseng Five Treasure Tea',
     'https://globalfreesouq.com/products/ginseng-five-treasure-tea',
     'SA,AE,OM,QA,KW,BH',
     80.00,
     '["شاي الجينسنغ الخمسة كنوز 84.87 ريال بدلاً من 169.74، توصيل مجاني والدفع عند الاستلام، اطلب الآن"]',
     'SHOP_NOW',
     80.00,
     'AGE_18_24,AGE_25_34,AGE_35_44,AGE_45_54,AGE_55_100',
     'شاي الجينسنغ الخمسة كنوز 84.87 ريال بدلاً من 169.74، توصيل مجاني والدفع عند الاستلام، اطلب الآن',
     'SHOP_NOW');

-- ---------------------------------------------------------------------------
-- Seed: Dr. Melaxin Eye Cream — TikTok profile from the campaign actually
-- run ("Dr. Melaxin Eye Cream — TikTok Sales — Gulf — Dec 2026": QAR 80/day,
-- all six Gulf countries, all genders, ages 18–55+, CTA Shop now — the
-- campaign also carried Order now; Shop now is stored as the primary).
-- Landing page is that campaign's verified destination. Meta fields stay
-- at the form defaults (no Meta budget/text is seeded — none is recorded
-- for this product).
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO product_profiles
    (product, landing_url, countries,
     tiktok_daily_budget, tiktok_age_groups, tiktok_gender, tiktok_ad_text, tiktok_cta)
VALUES
    ('Dr. Melaxin Eye Cream',
     'https://globalfreesouq.com/products/dr-melaxin-eyephalt-eyecream',
     'SA,AE,OM,QA,KW,BH',
     80.00,
     'AGE_18_24,AGE_25_34,AGE_35_44,AGE_45_54,AGE_55_100',
     'all',
     'كريم العين دكتور ميلاكسين 84 ريال بدلاً من 168، توصيل مجاني والدفع عند الاستلام، اطلب الآن',
     'SHOP_NOW');

-- ---------------------------------------------------------------------------
-- Seeds: the other five products — COUNTRIES ONLY (the countries each
-- product is actually sold in). All other fields keep the column defaults
-- (or NULL) for the owner to complete on the Product Profiles page.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO product_profiles (product, countries) VALUES
    ('Colour-changing Foundation Stick', 'SA,AE,OM,QA,KW'),  -- five countries, no Bahrain
    ('Wrinkle Bounce Multi Balm',        'SA,AE,OM,QA,KW'),  -- five countries, no Bahrain
    ('Instant Eye Tightener',            'SA,AE,KW,QA'),
    ('Tighten & Lift Neck Cream',        'SA,AE,KW,OM'),
    ('Ankleease 3-in-1 Foot Massager',   'OM,BH');
