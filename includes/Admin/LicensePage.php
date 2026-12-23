<?php
/**
 * Settings > Pro License: shows the license state. It never asks for or stores a key in this build.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro\Admin;

use AutopotamusPro\License;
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
		if ( ! License::ENFORCED ) {
			echo '<p class="ap-muted">' . esc_html__( 'This is a pre-release build. No license service is connected yet, so nothing is locked and nothing is sent anywhere.', 'autopotamus-pro' ) . '</p>';
		}
		echo '</div>';
	}
}
