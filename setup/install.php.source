<?php
/**
 * Global Free Souq — Ads Dashboard — ONE-TIME WEB INSTALLER
 *
 * Runs once after deployment: takes the database credentials and the
 * Main/Guest login details from a form, writes ../private/config.php,
 * imports ../sql/schema.sql, creates the two users, scrubs the plain
 * seed passwords from the config, then DELETES ITSELF.
 *
 * Safety: refuses to run if private/config.php already exists.
 * This file must never be left on the server after setup.
 */
declare(strict_types=1);

$home       = dirname(__DIR__);                    // parent of the web root
$configPath = $home . '/private/config.php';
$schemaPath = $home . '/sql/schema.sql';

header('Content-Type: text/html; charset=utf-8');

function page(string $title, string $body): void
{
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>' . htmlspecialchars($title) . '</title>'
       . '<style>body{font-family:system-ui,Arial,sans-serif;background:#0d2138;color:#eef2f7;margin:0;padding:32px 16px}'
       . '.card{max-width:560px;margin:0 auto;background:#12355B;border:1px solid #C9A227;border-radius:16px;padding:24px}'
       . 'label{display:block;margin:14px 0 6px;font-size:14px}input{width:100%;box-sizing:border-box;padding:11px 12px;border-radius:999px;border:1px solid #9db4cc;font-size:15px}'
       . 'button{margin-top:22px;width:100%;padding:13px;border:0;border-radius:999px;background:#C9A227;color:#12355B;font-weight:700;font-size:16px;cursor:pointer}'
       . '.err{background:#5b1d1d;border:1px solid #e07a7a;padding:12px;border-radius:12px;margin-bottom:14px}'
       . '.ok{background:#1d4d2b;border:1px solid #7ae08f;padding:12px;border-radius:12px}</style></head><body><div class="card">'
       . '<h2 style="margin-top:0">Global Free Souq — Ads Dashboard setup</h2>'
       . $body . '</div></body></html>';
    exit;
}

if (is_file($configPath)) {
    page('Already installed', '<div class="err">Setup has already been completed (private/config.php exists). This installer is disabled.</div>');
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $dbName  = trim((string)($_POST['db_name'] ?? ''));
    $dbUser  = trim((string)($_POST['db_user'] ?? ''));
    $dbPass  = (string)($_POST['db_pass'] ?? '');
    $mainU   = trim((string)($_POST['main_user'] ?? ''));
    $mainP   = (string)($_POST['main_pass'] ?? '');
    $guestU  = trim((string)($_POST['guest_user'] ?? ''));
    $guestP  = (string)($_POST['guest_pass'] ?? '');

    if ($dbName === '' || $dbUser === '' || $mainU === '' || $mainP === '' || $guestU === '' || $guestP === '') {
        $error = 'All fields are required.';
    } else {
        try {
            $pdo = new PDO(
                'mysql:host=localhost;dbname=' . $dbName . ';charset=utf8mb4',
                $dbUser,
                $dbPass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );

            // 1) Import schema.
            $sql = file_get_contents($schemaPath);
            if ($sql === false) {
                throw new RuntimeException('Schema file not found at ../sql/schema.sql');
            }
            $pdo->exec($sql);

            // 2) Write private/config.php (with seed users, scrubbed below).
            $cfg = [
                'db' => ['host' => 'localhost', 'name' => $dbName, 'user' => $dbUser, 'pass' => $dbPass, 'charset' => 'utf8mb4'],
                'seed_users' => [
                    ['username' => $mainU,  'password' => $mainP,  'role' => 'main',  'display_name' => 'Global Free Souq'],
                    ['username' => $guestU, 'password' => $guestP, 'role' => 'guest', 'display_name' => 'Guest'],
                ],
                'meta'   => ['access_token' => '', 'ad_account_id' => '', 'api_version' => 'v21.0'],
                'tiktok' => ['access_token' => '', 'advertiser_id' => '', 'api_base' => 'https://business-api.tiktok.com/open_api/v1.3'],
                'app'    => ['name' => 'Global Free Souq — Ads Dashboard', 'env' => 'production', 'timezone' => 'Asia/Qatar', 'base_url' => 'https://ads.globalfreesouq.com', 'upload_max_mb' => 200],
            ];
            $php = "<?php\n// Written by the one-time installer on " . date('Y-m-d H:i:s') . " — server-side only.\nreturn " . var_export($cfg, true) . ";\n";
            if (file_put_contents($configPath, $php) === false) {
                throw new RuntimeException('Could not write private/config.php');
            }

            // 3) Create the users.
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, password_hash, role, display_name)
                 VALUES (:u, :h, :r, :d)
                 ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash),
                                         role = VALUES(role),
                                         display_name = VALUES(display_name)'
            );
            $stmt->execute([':u' => $mainU,  ':h' => password_hash($mainP, PASSWORD_DEFAULT),  ':r' => 'main',  ':d' => 'Global Free Souq']);
            $stmt->execute([':u' => $guestU, ':h' => password_hash($guestP, PASSWORD_DEFAULT), ':r' => 'guest', ':d' => 'Guest']);

            // 4) Scrub the plain seed passwords from config.php.
            $cfg['seed_users'] = [];
            $php = "<?php\n// Written by the one-time installer on " . date('Y-m-d H:i:s') . " — server-side only. Seed passwords scrubbed.\nreturn " . var_export($cfg, true) . ";\n";
            file_put_contents($configPath, $php);

            // 5) Self-delete.
            @unlink(__FILE__);

            page('Setup complete', '<div class="ok">Setup complete. The database is imported, both logins are created, and this installer has deleted itself.</div>'
                 . '<p><a style="color:#C9A227" href="login.php">Go to the dashboard login</a></p>');
        } catch (Throwable $e) {
            $error = 'Setup failed: ' . $e->getMessage();
        }
    }
}

$form = ($error !== '' ? '<div class="err">' . htmlspecialchars($error) . '</div>' : '')
    . '<form method="post" autocomplete="off">'
    . '<label>Database name</label><input name="db_name" required>'
    . '<label>Database user</label><input name="db_user" required>'
    . '<label>Database password</label><input name="db_pass" type="password" required>'
    . '<label>Main login — username</label><input name="main_user" required>'
    . '<label>Main login — password</label><input name="main_pass" type="password" required>'
    . '<label>Guest login — username</label><input name="guest_user" required>'
    . '<label>Guest login — password</label><input name="guest_pass" type="password" required>'
    . '<button type="submit">Install</button></form>'
    . '<p style="font-size:13px;opacity:.85">This page runs once, writes the private config outside the web root, creates the logins, and then deletes itself.</p>';

page('Ads Dashboard setup', $form);
