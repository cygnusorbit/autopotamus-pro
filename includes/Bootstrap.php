<?php
/**
 * Pro bootstrap: checks that the free plugin is active and new enough, then lets the Pro modules register.
 * Nothing runs when the check fails; an admin notice says why.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro;

defined( 'ABSPATH' ) || exit;

final class Bootstrap {

	/**
	 * Why Pro cannot run, or null when it can.
	 */
	public static function problem(): ?string {
		if ( ! defined( 'AUTOPOTAMUS_VERSION' ) || ! class_exists( '\\Autopotamus\\Core\\Modules' ) ) {
			return 'Autopotamus Pro needs the free Autopotamus plugin to be installed and active.';
		}
		if ( version_compare( AUTOPOTAMUS_VERSION, AUTOPOTAMUS_PRO_MIN_CORE, '<' ) ) {
			return 'Autopotamus Pro needs Autopotamus ' . AUTOPOTAMUS_PRO_MIN_CORE . ' or newer (this site has ' . AUTOPOTAMUS_VERSION . ').';
		}
		if ( defined( 'AUTOPOTAMUS_API_VERSION' ) && 1 !== (int) AUTOPOTAMUS_API_VERSION ) {
			return 'Autopotamus Pro was built for extension API 1, the free plugin has ' . (int) AUTOPOTAMUS_API_VERSION . '.';
		}
		return null;
	}

	/**
	 * Hook registration (runs on plugins_loaded, after the free plugin booted).
	 */
	public static function init(): void {
		License\KeyLionProvider::boot();
		$problem = self::problem();
		if ( null !== $problem ) {
			add_action(
				'admin_notices',
				static function () use ( $problem ): void {
					if ( current_user_can( 'manage_options' ) ) {
						echo '<div class="notice notice-warning"><p>' . esc_html( $problem ) . '</p></div>';
					}
				}
			);
			return;
		}
		if ( is_admin() ) {
			Admin\LicenseNotice::init();
			Admin\LicensePage::init();
		}
		// Pro modules register on 'autopotamus_register_modules' (see Registry).
		Placement\Module::register();
		Webhooks\Module::register();
		Rotation\Module::register();
		Autopilot\Module::register();
		Writer\Module::register();
		Registry::init();
	}
}
