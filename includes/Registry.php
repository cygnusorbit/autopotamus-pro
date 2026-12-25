<?php
/**
 * Where Pro modules plug in. Each entry is a module definition for the free plugin's Modules registry
 * (id, name, api, min_core, init). Modules are off until the owner switches them on in Settings, Modules.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro;

defined( 'ABSPATH' ) || exit;

final class Registry {

	/** @var array<string,array> */
	private static array $modules = array();

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'autopotamus_register_modules', array( self::class, 'register_all' ) );
	}

	/**
	 * Add a Pro module definition (called by Pro files before 'autopotamus_register_modules' fires).
	 *
	 * @param array $def Module definition.
	 */
	public static function add( array $def ): void {
		if ( isset( $def['id'] ) && is_string( $def['id'] ) ) {
			$def += array(
				'api'      => 1,
				'min_core' => AUTOPOTAMUS_PRO_MIN_CORE,
			);
			self::$modules[ $def['id'] ] = $def;
		}
	}

	/**
	 * Hand every Pro module to the free plugin. Refused ones show a notice there; the others keep working.
	 */
	public static function register_all(): void {
		foreach ( self::$modules as $def ) {
			// Translated here (init), not in add() (plugins_loaded), which is too early.
			if ( isset( $def['i18n'] ) && is_callable( $def['i18n'] ) ) {
				$def = array_merge( $def, (array) call_user_func( $def['i18n'] ) );
			}
			\Autopotamus\Core\Modules::register( $def );
		}
	}

	/**
	 * Ids of the Pro modules added so far.
	 *
	 * @return string[]
	 */
	public static function ids(): array {
		return array_keys( self::$modules );
	}
}
