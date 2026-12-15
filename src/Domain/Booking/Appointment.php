<?php
/**
 * An appointment. Times in UTC; name, buffers and place are a snapshot of the service at booking,
 * so a later change of the service never moves or rewrites what was booked.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Appointment entity.
 */
final class Appointment {

	public const STATUSES = array( 'pending', 'confirmed', 'declined', 'cancelled', 'completed', 'no_show', 'pending_payment' );

	/**
	 * Statuses that keep a time taken.
	 */
	public const BUSY = array( 'pending', 'confirmed', 'pending_payment' );

	public ?int $id                  = null;
	public string $uuid              = '';
	public int $contact_id           = 0;
	public int $service_id           = 0;
	public string $service_uuid      = '';
	public string $service_name      = '';
	public int $staff_user_id        = 0;
	public string $starts_at         = '';
	public string $ends_at           = '';
	public int $buffer_before        = 0;
	public int $buffer_after         = 0;
	public string $status            = 'pending';
	public ?string $hold_expires_at  = null;
	public string $notes             = '';
	public string $location_type     = 'in_person';
	public string $location_snapshot = '';
	public string $meeting_url       = '';

	/**
	 * Longest meeting link: the size of its column (security review 2026-10-29).
	 */
	public const MEETING_URL_MAX      = 500;
	public ?string $manage_token_hash = null;
	public string $source             = '';
	public ?int $submission_id        = null;
	public ?string $submission_uuid   = null;
	public ?string $cancel_reason     = null;
	public ?string $cancelled_at      = null;
	public ?string $reminder_sent_at  = null;

	/**
	 * SEQUENCE of the calendar invite: one more with every saved change (B14).
	 *
	 * @var int
	 */
	public int $ics_sequence  = 0;
	public string $created_at = '';
	public string $updated_at = '';

	/**
	 * Public id and name of the contact, set for readers who may see them.
	 *
	 * @var array{id: string, name: string, email: string|null, phone: string}|null
	 */
	public ?array $contact = null;
}
