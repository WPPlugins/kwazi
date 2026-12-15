/**
 * Parts shared by the screens of Help & support: the way back, the "Still stuck?" box and a
 * screenshot with the numbered frame of a step.
 */
import { __, sprintf } from '@wordpress/i18n';
import { href } from '../lib/router';
import { HELP } from '../lib/support';
import shots from '../lib/shots';
import { ButtonLink } from './ui';

/**
 * Link back to the overview of help articles.
 *
 * @return {Element} Link.
 */
export function BackToHelp() {
	return (
		<a className="kw-back" href={ href( 'support' ) }>
			← { __( 'All help articles', 'kwazi' ) }
		</a>
	);
}

/**
 * Where to go when the articles don't help: the help form on kwazi.eu, or a question to Kwazi.
 *
 * @return {Element} Box.
 */
export function StillStuck() {
	return (
		<section className="kw-card kw-card--tip kw-stuck">
			<h2>{ __( 'Still stuck?', 'kwazi' ) }</h2>
			<p>
				{ __(
					'Ask the Kwazi team on kwazi.eu and we answer by email.',
					'kwazi'
				) }
			</p>
			<div className="kw-actions">
				<ButtonLink href={ HELP } target="_blank" rel="noreferrer">
					{ __( 'Ask on kwazi.eu', 'kwazi' ) }
				</ButtonLink>
				<ButtonLink variant="primary" href={ href( 'support/ask' ) }>
					{ __( 'Ask Kwazi support', 'kwazi' ) }
				</ButtonLink>
			</div>
		</section>
	);
}

/**
 * A screenshot, with a frame and the step's number on the element it is about. Opens full size.
 * The text of the step says the same, so the image itself is not read out.
 *
 * @param {Object}  props        Props.
 * @param {string}  props.id     Screenshot id (lib/shots.js).
 * @param {string}  props.mark   Element to frame (optional).
 * @param {number}  props.number Step number shown on the frame.
 * @param {boolean} props.cover  Card image: cut to a fixed shape, no frame.
 * @return {Element|null} Figure.
 */
export function Shot( { id, mark, number, cover = false } ) {
	const shot = shots[ id ];
	if ( ! shot ) {
		return null;
	}
	if ( cover ) {
		return (
			<span className="kw-help-card__image">
				<img src={ shot.src } alt="" loading="lazy" />
			</span>
		);
	}
	const box = mark && shot.marks[ mark ];
	return (
		<a
			className="kw-shot"
			href={ shot.src }
			target="_blank"
			rel="noreferrer"
			title={ __( 'Open the full size', 'kwazi' ) }
		>
			<span
				className="kw-shot__frame"
				style={ { aspectRatio: `${ shot.width } / ${ shot.height }` } }
			>
				<img src={ shot.src } alt="" loading="lazy" />
				{ box && (
					<span
						// The number sits top right, where labels aren't; top left at the right edge.
						className={ `kw-shot__mark${
							box[ 0 ] + box[ 2 ] > 92 ? ' is-right' : ''
						}` }
						style={ {
							left: `${ box[ 0 ] }%`,
							top: `${ box[ 1 ] }%`,
							width: `${ box[ 2 ] }%`,
							height: `${ box[ 3 ] }%`,
						} }
					>
						<span className="kw-shot__number" aria-hidden="true">
							{ number }
						</span>
					</span>
				) }
			</span>
			<span className="screen-reader-text">
				{ sprintf(
					/* translators: %d: step number */
					__( 'Screenshot of step %d, full size', 'kwazi' ),
					number
				) }
			</span>
		</a>
	);
}
