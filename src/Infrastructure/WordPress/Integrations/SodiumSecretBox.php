<?php
/**
 * Webhook secrets encrypted with libsodium (A2). The key is derived from the auth salt, so a
 * leaked database alone does not reveal a secret, as long as AUTH_KEY and AUTH_SALT are set in
 * wp-config.php. Without them WordPress generates the salts and keeps them in the options table,
 * the same database, and this protection is gone (security pass 2026-10-16). When the salts change,
 * a secret can no longer be read: the webhook pauses and asks for a new one.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Integrations;

use Kwazi\Domain\Integration\SecretBox;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * XSalsa20-Poly1305 (sodium_crypto_secretbox) with a random nonce per secret.
 */
final class SodiumSecretBox implements SecretBox {

	private const PREFIX = 'v1:';

	/**
	 * Encrypts a secret: v1:<base64 of nonce + ciphertext>.
	 *
	 * @param string $secret Secret.
	 */
	public function seal( string $secret ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::PREFIX . base64_encode( $nonce . sodium_crypto_secretbox( $secret, $nonce, $this->key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storage encoding of ciphertext, not obfuscation.
	}

	/**
	 * Decrypts a stored secret, or null.
	 *
	 * @param string $sealed Stored value.
	 */
	public function open( string $sealed ): ?string {
		if ( ! str_starts_with( $sealed, self::PREFIX ) ) {
			return null;
		}
		$raw = base64_decode( substr( $sealed, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Storage encoding of ciphertext, not obfuscation.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}
		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$this->key()
		);
		return false === $plain ? null : $plain;
	}

	/**
	 * The key: a hash of the auth salt with a purpose, so it is used for nothing else.
	 */
	private function key(): string {
		return sodium_crypto_generichash( 'kwazi-webhook-secrets|' . wp_salt( 'auth' ), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
