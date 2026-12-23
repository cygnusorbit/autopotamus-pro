<?php
/**
 * KeyLion store link for Autopotamus Pro. Fill in the three values from your KeyLion store, then save.
 * The public key is public by design (it only lets this plugin check that answers came from your store).
 *
 * store_url   Your store address, for example https://example.com
 * product_id  The WooCommerce product (or tier) ID of Autopotamus Pro in that store.
 * public_key  Copy it from KeyLion > Settings in your store.
 *
 * Leave product_id at 0 to keep the license link off. Constants in wp-config.php, if set, take priority
 * (AUTOPOTAMUS_PRO_STORE_URL, AUTOPOTAMUS_PRO_PRODUCT_ID, AUTOPOTAMUS_PRO_PUBLIC_KEY).
 *
 * @package AutopotamusPro
 */

defined( 'ABSPATH' ) || exit;

return array(
	'store_url'  => 'https://1hotdesigns.com',
	'product_id' => 995,
	'public_key' => 'GD8wchrIriI7eMdfHUATWQuSbT9k6a8VAkaZLxBr1Io=',
);
