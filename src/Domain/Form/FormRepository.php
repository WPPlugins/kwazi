<?php
/**
 * Port: form storage.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form persistence.
 */
interface FormRepository {

	/**
	 * Inserts and sets the id.
	 *
	 * @param Form $form New form.
	 */
	public function insert( Form $form ): Form;

	/**
	 * Saves a form.
	 *
	 * @param Form $form Existing form.
	 */
	public function update( Form $form ): void;

	/**
	 * By id; null when unknown, not a form, or deleted.
	 *
	 * @param int $id Form id.
	 */
	public function by_id( int $id ): ?Form;

	/**
	 * Every form, newest first.
	 *
	 * @return Form[]
	 */
	public function all(): array;

	/**
	 * Moves a form to the trash.
	 *
	 * @param int $id Form id.
	 */
	public function delete( int $id ): void;
}
