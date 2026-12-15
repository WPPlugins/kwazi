<?php
/**
 * The shared layout of every Kwazi mail (docs/specs/mail-opmaak.md): the logo or business name on
 * top, paragraphs, at most a button, a small note, the footer. Always with a plain-text version.
 * Inline styles and tables only: mail programs ignore <style> and most CSS.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress;

use Kwazi\Infrastructure\WordPress\Portal\Portal;
use Kwazi\Plugin;
use PHPMailer\PHPMailer\PHPMailer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and sends Kwazi mails.
 *
 * A block is a string (a paragraph; "\n" breaks a line), array{button: string, url: string} or
 * array{small: string, link?: string, url?: string}. A link in a note shows its label: a long address
 * as text stretches the mail, and mail programs then shrink all of it.
 */
final class MailLayout {

	private const FONT = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
	private const INK  = '#090909';
	private const MUTE = '#6d6d6d';
	private const LINE = '#e3e3e3';
	// Kwazi's action colour (kwazi-design-system).
	private const ORANGE = '#de7a37';
	private const LOGO   = 'kwazi-logo';

	/**
	 * Sends a mail with the HTML version and the plain-text alternative.
	 *
	 * @param string|string[]                          $to      Recipient(s).
	 * @param string                                   $subject Subject.
	 * @param array<int, string|array<string, string>> $blocks  Body.
	 * @param string[]                                 $footer  Footer lines.
	 * @param string[]                                 $headers Extra headers (Reply-To).
	 * @param (callable(PHPMailer): void)|null         $attach  Adds attachments (calendar file).
	 * @param bool                                     $to_client  To a client or visitor: may say "Powered by Kwazi".
	 * @return bool Whether wp_mail() accepted it.
	 */
	public static function send( string|array $to, string $subject, array $blocks, array $footer = array(), array $headers = array(), ?callable $attach = null, bool $to_client = false ): bool {
		$text = self::text( $blocks, $footer, $to_client );
		$logo = self::logo_file();
		$init = static function ( PHPMailer $mailer ) use ( $text, $attach, $logo ): void {
			$mailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
			if ( null !== $logo ) {
				// In the mail itself: mail programs often block images from websites.
				$mailer->addEmbeddedImage( $logo, self::LOGO, basename( $logo ) );
			}
			if ( null !== $attach ) {
				$attach( $mailer );
			}
		};
		// The business sends, not "WordPress"; a name the site set itself (an SMTP plugin) wins.
		// The address stays the site's own, so SPF and DKIM keep passing.
		$from = static fn( $name ) => 'WordPress' === $name ? self::business() : $name;
		add_action( 'phpmailer_init', $init );
		add_filter( 'wp_mail_from_name', $from, 99 );
		try {
			// Line breaks in a subject could add mail headers.
			$subject = mb_substr( str_replace( array( "\r", "\n" ), ' ', $subject ), 0, 200 );
			return wp_mail( $to, $subject, self::html( $blocks, $footer, $to_client ), array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), $headers ) );
		} finally {
			remove_action( 'phpmailer_init', $init );
			remove_filter( 'wp_mail_from_name', $from, 99 );
		}
	}

	/**
	 * The HTML version. One element per line: mail lines must stay under 998 characters.
	 *
	 * @param array<int, string|array<string, string>> $blocks Body.
	 * @param string[]                                 $footer Footer lines.
	 * @param bool                                     $to_client To a client or visitor.
	 */
	public static function html( array $blocks, array $footer = array(), bool $to_client = false ): string {
		$name  = self::business();
		$top   = null === self::logo_file()
			? esc_html( $name )
			: '<img src="cid:' . self::LOGO . '" alt="' . esc_attr( $name ) . '" height="40" style="display:block;height:40px;width:auto;border:0;">';
		$style = self::style();

		$body = array();
		foreach ( $blocks as $block ) {
			if ( is_string( $block ) ) {
				$body[] = '<p style="margin:0 0 16px;font-size:16px;line-height:1.5;color:' . esc_attr( $style['ink'] ) . ';">' . nl2br( esc_html( $block ), false ) . '</p>';
			} elseif ( isset( $block['button'], $block['url'] ) ) {
				$body[] = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 16px;"><tr><td style="border-radius:' . (int) $style['radius'] . 'px;background:' . esc_attr( $style['background'] ) . ';">';
				$body[] = '<a href="' . esc_url( (string) $block['url'] ) . '" style="display:inline-block;padding:12px 22px;border:2px solid ' . esc_attr( $style['border'] ) . ';border-radius:' . (int) $style['radius'] . 'px;font-size:16px;font-weight:700;color:' . esc_attr( $style['text'] ) . ';text-decoration:none;">' . esc_html( (string) $block['button'] ) . '</a>';
				$body[] = '</td></tr></table>';
			} elseif ( isset( $block['small'] ) ) {
				$link   = isset( $block['link'], $block['url'] )
					? ' <a href="' . esc_url( (string) $block['url'] ) . '" style="color:' . self::MUTE . ';text-decoration:underline;">' . esc_html( (string) $block['link'] ) . '</a>'
					: '';
				$body[] = '<p style="margin:0 0 16px;font-size:14px;line-height:1.5;color:' . self::MUTE . ';">' . nl2br( esc_html( (string) $block['small'] ), false ) . $link . '</p>';
			}
		}

		$foot = array_map( 'esc_html', self::footer( $footer, $to_client ) );

		return implode(
			"\n",
			array_merge(
				array(
					'<!DOCTYPE html>',
					'<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>',
					'<body style="margin:0;padding:0;background:#f4f4f4;">',
					'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f4;"><tr><td align="center" style="padding:32px 16px;">',
					'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid ' . self::LINE . ';border-radius:8px;font-family:' . self::FONT . ';color:' . self::INK . ';">',
					'<tr><td style="padding:24px 32px 20px;border-bottom:1px solid ' . self::LINE . ';font-size:18px;font-weight:700;">',
					$top,
					'</td></tr>',
					// A long word (an address, a code) wraps instead of widening the mail.
					'<tr><td style="padding:28px 32px 12px;overflow-wrap:anywhere;word-break:break-word;">',
				),
				$body,
				array(
					'</td></tr>',
					'<tr><td style="padding:16px 32px;border-top:1px solid ' . self::LINE . ';font-size:13px;line-height:1.5;color:' . self::MUTE . ';">',
					implode( "<br>\n", $foot ),
					'</td></tr>',
					'</table>',
					'</td></tr></table>',
					'</body></html>',
				)
			)
		);
	}

	/**
	 * The plain-text version with the same content.
	 *
	 * @param array<int, string|array<string, string>> $blocks Body.
	 * @param string[]                                 $footer Footer lines.
	 * @param bool                                     $to_client To a client or visitor.
	 */
	public static function text( array $blocks, array $footer = array(), bool $to_client = false ): string {
		$parts = array();
		foreach ( $blocks as $block ) {
			if ( is_string( $block ) ) {
				$parts[] = $block;
			} elseif ( isset( $block['button'], $block['url'] ) ) {
				$parts[] = $block['button'] . ":\n" . $block['url'];
			} elseif ( isset( $block['small'] ) ) {
				$parts[] = isset( $block['link'], $block['url'] ) ? $block['small'] . ' ' . $block['link'] . ":\n" . $block['url'] : (string) $block['small'];
			}
		}
		$parts[] = implode( "\n", self::footer( $footer, $to_client ) );
		return implode( "\n\n", $parts ) . "\n";
	}

	/**
	 * Footer lines: the given ones or the business name. "Powered by Kwazi" only in mails to clients
	 * and visitors, and only when turned on (wp.org guideline 10; STATUS 2026-10-14).
	 *
	 * @param string[] $footer Footer lines.
	 * @param bool     $to_client To a client or visitor.
	 * @return string[]
	 */
	private static function footer( array $footer, bool $to_client ): array {
		$lines = array() === $footer ? array( self::business() ) : array_values( $footer );
		if ( $to_client && Portal::settings()['powered_by'] ) {
			$lines[] = __( 'Powered by Kwazi', 'kwazi' );
		}
		return $lines;
	}

	/**
	 * Colours of the button and the text from Settings → Appearance (the site style of forms and
	 * the booking calendar); without them Kwazi's own button: an orange outline with orange text.
	 * FormStyle only keeps hex colours and whole numbers, so nothing here can become free CSS.
	 *
	 * @return array{background: string, text: string, border: string, radius: int, ink: string}
	 */
	private static function style(): array {
		$site = Plugin::services()->form_style()->site();
		$ink  = is_string( $site['color'] ?? null ) ? $site['color'] : self::INK;
		if ( ! is_string( $site['button_background'] ?? null ) ) {
			return array(
				'background' => '#ffffff',
				'text'       => self::ORANGE,
				'border'     => self::ORANGE,
				'radius'     => 5,
				'ink'        => $ink,
			);
		}
		$background = $site['button_background'];
		$text       = is_string( $site['button_text'] ?? null ) ? $site['button_text'] : ( self::light( $background ) ? self::INK : '#ffffff' );
		return array(
			'background' => $background,
			'text'       => $text,
			'border'     => $background,
			'radius'     => isset( $site['button_radius'] ) ? (int) $site['button_radius'] : 6,
			'ink'        => $ink,
		);
	}

	/**
	 * Whether dark text reads better on this colour (relative luminance, WCAG).
	 *
	 * @param string $hex Colour as #rgb or #rrggbb.
	 */
	private static function light( string $hex ): bool {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$channel   = static function ( string $part ): float {
			$c = hexdec( $part ) / 255;
			return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
		};
		$luminance = 0.2126 * $channel( substr( $hex, 0, 2 ) ) + 0.7152 * $channel( substr( $hex, 2, 2 ) ) + 0.0722 * $channel( substr( $hex, 4, 2 ) );
		// Contrast with white vs with ink: dark text when it beats white.
		return ( $luminance + 0.05 ) / 0.0532 > 1.05 / ( $luminance + 0.05 );
	}

	/**
	 * The logo file (Settings → Portal) to send along, or null: the medium size, at most 500 KB.
	 */
	private static function logo_file(): ?string {
		$id = Portal::settings()['logo_id'];
		if ( null === $id || ! wp_attachment_is_image( $id ) ) {
			return null;
		}
		$size = image_get_intermediate_size( $id, 'medium' );
		$file = is_array( $size ) && ! empty( $size['path'] ) ? wp_get_upload_dir()['basedir'] . '/' . $size['path'] : get_attached_file( $id );
		return is_string( $file ) && is_readable( $file ) && filesize( $file ) <= 500 * KB_IN_BYTES ? $file : null;
	}

	/**
	 * Name of the business (Settings → General), else the site name.
	 */
	private static function business(): string {
		return wp_specialchars_decode( Plugin::services()->booking_setup()->business()['name'], ENT_QUOTES );
	}
}
