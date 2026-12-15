<?php
/**
 * The double opt-in mail, sent with wp_mail() (transactional, B8).
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Marketing\MarketingMailer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress implementation of the MarketingMailer port.
 */
final class WpMarketingMailer implements MarketingMailer {

	/**
	 * Mails the confirmation link and the unsubscribe link, as plain text. Nothing a visitor typed goes
	 * into the mail (not even the name): a public form decides the recipient, so the mail must never
	 * carry text of their choosing (phishing from the site's own domain).
	 *
	 * @param Contact $contact           Contact with an email address.
	 * @param string  $confirm_token     Single-use confirmation token.
	 * @param string  $unsubscribe_token Signed unsubscribe token.
	 * @return bool Whether wp_mail() accepted it.
	 */
	public function send_confirmation( Contact $contact, string $confirm_token, string $unsubscribe_token ): bool {
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name */
		$subject = sprintf( __( 'Please confirm your subscription to %s', 'kwazi' ), $site );
		$blocks  = array(
			__( 'Hello,', 'kwazi' ),
			/* translators: %s: site name */
			sprintf( __( 'Please confirm that you want to receive news and offers from %s.', 'kwazi' ), $site ),
			array(
				'button' => __( 'Confirm my subscription', 'kwazi' ),
				'url'    => MarketingPages::url( 'confirm', $confirm_token ),
			),
			/* translators: %d: number of days */
			array( 'small' => sprintf( __( 'This link is valid for %d days. If you did not ask for this, ignore this email: you will not be subscribed.', 'kwazi' ), 7 ) ),
			array(
				'small' => __( 'Don’t want any marketing from us?', 'kwazi' ),
				'link'  => __( 'Unsubscribe', 'kwazi' ),
				'url'   => MarketingPages::url( 'unsubscribe', $unsubscribe_token ),
			),
		);
		return MailLayout::send( (string) $contact->email, $subject, $blocks, array(), array(), null, true );
	}
}
