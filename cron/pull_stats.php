<?php
/**
 * Stats pull — run by Hostinger cron (PHP CLI), e.g. every 6 hours:
 *   php cron/pull_stats.php
 *
 * Phase 1 behaviour: for each platform, if the token is not in the private
 * config yet, it logs "not connected" and moves on (exit code stays 0).
 * TODO (token phase): map each client's returned rows into daily_stats
 * (INSERT ... ON DUPLICATE KEY UPDATE on uq_stats) and update
 * platform_connections.last_sync_at / status.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

define('GFS_ADS_HOME', dirname(__DIR__));
require GFS_ADS_HOME . '/src/bootstrap.php';

function log_line(string $msg): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
}

/**
 * Upsert per-campaign daily rows (from a client's getCampaignInsights())
 * into campaign_daily_stats. Every sync re-pulls the last 30 days, so the
 * campaign name / status stored on each row stays current.
 */
function pull_campaign_stats(string $platform, array $rows): void
{
    if (!$rows) {
        log_line($platform . ': no campaign rows returned.');
        return;
    }
    $stmt = Database::pdo()->prepare(
        'INSERT INTO campaign_daily_stats
            (platform, campaign_id, campaign_name, status, stat_date,
             spend, impressions, clicks, results, currency)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            campaign_name = VALUES(campaign_name),
            status        = VALUES(status),
            spend         = VALUES(spend),
            impressions   = VALUES(impressions),
            clicks        = VALUES(clicks),
            results       = VALUES(results),
            currency      = VALUES(currency)'
    );
    $n = 0;
    foreach ($rows as $r) {
        $stmt->execute([
            $platform,
            (string)$r['campaign_id'],
            (string)($r['campaign_name'] ?? ''),
            (string)($r['status'] ?? ''),
            (string)$r['date'],
            (float)($r['spend'] ?? 0),
            (int)($r['impressions'] ?? 0),
            (int)($r['clicks'] ?? 0),
            (float)($r['results'] ?? 0),
            (string)($r['currency'] ?? ''),
        ]);
        $n++;
    }
    log_line($platform . ': upserted ' . $n . ' campaign-day rows.');
}

$until = date('Y-m-d');
$since = date('Y-m-d', strtotime('-7 days'));

// ---- Meta -----------------------------------------------------------------
$meta = new MetaAdsClient();
if (!$meta->isConfigured()) {
    log_line('meta: not connected — token pending, skipped.');
} else {
    $res = $meta->getAccountInsights($since, $until);
    if (!$res['ok']) {
        log_line('meta: fetch failed — ' . ($res['error'] ?? 'unknown error'));
        // TODO (token phase): set platform_connections.status = 'error'.
    } else {
        // TODO (token phase): upsert rows into daily_stats.
        log_line('meta: fetched insights (mapping to daily_stats is a token-phase TODO).');
    }
}

// Campaign-level pull (per campaign, per day → campaign_daily_stats).
// Independent of the account-level pull above and of the other platform:
// a failure is logged and never stops anything else.
if ($meta->isConfigured()) {
    try {
        pull_campaign_stats('meta', $meta->getCampaignInsights(30));
    } catch (Throwable $ex) {
        log_line('meta: campaign stats failed — ' . $ex->getMessage());
    }
}

// ---- TikTok ---------------------------------------------------------------
$tiktok = new TikTokAdsClient();
if (!$tiktok->isConfigured()) {
    log_line('tiktok: not connected — token pending, skipped.');
} else {
    $res = $tiktok->getCampaignStats($since, $until);
    if (!$res['ok']) {
        log_line('tiktok: fetch failed — ' . ($res['error'] ?? 'unknown error'));
        // TODO (token phase): set platform_connections.status = 'error'.
    } else {
        // TODO (token phase): upsert rows into daily_stats.
        log_line('tiktok: fetched stats (mapping to daily_stats is a token-phase TODO).');
    }
}

// Campaign-level pull (per campaign, per day → campaign_daily_stats).
if ($tiktok->isConfigured()) {
    try {
        pull_campaign_stats('tiktok', $tiktok->getCampaignInsights(30));
    } catch (Throwable $ex) {
        log_line('tiktok: campaign stats failed — ' . $ex->getMessage());
    }
}

log_line('done.');
exit(0);
