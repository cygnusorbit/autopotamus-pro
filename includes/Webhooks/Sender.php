<?php
/**
 * Signing, sending and retrying one webhook delivery. Requests go through wp_safe_remote_post (no private or local addresses).
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro\Webhooks;

defined( 'ABSPATH' ) || exit;

final class Sender {

	public const LOG_OPTION = 'autopotamus_pro_webhook_log';
	public const HOOK       = 'autopotamus_pro_webhook_deliver';
	public const MAX_LOG    = 100;
	public const MAX_TRIES  = 4;

	/**
	 * Signature header value: v1= HMAC-SHA256 of "timestamp.body" with the endpoint secret.
	 *
	 * @param string $secret Endpoint secret.
	 * @param int    $time   Unix time put in the timestamp header.
	 * @param string $body   JSON body.
	 */
	public static function sign( string $secret, int $time, string $body ): string {
		return 'v1=' . hash_hmac( 'sha256', $time . '.' . $body, $secret );
	}

	/**
	 * Seconds to wait before the next try, or null when no tries are left.
	 *
	 * @param int $tries Tries made so far (1 after the first).
	 */
	public static function retry_delay( int $tries ): ?int {
		$waits = array( 1 => 60, 2 => 300, 3 => 1800 );
		return $waits[ $tries ] ?? null;
	}

	/**
	 * The log, newest last.
	 *
	 * @return array<string,array>
	 */
	public static function log(): array {
		$l = get_option( self::LOG_OPTION, array() );
		return is_array( $l ) ? $l : array();
	}

	/**
	 * Save the log, keeping the newest entries (pending ones are never dropped).
	 *
	 * @param array<string,array> $log Log entries by delivery id.
	 */
	public static function save_log( array $log ): void {
		if ( count( $log ) > self::MAX_LOG ) {
			foreach ( array_keys( $log ) as $id ) {
				if ( count( $log ) <= self::MAX_LOG ) {
					break;
				}
				if ( 'pending' !== ( $log[ $id ]['status'] ?? '' ) ) {
					unset( $log[ $id ] );
				}
			}
		}
		update_option( self::LOG_OPTION, $log, false );
	}

	/**
	 * Queue a delivery: log it with its body and ask WP-Cron to send it now.
	 *
	 * @param string $endpoint_id Endpoint id.
	 * @param string $event       Event name.
	 * @param array  $data        Event details.
	 * @param bool   $now         Send straight away instead of through WP-Cron.
	 * @return string Delivery id.
	 */
	public static function queue( string $endpoint_id, string $event, array $data, bool $now = false ): string {
		$id   = wp_generate_uuid4();
		$body = (string) wp_json_encode(
			array(
				'id'      => $id,
				'event'   => $event,
				'created' => gmdate( 'c' ),
				'data'    => $data,
			)
		);
		$log        = self::log();
		$log[ $id ] = array(
			'endpoint' => $endpoint_id,
			'event'    => $event,
			'status'   => 'pending',
			'tries'    => 0,
			'code'     => 0,
			'error'    => '',
			'time'     => gmdate( 'Y-m-d H:i:s' ),
			'body'     => $body,
		);
		self::save_log( $log );
		if ( $now ) {
			self::deliver( $id );
		} else {
			wp_schedule_single_event( time(), self::HOOK, array( $id ) );
		}
		return $id;
	}

	/**
	 * Try one delivery. On a failure it is retried later, up to MAX_TRIES tries; the body is dropped from the log when it is finished.
	 *
	 * @param string $id Delivery id.
	 */
	public static function deliver( $id ): void {
		$id  = is_string( $id ) ? $id : '';
		$log = self::log();
		if ( ! isset( $log[ $id ] ) || 'pending' !== $log[ $id ]['status'] ) {
			return;
		}
		$row      = $log[ $id ];
		$endpoint = Module::endpoint( (string) $row['endpoint'] );
		$secret   = $endpoint ? \Autopotamus\Core\Secrets::get( 'webhook_' . $endpoint['id'] ) : null;
		if ( ! $endpoint || null === $secret || ! \AutopotamusPro\License::allows() ) {
			$row['status'] = 'failed';
			$row['error']  = 'endpoint removed, secret unreadable or license inactive';
			$row['body']   = '';
			$log[ $id ]    = $row;
			self::save_log( $log );
			return;
		}
		$time = time();
		$res  = wp_safe_remote_post(
			$endpoint['url'],
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'             => 'application/json',
					'User-Agent'               => 'Autopotamus-Pro/' . AUTOPOTAMUS_PRO_VERSION,
					'X-Autopotamus-Event'      => (string) $row['event'],
					'X-Autopotamus-Delivery'   => $id,
					'X-Autopotamus-Timestamp'  => (string) $time,
					'X-Autopotamus-Signature'  => self::sign( $secret, $time, (string) $row['body'] ),
				),
				'body'        => (string) $row['body'],
			)
		);
		++$row['tries'];
		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 200 && $code < 300 ) {
			$row['status'] = 'ok';
			$row['code']   = $code;
			$row['error']  = '';
			$row['body']   = '';
		} else {
			$row['code']  = $code;
			$row['error'] = is_wp_error( $res ) ? substr( sanitize_text_field( $res->get_error_message() ), 0, 120 ) : 'HTTP ' . $code;
			$delay        = self::retry_delay( (int) $row['tries'] );
			if ( null === $delay ) {
				$row['status'] = 'failed';
				$row['body']   = '';
			} else {
				wp_schedule_single_event( time() + $delay, self::HOOK, array( $id ) );
			}
		}
		$log[ $id ] = $row;
		self::save_log( $log );
	}
}
