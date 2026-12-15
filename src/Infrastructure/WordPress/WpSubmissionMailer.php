<?php
/**
 * The mail to the team about a new submission, sent with wp_mail() as plain text.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Form\Form;
use Kwazi\Domain\Submission\Submission;
use Kwazi\Domain\Submission\SubmissionMailer;
use Kwazi\Infrastructure\WordPress\Frontend\FormLabels;
use Kwazi\Infrastructure\WordPress\Portal\Portal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress implementation of the SubmissionMailer port.
 */
final class WpSubmissionMailer implements SubmissionMailer {

	/**
	 * Mails "label: value" per answer in the order of the form, the ticked consents, what happened
	 * to the contact and a link to the app, in the Kwazi layout. Everything typed is escaped there
	 * and stays as typed in the plain-text version.
	 *
	 * @param string[]    $emails        Addresses from the form settings.
	 * @param int|null    $owner_user_id Owner of the contact, or null.
	 * @param Form        $form          Form.
	 * @param Submission  $submission    Processed submission.
	 * @param string|null $reply_to      Validated address of the visitor.
	 * @return bool Whether wp_mail() accepted it.
	 */
	public function notify( array $emails, ?int $owner_user_id, Form $form, Submission $submission, ?string $reply_to ): bool {
		$owner = null === $owner_user_id ? false : get_userdata( $owner_user_id );
		if ( false !== $owner && '' !== $owner->user_email ) {
			$emails[] = $owner->user_email;
		}
		$emails = array_values( array_unique( array_map( 'strtolower', $emails ) ) );
		if ( array() === $emails ) {
			return false;
		}

		$labels   = FormLabels::of( $form );
		$answers  = array();
		$consents = array();
		foreach ( $labels as $key => $label ) {
			if ( ! isset( $submission->data[ $key ] ) ) {
				continue;
			}
			$value = implode( ', ', (array) $submission->data[ $key ] );
			if ( str_starts_with( $key, 'consent.' ) ) {
				$consents[] = '- ' . $value;
			} else {
				$answers[] = $label . ': ' . $value;
			}
		}

		$name = trim( implode( ' ', array_filter( array( $submission->data['contact.first_name'] ?? '', $submission->data['contact.last_name'] ?? '' ), 'is_string' ) ) );
		$name = '' !== $name ? $name : (string) ( $submission->data['contact.email'] ?? __( 'no name', 'kwazi' ) );
		/* translators: 1: form name, 2: name of the person */
		$subject = sprintf( __( 'New submission: %1$s — %2$s', 'kwazi' ), $form->name, $name );

		$blocks = array(
			sprintf(
				/* translators: %s: form name */
				__( 'A new submission came in through the form "%s".', 'kwazi' ),
				$form->name
			),
			implode( "\n", $answers ),
		);
		if ( array() !== $consents ) {
			$blocks[] = __( 'Consents:', 'kwazi' ) . "\n" . implode( "\n", $consents );
		}
		$blocks[] = __( 'Result:', 'kwazi' ) . ' ' . $this->result( (string) $submission->result );
		$blocks[] = array(
			'button' => __( 'View it in Kwazi', 'kwazi' ),
			'url'    => Portal::link( 'forms/' . $form->id . '/submissions' ),
		);

		$headers = null !== $reply_to && is_email( $reply_to ) ? array( 'Reply-To: ' . $reply_to ) : array();
		return MailLayout::send( $emails, $subject, $blocks, array(), $headers );
	}

	/**
	 * What happened to the contact.
	 *
	 * @param string $result Result of the submission.
	 */
	private function result( string $result ): string {
		return match ( $result ) {
			'created' => __( 'New contact', 'kwazi' ),
			'matched' => __( 'Linked to an existing contact', 'kwazi' ),
			'no_contact' => __( 'No contact (no email or phone)', 'kwazi' ),
			default => __( 'Could not be processed; see Kwazi', 'kwazi' ),
		};
	}
}
