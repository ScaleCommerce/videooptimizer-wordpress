/**
 * "The deleted media file was delivered via VideoOptimizer — delete it there too?"
 * Shown after deleting a linked media library video (WordPress offers no way to extend its own
 * delete confirmation). Warns when the video is still used somewhere else.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { api } from '../components/api';

export default function DeleteOffers( { registerRefresh } ) {
	const [ offers, setOffers ] = useState( [] );
	const [ canDelete, setCanDelete ] = useState( false );
	const [ busy, setBusy ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const [ done, setDone ] = useState( '' );

	const apply = ( data ) => {
		setOffers( ( data && data.offers ) || [] );
		setCanDelete( !! ( data && data.can_delete ) );
	};

	// Only the answer to the latest request counts (a slower, older one must not overwrite it).
	const latest = useRef( 0 );
	const refresh = useCallback( () => {
		latest.current += 1;
		const mine = latest.current;
		return api.deleteOffers().then(
			( data ) => mine === latest.current && apply( data ),
			() => {}
		);
	}, [] );

	useEffect( () => {
		refresh();
		registerRefresh( refresh );
	}, [ refresh, registerRefresh ] );

	const resolve = ( offer, remove ) => {
		latest.current += 1;
		setBusy( offer.uuid );
		setError( '' );
		setDone( '' );
		api.resolveDeleteOffer( offer.uuid, remove )
			.then( ( data ) => {
				apply( data );
				const title = offer.title || offer.uuid;
				setDone(
					remove
						? sprintf(
								/* translators: %s: media file title */
								__(
									'"%s" was deleted in VideoOptimizer.',
									'videooptimizer'
								),
								title
						  )
						: sprintf(
								/* translators: %s: media file title */
								__(
									'"%s" was kept in VideoOptimizer.',
									'videooptimizer'
								),
								title
						  )
				);
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( '' ) );
	};

	// Confirmations fade out after a while.
	useEffect( () => {
		if ( ! done ) {
			return undefined;
		}
		const timer = window.setTimeout( () => setDone( '' ), 8000 );
		return () => window.clearTimeout( timer );
	}, [ done ] );

	return (
		<div className="vo-delete-offers">
			{ /* The live region exists before its text does, so screen readers announce the text. */ }
			<div role="status">
				{ done ? (
					<div className="notice notice-success inline">
						<p>{ done }</p>
					</div>
				) : null }
			</div>
			{ offers.map( ( offer ) => {
				const usage = offer.usage || [];
				return (
					<div
						key={ offer.uuid }
						className={
							'notice inline notice-' +
							( usage.length ? 'warning' : 'info' )
						}
					>
						<p>
							<strong>VideoOptimizer:</strong>{ ' ' }
							{ sprintf(
								/* translators: %s: media file title */
								__(
									'"%s" was deleted from the media library. The optimized copy still exists in VideoOptimizer.',
									'videooptimizer'
								),
								offer.title || offer.uuid
							) }
						</p>
						{ usage.length ? (
							<>
								<p>
									{ sprintf(
										/* translators: %d: number of places */
										_n(
											'The video is still used in %d place — deleting it removes it there too:',
											'The video is still used in %d places — deleting it removes it there too:',
											usage.length,
											'videooptimizer'
										),
										usage.length
									) }
								</p>
								<ul className="vo-delete-offers__usage">
									{ usage.map( ( u ) => (
										<li key={ u.id }>
											{ u.edit_url ? (
												<a href={ u.edit_url }>
													{ u.title }
												</a>
											) : (
												u.title
											) }{ ' ' }
											<span className="description">
												({ u.type })
											</span>
										</li>
									) ) }
								</ul>
							</>
						) : null }
						<p className="vo-delete-offers__actions">
							{ canDelete ? (
								<Button
									variant="primary"
									isDestructive
									isBusy={ busy === offer.uuid }
									disabled={ !! busy }
									onClick={ () => resolve( offer, true ) }
								>
									{ __(
										'Delete in VideoOptimizer too',
										'videooptimizer'
									) }
								</Button>
							) : null }
							<Button
								variant="secondary"
								disabled={ !! busy }
								onClick={ () => resolve( offer, false ) }
							>
								{ __(
									'Keep in VideoOptimizer',
									'videooptimizer'
								) }
							</Button>
						</p>
					</div>
				);
			} ) }
			{ error ? (
				<div className="notice notice-error inline" role="alert">
					<p>{ error }</p>
				</div>
			) : null }
		</div>
	);
}
