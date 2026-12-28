<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

require_once plugin_dir_path(__FILE__) . 'config.php';
require_once plugin_dir_path(__FILE__) . 'rt-nft-checkout-payment-gateway-utils.php';

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * WooCommerce Blocks integration.
 *
 * NFT-11: the block checkout goes through WooCommerce's Store API like every
 * other gateway. Place Order is not intercepted; the Store API validates the
 * checkout (required fields, terms, stock, captcha / anti-fraud hooks, this
 * gateway's own validators and consent checkbox) and calls process_payment(),
 * whose redirect sends the shopper to the order-received page while RT
 * e-mails the voucher.
 */
class RTNFCH_Blocks_Gateway extends AbstractPaymentMethodType {

	protected $name = RTNFCH_GATEWAY_ID;
	protected $id   = RTNFCH_GATEWAY_ID;

	public function initialize() {
		$this->settings = rtnfch_get_settings();
	}

	public function is_active() {
		if (
			!isset($this->settings['enabled']) ||
			$this->settings['enabled'] !== 'yes'
		) {
			return false;
		}

		$gateways = WC()->payment_gateways ? WC()->payment_gateways->payment_gateways() : [];
		$gateway  = $gateways[$this->name] ?? null;
		if ($gateway && method_exists($gateway, 'is_available')) {
			return $gateway->is_available();
		}

		return true;
	}

	public function get_payment_method_script_handles() {
		$blocks_js_path = plugin_dir_path(RTNFCH_GATEWAY_FILE) . 'assets/js/rt-nft-checkout-blocks.js';
		$blocks_js_ver  = file_exists($blocks_js_path) ? filemtime($blocks_js_path) : RTNFCH_PLUGIN_VERSION;

		wp_register_script(
			'rt-nft-checkout-blocks-js',
			plugin_dir_url(RTNFCH_GATEWAY_FILE) . 'assets/js/rt-nft-checkout-blocks.js',
			['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n'],
			$blocks_js_ver,
			true
		);
		return ['rt-nft-checkout-blocks-js'];
	}

	public function get_payment_method_data() {
		$title       = $this->settings['title'] ?? __('Pay by card', 'rt-nft-checkout');
		$default     = __('Pay securely by card. After you place the order, we email you a secure link from RT to pay.', 'rt-nft-checkout');
		$description = $this->settings['description'] ?? $default;
		$minimum     = '';

		if (WC()->cart) {
			$amount   = (float) WC()->cart->get_total('edit');
			if ($amount < 0.01) {
				$totals = WC()->cart->get_totals();
				$amount = (float) ($totals['total'] ?? 0);
			}
			$gateways = WC()->payment_gateways ? WC()->payment_gateways->payment_gateways() : [];
			$gateway  = $gateways[$this->name] ?? null;
			if ($gateway && method_exists($gateway, 'get_checkout_info_for_amount')) {
				$info = $gateway->get_checkout_info_for_amount($amount);
				if (!empty($info['title']))    $title       = $info['title'];
				if (!empty($info['subtitle'])) $description = $info['subtitle'];
			}
			if ($gateway && method_exists($gateway, 'get_card_minimum_notice_for_amount')) {
				$minimum = $gateway->get_card_minimum_notice_for_amount($amount);
			}
		}

		// The standard description already says how paying works; a shop's own words may not.
		$email_notice = $minimum === '' && $description !== $default
			? __('After you place the order, we email you a secure link to pay by card. Your order is saved until you pay.', 'rt-nft-checkout')
			: '';
		if ($minimum !== '') {
			$description = '<p class="rt-nft-checkout-minimum" role="alert">' . esc_html($minimum) . '</p>';
		}

		$is_active = $this->is_active();
		return [
			'id'                    => $this->name,
			'title'                 => sanitize_text_field($title),
			'description'           => wp_kses_post($description),
			'icon'                  => plugin_dir_url(RTNFCH_GATEWAY_FILE) . 'assets/images/rt-logo.svg',
			'supports'              => ['products'],
			'isActive'              => $is_active,
			'can_pay'               => $is_active,
			'show_consent_checkbox' => ($this->settings['show_consent_checkbox'] ?? 'no') === 'yes',
			'consent_label'         => __('I consent to the collection of my data to process this payment', 'rt-nft-checkout'),
			'consent_nonce'         => wp_create_nonce('rtnfch_payment'),
			'email_notice'          => $email_notice,
		];
	}
}
