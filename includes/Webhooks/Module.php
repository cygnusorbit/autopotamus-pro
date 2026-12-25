<?php
/**
 * Webhooks Pro module: endpoints (address, secret, events), the events themselves, and the cards on Settings, API and Webhooks.
 * Nothing is sent until the module is on and the owner has added an address.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro\Webhooks;

use AutopotamusPro\Registry;

defined( 'ABSPATH' ) || exit;

final class Module {

	public const ID          = 'webhooks_pro';
	public const OPTION      = 'autopotamus_pro_webhooks';
	public const ONCE        = 'autopotamus_pro_webhook_once';
	public const ACTION      = 'autopotamus_pro_webhooks';
	public const MAX_POINTS  = 10;

	/**
	 * Events an endpoint can listen to: id => label.
	 *
	 * @return array<string,string>
	 */
	public static function events(): array {
		return array(
			'lead_added'       => __( 'A lead is added', 'autopotamus-pro' ),
			'placement_winner' => __( 'A placement winner is used', 'autopotamus-pro' ),
		);
	}

	/**
	 * Add the module definition.
	 */
	public static function register(): void {
		Registry::add(
			array(
				'id'   => self::ID,
				'name' => 'Webhooks Pro',
				'desc' => 'Send signed webhooks to addresses you add when a lead is added or a placement winner is used.',
				'i18n' => static fn(): array => array(
					'name' => __( 'Webhooks Pro', 'autopotamus-pro' ),
					'desc' => __( 'Send signed webhooks to addresses you add when a lead is added or a placement winner is used.', 'autopotamus-pro' ),
				),
				'init' => array( self::class, 'init' ),
			)
		);
	}

	/**
	 * Runs only while the module is switched on.
	 */
	public static function init(): void {
		add_action( 'autopotamus_lead_added', array( self::class, 'on_lead' ) );
		add_action( 'autopotamus_placement_applied', array( self::class, 'on_winner' ), 10, 4 );
		add_action( Sender::HOOK, array( Sender::class, 'deliver' ) );
		add_action( 'autopotamus_api_page', array( self::class, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Saved endpoints, checked: id, name, https address, events.
	 *
	 * @return array<string,array{id:string,name:string,url:string,events:string[]}>
	 */
	public static function endpoints(): array {
		$raw = get_option( self::OPTION, array() );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $e ) {
			if ( ! is_array( $e ) || ! isset( $e['id'], $e['url'] ) || 1 !== preg_match( '/^[a-f0-9]{8}$/', (string) $e['id'] ) || 0 !== strpos( (string) $e['url'], 'https://' ) ) {
				continue;
			}
			$events = array_values( array_intersect( array_keys( self::events() ), is_array( $e['events'] ?? null ) ? $e['events'] : array() ) );
			$out[ (string) $e['id'] ] = array(
				'id'     => (string) $e['id'],
				'name'   => sanitize_text_field( (string) ( $e['name'] ?? '' ) ),
				'url'    => (string) $e['url'],
				'events' => $events,
			);
		}
		return $out;
	}

	/**
	 * One endpoint, or null.
	 *
	 * @param string $id Endpoint id.
	 */
	public static function endpoint( string $id ): ?array {
		return self::endpoints()[ $id ] ?? null;
	}

	/**
	 * Send an event to every endpoint that listens to it.
	 *
	 * @param string $event Event name.
	 * @param array  $data  Event details.
	 */
	public static function fire( string $event, array $data ): void {
		if ( ! \AutopotamusPro\License::allows() ) {
			return;
		}
		foreach ( self::endpoints() as $e ) {
			if ( in_array( $event, $e['events'], true ) ) {
				Sender::queue( $e['id'], $event, $data );
			}
		}
	}

	/**
	 * A lead was added. Email and name go only when the person gave consent.
	 *
	 * @param mixed $lead_id Lead id.
	 */
	public static function on_lead( $lead_id ): void {
		$lead = \Autopotamus\Core\Leads::get( (int) $lead_id );
		if ( ! $lead ) {
			return;
		}
		$data = array(
			'lead_id'      => (int) $lead['id'],
			'post_id'      => (int) $lead['post_id'],
			'keyword'      => (string) $lead['keyword'],
			'utm_source'   => (string) $lead['utm_source'],
			'utm_medium'   => (string) $lead['utm_medium'],
			'utm_campaign' => (string) $lead['utm_campaign'],
			'device'       => (string) $lead['device'],
			'consent'      => ! empty( $lead['consent_at'] ),
		);
		if ( ! empty( $lead['consent_at'] ) ) {
			$data['email']        = (string) $lead['email'];
			$data['name']         = (string) $lead['name'];
			$data['consent_text'] = (string) $lead['consent_text'];
			$data['consent_at']   = (string) $lead['consent_at'];
		}
		self::fire( 'lead_added', $data );
	}

	/**
	 * A placement winner was used.
	 *
	 * @param string $slot   Slot id.
	 * @param array  $res    Result.
	 * @param array  $test   Test.
	 * @param int    $para_a Position A.
	 */
	public static function on_winner( $slot, $res, $test, $para_a = 0 ): void {
		self::fire(
			'placement_winner',
			array(
				'slot'     => (string) $slot,
				'winner'   => 'b' === ( $res['winner'] ?? '' ) ? 'b' : 'a',
				'para_a'   => (int) $para_a,
				'para_b'   => (int) ( $test['para_b'] ?? 0 ),
				'views_a'  => (int) ( $res['a']['views'] ?? 0 ),
				'clicks_a' => (int) ( $res['a']['clicks'] ?? 0 ),
				'views_b'  => (int) ( $res['b']['views'] ?? 0 ),
				'clicks_b' => (int) ( $res['b']['clicks'] ?? 0 ),
			)
		);
	}

	/**
	 * Add, delete or test an endpoint, then come back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! \Autopotamus\Core\Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus-pro' ), '', array( 'response' => 403 ) );
		}
		$notice = '\\Autopotamus\\Core\\Admin\\Notices';
		$op     = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$id     = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$list   = get_option( self::OPTION, array() );
		$list   = is_array( $list ) ? $list : array();
		if ( 'add' === $op ) {
			self::add( $list, $notice );
		} elseif ( 'delete' === $op && isset( $list[ $id ] ) ) {
			unset( $list[ $id ] );
			update_option( self::OPTION, $list, false );
			\Autopotamus\Core\Secrets::delete( 'webhook_' . $id );
			$notice::flash( 'success', __( 'Address removed.', 'autopotamus-pro' ) );
		} elseif ( 'test' === $op && self::endpoint( $id ) ) {
			$log_id = Sender::queue( $id, 'test', array( 'message' => 'Test from Autopotamus Pro. No personal data.' ), true );
			$row    = Sender::log()[ $log_id ] ?? array();
			if ( 'ok' === ( $row['status'] ?? '' ) ) {
				$notice::flash( 'success', __( 'Test delivered.', 'autopotamus-pro' ) );
			} else {
				$notice::flash( 'error', __( 'The test did not arrive; it will be tried again. See the delivery log.', 'autopotamus-pro' ) );
			}
		}
		wp_safe_redirect( \Autopotamus\Core\Admin\Menu::url( 'set_api' ) );
		exit;
	}

	/**
	 * Add an endpoint from the form.
	 *
	 * @param array  $list   Saved endpoints.
	 * @param string $notice Notices class.
	 */
	private static function add( array $list, string $notice ): void {
		$url  = isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ), array( 'https' ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce was checked in handle().
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce was checked in handle().
		$ev   = isset( $_POST['ev'] ) && is_array( $_POST['ev'] ) ? wp_unslash( $_POST['ev'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the value 1 of known events is read below.
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			$notice::flash( 'error', __( 'Use a full https:// address that points to a public website.', 'autopotamus-pro' ) );
			return;
		}
		if ( count( $list ) >= self::MAX_POINTS ) {
			$notice::flash( 'error', __( 'You can add up to 10 addresses.', 'autopotamus-pro' ) );
			return;
		}
		$events = array();
		foreach ( array_keys( self::events() ) as $e ) {
			if ( isset( $ev[ $e ] ) && '1' === (string) $ev[ $e ] ) {
				$events[] = $e;
			}
		}
		$id     = substr( md5( wp_generate_password( 24, true, true ) ), 0, 8 );
		$secret = 'whsec_' . wp_generate_password( 40, false, false );
		$enc    = \Autopotamus\Core\Crypto::encrypt( $secret );
		if ( null === $enc || ! \Autopotamus\Core\Secrets::set( 'webhook_' . $id, $secret ) ) {
			$notice::flash( 'error', __( 'The secret could not be kept because this site cannot encrypt it. Check the Status screen.', 'autopotamus-pro' ) );
			return;
		}
		$list[ $id ] = array(
			'id'     => $id,
			'name'   => $name,
			'url'    => $url,
			'events' => $events,
		);
		update_option( self::OPTION, $list, false );
		set_transient( self::ONCE, array( $id, $enc ), 5 * MINUTE_IN_SECONDS );
		$notice::flash( 'success', __( 'Address added. Copy its secret now: it is shown only once.', 'autopotamus-pro' ) );
	}

	/**
	 * Cards on the API and Webhooks screen.
	 */
	public static function render(): void {
		$ui   = '\\Autopotamus\\Core\\Admin\\Ui';
		$once = get_transient( self::ONCE );
		$post = esc_url( admin_url( 'admin-post.php' ) );
		$form = static function ( string $op, string $id = '' ): void {
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="op" value="' . esc_attr( $op ) . '" />';
			if ( '' !== $id ) {
				echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '" />';
			}
			wp_nonce_field( self::ACTION );
		};
		if ( is_array( $once ) && isset( $once[1] ) ) {
			delete_transient( self::ONCE );
			$plain = \Autopotamus\Core\Crypto::decrypt( (string) $once[1] );
			if ( null !== $plain ) {
				echo '<div class="ap-card">';
				$ui::card_head( __( 'Secret for the new address', 'autopotamus-pro' ), __( 'Shown once', 'autopotamus-pro' ), 'warn' );
				echo '<p><code>' . esc_html( $plain ) . '</code></p><p class="ap-muted">' . esc_html__( 'Your receiver uses it to check the signature. It cannot be shown again.', 'autopotamus-pro' ) . '</p></div>';
			}
		}
		$points = self::endpoints();
		echo '<div class="ap-card">';
		$ui::card_head( __( 'Outgoing webhooks', 'autopotamus-pro' ), (string) count( $points ), $points ? 'ok' : 'info' );
		echo '<p class="ap-muted">' . esc_html__( 'Data leaves this site only to the addresses listed here. Each request is signed: header X-Autopotamus-Signature is v1= plus the HMAC-SHA256 of "timestamp.body" with the secret, and the timestamp is in X-Autopotamus-Timestamp. A failed delivery is tried again after 1, 5 and 30 minutes. Email and name of a lead are sent only when the person gave consent.', 'autopotamus-pro' ) . '</p>';
		if ( $points ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Name', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Address', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Events', 'autopotamus-pro' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $points as $p ) {
				$names = array();
				foreach ( $p['events'] as $e ) {
					$names[] = self::events()[ $e ];
				}
				echo '<tr><td>' . esc_html( $p['name'] ) . '</td><td><code>' . esc_html( $p['url'] ) . '</code></td><td>' . esc_html( implode( ', ', $names ) ) . '</td><td>';
				echo '<form method="post" action="' . $post . '" style="display:inline">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				$form( 'test', $p['id'] );
				echo '<button type="submit" class="button">' . esc_html__( 'Send a test', 'autopotamus-pro' ) . '</button></form> ';
				echo '<form method="post" action="' . $post . '" style="display:inline">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				$form( 'delete', $p['id'] );
				echo '<button type="submit" class="button">' . esc_html__( 'Remove', 'autopotamus-pro' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
		echo '<form method="post" action="' . $post . '" class="ap-card">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		$ui::card_head( __( 'Add an address', 'autopotamus-pro' ) );
		$form( 'add' );
		echo '<p><label for="ap-wh-name">' . esc_html__( 'Name (for you)', 'autopotamus-pro' ) . '</label><br /><input type="text" class="regular-text" id="ap-wh-name" name="name" maxlength="60" /></p>';
		echo '<p><label for="ap-wh-url">' . esc_html__( 'Address (https only)', 'autopotamus-pro' ) . '</label><br /><input type="url" class="regular-text" id="ap-wh-url" name="url" placeholder="https://" required /></p>';
		foreach ( self::events() as $e => $label ) {
			$ui::toggle( 'ev[' . $e . ']', true, $label );
		}
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Add address', 'autopotamus-pro' ) . '</button></p></form>';
		self::render_log();
	}

	/**
	 * The delivery log.
	 */
	private static function render_log(): void {
		$ui  = '\\Autopotamus\\Core\\Admin\\Ui';
		$log = array_reverse( Sender::log() );
		$log = array_slice( $log, 0, 20, true );
		echo '<div class="ap-card">';
		$ui::card_head( __( 'Delivery log', 'autopotamus-pro' ), (string) count( $log ), 'info' );
		if ( ! $log ) {
			echo '<p class="ap-muted">' . esc_html__( 'Nothing sent yet.', 'autopotamus-pro' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time (UTC)', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Event', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Result', 'autopotamus-pro' ) . '</th><th>' . esc_html__( 'Tries', 'autopotamus-pro' ) . '</th></tr></thead><tbody>';
		foreach ( $log as $row ) {
			$res = 'ok' === $row['status'] ? __( 'Delivered', 'autopotamus-pro' ) : ( 'pending' === $row['status'] ? __( 'Waiting to try again', 'autopotamus-pro' ) : __( 'Failed', 'autopotamus-pro' ) );
			if ( '' !== (string) $row['error'] ) {
				$res .= ' (' . $row['error'] . ')';
			}
			echo '<tr><td>' . esc_html( (string) $row['time'] ) . '</td><td>' . esc_html( (string) $row['event'] ) . '</td><td>' . esc_html( $res ) . '</td><td>' . esc_html( (string) (int) $row['tries'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
