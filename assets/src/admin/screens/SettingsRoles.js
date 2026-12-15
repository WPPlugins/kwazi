/**
 * Settings → Roles & visibility (mockup Rollen): which records each role sees and what it may do
 * in Kwazi. The administrator is fixed; other WordPress roles can be added. The row about
 * Kwazi API keys is the setting of API & keys.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, useResource } from '../lib/api';
import config from '../lib/config';
import SettingsNav from '../components/SettingsNav';
import { Button, Check, ErrorNotice, Loading, Notice } from '../components/ui';

const VIEW = 'kwazi_view_contacts';
const MANAGE = 'kwazi_manage_crm';

const GROUPS = [
	[
		__( 'Access', 'kwazi' ),
		[
			[
				VIEW,
				__(
					'Open Kwazi: see contacts, organizations, calendar and submissions',
					'kwazi'
				),
			],
		],
	],
	[
		__( 'Contacts & organizations', 'kwazi' ),
		[
			[ 'kwazi_edit_contacts', __( 'Create and edit', 'kwazi' ) ],
			[ 'kwazi_delete_contacts', __( 'Delete and merge', 'kwazi' ) ],
			[ 'kwazi_import_contacts', __( 'Import', 'kwazi' ) ],
			[ 'kwazi_export_contacts', __( 'Export', 'kwazi' ) ],
		],
	],
	[
		__( 'Calendar & booking', 'kwazi' ),
		[
			[
				'kwazi_manage_bookings',
				__(
					'Book, move and cancel appointments, and set their own hours',
					'kwazi'
				),
			],
		],
	],
	[
		__( 'Forms', 'kwazi' ),
		[
			[
				'kwazi_manage_forms',
				__( 'Build forms and handle submissions', 'kwazi' ),
			],
		],
	],
	[
		__( 'Administration', 'kwazi' ),
		[
			[
				MANAGE,
				__(
					'Settings, services, team hours and inviting people',
					'kwazi'
				),
			],
			[
				'kwazi_manage_integrations',
				__( 'Connected apps, webhooks and the audit log', 'kwazi' ),
			],
		],
	],
];

const ERRORS = {
	needs_view: __( 'Every permission also needs “Open Kwazi”.', 'kwazi' ),
	self_lockout: __(
		'You can’t take “Settings” away from your own role: you’d lock yourself out.',
		'kwazi'
	),
	locked: __(
		'Website admins and Kwazi admins can always do everything.',
		'kwazi'
	),
	open_registration: __(
		'Anyone who signs up on your website gets this role, so it can’t get access to Kwazi. Turn off “Anyone can register” in WordPress (Settings → General), or choose another role.',
		'kwazi'
	),
};

/**
 * Roles & visibility screen.
 *
 * @return {Element} Screen.
 */
export default function SettingsRoles() {
	const roles = useResource( '/settings/roles' );
	const access = useResource(
		config.can.integrations ? '/settings/api-access' : null
	);
	const [ draft, setDraft ] = useState( null );
	const [ passwords, setPasswords ] = useState( null );
	const [ adding, setAdding ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ saved, setSaved ] = useState( false );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		if ( roles.data ) {
			// A role the reader may not change (a Kwazi admin: only Kwazi staff) shows as fixed.
			setDraft(
				roles.data.roles.map( ( r ) => ( {
					...r,
					locked: r.locked || false === r.editable,
				} ) )
			);
		}
	}, [ roles.data ] );
	useEffect( () => {
		if ( access.data ) {
			setPasswords( access.data.roles );
		}
	}, [ access.data ] );

	const change = ( role, patch ) => {
		setSaved( false );
		setDraft( ( list ) =>
			list.map( ( r ) => ( r.role === role ? { ...r, ...patch } : r ) )
		);
	};

	// Without "Open Kwazi" no other right makes sense, and any right brings it along.
	const toggle = ( column, capability, on ) => {
		let next = on
			? [ ...column.capabilities, capability ]
			: column.capabilities.filter( ( c ) => c !== capability );
		if ( VIEW === capability && ! on ) {
			next = [];
		} else if ( on && ! next.includes( VIEW ) ) {
			next.push( VIEW );
		}
		change( column.role, { capabilities: next } );
	};

	const add = () => {
		const role = roles.data.available.find( ( r ) => r.role === adding );
		if ( ! role ) {
			return;
		}
		setSaved( false );
		setDraft( ( list ) => [
			...list,
			{
				...role,
				capabilities: [ VIEW ],
				visibility: 'all',
				locked: false,
			},
		] );
		setAdding( '' );
	};

	const save = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		setError( null );
		try {
			const before = Object.fromEntries(
				roles.data.roles.map( ( r ) => [ r.role, r ] )
			);
			for ( const column of draft ) {
				const was = before[ column.role ];
				if (
					column.locked ||
					( was &&
						was.visibility === column.visibility &&
						[ ...was.capabilities ].sort().join() ===
							[ ...column.capabilities ].sort().join() )
				) {
					continue;
				}
				await api.patch(
					`/settings/roles/${ encodeURIComponent( column.role ) }`,
					column.capabilities.length
						? {
								capabilities: column.capabilities,
								visibility: column.visibility,
							}
						: { capabilities: [] }
				);
			}
			if ( passwords && passwords.join() !== access.data.roles.join() ) {
				// Only roles that still have Kwazi rights can be chosen.
				const kept = draft
					.filter( ( r ) => r.capabilities.length )
					.map( ( r ) => r.role );
				await api.patch( '/settings/api-access', {
					roles: passwords.filter( ( r ) => kept.includes( r ) ),
				} );
				access.reload();
			}
			roles.reload();
			setSaved( true );
		} catch ( err ) {
			setError( err );
		}
		setBusy( false );
	};

	const columns = draft || [];
	const addable = ( roles.data?.available || [] ).filter(
		( r ) => ! columns.some( ( c ) => c.role === r.role )
	);
	const problem = error?.details
		? Object.values( error.details )
				.map( ( code ) => ERRORS[ code ] )
				.find( Boolean )
		: null;

	return (
		<div className="kw-screen kw-settings">
			<SettingsNav current="roles" />
			<div className="kw-settings__body">
				<header className="kw-header">
					<div className="kw-header__text">
						<h1>{ __( 'Roles & access', 'kwazi' ) }</h1>
						<p className="kw-muted">
							{ __(
								'What each role can see and do. This applies everywhere: in Kwazi, the portal, exports, connected apps and AI assistants.',
								'kwazi'
							) }
						</p>
					</div>
				</header>
				<ErrorNotice error={ roles.error } />
				{ ! draft && ! roles.error && <Loading /> }
				{ draft && (
					<form className="kw-form" onSubmit={ save } noValidate>
						{ saved && (
							<Notice status="success">
								{ __( 'Settings saved.', 'kwazi' ) }
							</Notice>
						) }
						{ problem ? (
							<Notice status="error">{ problem }</Notice>
						) : (
							<ErrorNotice error={ error } />
						) }
						{ columns
							.filter(
								( c ) => c.signup && c.capabilities.length
							)
							.map( ( c ) => (
								<Notice key={ c.role } status="warning">
									{ sprintf(
										/* translators: %s: role */
										__(
											'Anyone who signs up on your website gets the role %s, and with it access to Kwazi. Remove the role here, or turn off “Anyone can register” in WordPress (Settings → General).',
											'kwazi'
										),
										c.name
									) }
								</Notice>
							) ) }
						<fieldset disabled={ busy } className="kw-form">
							<section className="kw-card kw-form">
								<h2>
									{ __( 'What each role can see', 'kwazi' ) }
								</h2>
								{ columns
									.filter( ( c ) => c.capabilities.length )
									.map( ( column ) => (
										<Visibility
											key={ column.role }
											column={ column }
											onChange={ ( visibility ) =>
												change( column.role, {
													visibility,
												} )
											}
										/>
									) ) }
							</section>

							<section className="kw-card kw-card--flush">
								<div className="kw-card__head">
									<h2>
										{ __(
											'What each role can do',
											'kwazi'
										) }
									</h2>
								</div>
								<div className="kw-table-wrap">
									<table className="kw-table kw-matrix">
										<thead>
											<tr>
												<th>
													{ __(
														'Permission',
														'kwazi'
													) }
												</th>
												{ columns.map( ( c ) => (
													<th key={ c.role }>
														{ c.name }
														{ ! c.locked &&
															'kwazi_staff' !==
																c.role && (
																<>
																	<br />
																	<Button
																		variant="link"
																		onClick={ () =>
																			change(
																				c.role,
																				{
																					capabilities:
																						[],
																				}
																			)
																		}
																	>
																		{ __(
																			'Remove',
																			'kwazi'
																		) }
																	</Button>
																</>
															) }
													</th>
												) ) }
											</tr>
										</thead>
										<tbody>
											{ GROUPS.map(
												( [ group, rows ] ) => [
													<tr
														key={ group }
														className="kw-matrix__group"
													>
														<th
															colSpan={
																columns.length +
																1
															}
														>
															{ group }
														</th>
													</tr>,
													...rows.map(
														( [
															capability,
															label,
														] ) => (
															<tr
																key={
																	capability
																}
															>
																<td>
																	{ label }
																</td>
																{ columns.map(
																	( c ) => (
																		<td
																			key={
																				c.role
																			}
																		>
																			<Check
																				checked={ c.capabilities.includes(
																					capability
																				) }
																				disabled={
																					c.locked
																				}
																				onChange={ (
																					on
																				) =>
																					toggle(
																						c,
																						capability,
																						on
																					)
																				}
																			>
																				<span className="screen-reader-text">
																					{ sprintf(
																						/* translators: 1: permission, 2: role */
																						__(
																							'%1$s for %2$s',
																							'kwazi'
																						),
																						label,
																						c.name
																					) }
																				</span>
																			</Check>
																		</td>
																	)
																) }
															</tr>
														)
													),
												]
											) }
											{ passwords && (
												<tr>
													<td>
														{ __(
															'Make API keys to connect apps',
															'kwazi'
														) }
													</td>
													{ columns.map( ( c ) => (
														<td key={ c.role }>
															<Check
																checked={ passwords.includes(
																	c.role
																) }
																disabled={
																	! c
																		.capabilities
																		.length
																}
																onChange={ (
																	on
																) => {
																	setSaved(
																		false
																	);
																	setPasswords(
																		on
																			? [
																					...passwords,
																					c.role,
																				]
																			: passwords.filter(
																					(
																						r
																					) =>
																						r !==
																						c.role
																				)
																	);
																} }
															>
																<span className="screen-reader-text">
																	{ sprintf(
																		/* translators: %s: role */
																		__(
																			'API keys for %s',
																			'kwazi'
																		),
																		c.name
																	) }
																</span>
															</Check>
														</td>
													) ) }
												</tr>
											) }
										</tbody>
									</table>
								</div>
							</section>

							{ addable.length > 0 && (
								<div className="kw-actions">
									<label
										className="screen-reader-text"
										htmlFor="kw-add-role"
									>
										{ __( 'Role to add', 'kwazi' ) }
									</label>
									<select
										id="kw-add-role"
										value={ adding }
										onChange={ ( e ) =>
											setAdding( e.target.value )
										}
									>
										<option value="">
											{ __(
												'Choose a WordPress role…',
												'kwazi'
											) }
										</option>
										{ addable.map( ( r ) => (
											<option
												key={ r.role }
												value={ r.role }
											>
												{ r.name }
											</option>
										) ) }
									</select>
									<Button
										disabled={ ! adding }
										onClick={ add }
									>
										{ __( 'Add a role', 'kwazi' ) }
									</Button>
								</div>
							) }

							<div className="kw-actions">
								<Button
									variant="primary"
									type="submit"
									disabled={ busy }
								>
									{ __( 'Save settings', 'kwazi' ) }
								</Button>
							</div>
						</fieldset>
					</form>
				) }
			</div>
		</div>
	);
}

/**
 * The visibility of one role.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.column   Role.
 * @param {Function} props.onChange Called with all or own.
 * @return {Element} Choice.
 */
function Visibility( { column, onChange } ) {
	// Integrations show every contact too (webhook payloads, audit log).
	const fixed =
		column.locked ||
		column.capabilities.includes( MANAGE ) ||
		column.capabilities.includes( 'kwazi_manage_integrations' );
	const name = `kw-visibility-${ column.role }`;
	return (
		<fieldset className="kw-choices">
			<legend>{ column.name }</legend>
			{ fixed ? (
				<p className="kw-muted">
					{ __(
						'Manages Kwazi or its integrations, so sees all contacts and appointments.',
						'kwazi'
					) }
				</p>
			) : (
				[
					[
						'all',
						__( 'All contacts and appointments', 'kwazi' ),
						__(
							'Good for small teams where everyone helps every client.',
							'kwazi'
						),
					],
					[
						'own',
						__( 'Only their own', 'kwazi' ),
						__(
							'Contacts they own, and appointments assigned to them.',
							'kwazi'
						),
					],
				].map( ( [ value, label, hint ] ) => (
					<label
						key={ value }
						className="kw-choice"
						htmlFor={ `${ name }-${ value }` }
					>
						<input
							id={ `${ name }-${ value }` }
							type="radio"
							name={ name }
							value={ value }
							checked={ column.visibility === value }
							onChange={ () => onChange( value ) }
						/>
						<span>
							{ label }
							<span className="kw-muted">{ hint }</span>
						</span>
					</label>
				) )
			) }
		</fieldset>
	);
}
