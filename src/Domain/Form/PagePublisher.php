<?php
/**
 * Port for putting a form on a WordPress page or post.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pages and posts, with the permissions of the person who embeds.
 */
interface PagePublisher {

	/**
	 * Whether this is an existing page or post (not an attachment, form or other type).
	 *
	 * @param int $page_id Post id.
	 */
	public function exists( int $page_id ): bool;

	/**
	 * Whether the user may edit this page or post.
	 *
	 * @param int $user_id User id.
	 * @param int $page_id Post id.
	 */
	public function can_edit( int $user_id, int $page_id ): bool;

	/**
	 * Whether the user may create pages.
	 *
	 * @param int $user_id User id.
	 */
	public function can_create( int $user_id ): bool;

	/**
	 * Adds markup at the end of the content, unless it is there already. WordPress keeps a revision.
	 *
	 * @param int    $page_id Post id.
	 * @param string $markup  Block markup.
	 */
	public function append( int $page_id, string $markup ): void;

	/**
	 * Whether a user may publish pages.
	 *
	 * @param int $user_id User.
	 */
	public function can_publish( int $user_id ): bool;

	/**
	 * Publishes a page.
	 *
	 * @param int $page_id Page.
	 */
	public function publish( int $page_id ): void;

	/**
	 * Creates a draft page with the markup as content.
	 *
	 * @param int    $user_id Author.
	 * @param string $title   Title.
	 * @param string $markup  Block markup.
	 * @return int Page id.
	 */
	public function create_draft( int $user_id, string $title, string $markup ): int;

	/**
	 * Status of the page or post, e.g. publish or draft.
	 *
	 * @param int $page_id Post id.
	 */
	public function status( int $page_id ): string;

	/**
	 * Link to the editor of the page or post.
	 *
	 * @param int $page_id Post id.
	 */
	public function edit_url( int $page_id ): string;

	/**
	 * Pages, posts, synced patterns and templates that contain a form block or shortcode,
	 * by form id. Not in the trash. "public" = anyone may read it (published and a public type).
	 *
	 * @return array<int, array<int, array{id: int, title: string, status: string, url: string|null, public: bool}>>
	 */
	public function usages(): array;

	/**
	 * Pages, posts, synced patterns and templates that contain the booking widget (block or
	 * shortcode). Not in the trash. "public" = anyone may read it.
	 *
	 * @return array<int, array{id: int, title: string, status: string, url: string|null, public: bool}>
	 */
	public function booking_pages(): array;
}
