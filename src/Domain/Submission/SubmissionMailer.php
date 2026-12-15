<?php
/**
 * Port for the mail to the team about a new submission.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Submission;

use Kwazi\Domain\Form\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends the notification mail.
 */
interface SubmissionMailer {

	/**
	 * Mails the answers to the team. Recipients come only from the form settings and the
	 * contact's owner, never from the submission.
	 *
	 * @param string[]    $emails        Addresses from the form settings.
	 * @param int|null    $owner_user_id Owner of the contact (a team member), or null.
	 * @param Form        $form          Form.
	 * @param Submission  $submission    Processed submission.
	 * @param string|null $reply_to      Validated address of the visitor, for Reply-To only.
	 * @return bool Whether the mail system accepted the mail.
	 */
	public function notify( array $emails, ?int $owner_user_id, Form $form, Submission $submission, ?string $reply_to ): bool;
}
