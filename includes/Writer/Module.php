<?php
/**
 * AI Writer Pro module: a bigger Bulk and Schedule queue and batch images for drafts. It never writes, approves or publishes;
 * bulk still only files requests that a person approves, and images are added only to drafts, one at a time.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro\Writer;

use AutopotamusPro\Registry;

defined( 'ABSPATH' ) || exit;

final class Module {

	public const ID        = 'writer_pro';
	public const ACTION    = 'autopotamus_pro_batch_images';
	public const MAX_ITEMS = 500;
	public const MAX_DAILY = 50;
	public const PER_TICK  = 20;
	public const BATCH     = 10;
	public const SECONDS   = 25;

	public static function register(): void {
		Registry::add(
			array(
				'id'   => self::ID,
				'name' => 'AI Writer Pro',
				'desc' => 'A bulk queue of up to 500 keywords (50 a day) and one button that adds images to AI drafts that have none.',
				'i18n' => static fn(): array => array(
					'name' => __( 'AI Writer Pro', 'autopotamus-pro' ),
					'desc' => __( 'A bulk queue of up to 500 keywords (50 a day) and one button that adds images to AI drafts that have none.', 'autopotamus-pro' ),
				),
				'init' => array( self::class, 'init' ),
			)
		);
	}

	public static function init(): void {
		add_filter( 'autopotamus_bulk_max_items', array( self::class, 'max_items' ) );
		add_filter( 'autopotamus_bulk_max_daily', array( self::class, 'max_daily' ) );
		add_filter( 'autopotamus_bulk_per_tick', array( self::class, 'per_tick' ) );
		add_action( 'autopotamus_drafts_view', array( self::class, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Raise a Core limit, never lower it.
	 *
	 * @param mixed $current Core's value.
	 * @param int   $pro     Pro's value.
	 */
	public static function raised( $current, int $pro ): int {
		return \AutopotamusPro\License::allows() ? max( (int) $current, $pro ) : (int) $current;
	}

	/** @param mixed $v Core's value. */
	public static function max_items( $v ): int {
		return self::raised( $v, self::MAX_ITEMS );
	}

	/** @param mixed $v Core's value. */
	public static function max_daily( $v ): int {
		return self::raised( $v, self::MAX_DAILY );
	}

	/** @param mixed $v Core's value. */
	public static function per_tick( $v ): int {
		return self::raised( $v, self::PER_TICK );
	}

	/**
	 * Drafts that could get an image: still a draft and no featured image. Pure over what it is given.
	 *
	 * @param array<int,array{id:int,status:string,has_image:bool}> $posts AI posts.
	 * @return int[]
	 */
	public static function needing_images( array $posts, int $limit ): array {
		$ids = array();
		foreach ( $posts as $p ) {
			if ( 'draft' === $p['status'] && ! $p['has_image'] ) {
				$ids[] = (int) $p['id'];
			}
		}
		return array_slice( $ids, 0, max( 0, $limit ) );
	}

	/**
	 * AI drafts as simple rows.
	 *
	 * @return array<int,array{id:int,status:string,has_image:bool}>
	 */
	private static function rows(): array {
		$rows = array();
		foreach ( \Autopotamus\Core\Drafts::all() as $post ) {
			$rows[] = array(
				'id'        => (int) $post->ID,
				'status'    => (string) $post->post_status,
				'has_image' => (bool) has_post_thumbnail( $post->ID ),
			);
		}
		return $rows;
	}

	public static function render(): void {
		$ui    = '\\Autopotamus\\Core\\Admin\\Ui';
		$ready = \Autopotamus\Core\Images::ready();
		$n     = count( self::needing_images( self::rows(), 1000 ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
		$ui::card_head( __( 'Batch images', 'autopotamus-pro' ), (string) $n, $n > 0 ? 'info' : 'ok' );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		/* translators: %d: how many drafts at most are done in one press. */
		echo '<p class="ap-muted">' . esc_html( sprintf( __( 'Adds an image to AI drafts that have none, up to %d per press, one after another, with the image source chosen in AI Settings. It uses the same steps as the single "Add image" button: every image is logged and can be undone, and the budget and "Pause all AI" apply. Drafts only; nothing is approved or published.', 'autopotamus-pro' ), self::BATCH ) ) . '</p>';
		if ( ! $ready ) {
			echo '<p class="ap-muted">' . esc_html__( 'Choose an image source and save its key in AI Settings first.', 'autopotamus-pro' ) . '</p></form>';
			return;
		}
		echo '<p><button type="submit" class="button button-primary"' . ( 0 === $n ? ' disabled="disabled"' : '' ) . '>' . esc_html__( 'Add images', 'autopotamus-pro' ) . '</button></p></form>';
	}

	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! \Autopotamus\Core\Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus-pro' ), '', array( 'response' => 403 ) );
		}
		$notice = '\\Autopotamus\\Core\\Admin\\Notices';
		$url    = add_query_arg( 'view', 'drafts', \Autopotamus\Core\Admin\Menu::url( 'approvals' ) );
		if ( ! \AutopotamusPro\License::allows() ) {
			$notice::flash( 'error', __( 'This needs an active Pro license.', 'autopotamus-pro' ) );
			wp_safe_redirect( $url );
			exit;
		}
		$ids   = self::needing_images( self::rows(), self::BATCH );
		$done  = 0;
		$stop  = '';
		$start = time();
		foreach ( $ids as $id ) {
			if ( time() - $start > self::SECONDS ) {
				break;
			}
			$reply = \Autopotamus\Core\Abilities::run( 'fetch_image', array( 'post_id' => $id ), 'admin' );
			if ( is_wp_error( $reply ) ) {
				$stop = $reply->get_error_message();
				break;
			}
			++$done;
		}
		/* translators: %d: number of drafts that got an image. */
		$msg = sprintf( _n( 'Added an image to %d draft.', 'Added images to %d drafts.', $done, 'autopotamus-pro' ), $done );
		if ( '' !== $stop ) {
			/* translators: 1: what was done, 2: reason it stopped. */
			$notice::flash( 'error', sprintf( __( '%1$s Stopped: %2$s', 'autopotamus-pro' ), $msg, $stop ) );
		} else {
			$notice::flash( 'success', 0 === $done ? __( 'No draft needed an image.', 'autopotamus-pro' ) : $msg );
		}
		wp_safe_redirect( $url );
		exit;
	}
}
