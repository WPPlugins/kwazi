<?php
/**
 * Puts embed markup (a form, the booking widget) on an existing page or post, or on a new draft page,
 * with the page rights of the person who embeds: an AI agent or integration can never change a page
 * its user could not.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Form;

use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\ForbiddenException;
use Kwazi\Domain\Shared\Input;
use Kwazi\Domain\Shared\NotFoundException;
use Kwazi\Domain\Shared\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page placement.
 */
final class PageEmbedder {

	/**
	 * Wires the helper.
	 *
	 * @param PagePublisher $pages Pages and posts.
	 */
	public function __construct( private readonly PagePublisher $pages ) {
	}

	/**
	 * Adds the markup at the end of an existing page or post (once), or creates a draft page with it.
	 * The caller checks its own capability first.
	 *
	 * @param Actor       $actor          Actor; needs edit rights on the page, or the right to create pages.
	 * @param string      $markup         Block markup.
	 * @param int|null    $page_id        Existing page or post.
	 * @param string|null $new_page_title Title of a new page, when no page_id is given.
	 * @param bool        $publish        Publish a new page (when the user may), instead of a draft.
	 * @return array{page_id: int, status: string, edit_url: string, created: bool}
	 *
	 * @throws ForbiddenException  No right to edit or create the page.
	 * @throws NotFoundException   Not an existing page or post.
	 * @throws ValidationException No page and no title, or both.
	 */
	public function put( Actor $actor, string $markup, ?int $page_id, ?string $new_page_title, bool $publish = false ): array {
		if ( null === $actor->user_id ) {
			ForbiddenException::raise( 'edit_post' );
		}
		if ( null !== $page_id ) {
			// Both is unclear: never put it on an existing page when a new one was asked for too.
			if ( null !== $new_page_title && '' !== trim( $new_page_title ) ) {
				ValidationException::raise( array( 'new_page_title' => 'invalid' ) );
			}
			if ( ! $this->pages->exists( $page_id ) ) {
				NotFoundException::raise( 'page' );
			}
			if ( ! $this->pages->can_edit( $actor->user_id, $page_id ) ) {
				ForbiddenException::raise( 'edit_post' );
			}
			$this->pages->append( $page_id, $markup );
			$created = false;
		} else {
			try {
				$title = Input::line( $new_page_title ?? '', 190 );
			} catch ( \InvalidArgumentException $e ) {
				ValidationException::raise( array( 'new_page_title' => $e->getMessage() ) );
			}
			if ( '' === $title ) {
				ValidationException::raise( array( 'new_page_title' => 'required' ) );
			}
			if ( ! $this->pages->can_create( $actor->user_id ) ) {
				ForbiddenException::raise( 'edit_pages' );
			}
			$page_id = $this->pages->create_draft( $actor->user_id, $title, $markup );
			// Published right away when asked and allowed (the setup guide); otherwise a draft to review.
			if ( $publish && $this->pages->can_publish( $actor->user_id ) ) {
				$this->pages->publish( $page_id );
			}
			$created = true;
		}//end if
		return array(
			'page_id'  => $page_id,
			'status'   => $this->pages->status( $page_id ),
			'edit_url' => $this->pages->edit_url( $page_id ),
			'created'  => $created,
		);
	}

	/**
	 * The pages a reader may know about, each once: a page anyone may read is listed for every
	 * reader; any other (draft, scheduled, private, or a published but not public type such as a
	 * synced pattern) only for whoever may edit it, so its title does not leak.
	 *
	 * @param Actor                                                                                     $actor Reader.
	 * @param array<int, array{id: int, title: string, status: string, url: string|null, public: bool}> $pages Pages.
	 * @return array<int, array{id: int, title: string, status: string, url: string|null, edit_url: string|null}>
	 */
	public function visible( Actor $actor, array $pages ): array {
		$out  = array();
		$seen = array();
		foreach ( $pages as $page ) {
			// Widget areas have no post (id 0): told apart by their title.
			$key = 0 === $page['id'] ? 'widgets:' . $page['title'] : $page['id'];
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$can_edit     = null !== $actor->user_id && $this->pages->can_edit( $actor->user_id, $page['id'] );
			if ( ! $page['public'] && ! $can_edit ) {
				continue;
			}
			unset( $page['public'] );
			$out[] = $page + array( 'edit_url' => $can_edit ? $this->pages->edit_url( $page['id'] ) : null );
		}
		return $out;
	}
}
