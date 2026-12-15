<?php
/**
 * "Sign out after inactivity" (Fase 5b, decision P2): a Kwazi user without a request for the set
 * time (1, 8 or 24 hours; default 8) is signed out. Users without Kwazi and application passwords
 * (no browser session) are untouched. The clock runs per session (security pass 2026-10-16): work on
 * a laptop doesn't keep a forgotten session on a shared PC open.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Portal;

use WP_Session_Tokens;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inactivity.
 */
final class Idle {

	/**
	 * User meta: time of the last request per session, by the session's hashed token. Kept apart
	 * from WordPress's list of sessions, which a write here would otherwise overwrite with a copy
	 * read earlier in the request (a logout at that moment undone, a new login lost).
	 */
	public const SESSIONS = 'kwazi_session_seen';

	/**
	 * Session field where the clock of 2026-10-16 kept the last request. Only read, once.
	 */
	public const SEEN = 'kwazi_seen';

	/**
	 * Times older than the longest WordPress session (14 days) are dropped.
	 */
	private const KEEP = 15 * DAY_IN_SECONDS;

	/**
	 * User meta: time of the last request of the user, from before the clock ran per session. Only
	 * read, for sessions that have no time of their own yet.
	 */
	public const META = 'kwazi_last_seen';

	/**
	 * Seconds between two writes of the last request.
	 */
	private const EVERY = 5 * MINUTE_IN_SECONDS;

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'check' ), 1 );
	}

	/**
	 * Signs out after too long without a request, otherwise notes this one.
	 */
	public static function check(): void {
		if ( self::expired() ) {
			wp_destroy_current_session();
			wp_clear_auth_cookie();
			wp_set_current_user( 0 );
			return;
		}
		self::touch();
	}

	/**
	 * Whether the current user's session ran out.
	 */
	public static function expired(): bool {
		if ( ! self::applies() ) {
			return false;
		}
		$session = self::session();
		// Before this clock: the time in the session (2026-10-16), else the last request of the user.
		$seen = (int) ( self::times()[ self::key() ] ?? $session[ self::SEEN ] ?? get_user_meta( get_current_user_id(), self::META, true ) );
		if ( 0 === $seen ) {
			// Nothing known yet (a first visit, or a session from before this feature): the clock starts now.
			return false;
		}
		// A session that started after the last request is new (also a login without wp_login, e.g. SSO).
		$last = max( $seen, (int) ( $session['login'] ?? 0 ) );
		return time() - $last > Portal::settings()['idle_hours'] * HOUR_IN_SECONDS;
	}

	/**
	 * Notes this request for this session, at most every five minutes (one write per active session).
	 */
	public static function touch(): void {
		if ( ! self::applies() || null === self::session() ) {
			return;
		}
		$times = self::times();
		$key   = self::key();
		if ( time() - (int) ( $times[ $key ] ?? 0 ) < self::EVERY ) {
			return;
		}
		$times[ $key ] = time();
		update_user_meta( get_current_user_id(), self::SESSIONS, array_filter( $times, static fn( $at ) => time() - (int) $at < self::KEEP ) );
	}

	/**
	 * Last request per session of the current user.
	 *
	 * @return array<string, int>
	 */
	private static function times(): array {
		$times = get_user_meta( get_current_user_id(), self::SESSIONS, true );
		return is_array( $times ) ? $times : array();
	}

	/**
	 * Key of the current session: its token hashed, as WordPress keys its sessions.
	 */
	private static function key(): string {
		return hash( 'sha256', wp_get_session_token() );
	}

	/**
	 * The current browser session, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function session(): ?array {
		$token = wp_get_session_token();
		return '' === $token ? null : WP_Session_Tokens::get_instance( get_current_user_id() )->get( $token );
	}

	/**
	 * A Kwazi user with a browser session.
	 */
	private static function applies(): bool {
		return is_user_logged_in() && null === rest_get_authenticated_app_password() && null === \Kwazi\Infrastructure\WordPress\Rest\ApiKeyAuth::current() && TwoFactor::kwazi_user( wp_get_current_user() );
	}
}
