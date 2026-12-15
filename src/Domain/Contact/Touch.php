<?php
/**
 * Where a visitor came from at one moment: a link with UTM values, an ad click, a search engine,
 * another site or nothing (direct).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Contact;

use Kwazi\Domain\Shared\Input;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One touch. Every value comes from the visitor (a cookie) or from an API client, so everything is
 * checked here: fixed keys, lengths, no HTML, no email addresses, only a path and a host name.
 */
final class Touch {

	/**
	 * Kinds of ad click; the click id itself is never kept.
	 */
	public const CLICKS = array( 'google', 'meta', 'microsoft' );

	/**
	 * Maximum length per text value.
	 */
	private const MAX = array(
		'source'   => 100,
		'medium'   => 100,
		'campaign' => 150,
		'content'  => 150,
		'term'     => 150,
	);

	/**
	 * Keys in the cookie (kept short: the cookie stays under 1 KB).
	 */
	private const COOKIE_KEYS = array(
		's' => 'source',
		'm' => 'medium',
		'c' => 'campaign',
		'o' => 'content',
		't' => 'term',
		'k' => 'click',
		'p' => 'landing_path',
		'r' => 'referrer_domain',
		'a' => 'at',
	);

	/**
	 * Largest cookie we decode.
	 */
	private const COOKIE_BYTES = 1024;

	/**
	 * A touch with checked values; use from_array() or from_cookie().
	 *
	 * @param string $source          utm_source or derived (google, bing, example.com, (direct)).
	 * @param string $medium          utm_medium or derived (cpc, organic, referral, (none)).
	 * @param string $campaign        utm_campaign.
	 * @param string $content         utm_content.
	 * @param string $term            utm_term.
	 * @param string $click           Kind of ad click (CLICKS) or ''.
	 * @param string $landing_path    Path of the first page, without query.
	 * @param string $referrer_domain Host name of the referring site.
	 * @param string $at              UTC (Y-m-d H:i:s).
	 */
	private function __construct(
		public readonly string $source,
		public readonly string $medium,
		public readonly string $campaign,
		public readonly string $content,
		public readonly string $term,
		public readonly string $click,
		public readonly string $landing_path,
		public readonly string $referrer_domain,
		public readonly string $at
	) {
	}

	/**
	 * A touch from API input.
	 *
	 * @param mixed $value Associative array with source (required) and the other keys.
	 * @param int   $now   Current Unix time.
	 *
	 * @throws \InvalidArgumentException Code invalid or too_long.
	 */
	public static function from_array( mixed $value, int $now ): self {
		if ( ! is_array( $value ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		$allowed = array_merge( array_keys( self::MAX ), array( 'click', 'landing_path', 'referrer_domain', 'at' ) );
		if ( array() !== array_diff( array_keys( $value ), $allowed ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}

		$text = array();
		foreach ( self::MAX as $key => $max ) {
			$text[ $key ] = self::text( $value[ $key ] ?? '', $max );
		}
		$source = strtolower( $text['source'] );
		if ( '' === $source ) {
			throw new \InvalidArgumentException( 'invalid' );
		}

		$click = (string) ( $value['click'] ?? '' );
		if ( '' !== $click && ! in_array( $click, self::CLICKS, true ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}

		return new self(
			$source,
			strtolower( $text['medium'] ),
			$text['campaign'],
			$text['content'],
			$text['term'],
			$click,
			self::path( $value['landing_path'] ?? '' ),
			self::host( $value['referrer_domain'] ?? '' ),
			self::time( $value['at'] ?? null, $now )
		);
	}

	/**
	 * First and last touch from the kwazi_attr cookie. Never throws: an invalid touch is left out,
	 * an invalid cookie gives nothing, so a bad cookie never stops a form.
	 *
	 * @param string $raw Cookie value (base64url JSON with f and l).
	 * @param int    $now Current Unix time.
	 * @return array{first: Touch|null, last: Touch|null}
	 */
	public static function from_cookie( string $raw, int $now ): array {
		$none = array(
			'first' => null,
			'last'  => null,
		);
		if ( '' === $raw || strlen( $raw ) > self::COOKIE_BYTES || 1 !== preg_match( '/^[A-Za-z0-9_-]+={0,2}$/', $raw ) ) {
			return $none;
		}
		$json = base64_decode( strtr( $raw, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The cookie is base64url JSON.
		$data = false === $json ? null : json_decode( $json, true, 4 );
		if ( ! is_array( $data ) ) {
			return $none;
		}
		return array(
			'first' => self::from_cookie_part( $data['f'] ?? null, $now ),
			'last'  => self::from_cookie_part( $data['l'] ?? null, $now ),
		);
	}

	/**
	 * A touch as stored (already checked when it was written).
	 *
	 * @param array<string, string> $row Columns as in to_array().
	 */
	public static function stored( array $row ): self {
		return new self( $row['source'], $row['medium'], $row['campaign'], $row['content'], $row['term'], $row['click'], $row['landing_path'], $row['referrer_domain'], $row['at'] );
	}

	/**
	 * For storage and JSON.
	 *
	 * @return array<string, string>
	 */
	public function to_array(): array {
		return get_object_vars( $this );
	}

	/**
	 * One touch of the cookie, or null.
	 *
	 * @param mixed $part Decoded part.
	 * @param int   $now  Current Unix time.
	 */
	private static function from_cookie_part( mixed $part, int $now ): ?self {
		if ( ! is_array( $part ) ) {
			return null;
		}
		$value = array();
		foreach ( $part as $key => $item ) {
			if ( ! isset( self::COOKIE_KEYS[ $key ] ) || ! is_string( $item ) ) {
				return null;
			}
			$value[ self::COOKIE_KEYS[ $key ] ] = $item;
		}
		try {
			return self::from_array( $value, $now );
		} catch ( \InvalidArgumentException $e ) {
			return null;
		}
	}

	/**
	 * A UTM value: one line, no HTML, no email address.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Maximum length.
	 *
	 * @throws \InvalidArgumentException Code invalid or too_long.
	 */
	private static function text( mixed $value, int $max ): string {
		if ( ! is_string( $value ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		$text = Input::line( $value, $max );
		if ( 1 === preg_match( '/[<>@]/', $text ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		return $text;
	}

	/**
	 * A path on this site: starts with one slash, no query, fragment or spaces.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @throws \InvalidArgumentException Code invalid or too_long.
	 */
	private static function path( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		if ( '' === $value ) {
			return '';
		}
		if ( strlen( $value ) > 255 ) {
			throw new \InvalidArgumentException( 'too_long' );
		}
		if ( 1 !== preg_match( '#^/(?!/)[^\s?\#<>"\\\\@]*$#', $value ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		return $value;
	}

	/**
	 * A host name, lowercased.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @throws \InvalidArgumentException Code invalid or too_long.
	 */
	private static function host( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		$host = strtolower( $value );
		if ( '' === $host ) {
			return '';
		}
		if ( strlen( $host ) > 255 ) {
			throw new \InvalidArgumentException( 'too_long' );
		}
		if ( 1 !== preg_match( '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/', $host ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		return $host;
	}

	/**
	 * A moment in UTC: not in the future (5 minutes of clock skew allowed), not older than 400 days.
	 * Without a moment: now.
	 *
	 * @param mixed $value Y-m-d H:i:s or ISO 8601 UTC (Z), or null.
	 * @param int   $now   Current Unix time.
	 *
	 * @throws \InvalidArgumentException Code invalid.
	 */
	private static function time( mixed $value, int $now ): string {
		if ( null === $value || '' === $value ) {
			return gmdate( 'Y-m-d H:i:s', $now );
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})(\.\d{1,3})?Z?$/', $value, $m ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		$time = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $m[1] . ' ' . $m[2], new \DateTimeZone( 'UTC' ) );
		if ( false === $time || $time->format( 'Y-m-d H:i:s' ) !== $m[1] . ' ' . $m[2] ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		$ts = $time->getTimestamp();
		if ( $ts > $now + 300 || $ts < $now - 400 * 86400 ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		return $time->format( 'Y-m-d H:i:s' );
	}
}
