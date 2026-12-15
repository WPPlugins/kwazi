<?php
/**
 * Pages and posts for "Put on page", with WordPress' own permission checks.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Form\PagePublisher;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress implementation of the PagePublisher port.
 */
final class WpPagePublisher implements PagePublisher {

	private const TYPES = array( 'page', 'post' );

	private const USAGE_CACHE = 'kwazi_form_usages_v2';

	private const BOOKING_CACHE = 'kwazi_booking_usages_v1';

	/**
	 * Forgets the cached "used on" list whenever a post changes (also trashing, restoring, deleting).
	 * Not for revisions and autosaves (the scan skips them, and the page itself saves too) or forms.
	 */
	public static function register(): void {
		$forget = static function ( int $post_id, $post ): void {
			if ( $post instanceof \WP_Post && in_array( $post->post_type, array( 'revision', 'kwazi_form' ), true ) ) {
				return;
			}
			delete_transient( self::USAGE_CACHE );
			delete_transient( self::BOOKING_CACHE );
		};
		add_action( 'save_post', $forget, 10, 2 );
		add_action( 'deleted_post', $forget, 10, 2 );
		// Widgets live in options: forget the list when a widget or a widget area changes.
		add_action(
			'updated_option',
			static function ( string $option ): void {
				if ( 'sidebars_widgets' === $option || str_starts_with( $option, 'widget_' ) ) {
					delete_transient( self::USAGE_CACHE );
					delete_transient( self::BOOKING_CACHE );
				}
			}
		);
	}

	/**
	 * Existing page or post.
	 *
	 * @param int $page_id Post id.
	 */
	public function exists( int $page_id ): bool {
		$post = get_post( $page_id );
		return null !== $post && in_array( $post->post_type, self::TYPES, true ) && 'trash' !== $post->post_status;
	}

	/**
	 * The edit_post meta capability, as in the editor.
	 *
	 * @param int $user_id User id.
	 * @param int $page_id Post id.
	 */
	public function can_edit( int $user_id, int $page_id ): bool {
		return user_can( $user_id, 'edit_post', $page_id );
	}

	/**
	 * May create pages.
	 *
	 * @param int $user_id User id.
	 */
	public function can_create( int $user_id ): bool {
		return user_can( $user_id, 'edit_pages' );
	}

	/**
	 * Whether a user may publish pages.
	 *
	 * @param int $user_id User.
	 */
	public function can_publish( int $user_id ): bool {
		return user_can( $user_id, 'publish_pages' );
	}

	/**
	 * Publishes a page.
	 *
	 * @param int $page_id Page.
	 */
	public function publish( int $page_id ): void {
		// Through wp_update_post, not wp_publish_post(): only this gives a draft its slug, so the page
		// gets its own address instead of the home page's (found in the WordPress 6.9 end test).
		wp_update_post(
			array(
				'ID'          => $page_id,
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Adds the markup at the end, once.
	 *
	 * @param int    $page_id Post id.
	 * @param string $markup  Block markup.
	 */
	public function append( int $page_id, string $markup ): void {
		$content = (string) get_post_field( 'post_content', $page_id, 'raw' );
		if ( str_contains( $content, $markup ) ) {
			return;
		}
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $page_id,
					'post_content' => rtrim( $content ) . "\n\n" . $markup,
				)
			)
		);
	}

	/**
	 * New draft page.
	 *
	 * @param int    $user_id Author.
	 * @param string $title   Title.
	 * @param string $markup  Block markup.
	 */
	public function create_draft( int $user_id, string $title, string $markup ): int {
		return (int) wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => $title,
					'post_content' => $markup,
					'post_author'  => $user_id,
				)
			)
		);
	}

	/**
	 * Post status.
	 *
	 * @param int $page_id Post id.
	 */
	public function status( int $page_id ): string {
		return (string) get_post_status( $page_id );
	}

	/**
	 * Editor link.
	 *
	 * @param int $page_id Post id.
	 */
	public function edit_url( int $page_id ): string {
		return admin_url( 'post.php?post=' . $page_id . '&action=edit' );
	}

	/**
	 * Posts of any type (pages, posts, synced patterns, templates) that contain the form block or
	 * shortcode, by form id. One query for all forms, on the content itself, so the list cannot
	 * drift from what is on the site. Cached until a post changes: the scan reads every post's content.
	 *
	 * @return array<int, array<int, array{id: int, title: string, status: string, url: string|null, public: bool}>>
	 */
	public function usages(): array {
		$cached = get_transient( self::USAGE_CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live content, read for the team only.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_status, post_type, post_content FROM %i
				WHERE post_status IN ('publish', 'future', 'draft', 'pending', 'private')
				AND post_type NOT IN ('revision', 'kwazi_form')
				AND ( post_content LIKE %s OR post_content LIKE %s )
				ORDER BY post_title",
				$wpdb->posts,
				'%' . $wpdb->esc_like( 'wp:kwazi/form' ) . '%',
				'%' . $wpdb->esc_like( '[kwazi_form' ) . '%'
			)
		);
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$ids  = self::form_ids( (string) $row->post_content );
			$page = array(
				'id'     => (int) $row->ID,
				'title'  => '' !== $row->post_title ? (string) $row->post_title : __( '(no title)', 'kwazi' ),
				'status' => (string) $row->post_status,
				'url'    => is_post_type_viewable( (string) $row->post_type ) ? (string) get_permalink( (int) $row->ID ) : null,
				// Published is not public: synced patterns, templates and other plugins' internal types are published too.
				'public' => is_post_publicly_viewable( (int) $row->ID ),
			);
			foreach ( array_unique( $ids ) as $form_id ) {
				$out[ $form_id ][] = $page;
			}
		}//end foreach
		foreach ( self::widget_areas() as $area ) {
			foreach ( array_unique( self::form_ids( $area['content'] ) ) as $form_id ) {
				$out[ $form_id ][] = $area['page'];
			}
		}
		set_transient( self::USAGE_CACHE, $out, DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * Pages, posts, synced patterns and templates with the booking widget (block or shortcode).
	 * Cached like usages() until a post changes.
	 *
	 * @return array<int, array{id: int, title: string, status: string, url: string|null, public: bool}>
	 */
	public function booking_pages(): array {
		$cached = get_transient( self::BOOKING_CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live content, read for the team only.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_status, post_type FROM %i
				WHERE post_status IN ('publish', 'future', 'draft', 'pending', 'private')
				AND post_type NOT IN ('revision', 'kwazi_form')
				AND ( post_content LIKE %s OR post_content LIKE %s )
				ORDER BY post_title",
				$wpdb->posts,
				'%' . $wpdb->esc_like( '<!-- wp:kwazi/booking' ) . '%',
				'%' . $wpdb->esc_like( '[kwazi_booking' ) . '%'
			)
		);
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'id'     => (int) $row->ID,
				'title'  => '' !== $row->post_title ? (string) $row->post_title : __( '(no title)', 'kwazi' ),
				'status' => (string) $row->post_status,
				'url'    => is_post_type_viewable( (string) $row->post_type ) ? (string) get_permalink( (int) $row->ID ) : null,
				'public' => is_post_publicly_viewable( (int) $row->ID ),
			);
		}
		foreach ( self::widget_areas() as $area ) {
			if ( str_contains( $area['content'], '<!-- wp:kwazi/booking' ) || str_contains( $area['content'], '[kwazi_booking' ) ) {
				$out[] = $area['page'];
			}
		}
		set_transient( self::BOOKING_CACHE, $out, DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * Form ids in content: the form block and the shortcode.
	 *
	 * @param string $content Post or widget content.
	 * @return int[]
	 */
	private static function form_ids( string $content ): array {
		$ids = array();
		preg_match_all( '#<!--\s+wp:kwazi/form\s+(\{.*?\})\s*/?-->#s', $content, $blocks );
		foreach ( $blocks[1] as $json ) {
			$attributes = json_decode( $json, true );
			if ( is_array( $attributes ) && is_int( $attributes['id'] ?? null ) ) {
				$ids[] = $attributes['id'];
			}
		}
		preg_match_all( '/\[kwazi_form\s[^\]]*?\bid\s*=\s*["\']?(\d+)/', $content, $codes );
		return array_merge( $ids, array_map( 'intval', $codes[1] ) );
	}

	/**
	 * Active widget areas of a classic theme with the content of their block, text and HTML widgets,
	 * each as a "page" for the used-on list (id 0: widgets have no post; no edit link). Inactive
	 * widgets are not on the site.
	 *
	 * @return array<int, array{content: string, page: array{id: int, title: string, status: string, url: null, public: bool}}>
	 */
	private static function widget_areas(): array {
		global $wp_registered_sidebars;
		$out = array();
		foreach ( (array) get_option( 'sidebars_widgets', array() ) as $area => $widgets ) {
			if ( ! is_array( $widgets ) || 'wp_inactive_widgets' === $area || str_starts_with( (string) $area, 'orphaned_widgets' ) ) {
				continue;
			}
			$content = '';
			foreach ( $widgets as $widget ) {
				if ( 1 !== preg_match( '/^(block|text|custom_html)-(\d+)$/', (string) $widget, $m ) ) {
					continue;
				}
				$instance = ( (array) get_option( 'widget_' . $m[1], array() ) )[ (int) $m[2] ] ?? array();
				$content .= "\n" . (string) ( $instance['content'] ?? $instance['text'] ?? '' );
			}
			if ( '' === trim( $content ) ) {
				continue;
			}
			$out[] = array(
				'content' => $content,
				'page'    => array(
					'id'     => 0,
					/* translators: %s: name of a widget area, e.g. Footer */
					'title'  => sprintf( __( 'Widgets: %s', 'kwazi' ), (string) ( $wp_registered_sidebars[ $area ]['name'] ?? $area ) ),
					'status' => 'publish',
					'url'    => null,
					'public' => true,
				),
			);
		}//end foreach
		return $out;
	}
}
