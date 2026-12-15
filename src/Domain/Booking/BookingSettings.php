<?php
/**
 * Booking settings of the site, with their defaults.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Grid of start times, the default notice and horizon for services that set none, how long
 * before the start a visitor may still cancel or move (or not online at all), the form for the
 * details step, the terms above the book button and the mode of new services.
 */
final class BookingSettings {

	/**
	 * Settings.
	 *
	 * @param int      $slot_step           Minutes between start times; 0 = the length of the service.
	 * @param int      $min_notice_min      Default earliest start for visitors: now plus this.
	 * @param int      $max_advance_days    Default latest start for visitors.
	 * @param int      $cancel_notice_hours Visitors cancel or move until this many hours before the start.
	 * @param string   $late_cancel_text    Shown when that is too late (empty = a standard text).
	 * @param int|null $form_id             Default form for the details step.
	 * @param bool     $reminder_enabled    Send a reminder email before confirmed appointments.
	 * @param int      $reminder_hours      How many hours before the start.
	 * @param string   $terms_text          Plain text above the book button (empty = none).
	 * @param string   $default_confirmation auto or review, for a new service that sets none.
	 * @param bool     $client_changes      Visitors may cancel and move online with their link.
	 * @param int      $max_open_bookings   Upcoming appointments one contact can book online; 0 = no maximum.
	 */
	public function __construct(
		public readonly int $slot_step = 15,
		public readonly int $min_notice_min = 120,
		public readonly int $max_advance_days = 60,
		public readonly int $cancel_notice_hours = 24,
		public readonly string $late_cancel_text = '',
		public readonly ?int $form_id = null,
		public readonly bool $reminder_enabled = true,
		public readonly int $reminder_hours = 24,
		public readonly string $terms_text = '',
		public readonly string $default_confirmation = 'auto',
		public readonly bool $client_changes = true,
		public readonly int $max_open_bookings = 3
	) {
	}

	/**
	 * From the stored option, falling back to the defaults for anything missing or out of range.
	 *
	 * @param mixed $stored Option value.
	 */
	public static function from( mixed $stored ): self {
		$stored = is_array( $stored ) ? $stored : array();
		$int    = static fn( string $key, int $min, int $max, int $fallback ) => isset( $stored[ $key ] ) && is_numeric( $stored[ $key ] ) && (int) $stored[ $key ] >= $min && (int) $stored[ $key ] <= $max ? (int) $stored[ $key ] : $fallback;
		$form   = $int( 'form_id', 1, PHP_INT_MAX, 0 );
		return new self(
			$int( 'slot_step', 0, 240, 15 ),
			$int( 'min_notice_min', 0, 43200, 120 ),
			$int( 'max_advance_days', 1, 730, 60 ),
			$int( 'cancel_notice_hours', 0, 720, 24 ),
			is_string( $stored['late_cancel_text'] ?? null ) ? $stored['late_cancel_text'] : '',
			0 === $form ? null : $form,
			! isset( $stored['reminder_enabled'] ) || (bool) $stored['reminder_enabled'],
			$int( 'reminder_hours', 1, 168, 24 ),
			is_string( $stored['terms_text'] ?? null ) ? $stored['terms_text'] : '',
			'review' === ( $stored['default_confirmation'] ?? null ) ? 'review' : 'auto',
			! isset( $stored['client_changes'] ) || (bool) $stored['client_changes'],
			$int( 'max_open_bookings', 0, 50, 3 )
		);
	}

	/**
	 * As stored.
	 *
	 * @return array{slot_step: int, min_notice_min: int, max_advance_days: int, cancel_notice_hours: int, late_cancel_text: string, form_id: int|null, reminder_enabled: bool, reminder_hours: int, terms_text: string, default_confirmation: string, client_changes: bool, max_open_bookings: int}
	 */
	public function to_array(): array {
		return array(
			'slot_step'            => $this->slot_step,
			'min_notice_min'       => $this->min_notice_min,
			'max_advance_days'     => $this->max_advance_days,
			'cancel_notice_hours'  => $this->cancel_notice_hours,
			'late_cancel_text'     => $this->late_cancel_text,
			'form_id'              => $this->form_id,
			'reminder_enabled'     => $this->reminder_enabled,
			'reminder_hours'       => $this->reminder_hours,
			'terms_text'           => $this->terms_text,
			'default_confirmation' => $this->default_confirmation,
			'client_changes'       => $this->client_changes,
			'max_open_bookings'    => $this->max_open_bookings,
		);
	}
}
