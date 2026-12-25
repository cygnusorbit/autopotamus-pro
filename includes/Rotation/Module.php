<?php
/**
 * Advert rotation Pro module. Adds rules per advert on top of the free plugin's weighted pick: a date window,
 * a daily view cap, and "only on posts with this search intent". It can also keep one advert from showing twice
 * on the same page. Rules depend on the post and the date, never on the visitor, so cached pages stay correct.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro\Rotation;

use AutopotamusPro\Registry;

defined( 'ABSPATH' ) || exit;

final class Module {

	public const ID     = 'rotation_pro';
	public const OPTION = 'autopotamus_pro_rotation';
	public const ACTION = 'autopotamus_pro_rotation';
	public const CAP    = 'autopotamus_pro_rotation_views';

	/** @var array<int,bool> Adverts already shown on this page. */
	private static $shown = array();

	public static function register(): void {
		Registry::add(
			array(
				'id'   => self::ID,
				'name' => 'Advert Rotation Pro',
				'desc' => 'Rules per advert: dates, a daily view cap and search intent. Optional: never repeat an advert on one page.',
				'i18n' => static fn(): array => array(
					'name' => __( 'Advert Rotation Pro', 'autopotamus-pro' ),
					'desc' => __( 'Rules per advert: dates, a daily view cap and search intent. Optional: never repeat an advert on one page.', 'autopotamus-pro' ),
				),
				'init' => array( self::class, 'init' ),
			)
		);
	}

	public static function init(): void {
		add_filter( 'autopotamus_advert_weights', array( self::class, 'weights' ), 10, 4 );
		add_action( 'autopotamus_advert_shown', array( self::class, 'shown' ), 10, 1 );
		add_action( 'autopotamus_adverts_page', array( self::class, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Saved settings.
	 *
	 * @return array{spread:bool,rules:array<int,array{from:string,to:string,cap:int,intent:string}>}
	 */
	public static function config(): array {
		$o     = get_option( self::OPTION, array() );
		$o     = is_array( $o ) ? $o : array();
		$rules = array();
		foreach ( isset( $o['rules'] ) && is_array( $o['rules'] ) ? $o['rules'] : array() as $id => $r ) {
			if ( is_array( $r ) ) {
				$rules[ (int) $id ] = self::clean_rule( $r );
			}
		}
		return array( 'spread' => ! empty( $o['spread'] ), 'rules' => $rules );
	}

	/**
	 * A valid rule from raw values.
	 *
	 * @param array<mixed> $r Raw rule.
	 * @return array{from:string,to:string,cap:int,intent:string}
	 */
	public static function clean_rule( array $r ): array {
		$date   = static function ( $v ): string {
			$v = is_scalar( $v ) ? trim( (string) $v ) : '';
			return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) && false !== strtotime( $v . ' 00:00:00 UTC' ) ? $v : '';
		};
		$raw_i = $r['intent'] ?? '';
		$raw_c = $r['cap'] ?? 0;
		$intent = is_scalar( $raw_i ) ? sanitize_key( (string) $raw_i ) : '';
		$known  = array_keys( \Autopotamus\Core\Keywords::intents() );
		return array(
			'from'   => $date( $r['from'] ?? '' ),
			'to'     => $date( $r['to'] ?? '' ),
			'cap'    => max( 0, min( 1000000, (int) ( is_scalar( $raw_c ) ? $raw_c : 0 ) ) ),
			'intent' => in_array( $intent, $known, true ) ? $intent : '',
		);
	}

	/**
	 * Whether a rule allows an advert. Pure: the caller gives today's date, the post's intent and the views so far today.
	 *
	 * @param array{from:string,to:string,cap:int,intent:string} $rule  Rule.
	 * @param string                                              $today Y-m-d (UTC).
	 * @param string                                              $intent The post's search intent, or an empty string when unknown.
	 * @param int                                                 $views Views of this advert today.
	 */
	public static function allows( array $rule, string $today, string $intent, int $views ): bool {
		if ( '' !== $rule['from'] && $today < $rule['from'] ) {
			return false;
		}
		if ( '' !== $rule['to'] && $today > $rule['to'] ) {
			return false;
		}
		if ( $rule['cap'] > 0 && $views >= $rule['cap'] ) {
			return false;
		}
		if ( '' !== $rule['intent'] && '' !== $intent && $rule['intent'] !== $intent ) {
			return false;
		}
		return true;
	}

	/**
	 * The filter. Never removes every advert by a mistake: a slot may end up empty only because every rule said no.
	 *
	 * @param mixed             $weights Advert id => weight.
	 * @param array<int,mixed>  $offers  Offers by id.
	 * @param string            $slot    Slot id.
	 * @param int               $post_id Post id.
	 * @return mixed
	 */
	public static function weights( $weights, $offers = array(), $slot = '', $post_id = 0 ) {
		if ( ! is_array( $weights ) || ! \AutopotamusPro\License::allows() ) {
			return $weights;
		}
		$cfg    = self::config();
		$today  = gmdate( 'Y-m-d' );
		$intent = self::post_intent( (int) $post_id );
		$views  = $cfg['rules'] ? self::views_today() : array();
		foreach ( $weights as $offer_id => $weight ) {
			$offer_id = (int) $offer_id;
			if ( isset( $cfg['rules'][ $offer_id ] ) && ! self::allows( $cfg['rules'][ $offer_id ], $today, $intent, (int) ( $views[ $offer_id ] ?? 0 ) ) ) {
				$weights[ $offer_id ] = 0;
			}
		}
		if ( $cfg['spread'] ) {
			$left = array_diff_key( array_filter( $weights ), self::$shown );
			if ( $left ) {
				foreach ( array_keys( self::$shown ) as $id ) {
					unset( $weights[ $id ] );
				}
			}
		}
		return $weights;
	}

	public static function shown( $offer_id ): void {
		self::$shown[ (int) $offer_id ] = true;
	}

	/**
	 * The search intent of the keyword a post was written for, or an empty string.
	 */
	public static function post_intent( int $post_id ): string {
		$kw_id = $post_id > 0 ? (int) get_post_meta( $post_id, \Autopotamus\Core\Writer::META_KW_ID, true ) : 0;
		$row   = $kw_id > 0 ? \Autopotamus\Core\Keywords::get( $kw_id ) : null;
		return $row ? (string) $row['intent'] : '';
	}

	/**
	 * Views today per advert, kept for ten minutes so a busy site does not read the table on every page.
	 *
	 * @return array<int,int>
	 */
	private static function views_today(): array {
		$key = self::CAP . '_' . gmdate( 'Ymd' );
		$c   = get_transient( $key );
		if ( is_array( $c ) ) {
			return $c;
		}
		$c = \Autopotamus\Core\AdvertStats::views_today();
		set_transient( $key, $c, 10 * MINUTE_IN_SECONDS );
		return $c;
	}

	public static function render(): void {
		$ui  = '\\Autopotamus\\Core\\Admin\\Ui';
		$cfg = self::config();
		$on  = \Autopotamus\Core\AdvertStats::enabled();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		$ui::card_head( __( 'Advert Rotation Pro', 'autopotamus-pro' ), $cfg['rules'] ? (string) count( $cfg['rules'] ) : __( 'No rules', 'autopotamus-pro' ), $cfg['rules'] ? 'ok' : 'info' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p class="ap-muted">' . esc_html__( 'Leave a field empty for no rule. Rules apply on top of the weights you set in Groups. They depend on the post and the date, so cached pages stay correct.', 'autopotamus-pro' ) . '</p>';
		if ( ! $on ) {
			echo '<p class="ap-muted">' . esc_html__( 'The daily view cap needs counting. Switch on "Count views and clicks on adverts" in Revenue Settings.', 'autopotamus-pro' ) . '</p>';
		}
		$ui::toggle( 'spread', $cfg['spread'], __( 'Do not repeat an advert on the same page', 'autopotamus-pro' ), __( 'When a page has several slots, each shows a different advert while others are available.', 'autopotamus-pro' ) );
		$offers = \Autopotamus\Core\Offers::page( 'active', 1, 100 );
		if ( ! $offers ) {
			echo '<p class="ap-muted">' . esc_html__( 'Add an offer first in Revenue Manager, Offers.', 'autopotamus-pro' ) . '</p></form>';
			return;
		}
		$intents = \Autopotamus\Core\Keywords::intents();
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Advert', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'From', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Until', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Views per day', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Search intent', 'autopotamus-pro' ) . '</th></tr></thead><tbody>';
		foreach ( $offers as $offer ) {
			$id = (int) $offer['id'];
			$r  = $cfg['rules'][ $id ] ?? array( 'from' => '', 'to' => '', 'cap' => 0, 'intent' => '' );
			$n  = 'rule[' . $id . ']';
			echo '<tr><td>' . esc_html( (string) $offer['name'] ) . '</td>';
			echo '<td><input type="date" name="' . esc_attr( $n ) . '[from]" value="' . esc_attr( $r['from'] ) . '" aria-label="' . esc_attr__( 'From', 'autopotamus-pro' ) . '" /></td>';
			echo '<td><input type="date" name="' . esc_attr( $n ) . '[to]" value="' . esc_attr( $r['to'] ) . '" aria-label="' . esc_attr__( 'Until', 'autopotamus-pro' ) . '" /></td>';
			echo '<td><input type="number" min="0" max="1000000" class="small-text" name="' . esc_attr( $n ) . '[cap]" value="' . esc_attr( $r['cap'] > 0 ? (string) $r['cap'] : '' ) . '" aria-label="' . esc_attr__( 'Views per day', 'autopotamus-pro' ) . '" /></td>';
			echo '<td><select name="' . esc_attr( $n ) . '[intent]" aria-label="' . esc_attr__( 'Search intent', 'autopotamus-pro' ) . '"><option value="">' . esc_html__( 'Any', 'autopotamus-pro' ) . '</option>';
			foreach ( $intents as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $r['intent'], $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table><p class="ap-muted">' . esc_html__( 'Search intent: the advert shows only on posts written for that intent. Posts with no known intent still show it.', 'autopotamus-pro' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save rules', 'autopotamus-pro' ) . '</button></p></form>';
	}

	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! \Autopotamus\Core\Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus-pro' ), '', array( 'response' => 403 ) );
		}
		$raw   = isset( $_POST['rule'] ) && is_array( $_POST['rule'] ) ? map_deep( wp_unslash( $_POST['rule'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above, every value cleaned by clean_rule().
		$rules = array();
		foreach ( $raw as $id => $r ) {
			$id = (int) $id;
			if ( $id < 1 || ! is_array( $r ) || ! \Autopotamus\Core\Offers::get( $id ) ) {
				continue;
			}
			$rule = self::clean_rule( $r );
			if ( '' !== $rule['from'] || '' !== $rule['to'] || $rule['cap'] > 0 || '' !== $rule['intent'] ) {
				$rules[ $id ] = $rule;
			}
		}
		update_option( self::OPTION, array( 'spread' => ! empty( $_POST['spread'] ), 'rules' => $rules ), false ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		\Autopotamus\Core\Admin\Notices::flash( 'success', __( 'Rotation rules saved.', 'autopotamus-pro' ) );
		wp_safe_redirect( add_query_arg( 'view', 'slots', \Autopotamus\Core\Admin\Menu::url( 'rev_adverts' ) ) );
		exit;
	}
}
