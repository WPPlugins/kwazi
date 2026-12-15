<?php
/**
 * The booking widget on the website: shortcode [kwazi_booking service="…" staff="…"], block
 * kwazi/booking and their assets. The server renders the services, the business contact details
 * (all a visitor sees without JavaScript) and the details form; booking.js does the steps.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Frontend;

use Kwazi\Domain\Booking\Appointment;
use Kwazi\Infrastructure\WordPress\AppGate;
use Kwazi\Infrastructure\WordPress\ClientContact;
use Kwazi\Infrastructure\WordPress\WpGeneralSettings;
use Kwazi\Infrastructure\WordPress\Portal\Portal;
use Kwazi\Domain\Shared\Capability;
use Kwazi\Infrastructure\WordPress\Rest\Json;
use Kwazi\Infrastructure\WordPress\Rest\Rest;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Booking widget.
 */
final class BookingWidget {

	/**
	 * Hooks into WordPress.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ) );
	}

	/**
	 * Assets, shortcode and block.
	 */
	public static function init(): void {
		$url = plugin_dir_url( KWAZI_FILE ) . 'assets/public/';
		wp_register_style( 'kwazi-booking', $url . 'booking.css', array( 'kwazi-form' ), KWAZI_VERSION );
		// Dates and times in the formats of Settings → General of WordPress (also used by the app).
		wp_register_script(
			'kwazi-date',
			$url . 'date.js',
			array(),
			KWAZI_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script(
			'kwazi-booking',
			$url . 'booking.js',
			array( 'kwazi-form', 'kwazi-date' ),
			KWAZI_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script( 'kwazi-booking-block', $url . 'booking-block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-api-fetch', 'wp-i18n' ), KWAZI_VERSION, true );
		wp_set_script_translations( 'kwazi-booking-block', 'kwazi' );

		add_shortcode( 'kwazi_booking', array( self::class, 'shortcode' ) );
		register_block_type(
			'kwazi/booking',
			array(
				'api_version'           => '3',
				'title'                 => __( 'Kwazi booking', 'kwazi' ),
				'category'              => 'widgets',
				'attributes'            => array(
					'service' => array(
						'type'    => 'string',
						'default' => '',
					),
					'staff'   => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
				'supports'              => array( 'html' => false ),
				'editor_script_handles' => array( 'kwazi-booking-block' ),
				'render_callback'       => static fn( array $attributes ) => self::render( (string) ( $attributes['service'] ?? '' ), (int) ( $attributes['staff'] ?? 0 ) ),
			)
		);
	}

	/**
	 * [kwazi_booking service="…" staff="…"].
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public static function shortcode( array|string $atts ): string {
		$atts = shortcode_atts(
			array(
				'service' => '',
				'staff'   => '0',
			),
			is_array( $atts ) ? $atts : array(),
			'kwazi_booking'
		);
		return self::render( sanitize_key( (string) $atts['service'] ), ctype_digit( (string) $atts['staff'] ) ? (int) $atts['staff'] : 0 );
	}

	/**
	 * The widget script with its messages (and the form script it needs). The messages are only
	 * built on pages that show the widget, not on every request.
	 */
	public static function enqueue_script(): void {
		FormRenderer::enqueue_script();
		if ( ! wp_scripts()->get_data( 'kwazi-booking', 'before' ) ) {
			wp_add_inline_script( 'kwazi-booking', 'window.kwaziBooking = ' . wp_json_encode( self::config() ) . ';', 'before' );
		}
		wp_enqueue_script( 'kwazi-booking' );
	}

	/**
	 * The widget: all services bookable online, or one service and/or one staff member.
	 *
	 * @param string $service Service id, or '' for all.
	 * @param int    $staff   Staff member, or 0 for anyone.
	 */
	public static function render( string $service = '', int $staff = 0 ): string {
		if ( ! AppGate::on( 'booking' ) ) {
			return '';
		}
		$items = array();
		foreach ( Plugin::services()->public_booking()->services() as $item ) {
			if ( '' !== $service && $item['service']->uuid !== $service ) {
				continue;
			}
			if ( $staff > 0 ) {
				$item['staff'] = array_values( array_filter( $item['staff'], static fn( array $member ) => $staff === $member['id'] ) );
				if ( array() === $item['staff'] ) {
					continue;
				}
			}
			$items[] = $item;
		}
		$business = Plugin::services()->booking_setup()->business();
		if ( array() === $items ) {
			$notice = current_user_can( Capability::MANAGE_CRM )
				? '<p class="kwazi-form-notice">' . esc_html__( 'Nothing can be booked online here yet. Make a service bookable online under Kwazi → Services & team.', 'kwazi' ) . '</p>'
				: '';
			return '<div class="kwazi-booking kwazi-booking--closed">' . $notice . self::contact( $business, __( 'Online booking is not available right now. Please contact us:', 'kwazi' ) ) . '</div>';
		}

		wp_enqueue_style( 'kwazi-booking' );
		self::enqueue_script();
		$forms = '';
		$terms = Plugin::services()->booking_setup()->terms();
		foreach ( array_unique( array_column( $items, 'form_id' ) ) as $form_id ) {
			$forms .= FormRenderer::render( (int) $form_id, array(), true, $terms );
		}
		$config = array(
			'mode'     => 'book',
			'services' => array_map( array( Json::class, 'public_service' ), $items ),
			'staff'    => $staff > 0 ? $staff : null,
			'business' => $business['name'],
		) + self::timezone() + array(
			'endpoints' => array(
				'slots' => rest_url( Rest::NAMESPACE . '/booking/slots' ),
				'book'  => rest_url( Rest::NAMESPACE . '/booking/book' ),
			),
		);
		return '<div class="' . esc_attr( FormRenderer::classes( 'kwazi-booking', FormRenderer::style() ) ) . '"' . FormRenderer::style_attribute() . ' data-kwazi-booking="' . esc_attr( (string) wp_json_encode( $config ) ) . '">'
			. self::contact( $business, __( 'To book an appointment, contact us:', 'kwazi' ) )
			. '<div class="kwazi-booking__forms" hidden>' . $forms . '</div>'
			. self::icon_template()
			. '</div>' . self::powered_by();
	}

	/**
	 * The widget in "move" mode for an own appointment of the logged-in client (kwazi/v1/me), for an
	 * account page. '' when it is not theirs, can no longer be changed online, or its service or staff
	 * member is no longer bookable. The page must not be cached for others: it holds a REST nonce.
	 *
	 * @param string $uuid Appointment.
	 */
	public static function move_own( string $uuid ): string {
		$contact = ClientContact::current();
		if ( $contact <= 0 ) {
			return '';
		}
		foreach ( Plugin::services()->public_booking()->own( $contact ) as $view ) {
			if ( $view['appointment']->uuid !== $uuid || ! $view['can_move'] ) {
				continue;
			}
			return self::move_calendar(
				$view['appointment'],
				array(
					'appointment' => $uuid,
					'nonce'       => wp_create_nonce( 'wp_rest' ),
				),
				array(
					'move'       => rest_url( Rest::NAMESPACE . '/me/appointments/' . $uuid . '/reschedule' ),
					'move_slots' => rest_url( Rest::NAMESPACE . '/me/appointments/' . $uuid . '/slots' ),
				)
			);
		}
		return '';
	}

	/**
	 * The widget in "move" mode for the service and staff member of an appointment, when the service
	 * can still be booked online by them. Without JavaScript only its text shows.
	 *
	 * @param Appointment           $appointment Appointment.
	 * @param array<string, string> $access      token (manage link), or appointment and nonce (client).
	 * @param array<string, string> $endpoints   move and move_slots.
	 */
	public static function move_calendar( Appointment $appointment, array $access, array $endpoints ): string {
		foreach ( Plugin::services()->public_booking()->services() as $item ) {
			if ( $item['service']->uuid !== $appointment->service_uuid ) {
				continue;
			}
			$item['staff'] = array_values( array_filter( $item['staff'], static fn( array $member ) => $appointment->staff_user_id === $member['id'] ) );
			if ( array() === $item['staff'] ) {
				return '';
			}
			wp_enqueue_style( 'kwazi-booking' );
			self::enqueue_script();
			$config = array( 'mode' => 'move' ) + $access + array(
				'services' => array( Json::public_service( $item ) ),
				'staff'    => $appointment->staff_user_id,
			) + self::timezone() + array(
				'endpoints' => array( 'slots' => rest_url( Rest::NAMESPACE . '/booking/slots' ) ) + $endpoints,
			);
			return '<div class="' . esc_attr( FormRenderer::classes( 'kwazi-booking', FormRenderer::style() ) ) . ' kwazi-booking--move"' . FormRenderer::style_attribute() . ' data-kwazi-booking="' . esc_attr( (string) wp_json_encode( $config ) ) . '">'
				. '<p class="kwazi-booking__fallback">' . esc_html__( 'To choose another time, turn on JavaScript or contact us.', 'kwazi' ) . '</p>'
				. self::icon_template()
				. '</div>';
		}//end foreach
		return '';
	}

	/**
	 * "Powered by Kwazi" under the widget, only when the site turned it on (wp.org guideline 10).
	 */
	public static function powered_by(): string {
		return Portal::settings()['powered_by'] ? '<p class="kwazi-powered">' . esc_html__( 'Powered by Kwazi', 'kwazi' ) . '</p>' : '';
	}

	/**
	 * The icon of the site style for the buttons booking.js makes (V10), as a template it clones;
	 * '' without an icon.
	 */
	public static function icon_template(): string {
		$style = FormRenderer::style();
		$icon  = isset( $style['button_icon'] ) ? Icons::svg( (string) $style['button_icon'] ) : '';
		return '' === $icon ? '' : '<template class="kwazi-booking__icon" data-position="' . esc_attr( 'left' === ( $style['button_icon_position'] ?? 'right' ) ? 'left' : 'right' ) . '">' . $icon . '</template>';
	}

	/**
	 * Time zone of the business for the browser: a name Intl understands everywhere, and a label.
	 * A site set to a fixed UTC offset instead of a city gets the matching Etc/GMT zone (whole hours).
	 *
	 * @return array{timezone: string, timezone_label: string}
	 */
	public static function timezone(): array {
		$zone = wp_timezone_string();
		if ( 1 !== preg_match( '/^([+-])(\d{2}):(\d{2})$/', $zone, $m ) ) {
			return array(
				'timezone'       => $zone,
				'timezone_label' => $zone,
			);
		}
		$hours = (int) $m[2];
		$name  = $zone;
		if ( '00' === $m[3] ) {
			// Etc/GMT zones have the sign the other way round.
			$name = 0 === $hours ? 'UTC' : 'Etc/GMT' . ( '+' === $m[1] ? '-' : '+' ) . $hours;
		}
		return array(
			'timezone'       => $name,
			'timezone_label' => 'UTC' . $zone,
		);
	}

	/**
	 * The business contact details: what a visitor sees without JavaScript, or when nothing can be booked.
	 *
	 * @param array<string, string> $business Business details.
	 * @param string                $intro    Text above them.
	 */
	public static function contact( array $business, string $intro ): string {
		$lines = array( '<strong>' . esc_html( $business['name'] ) . '</strong>' );
		if ( '' !== $business['phone'] ) {
			$lines[] = '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $business['phone'] ) ) . '">' . esc_html( $business['phone'] ) . '</a>';
		}
		if ( '' !== $business['email'] ) {
			$lines[] = '<a href="' . esc_url( 'mailto:' . $business['email'] ) . '">' . esc_html( $business['email'] ) . '</a>';
		}
		if ( '' !== $business['address'] ) {
			$lines[] = esc_html( $business['address'] );
		}
		return '<div class="kwazi-booking__fallback"><p>' . esc_html( $intro ) . '</p><p>' . implode( '<br>', $lines ) . '</p></div>';
	}

	/**
	 * What the widget script gets: its texts, the currency of prices and the date and time formats
	 * of WordPress (Settings → General).
	 *
	 * @return array{messages: array<string, string>, currency: string, date_format: string, time_format: string}
	 */
	public static function config(): array {
		return array(
			'messages'    => self::messages(),
			'currency'    => ( new WpGeneralSettings() )->currency(),
			'date_format' => (string) get_option( 'date_format', 'F j, Y' ),
			'time_format' => (string) get_option( 'time_format', 'g:i a' ),
		);
	}

	/**
	 * Texts of booking.js.
	 *
	 * @return array<string, string>
	 */
	public static function messages(): array {
		return array(
			'service'        => __( 'Choose a service', 'kwazi' ),
			'staff'          => __( 'With whom?', 'kwazi' ),
			'anyone'         => __( 'No preference', 'kwazi' ),
			'time'           => __( 'Choose a day and time', 'kwazi' ),
			'new_time'       => __( 'Choose a new day and time', 'kwazi' ),
			'details'        => __( 'Your details', 'kwazi' ),
			'loading'        => __( 'Looking for available times…', 'kwazi' ),
			'none'           => __( 'No available times this month.', 'kwazi' ),
			/* translators: %s: time zone, e.g. Europe/Brussels */
			'timezone'       => __( 'Times are in %s.', 'kwazi' ),
			'previous_month' => __( 'Previous month', 'kwazi' ),
			'next_month'     => __( 'Next month', 'kwazi' ),
			'back'           => __( 'Back', 'kwazi' ),
			/* translators: %d: minutes */
			'minutes'        => __( '%d min', 'kwazi' ),
			'address'        => __( 'Address for the appointment', 'kwazi' ),
			'steps'          => __( 'Booking steps', 'kwazi' ),
			'step_service'   => __( 'Service', 'kwazi' ),
			'step_staff'     => __( 'Team member', 'kwazi' ),
			'step_time'      => __( 'Date & time', 'kwazi' ),
			'step_details'   => __( 'Your details', 'kwazi' ),
			'step_done'      => __( 'Done', 'kwazi' ),
			'anyone_hint'    => __( 'Shows the most available times', 'kwazi' ),
			'choose_date'    => __( 'Choose a date', 'kwazi' ),
			'choose_time'    => __( 'Choose a time', 'kwazi' ),
			'unavailable'    => __( 'fully booked', 'kwazi' ),
			'past'           => __( 'unavailable', 'kwazi' ),
			'your_booking'   => __( 'Your booking', 'kwazi' ),
			'service_label'  => __( 'Service', 'kwazi' ),
			'duration'       => __( 'Duration', 'kwazi' ),
			'staff_label'    => __( 'Team member', 'kwazi' ),
			'when'           => __( 'When', 'kwazi' ),
			'price'          => __( 'Price', 'kwazi' ),
			'continue'       => __( 'Continue', 'kwazi' ),
			'pick_time'      => __( 'Choose a time to continue.', 'kwazi' ),
			'change'         => __( 'Change', 'kwazi' ),
			'confirmed'      => __( 'Your appointment is booked. You will get a confirmation by email.', 'kwazi' ),
			'pending'        => __( 'Your request was sent. You will get an email as soon as it is confirmed.', 'kwazi' ),
			'confirm_move'   => __( 'Move your appointment to this time?', 'kwazi' ),
			'move'           => __( 'Move to this time', 'kwazi' ),
			'taken'          => __( 'This time was just taken. Please choose another one.', 'kwazi' ),
			'too_late'       => __( 'It is too late to change this appointment online. Please contact us.', 'kwazi' ),
			'gone'           => __( 'This appointment can no longer be changed here.', 'kwazi' ),
			'failed'         => __( 'Something went wrong. Please try again.', 'kwazi' ),
			'cancel_ask'     => __( 'Cancel this appointment?', 'kwazi' ),
			'closest'        => __( 'Nearest available times:', 'kwazi' ),
			'ics'            => __( 'Add to calendar (Apple, Outlook)', 'kwazi' ),
			'google'         => __( 'Google Calendar', 'kwazi' ),
		);
	}
}
