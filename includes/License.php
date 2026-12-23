<?php
/**
 * License state for Pro. Pre-release builds (0.0.x) show the state but do not lock features while
 * the KeyLion link is being tested. When ENFORCED is switched on and the provider reports "active" this class
 * becomes the one place that gates Pro features.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro;

use AutopotamusPro\License\KeyLionProvider;
use AutopotamusPro\License\Provider;

defined( 'ABSPATH' ) || exit;

final class License {

	/** Pre-release: features are not locked until a license provider is connected. */
	public const ENFORCED = false;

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
	 * Whether Pro features may run. True in pre-release builds; afterwards only for an active license.
	 */
	public static function allows(): bool {
		return ! self::ENFORCED || 'active' === self::status();
	}
}
