<?php
if (PHP_SAPI !== 'cli') { exit; } // Test code: never runs over the web.
/**
 * php -n test_connect.php <plugin dir>
 * Connect with RT: keys RT hands over land in one payment account; Disconnect
 * takes them out again. The shared state/exchange rules are tested with the
 * template in the payment repo (integrations/wordpress/connect/tests).
 */
$GLOBALS['plugin_dir'] = rtrim($argv[1] ?? dirname(__DIR__, 2), '/\\');
require __DIR__ . '/stubs.php';
require_once $GLOBALS['plugin_dir'] . '/includes/rt-nft-checkout-connect-setup.php';

$fail = 0;
function check($name, $cond) { global $fail; echo ($cond ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$cond) $fail++; }

$GLOBALS['options'][RTNFCH_SETTINGS_OPTION] = serialize(['sandbox' => 'yes']); // stored as a string on some sites
$GLOBALS['options'][RTNFCH_ACCOUNTS_OPTION] = [];
check('test mode on = test', 'test' === rtnfch_connect_mode());

$answer = ['plugin' => 'nft', 'mode' => 'test', 'business_name' => 'Acme Peptides', 'public_key' => 'dpk.PUB', 'secret_key' => 'dsk.SEC'];
check('save accepted', true === rtnfch_connect_save($answer));
$accounts = rtnfch_get_accounts();
check('one account named after the business', 1 === count($accounts) && 'Acme Peptides' === $accounts[0]['title']);
check('test keys saved, test on', 'dpk.PUB' === $accounts[0]['sandbox_public_key'] && 'dsk.SEC' === $accounts[0]['sandbox_secret_key'] && 'on' === $accounts[0]['has_sandbox']);

check('reconnect reuses the account', true === rtnfch_connect_save($answer) && 1 === count(rtnfch_get_accounts()));
check('wrong key shape refused', true !== rtnfch_connect_save(['mode' => 'test', 'public_key' => 'x', 'secret_key' => 'y']));

// A hand-made account with the same keys is reused, not duplicated.
$GLOBALS['options']['rtnfch_connect_accounts'] = [];
$GLOBALS['options'][RTNFCH_ACCOUNTS_OPTION] = [['title' => 'Mine', 'unique_id' => 'acc_mine', 'live_public_key' => 'dpk.L', 'live_secret_key' => 'dsk.L', 'sandbox_public_key' => '', 'sandbox_secret_key' => '']];
rtnfch_connect_save(['mode' => 'live', 'business_name' => 'Acme', 'public_key' => 'dpk.L', 'secret_key' => 'dsk.L2']);
$accounts = rtnfch_get_accounts();
check('same live key: existing account updated', 1 === count($accounts) && 'Mine' === $accounts[0]['title'] && 'dsk.L2' === $accounts[0]['live_secret_key']);

rtnfch_connect_forget('live');
$accounts = rtnfch_get_accounts();
check('disconnect keeps a hand-entered account and its keys', 1 === count($accounts) && 'dpk.L' === $accounts[0]['live_public_key']);

// An account Connect made is last in line, and Disconnect removes it.
$GLOBALS['options'][RTNFCH_ACCOUNTS_OPTION][0]['priority'] = 3;
rtnfch_connect_save(['mode' => 'test', 'business_name' => 'Acme', 'public_key' => 'dpk.T', 'secret_key' => 'dsk.T']);
$accounts = rtnfch_get_accounts();
check('connected account comes after hand accounts', 2 === count($accounts) && 4 === $accounts[1]['priority']);
rtnfch_connect_forget('test');
$accounts = rtnfch_get_accounts();
check('disconnect removes the account Connect made', 1 === count($accounts) && 'Mine' === $accounts[0]['title']);
echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
