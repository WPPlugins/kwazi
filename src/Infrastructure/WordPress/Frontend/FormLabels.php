<?php
/**
 * The question shown for each answer of a form: the label of the form, otherwise the label
 * of the field. One rule for the public form, the notification mail and the privacy export.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Frontend;

use Kwazi\Domain\Field\Field;
use Kwazi\Domain\Form\Form;
use Kwazi\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Labels of form answers.
 */
final class FormLabels {

	/**
	 * Labels by submission key (target, or consent.<purpose> for a consent), in the order of the form.
	 *
	 * @param Form $form Form.
	 * @return array<string, string>
	 */
	public static function of( Form $form ): array {
		$fields = self::fields( $form );
		$labels = array();
		foreach ( $form->definition['elements'] ?? array() as $element ) {
			if ( 'field' === $element['type'] ) {
				$labels[ $element['target'] ] = '' !== $element['label'] ? $element['label'] : self::default_label( $element['target'], $fields );
			} elseif ( 'consent' === $element['type'] ) {
				/* translators: %s: purpose of the consent, e.g. privacy */
				$labels[ 'consent.' . $element['purpose'] ] = sprintf( __( 'Consent (%s)', 'kwazi' ), $element['purpose'] );
			}
		}
		return $labels;
	}

	/**
	 * Custom fields that a form can use, by target. With a form: only of the entities whose custom
	 * fields it uses (most forms use none, and then nothing is read).
	 *
	 * @param Form|null $form Form, or null for every entity.
	 * @return array<string, Field>
	 */
	public static function fields( ?Form $form = null ): array {
		$entities = array( 'contact', 'organization', 'submission' );
		if ( null !== $form ) {
			$targets  = implode( ' ', array_column( $form->definition['elements'] ?? array(), 'target' ) );
			$entities = array_filter( $entities, static fn( string $entity ) => str_contains( $targets, $entity . '.fields.' ) );
		}
		$out = array();
		foreach ( $entities as $entity ) {
			foreach ( Plugin::services()->fields()->fields( $entity ) as $field ) {
				$out[ $entity . '.fields.' . $field->field_key ] = $field;
			}
		}
		return $out;
	}

	/**
	 * Label when the form does not set one: the field's own label.
	 *
	 * @param string               $target Target.
	 * @param array<string, Field> $fields Custom fields.
	 */
	public static function default_label( string $target, array $fields ): string {
		if ( isset( $fields[ $target ] ) ) {
			return $fields[ $target ]->label;
		}
		return array(
			'contact.first_name'      => __( 'First name', 'kwazi' ),
			'contact.last_name'       => __( 'Last name', 'kwazi' ),
			'contact.email'           => __( 'Email', 'kwazi' ),
			'contact.phone'           => __( 'Phone', 'kwazi' ),
			'organization.name'       => __( 'Organization', 'kwazi' ),
			'organization.vat_number' => __( 'VAT number', 'kwazi' ),
			'organization.website'    => __( 'Website', 'kwazi' ),
			'organization.email'      => __( 'Organization email', 'kwazi' ),
			'organization.phone'      => __( 'Organization phone', 'kwazi' ),
		)[ $target ] ?? $target;
	}
}
