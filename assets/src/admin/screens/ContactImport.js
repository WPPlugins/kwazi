/**
 * CSV import in four steps: upload, map columns, duplicates, import (with progress and result).
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { api, download, useResource } from '../lib/api';
import { decodeCsv, MAX_BYTES } from '../lib/csv';
import { errorMessage, formatNumber } from '../lib/format';
import { href } from '../lib/router';
import {
	Button,
	ButtonLink,
	ErrorNotice,
	Field,
	FileButton,
	Notice,
} from '../components/ui';

const STEPS = [
	__( 'Choose file', 'kwazi' ),
	__( 'Match columns', 'kwazi' ),
	__( 'Existing contacts', 'kwazi' ),
	__( 'Import', 'kwazi' ),
];

const STANDARD = {
	first_name: __( 'First name', 'kwazi' ),
	last_name: __( 'Last name', 'kwazi' ),
	email: __( 'Email', 'kwazi' ),
	phone: __( 'Phone', 'kwazi' ),
	status: __( 'Status', 'kwazi' ),
	source: __( 'Source', 'kwazi' ),
	tags: __( 'Tags', 'kwazi' ),
	'attribution.first.source': __( 'First source', 'kwazi' ),
	'attribution.first.medium': __( 'First source: medium', 'kwazi' ),
	'attribution.first.campaign': __( 'First source: campaign', 'kwazi' ),
	'attribution.last.source': __( 'Last source', 'kwazi' ),
	'attribution.last.medium': __( 'Last source: medium', 'kwazi' ),
	'attribution.last.campaign': __( 'Last source: campaign', 'kwazi' ),
};

const DUPLICATES = {
	fill_empty: [
		__( 'Only fill in what’s missing (recommended)', 'kwazi' ),
		__(
			'A contact you already have keeps their details. Only empty details are filled in from the file.',
			'kwazi'
		),
	],
	skip: [
		__( 'Leave them as they are', 'kwazi' ),
		__( 'Contacts you already have don’t change.', 'kwazi' ),
	],
	overwrite: [
		__( 'Use the details from the file', 'kwazi' ),
		__(
			'Details in the file replace what you had. Empty cells never delete anything.',
			'kwazi'
		),
	],
};

/**
 * Import wizard screen.
 *
 * @return {Element} Screen.
 */
export default function ContactImport() {
	const [ job, setJob ] = useState( null );
	const [ step, setStep ] = useState( 0 );
	const [ error, setError ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const fields = useResource( '/fields', { entity: 'contact' } );

	const targets = {
		...STANDARD,
		...Object.fromEntries(
			( fields.data || [] ).map( ( field ) => [
				`fields.${ field.key }`,
				field.label,
			] )
		),
	};

	const run = async ( action ) => {
		setBusy( true );
		setError( null );
		try {
			await action();
		} catch ( e ) {
			setError( e );
		}
		setBusy( false );
	};

	// While the import runs, every poll also processes the next batch on the server.
	const running = 'running' === job?.status;
	useEffect( () => {
		if ( ! running ) {
			return;
		}
		const timer = setTimeout(
			() =>
				api
					.get( `/imports/${ job.id }` )
					.then( setJob )
					.catch( setError ),
			1000
		);
		return () => clearTimeout( timer );
	}, [ running, job ] );

	return (
		<div className="kw-screen">
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>{ __( 'Import contacts', 'kwazi' ) }</h1>
					<p className="kw-muted">
						{ __(
							'From a CSV file, for example saved from Excel or Google Sheets, or exported from another program.',
							'kwazi'
						) }
					</p>
				</div>
			</header>

			<ol className="kw-steps" aria-label={ __( 'Steps', 'kwazi' ) }>
				{ STEPS.map( ( label, index ) => (
					<li
						key={ label }
						className={ index === step ? 'is-current' : '' }
						aria-current={ index === step ? 'step' : undefined }
					>
						<b>{ index + 1 }</b> { label }
					</li>
				) ) }
			</ol>

			<ErrorNotice error={ error } />

			{ 0 === step && (
				<Upload
					busy={ busy }
					onFile={ ( name, csv ) =>
						run( async () => {
							setJob(
								await api.post( '/imports', {
									file_name: name,
									csv,
								} )
							);
							setStep( 1 );
						} )
					}
				/>
			) }

			{ 1 === step && job && (
				<Mapping
					job={ job }
					targets={ targets }
					onChange={ ( mapping ) => setJob( { ...job, mapping } ) }
				/>
			) }

			{ 2 === step && job && (
				<Options
					job={ job }
					onChange={ ( options ) =>
						setJob( {
							...job,
							options: { ...job.options, ...options },
						} )
					}
				/>
			) }

			{ 3 === step && job && <Progress job={ job } /> }

			<div className="kw-actions">
				{ step > 0 && step < 3 && (
					<Button onClick={ () => setStep( step - 1 ) }>
						{ __( 'Back', 'kwazi' ) }
					</Button>
				) }
				{ 1 === step && (
					<Button
						variant="primary"
						disabled={ ! job.mapping.some( Boolean ) }
						onClick={ () => setStep( 2 ) }
					>
						{ __( 'Next', 'kwazi' ) }
					</Button>
				) }
				{ 2 === step && (
					<Button
						variant="primary"
						disabled={ busy }
						onClick={ () =>
							run( async () => {
								await api.patch( `/imports/${ job.id }`, {
									mapping: job.mapping,
									options: job.options,
								} );
								setJob(
									await api.post(
										`/imports/${ job.id }/start`
									)
								);
								setStep( 3 );
							} )
						}
					>
						{ sprintf(
							/* translators: %s: number of rows */
							_n(
								'Import %s row',
								'Import %s rows',
								job.totals.rows,
								'kwazi'
							),
							formatNumber( job.totals.rows )
						) }
					</Button>
				) }
				{ 3 === step && 'done' === job.status && (
					<ButtonLink variant="primary" href={ href( 'contacts' ) }>
						{ __( 'View contacts', 'kwazi' ) }
					</ButtonLink>
				) }
			</div>
		</div>
	);
}

/**
 * Step 1: choose a file.
 *
 * @param {Object}   props        Props.
 * @param {boolean}  props.busy   Uploading.
 * @param {Function} props.onFile Called with file name and text.
 * @return {Element} Step.
 */
function Upload( { busy, onFile } ) {
	const [ problem, setProblem ] = useState( null );
	const choose = async ( file ) => {
		setProblem( null );
		if ( ! file ) {
			return;
		}
		if ( file.size > MAX_BYTES ) {
			setProblem( 'too_large' );
			return;
		}
		onFile( file.name, decodeCsv( await file.arrayBuffer() ) );
	};
	return (
		<div className="kw-card">
			<Field
				label={ __( 'CSV file', 'kwazi' ) }
				error={ problem }
				hint={ __(
					'Up to 5 MB. Put the column names in the first row.',
					'kwazi'
				) }
			>
				<FileButton
					label={ __( 'Choose a CSV file', 'kwazi' ) }
					accept=".csv,text/csv"
					disabled={ busy }
					onFile={ choose }
				/>
			</Field>
			<p className="kw-muted">
				{ __(
					'Marketing permissions aren’t imported: people in a file haven’t said yes through Kwazi.',
					'kwazi'
				) }
			</p>
		</div>
	);
}

/**
 * Step 2: which column goes where.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.job      Import.
 * @param {Object}   props.targets  Target labels by key.
 * @param {Function} props.onChange Called with the new mapping.
 * @return {Element} Step.
 */
function Mapping( { job, targets, onChange } ) {
	const used = job.mapping.filter( Boolean );
	return (
		<>
			<p>
				{ sprintf(
					/* translators: 1: file name, 2: number of rows */
					__( '%1$s · %2$s rows', 'kwazi' ),
					job.file_name,
					formatNumber( job.totals.rows )
				) }
			</p>
			<div className="kw-table-wrap">
				<table className="kw-table">
					<thead>
						<tr>
							<th>{ __( 'Column in the file', 'kwazi' ) }</th>
							<th>{ __( 'Example', 'kwazi' ) }</th>
							<th>{ __( 'Save as', 'kwazi' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ job.headers.map( ( header, index ) => (
							<tr key={ index }>
								<td>
									<b>{ header || `#${ index + 1 }` }</b>
								</td>
								<td className="kw-muted">
									{ job.preview
										.map( ( row ) => row[ index ] )
										.filter( Boolean )
										.slice( 0, 2 )
										.join( ' · ' ) }
								</td>
								<td>
									<select
										aria-label={ sprintf(
											/* translators: %s: column name */
											__( 'Save %s as', 'kwazi' ),
											header
										) }
										value={ job.mapping[ index ] }
										onChange={ ( e ) =>
											onChange(
												job.mapping.map( ( m, i ) =>
													i === index
														? e.target.value
														: m
												)
											)
										}
									>
										<option value="">
											{ __(
												'— Don’t import —',
												'kwazi'
											) }
										</option>
										{ Object.entries( targets ).map(
											( [ key, label ] ) => (
												<option
													key={ key }
													value={ key }
													disabled={
														key !==
															job.mapping[
																index
															] &&
														used.includes( key )
													}
												>
													{ label }
												</option>
											)
										) }
									</select>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
		</>
	);
}

/**
 * Step 3: duplicates and an extra tag.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.job      Import.
 * @param {Function} props.onChange Called with changed options.
 * @return {Element} Step.
 */
function Options( { job, onChange } ) {
	return (
		<fieldset className="kw-card">
			<legend>
				{ __(
					'If a contact with the same email address already exists',
					'kwazi'
				) }
			</legend>
			{ Object.entries( DUPLICATES ).map(
				( [ value, [ label, hint ] ] ) => (
					<label
						key={ value }
						className="kw-choice"
						htmlFor={ `kw-duplicates-${ value }` }
						aria-label={ label }
					>
						<input
							id={ `kw-duplicates-${ value }` }
							type="radio"
							name="duplicates"
							value={ value }
							checked={ job.options.duplicates === value }
							onChange={ () => onChange( { duplicates: value } ) }
						/>
						<span>
							<b>{ label }</b>
							<span className="kw-muted">{ hint }</span>
						</span>
					</label>
				)
			) }
			<Field
				label={ __( 'Add a tag to every imported contact', 'kwazi' ) }
				hint={ __( 'Optional, for example “Fair 2026”.', 'kwazi' ) }
			>
				<input
					type="text"
					maxLength={ 100 }
					value={ job.options.tag }
					onChange={ ( e ) => onChange( { tag: e.target.value } ) }
				/>
			</Field>
		</fieldset>
	);
}

/**
 * Step 4: progress, then the result.
 *
 * @param {Object} props     Props.
 * @param {Object} props.job Import.
 * @return {Element} Step.
 */
function Progress( { job } ) {
	const { totals } = job;
	const percent = totals.rows
		? Math.round( ( 100 * totals.processed ) / totals.rows )
		: 100;

	if ( 'done' !== job.status ) {
		return (
			<div className="kw-card">
				<progress
					className="kw-progress"
					max={ totals.rows }
					value={ totals.processed }
					aria-label={ __( 'Import progress', 'kwazi' ) }
				/>
				<p role="status">
					{ sprintf(
						/* translators: 1: processed rows, 2: all rows, 3: percentage */
						__( '%1$s of %2$s rows (%3$s%%)', 'kwazi' ),
						formatNumber( totals.processed ),
						formatNumber( totals.rows ),
						percent
					) }
				</p>
				<p className="kw-muted">
					{ __(
						'You can leave this page. The import keeps going.',
						'kwazi'
					) }
				</p>
			</div>
		);
	}

	return (
		<>
			<Notice status={ totals.failed ? 'warning' : 'success' }>
				{ sprintf(
					/* translators: 1: created, 2: updated, 3: skipped, 4: failed */
					__(
						'Import done: %1$s new, %2$s updated, %3$s skipped, %4$s with errors.',
						'kwazi'
					),
					formatNumber( totals.created ),
					formatNumber( totals.updated ),
					formatNumber( totals.skipped ),
					formatNumber( totals.failed )
				) }
			</Notice>
			{ job.errors.length > 0 && (
				<div className="kw-card">
					<div className="kw-actions">
						<Button
							onClick={ () =>
								download(
									`/imports/${ job.id }/errors.csv`,
									{},
									'import-errors.csv'
								)
							}
						>
							{ __( 'Download the list of problems', 'kwazi' ) }
						</Button>
					</div>
					<ul className="kw-errors">
						{ job.errors.map( ( item ) => (
							<li key={ item.row }>
								{ sprintf(
									/* translators: 1: row number, 2: problem */
									__( 'Row %1$s: %2$s', 'kwazi' ),
									item.row,
									describe( item.error )
								) }
							</li>
						) ) }
					</ul>
				</div>
			) }
		</>
	);
}

/**
 * "email: invalid_email" to a readable message.
 *
 * @param {string} error Error from the import.
 * @return {string} Message.
 */
function describe( error ) {
	return error
		.split( ', ' )
		.map( ( part ) => {
			const [ field, code ] = part.includes( ': ' )
				? part.split( ': ' )
				: [ '', part ];
			const message = errorMessage( code );
			return field
				? `${ STANDARD[ field ] || field }: ${ message }`
				: message;
		} )
		.join( ' ' );
}
