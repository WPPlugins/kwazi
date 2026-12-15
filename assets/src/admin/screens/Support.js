/**
 * Help & support (docs/specs/support.md): an overview of help articles, like a blog, with a search;
 * every article has its own page (HelpArticle). Below, the way to the help form on kwazi.eu and to Kwazi support.
 */
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { guides, topics } from '../lib/guides';
import { href } from '../lib/router';
import { SearchBox } from '../components/ui';
import { Shot, StillStuck } from '../components/SupportParts';

/**
 * Overview of help articles.
 *
 * @return {Element} Screen.
 */
export default function Support() {
	const [ search, setSearch ] = useState( '' );
	const words = search.toLowerCase().split( /\s+/ ).filter( Boolean );
	const articles = guides().filter( ( article ) =>
		words.every( ( word ) =>
			`${ article.title } ${ article.summary }`
				.toLowerCase()
				.includes( word )
		)
	);
	const names = topics();

	return (
		<div className="kw-screen kw-help-center">
			<header className="kw-header">
				<div className="kw-header__text">
					<h1>{ __( 'Help & support', 'kwazi' ) }</h1>
					<p className="kw-muted">
						{ __(
							'Step-by-step help with screenshots, for everything you set up in Kwazi.',
							'kwazi'
						) }
					</p>
				</div>
			</header>
			{ guides().length > 2 && (
				<SearchBox
					value={ search }
					onChange={ ( e ) => setSearch( e.target.value ) }
					placeholder={ __( 'Search help articles…', 'kwazi' ) }
					aria-label={ __( 'Search help articles', 'kwazi' ) }
				/>
			) }
			{ articles.length > 0 ? (
				<ul className="kw-help-center__grid">
					{ articles.map( ( article ) => (
						<li key={ article.id }>
							<a
								className="kw-help-card"
								href={ href( `support/${ article.id }` ) }
							>
								<Shot id={ article.cover } cover />
								<span className="kw-help-card__body">
									<span className="kw-help-card__topic">
										{ names[ article.topic ] }
									</span>
									<span className="kw-help-card__title">
										{ article.title }
									</span>
									<span className="kw-help-card__summary">
										{ article.summary }
									</span>
								</span>
							</a>
						</li>
					) ) }
				</ul>
			) : (
				<p className="kw-muted">
					{ guides().length
						? __(
								'No help article matches. Try other words, or ask us below.',
								'kwazi'
							)
						: __(
								'There are no help articles for what you can do in Kwazi yet. Ask us below.',
								'kwazi'
							) }
				</p>
			) }
			<StillStuck />
		</div>
	);
}
