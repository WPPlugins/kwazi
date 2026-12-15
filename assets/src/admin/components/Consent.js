/**
 * What may be shared with Kwazi: anonymous statistics with exactly what they send, and the
 * company profile for product news. Used by the setup guide and Settings → Privacy & data, so
 * both ask the same thing in the same words.
 */
import { __ } from '@wordpress/i18n';
import { Check, Field } from './ui';

const SECTORS = {
	beauty: __( 'Beauty and hair', 'kwazi' ),
	health: __( 'Health and therapy', 'kwazi' ),
	fitness: __( 'Sports and fitness', 'kwazi' ),
	coaching: __( 'Coaching', 'kwazi' ),
	consulting: __( 'Consulting and services', 'kwazi' ),
	education: __( 'Education and training', 'kwazi' ),
	real_estate: __( 'Real estate', 'kwazi' ),
	trades: __( 'Trades and repairs', 'kwazi' ),
	hospitality: __( 'Hospitality and events', 'kwazi' ),
	retail: __( 'Retail', 'kwazi' ),
	creative: __( 'Creative and agency', 'kwazi' ),
	legal_finance: __( 'Legal and finance', 'kwazi' ),
	other: __( 'Other', 'kwazi' ),
};

const TEAM_SIZES = {
	1: __( 'Just me', 'kwazi' ),
	'2-5': __( '2–5 people', 'kwazi' ),
	'6-20': __( '6–20 people', 'kwazi' ),
	'21-50': __( '21–50 people', 'kwazi' ),
	'51+': __( 'More than 50', 'kwazi' ),
};
/**
 * The body for PATCH /settings/telemetry.
 *
 * @param {{stats: boolean, profile: boolean, data: Object}} value Choices.
 * @return {Object} Body.
 */
export function consentBody( { stats, profile, data } ) {
	return { stats, profile, ...( profile ? { profile_data: data } : {} ) };
}

/**
 * The two choices, the preview and the profile.
 *
 * @param {Object}                                                            props          Props.
 * @param {{stats: boolean, profile: boolean, data: Object}}                  props.value    Choices.
 * @param {Object}                                                            props.payload  What the statistics send.
 * @param {(value: {stats: boolean, profile: boolean, data: Object}) => void} props.onChange Called with new choices.
 * @return {Element} Choices.
 */
export function Consent( { value, payload, onChange } ) {
	const { stats, profile, data } = value;
	const set = ( patch ) => onChange( { ...value, ...patch } );
	const setData = ( patch ) => set( { data: { ...data, ...patch } } );
	const field = ( key, label, type = 'text' ) => (
		<Field label={ label }>
			<input
				type={ type }
				value={ data[ key ] }
				onChange={ ( e ) => setData( { [ key ]: e.target.value } ) }
			/>
		</Field>
	);
	return (
		<>
			<Check
				checked={ stats }
				onChange={ ( on ) => set( { stats: on } ) }
			>
				{ __( 'Share anonymous usage statistics', 'kwazi' ) }
			</Check>
			<p className="kw-muted kw-setup__hint">
				{ __(
					'This helps us decide what to build next. Once a week we get your Kwazi, WordPress and PHP version, your language, which apps you use and rough numbers (like “100–1,000 contacts”). Never names, email addresses, content or your website address.',
					'kwazi'
				) }
			</p>
			<details className="kw-setup__payload">
				<summary>{ __( 'See exactly what is sent', 'kwazi' ) }</summary>
				<pre>
					{ JSON.stringify(
						stats && ! payload.install_id
							? {
									install_id: __(
										'(a random code, made when you agree)',
										'kwazi'
									),
									...payload,
								}
							: payload,
						null,
						2
					) }
				</pre>
			</details>

			<Check
				checked={ profile }
				onChange={ ( on ) => set( { profile: on } ) }
			>
				{ __( 'Keep me posted about Kwazi', 'kwazi' ) }
			</Check>
			<p className="kw-muted kw-setup__hint">
				{ __(
					'Now and then: product news and early access to new features. We first send you an email to confirm, and you can unsubscribe with one click.',
					'kwazi'
				) }
			</p>
			{ profile && (
				<div className="kw-grid">
					{ field( 'company', __( 'Company', 'kwazi' ) ) }
					{ field( 'website', __( 'Website', 'kwazi' ), 'url' ) }
					{ field( 'name', __( 'Your name', 'kwazi' ) ) }
					{ field( 'email', __( 'Email', 'kwazi' ), 'email' ) }
					<Field label={ __( 'Sector', 'kwazi' ) }>
						<select
							value={ data.sector }
							onChange={ ( e ) =>
								setData( { sector: e.target.value } )
							}
						>
							<option value="">
								{ __( 'Choose a sector', 'kwazi' ) }
							</option>
							{ Object.entries( SECTORS ).map(
								( [ key, label ] ) => (
									<option key={ key } value={ key }>
										{ label }
									</option>
								)
							) }
						</select>
					</Field>
					<Field label={ __( 'Team size', 'kwazi' ) }>
						<select
							value={ data.team_size }
							onChange={ ( e ) =>
								setData( { team_size: e.target.value } )
							}
						>
							<option value="">
								{ __( 'Choose', 'kwazi' ) }
							</option>
							{ Object.entries( TEAM_SIZES ).map(
								( [ key, label ] ) => (
									<option key={ key } value={ key }>
										{ label }
									</option>
								)
							) }
						</select>
					</Field>
				</div>
			) }
		</>
	);
}
