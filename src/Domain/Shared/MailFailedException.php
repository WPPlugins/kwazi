<?php
/**
 * A mail could not be handed to the mail system.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mail failed.
 */
final class MailFailedException extends KwaziException {

	/**
	 * Throws: nothing was sent.
	 *
	 * @throws self Always.
	 */
	public static function raise(): never {
		throw new self( 'The email could not be sent.' );
	}

	/**
	 * Stable error code.
	 */
	public function error_code(): string {
		return 'kwazi_mail_failed';
	}
}
