<?php

/*
 * Writes the first .env on the server. Every secret is made here and never printed.
 * Usage: SITELOG_DB=name SITELOG_DB_USER=user SITELOG_DB_PASS=temporary php deploy/configure.php
 * The database password it is given works once: a new random one replaces it straight away.
 */

$target = dirname(__DIR__).'/.env';
if (file_exists($target)) {
    exit("The .env file is there already. Nothing changed.\n");
}
[$name, $user, $temporary] = [getenv('SITELOG_DB'), getenv('SITELOG_DB_USER'), getenv('SITELOG_DB_PASS')];
if (! $name || ! $user || ! $temporary) {
    fwrite(STDERR, "SITELOG_DB, SITELOG_DB_USER and SITELOG_DB_PASS are needed.\n");
    exit(1);
}

$password = 'Aa1'.bin2hex(random_bytes(20));
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
$database = new PDO("mysql:host=127.0.0.1;dbname=$name", $user, $temporary, $options);

// Written before the password changes, so the new one can never be lost.
$values = [
    'APP_NAME' => '"Construction Management"',
    'APP_ENV' => 'production',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'APP_DEBUG' => 'false',
    'APP_URL' => 'https://geckox.net',
    'ASSET_URL' => 'https://geckox.net/construction-management',
    'SITELOG_BASE_PATH' => 'construction-management',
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
    'SESSION_PATH' => '/construction-management',
    'SESSION_COOKIE' => 'sitelog_session',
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
    'MAIL_FROM_NAME' => '"Construction Management"',
    'SUPPORT_EMAIL' => 'support@geckox.net',
    '# The main site. The secret is SITELOG_TOOL_SECRET in its own .env, and both must be the same.' => null,
    'GECKOX_URL' => 'https://geckox.net',
    'GECKOX_TOOL_SECRET' => '',
    '# Google Gemini, from aistudio.google.com. A free key makes drafts from typed notes only. Say "true" to GEMINI_PAID_TIER only when billing is on for this key.' => null,
    'GEMINI_API_KEY' => '',
    'GEMINI_PAID_TIER' => 'false',
    '# Optional second speech provider.' => null,
    'SONIOX_API_KEY' => '',
    '# Photos, recordings and PDFs. "s3" needs the AWS_ values too (see .env.example).' => null,
    'SITELOG_DISK' => 'local',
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
