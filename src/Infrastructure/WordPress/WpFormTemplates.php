<?php
/**
 * Sector-neutral ready-made forms, in the language of the site.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Form\FormTemplates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress implementation of the FormTemplates port (translated texts).
 */
final class WpFormTemplates implements FormTemplates {

	/**
	 * Contact, quote request, callback request, booking details and newsletter.
	 *
	 * @return array<string, array{name: string, description: string, definition: array<string, mixed>, fields: array<string, array{entity: string, label: string, type: string}>}>
	 */
	public function all(): array {
		$site    = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$message = array(
			'message' => array(
				'entity' => 'submission',
				'label'  => __( 'Message', 'kwazi' ),
				'type'   => 'long_text',
			),
		);
		$privacy = array(
			'type'     => 'consent',
			'purpose'  => 'privacy',
			/* translators: %s: site name */
			'text'     => sprintf( __( 'I agree that %s stores my details to handle my request.', 'kwazi' ), $site ),
			'required' => true,
			'link'     => 'privacy_policy',
		);
		$field   = static fn( string $target, array $extra = array() ) => array(
			'type'   => 'field',
			'target' => $target,
		) + $extra;

		$quote_name    = __( 'Quote request', 'kwazi' );
		$callback_name = __( 'Callback request', 'kwazi' );
		return array(
			'contact'    => array(
				'name'        => __( 'Contact', 'kwazi' ),
				'description' => __( 'Name, email, phone and a message.', 'kwazi' ),
				'fields'      => $message,
				'definition'  => array(
					'elements' => array(
						$field(
							'contact.first_name',
							array(
								'required' => true,
								'width'    => 50,
							)
						),
						$field( 'contact.last_name', array( 'width' => 50 ) ),
						$field( 'contact.email', array( 'required' => true ) ),
						$field( 'contact.phone' ),
						$field( 'submission.fields.{message}', array( 'required' => true ) ),
						$privacy,
					),
				),
			),
			'quote'      => array(
				'name'        => $quote_name,
				'description' => __( 'Contact details, organization and what someone needs.', 'kwazi' ),
				'fields'      => $message,
				'definition'  => array(
					'elements'     => array(
						$field(
							'contact.first_name',
							array(
								'required' => true,
								'width'    => 50,
							)
						),
						$field( 'contact.last_name', array( 'width' => 50 ) ),
						$field(
							'contact.email',
							array(
								'required' => true,
								'width'    => 50,
							)
						),
						$field( 'contact.phone', array( 'width' => 50 ) ),
						$field( 'organization.name' ),
						$field(
							'submission.fields.{message}',
							array(
								'label'    => __( 'What do you need?', 'kwazi' ),
								'required' => true,
							)
						),
						$privacy,
					),
					'submit_label' => __( 'Request a quote', 'kwazi' ),
					'new_contacts' => array( 'source' => $quote_name ),
				),
			),
			'callback'   => array(
				'name'        => $callback_name,
				'description' => __( 'Someone leaves a phone number and when to call.', 'kwazi' ),
				'fields'      => $message,
				'definition'  => array(
					'elements'     => array(
						$field( 'contact.first_name', array( 'required' => true ) ),
						$field( 'contact.phone', array( 'required' => true ) ),
						$field( 'submission.fields.{message}', array( 'label' => __( 'When can we call you?', 'kwazi' ) ) ),
						$privacy,
					),
					'submit_label' => __( 'Call me back', 'kwazi' ),
					'new_contacts' => array( 'source' => $callback_name ),
				),
			),
			'booking'    => array(
				'name'        => __( 'Booking details', 'kwazi' ),
				'description' => __( 'What visitors fill in when they book: name, email, phone and a comment.', 'kwazi' ),
				'fields'      => $message,
				'definition'  => array(
					'elements'     => array(
						$field(
							'contact.first_name',
							array(
								'required' => true,
								'width'    => 50,
							)
						),
						$field( 'contact.last_name', array( 'width' => 50 ) ),
						$field(
							'contact.email',
							array(
								'required' => true,
								'width'    => 50,
							)
						),
						$field( 'contact.phone', array( 'width' => 50 ) ),
						$field( 'submission.fields.{message}', array( 'label' => __( 'Comment', 'kwazi' ) ) ),
						$privacy,
					),
					'submit_label' => __( 'Book', 'kwazi' ),
					'new_contacts' => array( 'source' => __( 'Booking', 'kwazi' ) ),
				),
			),
			'newsletter' => array(
				'name'        => __( 'Newsletter', 'kwazi' ),
				'description' => __( 'Sign-up with confirmation by email.', 'kwazi' ),
				'fields'      => array(),
				'definition'  => array(
					'elements'          => array(
						$field( 'contact.first_name' ),
						$field( 'contact.email', array( 'required' => true ) ),
						array(
							'type'      => 'consent',
							'purpose'   => 'marketing',
							/* translators: %s: site name */
							'text'      => sprintf( __( 'I want to receive news and offers from %s by email.', 'kwazi' ), $site ),
							'required'  => true,
							'marketing' => true,
						),
					),
					'submit_label'      => __( 'Subscribe', 'kwazi' ),
					// Someone already subscribed gets no new mail: one text that fits both, so it does not tell who is on the list.
					'after_submit'      => array(
						'type'    => 'message',
						'message' => __( 'Thank you for subscribing! New on our list? Then you will get an email to confirm your subscription.', 'kwazi' ),
					),
				),
			),
		);
	}
}
