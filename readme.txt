=== Kartix – Card2Card Payments for WooCommerce ===
Contributors: meysamaliani
Tags: woocommerce, bank transfer, manual payment, receipt, card to card
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Kartix – Card2Card Payments for WooCommerce is an offline card-to-card payment method for WooCommerce with private receipt uploads and manual payment approval.

== Description ==

Kartix – Card2Card Payments for WooCommerce (کارت به کارت هوشمند) adds a manual card-to-card payment method to WooCommerce. No online payment gateway is used.

Features:
* One destination card configured in WooCommerce payment settings.
* Card number and optional IR IBAN displayed to the buyer, with click-to-copy support.
* Receipt upload (JPG, PNG, WebP, or PDF; up to 5 MB) to a private folder outside the web document root.
* Sender's mobile number is collected and saved with the order for store administration. SMS verification is not included in the free version.
* Orders remain On hold until staff review the bank transfer and receipt.
* Staff-only receipt download and a manual approve action in the orders list (moves order to Completed).
* Classic checkout and WooCommerce Checkout Block integration.
* Persian and English UI copy chosen from the site's locale.

Kartix – Card2Card Payments for WooCommerce does not verify deposits with any bank. A submitted receipt is not proof of payment. Manually verify all transfers before marking an order complete.

No customer data is transmitted to the developer's website. The free version does not connect to an external SMS service and does not send or verify SMS codes.

== SMS Verification (Licensed Version) ==

SMS verification of the sender's phone number is not included in the free version available from WordPress.org. The free version records the phone number with the order for store administration, but does not send an SMS or verify ownership of the number.

To get the unlimited licensed version, which includes SMS phone-number verification, visit the [Kartix license page](https://aliannezhadi.github.io/fa/cardtocard/#license).

== Installation ==

1. Install the plugin ZIP from Plugins > Add New, or upload the kartix-card2card folder to wp-content/plugins/.
2. Activate WooCommerce and then Kartix – Card2Card Payments for WooCommerce.
3. Open WooCommerce > Settings > Payments > Kartix – Card2Card Payments for WooCommerce, enable the method and configure your bank card.
4. Save changes, then reload the page to verify the card is saved.
5. Test receipt storage, a checkout order, and the administrative receipt download and approval on a staging site.

A private directory outside the public web root is required. On systems where the directory cannot be created or written, receipt upload fails closed. Host owners may override the target through the ccip_private_receipt_dir filter to another PRIVATE absolute directory outside the document root.

== Frequently Asked Questions ==

= Is this an automatic payment gateway? =
No. Bank transfers are checked manually by a shop administrator.

= Does the free version send SMS or verify mobile numbers? =
No. The free version records the sender's mobile number with the order for administration, but it does not send SMS messages or verify the number. SMS verification is available in the licensed unlimited version. See the [license page](https://aliannezhadi.github.io/fa/cardtocard/#license) for details.

= How can I get SMS verification? =
Purchase the licensed unlimited version from the [Kartix license page](https://aliannezhadi.github.io/fa/cardtocard/#license). SMS verification is a licensed feature and is not included in the free WordPress.org version.

= Is the receipt publicly accessible? =
No. Receipts are stored outside the public document root and downloaded by authorized WooCommerce managers only. Test private storage before production use.

= Does it work with WooCommerce Checkout Block? =
Yes. Both classic shortcode checkout and Checkout Block are integrated. Test your theme and WooCommerce version before launch.

== Privacy ==

The plugin stores the submitted transfer receipt and sender mobile number with order metadata. Receipt files are kept on the store server in a private directory. Store administrators with WooCommerce management permission can retrieve them. Site owners should disclose this data collection in their privacy notice, define a receipt retention period, and remove unneeded receipts when fulfilling deletion requests. The plugin itself does not automatically erase receipts after an order is deleted.

== Changelog ==

= 2.2.1 =
* Distinct plugin and author home URLs.
* Previous version used the generic CardtoCard name. This release adopts a distinctive plugin name and slug.


= 2.2.0 =
* Updated metadata and nonce validation for WordPress.org review.
* Improved compatibility and input sanitization.


= 2.1.0 =
* Prepare CardtoCard package for WordPress.org submission.
* Add plugin licensing metadata and WordPress.org readme.
* Use WordPress core upload APIs for secure private receipt handling.
* Preserve manual order review and classic/block checkout functionality.
* Use independently authored card appearance without external bank images.
