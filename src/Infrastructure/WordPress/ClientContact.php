<?php
/**
 * The contact of a logged-in client: from contacts.wp_user_id, or from an account plugin through the
 * filter kwazi_client_contact_id. Never from input.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client of the current request.
 */
final class ClientContact {

	/**
	 * Contact id of the current user when they are a client, else 0.
	 */
	public static function current(): int {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 || ! current_user_can( Capability::PORTAL_CLIENT ) ) {
			return 0;
		}
		global $wpdb;
		// ponytail: wp_user_id has no index yet; it gets one with the client accounts of 1.1 (schema bump).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; one indexed lookup per request.
		$linked = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}kwazi_contacts WHERE wp_user_id = %d AND deleted_at IS NULL ORDER BY id LIMIT 1", $user_id ) );
		/**
		 * The contact of a logged-in client, e.g. from an account plugin. Code on the site, not input.
		 *
		 * @param int $contact_id Contact id, 0 for none.
		 * @param int $user_id    WordPress user.
		 */
		$contact_id = (int) apply_filters( 'kwazi_client_contact_id', $linked, $user_id );
		return max( 0, $contact_id );
	}

	/**
	 * What a form can fill in for the client (formulieren vooraf invullen, Boyd 2026-10-28): the
	 * standard contact details and the organization name, by form target. Never consents or own fields.
	 *
	 * @return array<string, string>
	 */
	public static function details(): array {
		$id      = self::current();
		$contact = $id > 0 ? ( Plugin::services()->contacts()->by_ids( Actor::system( 'portal', 'client' ), array( $id ) )[0] ?? null ) : null;
		if ( null === $contact ) {
			return array();
		}
		return array(
			'contact.first_name' => $contact->first_name,
			'contact.last_name'  => $contact->last_name,
			'contact.email'      => (string) $contact->email,
			'contact.phone'      => $contact->phone,
			'organization.name'  => (string) ( $contact->organization['name'] ?? '' ),
		);
	}

	/**
	 * Permission callback for kwazi/v1/me and the own-appointment abilities: the client right and a
	 * contact. Staff rights give nothing extra here (K6).
	 */
	public static function allowed(): bool {
		return self::current() > 0;
	}
}
