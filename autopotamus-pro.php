<?php
/**
 * Plugin Name:       Autopotamus Pro
 * Description:       Pro add-on for Autopotamus.
 * Version:           0.0.5
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            1Hotdesigns
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       autopotamus-pro
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AUTOPOTAMUS_PRO_VERSION', '0.0.5' );
define( 'AUTOPOTAMUS_PRO_DIR', plugin_dir_path( __FILE__ ) );
define( 'AUTOPOTAMUS_PRO_MIN_CORE', '0.0.5' );

// Own autoloader for the AutopotamusPro namespace (files live in includes/, one class per file).
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'AutopotamusPro\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$file = AUTOPOTAMUS_PRO_DIR . 'includes/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

// Bundled translations (languages/). Priority 0: modules register at init 5.
add_action(
	'init',
	static function (): void {
		load_plugin_textdomain( 'autopotamus-pro', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	},
	0
);

add_action( 'plugins_loaded', array( '\\AutopotamusPro\\Bootstrap', 'init' ), 20 );

// Skins: the free plugin asks add-ons for skin packs when it first needs the list (JSON only, no code in a pack).
add_action(
	'autopotamus_register_skins',
	static function (): void {
		if ( class_exists( '\\Autopotamus\\Core\\Skins\\Packs' ) ) {
			\Autopotamus\Core\Skins\Packs::register_tree( AUTOPOTAMUS_PRO_DIR . 'skins', 'pro' );
		}
	}
);
