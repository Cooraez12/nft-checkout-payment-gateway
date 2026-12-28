=== RT NFT Checkout ===
Contributors: rtapp
Tags: woocommerce, payment gateway, card payments, credit card, checkout
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
WC requires at least: 6.5.4
WC tested up to: 11.4
Stable tag: 1.0.16
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let shoppers pay by card in WooCommerce. RT emails a secure payment link, the shopper pays on RT's page, and your order updates by itself.

== Description ==

RT NFT Checkout adds "Pay by card" to your WooCommerce checkout.

= How it works =

1. The shopper chooses Pay by card and places the order.
2. RT emails the shopper a secure payment link. A button on the order page opens the same link at once.
3. The shopper pays by credit or debit card on RT's page. Card details never touch your shop.
4. RT tells your shop that the payment is confirmed, and the order moves to Processing by itself.
5. You get paid in USDC, a digital dollar, in your RT account.

= What you need =

* An approved RT business account. [Open an account](https://app.rt.app/signup/account-type).
* A shop address that starts with https.
* Prices in US dollars. Card payments start at $5.00.

= What you get =

* Set-up with one button, Connect with RT. There are no keys to copy.
* Test mode, to try everything before real money moves.
* The block checkout, the classic checkout and High-Performance Order Storage all work.
* An order is marked paid once, and only after RT has confirmed the exact amount.
* If you cancel an unpaid order, its payment link stops working.

== Installation ==

1. In WordPress open Plugins > Add New Plugin. Search for "RT NFT Checkout". Press Install Now, then Activate.
2. Open WooCommerce > Settings > Payments > RT NFT Checkout. Tick "Offer card payment at checkout". To try it first, tick "Use sandbox (test) keys" too.
3. Press Connect with RT. Sign in to RT and press Connect. You come back to your shop and see "Connected to" and your business name.
4. Place an order of $5.00 or more in your shop and pay it. In test mode no real money moves.
5. Finished testing? Untick "Use sandbox (test) keys", press Save changes, then press Connect with RT once more for real payments.

== Frequently Asked Questions ==

= Why is it called NFT Checkout? =

Each card payment is completed with a digital voucher, which is an NFT. The shopper pays the order total by card and gets an NFT confirmation with it. Your shop still delivers the order as usual. Your part as the seller is in RT's [Terms of Service](https://rt.app/terms/).

= Does the shopper need a crypto wallet? =

No. The shopper pays by card. The payment page may ask for a few details to confirm who they are.

= What do I receive? =

USDC, in your RT account. USDC is a digital dollar, designed so that 1 USDC is worth about 1 US dollar. It is usually ready a few minutes after the card payment is confirmed.

= What does it cost? =

The plugin is free. RT takes a fee from each paid order. Your own fees are in your RT account under Settings > Fees.

= What is the smallest order? =

$5.00. For a smaller order the checkout says "Card payments start at $5.00." The shopper can add more or choose another way to pay.

= The shopper got no email. What now? =

The order page has a button that opens the payment at once, and a Resend voucher button that sends the email again. Ask the shopper to look in the spam folder too.

= How long does the payment link work? =

30 minutes. A shopper who comes back later presses Resend voucher on the order page, or checks out again, and gets a new link.

= Why is an order "Pending payment"? =

The shopper has the link but has not paid yet. The order changes by itself when RT confirms the payment.

= How do I refund an order? =

In RT, not in WooCommerce. Open the payment in your RT account and press Request a refund. RT refunds the full amount after checking it; RT's processing fee is not returned. You can ask within 120 days. For anything else, contact RT support. The Refund button in WooCommerce only writes the refund down and does not send money back.

= Why does "Pay by card" not show at checkout? =

Open WooCommerce > Settings > Payments > RT NFT Checkout and check three things. "Offer card payment at checkout" is ticked. The page says "Connected to" and your business name. The label next to your payment account ends with "Connected". Press Check with RT to ask RT again.

= Can I paste API keys instead? =

Yes. In RT open Developers > API keys. In the plugin press Add account, paste the publishable key and the secret key, and press Save changes.

= Where do I get help? =

At https://rt.app/help/ or by email to support@rt.app.

== Screenshots ==

1. "Pay by card" at your checkout.
2. After the order: the payment link is in the shopper's email and behind the button.
3. The same two steps on a phone.
4. The settings page: four short steps and one blue button.
5. Connected. There were no keys to copy.

== External Services ==

This plugin connects to RT's payment service, operated by RT.app at https://app.rt.app, to send payment vouchers, check payment status and check that your RT business account is active. Nothing is sent until you press Connect with RT or save your API keys in the plugin settings.

What is sent, and when:

* `https://app.rt.app/payment-api/voucher/send` - when a customer places an order with this gateway. Sends the order number, order total and currency, the ordered items (names, quantities, line totals and product image URLs), the customer's name, e-mail address, phone number and billing address, the customer's IP address, the WooCommerce customer ID (0 for guests), the return URL of your shop, your account's public API key and the plugin version. The request is signed with your secret API key; the secret itself is not sent.
* `https://app.rt.app/payment-api/dailylimit` and `https://app.rt.app/payment-api/check-merchant-status` - when the checkout page is shown and when an order is placed, to check that your account is active and the order total is within its daily limit. Sends the amount and your public API key, signed with the secret key.
* `https://app.rt.app/payment-api/update-txn-status` - when the customer returns from RT's payment page or opens the order-received page, when you run "Check RT NFT Checkout payment status" on an order, in the background when you open a pending order in the admin, and every two hours for orders still awaiting payment. Sends the order number, the payment ID (when known) and your public API key, signed with the secret key.
* `https://app.rt.app/payment-api/cancel-order-link` - when an unpaid order is cancelled or fails in WooCommerce. Sends the order number and payment ID, signed with the secret key.
* `https://app.rt.app/payment-api/sync-account-status` - every two hours and when you save the settings or press "Check with RT", to check that your API keys are valid. Sends each account's public key with a signature made with its secret key.
* Connect with RT (optional): when you press Connect with RT in the settings, your browser opens https://app.rt.app/connect-store with your store's address, the page to come back to and a random check value. After you approve in your RT account, RT sends you back with a one-time code. Your server then sends that code, the secret half of the check value and your store's address to https://app.rt.app/payment-api/plugin-connect/exchange, and RT sends back this store's API keys.
* `https://app.rt.app/payment-api/plugin/check/plugin` - only if you enable "Share plugin status with RT" in the settings (off by default): when the plugin is deactivated, when its settings are saved, and after each account sync. Nothing is sent when the plugin is activated. Sends your account titles and public keys, your shop's domain name, and the plugin, WordPress and WooCommerce versions.

RT sends payment status updates back to your shop at `/wp-json/rt-nft-checkout/v1/data`, signed with your secret API key. Updates without a valid signature are rejected.

Your secret API keys are stored in your WordPress database and are only ever used to sign requests; they are never transmitted to RT or shown in the browser. Card details are entered on RT's payment page and never pass through your shop.

* Terms of Service: https://rt.app/terms/
* Privacy Policy: https://rt.app/privacy/
* All RT legal terms: https://rt.app/legal/

== Changelog ==

= 1.0.16 =
* If a customer pays for an order after it was cancelled, the order is now put on hold, with a note for you: send the goods, or give the money back. Before, it went to "Processing" and the goods could be sent by themselves. The payment is still recorded on the order.
* If you cancel an order that was already paid, the note now says that the money is not given back by itself.

= 1.0.15 =
* If a customer switches an order to another payment method and the card link we emailed is paid anyway, the order now gets a note and you get one email, so you can check it. The same happens when a card payment arrives for an order that is already paid or refunded. The order itself is not changed.
* An order whose payment link ran out is now cancelled after your "Hold stock" time, like other unpaid orders. Before, it stayed open and could be paid later at its old price. Orders you create by hand stay open.
* Our payment checks no longer restart the "Hold stock" time, so unpaid orders are cancelled on time.
* A cancelled order stays cancelled when a declined card is reported late, and a refunded order stays refunded.
* If you cancel an order after it was paid, a repeated message about that payment no longer opens it again.
* If the order total changed after the link was sent and the old amount is paid, the order says so straight away.

= 1.0.14 =
* The RT logo now shows next to RT NFT Checkout in WooCommerce > Settings > Payments and at checkout.
* A payment link works for 30 minutes. A shopper who comes back later now gets a new link instead of the old one that no longer opens.
* While a card payment is being processed, the shopper is not offered another payment link.
* Easier set-up: the steps are at the top of the settings page, and Connect with RT keeps the boxes you just ticked.
* Testing first and going live later now uses one payment account, so your settings can always be saved.
* Tested with WooCommerce 11.4.

= 1.0.13 =
* Tested with WordPress 7.2.
* The readme now explains Connect with RT, including what it sends to RT.

= 1.0.12 =
* When WooCommerce cancels an order because the customer did not pay in time, RT now shows the card payment link as Expired, not Cancelled. An order you cancel yourself still shows Cancelled, and the order note says which one happened.

= 1.0.11 =
* Connect with RT: one click sets up your keys. Nothing to copy or paste.

= 1.0.10 =
* After checkout, shoppers see the "Almost done – check your email" page at the top of the order page, with the order, total, email and voucher steps, in block and classic checkouts and block themes.
* New "Resend voucher" button: sends the same payment email again (once a minute at most). No new order or payment link.

= 1.0.9 =
* Tested with WordPress 7.2 and WooCommerce 11.3.
* Settings page no longer uses the jQuery function that jQuery 4 removes.

= 1.0.8 =
* A payment message from RT and a status check arriving at the same moment can no longer mark an order paid twice.
* New wording on the page shoppers see after checkout, with a CLICK HERE button that opens the card payment straight away, without waiting for the email.
* New setting "Skip voucher page": when on, shoppers go straight to the card payment after checkout. The email is still sent. Off by default.
* Placing the same order again with the same total and email no longer sends a second payment email: the shopper sees the link already sent. A changed total or a corrected email gets a new one.
* The order-received page is now built by the plugin on the server and shows the shopper's payment link (the CLICK HERE button) and full email address. Only https links on RT's own address are shown.

= 1.0.7 =
* Updated the plugin's web address in the plugin details.

= 1.0.6 =
* Cancelling an order in WooCommerce now cancels its card payment in your RT account too: the e-mail RT sent the customer stops working, whether or not they had opened it.
* If the card payment is already going through when you cancel, RT keeps the payment and the order says so.

= 1.0.5 =
* All functions, classes, settings, order data and scripts now use the plugin's own "rtnfch" prefix. Existing settings, orders and payment links are moved over automatically on update.
* Activation now only creates the plugin's table and settings. It no longer contacts RT.
* The payment-link table is created reliably on all MySQL versions.
* Test-mode and setup notices appear only on the plugin's settings screen and WooCommerce order screens.
* Admin styles are limited to the plugin's own settings screen.

= 1.0.4 =
* New name: RT NFT Checkout. Prepared for the WordPress.org plugin directory.
* Licence is now GPLv2 or later.

= 1.0.3 =
* Explains the card minimum at checkout instead of hiding the payment method.

= 1.0.2 =
* Security improvements: signed requests and webhooks, stricter payment checks, and no secret keys sent over the network.
* Works with the block checkout and High-Performance Order Storage.
* Plugin status is shared with RT only if you turn it on (off by default).

= 1.0.1 =
* Security: signed account checks and HTTPS-only connections.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.16 =
A cancelled order that is paid late is now put on hold, so you decide what to do. No settings change.

= 1.0.15 =
You are told when a card payment arrives for an order that no longer needs it. Old unpaid orders are cancelled on time. No settings change.

= 1.0.14 =
Shoppers who come back late get a payment link that works. Easier set-up. No settings change.

= 1.0.10 =
Shoppers see the "Almost done – check your email" page after checkout, with a Resend voucher button.

= 1.0.9 =
Compatibility update for WordPress 7.2. No change to how payments work.

= 1.0.8 =
Prevents an order being marked paid twice. New after-checkout wording and an optional "Skip voucher page" setting (off by default).

= 1.0.7 =
No settings change.

= 1.0.6 =
Cancelled orders now show as cancelled in RT and their payment e-mail stops working. No settings change.

= 1.0.5 =
Renames the plugin's stored data to its own prefix. Settings and orders are moved automatically. Test stores that point at another RT environment should use the rtnfch_api_base filter or the RTNFCH_HOST constant.
