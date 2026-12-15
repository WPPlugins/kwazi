/**
 * One help article (docs/specs/support.md): numbered steps, each with its screenshot and the
 * element it is about framed with the same number; a button to the screen itself, the previous and
 * next article, and "Still stuck?".
 */
import { __ } from '@wordpress/i18n';
import { useEffect } from '@wordpress/element';
import { guides, topics } from '../lib/guides';
import { href } from '../lib/router';
import { ButtonLink, EmptyState } from '../components/ui';
import { BackToHelp, Shot, StillStuck } from '../components/SupportParts';

/**
 * Help article screen.
 *
 * @param {Object} props    Props.
 * @param {string} props.id Article id.
 * @return {Element} Screen.
 */
export default function HelpArticle( { id } ) {
	const articles = guides();
	const at = articles.findIndex( ( article ) => article.id === id );
	const article = articles[ at ];
	// A new article starts at the top, not where the previous one was scrolled to.
	// (A block, not an arrow that returns: React would call scrollTo's result as the clean-up.)
	useEffect( () => {
		window.scrollTo( 0, 0 );
	}, [ id ] );

	if ( ! article ) {
		return (
			<div className="kw-screen kw-help-center">
				<BackToHelp />
				<EmptyState
					title={ __(
						'This help article doesn’t exist, or is about something you can’t do in Kwazi.',
						'kwazi'
					) }
				/>
			</div>
		);
	}
	const previous = articles[ at - 1 ];
	const next = articles[ at + 1 ];

	return (
		<div className="kw-screen kw-help-center kw-article">
			<BackToHelp />
			<header className="kw-header">
				<div className="kw-header__text">
					<span className="kw-help-card__topic">
						{ topics()[ article.topic ] }
					</span>
					<h1>{ article.title }</h1>
					<p className="kw-article__summary">{ article.summary }</p>
				</div>
			</header>
			<ol className="kw-article__steps">
				{ article.steps.map( ( step, index ) => (
					<li key={ index } className="kw-article__step">
						<span className="kw-article__number" aria-hidden="true">
							{ index + 1 }
						</span>
						<div className="kw-article__body">
							<p>{ step.text }</p>
							{ step.code && (
								<code className="kw-article__code">
									{ step.code }
								</code>
							) }
							{ step.shot && (
								<Shot
									id={ step.shot }
									mark={ step.mark }
									number={ index + 1 }
								/>
							) }
							{ step.tip && (
								<p className="kw-article__tip">
									<strong>{ __( 'Tip:', 'kwazi' ) }</strong>{ ' ' }
									{ step.tip }
								</p>
							) }
							{ step.links && (
								<ul className="kw-article__links">
									{ step.links.map( ( link ) => (
										<li key={ link.url }>
											<a
												href={ link.url }
												target="_blank"
												rel="noopener noreferrer"
											>
												{ link.label }
											</a>
										</li>
									) ) }
								</ul>
							) }
						</div>
					</li>
				) ) }
			</ol>
			<div className="kw-actions kw-article__go">
				<ButtonLink variant="primary" href={ href( article.link ) }>
					{ article.linkLabel }
				</ButtonLink>
			</div>
			{ ( previous || next ) && (
				<nav
					className="kw-article__more"
					aria-label={ __( 'More help articles', 'kwazi' ) }
				>
					{ previous && (
						<a href={ href( `support/${ previous.id }` ) }>
							<span>{ __( 'Previous', 'kwazi' ) }</span>
							{ previous.title }
						</a>
					) }
					{ next && (
						<a
							className="is-next"
							href={ href( `support/${ next.id }` ) }
						>
							<span>{ __( 'Next', 'kwazi' ) }</span>
							{ next.title }
						</a>
					) }
				</nav>
			) }
			<StillStuck />
		</div>
	);
}
