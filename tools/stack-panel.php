<?php

/*
 * Prepares a throw-away License Panel for tools/stack-test.sh.
 * Usage: GECKOX_CONFIG=file php tools/stack-panel.php <panel folder> <address of the Hub>
 * Prints: key id, store secret, webhook secret.
 */
declare(strict_types=1);

[, $panel, $hub] = $argv;
require "$panel/app/bootstrap.php";

use GeckoX\Auth;
use GeckoX\Crypto;
use GeckoX\Db;
use GeckoX\Migrate;
use GeckoX\Migrator;
use GeckoX\Store;
use GeckoX\Util;

Db::installSchema("$panel/database/schema.sql");
Migrator::run();
Migrate::ensure();
Crypto::generateSigningKey('k1');
[$key, $secret] = Store::createClient('stack test', '', 0);
Util::saveSetting('store_webhook_url', "$hub/api/license/webhook");
$webhook = Store::newWebhookSecret(0);
Db::insert('admins', ['email' => 'boss@example.com', 'name' => 'Boss', 'role' => 'super_admin', 'password_hash' => Auth::hash('Correct-Horse-9'), 'status' => 'active', 'created_at' => time(), 'updated_at' => time()]);
echo "$key $secret $webhook\n";
