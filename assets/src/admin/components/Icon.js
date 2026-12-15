/**
 * An icon of the submit button (V10), drawn from the same icons.json as the website.
 */
import icons from '../../../public/icons.json';

export const ICON_NAMES = Object.keys( icons );

/**
 * Icon.
 *
 * @param {Object} props      Props.
 * @param {string} props.name Icon name.
 * @return {Element|null} SVG.
 */
export default function Icon( { name } ) {
	const elements = icons[ name ];
	if ( ! elements ) {
		return null;
	}
	return (
		<svg
			className="kwazi-icon"
			aria-hidden="true"
			focusable="false"
			width="1em"
			height="1em"
			viewBox="0 0 24 24"
			fill="none"
			stroke="currentColor"
			strokeWidth="2"
			strokeLinecap="round"
			strokeLinejoin="round"
		>
			{ elements.map( ( [ Tag, attributes ], i ) => (
				<Tag key={ i } { ...attributes } />
			) ) }
		</svg>
	);
}
