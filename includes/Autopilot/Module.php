<?php
/**
 * Autopilot Pro module: holiday mode and a review schedule. It only holds runs that the free plugin would make;
 * it never starts anything, never writes, approves or publishes.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro\Autopilot;

use AutopotamusPro\Registry;

defined( 'ABSPATH' ) || exit;

final class Module {

	public const ID     = 'autopilot_pro';
	public const OPTION = 'autopotamus_pro_autopilot';
	public const ACTION = 'autopotamus_pro_autopilot';

	public static function register(): void {
		Registry::add(
			array(
				'id'   => self::ID,
				'name' => 'Autopilot Pro',
				'desc' => 'Holiday mode (hold Autopilot and the weekly email between two dates) and a review schedule (every week, every second week, or the first week of the month).',
				'i18n' => static fn(): array => array(
					'name' => __( 'Autopilot Pro', 'autopotamus-pro' ),
					'desc' => __( 'Holiday mode (hold Autopilot and the weekly email between two dates) and a review schedule (every week, every second week, or the first week of the month).', 'autopotamus-pro' ),
				),
				'init' => array( self::class, 'init' ),
			)
		);
	}

	public static function init(): void {
		add_filter( 'autopotamus_autopilot_hold', array( self::class, 'autopilot_hold' ), 10, 3 );
		add_filter( 'autopotamus_weekly_email_hold', array( self::class, 'email_hold' ), 10, 2 );
		add_action( 'autopotamus_autopilot_page', array( self::class, 'render' ) );
		add_action( 'autopotamus_autopilot_drafted', array( self::class, 'drafted' ), 10, 1 );
		add_filter( 'autopotamus_autopilot_direct', array( self::class, 'direct' ), 10, 1 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Saved settings.
	 *
	 * @return array{holiday:bool,from:string,to:string,pause_autopilot:bool,hold_email:bool,every:int,hands_off:bool,min_score:int}
	 */
	public static function config(): array {
		$o = get_option( self::OPTION, array() );
		return self::clean( is_array( $o ) ? $o : array() );
	}

	/**
	 * Valid settings from raw values.
	 *
	 * @param array<mixed> $o Raw values.
	 * @return array{holiday:bool,from:string,to:string,pause_autopilot:bool,hold_email:bool,every:int,hands_off:bool,min_score:int}
	 */
	public static function clean( array $o ): array {
		$date  = static function ( $v ): string {
			$v = is_scalar( $v ) ? trim( (string) $v ) : '';
			return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) && false !== strtotime( $v . ' 00:00:00 UTC' ) ? $v : '';
		};
		$min   = isset( $o['min_score'] ) && is_scalar( $o['min_score'] ) ? (int) $o['min_score'] : 80;
		$every = isset( $o['every'] ) && is_scalar( $o['every'] ) ? (int) $o['every'] : 1;
		return array(
			'holiday'         => ! empty( $o['holiday'] ),
			'from'            => $date( $o['from'] ?? '' ),
			'to'              => $date( $o['to'] ?? '' ),
			'pause_autopilot' => ! array_key_exists( 'pause_autopilot', $o ) || ! empty( $o['pause_autopilot'] ),
			'hold_email'      => ! empty( $o['hold_email'] ),
			'every'           => in_array( $every, array( 1, 2, 4 ), true ) ? $every : 1,
			'hands_off'       => ! empty( $o['hands_off'] ),
			'min_score'       => max( 50, min( 100, $min ) ),
		);
	}

	/**
	 * Is holiday mode in force on this day? Both dates are included. An empty end date means until switched off.
	 *
	 * @param array{holiday:bool,from:string,to:string} $cfg   Settings.
	 * @param string                                    $today Y-m-d in the site time zone.
	 */
	public static function holiday_active( array $cfg, string $today ): bool {
		if ( ! $cfg['holiday'] ) {
			return false;
		}
		if ( '' !== $cfg['from'] && $today < $cfg['from'] ) {
			return false;
		}
		return '' === $cfg['to'] || $today <= $cfg['to'];
	}

	/**
	 * Does the review schedule skip this week? 1: never. 2: odd ISO weeks are skipped. 4: only the first week of a month sends (day 1 to 7).
	 *
	 * @param int $every    1, 2 or 4.
	 * @param int $iso_week ISO week number 1 to 53.
	 * @param int $day      Day of the month.
	 */
	public static function schedule_skips( int $every, int $iso_week, int $day ): bool {
		if ( 2 === $every ) {
			return 1 === $iso_week % 2;
		}
		if ( 4 === $every ) {
			return $day > 7;
		}
		return false;
	}

	/**
	 * Filter for Autopilot. A person pressing "Run once now" is never held.
	 *
	 * @param mixed $hold   Reason so far.
	 * @param mixed $now    Unix time.
	 * @param mixed $manual Pressed by a person.
	 * @return mixed
	 */
	public static function autopilot_hold( $hold, $now = 0, $manual = false ) {
		if ( $manual || ! \AutopotamusPro\License::allows() ) {
			return $hold;
		}
		$cfg = self::config();
		if ( $cfg['pause_autopilot'] && self::holiday_active( $cfg, wp_date( 'Y-m-d', (int) $now ) ) ) {
			return __( 'Skipped: holiday mode is on.', 'autopotamus-pro' );
		}
		return $hold;
	}

	/**
	 * Filter for the Weekly Review email.
	 *
	 * @param mixed $hold Reason so far.
	 * @param mixed $now  Unix time.
	 * @return mixed
	 */
	public static function email_hold( $hold, $now = 0 ) {
		if ( ! \AutopotamusPro\License::allows() ) {
			return $hold;
		}
		$cfg = self::config();
		if ( $cfg['hold_email'] && self::holiday_active( $cfg, wp_date( 'Y-m-d', (int) $now ) ) ) {
			return __( 'Skipped: holiday mode is on.', 'autopotamus-pro' );
		}
		if ( self::schedule_skips( $cfg['every'], (int) wp_date( 'W', (int) $now ), (int) wp_date( 'j', (int) $now ) ) ) {
			return __( 'Skipped: the review schedule sends only every second week or in the first week of the month.', 'autopotamus-pro' );
		}
		return $hold;
	}

	/**
	 * Whether a draft with this score is approved by Hands-off.
	 *
	 * @param array{hands_off:bool,min_score:int} $cfg   Settings.
	 * @param int                                 $score Content Score 0 to 100.
	 */
	public static function hands_off_approves( array $cfg, int $score ): bool {
		return $cfg['hands_off'] && $score >= $cfg['min_score'];
	}

	/** @var bool True only while this module approves one draft. */
	private static $approving = false;

	/**
	 * Lets the free plugin's Autopilot skip the Approval Queue for this one approval.
	 *
	 * @param mixed $direct Answer so far.
	 * @return mixed
	 */
	public static function direct( $direct ) {
		return self::$approving ? true : $direct;
	}

	/**
	 * A draft was just written by Autopilot's own run. Approve it when it is good enough. It stays a draft.
	 *
	 * @param mixed $post_id Post id.
	 */
	public static function drafted( $post_id ): void {
		$post = (int) $post_id > 0 && \AutopotamusPro\License::allows() ? get_post( (int) $post_id ) : null;
		$cfg  = self::config();
		if ( ! $post || ! $cfg['hands_off'] ) {
			return;
		}
		$score = \Autopotamus\Core\ContentScore::for_post( $post );
		if ( empty( $score['rated'] ) || ! self::hands_off_approves( $cfg, (int) $score['score'] ) ) {
			return;
		}
		self::$approving = true;
		try {
			\Autopotamus\Core\Abilities::run( 'approve_draft', array( 'post_id' => $post->ID ), 'cron' );
		} finally {
			self::$approving = false;
		}
	}

	public static function render(): void {
		$ui  = '\\Autopotamus\\Core\\Admin\\Ui';
		$cfg = self::config();
		$on  = self::holiday_active( $cfg, wp_date( 'Y-m-d' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		$ui::card_head( __( 'Autopilot Pro', 'autopotamus-pro' ), $on ? __( 'Holiday mode on', 'autopotamus-pro' ) : __( 'Working', 'autopotamus-pro' ), $on ? 'warn' : 'ok' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		$ui::toggle( 'holiday', $cfg['holiday'], __( 'Holiday mode', 'autopotamus-pro' ), __( 'Holds Autopilot between the two dates. Nothing is lost: it carries on by itself after the end date. Off by default.', 'autopotamus-pro' ) );
		echo '<p><label for="ap-hol-from">' . esc_html__( 'From', 'autopotamus-pro' ) . '</label> <input type="date" id="ap-hol-from" name="from" value="' . esc_attr( $cfg['from'] ) . '" /> ';
		echo '<label for="ap-hol-to">' . esc_html__( 'Until (included)', 'autopotamus-pro' ) . '</label> <input type="date" id="ap-hol-to" name="to" value="' . esc_attr( $cfg['to'] ) . '" /></p>';
		$ui::toggle( 'pause_autopilot', $cfg['pause_autopilot'], __( 'Hold Autopilot', 'autopotamus-pro' ), __( 'The daily run is skipped while holiday mode is on. "Run once now" still works.', 'autopotamus-pro' ) );
		$ui::toggle( 'hold_email', $cfg['hold_email'], __( 'Hold the Weekly Review email', 'autopotamus-pro' ), __( 'No email is sent while holiday mode is on.', 'autopotamus-pro' ) );
		$ui::toggle( 'hands_off', $cfg['hands_off'], __( 'Hands-off: approve good drafts', 'autopotamus-pro' ), __( 'Off by default. Needs "Balanced" on. A draft that Autopilot just wrote is marked approved when its Content Score reaches the minimum below. Approving does not publish. A draft is published only by you, or by Autopilot if you switched on publishing there. Review drafts anyway; unattended AI content can fall under Google\'s spam policy on scaled content.', 'autopotamus-pro' ) );
		echo '<p><label for="ap-min">' . esc_html__( 'Minimum Content Score to approve', 'autopotamus-pro' ) . '</label><br /><input type="number" min="50" max="100" class="small-text" id="ap-min" name="min_score" value="' . esc_attr( (string) $cfg['min_score'] ) . '" /></p>';
		echo '<p><label for="ap-every">' . esc_html__( 'Weekly Review email schedule', 'autopotamus-pro' ) . '</label><br /><select id="ap-every" name="every">';
		foreach ( array( 1 => __( 'Every week', 'autopotamus-pro' ), 2 => __( 'Every second week', 'autopotamus-pro' ), 4 => __( 'First week of the month', 'autopotamus-pro' ) ) as $v => $label ) {
			echo '<option value="' . esc_attr( (string) $v ) . '"' . selected( $cfg['every'], $v, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><p class="ap-muted">' . esc_html__( 'The day and hour are set in the Weekly Review email card. This only decides which weeks send. Dates use the site time zone.', 'autopotamus-pro' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'autopotamus-pro' ) . '</button></p></form>';
	}

	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! \Autopotamus\Core\Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus-pro' ), '', array( 'response' => 403 ) );
		}
		$p = map_deep( wp_unslash( $_POST ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above, every value cleaned by clean().
		update_option( self::OPTION, self::clean( is_array( $p ) ? $p : array() ), false );
		\Autopotamus\Core\Admin\Notices::flash( 'success', __( 'Autopilot Pro settings saved.', 'autopotamus-pro' ) );
		wp_safe_redirect( \Autopotamus\Core\Admin\Menu::url( 'autopilot' ) );
		exit;
	}
}
