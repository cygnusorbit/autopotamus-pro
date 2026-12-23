<?php
/**
 * License state for Pro. Pro modules run only while the license is active. A key that was active but cannot be
 * re-checked right now (store unreachable) keeps working. No license or an expired one pauses the Pro modules;
 * content, settings and saved data are never touched. This class is the one place that gates Pro features.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro;

use AutopotamusPro\License\KeyLionProvider;
use AutopotamusPro\License\Provider;

defined( 'ABSPATH' ) || exit;

final class License {

	/** Pro modules need an active license. */
	public const ENFORCED = true;

	/**
	 * The provider in use (KeyLion first).
	 */
	public static function provider(): Provider {
		$provider = apply_filters( 'autopotamus_pro_license_provider', new KeyLionProvider() );
		return $provider instanceof Provider ? $provider : new KeyLionProvider();
	}

	/**
	 * Provider state: not_licensed, active, expired or unknown.
	 */
	public static function status(): string {
		return self::provider()->status();
	}

	/**
	 * Whether Pro features may run: an active license, or a saved key the store could not re-check right now (grace).
	 */
	public static function allows(): bool {
		return ! self::ENFORCED || in_array( self::status(), array( 'active', 'unknown' ), true );
	}
}
