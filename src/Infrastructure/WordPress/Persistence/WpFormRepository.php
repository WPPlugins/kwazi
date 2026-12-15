<?php
/**
 * Forms as kwazi_form posts. The definition lives in post meta as JSON, not in post_content,
 * so no content filter can change it.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Persistence;

use Kwazi\Domain\Form\Form;
use Kwazi\Domain\Form\FormRepository;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress implementation of the FormRepository port.
 */
final class WpFormRepository implements FormRepository {

	public const POST_TYPE = 'kwazi_form';
	public const META      = '_kwazi_form';

	/**
	 * Registers the post type: no menu, no public URL, no REST of its own (Kwazi's API covers forms).
	 * Its own capability type that no role has: WordPress APIs that check edit_post or delete_post
	 * (XML-RPC, plugins) cannot change a form; only FormService can, with kwazi_manage_forms.
	 */
	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'           => __( 'Forms', 'kwazi' ),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title' ),
				'capability_type' => array( 'kwazi_form', 'kwazi_forms' ),
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Inserts and sets the id.
	 *
	 * @param Form $form New form.
	 *
	 * @throws \RuntimeException When WordPress refuses the post.
	 */
	public function insert( Form $form ): Form {
		$id = wp_insert_post( $this->post( $form ), true );
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( 'Could not save the form.' );
		}
		$form->id = (int) $id;
		$this->save_definition( $form );
		return $form;
	}

	/**
	 * Saves a form.
	 *
	 * @param Form $form Existing form.
	 *
	 * @throws \RuntimeException When WordPress refuses the post.
	 */
	public function update( Form $form ): void {
		$result = wp_update_post( array( 'ID' => $form->id ) + $this->post( $form ), true );
		if ( is_wp_error( $result ) ) {
			throw new \RuntimeException( 'Could not save the form.' );
		}
		$this->save_definition( $form );
	}

	/**
	 * By id; null when unknown, another post type, or in the trash.
	 *
	 * @param int $id Form id.
	 */
	public function by_id( int $id ): ?Form {
		$post = get_post( $id );
		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type || ! in_array( $post->post_status, Form::STATUSES, true ) ) {
			return null;
		}
		return $this->hydrate( $post );
	}

	/**
	 * Every form, newest first.
	 *
	 * @return Form[]
	 */
	public function all(): array {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => Form::STATUSES,
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Forms per site are few; one list without paging.
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		return array_map( array( $this, 'hydrate' ), $posts );
	}

	/**
	 * Moves a form to the trash.
	 *
	 * @param int $id Form id.
	 */
	public function delete( int $id ): void {
		wp_trash_post( $id );
	}

	/**
	 * Post fields of a form.
	 *
	 * @param Form $form Form.
	 * @return array<string, mixed>
	 */
	private function post( Form $form ): array {
		return array(
			'post_type'     => self::POST_TYPE,
			'post_title'    => wp_slash( $form->name ),
			'post_status'   => $form->status,
			'post_date_gmt' => $form->created_at,
		);
	}

	/**
	 * Stores the definition. update_post_meta() unslashes, so the JSON is slashed first.
	 *
	 * @param Form $form Form.
	 */
	private function save_definition( Form $form ): void {
		update_post_meta( (int) $form->id, self::META, wp_slash( (string) wp_json_encode( $form->definition ) ) );
	}

	/**
	 * Post to form.
	 *
	 * @param WP_Post $post Post.
	 */
	private function hydrate( WP_Post $post ): Form {
		$form             = new Form();
		$form->id         = (int) $post->ID;
		$form->name       = $post->post_title;
		$form->status     = $post->post_status;
		$form->definition = (array) json_decode( (string) get_post_meta( $post->ID, self::META, true ), true );
		// Retired in 1.0.13: a form only links an existing contact (wp.org review 4.4), so a form saved
		// before reads without the old setting and can be saved again as it is.
		unset( $form->definition['existing_contacts'] );
		$form->created_at = $post->post_date_gmt;
		$form->updated_at = $post->post_modified_gmt;
		return $form;
	}
}
