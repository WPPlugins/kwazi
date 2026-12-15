<?php
/**
 * What the site around the portal offers: free paths, its address, 2FA and login protection, images.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Portal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Port to the site.
 */
interface PortalEnvironment {

	/**
	 * Why a path cannot be the portal (invalid, reserved, in_use), or null when it is free.
	 *
	 * @param string $path Path.
	 */
	public function collision( string $path ): ?string;

	/**
	 * Whether the site has pretty permalinks; without them the portal ignores its path.
	 */
	public function pretty_urls(): bool;

	/**
	 * Address of the portal at a path.
	 *
	 * @param string $path Path.
	 */
	public function url( string $path ): string;

	/**
	 * Address of the booking page at a path of the portal.
	 *
	 * @param string $path Path of the portal.
	 */
	public function booking_url( string $path ): string;

	/**
	 * Host name of the site itself.
	 */
	public function site_host(): string;

	/**
	 * Whether this site answers on a host (through DNS and the web server), and over valid HTTPS.
	 *
	 * @param string $host Host name.
	 * @return array{reachable: bool, https: bool}
	 */
	public function probe( string $host ): array;

	/**
	 * The active 2FA plugin, or null.
	 */
	public function two_factor(): ?string;

	/**
	 * The plugin that limits failed logins, or null when Kwazi does it.
	 */
	public function login_protection(): ?string;

	/**
	 * Address of an image from the media library, or null when it is not an image.
	 *
	 * @param int $id Attachment id.
	 */
	public function image_url( int $id ): ?string;
}
