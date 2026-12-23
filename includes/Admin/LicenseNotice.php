<?php
/**
 * Warning notice while no Pro license is active (not licensed or expired). Admins only, on Autopotamus screens and the
 * Plugins screen, dismissible for 7 days per user. It sends nothing to the store.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro\Admin;

use AutopotamusPro\License;

defined( 'ABSPATH' ) || exit;

final class LicenseNotice {

	private const ACTION = 'autopotamus_pro_dismiss_license';
	private const META   = 'autopotamus_pro_license_notice_until';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'dismiss' ) );
	}

	/**
	 * Show the notice.
	 */
	public static function render(): void {
		if ( ! License::ENFORCED || ! current_user_can( 'manage_options' ) || ! License::provider()->ready() ) {
			return;
		}
		$status = License::status();
		if ( 'not_licensed' !== $status && 'expired' !== $status ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		if ( 'plugins' !== $id && false === strpos( $id, 'autopotamus' ) ) {
			return;
		}
		if ( (int) get_user_meta( get_current_user_id(), self::META, true ) > time() ) {
			return;
		}
		$text    = 'expired' === $status
			? __( 'Your Autopotamus Pro licence has expired, so its modules are paused. Renew it, then enter the new key. Your content and settings are not changed.', 'autopotamus-pro' )
			: __( 'Autopotamus Pro is not licensed, so its modules are paused. Enter your licence key to switch them on and get updates.', 'autopotamus-pro' );
		$enter   = \Autopotamus\Core\Admin\Menu::url( 'set_pro' );
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
		echo '<div class="notice notice-warning"><p>' . esc_html( $text ) . ' <a href="' . esc_url( $enter ) . '">' . esc_html__( 'Enter licence key', 'autopotamus-pro' ) . '</a> &middot; <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss for 7 days', 'autopotamus-pro' ) . '</a></p></div>';
	}

	/**
	 * Hide the notice for this user for 7 days.
	 */
	public static function dismiss(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'autopotamus-pro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		update_user_meta( get_current_user_id(), self::META, time() + 7 * DAY_IN_SECONDS );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}
}
