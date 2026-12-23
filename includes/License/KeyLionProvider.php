<?php
/**
 * KeyLion provider placeholder. The KeyLion SDK file is not part of this build yet, so this provider
 * makes no network call, activates nothing and always reports "not_licensed".
 *
 * @package AutopotamusPro
 */

namespace AutopotamusPro\License;

defined( 'ABSPATH' ) || exit;

final class KeyLionProvider implements Provider {

	public function id(): string {
		return 'keylion';
	}

	public function name(): string {
		return 'KeyLion';
	}

	public function ready(): bool {
		return false;
	}

	public function status(): string {
		return 'not_licensed';
	}
}
