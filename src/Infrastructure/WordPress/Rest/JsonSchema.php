<?php
/**
 * JSON Schemas of the public shapes in Json, and of the writable input. Used by the abilities
 * (input and output validation) and, from Fase 4, by the OpenAPI description.
 *
 * @package Kwazi
 */

namespace Kwazi\Infrastructure\WordPress\Rest;

use Kwazi\Domain\Form\FormStyle;
use Kwazi\Domain\Contact\Contact;
use Kwazi\Domain\Contact\Touch;
use Kwazi\Domain\Field\FieldService;
use Kwazi\Domain\Form\Form;
use Kwazi\Domain\Import\Import;
use Kwazi\Domain\Integration\EventCatalog;
use Kwazi\Domain\Integration\WebhookDelivery;
use Kwazi\Domain\Marketing\MarketingService;
use Kwazi\Domain\Submission\Submission;
use Kwazi\Domain\Shared\Actor;
use Kwazi\Domain\Shared\Patch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schema builders.
 */
final class JsonSchema {

	/**
	 * Object with the given properties; every property is required in output, optional in input.
	 *
	 * @param array<string, array<string, mixed>> $properties Properties.
	 * @param string[]|null                       $required   Required properties; null = all of them.
	 * @return array<string, mixed>
	 */
	public static function object( array $properties, ?array $required = null ): array {
		// No properties: left out, since an empty PHP array becomes [] in JSON, not a schema object (B24).
		return array( 'type' => 'object' ) + ( array() === $properties ? array() : array( 'properties' => $properties ) ) + array(
			'required'             => $required ?? array_keys( $properties ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Input object: unknown properties are refused, nothing is required unless listed.
	 *
	 * @param array<string, array<string, mixed>> $properties Properties.
	 * @param string[]                            $required   Required properties.
	 * @return array<string, mixed>
	 */
	public static function input( array $properties, array $required = array() ): array {
		return self::object( $properties, $required ) + array( 'default' => array() );
	}

	/**
	 * Plain types.
	 *
	 * @param int|null $max Maximum length.
	 * @return array<string, mixed>
	 */
	public static function string( ?int $max = null ): array {
		return null === $max ? array( 'type' => 'string' ) : array(
			'type'      => 'string',
			'maxLength' => $max,
		);
	}

	/**
	 * Public id.
	 *
	 * @return array<string, mixed>
	 */
	public static function id(): array {
		return array(
			'type'   => 'string',
			'format' => 'uuid',
		);
	}

	/**
	 * Public id or null.
	 *
	 * @return array<string, mixed>
	 */
	public static function nullable_id(): array {
		return array(
			'type'   => array( 'string', 'null' ),
			'format' => 'uuid',
		);
	}

	/**
	 * ISO 8601 UTC time or null.
	 *
	 * @return array<string, mixed>
	 */
	public static function time(): array {
		return array(
			'type'   => array( 'string', 'null' ),
			'format' => 'date-time',
		);
	}

	/**
	 * Page size.
	 *
	 * @return array<string, mixed>
	 */
	public static function limit(): array {
		return array(
			'type'    => 'integer',
			'minimum' => 1,
			'maximum' => 100,
			'default' => 25,
		);
	}

	/**
	 * Update mode.
	 *
	 * @return array<string, mixed>
	 */
	public static function mode(): array {
		return array(
			'type'        => 'string',
			'enum'        => Patch::MODES,
			'default'     => 'fill_empty',
			'description' => 'fill_empty (default) only fills empty values; overwrite replaces existing values.',
		);
	}

	/**
	 * { items, next_cursor }.
	 *
	 * @param array<string, mixed> $item Item schema.
	 * @return array<string, mixed>
	 */
	public static function page( array $item ): array {
		return self::object(
			array(
				'items'       => self::list( $item ),
				'next_cursor' => array( 'type' => array( 'string', 'null' ) ),
				'total'       => array(
					'type'        => array( 'integer', 'null' ),
					'description' => 'Matches across all pages; on the first page only (without cursor), null on later pages.',
				),
			)
		);
	}

	/**
	 * Array of items.
	 *
	 * @param array<string, mixed> $item Item schema.
	 * @return array<string, mixed>
	 */
	public static function list( array $item ): array {
		return array(
			'type'  => 'array',
			'items' => $item,
		);
	}

	/**
	 * Contact as returned by Json::contact().
	 *
	 * @return array<string, mixed>
	 */
	public static function contact(): array {
		return self::object(
			array(
				'id'                   => self::id(),
				'first_name'           => self::string(),
				'last_name'            => self::string(),
				'email'                => array( 'type' => array( 'string', 'null' ) ),
				'phone'                => self::string(),
				'status'               => array(
					'type' => 'string',
					'enum' => Contact::STATUSES,
				),
				'marketing'            => array(
					'type'        => 'string',
					'enum'        => MarketingService::STATUSES,
					'description' => 'Marketing consent. Only "subscribed" (confirmed by the person by email) may receive marketing; "unsubscribed" never.',
				),
				'marketing_updated_at' => self::time(),
				'source'               => self::string(),
				'owner_user_id'        => array( 'type' => array( 'integer', 'null' ) ),
				'tags'                 => self::list( self::string() ),
				'fields'               => array( 'type' => 'object' ),
				'organization'         => array(
					'type'        => array( 'object', 'null' ),
					'description' => 'Primary (or first) organization of this person.',
					'properties'  => array(
						'id'   => self::id(),
						'name' => self::string(),
						'role' => array( 'type' => array( 'string', 'null' ) ),
					),
				),
				'last_activity'        => self::last_activity(),
				'attribution'          => array(
					'type'        => 'object',
					'description' => 'Where the person came from: the first touch Kwazi knew and the last touch with a source before converting (link with UTM values, ad click, search engine or referring site). Null when unknown, e.g. without cookie consent.',
					'properties'  => array(
						'first' => self::touch( true ),
						'last'  => self::touch( true ),
					),
				),
				'created_at'           => self::time(),
				'updated_at'           => self::time(),
				'deleted_at'           => self::time(),
			)
		);
	}

	/**
	 * One touch (docs/specs/herkomst.md).
	 *
	 * @param bool $nullable Output (may be null) or input.
	 * @return array<string, mixed>
	 */
	public static function touch( bool $nullable = false ): array {
		$properties = array(
			'source'          => self::string( 100 ) + array( 'description' => 'utm_source or derived: google, bing, example.com, (direct). Lowercased.' ),
			'medium'          => self::string( 100 ) + array( 'description' => 'utm_medium or derived: cpc, organic, referral, (none). Lowercased.' ),
			'campaign'        => self::string( 150 ),
			'content'         => self::string( 150 ),
			'term'            => self::string( 150 ),
			'click'           => array(
				'type'        => 'string',
				'enum'        => array_merge( array( '' ), Touch::CLICKS ),
				'description' => 'Kind of ad click; the click id itself is never kept.',
			),
			'landing_path'    => self::string( 255 ) + array( 'description' => 'Path of the landing page, without query.' ),
			'referrer_domain' => self::string( 255 ) + array( 'description' => 'Host name of the referring site.' ),
			'at'              => self::time(),
		);
		if ( $nullable ) {
			return array(
				'type'       => array( 'object', 'null' ),
				'properties' => $properties,
			);
		}
		return array(
			'type'                 => array( 'object', 'null' ),
			'properties'           => $properties,
			'required'             => array( 'source' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Writable contact properties.
	 *
	 * @return array<string, mixed>
	 */
	public static function contact_input(): array {
		return self::input(
			array(
				'first_name'    => self::string( 100 ),
				'last_name'     => self::string( 100 ),
				'email'         => self::string( 190 ),
				'phone'         => self::string( 50 ),
				'status'        => array(
					'type' => 'string',
					'enum' => Contact::STATUSES,
				),
				'source'        => self::string( 50 ),
				'owner_user_id' => array(
					'type'    => array( 'integer', 'null' ),
					'minimum' => 1,
				),
				'tags'          => array(
					'type'  => 'array',
					'items' => self::string( 100 ),
				),
				'fields'        => array(
					'type'        => 'object',
					'description' => 'Custom field values by field key; see kwazi/list-fields.',
				),
				'attribution'   => array(
					'type'                 => 'object',
					'description'          => 'Where the person came from. The first touch is only set when the contact has none (never overwritten); the last touch is replaced. Both modes (fill_empty, overwrite) follow this rule.',
					'properties'           => array(
						'first' => self::touch(),
						'last'  => self::touch(),
					),
					'additionalProperties' => false,
				),
			)
		);
	}

	/**
	 * Organization as returned by Json::organization().
	 *
	 * @return array<string, mixed>
	 */
	public static function organization(): array {
		return self::object(
			array(
				'id'             => self::id(),
				'name'           => self::string(),
				'vat_number'     => self::string(),
				'email'          => self::string(),
				'phone'          => self::string(),
				'website'        => self::string(),
				'address_line'   => self::string(),
				'postal_code'    => self::string(),
				'city'           => self::string(),
				'country'        => self::string(),
				'owner_user_id'  => array( 'type' => array( 'integer', 'null' ) ),
				'fields'         => array( 'type' => 'object' ),
				'contacts_count' => array(
					'type'        => array( 'integer', 'null' ),
					'description' => 'Linked people the reader may see; only in lists.',
				),
				'last_activity'  => self::last_activity(),
				'created_at'     => self::time(),
				'updated_at'     => self::time(),
				'deleted_at'     => self::time(),
			)
		);
	}

	/**
	 * Type and time of the most recent timeline entry, or null.
	 *
	 * @return array<string, mixed>
	 */
	public static function last_activity(): array {
		return array(
			'type'       => array( 'object', 'null' ),
			'properties' => array(
				'type'       => self::string(),
				'created_at' => self::time(),
			),
		);
	}

	/**
	 * Writable organization properties.
	 *
	 * @return array<string, mixed>
	 */
	public static function organization_input(): array {
		return self::input(
			array(
				'name'          => self::string( 190 ),
				'vat_number'    => self::string( 30 ),
				'email'         => self::string( 190 ),
				'phone'         => self::string( 50 ),
				'website'       => self::string( 2048 ),
				'address_line'  => self::string( 255 ),
				'postal_code'   => self::string( 20 ),
				'city'          => self::string( 100 ),
				'country'       => array(
					'type'        => 'string',
					'maxLength'   => 2,
					'description' => 'ISO 3166-1 alpha-2 code, e.g. BE.',
				),
				'owner_user_id' => array(
					'type'    => array( 'integer', 'null' ),
					'minimum' => 1,
				),
				'fields'        => array(
					'type'        => 'object',
					'description' => 'Custom field values by field key; see kwazi/list-fields.',
				),
			)
		);
	}

	/**
	 * Style of forms (FormStyle): every property optional; as input '' or null removes it.
	 *
	 * @param bool $input For input ('' and null allowed).
	 * @return array<string, mixed>
	 */
	public static function form_style( bool $input = false ): array {
		$empty = $input ? array( '', null ) : array();
		$color = array(
			'type'    => $input ? array( 'string', 'null' ) : 'string',
			'pattern' => '^(#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}))?$',
		);
		$px    = static fn( int $min, int $max ) => array(
			'type'    => $input ? array( 'integer', 'string', 'null' ) : 'integer',
			'minimum' => $min,
			'maximum' => $max,
		);
		// WordPress validates a value by its type first: an enum without a type breaks on input.
		$enum   = static fn( array $options, string $type = 'string' ) => array(
			'type' => $input ? array( $type, 'string', 'null' ) : $type,
			'enum' => array_merge( $options, $empty ),
		);
		$weight = $enum( array( 400, 500, 600, 700 ), 'integer' );
		$fonts  = array_merge( array( 'theme' ), array_keys( FormStyle::SYSTEM_FONTS ), array_map( static fn( string $font ) => 'kwazi:' . $font, array_keys( FormStyle::KWAZI_FONTS ) ) );
		$props  = array(
			'font'                 => array(
				'type'        => $input ? array( 'string', 'null' ) : 'string',
				'description' => 'theme, ' . implode( ', ', array_slice( $fonts, 1 ) ) . ', or theme:<slug> for a font of the theme.',
			),
			'size'                 => $px( 12, 24 ),
			'color'                => $color,
			'label_size'           => $px( 12, 24 ),
			'label_weight'         => $weight,
			'label_style'          => $enum( array( 'normal', 'italic' ) ),
			'label_transform'      => $enum( array( 'none', 'uppercase' ) ),
			'label_color'          => $color,
			'heading_size'         => $px( 16, 40 ),
			'heading_weight'       => $weight,
			'heading_color'        => $color,
			'field_background'     => $color,
			'field_border'         => $color,
			'field_text'           => $color,
			'field_radius'         => $px( 0, 24 ),
			'focus_color'          => $color,
			'button_background'    => $color,
			'button_text'          => $color,
			'button_radius'        => $px( 0, 40 ),
			'button_weight'        => $weight,
			'button_transform'     => $enum( array( 'none', 'uppercase' ) ),
			'button_decoration'    => $enum( array( 'none', 'underline' ) ),
			'button_width'         => $enum( array( 'auto', 'full' ) ),
			'button_icon'          => $enum( FormStyle::ICONS ),
			'button_icon_position' => $enum( array( 'left', 'right' ) ),
			'error_color'          => $color,
			'background'           => $color,
			'container'            => $enum( array( 'card', 'plain' ) ),
			'form_width'           => $enum( array( 'normal', 'wide', 'full' ) ),
		);
		return self::object( $props, array() ) + ( $input ? array( 'default' => array() ) : array() );
	}

	/**
	 * Audit log entry as returned by Json::audit_entry().
	 *
	 * @return array<string, mixed>
	 */
	public static function audit_entry(): array {
		return self::object(
			array(
				'id'         => self::id(),
				'created_at' => self::time(),
				'user'       => array(
					'type'       => array( 'object', 'null' ),
					'properties' => array(
						'id'   => array( 'type' => 'integer' ),
						'name' => self::string(),
					),
				),
				'channel'    => array(
					'type'        => 'string',
					'description' => 'app, portal, api (Kwazi API key), ability (AI agent), import, system…',
				),
				'credential' => array(
					'type'        => array( 'string', 'null' ),
					'description' => 'Name of the API key or agent.',
				),
				'action'     => array(
					'type'        => 'string',
					'description' => 'Dotted action, e.g. contact.created, contacts.exported, api_key.used.',
				),
				'object'     => array(
					'type'        => array( 'object', 'null' ),
					'description' => 'What it was about. A null label means the person was erased.',
					'properties'  => array(
						'type'  => self::string(),
						'id'    => array( 'type' => array( 'string', 'null' ) ),
						'label' => array( 'type' => array( 'string', 'null' ) ),
					),
				),
				'details'    => array(
					'type'        => 'object',
					'description' => 'Names of changed fields, counts or from/to; never values of a contact.',
				),
			)
		);
	}

	/**
	 * Webhook as returned by Json::webhook().
	 *
	 * @return array<string, mixed>
	 */
	public static function webhook(): array {
		return self::object(
			array(
				'id'          => self::id(),
				'name'        => self::string( 190 ),
				'url'         => self::string( 500 ),
				'events'      => self::list( self::event() ),
				'active'      => array( 'type' => 'boolean' ),
				'paused'      => array(
					'type'        => array( 'string', 'null' ),
					'enum'        => array( 'failures', 'secret', null ),
					'description' => 'Why it stopped sending: failures (20 in a row; switch it on again) or secret (unreadable; make a new one). Null while it sends.',
				),
				'failures'    => array( 'type' => 'integer' ),
				'secret_hint' => array(
					'type'        => 'string',
					'description' => 'Last 4 characters of the signing secret. The secret itself is only returned when made.',
				),
				'created_at'  => self::time(),
				'updated_at'  => self::time(),
			)
		);
	}

	/**
	 * A webhook with its secret, returned once when created or regenerated.
	 *
	 * @return array<string, mixed>
	 */
	public static function webhook_with_secret(): array {
		return self::object(
			array(
				'webhook' => self::webhook(),
				'secret'  => array(
					'type'        => 'string',
					'description' => 'Signing secret (whsec_…). Shown only now: store it in the receiving app to verify X-Kwazi-Signature.',
				),
			)
		);
	}

	/**
	 * A Kwazi API key as listed (never the key itself).
	 *
	 * @return array<string, mixed>
	 */
	public static function api_key(): array {
		return self::object(
			array(
				'id'           => self::id(),
				'name'         => self::string( 60 ),
				'last4'        => array(
					'type'        => 'string',
					'description' => 'Last 4 characters of the key. The key itself is only returned when made.',
				),
				'owner'        => self::object(
					array(
						'id'   => array( 'type' => 'integer' ),
						'name' => self::string(),
					)
				),
				'created_at'   => self::time(),
				'last_used_at' => self::time(),
			)
		);
	}

	/**
	 * A public event name.
	 *
	 * @return array<string, mixed>
	 */
	public static function event(): array {
		return array(
			'type' => 'string',
			'enum' => array_keys( EventCatalog::EVENTS ),
		);
	}

	/**
	 * Webhook delivery as returned by Json::webhook_delivery().
	 *
	 * @return array<string, mixed>
	 */
	public static function webhook_delivery(): array {
		return self::object(
			array(
				'id'              => self::id(),
				'event'           => self::string(),
				'event_id'        => self::string(),
				'status'          => array(
					'type' => 'string',
					'enum' => WebhookDelivery::STATUSES,
				),
				'attempts'        => array( 'type' => 'integer' ),
				'response_code'   => array( 'type' => array( 'integer', 'null' ) ),
				'error'           => array( 'type' => array( 'string', 'null' ) ),
				'duration_ms'     => array( 'type' => 'integer' ),
				'next_attempt_at' => self::time(),
				'created_at'      => self::time(),
				'delivered_at'    => self::time(),
				'payload'         => array(
					'type'        => 'object',
					'description' => 'The body as sent: { event, id, occurred_at, data }.',
				),
			)
		);
	}

	/**
	 * Consent as returned by Json::consent().
	 *
	 * @return array<string, mixed>
	 */
	public static function consent(): array {
		return self::object(
			array(
				'purpose'  => self::string() + array( 'description' => 'What it is for, e.g. privacy or newsletter.' ),
				'granted'  => array( 'type' => 'boolean' ),
				'verified' => array(
					'type'        => 'boolean',
					'description' => 'Confirmed by the person (e.g. by email). Consent from a public form is not verified.',
				),
				'text'     => self::string() + array( 'description' => 'The text exactly as the person saw it.' ),
				'given_at' => self::time(),
			)
		);
	}

	/**
	 * Timeline entry as returned by Json::activity().
	 *
	 * @return array<string, mixed>
	 */
	public static function activity(): array {
		return self::object(
			array(
				'type'        => self::string(),
				'subject'     => self::string(),
				'body'        => self::string(),
				'data'        => array( 'type' => 'object' ),
				'channel'     => array(
					'type' => 'string',
					'enum' => Actor::CHANNELS,
				),
				'actor_label' => self::string(),
				'user_id'     => array( 'type' => array( 'integer', 'null' ) ),
				'contact'     => array(
					'type'        => array( 'object', 'null' ),
					'description' => 'The person an entry is about, in organization timelines and recent activity.',
					'properties'  => array(
						'id'   => self::id(),
						'name' => self::string(),
					),
				),
				'created_at'  => self::time(),
			)
		);
	}

	/**
	 * Link between a contact and an organization, from either side.
	 *
	 * @param string               $side   contact or organization.
	 * @param array<string, mixed> $schema Schema of that side.
	 * @return array<string, mixed>
	 */
	public static function link( string $side, array $schema ): array {
		return self::object(
			array(
				$side        => $schema,
				'role'       => array( 'type' => array( 'string', 'null' ) ),
				'is_primary' => array( 'type' => 'boolean' ),
			)
		);
	}

	/**
	 * Field definition as returned by Json::field().
	 *
	 * @return array<string, mixed>
	 */
	public static function field(): array {
		return self::object(
			array(
				'id'           => self::id(),
				'entity'       => self::entity(),
				'key'          => self::string(),
				'label'        => self::string(),
				'type'         => array(
					'type' => 'string',
					'enum' => FieldService::TYPES,
				),
				'options'      => self::list( self::string() ),
				'group'        => self::nullable_id(),
				'sort_order'   => array( 'type' => 'integer' ),
				'source'       => self::string(),
				'show_in_list' => array( 'type' => 'boolean' ),
				'archived'     => array( 'type' => 'boolean' ),
				'created_at'   => self::time(),
			)
		);
	}

	/**
	 * Field group as returned by Json::group().
	 *
	 * @return array<string, mixed>
	 */
	public static function group(): array {
		return self::object(
			array(
				'id'         => self::id(),
				'entity'     => self::entity(),
				'label'      => self::string(),
				'sort_order' => array( 'type' => 'integer' ),
			)
		);
	}

	/**
	 * Tag.
	 *
	 * @return array<string, mixed>
	 */
	public static function tag(): array {
		return self::object(
			array(
				'name'     => self::string(),
				'slug'     => self::string(),
				'contacts' => array(
					'type'        => 'integer',
					'description' => 'In lists: how many of the contacts you may see carry the tag.',
				),
			),
			array( 'name', 'slug' )
		);
	}

	/**
	 * Team member (WordPress user).
	 *
	 * @return array<string, mixed>
	 */
	public static function member(): array {
		return self::object(
			array(
				'id'   => array( 'type' => 'integer' ),
				'name' => self::string(),
			)
		);
	}

	/**
	 * Entity with custom fields.
	 *
	 * @return array<string, mixed>
	 */
	public static function entity(): array {
		return array(
			'type' => 'string',
			'enum' => array_keys( FieldService::ENTITIES ),
		);
	}

	/**
	 * Form as returned by Json::form().
	 *
	 * @return array<string, mixed>
	 */
	public static function form(): array {
		return self::object(
			array(
				'id'              => array( 'type' => 'integer' ),
				'name'            => self::string(),
				'status'          => array(
					'type' => 'string',
					'enum' => Form::STATUSES,
				),
				'definition'      => array(
					'type'        => 'object',
					'description' => 'elements (field, heading, paragraph, consent), submit_label, after_submit, notify, new_contacts. A field element links to a target such as contact.email or contact.fields.<key>; a consent element with marketing: true asks for confirmation by email.',
				),
				'submissions_30d' => array( 'type' => 'integer' ),
				'spam_30d'        => array( 'type' => 'integer' ),
				'used_on'         => array(
					'type'        => 'array',
					'description' => 'Pages, posts and templates that show the form (drafts only for who may edit them).',
					'items'       => self::object(
						array(
							'id'       => array( 'type' => 'integer' ),
							'title'    => self::string(),
							'status'   => self::string(),
							'url'      => array( 'type' => array( 'string', 'null' ) ),
							'edit_url' => array( 'type' => array( 'string', 'null' ) ),
						)
					),
				),
				'booking'         => array(
					'type'        => array( 'object', 'null' ),
					'description' => 'Set when booking uses the form as its details step: default (the default form of the site) and services (id, name). Such a form cannot be deleted or unpublished and keeps a required email field.',
				),
				'created_at'      => self::time(),
				'updated_at'      => self::time(),
			),
			array( 'id', 'name', 'status', 'definition', 'used_on', 'created_at', 'updated_at' )
		);
	}

	/**
	 * A service as the booking widget sees it (Json::public_service()): no buffers or internal settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function public_service(): array {
		return self::object(
			array(
				'id'               => self::id(),
				'name'             => self::string(),
				'description'      => self::string(),
				'duration_min'     => array( 'type' => 'integer' ),
				'price'            => array( 'type' => array( 'string', 'null' ) ),
				'location_type'    => self::string(),
				'location_details' => self::string(),
				'confirmation'     => self::string(),
				'staff'            => self::list(
					self::object(
						array(
							'id'   => array( 'type' => 'integer' ),
							'name' => self::string(),
						)
					)
				),
				'form_id'          => array( 'type' => array( 'integer', 'null' ) ),
			)
		);
	}

	/**
	 * Bookable service as returned by Json::service().
	 *
	 * @return array<string, mixed>
	 */
	public static function service(): array {
		$nullable_int = array( 'type' => array( 'integer', 'null' ) );
		return self::object(
			array(
				'id'               => self::id(),
				'name'             => self::string(),
				'description'      => self::string(),
				'duration_min'     => array( 'type' => 'integer' ),
				'buffer_before'    => array( 'type' => 'integer' ),
				'buffer_after'     => array( 'type' => 'integer' ),
				'price'            => array(
					'type'        => array( 'string', 'null' ),
					'description' => 'Shown only; Kwazi takes no payments in 1.0.',
				),
				'location_type'    => self::string(),
				'location_details' => self::string(),
				'confirmation'     => self::string(),
				'bookable_online'  => array( 'type' => 'boolean' ),
				'min_notice_min'   => $nullable_int,
				'max_advance_days' => $nullable_int,
				'form_id'          => $nullable_int,
				'sort_order'       => array( 'type' => 'integer' ),
				'staff'            => self::list( array( 'type' => 'integer' ) ),
				'archived'         => array( 'type' => 'boolean' ),
				'created_at'       => self::time(),
				'updated_at'       => self::time(),
			)
		);
	}

	/**
	 * Input of create-service and update-service.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function service_input(): array {
		return array(
			'name'             => self::string( 190 ),
			'description'      => self::string( 2000 ),
			'duration_min'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 1440,
			),
			'buffer_before'    => array(
				'type'        => 'integer',
				'minimum'     => 0,
				'maximum'     => 480,
				'description' => 'Minutes kept free before, only against other appointments; not shown to clients.',
			),
			'buffer_after'     => array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => 480,
			),
			'price'            => array(
				'type'        => array( 'string', 'null' ),
				'description' => 'For example "45" or "45.50"; shown only.',
			),
			'location_type'    => array(
				'type' => 'string',
				'enum' => \Kwazi\Domain\Booking\Service::LOCATIONS,
			),
			'location_details' => self::string( 255 ),
			'confirmation'     => array(
				'type'        => 'string',
				'enum'        => \Kwazi\Domain\Booking\Service::CONFIRMATIONS,
				'description' => 'auto confirms online bookings at once; review keeps them pending until the team confirms.',
			),
			'bookable_online'  => array( 'type' => 'boolean' ),
			'min_notice_min'   => array( 'type' => array( 'integer', 'null' ) ),
			'max_advance_days' => array( 'type' => array( 'integer', 'null' ) ),
			'sort_order'       => array( 'type' => 'integer' ),
			'staff'            => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'integer' ),
				'description' => 'WordPress user ids of the staff members who do it (see kwazi/list-staff).',
			),
		);
	}

	/**
	 * Weekly hours: per ISO weekday ("1" = Monday) a list of [start, end] blocks in local time.
	 *
	 * @return array<string, mixed>
	 */
	public static function hours(): array {
		$block = array(
			'type'     => 'array',
			'items'    => array(
				'type'    => 'string',
				'pattern' => '^\\d{2}:\\d{2}$',
			),
			'minItems' => 2,
			'maxItems' => 2,
		);
		$days  = array();
		foreach ( range( 1, 7 ) as $day ) {
			$days[ (string) $day ] = self::list( $block );
		}
		return array(
			'type'                 => 'object',
			'properties'           => $days,
			'additionalProperties' => false,
			'description'          => 'Per ISO weekday ("1" = Monday … "7" = Sunday) a list of ["09:00", "12:00"] blocks, local time of the business.',
		);
	}

	/**
	 * Staff member as returned by ScheduleService::team().
	 *
	 * @return array<string, mixed>
	 */
	public static function staff_member(): array {
		return self::object(
			array(
				'user_id'            => array( 'type' => 'integer' ),
				'name'               => self::string(),
				'hours'              => self::hours(),
				'services'           => self::list( self::id() ),
				'meeting_url'        => self::string(),
				'client_replies'     => array(
					'type'        => 'boolean',
					'description' => 'Clients reply to this staff member instead of the business, and calendar invitations come from them. Only the person sets it.',
				),
				'role'               => array(
					'type'        => 'string',
					'enum'        => array( 'manager', 'staff' ),
					'description' => 'manager manages Kwazi (settings, services, everyone\'s schedule); staff does appointments.',
				),
				'sees'               => array(
					'type'        => 'string',
					'enum'        => array( 'all', 'own' ),
					'description' => 'all contacts and appointments, or only their own.',
				),
				'invited'            => array(
					'type'        => 'boolean',
					'description' => 'Invited and not logged in yet.',
				),
				'name_is_login'      => array(
					'type'        => 'boolean',
					'description' => 'The name is still the login name (WordPress\' default, e.g. admin), which clients see.',
				),
				'access'             => array(
					'type'        => 'string',
					'enum'        => array( 'site_admin', 'kwazi_admin', 'staff' ),
					'description' => 'site_admin: everything on the website and in Kwazi; kwazi_admin: everything in Kwazi; staff: the rights of Settings → Roles.',
				),
				'roles_you_can_give' => self::list(
					array(
						'type' => 'string',
						'enum' => array( 'site_admin', 'kwazi_admin', 'staff' ),
					)
				),
				'can_remove'         => array( 'type' => 'boolean' ),
				'can_edit_link'      => array(
					'type'        => 'boolean',
					'description' => 'Whether the reader may change this meeting link (a website admin\'s only by them or another website admin).',
				),
				'can_rename'         => array(
					'type'        => 'boolean',
					'description' => 'Whether the reader may change this name (PATCH /staff/{user} with name).',
				),
			)
		);
	}

	/**
	 * Time off, extra hours or a closure, as returned by Json::schedule_exception().
	 *
	 * @return array<string, mixed>
	 */
	public static function schedule_exception(): array {
		$time = array( 'type' => array( 'string', 'null' ) );
		return self::object(
			array(
				'id'           => self::id(),
				'user_id'      => array( 'type' => array( 'integer', 'null' ) ),
				'date_from'    => self::string(),
				'date_to'      => self::string(),
				'start'        => $time,
				'end'          => $time,
				'type'         => self::string(),
				'label'        => self::string(),
				'appointments' => array(
					'type'        => 'integer',
					'description' => 'Active appointments (pending or confirmed) in this time off or closure, to move or cancel.',
				),
			)
		);
	}

	/**
	 * Booking settings (the business details are in the general settings); as input every property
	 * is optional.
	 *
	 * @param bool $input For input (nothing required, form_id not null).
	 * @return array<string, mixed>
	 */
	public static function booking_settings( bool $input = false ): array {
		$number = static fn( int $min, int $max, string $description ) => array(
			'type'        => 'integer',
			'minimum'     => $min,
			'maximum'     => $max,
			'description' => $description,
		);
		$props  = array(
			'slot_step'            => $number( 0, 240, 'Minutes between start times (0 = the length of the service; otherwise at least 5).' ),
			'min_notice_min'       => $number( 0, 43200, 'Default earliest start for visitors, in minutes from now.' ),
			'max_advance_days'     => $number( 1, 730, 'Default latest start for visitors, in days from now.' ),
			'cancel_notice_hours'  => $number( 0, 720, 'Visitors may cancel or move until this many hours before the start.' ),
			'late_cancel_text'     => self::string( 1000 ) + array( 'description' => 'Shown to a visitor when it is too late to cancel or move (empty = a standard text).' ),
			'reminder_enabled'     => array(
				'type'        => 'boolean',
				'description' => 'Send one reminder email before each confirmed appointment.',
			),
			'reminder_hours'       => $number( 1, 168, 'How many hours before the start the reminder goes out.' ),
			'terms_text'           => self::string( 1000 ) + array( 'description' => 'Plain text above the book button, e.g. a cancellation fee (empty = none).' ),
			'default_confirmation' => array(
				'type'        => 'string',
				'enum'        => array( 'auto', 'review' ),
				'description' => 'Confirmation mode of a new service that sets none: auto (confirmed at once) or review (the team confirms each request).',
			),
			'client_changes'       => array(
				'type'        => 'boolean',
				'description' => 'Visitors may cancel and move online with the link in their mail (until cancel_notice_hours before the start).',
			),
			'max_open_bookings'    => $number( 0, 50, 'Upcoming appointments (requested or confirmed) one contact can book online; 0 = no maximum. The team can always book more.' ),
			'form_id'              => array(
				'type'        => $input ? 'integer' : array( 'integer', 'null' ),
				'description' => 'Default form for the details step (see kwazi/list-forms); it must have a required email field.',
			),
		);
		return $input ? self::input( $props ) : self::object( $props );
	}

	/**
	 * Business details: in mails, calendar files and on the public pages.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function business(): array {
		return array(
			'name'    => self::string( 190 ),
			'address' => self::string( 255 ),
			'phone'   => self::string( 50 ),
			'email'   => self::string( 190 ) + array( 'description' => 'Business email: where clients reach the business and the reply-to of their mails. Cannot be changed through an ability.' ),
			'vat'     => self::string( 50 ),
		);
	}

	/**
	 * Settings → General (Fase 6c); as input only business, currency, country and ip_header.
	 *
	 * @param bool $input For input.
	 * @return array<string, mixed>
	 */
	public static function general_settings( bool $input = false ): array {
		$currency    = array(
			'type'        => 'string',
			'pattern'     => '^[A-Z]{3}$',
			'description' => 'Currency of prices (ISO 4217), e.g. EUR.',
		);
		$country     = array(
			'type'        => 'string',
			'enum'        => array_merge( array_keys( \Kwazi\Domain\Shared\PhoneNumber::COUNTRIES ), array( '' ) ),
			'description' => 'Country of the business (ISO 3166-1 alpha-2): imported and submitted phone numbers starting with 0 get its calling code. Empty keeps numbers as typed.',
		);
		$header      = array(
			'type'        => 'string',
			'description' => 'Proxy header with the visitor\'s address (e.g. HTTP_CF_CONNECTING_IP), or empty for the direct connection. Only choose one of a proxy the site is surely behind: anyone can send these headers.',
		);
		$attribution = array(
			'enabled'  => array(
				'type'        => 'boolean',
				'description' => 'Keep where contacts come from (first and last source), only after the visitor\'s consent.',
			),
			'consent'  => array(
				'type'        => 'string',
				'enum'        => \Kwazi\Domain\Settings\GeneralSettingsService::CONSENT_MODES,
				'description' => 'How the script learns about consent: auto (the WP Consent API, Complianz, CookieYes, Cookiebot, Borlabs Cookie, Google Consent Mode v2 or IAB TCF v2; wp_consent_api is taken as auto), Google Tag Manager (Kwazi loads nothing; paste the tag), or own code that calls kwaziAttribution.grant().',
			),
			'category' => array(
				'type'        => 'string',
				'enum'        => \Kwazi\Domain\Settings\GeneralSettingsService::CONSENT_CATEGORIES,
				'description' => 'Cookie category the script waits for.',
			),
		);
		if ( $input ) {
			return self::input(
				array(
					'business'    => self::input( self::business() ),
					'currency'    => $currency,
					'country'     => $country,
					'ip_header'   => $header,
					'attribution' => self::input( $attribution ),
				)
			);
		}
		return self::object(
			array(
				'business'        => self::object( self::business() ),
				'reply_to'        => self::string() + array( 'description' => 'Where replies of clients to their mails go: the business email, or empty when there is none (then clients cannot reply). Only shown to the owner.' ),
				'currency'        => $currency,
				'country'         => $country,
				'countries'       => self::list( self::string() ) + array( 'description' => 'Countries that can be chosen for phone numbers.' ),
				'ip_header'       => $header,
				'ip_headers'      => self::list( self::string() ) + array( 'description' => 'Headers that can be chosen.' ),
				'ip_headers_seen' => self::list( self::string() ) + array( 'description' => 'Which of them this request had.' ),
				'timezone'        => self::string() + array( 'description' => 'Time zone of WordPress (Settings → General of WordPress).' ),
				'week_start'      => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'maximum'     => 6,
					'description' => 'First day of the week in WordPress (0 = Sunday).',
				),
				'attribution'     => self::object(
					$attribution + array(
						'consent_api' => array(
							'type'        => 'boolean',
							'description' => 'Whether a plugin with the WP Consent API is active.',
						),
						'cookie_tools' => self::list( self::string() ) + array( 'description' => 'Active cookie tools Kwazi reads in auto mode, e.g. Complianz.' ),
						'script_url'  => self::string() + array( 'description' => 'URL of the attribution script, for the Google Tag Manager tag.' ),
					)
				),
			)
		);
	}

	/**
	 * Portal settings (Fase 5c); as input every property is optional and only the settings themselves.
	 *
	 * @param bool $input For input.
	 * @return array<string, mixed>
	 */
	public static function portal_settings( bool $input = false ): array {
		$props = array(
			'path'         => self::string( 50 ) + array( 'description' => 'Path of the portal on the site, e.g. kwazi for /kwazi/: lower-case letters, digits and hyphens. A path a page, post or other route uses cannot be chosen.' ),
			'staff_out'    => array(
				'type'        => 'boolean',
				'description' => 'Users with only the Kwazi staff role are sent from wp-admin to the portal.',
			),
			'require_2fa'  => array(
				'type'        => 'boolean',
				'description' => 'Everyone with a Kwazi role needs active two-factor login (from a 2FA plugin) for the app, the portal and the API through a browser login.',
			),
			'idle_hours'   => array(
				'type'        => 'integer',
				'enum'        => array( 1, 8, 24 ),
				'description' => 'Sign a Kwazi user out after this many hours without a request.',
			),
			'logo_id'      => array(
				'type'        => array( 'integer', 'null' ),
				'description' => 'Image from the media library for the portal, its login screen and the booking page; null = the business name.',
			),
			'powered_by'   => array(
				'type'        => 'boolean',
				'description' => 'Show a small "Powered by Kwazi" on the booking widget and page, the portal login and client emails. Off unless turned on.',
			),
			'booking_page' => array(
				'type'        => 'boolean',
				'description' => 'The booking widget on its own page without the theme, at the portal path + /book (or /book on the portal host). Off unless turned on.',
			),
			'host'         => self::string( 253 ) + array( 'description' => 'Own (sub)domain of the portal, e.g. team.example.com; "" for none. The portal moves there once kwazi/check-portal-host passed.' ),
		);
		if ( $input ) {
			return self::input( $props );
		}
		return self::object(
			$props + array(
				'url'              => array(
					'type'        => 'string',
					'format'      => 'uri',
					'description' => 'Address of the portal.',
				),
				'pretty_urls'      => array(
					'type'        => 'boolean',
					'description' => 'Whether the site has pretty permalinks. Without them the portal is at ?kwazi_portal=1 and path has no effect.',
				),
				'path_status'      => array(
					'type'        => array( 'string', 'null' ),
					'description' => 'in_use when a page or post took the path later: it wins, and the portal does not open there.',
				),
				'logo_url'         => array( 'type' => array( 'string', 'null' ) ),
				'two_factor'       => array(
					'type'        => array( 'string', 'null' ),
					'description' => 'The active 2FA plugin; require_2fa needs one.',
				),
				'login_protection' => array(
					'type'        => array( 'string', 'null' ),
					'description' => 'The plugin that limits failed logins; null when Kwazi does it.',
				),
				'site_admin'       => array(
					'type'        => 'boolean',
					'description' => 'Whether this user is a site administrator: only they may change host and require_2fa.',
				),
				'booking_url'      => array(
					'type'   => 'string',
					'format' => 'uri',
				),
				'host_reachable'   => array(
					'type'        => 'boolean',
					'description' => 'The last check reached this site on the host.',
				),
				'host_https'       => array(
					'type'        => 'boolean',
					'description' => 'The last check reached it over HTTPS with a valid certificate.',
				),
				'host_checked_at'  => array(
					'type'   => array( 'string', 'null' ),
					'format' => 'date-time',
				),
				'host_active'      => array(
					'type'        => 'boolean',
					'description' => 'The portal is on the host (both checks passed).',
				),
			)
		);
	}

	/**
	 * Whether a path is free for the portal.
	 *
	 * @return array<string, mixed>
	 */
	public static function portal_path(): array {
		return self::object(
			array(
				'path'   => self::string(),
				'status' => array(
					'type'        => array( 'string', 'null' ),
					'enum'        => array( 'invalid', 'reserved', 'in_use', null ),
					'description' => 'null when the path is free.',
				),
				'url'    => array(
					'type'   => 'string',
					'format' => 'uri',
				),
			)
		);
	}

	/**
	 * The overview as returned by Json::overview(); the parts of an app that is off are null.
	 *
	 * @return array<string, mixed>
	 */
	public static function overview(): array {
		$count = array( 'type' => 'integer' );
		$list  = self::list( self::appointment() );
		return self::object(
			array(
				'today'        => array( 'type' => array( 'object', 'null' ) ) + self::object(
					array(
						'total'        => $count,
						'upcoming'     => $count,
						'appointments' => $list,
					)
				),
				'requests'     => array( 'type' => array( 'object', 'null' ) ) + self::object(
					array(
						'total'           => $count,
						'appointments'    => $list,
						'review_services' => array( 'type' => 'boolean' ),
					)
				),
				'new_contacts' => self::object(
					array(
						'total' => $count,
						'since' => self::time(),
					)
				),
				'submissions'  => array( 'type' => array( 'object', 'null' ) ) + self::object(
					array(
						'received' => $count,
						'since'    => self::time(),
					)
				),
				'activity'     => self::list( self::activity() ),
				'sources'      => self::object(
					array(
						'since' => self::time(),
						'first' => self::list( self::source_count() ) + array( 'description' => 'New contacts since then by their first source, most first; source "" = unknown (e.g. without cookie consent).' ),
						'last'  => self::list( self::source_count() ) + array( 'description' => 'The same by their last source.' ),
					)
				),
			)
		);
	}

	/**
	 * Number of new contacts with one source and medium.
	 *
	 * @return array<string, mixed>
	 */
	public static function source_count(): array {
		return self::object(
			array(
				'source' => self::string(),
				'medium' => self::string(),
				'count'  => array( 'type' => 'integer' ),
			)
		);
	}

	/**
	 * An own appointment of a logged-in client, as Json::own_appointment() (the manage view plus its id).
	 *
	 * @return array<string, mixed>
	 */
	public static function own_appointment(): array {
		$text = array( 'type' => 'string' );
		$pair = self::object(
			array(
				'id'   => array( 'type' => array( 'string', 'integer', 'null' ) ),
				'name' => $text,
			)
		);
		return self::object(
			array(
				'id'           => self::id(),
				'status'       => $text,
				'service'      => $pair,
				'staff'        => $pair,
				'starts_at'    => self::time(),
				'ends_at'      => self::time(),
				'location'     => self::object(
					array(
						'type'    => array( 'type' => array( 'string', 'null' ) ),
						'details' => $text,
					)
				),
				'meeting_url'  => array( 'type' => array( 'string', 'null' ) ),
				'can_change'   => array( 'type' => 'boolean' ),
				'can_move'     => array(
					'type'        => 'boolean',
					'description' => 'Whether it can still be moved online; false when the service is no longer bookable online, while cancelling may still be possible (can_change).',
				),
				'change_until' => self::time(),
				'late_text'    => $text,
				'business'     => array(
					'type'                 => 'object',
					'additionalProperties' => $text,
				),
			)
		);
	}

	/**
	 * Free start time.
	 *
	 * @return array<string, mixed>
	 */
	public static function slot(): array {
		return self::object(
			array(
				'start' => self::time(),
				'staff' => self::list( array( 'type' => 'integer' ) ),
			)
		);
	}

	/**
	 * Appointment as returned by Json::appointment().
	 *
	 * @return array<string, mixed>
	 */
	public static function appointment(): array {
		$nullable = array( 'type' => array( 'string', 'null' ) );
		return self::object(
			array(
				'id'            => self::id(),
				'status'        => self::string(),
				'service'       => self::object(
					array(
						'id'   => self::nullable_id(),
						'name' => self::string(),
					)
				),
				'staff'         => self::object( array( 'id' => array( 'type' => 'integer' ) ) ),
				'contact'       => array(
					'type'       => array( 'object', 'null' ),
					'properties' => array(
						// Null when the reader may not open the contact: then name, email and phone are
						// what the visitor typed in the online booking.
						'id'    => self::nullable_id(),
						'name'  => self::string(),
						'email' => $nullable,
						'phone' => self::string(),
					),
				),
				'starts_at'     => self::time(),
				'ends_at'       => self::time(),
				'location'      => self::object(
					array(
						'type'    => self::string(),
						'details' => self::string(),
					)
				),
				'meeting_url'   => $nullable,
				'notes'         => self::string(),
				'source'        => self::string(),
				'submission'    => $nullable,
				'cancel_reason' => $nullable,
				'created_at'    => self::time(),
				'updated_at'    => self::time(),
			)
		);
	}

	/**
	 * Form template as returned by FormService::templates().
	 *
	 * @return array<string, mixed>
	 */
	public static function form_template(): array {
		return self::object(
			array(
				'key'         => self::string(),
				'name'        => self::string(),
				'description' => self::string(),
				'definition'  => array( 'type' => 'object' ),
			),
			array( 'key', 'name', 'description', 'definition' )
		);
	}

	/**
	 * Form submission as returned by Json::submission().
	 *
	 * @return array<string, mixed>
	 */
	public static function submission(): array {
		$ref = array(
			'type'       => array( 'object', 'null' ),
			'properties' => array(
				'id'   => self::id(),
				'name' => self::string(),
			),
		);
		return self::object(
			array(
				'id'           => self::id(),
				'form'         => self::object(
					array(
						'id'   => array( 'type' => 'integer' ),
						'name' => self::string(),
					)
				),
				'status'       => array(
					'type' => 'string',
					'enum' => Submission::STATUSES,
				),
				'result'       => array(
					'type' => array( 'string', 'null' ),
					'enum' => array_merge( Submission::RESULTS, array( null ) ),
				),
				'contact'      => $ref,
				'organization' => $ref,
				'values'       => array(
					'type'        => 'object',
					'description' => 'Values as submitted, by target (e.g. contact.email); consent.<purpose> holds the consent text the visitor accepted.',
				),
				'page'         => self::string(),
				'spam_reason'  => array( 'type' => array( 'string', 'null' ) ),
				'error'        => array( 'type' => array( 'string', 'null' ) ),
				'created_at'   => self::time(),
			)
		);
	}

	/**
	 * Import job.
	 *
	 * @return array<string, mixed>
	 */
	public static function import(): array {
		$count = array( 'type' => 'integer' );
		return self::object(
			array(
				'id'          => self::id(),
				'file_name'   => self::string(),
				'status'      => array(
					'type' => 'string',
					'enum' => Import::STATUSES,
				),
				'headers'     => self::list( self::string() ),
				'mapping'     => array_merge( self::list( self::string() ), array( 'description' => 'Target per column, in column order: first_name, last_name, email, phone, status, source, tags, fields.<key>, or "" to skip the column.' ) ),
				'options'     => self::object(
					array(
						'duplicates' => array(
							'type' => 'string',
							'enum' => array( 'fill_empty', 'skip', 'overwrite' ),
						),
						'tag'        => self::string(),
					)
				),
				'preview'     => self::list( self::list( self::string() ) ),
				'totals'      => self::object(
					array(
						'rows'      => $count,
						'processed' => $count,
						'created'   => $count,
						'updated'   => $count,
						'skipped'   => $count,
						'failed'    => $count,
					),
					array()
				),
				'errors'      => self::list(
					self::object(
						array(
							'row'   => $count,
							'error' => self::string(),
						)
					)
				),
				'created_at'  => self::time(),
				'finished_at' => self::time(),
			)
		);
	}
}
