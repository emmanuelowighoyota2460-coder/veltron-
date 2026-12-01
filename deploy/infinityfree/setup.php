<?php
declare(strict_types=1);

/**
 * One-time installer for shared hosting without SSH (InfinityFree).
 *
 * This file is copied to `htdocs/setup.php` by bin/build-release. It only runs
 * when INSTALL_TOKEN is set in .env, refuses once storage/installed.lock
 * exists, and should be deleted after a successful install.
 */

use App\Core\Config;
use App\Core\Database;
use App\Core\Env;
use App\Core\Migrator;
use App\Core\Schema;

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/database/seeders/DatabaseSeeder.php';

$lockFile = BASE_PATH . '/storage/installed.lock';
$token = trim((string) Env::get('INSTALL_TOKEN', ''));
$error = '';
$done = false;
$summary = [];

if ($token === '') {
    http_response_code(404);
    exit('Not found');
}

if (is_file($lockFile)) {
    http_response_code(403);
    exit('Setup has already run. Delete setup.php if it is still on the server.');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $posted = (string) ($_POST['token'] ?? '');
    $name = trim((string) ($_POST['name'] ?? 'Platform Administrator'));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!hash_equals($token, $posted)) {
        $error = 'Invalid installation token.';
    } elseif (strlen((string) Config::get('app.key', '')) < 32) {
        $error = 'APP_KEY is missing or too short. Set a 32+ character APP_KEY in .env first.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid administrator email address.';
    } elseif (strlen($password) < 10 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $error = 'The password must be at least 10 characters and include a letter and a number.';
    } else {
        try {
            $migrator = new Migrator(new Schema(Database::connection()));
            $ran = $migrator->up();
            (new DatabaseSeeder())->run();
            $summary[] = $ran === [] ? 'Schema already up to date.' : 'Applied ' . count($ran) . ' migration(s).';
            $summary[] = 'Baseline data seeded.';

            $existing = Database::first('SELECT id FROM users WHERE email = :email', ['email' => $email]);
            if ($existing !== null) {
                Database::update('users', [
                    'name' => $name,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => 'admin',
                    'status' => 'active',
                    'email_verified_at' => now(),
                    'updated_at' => now(),
                ], 'id = :id', ['id' => $existing['id']]);
                $summary[] = 'Existing account promoted to administrator.';
            } else {
                $userId = Database::insert('users', [
                    'uuid' => uuid(),
                    'name' => $name,
                    'email' => $email,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => 'admin',
                    'status' => 'active',
                    'email_verified_at' => now(),
                    'kyc_status' => 'verified',
                    'referral_code' => strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)),
                    'currency' => (string) Config::get('app.currency', 'USD'),
                    'timezone' => (string) Config::get('app.timezone', 'UTC'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                Database::insert('wallets', [
                    'user_id' => $userId,
                    'currency' => (string) Config::get('app.currency', 'USD'),
                    'balance_minor' => 0,
                    'available_minor' => 0,
                    'pending_minor' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $summary[] = 'Administrator created.';
            }

            @file_put_contents($lockFile, date('c') . ' installed via setup.php' . PHP_EOL, LOCK_EX);
            $done = true;
        } catch (Throwable $e) {
            $error = 'Installation failed: ' . $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Veltron Digital — setup</title>
    <style>
        body{margin:0;padding:40px 16px;background:#F5F7FC;color:#101B35;font:15px/1.6 -apple-system,Segoe UI,Arial,sans-serif}
        .card{max-width:520px;margin:0 auto;background:#fff;border:1px solid #E4E9F2;border-radius:16px;padding:28px}
        h1{font-size:22px;margin:0 0 6px}
        p{color:#5b6478;margin:0 0 16px}
        label{display:block;font-weight:600;font-size:13px;margin:14px 0 6px}
        input{width:100%;box-sizing:border-box;padding:11px 12px;border:1px solid #D6DEEA;border-radius:10px;font-size:14px}
        button{margin-top:20px;width:100%;padding:12px;border:0;border-radius:10px;background:#246BFD;color:#fff;font-size:15px;font-weight:600;cursor:pointer}
        .error{background:#FDECEC;color:#B42318;border-radius:10px;padding:12px;margin-bottom:14px}
        .ok{background:#E7F7EF;color:#166534;border-radius:10px;padding:12px;margin-bottom:14px}
        code{background:#F1F4FA;padding:2px 5px;border-radius:5px;font-size:13px}
    </style>
</head>
<body>
<div class="card">
    <?php if ($done): ?>
        <h1>Installation complete</h1>
        <div class="ok"><?= htmlspecialchars(implode(' ', $summary), ENT_QUOTES, 'UTF-8') ?></div>
        <p><strong>Delete <code>setup.php</code> from htdocs now.</strong> You can sign in at <code>/login</code> and finish configuration in the admin panel.</p>
        <p>Remove <code>INSTALL_TOKEN</code> from <code>.env</code> as well.</p>
    <?php else: ?>
        <h1>Veltron Digital setup</h1>
        <p>One-time installation: applies migrations, seeds baseline data and creates the administrator.</p>
        <?php if ($error !== ''): ?><div class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
        <form method="post" action="">
            <label for="token">Installation token (INSTALL_TOKEN in .env)</label>
            <input id="token" name="token" type="password" required autocomplete="off">
            <label for="name">Administrator name</label>
            <input id="name" name="name" value="Platform Administrator" required maxlength="120">
            <label for="email">Administrator email</label>
            <input id="email" name="email" type="email" required maxlength="190">
            <label for="password">Password (10+ characters, letters and numbers)</label>
            <input id="password" name="password" type="password" required minlength="10" autocomplete="new-password">
            <button type="submit">Install Veltron Digital</button>
        </form>
        <p style="margin-top:16px;font-size:13px">Delete this file after a successful install.</p>
    <?php endif; ?>
</div>
</body>
</html>
