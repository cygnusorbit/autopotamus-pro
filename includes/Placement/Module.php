<?php
/**
 * Smart Placement Pro module. Raises the one-test limit of the free plugin, can use a clear winner by itself,
 * and keeps a history of positions that won. It never starts a test and never changes anything unless a test
 * already has a clear winner (200 views in each position and a clear difference, the free plugin's own rule).
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro\Placement;

use AutopotamusPro\Registry;

defined( 'ABSPATH' ) || exit;

final class Module {

	public const ID       = 'placement_pro';
	public const OPTION   = 'autopotamus_pro_placement';
	public const HISTORY  = 'autopotamus_pro_placement_history';
	public const HOOK     = 'autopotamus_pro_placement_check';
	public const ACTION   = 'autopotamus_pro_placement';
	public const MAX_KEPT = 50;
	public const MAX_RUN  = 50;

	/**
	 * Add the module definition (the free plugin lists it under Settings, Modules).
	 */
	public static function register(): void {
		Registry::add(
			array(
				'id'   => self::ID,
				'name' => 'Smart Placement Pro',
				'desc' => 'Unlimited placement tests at once, optional automatic use of a clear winner, and a history of winning positions.',
				'i18n' => static fn(): array => array(
					'name' => __( 'Smart Placement Pro', 'autopotamus-pro' ),
					'desc' => __( 'Unlimited placement tests at once, optional automatic use of a clear winner, and a history of winning positions.', 'autopotamus-pro' ),
				),
				'init' => array( self::class, 'init' ),
			)
		);
	}

	/**
	 * Runs only while the module is switched on.
	 */
	public static function init(): void {
		add_filter( 'autopotamus_placement_max_tests', array( self::class, 'max_tests' ) );
		add_action( 'autopotamus_placement_applied', array( self::class, 'record' ), 10, 4 );
		add_action( 'autopotamus_placement_page', array( self::class, 'render' ) );
		add_action( self::HOOK, array( self::class, 'check' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		$next = wp_next_scheduled( self::HOOK );
		if ( self::auto() && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		} elseif ( ! self::auto() && $next ) {
			wp_unschedule_event( $next, self::HOOK );
		}
	}

	/**
	 * Raise the free plugin's limit.
	 *
	 * @param mixed $max Current limit.
	 */
	public static function max_tests( $max ): int {
		return \AutopotamusPro\License::allows() ? self::MAX_RUN : (int) $max;
	}

	/**
	 * Whether a clear winner is used by itself. Off until the owner switches it on.
	 */
	public static function auto(): bool {
		$o = get_option( self::OPTION, array() );
		return is_array( $o ) && ! empty( $o['auto'] );
	}

	/**
	 * Daily check: use the winner of every test that has a clear one.
	 */
	public static function check(): void {
		if ( ! self::auto() || ! \AutopotamusPro\License::allows() ) {
			return;
		}
		$core = '\\Autopotamus\\Core\\Placement';
		foreach ( array_keys( $core::tests() ) as $slot ) {
			$res = $core::result( (string) $slot );
			if ( 'winner' === $res['status'] ) {
				$core::apply( (string) $slot );
			}
		}
	}

	/**
	 * Remember a used winner (runs for manual use and for automatic use).
	 *
	 * @param string $slot   Slot id.
	 * @param array  $res    Test result (a, b, status, winner).
	 * @param array  $test   The test (para_b, started).
	 * @param int    $para_a Position A paragraph.
	 */
	public static function record( $slot, $res, $test, $para_a = 0 ): void {
		$slots = \Autopotamus\Core\Adverts::slots();
		$name  = isset( $slots[ $slot ]['name'] ) ? (string) $slots[ $slot ]['name'] : (string) $slot;
		$hist  = get_option( self::HISTORY, array() );
		$hist  = is_array( $hist ) ? $hist : array();
		array_unshift(
			$hist,
			array(
				'date'   => gmdate( 'Y-m-d' ),
				'slot'   => sanitize_text_field( $name ),
				'para_a' => (int) $para_a,
				'para_b' => (int) ( $test['para_b'] ?? 0 ),
				'winner' => 'b' === ( $res['winner'] ?? '' ) ? 'b' : 'a',
				'va'     => (int) ( $res['a']['views'] ?? 0 ),
				'ca'     => (int) ( $res['a']['clicks'] ?? 0 ),
				'vb'     => (int) ( $res['b']['views'] ?? 0 ),
				'cb'     => (int) ( $res['b']['clicks'] ?? 0 ),
			)
		);
		update_option( self::HISTORY, array_slice( $hist, 0, self::MAX_KEPT ), false );
	}

	/**
	 * Learned positions: for each paragraph number, how often it won and how many tests included it.
	 *
	 * @param array $hist History rows.
	 * @return array<int,array{won:int,tested:int}>
	 */
	public static function learned( array $hist ): array {
		$out = array();
		foreach ( $hist as $row ) {
			foreach ( array( 'a', 'b' ) as $side ) {
				$p = (int) ( $row[ 'para_' . $side ] ?? 0 );
				if ( $p < 1 ) {
					continue;
				}
				$out[ $p ] = $out[ $p ] ?? array( 'won' => 0, 'tested' => 0 );
				++$out[ $p ]['tested'];
				if ( ( $row['winner'] ?? '' ) === $side ) {
					++$out[ $p ]['won'];
				}
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Save the auto-apply switch.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! \Autopotamus\Core\Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus-pro' ), '', array( 'response' => 403 ) );
		}
		$on = isset( $_POST['auto'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['auto'] ) );
		update_option( self::OPTION, array( 'auto' => $on ? 1 : 0 ), false );
		\Autopotamus\Core\Admin\Notices::flash( 'success', __( 'Smart Placement Pro saved.', 'autopotamus-pro' ) );
		wp_safe_redirect( \Autopotamus\Core\Admin\Menu::url( 'rev_placement' ) );
		exit;
	}

	/**
	 * Cards at the end of the Smart Placement screen.
	 */
	public static function render(): void {
		$ui   = '\\Autopotamus\\Core\\Admin\\Ui';
		$hist = get_option( self::HISTORY, array() );
		$hist = is_array( $hist ) ? $hist : array();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		$ui::card_head( __( 'Smart Placement Pro', 'autopotamus-pro' ), self::auto() ? __( 'Automatic', 'autopotamus-pro' ) : __( 'Manual', 'autopotamus-pro' ), self::auto() ? 'ok' : 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p class="ap-muted">' . esc_html__( 'You can run as many tests as you like at the same time, each on its own slot.', 'autopotamus-pro' ) . '</p>';
		$ui::toggle( 'auto', self::auto(), __( 'Use a clear winner by itself', 'autopotamus-pro' ), __( 'Once a day, a test with a clear winner moves its slot to the winning position and ends. Needs the same 200 views per position and clear difference as pressing Use the winner. Off until you switch it on.', 'autopotamus-pro' ) );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'autopotamus-pro' ) . '</button></p></form>';
		echo '<div class="ap-card">';
		$ui::card_head( __( 'Winning positions', 'autopotamus-pro' ), (string) count( $hist ), 'info' );
		if ( ! $hist ) {
			echo '<p class="ap-muted">' . esc_html__( 'Nothing yet. Each time a winner is used it is listed here.', 'autopotamus-pro' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Slot', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Tested', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Winner', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Clicks / views', 'autopotamus-pro' ) . '</th></tr></thead><tbody>';
		foreach ( $hist as $row ) {
			$won = 'b' === $row['winner'] ? (int) $row['para_b'] : (int) $row['para_a'];
			/* translators: 1: paragraph A, 2: paragraph B. */
			$pair = sprintf( __( 'paragraph %1$d or %2$d', 'autopotamus-pro' ), (int) $row['para_a'], (int) $row['para_b'] );
			/* translators: %d: paragraph number. */
			$win = sprintf( __( 'paragraph %d', 'autopotamus-pro' ), $won );
			echo '<tr><td>' . esc_html( (string) $row['date'] ) . '</td><td>' . esc_html( (string) $row['slot'] ) . '</td><td>' . esc_html( $pair ) . '</td><td>' . esc_html( $win ) . '</td><td>' . esc_html( (int) $row['ca'] . ' / ' . (int) $row['va'] . '  vs  ' . (int) $row['cb'] . ' / ' . (int) $row['vb'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<h3>' . esc_html__( 'What the tests have learned', 'autopotamus-pro' ) . '</h3><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Position', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Won', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Tested', 'autopotamus-pro' ) . '</th></tr></thead><tbody>';
		foreach ( self::learned( $hist ) as $para => $n ) {
			/* translators: %d: paragraph number. */
			echo '<tr><td>' . esc_html( sprintf( __( 'After paragraph %d', 'autopotamus-pro' ), $para ) ) . '</td><td>' . esc_html( (string) $n['won'] ) . '</td><td>' . esc_html( (string) $n['tested'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
