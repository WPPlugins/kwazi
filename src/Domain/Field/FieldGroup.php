<?php
/**
 * A group of fields, e.g. "Billing", shown as one section on screens.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Field;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field group.
 */
final class FieldGroup {

	public ?int $id        = null;
	public string $uuid    = '';
	public string $entity  = '';
	public string $label   = '';
	public int $sort_order = 0;
}
