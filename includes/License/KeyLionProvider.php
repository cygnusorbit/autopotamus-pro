<?php
/**
 * KeyLion provider: registers the bundled KeyLion SDK for Autopotamus Pro and reports the licence state.
 *
 * The link stays off until the store address, the product id and the store's public key are set in
 * includes/keylion-config.php (constants in wp-config.php and the 'autopotamus_pro_keylion_config' filter
 * can override). Nothing is sent to the store before the customer enters a key and presses Activate; after
 * that the SDK checks the key once a day and asks the same store for plugin updates.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro\License;

defined( 'ABSPATH' ) || exit;

final class KeyLionProvider implements Provider {

	/**
	 * Clean a raw config. Returns an empty array when anything needed is missing, so the link stays off.
	 *
	 * @param array<string,mixed> $in Raw values: store_url, product_id, public_key.
	 * @return array{store_url:string,product_id:int,public_key:string}|array{}
	 */
	public static function config_from( array $in ): array {
		$store = isset( $in['store_url'] ) ? trim( (string) $in['store_url'] ) : '';
		$pid   = isset( $in['product_id'] ) ? (int) $in['product_id'] : 0;
		$key   = isset( $in['public_key'] ) ? trim( (string) $in['public_key'] ) : '';
		if ( 0 !== strpos( $store, 'https://' ) && 0 !== strpos( $store, 'http://' ) ) {
			return array();
		}
		if ( $pid < 1 || '' === $key ) {
			return array();
		}
		return array(
			'store_url'  => rtrim( $store, '/' ),
			'product_id' => $pid,
			'public_key' => $key,
		);
	}

	/**
	 * Config from the file, then constants, then the filter.
	 *
	 * @return array{store_url:string,product_id:int,public_key:string}|array{}
	 */
	public static function config(): array {
		$file = AUTOPOTAMUS_PRO_DIR . 'includes/keylion-config.php';
		$raw  = is_readable( $file ) ? include $file : array();
		$raw  = is_array( $raw ) ? $raw : array();
		foreach ( array( 'store_url' => 'AUTOPOTAMUS_PRO_STORE_URL', 'product_id' => 'AUTOPOTAMUS_PRO_PRODUCT_ID', 'public_key' => 'AUTOPOTAMUS_PRO_PUBLIC_KEY' ) as $field => $constant ) {
			if ( defined( $constant ) ) {
				$raw[ $field ] = constant( $constant );
			}
		}
		$raw = apply_filters( 'autopotamus_pro_keylion_config', $raw );
		return self::config_from( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Main plugin file, as the SDK needs it.
	 */
	private static function plugin_file(): string {
		return AUTOPOTAMUS_PRO_DIR . 'autopotamus-pro.php';
	}

	/**
	 * Register the SDK client. Runs before the free-plugin check, so updates still arrive when the free plugin is old.
	 */
	public static function boot(): void {
		$config = self::config();
		if ( array() === $config ) {
			return;
		}
		require_once AUTOPOTAMUS_PRO_DIR . 'includes/keylion-sdk.php';
		if ( ! function_exists( 'keylion_sdk_register' ) ) {
			return;
		}
		keylion_sdk_register(
			$config + array(
				'file'    => self::plugin_file(),
				'version' => AUTOPOTAMUS_PRO_VERSION,
				'name'    => 'Autopotamus Pro',
				'menu'    => '', // The key form lives on Settings > Pro License.
			)
		);
	}

	/**
	 * The SDK client, or null when the link is off.
	 *
	 * @return \KeyLion_SDK_Client|null
	 */
	public static function client() {
		return function_exists( 'keylion_sdk' ) ? keylion_sdk( plugin_basename( self::plugin_file() ) ) : null;
	}

	/**
	 * Name of an SDK admin-post action (activate or deactivate) for this plugin.
	 *
	 * @param string $name activate or deactivate.
	 */
	public static function action_name( string $name ): string {
		return 'keylion_sdk_' . $name . '_' . md5( plugin_basename( self::plugin_file() ) );
	}

	public function id(): string {
		return 'keylion';
	}

	public function name(): string {
		return 'KeyLion';
	}

	public function ready(): bool {
		return null !== self::client();
	}

	public function status(): string {
		$client = self::client();
		if ( ! $client ) {
			return 'not_licensed';
		}
		if ( $client->is_valid() ) {
			return 'active';
		}
		$state  = $client->status();
		$status = isset( $state['status'] ) ? (string) $state['status'] : 'none';
		if ( 'expired' === $status ) {
			return 'expired';
		}
		return 'active' === $status ? 'unknown' : 'not_licensed';
	}
}
