<?php
/**
 * A custom field in the field library, reusable by forms and screens.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Field;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field definition. The key never changes after creation; the label may.
 */
final class Field {

	public ?int $id          = null;
	public string $uuid      = '';
	public string $entity    = '';
	public string $field_key = '';
	public string $label     = '';
	public string $type      = 'text';
	/**
	 * Choices for dropdown and choices fields.
	 *
	 * @var string[]
	 */
	public array $options       = array();
	public ?int $group_id       = null;
	public ?string $group_uuid  = null;
	public int $sort_order      = 0;
	public string $source       = 'core';
	public bool $show_in_list   = false;
	public ?string $archived_at = null;
	public string $created_at   = '';
}
