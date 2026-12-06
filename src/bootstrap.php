<?php
/**
 * Core bootstrap — loaded by every entry point (web + CLI).
 *
 * GFS_ADS_HOME must point at the app root that contains private/, src/,
 * cron/, storage/. On Hostinger this folder sits OUTSIDE the public web
 * root; public entry scripts find it through public/app_bootstrap.php.
 */
declare(strict_types=1);

if (!defined('GFS_ADS_HOME')) {
    // Fallback for local layout: src/ is one level below the app root.
    define('GFS_ADS_HOME', dirname(__DIR__));
}

$configFile = GFS_ADS_HOME . '/private/config.php';
if (!is_file($configFile)) {
    // Self-protection: private/config.php is created on the server (by the
    // installer / Connections page) and is NOT part of any deployed code
    // package — a host Git deployment once wiped it, taking the platform
    // tokens with it. A backup copy lives OUTSIDE both deployment trees at
    // <parent of the app home>/gfs-backup/config.php; restore it silently
    // so the dashboard heals itself on the next page load. Best effort
    // only: any failure falls through to the normal missing-config path.
    $backupFile = dirname(GFS_ADS_HOME) . '/gfs-backup/config.php';
    if (is_file($backupFile)) {
        $privateDir = GFS_ADS_HOME . '/private';
        if (!is_dir($privateDir)) {
            @mkdir($privateDir, 0775, true);
        }
        @copy($backupFile, $configFile);
    }
}
if (!is_file($configFile)) {
    // Local development: fall back to the example so pages render with a
    // clear "not configured" notice instead of a fatal error.
    $configFile = GFS_ADS_HOME . '/private/config.example.php';
}
$GLOBALS['gfs_config'] = require $configFile;

date_default_timezone_set($GLOBALS['gfs_config']['app']['timezone'] ?? 'Asia/Qatar');

// ---- Error handling: production = nothing shown, everything logged -------
// Errors go to a PRIVATE log (private/logs/, outside the web root, deny-all
// .htaccess). Never display errors, SQL, tokens or paths to a visitor.
if (($GLOBALS['gfs_config']['app']['env'] ?? 'production') === 'production') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    $logDir = GFS_ADS_HOME . '/private/logs';
    if (is_dir($logDir)) {
        ini_set('error_log', $logDir . '/php-errors.log');
    }
}
error_reporting(E_ALL);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Csrf.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/MetaAdsClient.php';
require_once __DIR__ . '/TikTokAdsClient.php';

/** Convenience accessor for config values: cfg('meta.access_token') */
function cfg(string $key, $default = null)
{
    $node = $GLOBALS['gfs_config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($node) || !array_key_exists($part, $node)) {
            return $default;
        }
        $node = $node[$part];
    }
    return $node;
}

function e(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

/** Send baseline security headers (also set in public/.htaccess when available). */
function send_security_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; frame-ancestors 'none'");
    // HSTS — HTTPS only (the whole app assumes HTTPS; see README security).
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

/**
 * Is a platform actually connected? A platform counts as connected only when
 * BOTH its token/account are present in the private config AND the
 * platform_connections row says "connected". Until the token phase, every
 * platform correctly reports "not connected".
 */
function platform_status(string $platform): array
{
    $tokenOk = false;
    if ($platform === 'meta') {
        $tokenOk = (string)cfg('meta.access_token', '') !== '' && (string)cfg('meta.ad_account_id', '') !== '';
    } elseif ($platform === 'tiktok') {
        $tokenOk = (string)cfg('tiktok.access_token', '') !== '' && (string)cfg('tiktok.advertiser_id', '') !== '';
    }

    $row = null;
    try {
        $stmt = Database::pdo()->prepare('SELECT * FROM platform_connections WHERE platform = ?');
        $stmt->execute([$platform]);
        $row = $stmt->fetch() ?: null;
    } catch (Throwable $ignored) {
        // DB not imported yet — the UI still renders with a clear notice.
    }

    $connected = $tokenOk && $row && $row['status'] === 'connected';
    return [
        'connected' => $connected,
        'token_present' => $tokenOk,
        'row' => $row,
        'label' => $connected ? 'Connected' : 'Not connected yet — token pending',
    ];
}
