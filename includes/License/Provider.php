<?php
/**
 * A license provider checks a key with one licensing service. Pro talks only to this interface,
 * so the service can change without touching the features.
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro\License;

defined( 'ABSPATH' ) || exit;

interface Provider {

	/**
	 * Short id, for example "keylion".
	 */
	public function id(): string;

	/**
	 * Name shown to the owner.
	 */
	public function name(): string;

	/**
	 * Whether this provider can check keys right now (its SDK is present).
	 */
	public function ready(): bool;

	/**
	 * Current state: not_licensed, active, expired or unknown.
	 */
	public function status(): string;
}
