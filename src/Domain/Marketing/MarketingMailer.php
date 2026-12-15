<?php
/**
 * Port for the (transactional) confirmation mail.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Marketing;

use Kwazi\Domain\Contact\Contact;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends the double opt-in mail.
 */
interface MarketingMailer {

	/**
	 * Mails the contact a confirmation link, and a link to refuse all marketing.
	 *
	 * @param Contact $contact           Contact with an email address.
	 * @param string  $confirm_token     Single-use confirmation token.
	 * @param string  $unsubscribe_token Signed unsubscribe token.
	 * @return bool Whether the mail system accepted the mail.
	 */
	public function send_confirmation( Contact $contact, string $confirm_token, string $unsubscribe_token ): bool;
}
