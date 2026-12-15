<?php
/**
 * Embed codes for the booking widget, and putting it on a page: all services, one service and/or
 * one staff member.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

use Kwazi\Domain\Form\PageEmbedder;
use Kwazi\Domain\Form\PagePublisher;
use Kwazi\Domain\Portal\PortalSettingsService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Domain\Shared\Events;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Booking widget embeds.
 */
final class WidgetEmbed {

	/**
	 * Wires the service.
	 *
	 * @param ServiceRepository     $services    Services.
	 * @param PagePublisher         $pages       Pages and posts.
	 * @param Permissions           $permissions Permission checks.
	 * @param Events                $events      Event bus.
	 * @param PortalSettingsService $portal  The booking page on its own.
	 */
	public function __construct(
		private readonly ServiceRepository $services,
		private readonly PagePublisher $pages,
		private readonly Permissions $permissions,
		private readonly Events $events,
		private readonly PortalSettingsService $portal
	) {
	}

	/**
	 * A shortcode for any editor and a block for the block editor.
	 *
	 * @param Actor       $actor   Actor; needs kwazi_view_contacts.
	 * @param string|null $service Service id, or null for every service.
	 * @param int|null    $staff   Staff member, or null for anyone.
	 * @return array{shortcode: string, block: string, used_on: array<int, array<string, mixed>>, booking_page: string|null}
	 *
	 * @throws NotFoundException Unknown or archived service, or not a staff member (of that service).
	 */
	public function embed( Actor $actor, ?string $service, ?int $staff ): array {
		$this->require( $actor, Capability::VIEW_CONTACTS );
		$attributes = array();
		if ( null !== $service ) {
			$found = $this->services->by_uuid( $service );
			if ( null === $found || null !== $found->archived_at ) {
				NotFoundException::raise( 'service' );
			}
			$attributes['service'] = $found->uuid;
		}
		if ( null !== $staff ) {
			if ( ! $this->permissions->is_staff( $staff ) || ( isset( $found ) && ! in_array( $staff, $found->staff, true ) ) ) {
				NotFoundException::raise( 'staff' );
			}
			$attributes['staff'] = $staff;
		}
		$shortcode = '[kwazi_booking';
		foreach ( $attributes as $key => $value ) {
			$shortcode .= ' ' . $key . '="' . $value . '"';
		}
		return array(
			// Every page with a booking widget, whatever it is fixed to: what "is booking online?" asks.
			'used_on'      => ( new PageEmbedder( $this->pages ) )->visible( $actor, $this->pages->booking_pages() ),
			// Visitors book there too: with it on, booking online works without a page.
			'booking_page' => $this->portal->booking_page(),
			'shortcode'    => $shortcode . ']',
			'block'        => '<!-- wp:kwazi/booking ' . ( array() === $attributes ? '' : (string) json_encode( $attributes, JSON_UNESCAPED_SLASHES ) . ' ' ) . '/-->', // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Pure domain code (B13); the values are a UUID and an integer.
		);
	}

	/**
	 * Puts the widget at the end of an existing page or post, or on a new page (a draft, or
	 * published when asked and allowed).
	 *
	 * @param Actor       $actor          Actor; needs kwazi_manage_crm and edit rights on the page.
	 * @param string|null $service        Service id, or null.
	 * @param int|null    $staff          Staff member, or null.
	 * @param int|null    $page_id        Existing page or post.
	 * @param string|null $new_page_title Title of a new page, when no page_id is given.
	 * @param bool        $publish        Publish a new page when the user may publish pages.
	 * @return array{page_id: int, status: string, edit_url: string, created: bool}
	 */
	public function embed_in_page( Actor $actor, ?string $service, ?int $staff, ?int $page_id, ?string $new_page_title, bool $publish = false ): array {
		$this->require( $actor, Capability::MANAGE_CRM );
		$result = ( new PageEmbedder( $this->pages ) )->put( $actor, $this->embed( $actor, $service, $staff )['block'], $page_id, $new_page_title, $publish );
		$this->events->dispatch( 'booking_widget_embedded', array( $result['page_id'], $actor ) );
		return $result;
	}

	/**
	 * Requires a capability.
	 *
	 * @param Actor  $actor      Actor.
	 * @param string $capability Capability.
	 */
	private function require( Actor $actor, string $capability ): void {
		if ( ! $this->permissions->can( $actor, $capability ) ) {
			ForbiddenException::raise( $capability );
		}
	}
}
