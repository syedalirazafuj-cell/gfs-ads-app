<?php
/**
 * One-time user setup (CLI only).
 *
 * Reads cfg('seed_users') from private/config.php and creates the MAIN and
 * GUEST logins with password_hash(). Safe to re-run: existing usernames are
 * updated (password + role + display name).
 *
 * Run on Hostinger via SSH (if available) or a one-off cron job:
 *   php setup/create_users.php
 * Afterwards, remove the plain passwords from private/config.php.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

define('GFS_ADS_HOME', dirname(__DIR__));
require GFS_ADS_HOME . '/src/bootstrap.php';

$seed = cfg('seed_users', []);
if (!$seed) {
    fwrite(STDERR, "No seed_users found in private/config.php\n");
    exit(1);
}

$pdo = Database::pdo();
$stmt = $pdo->prepare(
    'INSERT INTO users (username, password_hash, role, display_name)
     VALUES (:u, :h, :r, :d)
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash),
                             role = VALUES(role),
                             display_name = VALUES(display_name)'
);

foreach ($seed as $u) {
    if (str_contains((string)$u['password'], 'CHANGE_ME')) {
        fwrite(STDERR, "Skipping {$u['username']}: password is still a placeholder. Set real values in private/config.php first.\n");
        continue;
    }
    $stmt->execute([
        ':u' => $u['username'],
        ':h' => password_hash((string)$u['password'], PASSWORD_DEFAULT),
        ':r' => $u['role'],
        ':d' => $u['display_name'] ?? '',
    ]);
    echo "User ready: {$u['username']} ({$u['role']})\n";
}
echo "Done. Now delete the plain seed passwords from private/config.php.\n";
