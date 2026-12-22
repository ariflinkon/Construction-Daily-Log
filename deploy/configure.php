<?php

/*
 * Writes the first .env on the server. Every secret is made here and never printed.
 * Usage: TME_DB=name TME_DB_USER=user TME_DB_PASS=temporary php deploy/configure.php
 * The database password it is given works once: a new random one replaces it straight away.
 */

$target = dirname(__DIR__).'/.env';
if (file_exists($target)) {
    exit("The .env file is there already. Nothing changed.\n");
}
[$name, $user, $temporary] = [getenv('TME_DB'), getenv('TME_DB_USER'), getenv('TME_DB_PASS')];
if (! $name || ! $user || ! $temporary) {
    fwrite(STDERR, "TME_DB, TME_DB_USER and TME_DB_PASS are needed.\n");
    exit(1);
}

$password = 'Aa1'.bin2hex(random_bytes(20));
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
$database = new PDO("mysql:host=127.0.0.1;dbname=$name", $user, $temporary, $options);

// Written before the password changes, so the new one can never be lost.
$key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
openssl_pkey_export($key, $pem);
$point = openssl_pkey_get_details($key)['ec'];
$public = "\x04".str_pad($point['x'], 32, "\0", STR_PAD_LEFT).str_pad($point['y'], 32, "\0", STR_PAD_LEFT);

$values = [
    'APP_NAME' => '"Tender Match Engine"',
    'APP_ENV' => 'production',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'APP_DEBUG' => 'false',
    'APP_URL' => 'https://geckox.net',
    'ASSET_URL' => 'https://geckox.net/tender',
    'SITELOG_BASE_PATH' => 'tender',
    'APP_LOCALE' => 'bn',
    'APP_FALLBACK_LOCALE' => 'en',
    'BCRYPT_ROUNDS' => '12',
    'LOG_CHANNEL' => 'daily',
    'LOG_LEVEL' => 'warning',
    'DB_CONNECTION' => 'mariadb',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_DATABASE' => $name,
    'DB_USERNAME' => $user,
    'DB_PASSWORD' => $password,
    'SESSION_DRIVER' => 'database',
    'SESSION_PATH' => '/tender',
    'SESSION_COOKIE' => 'tme_session',
    'SESSION_SECURE_COOKIE' => 'true',
    'CACHE_STORE' => 'database',
    'QUEUE_CONNECTION' => 'database',
    'FILESYSTEM_DISK' => 'local',
    '# Mail. Until MAIL_USERNAME and MAIL_PASSWORD are filled, keep "log". Then change it to "smtp".' => null,
    'MAIL_MAILER' => 'log',
    'MAIL_SCHEME' => 'smtps',
    'MAIL_HOST' => 'smtp.hostinger.com',
    'MAIL_PORT' => '465',
    'MAIL_USERNAME' => '',
    'MAIL_PASSWORD' => '',
    'MAIL_FROM_ADDRESS' => 'support@geckox.net',
    'MAIL_FROM_NAME' => '"Tender Match Engine"',
    'SUPPORT_EMAIL' => 'support@geckox.net',
    '# Telegram alerts, from BotFather.' => null,
    'TELEGRAM_BOT_TOKEN' => '',
    'TELEGRAM_BOT_USERNAME' => '',
    'TELEGRAM_WEBHOOK_SECRET' => bin2hex(random_bytes(24)),
    '# Browser alerts. Do not change these, or everyone has to turn alerts on again.' => null,
    'VAPID_PUBLIC_KEY' => rtrim(strtr(base64_encode($public), '+/', '-_'), '='),
    'VAPID_PRIVATE_KEY' => base64_encode($pem),
    '# The main site. The secret is TENDER_TOOL_SECRET in its own .env, and both must be the same.' => null,
    'GECKOX_URL' => 'https://geckox.net',
    'GECKOX_TOOL_SECRET' => '',
    '# Keep a copy of this key outside the server. A backup cannot be opened without it.' => null,
    'BACKUP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'BACKUP_DISK' => 'local',
];
$lines = '';
foreach ($values as $setting => $value) {
    $lines .= $value === null ? "\n$setting\n" : "$setting=$value\n";
}
umask(0077);
file_put_contents($target, $lines);

try {
    $database->exec('SET PASSWORD = PASSWORD('.$database->quote($password).')');
    new PDO("mysql:host=127.0.0.1;dbname=$name", $user, $password, $options);
} catch (PDOException $error) {
    unlink($target);
    fwrite(STDERR, 'The database password could not be changed: '.$error->getCode()."\n");
    exit(1);
}
echo "The .env file is ready, with a new database password.\n";
