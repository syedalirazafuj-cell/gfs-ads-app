# Global Free Souq — Unified Ads Dashboard + API Bridge (Phase 1)

One dashboard for Meta + TikTok ads: stats side by side, a combined view, a
beginner-simple "New Campaign" form (Meta / TikTok / both, always created
**paused**), and a Creative Library. Plain **PHP 8 + MySQL**, no framework,
no Composer — built for **Hostinger shared hosting**.

Owner decisions baked in (5–6 Dec 2026):

- Hosted on the owner's own Hostinger account, store branding (navy/gold,
  store logo inside).
- **Two logins:** `main` = full access, can create campaigns;
  `guest` = view-only showcase (made to show Jameel and Kashani) — guests
  never see any create/edit control.
- Tokens live **only** in `private/config.php`, which sits **outside** the
  public web root. No real password or token is stored in this project.
- Phase 1 ships with **no tokens**: each platform shows
  "Not connected yet — token pending" and everything else works.

---

## 1. Deployment layout on Hostinger (important)

Shared hosting home looks like `~/` with `domains/<domain>/public_html/`.
Keep the private app **beside** `public_html`, never inside it:

```
~/domains/globalfreesouq.com/
├── gfs-ads/                     ← the whole app/ folder EXCEPT public/
│   ├── private/config.php       ← real secrets (created from the example)
│   ├── src/  cron/  sql/  setup/  storage/
└── public_html/ads/             ← ONLY the contents of app/public/
    ├── index.php  login.php  campaign_new.php  creatives.php  …
    └── assets/ (css + logo)
```

- `public/app_bootstrap.php` finds `gfs-ads/` automatically when it sits
  beside `public_html`. If your layout differs, set the environment
  variable `GFS_ADS_HOME` to the app folder, or edit the candidate list in
  `app_bootstrap.php` — that file is the only path wiring.
- Every non-public folder also carries a deny-all `.htaccess` as a second
  line of defence, in case anything is ever uploaded into the web root by
  mistake.

## 2. Deployment steps

1. **Create the database** in hPanel → Databases → MySQL: note the DB name,
   user and password.
2. **Import the schema:** phpMyAdmin → select the DB → Import →
   `sql/schema.sql`. (Seeds the two `platform_connections` rows as
   `pending`.)
3. **Upload files** with hPanel File Manager or FTP, following the layout
   above.
4. **Create the real config:** copy `private/config.example.php` to
   `private/config.php` (inside `gfs-ads/private/`) and fill in:
   - `db.*` — the MySQL details from step 1.
   - `seed_users` — choose the real usernames/passwords for the MAIN and
     GUEST logins (passwords are hashed by the setup script; nothing plain
     is kept in the database).
   - Leave `meta.*` and `tiktok.*` empty for now (token phase).
5. **Create the logins:** run `php setup/create_users.php` once
   (SSH if your plan has it, or a temporary cron job in hPanel pointing at
   the file — delete the cron job afterwards). Then **delete the plain
   seed passwords** from `private/config.php`.
6. **SSL:** enable the free SSL for the domain/subdomain in hPanel
   **before** opening the dashboard — `public/.htaccess` already redirects
   all http:// traffic to https:// and sends HSTS.
7. **Cron (stats):** hPanel → Advanced → Cron Jobs, every 6 hours:
   `php ~/domains/globalfreesouq.com/gfs-ads/cron/pull_stats.php`
   Until tokens exist it simply logs "not connected" per platform.
8. Open the dashboard URL, log in as MAIN, and check: both platform cards
   show "Not connected yet — token pending", the Creative Library opens,
   and the New Campaign form saves a brief as `awaiting_connection`.
   Log in as GUEST and confirm there is **no** New Campaign button.

## 3. Token phase (later — do not improvise)

- **Meta:** owner links his Facebook account in Meta Accounts Center →
  authorisation → put `access_token` + `ad_account_id` in
  `private/config.php`, set the `platform_connections` row to `connected`.
  (`ad_account_id` for reference: 1804827687205315, "Global Free Souq KSA".)
- **TikTok:** developer app approval → owner authorisation (~2 min) →
  put `access_token` + `advertiser_id` (7715702382172422150) in the config,
  set the row to `connected`.
- Then finish the marked TODOs: stats row mapping in `cron/pull_stats.php`,
  Meta ad-set/ad creation, TikTok ad-group location IDs
  (confirm via `/tool/targeting/search/`), and creative upload to each
  platform.

## 4. File manifest

| Path | What it does |
|---|---|
| `public/index.php` | Dashboard: per-platform stat cards, combined view, daily-spend chart, recent daily stats, local campaign list |
| `public/login.php` / `logout.php` | Session login gate (both roles) — branded login page |
| `public/campaign_new.php` | New Campaign brief form — MAIN only; saves per platform; creates PAUSED/DISABLE when connected; Auto/Manual fill toggle (see §10) |
| `public/campaign_delete.php` | Delete Campaign — MAIN only; confirmation page + POST for dashboard-created records, with the live-campaign safety rule (see §11) |
| `public/profiles.php` | Product Profiles admin — MAIN only; the per-product defaults behind Auto mode (see §10) |
| `public/profile_api.php` | Read-only JSON endpoint feeding Auto mode (MAIN only) |
| `public/creatives.php` | Creative Library — view for all logins, upload for MAIN only |
| `public/_header.php` / `_footer.php` | Store-pattern layout: navy band, prominent logo, English UI |
| `public/app_bootstrap.php` | Locates the private app home; loads bootstrap |
| `public/assets/css/style.css` | Store pattern stylesheet (English LTR, navy #12355B, gold #C9A227, pill buttons) — see §6 |
| `public/assets/img/logo.png` | Global Free Souq logo |
| `public/.htaccess` | Security headers, blocks include files, HTTPS redirect (commented) |
| `private/config.example.php` | Config template — copy to `config.php` on the server |
| `private/.htaccess` | Deny-all (defence in depth) |
| `src/bootstrap.php` | Config loading, helpers, platform status |
| `src/Database.php` | PDO/MySQL wrapper (prepared statements) |
| `src/Auth.php` | Login, roles (`main`/`guest`), session hardening |
| `src/Csrf.php` | CSRF tokens for every POST form |
| `src/MetaAdsClient.php` | Meta Marketing API client (insights + PAUSED campaign creation + single-campaign fetch/delete for §11) |
| `src/TikTokAdsClient.php` | TikTok Marketing API v1.3 client (report + DISABLE campaign creation + single-campaign fetch/delete for §11) |
| `cron/pull_stats.php` | Cron stats pull; logs "not connected" until tokens exist |
| `sql/schema.sql` | Tables: users, login_attempts, platform_connections, campaigns, daily_stats, creatives |
| `setup/create_users.php` | One-time CLI: creates MAIN + GUEST users from config seeds (password_hash) |
| `private/logs/` | Private PHP error log (outside web root, deny-all) |
| `storage/uploads/` | Uploaded creative videos (outside web root, deny-all, PHP engine off) |

## 5. Security — HARD requirements (owner, 6 Dec 2026 — never compromised)

These are not optional settings. If any future feature conflicts with one
of them, the feature changes — security wins.

1. **Secrets live only in the private config.** Platform tokens and the
   database credentials exist ONLY in `private/config.php`, which sits
   OUTSIDE the public web root (deployment layout, §1). No secret ever
   appears in a web-accessible file, in JavaScript, or in HTML output.
   This repository contains placeholders only.
2. **Passwords + login hardening.** Passwords are stored only as
   `password_hash()` (bcrypt via `PASSWORD_DEFAULT`; Argon2id where the
   host offers it) and checked with `password_verify()`. Failed logins are
   recorded (`login_attempts` table): **5 failures for a username or IP
   within 15 minutes locks login for 15 minutes.** Session cookies are
   HttpOnly + SameSite=Lax (+ Secure on HTTPS) and the session ID is
   regenerated at login.
3. **HTTPS only.** The app assumes HTTPS: `.htaccess` redirects all
   http:// traffic to https:// and both `.htaccess` and PHP send
   `Strict-Transport-Security` (HSTS, 1 year, includeSubDomains).
4. **Web-server lockdown.** Deny-all `.htaccess` in `private/`, `src/`,
   `cron/`, `sql/`, `setup/`, `storage/`; directory listing disabled
   (`Options -Indexes`); direct web access to PHP include files
   (`_header.php`, `_footer.php`, `app_bootstrap.php`) is blocked.
5. **Forms + SQL + output.** Every POST form carries a CSRF token
   (verified server-side). Every SQL statement is a prepared statement —
   no string-concatenated SQL anywhere. All printed values pass through
   the `e()` HTML-escaping helper.
6. **Upload safety.** Creative uploads are validated server-side: real
   MIME type via `finfo` (video types only), size cap from config, random
   stored filenames, saved OUTSIDE the web root in `storage/uploads/`,
   where `.htaccess` denies all web access and switches the PHP engine
   off — an uploaded file can never be executed as a script.
7. **Guest role is read-only on the server, not just in the UI.** Guest
   pages render no create/edit controls AND the server enforces it:
   `campaign_new.php` requires role `main` (`Auth::requireMain()` → 403),
   and creative-upload POSTs are only processed for `main`.
8. **Errors stay private.** In production config (`app.env = production`)
   `display_errors` is OFF (PHP + `.htaccess`); errors are written to
   `private/logs/php-errors.log`, outside the web root behind deny-all.
   Visitors never see SQL errors, file paths, or stack traces.

## 6. Design — the store pattern, corrected (owner rule, 6 Dec 2026)

**This dashboard is an INTERNAL tool for the owner himself — it is NOT
customer-facing** (owner correction, 6 Dec 2026; an earlier pass wrongly
made it Arabic-first RTL like the store website, and that has been
reversed). The interface language is **English**: `<html lang="en"
dir="ltr">`, and every heading, button, table, form, notice and error is
natural English (role names: "Main account" / "Guest — view only").

The store pattern from globalfreesouq.com applies to **colours,
branding, buttons and finish only**:

1. **One navy scheme.** Primary navy `#12355B` (dark `#0C2743`, soft
   `#1D4A77`) with the gold accent `#C9A227` — header, cards, tables,
   buttons and the login page all use this one scheme, like the store.
2. **Store logo and branding.** The Global Free Souq logo, prominent in
   a gold-ringed circle in the navy header band (gold rule under it) and
   large on the login page — the same branded feel as the store.
3. **ALL buttons fully rounded (pill).** Every button and button-like
   control is a pill (`border-radius: 999px`), one uniform size
   (46px height; 42px in the header nav). Inputs and cards are softly
   rounded (14px / 20px). No square corners anywhere — the owner's
   standing all-buttons-rounded rule.
4. **Showcase finish (owner emphasis, 6 Dec 2026).** The Guest view is
   a showcase for Kashani and the Zambeel team — the dashboard must look
   genuinely beautiful and finished: clean stat tiles, tidy tables
   (navy header row, zebra rows), generous spacing, consistent
   typography, and a pure-CSS daily-spend chart (last 14 days, per
   platform) where data exists. Even a platform that is not connected
   yet shows a **styled pending-connection panel** (gold dashed frame,
   calm wording — "Not connected yet — token pending") — deliberate and
   elegant, never an error or a raw placeholder.
5. **No external assets.** System font stack only; no CDN fonts, no
   JavaScript chart libraries. The chart uses CSS height classes
   (`h-0`…`h-100` in 5% steps) because the app's strict CSP blocks
   inline styles and external scripts — presentation never weakens
   security (§5 always wins).

## 7. New Campaign form — full build (December 2026 upgrade)

The New Campaign form now mirrors what the owner normally picks when he
builds a campaign by hand in Meta Ads Manager / TikTok Ads Manager —
the maximum sensible option set, grouped as: **the brief** (product,
platforms, the six Gulf countries, landing page URL, library video),
then a **Meta fieldset** and a **TikTok fieldset**. Anything still
missing can be added iteratively later.

**Meta fields:** daily budget (SAR); Advantage campaign budget toggle;
age from/to (18 / 65 = 65+); gender; placements (Advantage+ placements
ON by default, or manual Facebook/Instagram); catalogue switch; bid
strategy (Lowest cost default, or Cost per result goal + optional cost
goal); optional start/end; optional detailed-targeting interests
(comma-separated names — the client tries to resolve each name to a
Meta interest ID at build time; names that cannot be resolved are kept
as text in the row's `settings` JSON and noted in the step log, never
fail the build); **five** primary texts + **five** headlines + one
optional description (the API ad uses text 1 / headline 1, the rest are
saved on the record); CTA (Shop now default, Order now, Learn more,
Send WhatsApp message).

**TikTok fields:** daily budget (QAR); age groups (all five ticked by
default); gender; catalogue switch; bid strategy (Maximum results
default, or Lowest cost + optional bid); optional start/end; an
interest-categories note (stored in `settings` only); one ad text
(100 characters, like TikTok); CTA (Shop now default, Order now).

**The owner's defaults, baked in — do not change them casually:**

- **Catalogue ads OFF on both platforms.** He always removes the
  catalogue when building by hand. OFF means the clients set **no**
  catalogue / product-set fields anywhere — plain website conversions
  only. (If the switch is ever turned ON, the build still proceeds
  without catalogue fields and the step log says why: no catalogue is
  configured for the dashboard yet.)
- **Meta conversion is fixed:** GFS pixel `1833176984553381`, event
  **Purchase** (shown as a fixed line in the form, not editable).
- **Budget sits on the ad set** (Meta), like his real campaigns;
  Advantage campaign budget is an explicit opt-in toggle.
- **Everything is created PAUSED (Meta) / DISABLED (TikTok).** Nothing
  ever goes live from this form; launching happens only after the
  owner's own approval in Ads Manager.
- TikTok placements are fixed to **TikTok + search results**, identity
  fixed to **@globalfreesouq (ads only)**.

**Full build behaviour.** When a platform is connected, submitting the
form runs the whole build in that platform's client — Meta: campaign →
ad set → video upload (multipart, from the Creative Library file) →
creative → ad; TikTok: campaign → ad group (Gulf location IDs
SA 682, AE 784, OM 512, QA 634, KW 414, BH 48; pixel + Purchase) →
video upload → ad — every object PAUSED/DISABLED. Each step is recorded
in the row's `settings.step_log`, shown on the form after saving and
kept with the record. Missing prerequisites (no Page, no video, TikTok
pixel/identity not configured) **skip** the affected steps with an
honest log line — the PAUSED campaign/ad set still exist; nothing is
faked. New columns on `campaigns`: `landing_url`, `ad_texts` (JSON),
`headlines` (JSON), `ad_description`, `cta`, `settings` (JSON: all
per-platform build settings + step log + external IDs).

**⚠️ Migration — run ONCE before using the upgraded form:**
`sql/migration-2026-12-06-campaign-fields.sql` (phpMyAdmin → select
the dashboard database → Import). It adds the columns above to the
existing live database. Fresh installs don't need it — `sql/schema.sql`
already contains the columns. If the form reports a save failure, the
migration has not been run yet.

**Meta Page + Instagram — one-time owner step before the first
dashboard-built campaign.** The system user must be assigned **both**
assets in Meta Business Settings → System Users → (the dashboard system
user) → Add Assets:

1. the **Facebook Page** (the ads run from the Page), and
2. the **Instagram account @globalfreesouq** (so ads can also run with
   the Instagram identity).

Then set in `private/config.php`: `meta.page_id` (the Page ID — if left
empty the client auto-discovers the first promotable Page on the ad
account and logs which one it used) and `meta.instagram_actor_id` (the
Instagram account ID). When `instagram_actor_id` is set, the creative's
`object_story_spec` includes it and ads can run as @globalfreesouq on
Instagram placements; when it is not set, the build proceeds with the
Page identity only and the step log notes this.

**TikTok config keys used by the full build:** `tiktok.pixel_id` (the
"GFS" website pixel — required before an ad group can be built) and
`tiktok.identity_id` (the @globalfreesouq CUSTOMIZED_USER identity —
required before an ad can be built). Both are placeholders in
`private/config.example.php`; until they are filled, the TikTok build
stops after the DISABLED campaign and the step log explains why.

## 8. Campaign-level stats, settings backup, hourly sync (December 2026 update)

**Per-campaign stats.** A new table, `campaign_daily_stats` (one row per
platform campaign per day: name, status, spend, impressions, clicks,
results, currency), is filled by `cron/pull_stats.php` after the
account-level pull: for each connected platform it calls the client's
`getCampaignInsights(30)` (Meta: Marketing API insights at campaign level
with campaign statuses merged in, results = pixel Purchase actions;
TikTok: integrated report at campaign level, results = conversions,
names/statuses merged from the campaign list) and upserts every row.
Each platform's campaign pull is independent — a failure is logged and
never stops the other platform or the account-level pull. Existing
installations run `sql/migration-2026-12-06-campaign-stats.sql` **once**
(phpMyAdmin → Import); fresh installs get the table from
`sql/schema.sql` directly.

**Campaigns page.** `public/campaigns.php` (nav: **Campaigns**, visible
to both logins) shows one section per platform — logo + name — with one
card per campaign: the campaign **name** (never just its ID), a status
badge, and Spend / Results / Cost per result / Impressions / Clicks /
CTR tiles for the last 30 days. `?platform=meta|tiktok` filters to one
platform. Each campaign links to a detail view
(`campaigns.php?platform=…&campaign_id=…`) with the per-day table and a
totals line. Because the data comes from the platforms' own reporting,
this covers **all** campaigns in the ad account — including ones built
in Ads Manager, not only dashboard-built ones. A platform with no rows
yet shows the standard gold-dashed pending panel (TikTok: "Awaiting
connection"; Meta: "No campaign data yet"). The dashboard's platform
cards each carry a "View campaigns →" link into the filtered page.

**Settings self-protection (backup + automatic restore).** The live
settings file `private/config.php` is created on the server and is not
part of any deployed code package — a host Git deployment once wiped it
(and the platform tokens inside it) while the database stayed intact.
From this update:

- A backup copy is kept at **`<parent of the app home>/gfs-backup/config.php`**
  (in the §1 layout: `~/domains/globalfreesouq.com/gfs-backup/config.php`)
  — outside BOTH deployment trees (the app folder and `public_html/ads`),
  so no deployment can reach it.
- `src/bootstrap.php` checks on every load: if `private/config.php` is
  missing and the backup exists, it copies the backup back automatically
  — the dashboard heals itself on the next page load, with no installer
  run and no token re-entry.
- The Connections page refreshes the backup with the same content every
  time a token is saved, so the backup never goes stale.
- **One-time step after deploying this update:** visit
  `public/gfs_backup_once.php` once in the browser (it copies the current
  live config into the backup location and prints only "backup done"),
  then **delete `gfs_backup_once.php` from the server immediately**.

**Installer removed from `public/`.** `public/install.php` self-deletes
on the server after a successful setup, but every deployment of the
public files restored it — an unnecessary risk left sitting on the site.
It is therefore no longer part of the deployable tree; its full source
is preserved at `setup/install.php.source` (inert — not a `.php` file,
behind the setup folder's deny-all `.htaccess`). It is only ever needed
for a brand-new installation: copy it back to `public/install.php`
temporarily for that one run, then remove it again.

**Sync frequency — hourly.** The stats cron (§2 step 7) should now run
**every 1 hour** — the finest interval the hPanel cron panel offers —
instead of the earlier 6-hour example, so both the dashboard totals and
the per-campaign figures stay fresh. (Meta itself reports with some
delay, so sub-hourly syncing would add nothing.) Change it in hPanel →
Advanced → Cron Jobs by editing the existing job's schedule; the command
stays the same.

## 9. Creative previews + product-filtered picker (December 2026 update)

**Watch before you pick.** Library videos live outside the web root, so
they are served by a new endpoint, `public/creative_media.php?id=<id>`:
login required (both roles — watching is a view; creating stays
MAIN-only), the creative is addressed by ID only (never a path), the
stored name is basename-checked and the resolved path verified inside
`storage/uploads/`, and HTTP Range requests are honoured (206 +
Content-Range) so the browser player can play and seek.

**Creative Library page.** The list is now a card grid — every card has
an inline `<video controls preload="none">` preview — with product
filter pills on top (All products / each product / Unassigned). The
upload form's Product field is a dropdown of the product names already
in use (library + past campaigns), with a "+ New product…" option that
reveals a name field, and "No product (unassigned)". Library scope: the
Arabic creative for each product; Ankleease, which has no Arabic
creative, keeps its English creatives instead.

**New Campaign form.** The Product field suggests the same known names
(a datalist, exact spellings). The old creative `<select>` is now a
card picker: each creative is a card with a playable preview and a "Use
this video" radio (same `creative_id` field, same submit behaviour,
"— choose later —" still available). Filter pills above the grid —
**This product** (default) / **All products** / **Unassigned** — are
driven by `public/assets/js/creative_picker.js` (external file; the CSP
allows scripts from 'self' only). Filtering only hides cards: a
selected-but-hidden video is still submitted, and the hint line says so.

**No database change.** `creatives.product` already exists in
`sql/schema.sql` and in the live database.
`sql/migration-2026-12-07-creative-product.sql` is a no-op safety net
(MariaDB `ADD COLUMN IF NOT EXISTS`) for a database built from an older
schema — it does not need to be run on the live install.

## 10. Auto-fill mode + Product Profiles (December 2026 update)

**The owner's spec, exactly as approved:** the New Campaign form gains a
**Fill mode** choice at the top — **Manual** (the form exactly as it has
always been; it stays the default and nothing was removed) and **Auto**.
In Auto mode, picking a product name fills the **entire** form from that
product's saved profile — landing page, countries, both platforms'
budgets, age/gender, placements, bid strategy, catalogue switches, CTAs,
interests, the five Meta ad texts, the five headlines, the description,
the TikTok ad text — and generates the campaign name
(`<Product> — <Platform(s)> — <DD Mon YYYY>`, e.g.
"Ginseng Five Treasure Tea — Meta + TikTok — 07 Dec 2026"; on save, each
platform's row carries its own platform name in place of "Meta +
TikTok"). The creative picker (product-filtered, with previews — §9) is
the last step. **Auto means auto-FILL only:** every filled field stays
fully editable, switching back to Manual changes nothing that was
filled, and the form is never auto-submitted — the owner still presses
"Prepare campaign (paused)" himself, and the submit path (and its
PAUSED/DISABLED builds) is the unchanged one from §7. A product with no
profile gets a clear note ("No Auto profile for … yet — the form stays
manual") and nothing is filled.

**Profiles storage.** A new table, `product_profiles` (one row per
product, keyed by the exact product name used in the Creative Library
and campaigns), edited on the new **Product Profiles** page
(`public/profiles.php`, nav link beside Connections, MAIN only — the
whole page is behind `Auth::requireMain()`). Profiles are filled from
the form by `public/assets/js/auto_fill.js` (external file; the CSP
allows scripts from 'self' only), which fetches
`public/profile_api.php?product=<name>` — a read-only, MAIN-only JSON
endpoint. All POSTs keep the app's rules: CSRF token, prepared
statements, escaped output.

**⚠️ Migration — run ONCE before Auto mode can work:**
`sql/migration-2026-12-07-product-profiles.sql` (phpMyAdmin → select
the dashboard database → Import). It creates the table **and seeds the
seven products**:

- **Ginseng Five Treasure Tea** — full profile from the campaigns
  actually run: all six countries; landing page
  `https://globalfreesouq.com/products/ginseng-five-treasure-tea` (the
  destination those campaigns used); Meta budget 80 SAR/day (the proven
  campaign's total), CTA Shop now, and the product's proven Arabic text
  as Meta primary text 1; TikTok budget 80 QAR/day, all age groups, the
  same Arabic text as the TikTok ad text, CTA Shop now. Remaining
  fields = the form's standing defaults.
- **Dr. Melaxin Eye Cream** — all six countries; landing page
  `https://globalfreesouq.com/products/dr-melaxin-eyephalt-eyecream`
  (verified destination of its TikTok Sales campaign); TikTok budget 80
  QAR/day, all genders, ages 18–55+ (all five age groups), its actual
  Arabic ad text, CTA Shop now stored as the primary (that campaign also
  carried Order now). Meta fields stay at the form defaults — no Meta
  budget or text is recorded for this product, so none is seeded.
- **The other five** (Colour-changing Foundation Stick and Wrinkle
  Bounce Multi Balm — five countries, no Bahrain; Instant Eye
  Tightener — SA/AE/KW/QA; Tighten & Lift Neck Cream — SA/AE/KW/OM;
  Ankleease 3-in-1 Foot Massager — OM/BH) — **countries only**; texts
  and the remaining settings stay at defaults/empty for the owner to
  complete on the Product Profiles page. No ad text was invented for
  them.

Seed inserts use `INSERT IGNORE`, so re-running the migration never
overwrites a profile the owner has since edited. Fresh installs get the
table and the same seeds from `sql/schema.sql` directly.

**Graceful degradation.** Until the migration is run, nothing breaks:
the campaign form detects the missing table, Auto mode shows a calm
"setup pending" note, the Product Profiles page shows the same note
with the migration instructions, and Manual mode is completely
unaffected.

## 11. Delete Campaign (December 2026 update)

**The owner's ask:** if a campaign was created through the dashboard
and it was made wrong / by mistake, there must be a way to delete it.

**Where it lives.** The dashboard home's "Campaigns prepared in this
dashboard" table (the local `campaigns` records) gains an **Actions**
column with a red pill **Delete** button — rendered **only for the
Main login**. Guests never see the column, and the endpoint itself
(`public/campaign_delete.php`) sits behind `Auth::requireMain()`, so a
guest opening the URL directly gets a 403. Campaigns that exist only
as synced stats on the Campaigns page (built in Ads Manager, never
prepared here) have **no** delete action anywhere — this feature is
only for dashboard-created records.

**Confirmation.** A GET never deletes anything — it shows a
confirmation page with the campaign's details (name, platform,
product, countries, budget, dashboard status, platform campaign ID)
and what is about to happen. Deleting takes a POST with the app's CSRF
token **and** the "Yes — delete this campaign…" tick-box.

**Flow, in order:**

1. The local record is loaded. A record stored as `active` is refused
   outright.
2. If the record carries a platform campaign ID (`external_id`, or
   `settings.external.campaign_id`) and that platform's client is
   configured, the campaign's state is read **fresh** from the platform
   (`fetchCampaign()`):
   - **Live → refuse everything.** Meta `effective_status` ACTIVE, or
     TikTok `operation_status` ENABLE: nothing is deleted, neither on
     the platform nor locally, and the page says plainly that a live
     campaign cannot be deleted here — pause it in Ads Manager first.
     (Dashboard-built campaigns are created PAUSED/DISABLED, so the
     normal case passes this check.)
   - **The status read fails → stop.** Nothing is deleted and the
     platform's error is shown — the dashboard never deletes blind.
   - **Already deleted on the platform → noted**, and the flow
     continues to the local cleanup.
   - Otherwise the campaign is **deleted on the platform**
     (`deleteCampaign()`: Meta `DELETE /{campaign_id}`; TikTok
     `POST /campaign/delete/`). If that call fails → stop, the local
     record is kept, and the platform's error is shown plainly so the
     owner can retry. The local record is never silently deleted after
     a failed platform delete.
   - A platform that is **not configured** (today: TikTok, which has
     no token yet) is skipped with a clear note in the result — the
     record is removed locally only, and the message says to delete it
     in Ads Manager too if it exists there.
3. **Local cleanup.** The `campaigns` row is deleted, plus its
   purely-local synced stat copies in `campaign_daily_stats` (keyed by
   the platform campaign ID), so the campaign also disappears from the
   Campaigns page. `daily_stats` history rows are **not** deleted —
   the schema's foreign key sets their `campaign_id` to NULL, keeping
   the account's daily history intact. No shared/reference data is
   touched.
4. **Result + log.** The result page names what was deleted (campaign
   name, platform, platform ID) and any notes (e.g. the
   not-connected skip). Every successful deletion is written to the
   private PHP log via `error_log()` (→ `private/logs/php-errors.log`):
   campaign name, platform, local ID, platform ID, who deleted it,
   when. No secrets are logged.

**No database change.** The feature needs no new tables or columns —
there is deliberately no migration for it.

**⚠️ Deployment note — one pending step.** The page, the dashboard
button and the styles deploy with the public files and are live
immediately; deleting a **local-only** record (no platform ID — e.g.
an `awaiting_connection` brief) works end-to-end right away. The
platform step, however, uses the new `fetchCampaign()` /
`deleteCampaign()` methods in `src/MetaAdsClient.php` and
`src/TikTokAdsClient.php`, which reach the server only with an
**hPanel redeploy of the `gfs-ads-app` repository** (the app tree).
Until that redeploy happens, attempting to delete a record that
carries a platform campaign ID stops with a clear "server update
still being applied" message and deletes nothing — the
`method_exists()` guard in `campaign_delete.php` makes the in-between
state safe rather than broken. After any such redeploy, follow the
standing rule: confirm `private/config.php` still exists (the backup
restore covers it) and switch the active Git repository back to
`gfs-ads-public` with auto-deploy ON.
