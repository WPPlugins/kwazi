<?php
/**
 * Kwazi's own API keys (wp.org review 4.7, 2026-12-09; docs/specs/kwazi-api-sleutels.md). A key opens
 * Kwazi's routes for its owner, with the owner's Kwazi rights, and never the rest of WordPress. A
 * person makes one in Kwazi itself, always for themselves; it is shown once and stored as a hash.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Integration;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Permissions;
use Kwazi\Domain\Shared\Uuid;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * API key use cases.
 */
final class ApiKeyService {

	/**
	 * Active keys a person may have.
	 */
	public const MAX_PER_USER = 20;

	/**
	 * A key as sent: kwz_<12 characters>_<40 characters>.
	 */
	public const PATTERN = '/^kwz_([A-Za-z0-9]{12})_([A-Za-z0-9]{40})$/';

	/**
	 * Last use is written at most this often (seconds).
	 */
	private const TOUCH_EVERY = 3600;

	private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

	/**
	 * Wires the service.
	 *
	 * @param ApiKeyStore      $store       Storage.
	 * @param KeyOwners        $owners      Owners of keys.
	 * @param ApiAccessService $access      Which roles may use the API.
	 * @param Permissions      $permissions Permission checks.
	 * @param Events           $events      Event bus.
	 */
	public function __construct(
		private readonly ApiKeyStore $store,
		private readonly KeyOwners $owners,
		private readonly ApiAccessService $access,
		private readonly Permissions $permissions,
		private readonly Events $events
	) {
	}

	/**
	 * Your own keys, and for whoever manages integrations every key on the site.
	 *
	 * @param Actor $actor A person.
	 * @return array{mine: ApiKey[], all: ApiKey[]|null}
	 *
	 * @throws ForbiddenException Not a person.
	 */
	public function list( Actor $actor ): array {
		$user = $this->person( $actor );
		return array(
			'mine' => $this->store->active( $user ),
			'all'  => $this->permissions->can( $actor, Capability::MANAGE_INTEGRATIONS ) ? $this->store->active( null ) : null,
		);
	}

	/**
	 * Makes a key for the person who asks, in Kwazi itself. The full key is only in the answer.
	 *
	 * @param Actor $actor Actor; needs kwazi_manage_integrations and a role allowed to use the API.
	 * @param mixed $name  Name, 1 to 60 characters (usually the app, e.g. Zapier).
	 * @return array{key: ApiKey, token: string}
	 *
	 * @throws ForbiddenException  Not in person, missing capability, or role not allowed.
	 * @throws ValidationException No usable name, or too many keys.
	 */
	public function create( Actor $actor, mixed $name ): array {
		ForbiddenException::unless_in_person( $actor, 'api_key' );
		$user = $this->person( $actor );
		if ( ! $this->permissions->can( $actor, Capability::MANAGE_INTEGRATIONS ) ) {
			ForbiddenException::raise( Capability::MANAGE_INTEGRATIONS );
		}
		if ( ! $this->access->allows( $this->owners->roles( $user ) ) ) {
			ForbiddenException::raise( 'api_role' );
		}
		$name = is_string( $name ) ? trim( preg_replace( '/\s+/u', ' ', $name ) ?? '' ) : '';
		if ( '' === $name || mb_strlen( $name ) > 60 ) {
			ValidationException::raise( array( 'name' => 'invalid' ) );
		}
		if ( count( $this->store->active( $user ) ) >= self::MAX_PER_USER ) {
			ValidationException::raise( array( 'name' => 'too_many' ) );
		}
		$secret          = self::random( 40 );
		$key             = new ApiKey();
		$key->uuid       = Uuid::v7();
		$key->user_id    = $user;
		$key->name       = $name;
		$key->key_id     = self::random( 12 );
		$key->hash       = hash( 'sha256', $secret );
		$key->last4      = substr( $secret, -4 );
		$key->created_at = gmdate( 'Y-m-d H:i:s' );
		$this->store->insert( $key );
		$this->events->dispatch( 'api_key_created', array( $key, $actor ) );
		return array(
			'key'   => $key,
			'token' => 'kwz_' . $key->key_id . '_' . $secret,
		);
	}

	/**
	 * Revokes a key: your own, or any key for whoever manages integrations. Revoking only limits, so
	 * it may also happen through the API.
	 *
	 * @param Actor  $actor A person.
	 * @param string $uuid  Public id.
	 *
	 * @throws ForbiddenException Not a person.
	 * @throws NotFoundException  Unknown, already revoked, or someone else's key.
	 */
	public function revoke( Actor $actor, string $uuid ): void {
		$user = $this->person( $actor );
		$key  = $this->store->by_uuid( $uuid );
		if ( null === $key || null !== $key->revoked_at || ( $key->user_id !== $user && ! $this->permissions->can( $actor, Capability::MANAGE_INTEGRATIONS ) ) ) {
			NotFoundException::raise( 'api_key' );
		}
		$key->revoked_at = gmdate( 'Y-m-d H:i:s' );
		$this->store->update( $key );
		$this->events->dispatch( 'api_key_revoked', array( $key, $actor ) );
	}

	/**
	 * The key behind a request, or null when it is malformed, unknown, revoked, or its owner may no
	 * longer use the API (system: the authentication of Kwazi's routes).
	 *
	 * @param string $token The key as sent.
	 * @param int    $now   Unix time.
	 */
	public function authenticate( string $token, int $now ): ?ApiKey {
		if ( 1 !== preg_match( self::PATTERN, $token, $parts ) ) {
			return null;
		}
		$key = $this->store->by_key_id( $parts[1] );
		if ( null === $key || null !== $key->revoked_at || ! hash_equals( $key->hash, hash( 'sha256', $parts[2] ) ) ) {
			return null;
		}
		if ( ! $this->access->allows( $this->owners->roles( $key->user_id ) ) ) {
			return null;
		}
		$last = null === $key->last_used_at ? false : strtotime( $key->last_used_at . ' UTC' );
		if ( false === $last || $now - $last >= self::TOUCH_EVERY ) {
			$key->last_used_at = gmdate( 'Y-m-d H:i:s', $now );
			$this->store->update( $key );
			$this->events->dispatch( 'api_key_used', array( $key, Actor::user( $key->user_id, 'api', $key->name ) ) );
		}
		return $key;
	}

	/**
	 * Removes the keys of a deleted account (system).
	 *
	 * @param int $user_id Account.
	 */
	public function forget_user( int $user_id ): void {
		$this->store->delete_for_user( $user_id );
	}

	/**
	 * Display name of the owner of a key.
	 *
	 * @param ApiKey $key Key.
	 */
	public function owner_name( ApiKey $key ): string {
		return $this->owners->name( $key->user_id );
	}

	/**
	 * The person behind an actor.
	 *
	 * @param Actor $actor Actor.
	 *
	 * @throws ForbiddenException A system process.
	 */
	private function person( Actor $actor ): int {
		if ( null === $actor->user_id ) {
			ForbiddenException::raise( 'person' );
		}
		return $actor->user_id;
	}

	/**
	 * Random base62 text.
	 *
	 * @param int $length Characters.
	 */
	private static function random( int $length ): string {
		$out = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$out .= self::ALPHABET[ random_int( 0, 61 ) ];
		}
		return $out;
	}
}
