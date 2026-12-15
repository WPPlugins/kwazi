<?php
/**
 * Port: ready-made forms. They live outside the domain because their texts are translated.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form templates.
 */
interface FormTemplates {

	/**
	 * Templates in display order. A target "submission.fields.{ref}" points to a field from
	 * "fields"; FormService finds or creates that field and puts its real key in.
	 *
	 * @return array<string, array{name: string, description: string, definition: array<string, mixed>, fields: array<string, array{entity: string, label: string, type: string}>}>
	 */
	public function all(): array;
}
