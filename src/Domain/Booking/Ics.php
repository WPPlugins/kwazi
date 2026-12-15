<?php
/**
 * A calendar file with one appointment (RFC 5545), for booking mails. Text is escaped so nothing in
 * a name or address can start a new property, and long lines are folded without splitting a character.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Booking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the .ics text.
 */
final class Ics {

	/**
	 * One event.
	 *
	 * @param array<string, mixed> $event uid, sequence, method (REQUEST, CANCEL, or '' for a file to import), start, end, stamp (Unix),
	 *                                    summary, location, description, url, organizer_name, organizer_email,
	 *                                    attendee_name, attendee_email (optional).
	 */
	public static function event( array $event ): string {
		$cancel = 'CANCEL' === $event['method'];
		// An invitation (iTIP) needs an organizer; without one it is a file to import (B62).
		$event['method'] = '' === (string) ( $event['organizer_email'] ?? '' ) ? '' : $event['method'];
		$lines  = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Kwazi//Booking//EN',
			'CALSCALE:GREGORIAN',
		);
		if ( '' !== (string) $event['method'] ) {
			$lines[] = 'METHOD:' . ( $cancel ? 'CANCEL' : 'REQUEST' );
		}
		array_push(
			$lines,
			'BEGIN:VEVENT',
			'UID:' . self::text( (string) $event['uid'] ),
			'SEQUENCE:' . (int) $event['sequence'],
			'DTSTAMP:' . self::time( (int) $event['stamp'] ),
			'DTSTART:' . self::time( (int) $event['start'] ),
			'DTEND:' . self::time( (int) $event['end'] ),
			'STATUS:' . ( $cancel ? 'CANCELLED' : 'CONFIRMED' ),
			'SUMMARY:' . self::text( (string) $event['summary'] )
		);
		foreach ( array(
			'LOCATION'    => 'location',
			'DESCRIPTION' => 'description',
		) as $name => $key ) {
			if ( '' !== (string) ( $event[ $key ] ?? '' ) ) {
				$lines[] = $name . ':' . self::text( (string) $event[ $key ] );
			}
		}
		if ( '' !== (string) ( $event['url'] ?? '' ) ) {
			$lines[] = 'URL:' . preg_replace( '/[\x00-\x20"]/', '', (string) $event['url'] );
		}
		if ( '' !== (string) ( $event['organizer_email'] ?? '' ) ) {
			$lines[] = 'ORGANIZER;CN=' . self::param( (string) $event['organizer_name'] ) . ':mailto:' . self::address( (string) $event['organizer_email'] );
		}
		if ( '' !== (string) ( $event['attendee_email'] ?? '' ) ) {
			// The client booked it themselves: accepted, and no answer is expected (Kwazi reads none).
			$name    = (string) ( $event['attendee_name'] ?? '' );
			$lines[] = 'ATTENDEE' . ( '' === $name ? '' : ';CN=' . self::param( $name ) ) . ';ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:' . self::address( (string) $event['attendee_email'] );
		}
		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( array( self::class, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * UTC date-time.
	 *
	 * @param int $time Unix time.
	 */
	private static function time( int $time ): string {
		return gmdate( 'Ymd\THis\Z', $time );
	}

	/**
	 * A TEXT value: backslash, comma, semicolon and line breaks escaped; other control characters dropped.
	 *
	 * @param string $value Text.
	 */
	private static function text( string $value ): string {
		$value = str_replace( array( '\\', ';', ',', "\r\n", "\r", "\n" ), array( '\\\\', '\\;', '\\,', '\\n', '\\n', '\\n' ), $value );
		return (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $value );
	}

	/**
	 * An address after mailto:, with only the characters an address may have.
	 *
	 * @param string $email Email address.
	 */
	private static function address( string $email ): string {
		return (string) preg_replace( '/[^A-Za-z0-9.!#$%&\'*+\/=?^_`{|}~@-]/', '', $email );
	}

	/**
	 * A parameter value: quoted when it holds : ; or , and never a double quote or control character.
	 *
	 * @param string $value Text.
	 */
	private static function param( string $value ): string {
		$value = (string) preg_replace( '/[\x00-\x1F\x7F]/', '', str_replace( '"', "'", $value ) );
		return 1 === preg_match( '/[:;,]/', $value ) ? '"' . $value . '"' : $value;
	}

	/**
	 * Folds a line at 75 octets: CRLF and a space before each continuation, never inside a character.
	 *
	 * @param string $line Unfolded line.
	 */
	private static function fold( string $line ): string {
		$out   = '';
		$width = 75;
		$left  = strlen( $line );
		while ( $left > $width ) {
			$cut = $width;
			// Step back to the start of a UTF-8 character (continuation bytes are 10xxxxxx).
			while ( $cut > 0 && 0x80 === ( ord( $line[ $cut ] ) & 0xC0 ) ) {
				--$cut;
			}
			$out  .= substr( $line, 0, $cut ) . "\r\n ";
			$line  = substr( $line, $cut );
			$left -= $cut;
			$width = 74;
		}
		return $out . $line;
	}
}
