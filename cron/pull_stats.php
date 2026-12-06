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

log_line('done.');
exit(0);
