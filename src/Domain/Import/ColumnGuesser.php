<?php
/**
 * Guesses which Kwazi field a CSV column holds, from its header (EN/NL/FR/DE/IT/ES).
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Import;

use Kwazi\Domain\Shared\Input;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Column guesser.
 */
final class ColumnGuesser {

	private const SYNONYMS = array(
		'first_name' => array( 'firstname', 'first', 'givenname', 'voornaam', 'prenom', 'vorname', 'nome', 'nombre', 'name', 'naam', 'fullname', 'volledigenaam' ),
		'last_name'  => array( 'lastname', 'surname', 'familyname', 'achternaam', 'familienaam', 'nom', 'nomdefamille', 'nachname', 'familienname', 'cognome', 'apellido', 'apellidos' ),
		'email'      => array( 'email', 'emailaddress', 'emailadres', 'mail', 'courriel', 'adresseemail', 'emailadresse', 'correo', 'correoelectronico', 'posta', 'postaelettronica' ),
		'phone'      => array( 'phone', 'phonenumber', 'telephone', 'tel', 'telefoon', 'telefoonnummer', 'telefon', 'telefonnummer', 'telefono', 'gsm', 'mobile', 'mobiel', 'handy', 'portable', 'cellulare', 'movil' ),
		'status'     => array( 'status', 'statut', 'estado', 'stato' ),
		'source'     => array( 'source', 'bron', 'herkomst', 'quelle', 'origine', 'fuente', 'fonte' ),
		'tags'       => array( 'tags', 'tag', 'labels', 'label', 'etiketten', 'etiquettes', 'etiquetas', 'etichette', 'schlagworter' ),
		// Origin (herkomst): the names of Kwazi's own export and the UTM names.
		'attribution.first.source'   => array( 'firstsource', 'utmsource', 'eerstebron' ),
		'attribution.first.medium'   => array( 'firstmedium', 'utmmedium', 'eerstemedium' ),
		'attribution.first.campaign' => array( 'firstcampaign', 'utmcampaign', 'eerstecampagne' ),
		'attribution.last.source'    => array( 'lastsource', 'laatstebron' ),
		'attribution.last.medium'    => array( 'lastmedium', 'laatstemedium' ),
		'attribution.last.campaign'  => array( 'lastcampaign', 'laatstecampagne' ),
	);

	/**
	 * One target per header: a standard property, "tags", "attribution.<touch>.<key>", "fields.<key>" or "" (skip).
	 * Each target is used at most once, by the first matching column.
	 *
	 * @param string[]              $headers Headers.
	 * @param array<string, string> $fields  Custom field labels by key.
	 * @return string[]
	 */
	public static function guess( array $headers, array $fields ): array {
		$lookup = array();
		foreach ( self::SYNONYMS as $target => $words ) {
			foreach ( $words as $word ) {
				$lookup[ $word ] = $target;
			}
		}
		// Standard headers keep their column (a field labelled "Phone" does not take it); of equal labels the first field wins.
		foreach ( $fields as $key => $label ) {
			$lookup[ self::normalize( $key ) ]   ??= 'fields.' . $key;
			$lookup[ self::normalize( $label ) ] ??= 'fields.' . $key;
		}

		$used    = array();
		$targets = array();
		foreach ( $headers as $header ) {
			$target          = $lookup[ self::normalize( $header ) ] ?? '';
			$targets[]       = isset( $used[ $target ] ) ? '' : $target;
			$used[ $target ] = true;
		}
		return $targets;
	}

	/**
	 * "E-mailadres" → "emailadres", "Prénom" → "prenom".
	 *
	 * @param string $text Header.
	 */
	private static function normalize( string $text ): string {
		return str_replace( '_', '', Input::slug( $text, '_' ) );
	}
}
