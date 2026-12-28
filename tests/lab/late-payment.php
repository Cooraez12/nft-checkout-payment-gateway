<?php
/**
 * Late, double and never-paid card payments on a real WooCommerce. RT is a
 * stand-in: nothing leaves the machine and no money moves.
 *
 *   wp eval-file tests/lab/late-payment.php     (WooCommerce and this plugin active)
 */
if (!defined('WP_CLI')) exit(1);

$GLOBALS['rt'] = ['send' => 'ok', 'status' => null, 'cancel' => 'ok', 'log' => []];
$GLOBALS['mails'] = [];
add_filter('pre_wp_mail', function ($p, $m) { $GLOBALS['mails'][] = $m; return true; }, 1, 2);
add_filter('pre_http_request', function ($pre, $args, $url) {
	$say  = static fn($c, $b) => ['headers' => [], 'body' => wp_json_encode($b), 'response' => ['code' => $c, 'message' => ''], 'cookies' => []];
	$body = json_decode((string) ($args['body'] ?? ''), true);
	$name = basename((string) wp_parse_url($url, PHP_URL_PATH));
	$GLOBALS['rt']['log'][] = [$name, $body];
	switch ($name) {
		case 'dailylimit':
			return $say(200, ['status' => 'success']);
		case 'send':
			if ($GLOBALS['rt']['send'] !== 'ok') return $say(503, ['status' => 'error', 'message' => 'down']);
			$id = wp_generate_uuid4();
			return $say(200, ['status' => 'success', 'message' => 'Voucher email sent', 'data' => ['voucher_id' => $id, 'reference' => $body['reference'], 'customer_email' => $body['email'] ?? '', 'purchase_url' => "https://app.rt.app/voucher/redeem/$id?issued=" . time() . '&signature=lab']]);
		case 'update-txn-status':
			return $GLOBALS['rt']['status'] ? $say(200, $GLOBALS['rt']['status']) : $say(404, ['status' => 'error']);
		case 'cancel-order-link':
			return $GLOBALS['rt']['cancel'] === 'paying' ? $say(200, ['status' => false, 'updated_status' => 'reconciliation_required']) : $say(200, ['status' => true, 'updated_status' => 'expired']);
	}
	return new WP_Error('lab_blocked', $url);
}, 1, 3);

const PUB = 'dpk.lab0001';
const SEC = 'dsk.lab0001';
update_option('woocommerce_currency', 'USD');
update_option('woocommerce_coming_soon', 'no');
update_option('woocommerce_manage_stock', 'yes');
update_option('woocommerce_hold_stock_minutes', '60');
update_option('woocommerce_calc_taxes', 'no');
update_option('rtnfch_accounts', [['title' => 'Lab', 'unique_id' => 'acc_lab', 'priority' => 1, 'live_public_key' => PUB, 'live_secret_key' => SEC, 'live_status' => 'active', 'has_sandbox' => 'off']]);
update_option('woocommerce_rt-nft-checkout_settings', ['enabled' => 'yes', 'sandbox' => 'no', 'order_status' => 'processing', 'title' => 'Card']);
update_option('woocommerce_bacs_settings', ['enabled' => 'yes', 'title' => 'Bank']);
WC()->payment_gateways()->init();
wp_set_current_user(0);

$GLOBALS['bad'] = $GLOBALS['all'] = 0;
function check($name, $ok, $detail = '') { $GLOBALS['all']++; if (!$ok) $GLOBALS['bad']++; echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok || $detail === '' ? '' : '  [' . $detail . ']') . "\n"; }
function fresh($o) { wp_cache_flush(); return wc_get_order($o->get_id()); }
function order($stock = 1, $via = 'checkout') {
	static $n = 0; $n++;
	global $wpdb;
	$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%rtnfch_rl_%'"); wp_cache_flush();
	$GLOBALS['rt'] = ['send' => 'ok', 'status' => null, 'cancel' => 'ok', 'log' => []]; $GLOBALS['mails'] = [];
	$p = new WC_Product_Simple(); $p->set_name('Mug'); $p->set_regular_price('25.00'); $p->set_manage_stock(true); $p->set_stock_quantity($stock); $p->set_status('publish'); $p->save();
	$o = wc_create_order(['customer_id' => 0]); $o->set_created_via($via); $o->add_product($p, 1);
	$o->set_address(['first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => "buyer$n@example.invalid", 'phone' => '4155550132', 'country' => 'US', 'state' => 'CA', 'postcode' => '94016', 'city' => 'Colma', 'address_1' => '1 Main St'], 'billing');
	$o->set_payment_method(WC()->payment_gateways()->payment_gateways()['rt-nft-checkout']);
	$o->calculate_totals(false); $o->save();
	$GLOBALS['product'] = $p->get_id();
	return $o;
}
function stock() { wp_cache_flush(); return (int) wc_get_product($GLOBALS['product'])->get_stock_quantity(); }
function pay($o) { global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%rtnfch_rl_%'"); wp_cache_flush(); return WC()->payment_gateways()->payment_gateways()['rt-nft-checkout']->process_payment($o->get_id()); }
function msg($o, $status, $uuid, $extra = [], $secret = SEC) {
	static $t = 0; $t++;
	$raw = wp_json_encode(array_merge(['order_id' => $o->get_id(), 'order_status' => $status, 'payment_status' => $status, 'pay_id' => base64_encode($uuid), 'amount' => '25.00', 'curr_code' => 'USD', 'mode' => 'live', 'sent_at' => "t$t"], $extra));
	$r = new WP_REST_Request('POST', '/rt-nft-checkout/v1/data'); $r->set_body($raw); $r->set_header('content-type', 'application/json');
	$ts = (string) time(); $r->set_header('x-timestamp', $ts); $r->set_header('x-signature', hash_hmac('sha256', "$ts.$raw", $secret));
	$a = rest_do_request($r); wp_cache_flush();
	return [$a->get_status(), $a->get_data()['engine_reason'] ?? ($a->get_data()['message'] ?? '')];
}
function notes($o, $has = '') { return array_values(array_filter(array_map(fn($n) => $n->content, wc_get_order_notes(['order_id' => $o->get_id()])), fn($c) => $has === '' || stripos($c, $has) !== false)); }
function age($o, $minutes) {
	global $wpdb; $m = gmdate('Y-m-d H:i:s', time() - 60 * $minutes); $c = gmdate('Y-m-d H:i:s', time() - 60 * $minutes - 60);
	$wpdb->update($wpdb->prefix . 'wc_orders', ['date_updated_gmt' => $m, 'date_created_gmt' => $c], ['id' => $o->get_id()]);
	$wpdb->update($wpdb->posts, ['post_modified' => get_date_from_gmt($m), 'post_modified_gmt' => $m, 'post_date' => get_date_from_gmt($c), 'post_date_gmt' => $c], ['ID' => $o->get_id()]);
	wp_cache_flush();
}
function later() { // two hours pass: forget when RT was last asked
	global $wpdb; foreach ([$wpdb->postmeta, $wpdb->prefix . 'wc_orders_meta'] as $t) $wpdb->query("DELETE FROM $t WHERE meta_key LIKE '\\_rtnfch\\_last\\_%sync%'");
	$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%rtnfch_sync_%'"); wp_cache_flush();
}
function timer() { do_action('woocommerce_cancel_unpaid_orders'); wp_cache_flush(); }
function touched($o) { return fresh($o)->get_date_modified()->getTimestamp() > time() - 60; }
$loader = RTNFCH_GATEWAY_Loader::get_instance();
$A = fn() => wp_generate_uuid4();

echo 'plugin ' . RTNFCH_PLUGIN_VERSION . ', WooCommerce ' . WC()->version . ', PHP ' . PHP_VERSION . ', new order storage ' . get_option('woocommerce_custom_orders_table_enabled') . "\n";

echo "== A. An order nobody pays is closed by WooCommerce\n";
$o = order(); $GLOBALS['rt']['send'] = 'down'; $r = pay($o); age($o, 120); timer();
check('A1 RT is down when the order is placed: the shopper gets no link, the order closes after the hold time', $r['result'] === 'failure' && fresh($o)->get_status() === 'cancelled', $r['result'] . ' ' . fresh($o)->get_status());
$o = order(); pay($o); age($o, 120); timer();
check('A2 link sent, never opened: closed, RT is told', fresh($o)->get_status() === 'cancelled' && in_array('cancel-order-link', array_column($GLOBALS['rt']['log'], 0), true), fresh($o)->get_status());
$o = order(); pay($o); age($o, 120); $loader->sync_pending_orders(); $t = touched($o);
check('A3 the check every two hours does not restart the hold time', !$t && count($GLOBALS['rt']['log']) >= 3);
update_option('woocommerce_hold_stock_minutes', '180'); $o = order(); pay($o); age($o, 1);
	for ($h = 1; $h <= 12; $h++) { // a day: every two hours the plugin asks RT, then WooCommerce looks for old orders
		later(); $m = fresh($o)->get_date_modified()->getTimestamp(); age($o, (int) round((time() - $m) / 60) + 120); $loader->sync_pending_orders(); timer(); }
	check('A4 a shop that holds orders 3 hours: not still open after a day', fresh($o)->get_status() === 'cancelled', fresh($o)->get_status()); update_option('woocommerce_hold_stock_minutes', '60');
$o = order(); pay($o); $loader->sync_single_order_status(fresh($o)); age($o, 120); ob_start(); do_action('woocommerce_thankyou', $o->get_id()); ob_end_clean();
check('A5 opening the thank-you page again does not restart the hold time', !touched($o));
$o = order(); pay($o); $u = $A(); [$c] = msg($o, 'expired', $u); $st = fresh($o)->get_status(); $pay_soon = fresh($o)->needs_payment(); age($o, 120); timer(); $f = fresh($o);
check('A6 link opened, ran out: can be paid again within the hold time', $c === 200 && $pay_soon, "$c $st");
check('A7 ... and is closed after the hold time (old price cannot be paid any more)', $f->get_status() === 'cancelled' && !$f->needs_payment(), $f->get_status());
$o = order(1, 'admin'); pay($o); msg($o, 'expired', $A()); age($o, 5000); timer();
check('A8 an order the shop owner made by hand stays payable', fresh($o)->needs_payment(), fresh($o)->get_status());
$o = order(); pay($o); msg($o, 'failed', $A()); age($o, 120); timer();
check('A9 a declined card can be tried again (WooCommerce leaves a failed order open)', fresh($o)->get_status() === 'failed', fresh($o)->get_status());
$o = order(); pay($o); $u = $A(); msg($o, 'processing', $u); age($o, 120); $GLOBALS['rt']['cancel'] = 'paying'; timer(); $GLOBALS['rt']['cancel'] = 'ok'; $mid = fresh($o)->get_status(); [$c] = msg($o, 'failed', $u); $f = fresh($o);
check('A10 closed while the card was going through, then declined: stays closed', $mid === 'cancelled' && $f->get_status() === 'cancelled' && $c === 200, "$mid " . $f->get_status() . " $c");

echo "== B. Card money for an order that uses another payment method\n";
$switch = function ($o) { $x = fresh($o); $x->set_payment_method('bacs'); $x->set_payment_method_title('Bank'); $x->save(); return $x; };
$o = order(); pay($o); $x = $switch($o); $x->update_status('on-hold'); $u = $A(); $n = count(notes($o)); [$c, $why] = msg($o, 'success', $u); $k = count(notes($o)) - $n;
check('B1 switched to bank transfer, then the card link is paid: RT is answered, one note', $c === 200 && $k === 1, "$c $why notes+$k");
check('B2 ... the order itself is not changed', fresh($o)->get_status() === 'on-hold' && fresh($o)->get_payment_method() === 'bacs');
check('B3 ... the shop owner gets one e-mail', count(array_filter($GLOBALS['mails'], fn($m) => str_contains($m['subject'], '#' . $o->get_id()) && str_contains($m['message'], 'card payment'))) === 1);
msg($o, 'success', $u); check('B4 the same message again: still one note', count(notes($o)) - $n === $k && $k === 1);
$o = order(); pay($o); $x = $switch($o); $x->payment_complete('BANK-1'); $n = count(notes($o)); [$c] = msg($o, 'success', $A());
check('B5 switched and already paid the other way: one note', $c === 200 && count(notes($o)) - $n === 1, "$c notes+" . (count(notes($o)) - $n));
$o = order(); pay($o); $x = $switch($o); $x->add_item((function () { $f = new WC_Order_Item_Fee(); $f->set_name('Fee'); $f->set_total('2.00'); return $f; })()); $x->calculate_totals(false); $x->save(); $n = count(notes($o)); [$c] = msg($o, 'success', $A());
check('B6 switched and the total changed: still one note', $c === 200 && count(notes($o)) - $n === 1, "$c notes+" . (count(notes($o)) - $n));
$o = order(); pay($o); $x = $switch($o); $x->update_status('on-hold'); $n = count(notes($o)); [$c] = msg($o, 'expired', $A());
check('B7 switched, the card link runs out unpaid: answered, no note, order unchanged', $c === 200 && count(notes($o)) === $n && fresh($o)->get_status() === 'on-hold', "$c " . fresh($o)->get_status());
$o = order(); pay($o); $switch($o); $n = count(notes($o)); [$c] = msg($o, 'success', $A(), [], 'wrong-secret');
check('B8 switched, message with a wrong signature: refused, no note', $c === 401 && count(notes($o)) === $n, (string) $c);
$o = order(); $x = $switch($o); [$c] = msg($o, 'success', $A());
check('B9 an order that never had a card link: refused', $c === 401, (string) $c);

echo "== C. Relatives\n";
$o = order(); pay($o); $x = fresh($o); $x->set_total('30.00'); $x->save(); $n = count(notes($o)); [$c] = msg($o, 'success', $A());
check('C1 price changed after the link, old amount paid: not marked paid, one note', !fresh($o)->is_paid() && count(notes($o)) - $n === 1, "$c notes+" . (count(notes($o)) - $n) . ' ' . fresh($o)->get_status());
$o = order(2); pay($o); $u = $A(); msg($o, 'success', $u); $s = stock(); wc_create_refund(['order_id' => $o->get_id(), 'amount' => '25.00', 'restock_items' => false]); $st = fresh($o)->get_status(); [$c] = msg($o, 'success', $u); [$c2] = msg($o, 'failed', $u);
check('C3 paid, refunded, the old messages come again: stays refunded', $st === 'refunded' && fresh($o)->get_status() === 'refunded' && stock() === $s, "$c $c2 " . fresh($o)->get_status());
$n = count(notes($o)); [$c] = msg($o, 'success', $A());
check('C4 paid, refunded, a second card payment arrives: stays refunded, one note', fresh($o)->get_status() === 'refunded' && count(notes($o)) - $n === 1, "$c " . fresh($o)->get_status() . ' notes+' . (count(notes($o)) - $n));
$o = order(); pay($o); $x = fresh($o); $x->update_status('processing'); wc_create_refund(['order_id' => $o->get_id(), 'amount' => '25.00']); $before = fresh($o)->get_status(); $n = count(notes($o)); [$c] = msg($o, 'success', $A());
check('C5 marked paid by hand, refunded, then the card link is paid: stays refunded, one note', $before === 'refunded' && fresh($o)->get_status() === 'refunded' && count(notes($o)) - $n === 1, "$c " . fresh($o)->get_status() . ' notes+' . (count(notes($o)) - $n));
$o = order(); pay($o); $x = fresh($o); $x->update_status('processing'); wc_create_refund(['order_id' => $o->get_id(), 'amount' => '25.00']); msg($o, 'expired', $A());
check('C6 ... or the link runs out: stays refunded', fresh($o)->get_status() === 'refunded', fresh($o)->get_status());
$o = order(2); pay($o); $u = $A(); msg($o, 'success', $u); fresh($o)->update_status('cancelled'); $s = stock(); $GLOBALS['wpdb']->query("DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE '%rtnfch_event_%'"); msg($o, 'success', $u);
check('C6a paid, then cancelled by the shop, the same message comes a day later: stays cancelled', fresh($o)->get_status() === 'cancelled' && stock() === $s, fresh($o)->get_status());
$n = count(notes($o)); msg($o, 'success', $A()); check('C6b ... a second card payment: stays cancelled, one note', fresh($o)->get_status() === 'cancelled' && count(notes($o)) - $n === 1, fresh($o)->get_status());
$o = order(2); pay($o); $u1 = $A(); msg($o, 'pending', $u1); msg($o, 'failed', $u1); pay(fresh($o)); $u2 = $A(); msg($o, 'success', $u2); $s = stock(); $n = count(notes($o)); [$c, $why] = msg($o, 'success', $u1);
check('C7 two links, both paid: paid once, one note about the second', fresh($o)->get_status() === 'processing' && stock() === $s && count(notes($o)) - $n === 1, "$c $why notes+" . (count(notes($o)) - $n));
$n = count(notes($o)); msg($o, 'success', $u2); check('C8 the paying message again: no note', count(notes($o)) === $n);
$o = order(2); pay($o); $u1 = $A(); msg($o, 'pending', $u1); pay(fresh($o)); [$c] = msg($o, 'expired', $u1);
check('C9 same order placed twice: the same link is shown, one voucher', count(array_filter($GLOBALS['rt']['log'], fn($l) => $l[0] === 'send')) === 1);
$o = order(1); pay($o); msg($o, 'success', $A()); check('C10 paid order: stock goes down once', stock() === 0);
$r = pay(fresh($o)); check('C11 a paid order gets no second link', $r['result'] === 'failure' && count(array_filter($GLOBALS['rt']['log'], fn($l) => $l[0] === 'send')) === 1);

echo "== D. The card payment comes after the shop cancelled the unpaid order (1.0.16)\n";
$GLOBALS['ship'] = 0; foreach (['woocommerce_payment_complete', 'woocommerce_order_status_processing', 'woocommerce_order_status_completed'] as $h) add_action($h, function () { $GLOBALS['ship']++; });
$forget = function () { global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%rtnfch_event_%'"); wp_cache_flush(); }; // a day passes
$rtnotes = fn($o) => array_values(array_filter(notes($o), fn($t) => !preg_match('/^(Stock levels|Email |<strong>NFT Checkout<\/strong><br><br>The (order was cancelled|customer did not pay))/', $t)));
$late = function ($stock = 2) use ($A) { $o = order($stock); pay($o); age($o, 120); timer(); $GLOBALS['mails'] = []; $GLOBALS['ship'] = 0; return [$o, $A()]; };
[$o, $u] = $late(); $was = fresh($o)->get_status(); $free = stock(); $n = count($rtnotes($o)); [$c, $why] = msg($o, 'success', $u); $f = fresh($o); $said = $rtnotes($o);
check('D1 cancelled for not paying, then paid: on hold, not processing', $was === 'cancelled' && $c === 200 && $f->get_status() === 'on-hold', "$was $c $why " . $f->get_status());
check('D2 ... the payment stays recorded: paid date and payment number', $f->get_date_paid() && rtnfch_pay_ids_match($f->get_transaction_id(), $u) && $f->get_meta('_rtnfch_payment_success') === 'yes');
check('D3 ... no step that sends goods started', $GLOBALS['ship'] === 0, (string) $GLOBALS['ship']);
check('D4 ... stock went down once', $free === 2 && stock() === 1, "$free " . stock());
check('D5 ... one note, it says what to do', count($said) - $n === 1 && count(notes($o, 'Send the goods, or give the money back')) === 1, implode(' | ', array_slice($said, 0, 3)));
echo '     note: ' . (notes($o, 'Send the goods')[0] ?? '-') . "\n"; foreach ($GLOBALS['mails'] as $m) echo '     mail: ' . (is_array($m['to']) ? implode(',', $m['to']) : $m['to']) . ' | ' . $m['subject'] . "\n";
$k = count(notes($o)); msg($o, 'success', $u); $forget(); msg($o, 'success', $u); msg($o, 'failed', $u); $forget(); msg($o, 'expired', $u); $loader->sync_pending_orders(); $loader->sync_single_order_status(fresh($o)); $f = fresh($o);
check('D6 the same message again, and a day later: no second note, still on hold, stock the same', count(notes($o)) === $k && $f->get_status() === 'on-hold' && stock() === 1, (count(notes($o)) - $k) . ' ' . $f->get_status() . ' ' . stock());
check('D7 the buyer cannot pay it again', !$f->needs_payment() && pay($f)['result'] === 'failure');
$k = count(notes($o)); msg($o, 'success', $A()); check('D8 a second card payment: one note for the owner, still on hold', fresh($o)->get_status() === 'on-hold' && count(notes($o)) - $k === 1, (count(notes($o)) - $k) . ' ' . fresh($o)->get_status());
foreach (['processing', 'completed', 'cancelled'] as $i => $next) {
	[$o, $u] = $late(); msg($o, 'success', $u); $paid = fresh($o)->get_date_paid(); fresh($o)->update_status($next); $s = stock(); $k = count(notes($o)); $forget(); msg($o, 'success', $u); $f = fresh($o);
	check('D9' . 'abc'[$i] . " the owner sets it to $next, the message comes again: stays, no note, stock right", $f->get_status() === $next && count(notes($o)) === $k && stock() === $s && $s === ($next === 'cancelled' ? 2 : 1) && $paid && $f->get_date_paid() == $paid, $f->get_status() . ' ' . stock());
}
[$o, $u] = $late(); msg($o, 'success', $u); wc_create_refund(['order_id' => $o->get_id(), 'amount' => '25.00']); $k = count(notes($o)); $forget(); msg($o, 'success', $u);
check('D9d the owner gives the money back, the message comes again: stays refunded, no note', fresh($o)->get_status() === 'refunded' && count(notes($o)) === $k, fresh($o)->get_status());
[$o, $u] = $late(1); wc_update_product_stock(wc_get_product($GLOBALS['product']), 1, 'decrease'); msg($o, 'success', $u);
check('D10 the last one was sold to somebody else meanwhile: on hold, so nothing is promised', fresh($o)->get_status() === 'on-hold' && $GLOBALS['ship'] === 0, fresh($o)->get_status() . ' stock ' . stock());
$o = order(2); pay($o); fresh($o)->update_status('cancelled'); $GLOBALS['ship'] = 0; msg($o, 'success', $A()); check('D11 cancelled by hand by the owner, then paid: on hold too', fresh($o)->get_status() === 'on-hold' && $GLOBALS['ship'] === 0, fresh($o)->get_status());
update_option('woocommerce_rt-nft-checkout_settings', ['order_status' => 'completed'] + get_option('woocommerce_rt-nft-checkout_settings')); [$o, $u] = $late(); msg($o, 'success', $u);
check('D12 a shop that completes paid orders by itself: still on hold', fresh($o)->get_status() === 'on-hold' && $GLOBALS['ship'] === 0, fresh($o)->get_status()); update_option('woocommerce_rt-nft-checkout_settings', ['order_status' => 'processing'] + get_option('woocommerce_rt-nft-checkout_settings'));
[$o, $u] = $late(); msg($o, 'success', $u); $f = fresh($o); foreach (['_rtnfch_state', '_rtnfch_payment_success'] as $m) $f->update_meta_data($m, $m === '_rtnfch_state' ? 'pending' : ''); $f->save(); $k = count(notes($o)); $forget(); msg($o, 'success', $u);
check('D13 the shop stopped half way through the first message: the next one changes nothing', fresh($o)->get_status() === 'on-hold' && count(notes($o)) === $k && $GLOBALS['ship'] === 0, fresh($o)->get_status());
foreach (['a late payment' => true, 'a normal payment' => false] as $what => $is_late) { // RT refuses to close a link that was paid
	if ($is_late) { [$o, $u] = $late(); } else { $o = order(2); pay($o); $u = $A(); }
	msg($o, 'success', $u); $GLOBALS['rt']['cancel'] = 'paying'; fresh($o)->update_status('cancelled'); $GLOBALS['rt']['cancel'] = 'ok';
	check("D14 $what, then the owner cancels: the note says it was paid, and never that it will be put on hold", count(notes($o, 'does not give the money back')) === 1 && !notes($o, 'is put on hold') && fresh($o)->get_status() === 'cancelled' && stock() === 2, implode(' | ', array_slice(notes($o), 0, 3)));
}
$o = order(2); pay($o); $u = $A(); msg($o, 'processing', $u); $GLOBALS['rt']['cancel'] = 'paying'; fresh($o)->update_status('cancelled'); $GLOBALS['rt']['cancel'] = 'ok'; $k = count(notes($o, 'is put on hold')); msg($o, 'success', $u);
check('D15 paid just before the cancel, RT tells it after: on hold, and no note says the customer paid after the cancel', $k === 1 && fresh($o)->get_status() === 'on-hold' && count(notes($o, 'Send the goods, or give the money back: open')) === 1 && !notes($o, 'paid for this order after'), $k . ' ' . fresh($o)->get_status());
[$o, $u] = $late(); [$c] = msg($o, 'refunded', $u); $st = fresh($o)->get_status(); msg($o, 'success', $u); $k = count(notes($o)); [$c2] = msg($o, 'refunded', $u, ['sent_at' => 'again']); $forget(); msg($o, 'refunded', $u);
check('D16 "money back" comes before "paid": asked to send again, then one note, still on hold', $c === 409 && $st === 'cancelled' && $c2 === 200 && count(notes($o)) - $k === 1 && fresh($o)->get_status() === 'on-hold', "$c $st $c2 " . (count(notes($o)) - $k) . ' ' . fresh($o)->get_status());
[$o, $u] = $late(); msg($o, 'success', $u); $u2 = $A(); msg($o, 'pending', $u2); msg($o, 'failed', $u2); $k = count(notes($o)); msg($o, 'success', $u2);
check('D17 a second link fails, then is paid: the owner is told once, still on hold', count(notes($o)) - $k === 1 && fresh($o)->get_status() === 'on-hold' && stock() === 1, (count(notes($o)) - $k) . ' ' . fresh($o)->get_status());
$o = order(2); pay($o); $x = fresh($o); $x->set_total('30.00'); $x->save(); fresh($o)->update_status('cancelled'); $k = count(notes($o)); msg($o, 'success', $A());
check('D18 cancelled, the price was changed, the old price is paid: stays cancelled, one note', fresh($o)->get_status() === 'cancelled' && count(notes($o)) - $k === 1, fresh($o)->get_status());
echo "== E. As before\n";
$o = order(2); pay($o); $GLOBALS['ship'] = 0; msg($o, 'success', $A()); check('E1 a waiting order is paid: processing, stock down once, success note', fresh($o)->get_status() === 'processing' && stock() === 1 && $GLOBALS['ship'] > 0 && count(notes($o, 'completed successfully')) === 1 && !notes($o, 'Send the goods'), fresh($o)->get_status());
$o = order(2); pay($o); msg($o, 'failed', $A()); $mid = fresh($o)->get_status(); pay(fresh($o)); msg($o, 'success', $A()); check('E2 a failed order is paid again: processing', $mid === 'failed' && fresh($o)->get_status() === 'processing' && stock() === 1 && !notes($o, 'Send the goods'), "$mid " . fresh($o)->get_status());
$o = order(2); pay($o); fresh($o)->update_status('on-hold'); msg($o, 'success', $A()); check('E3 an unpaid order the owner put on hold is paid: processing', fresh($o)->get_status() === 'processing' && stock() === 1, fresh($o)->get_status());

echo "\n{$GLOBALS['all']} checks, {$GLOBALS['bad']} failed\n";
