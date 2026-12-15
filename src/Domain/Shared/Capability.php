<?php
/**
 * Capability names. Defined here so the domain can check them without WordPress.
 *
 * @package Kwazi
 */

namespace Kwazi\Domain\Shared;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kwazi capabilities.
 */
final class Capability {

	public const MANAGE_CRM      = 'kwazi_manage_crm';
	public const VIEW_CONTACTS   = 'kwazi_view_contacts';
	public const EDIT_CONTACTS   = 'kwazi_edit_contacts';
	public const DELETE_CONTACTS = 'kwazi_delete_contacts';
	public const IMPORT_CONTACTS = 'kwazi_import_contacts';
	public const EXPORT_CONTACTS = 'kwazi_export_contacts';
	public const MANAGE_BOOKINGS = 'kwazi_manage_bookings';
	public const MANAGE_FORMS    = 'kwazi_manage_forms';

	/**
	 * Webhooks, API keys and the audit log (Fase 4); only administrators by default.
	 */
	public const MANAGE_INTEGRATIONS = 'kwazi_manage_integrations';

	/**
	 * A client of the business: only the own appointments through kwazi/v1/me (klantportaal K2).
	 * Not in ALL: it is no team right, and no role gets it from Kwazi yet (an account plugin does).
	 */
	public const PORTAL_CLIENT = 'kwazi_portal_client';

	public const ALL = array(
		self::MANAGE_CRM,
		self::VIEW_CONTACTS,
		self::EDIT_CONTACTS,
		self::DELETE_CONTACTS,
		self::IMPORT_CONTACTS,
		self::EXPORT_CONTACTS,
		self::MANAGE_BOOKINGS,
		self::MANAGE_FORMS,
		self::MANAGE_INTEGRATIONS,
	);
}
