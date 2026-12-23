<?php
/**
 * Settings > Pro License: shows the license state. It never asks for or stores a key in this build.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro\Admin;

use AutopotamusPro\License;
use AutopotamusPro\License\KeyLionProvider;
use AutopotamusPro\Registry;
use Autopotamus\Core\Admin\Ui;

defined( 'ABSPATH' ) || exit;

final class LicensePage {

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_filter( 'autopotamus_admin_pages', array( self::class, 'pages' ) );
	}

	/**
	 * Add the screen to the Settings module.
	 *
	 * @param mixed $pages Registered pages.
	 */
	public static function pages( $pages ): array {
		$pages             = is_array( $pages ) ? $pages : array();
		$pages['set_pro'] = array(
			'title' => __( 'Pro License', 'autopotamus-pro' ),
			'note'  => __( 'See whether your Pro licence is active and manage it.', 'autopotamus-pro' ),
			'cb'    => array( self::class, 'render' ),
			'group' => 'settings',
			'order' => 30,
		);
		return $pages;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$provider = License::provider();
		$status   = License::status();
		$labels   = array(
			'not_licensed' => __( 'Not licensed', 'autopotamus-pro' ),
			'active'       => __( 'Active', 'autopotamus-pro' ),
			'expired'      => __( 'Expired', 'autopotamus-pro' ),
			'unknown'      => __( 'Unknown', 'autopotamus-pro' ),
		);
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Pro License', 'autopotamus-pro' ), $labels[ $status ] ?? $labels['unknown'], 'active' === $status ? 'ok' : 'warn' );
		echo '<table class="widefat striped"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'License service', 'autopotamus-pro' ) . '</th><td>' . esc_html( $provider->name() ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Pro version', 'autopotamus-pro' ) . '</th><td>' . esc_html( AUTOPOTAMUS_PRO_VERSION ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Pro modules', 'autopotamus-pro' ) . '</th><td>' . esc_html( (string) count( Registry::ids() ) ) . '</td></tr>';
		echo '</tbody></table>';
		self::notice();
		if ( License::ENFORCED && ! License::allows() ) {
			echo '<p class="ap-muted">' . esc_html__( 'The Pro modules are paused until a licence is active. Your content, settings and saved data are not changed.', 'autopotamus-pro' ) . '</p>';
		}
		if ( $provider->ready() ) {
			self::form( 'active' === $status );
			$note = 'active' === $status
				? __( 'Your key and this site address are checked with the store once a day, and update checks go to the same store. Press Deactivate to stop that and free the activation.', 'autopotamus-pro' )
				: __( 'Nothing is sent to the store until you press Activate. After that your key and this site address are checked with the store once a day, and update checks go to the same store.', 'autopotamus-pro' );
			echo '<p class="ap-muted">' . esc_html( $note ) . '</p>';
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'The licence link is not set up yet, so nothing is sent anywhere.', 'autopotamus-pro' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Result of the last activate or deactivate (display only: the SDK sets these after its own checks).
	 */
	private static function notice(): void {
		if ( empty( $_GET['kl_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			return;
		}
		$type = ! empty( $_GET['kl_ok'] ) ? 'success' : 'error'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$text = sanitize_text_field( rawurldecode( wp_unslash( $_GET['kl_msg'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		echo '<div class="notice notice-' . esc_attr( $type ) . ' inline"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * The key form. It posts to the SDK, which checks the nonce and the capability.
	 *
	 * @param bool $active Whether the key is active now.
	 */
	private static function form( bool $active ): void {
		$name   = KeyLionProvider::action_name( $active ? 'deactivate' : 'activate' );
		$client = KeyLionProvider::client();
		$state  = $client ? $client->status() : array();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $name ) . '" />';
		echo '<input type="hidden" name="kl_return" value="' . esc_url( \Autopotamus\Core\Admin\Menu::url( 'set_pro' ) ) . '" />';
		wp_nonce_field( $name );
		if ( $active ) {
			echo '<p><code>' . esc_html( str_repeat( '•', 12 ) . substr( (string) ( $state['key'] ?? '' ), -4 ) ) . '</code></p>';
			echo '<p><button type="submit" class="button">' . esc_html__( 'Deactivate on this site', 'autopotamus-pro' ) . '</button></p>';
		} else {
			echo '<p><label for="ap-pro-key"><strong>' . esc_html__( 'License key', 'autopotamus-pro' ) . '</strong></label><br />';
			echo '<input type="text" id="ap-pro-key" name="license_key" class="regular-text code" autocomplete="off" required /></p>';
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Activate', 'autopotamus-pro' ) . '</button></p>';
		}
		echo '</form>';
	}
}
