<?php
/**
 * The page behind the manage link in booking mails, in the theme. Opening it only shows the
 * appointment; the cancel button POSTs (mail scanners open links, they do not press buttons).
 * Moving needs JavaScript: booking.js picks a new time and calls the public REST route.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Domain\Booking\Appointment;
use Kwazi\Domain\Shared\KwaziException;
use Kwazi\Infrastructure\WordPress\Frontend\BookingWidget;
use Kwazi\Infrastructure\WordPress\Rest\Rest;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ?kwazi_booking=manage&token=… on the home URL.
 */
final class BookingPages {

	/**
	 * Cookie that holds the manage token while the page is open.
	 */
	private const COOKIE = 'kwazi_booking_token';

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'serve' ) );
	}

	/**
	 * Link to the manage page.
	 *
	 * @param string $token Manage token.
	 */
	public static function url( string $token ): string {
		return add_query_arg(
			array(
				'kwazi_booking' => 'manage',
				'token'         => rawurlencode( $token ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Shows the page when the query asks for it.
	 */
	public static function serve(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- The query only routes and shows; a post acts only after LinkToken::submitted() verified its nonce and token.
		if ( ! isset( $_GET['kwazi_booking'] ) || 'manage' !== sanitize_key( wp_unslash( $_GET['kwazi_booking'] ) ) || ! AppGate::on( 'booking' ) ) {
			return;
		}
		nocache_headers();
		// The token leaves the address before the theme's (analytics) scripts can see it.
		$clean = LinkToken::redirect( self::COOKIE );
		if ( null !== $clean ) {
			wp_safe_redirect( $clean, 303 );
			exit;
		}
		// Only a post with the token and its nonce acts (LinkToken::submitted()); anything else shows the page.
		$post   = LinkToken::submitted();
		$token  = LinkToken::read( self::COOKIE );
		$action = $post && isset( $_POST['kwazi_action'] ) ? sanitize_key( wp_unslash( $_POST['kwazi_action'] ) ) : '';
		// After a move with JavaScript the page reloads with kwazi_done=moved: only a message, no action.
		if ( ! $post && isset( $_GET['kwazi_done'] ) && 'moved' === sanitize_key( wp_unslash( $_GET['kwazi_done'] ) ) ) {
			$action = 'moved';
		}
		// phpcs:enable
		// A token is 64 hexadecimal characters; anything else is never looked up nor shown again.
		$token = 1 === preg_match( '/^[0-9a-f]{64}$/', $token ) ? $token : '';

		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		$html = PublicRateLimit::allow( 'booking_manage' )
			? LinkToken::refused_notice() . self::render( $token, $action )
			: '<p>' . esc_html__( 'Too many attempts. Please try again in a few minutes.', 'kwazi' ) . '</p>';
		status_header( 200 );
		MarketingPages::document( $html, __( 'Your appointment', 'kwazi' ) );
		exit;
	}

	/**
	 * Page content.
	 *
	 * @param string $token  Token from the link.
	 * @param string $action '' to show, cancel after the button, moved after a move (message only).
	 */
	public static function render( string $token, string $action ): string {
		// One Kwazi card in the style of the site; the content has its own title.
		return MarketingPages::card( null, self::content( $token, $action ) );
	}

	/**
	 * What the card shows.
	 *
	 * @param string $token  Token from the link.
	 * @param string $action '' to show, cancel after the button, moved after a move (message only).
	 */
	private static function content( string $token, string $action ): string {
		$booking  = Plugin::services()->public_booking();
		$business = Plugin::services()->booking_setup()->business();
		$done     = '';
		try {
			if ( 'cancel' === $action ) {
				try {
					$view = $booking->cancel( $token );
					$done = __( 'Your appointment is cancelled. You will get an email to confirm it.', 'kwazi' );
				} catch ( \Kwazi\Domain\Shared\ValidationException $e ) {
					// Already cancelled or too late: show the appointment as it is.
					$view = $booking->manage( $token );
				}
			} else {
				$view = $booking->manage( $token );
				if ( 'moved' === $action ) {
					$done = 'pending' === $view['appointment']->status
						? __( 'Your new time was sent as a request. You will get an email as soon as it is confirmed.', 'kwazi' )
						: __( 'Your appointment was moved. You will get an email with the new time.', 'kwazi' );
				}
			}
		} catch ( KwaziException $e ) {
			return '<h1>' . esc_html__( 'Your appointment', 'kwazi' ) . '</h1>'
				. '<p>' . esc_html__( 'This link is not valid, or the appointment is over.', 'kwazi' ) . '</p>'
				. BookingWidget::contact( $business, __( 'Questions? Contact us:', 'kwazi' ) );
		}//end try

		$appointment = $view['appointment'];
		$html        = '<h1>' . esc_html__( 'Your appointment', 'kwazi' ) . '</h1>';
		if ( '' !== $done ) {
			$html .= '<p class="kwazi-booking__done" role="status">' . esc_html( $done ) . '</p>';
		}
		$html .= '<p class="kwazi-booking__status">' . esc_html( self::status( $appointment ) ) . '</p>'
			. '<dl class="kwazi-booking__summary">'
			. self::row( __( 'What', 'kwazi' ), $appointment->service_name )
			. self::row( __( 'When', 'kwazi' ), self::when( $appointment ) )
			. ( '' !== $view['staff_name'] ? self::row( __( 'With', 'kwazi' ), $view['staff_name'] ) : '' )
			. self::place( $appointment, $business )
			. '</dl>'
			. self::calendar( $appointment, $business );

		if ( $view['can_change'] ) {
			$html .= '<p>' . esc_html(
				sprintf(
					$view['can_move']
						/* translators: %s: date and time */
						? __( 'You can cancel or move this appointment until %s.', 'kwazi' )
						/* translators: %s: date and time */
						: __( 'You can cancel this appointment until %s. To choose another time, please contact us.', 'kwazi' ),
					wp_date( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'H:i' ), $view['change_until'] )
				)
			) . '</p>'
				. ( $view['can_move'] ? self::move( $appointment, $token ) : '' )
				. '<form method="post" class="kwazi-booking__cancel" action="' . esc_attr( esc_url_raw( add_query_arg( 'k', LinkToken::key( $token ), add_query_arg( 'kwazi_booking', 'manage', home_url( '/' ) ) ) ) ) . '">'
				. LinkToken::fields( $token )
				. '<input type="hidden" name="kwazi_action" value="cancel">'
				. '<p><button type="submit" class="kwazi-booking__secondary">' . esc_html__( 'Cancel appointment', 'kwazi' ) . '</button></p>'
				. '</form>';
		} elseif ( in_array( $appointment->status, Appointment::BUSY, true ) ) {
			$text  = '' !== $view['late_text'] ? $view['late_text'] : __( 'It is too late to cancel or move this appointment online. Please contact us.', 'kwazi' );
			$html .= '<p>' . nl2br( esc_html( $text ) ) . '</p>';
		}//end if
		return $html . BookingWidget::contact( $business, __( 'Questions? Contact us:', 'kwazi' ) );
	}

	/**
	 * The widget in "move" mode with the token of the link. Without JavaScript only its text shows.
	 *
	 * @param Appointment $appointment Appointment.
	 * @param string      $token       Token.
	 */
	private static function move( Appointment $appointment, string $token ): string {
		return BookingWidget::move_calendar(
			$appointment,
			array( 'token' => $token ),
			array(
				'move'       => rest_url( Rest::NAMESPACE . '/booking/manage/reschedule' ),
				'move_slots' => rest_url( Rest::NAMESPACE . '/booking/manage/slots' ),
			)
		);
	}

	/**
	 * "Add to calendar" for a confirmed appointment: a file to import (without the secret link) and
	 * a Google Calendar link, which only opens when the visitor clicks it.
	 *
	 * @param Appointment           $appointment Appointment.
	 * @param array<string, string> $business    Business details.
	 */
	private static function calendar( Appointment $appointment, array $business ): string {
		if ( 'confirmed' !== $appointment->status ) {
			return '';
		}
		$file   = ( new WpBookingMailer() )->calendar_file( $appointment, $business );
		$time   = static fn( string $utc ) => gmdate( 'Ymd\THis\Z', (int) strtotime( $utc . ' UTC' ) );
		$google = add_query_arg(
			array(
				'action' => 'TEMPLATE',
				'text'   => rawurlencode( $appointment->service_name . ' – ' . $business['name'] ),
				'dates'  => $time( $appointment->starts_at ) . '/' . $time( $appointment->ends_at ),
			),
			'https://calendar.google.com/calendar/render'
		);
		// Through the file link: a data: link did not survive wp_kses (the button did nothing).
		return '<p class="kwazi-booking__calendar">'
			. FileLink::html( $file, 'text/calendar', 'appointment.ics', __( 'Add to calendar (Apple, Outlook)', 'kwazi' ), 'wp-element-button' ) . ' '
			. '<a href="' . esc_url( $google ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Google Calendar', 'kwazi' ) . '</a>'
			. '</p>';
	}

	/**
	 * Status in words.
	 *
	 * @param Appointment $appointment Appointment.
	 */
	private static function status( Appointment $appointment ): string {
		return match ( $appointment->status ) {
			'confirmed' => __( 'Confirmed', 'kwazi' ),
			'pending' => __( 'Waiting for confirmation', 'kwazi' ),
			'cancelled' => __( 'Cancelled', 'kwazi' ),
			'declined' => __( 'This request was declined.', 'kwazi' ),
			default => __( 'This appointment can’t be changed anymore.', 'kwazi' ),
		};
	}

	/**
	 * Where, as the business set it; never the address a visitor typed (anyone could have typed it
	 * for this mail address); the meeting link only once confirmed.
	 *
	 * @param Appointment           $appointment Appointment.
	 * @param array<string, string> $business    Business details.
	 */
	private static function place( Appointment $appointment, array $business ): string {
		if ( 'online' === $appointment->location_type && 'confirmed' === $appointment->status && '' !== $appointment->meeting_url ) {
			return '<dt>' . esc_html__( 'Where', 'kwazi' ) . '</dt><dd><a href="' . esc_url( $appointment->meeting_url ) . '" rel="noopener noreferrer">' . esc_html( $appointment->meeting_url ) . '</a></dd>';
		}
		$text = match ( $appointment->location_type ) {
			'client' => __( 'At the address you gave', 'kwazi' ),
			'phone' => __( 'By phone: we will call you', 'kwazi' ),
			'online' => __( 'Online: you will get the link once it is confirmed', 'kwazi' ),
			default => '' !== $appointment->location_snapshot ? $appointment->location_snapshot : $business['address'],
		};
		return '' === $text ? '' : self::row( __( 'Where', 'kwazi' ), $text );
	}

	/**
	 * One line of the summary.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private static function row( string $label, string $value ): string {
		return '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
	}

	/**
	 * Day, date and time, with the time zone.
	 *
	 * @param Appointment $appointment Appointment.
	 */
	private static function when( Appointment $appointment ): string {
		$time = (string) get_option( 'time_format', 'H:i' );
		return wp_date( 'l ' . get_option( 'date_format', 'F j, Y' ) . ', ' . $time, (int) strtotime( $appointment->starts_at . ' UTC' ) )
			. '–' . wp_date( $time, (int) strtotime( $appointment->ends_at . ' UTC' ) )
			. ' (' . BookingWidget::timezone()['timezone_label'] . ')';
	}
}
