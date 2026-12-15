<?php
/**
 * Kwazi in Tools → Export/Erase Personal Data. WordPress checks the rights and the confirmation
 * by the person; Kwazi acts as the system on a confirmed request.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Privacy\PrivacyService;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Infrastructure\WordPress\Frontend\FormLabels;
use Kwazi\Infrastructure\WordPress\Persistence\WpFormRepository;
use Kwazi\Infrastructure\WordPress\Rest\Json;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Personal data exporter and eraser.
 */
final class WpPrivacy {

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		add_action( 'admin_init', array( self::class, 'policy' ) );
	}

	/**
	 * A suggested text for the privacy policy of the site (Settings → Privacy → Policy Guide), true to
	 * what Kwazi does. Fase 7.
	 */
	public static function policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$paragraphs = array(
			__( 'This website uses Kwazi to keep track of contacts, form submissions and appointments.', 'kwazi' ),
			__( 'What we keep: when you send a form or book an appointment, we keep your name, email address and phone number, the answers you gave, the appointment, and whether you agreed to receive marketing emails, with the date and the text you agreed to. We keep a timeline of what happened (for example a booking or a change) and a log of who in our team changed or exported data.', 'kwazi' ),
			__( 'Why: to answer your question, to manage your appointment and to send you the emails that go with it (confirmation, reminder, changes). Marketing emails only after you confirm by email; you can unsubscribe with the link in every such email.', 'kwazi' ),
			__( 'Your IP address is not stored as such: only a coded value that can\'t be read back, to stop spam and abuse. Messages recognised as spam are deleted after 30 days.', 'kwazi' ),
			__( 'How long: until you ask us to delete your data or we delete it ourselves. A deleted contact can be restored for 30 days, then it is gone. The log of who changed data is kept for one year, the log of messages sent to connected apps (webhooks) for 30 days.', 'kwazi' ),
			__( 'Who receives it: the data stays on this website. It only goes to another service when we connected one (for example our email tool or our accounting through a webhook); then only the data needed for that.', 'kwazi' ),
			__( 'Your rights: you can ask which data we keep about you, and ask us to correct or delete it.', 'kwazi' ),
		);
		if ( ( new WpGeneralSettings() )->attribution()['enabled'] ) {
			array_splice(
				$paragraphs,
				4,
				0,
				array( __( 'How you found us: only when you allow it in the cookie settings, a cookie (kwazi_attr, 90 days) remembers how you found this website the first and the last time, for example a link of a campaign, an ad, a search engine or another website, with the page you arrived on. When you send a form or book, we keep that with your details, so we know which of our channels work. For this we keep only the source, the campaign and the path of that page.', 'kwazi' ) )
			);
		}
		if ( ( new Telemetry\WpTelemetry() )->settings()['stats'] ) {
			// Right after "Who receives it", before "Your rights": the statistics hold nothing about visitors.
			array_splice(
				$paragraphs,
				count( $paragraphs ) - 1,
				0,
				array( __( 'We share anonymous usage statistics of this website with the maker of Kwazi (kwazi.eu): once a week the versions of the software, which parts we use and counts in ranges. These statistics hold only numbers about the website itself; your data stays on this website.', 'kwazi' ) )
			);
		}
		wp_add_privacy_policy_content( 'Kwazi', wp_kses_post( '<p>' . implode( '</p><p>', array_map( 'esc_html', $paragraphs ) ) . '</p>' ) );
	}

	/**
	 * Adds the Kwazi exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function exporters( array $exporters ): array {
		$exporters['kwazi'] = array(
			'exporter_friendly_name' => __( 'Kwazi contacts', 'kwazi' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Adds the Kwazi eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function erasers( array $erasers ): array {
		$erasers['kwazi'] = array(
			'eraser_friendly_name' => __( 'Kwazi contacts', 'kwazi' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exporter callback. Everything fits on page 1: one email address is at most one contact.
	 *
	 * @param string $email Email address.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( string $email ): array {
		$data = self::privacy()->export( self::actor(), $email );
		if ( null === $data ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$data = Json::personal_data( $data );
		return array(
			'data' => self::items( $data ),
			'done' => true,
		);
	}

	/**
	 * One touch on one line, for the export: source / medium, then the other values that are set.
	 *
	 * @param array<string, string>|null $touch Touch as Touch::to_array().
	 */
	private static function touch( ?array $touch ): string {
		if ( null === $touch ) {
			return '';
		}
		$parts = array( $touch['source'] . ' / ' . $touch['medium'] );
		foreach ( array( 'campaign', 'content', 'term', 'click', 'landing_path', 'referrer_domain', 'at' ) as $key ) {
			if ( '' !== $touch[ $key ] ) {
				$parts[] = $key . ': ' . $touch[ $key ];
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * Export items of one contact.
	 *
	 * @param array<string, mixed> $data Personal data of the contact, as Json::personal_data().
	 * @return array<int, array<string, mixed>>
	 */
	private static function items( array $data ): array {
		$contact = $data['contact'];
		// Without a contact (submissions of a form that makes none) the items need another id prefix.
		$prefix = null === $contact ? 'kwazi-person' : $contact['id'];
		$items  = array();
		if ( null !== $contact ) {
			$items[] = self::item(
				'kwazi-contact',
				__( 'Contact', 'kwazi' ),
				$contact['id'],
				self::without_collisions(
					array(
						__( 'First name', 'kwazi' ) => $contact['first_name'],
						__( 'Last name', 'kwazi' )  => $contact['last_name'],
						__( 'Email', 'kwazi' )      => $contact['email'],
						__( 'Phone', 'kwazi' )      => $contact['phone'],
						__( 'Status', 'kwazi' )     => $contact['status'],
						__( 'Marketing', 'kwazi' )  => $contact['marketing'],
						__( 'Source', 'kwazi' )     => $contact['source'],
						__( 'Tags', 'kwazi' )       => implode( ', ', $contact['tags'] ),
					),
					(array) $contact['fields'],
					array(
						__( 'First source', 'kwazi' ) => self::touch( $contact['attribution']['first'] ?? null ),
						__( 'Last source', 'kwazi' )  => self::touch( $contact['attribution']['last'] ?? null ),
						__( 'Created at', 'kwazi' )   => $contact['created_at'],
						__( 'Updated at', 'kwazi' )   => $contact['updated_at'],
						__( 'In the trash since', 'kwazi' ) => $contact['deleted_at'],
					)
				)
			);
		}//end if
		foreach ( $data['organizations'] as $index => $organization ) {
			$items[] = self::item(
				'kwazi-organizations',
				__( 'Organizations', 'kwazi' ),
				$prefix . '-organization-' . $index,
				array(
					__( 'Organization', 'kwazi' ) => $organization['name'],
					__( 'Job title', 'kwazi' )    => $organization['role'],
				)
			);
		}
		foreach ( $data['activities'] as $index => $activity ) {
			$items[] = self::item(
				'kwazi-activities',
				__( 'Timeline', 'kwazi' ),
				$prefix . '-activity-' . $index,
				array(
					__( 'Type', 'kwazi' )    => $activity['type'],
					__( 'Subject', 'kwazi' ) => $activity['subject'],
					__( 'Text', 'kwazi' )    => $activity['body'],
					__( 'Details', 'kwazi' ) => array() === $activity['details'] ? '' : (string) wp_json_encode( $activity['details'] ),
					__( 'Channel', 'kwazi' ) => $activity['channel'],
					__( 'Date', 'kwazi' )    => $activity['created_at'],
				)
			);
		}
		foreach ( $data['consents'] as $index => $consent ) {
			$items[] = self::item(
				'kwazi-consents',
				__( 'Consents', 'kwazi' ),
				$prefix . '-consent-' . $index,
				array(
					__( 'Purpose', 'kwazi' ) => $consent['purpose'],
					__( 'Given', 'kwazi' )   => $consent['granted'] ? __( 'Yes', 'kwazi' ) : __( 'No', 'kwazi' ),
					__( 'Email address confirmed', 'kwazi' ) => $consent['verified'] ? __( 'Yes', 'kwazi' ) : __( 'No', 'kwazi' ),
					__( 'Text', 'kwazi' )    => $consent['text'],
					__( 'Date', 'kwazi' )    => $consent['created_at'],
				)
			);
		}
		$forms = new WpFormRepository();
		foreach ( $data['submissions'] as $index => $submission ) {
			// The questions of the form; the technical keys when the form is gone.
			$form   = $forms->by_id( (int) $submission['form_id'] );
			$labels = null === $form ? array() : FormLabels::of( $form );
			// A question may be labelled like a fixed column (Date, Form): it gets its key, never dropped.
			$values = array(
				__( 'Form', 'kwazi' )   => $submission['form'],
				__( 'Page', 'kwazi' )   => $submission['page'],
				__( 'Source', 'kwazi' ) => self::touch( $submission['source'] ?? null ),
				__( 'Date', 'kwazi' )   => $submission['created_at'],
			);
			foreach ( $submission['values'] as $key => $value ) {
				$name = $labels[ $key ] ?? (string) $key;
				$name = isset( $values[ $name ] ) ? $name . ' (' . $key . ')' : $name;

				$values[ $name ] = is_array( $value ) ? implode( ', ', $value ) : $value;
			}
			$items[] = self::item(
				'kwazi-submissions',
				__( 'Form submissions', 'kwazi' ),
				$prefix . '-submission-' . $index,
				$values
			);
		}//end foreach
		foreach ( $data['appointments'] as $index => $appointment ) {
			$items[] = self::item(
				'kwazi-appointments',
				__( 'Appointments', 'kwazi' ),
				$prefix . '-appointment-' . $index,
				array(
					__( 'Service', 'kwazi' )  => $appointment['service'],
					__( 'Starts', 'kwazi' )   => $appointment['starts_at'],
					__( 'Ends', 'kwazi' )     => $appointment['ends_at'],
					__( 'Status', 'kwazi' )   => $appointment['status'],
					__( 'Location', 'kwazi' ) => $appointment['location'],
					__( 'Notes', 'kwazi' )    => $appointment['notes'],
					__( 'Booked', 'kwazi' )   => $appointment['created_at'],
				)
			);
		}
		return $items;
	}

	/**
	 * Eraser callback.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( string $email ): array {
		$removed = self::privacy()->erase( self::actor(), $email );
		return array(
			'items_removed'  => $removed,
			// What stays and why, for the admin to pass on (#22).
			'items_retained' => $removed,
			'messages'       => $removed ? array( __( 'Kwazi keeps the email address only as a code that can\'t be read back, so this person never gets marketing again, and an anonymous note that their data was erased.', 'kwazi' ) ) : array(),
			'done'           => true,
		);
	}

	/**
	 * Merges label => value lists; a label already taken gets " (2)", so no value is overwritten.
	 *
	 * @param array<string, mixed> ...$lists Lists, in order.
	 * @return array<string, mixed>
	 */
	private static function without_collisions( array ...$lists ): array {
		$all = array();
		foreach ( $lists as $list ) {
			foreach ( $list as $label => $value ) {
				$name = (string) $label;
				$n    = 2;
				while ( array_key_exists( $name, $all ) ) {
					$name = $label . ' (' . $n . ')';
					++$n;
				}
				$all[ $name ] = $value;
			}
		}
		return $all;
	}

	/**
	 * One export item; empty values are left out.
	 *
	 * @param string               $group_id    Group id.
	 * @param string               $group_label Group label.
	 * @param string               $item_id     Item id.
	 * @param array<string, mixed> $values      Label => value.
	 * @return array<string, mixed>
	 */
	private static function item( string $group_id, string $group_label, string $item_id, array $values ): array {
		$data = array();
		foreach ( $values as $name => $value ) {
			if ( null !== $value && '' !== $value ) {
				$data[] = array(
					'name'  => (string) $name,
					'value' => (string) $value,
				);
			}
		}
		return array(
			'group_id'    => $group_id,
			'group_label' => $group_label,
			'item_id'     => $item_id,
			'data'        => $data,
		);
	}

	/**
	 * Actor for a confirmed request handled in Tools.
	 */
	private static function actor(): Actor {
		return Actor::system( 'system', __( 'Personal data request', 'kwazi' ) );
	}

	/**
	 * Privacy service.
	 */
	private static function privacy(): PrivacyService {
		return Plugin::services()->privacy();
	}
}
