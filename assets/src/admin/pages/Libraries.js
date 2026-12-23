import { __, _n, sprintf } from '@wordpress/i18n';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Modal,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { api, formatBytes } from '../../components/api';
import {
	joinKeys,
	mergeKeys,
	optionState,
	sameKeys,
	storedKeys,
} from '../../components/ladder';
import { resetLibraries } from '../../components/VideoBrowser';
import { useGuardedAction } from '../../components/busy';
import { ConfirmModal } from '../../components/ui';
import { useNotify } from '../notices';

const KINDS = { codecs: 'codec', resolutions: 'resolutions' };

/**
 * Encoding quality options (API field `encoding_quality`).
 *
 * @return {Array<{value: string, label: string}>} Select options.
 */
const qualityOptions = () => [
	{
		value: 'performance',
		label: __( 'Performance (smaller files)', 'videooptimizer' ),
	},
	{
		value: 'quality',
		label: __( 'Quality (higher bitrate)', 'videooptimizer' ),
	},
];

const QUALITY_HELP = () =>
	__(
		'Quality uses a higher bitrate: roughly 2.5–3× the file size and CDN traffic of Performance. A changed quality only affects new uploads. Existing videos keep their old quality until you re-encode the library with "Re-encode all qualities".',
		'videooptimizer'
	);

function Ladder( { library, encodings, onSaved } ) {
	// The library as the form was loaded with: changes are what differs from it.
	const [ loaded, setLoaded ] = useState( library );
	// Selected keys per group; null while the user has not touched it.
	const [ picks, setPicks ] = useState( { codecs: null, resolutions: null } );
	const [ saving, setSaving ] = useState( false );
	const storedQuality = loaded.encoding_quality || 'performance';
	const [ quality, setQuality ] = useState( storedQuality );
	const [ forceChecked, setForceChecked ] = useState( false );
	const [ offerReprocess, setOfferReprocess ] = useState( false );
	const [ offerForce, setOfferForce ] = useState( false );
	// The save waiting for confirmation.
	const [ pending, setPending ] = useState( null );
	const notify = useNotify();
	const readOnly = library.media_managed === false;

	const catalog = ( kind ) => encodings[ kind ].map( ( o ) => o.key );
	const stored = ( kind ) => storedKeys( loaded, kind, catalog( kind ) );
	const selected = ( kind ) => picks[ kind ] || stored( kind );
	const listChanged = ( kind ) =>
		! sameKeys( selected( kind ), stored( kind ) );
	const toggle = ( kind, key, on ) =>
		setPicks( {
			...picks,
			[ kind ]: on
				? [ ...selected( kind ), key ]
				: selected( kind ).filter( ( k ) => k !== key ),
		} );

	// A changed quality needs a forced run, otherwise finished renditions are kept as they are.
	const qualityChanged = quality !== storedQuality;
	const listsChanged = Object.keys( KINDS ).some( listChanged );
	const changed = listsChanged || qualityChanged;
	// Without the catalog a changed list cannot be ordered.
	const encodingsLoaded =
		encodings.codecs.length > 0 && encodings.resolutions.length > 0;

	const [ reprocessing, runReprocess ] = useGuardedAction();
	const reprocess = ( force ) =>
		api.reprocessLibrary( library.id, force ).then( ( r ) => {
			notify(
				sprintf(
					/* translators: %d: number of videos */
					_n(
						'Encoding settings saved — %d video is being re-encoded in the background.',
						'Encoding settings saved — %d videos are being re-encoded in the background.',
						( r && r.queued ) || 0,
						'videooptimizer'
					),
					( r && r.queued ) || 0
				)
			);
			setOfferReprocess( false );
		} );

	const label = ( kind, key ) => {
		const option = encodings[ kind ].find( ( o ) => o.key === key );
		return ( option && option.label ) || key;
	};

	/**
	 * Sends a prepared save.
	 *
	 * @param {Object}  plan     Payload and library it was built from.
	 * @param {boolean} reencode Re-encode the existing videos right away.
	 */
	const commit = ( plan, reencode ) => {
		const force = forceChecked;
		setPending( null );
		setSaving( true );
		const request = Object.keys( plan.payload ).length
			? api.updateLibrary( library.id, plan.payload )
			: Promise.resolve( {} );
		request
			.then( ( updated ) => {
				const next = {
					...plan.library,
					...plan.payload,
					...updated,
				};
				setLoaded( next );
				setPicks( { codecs: null, resolutions: null } );
				setQuality( next.encoding_quality || 'performance' );
				onSaved( next );
				if ( reencode ) {
					return reprocess( force );
				}
				notify( __( 'Encoding settings saved.', 'videooptimizer' ) );
				if ( plan.reencode ) {
					setOfferForce( ( prev ) => prev || force );
					setOfferReprocess( next.video_count > 0 );
				}
			} )
			.catch( ( e ) => notify( e.message, 'error' ) )
			.finally( () => setSaving( false ) );
	};

	/**
	 * Commits right away, or asks first when files get deleted or videos could be re-encoded.
	 *
	 * @param {Object} plan Prepared save.
	 */
	const ask = ( plan ) => {
		if (
			plan.removed.length ||
			( plan.reencode && plan.library.video_count > 0 )
		) {
			setPending( plan );
			setSaving( false );
			return;
		}
		commit( plan, false );
	};

	/**
	 * Gives up on a save.
	 *
	 * @param {string} message Why nothing was saved.
	 */
	const abort = ( message ) => {
		notify( message, 'error' );
		setSaving( false );
	};

	/**
	 * Applies the changed lists to the library as it is stored now.
	 *
	 * @param {Object} fresh Library, just loaded.
	 * @return {?Object} Prepared save, null when nothing can be saved.
	 */
	const buildPlan = ( fresh ) => {
		const plan = {
			library: fresh,
			payload: qualityChanged ? { encoding_quality: quality } : {},
			removed: [],
			// Every resolution not listed gets deleted, also ones the catalog no longer offers.
			unlisted: false,
			reencode: qualityChanged,
		};
		for ( const [ kind, field ] of Object.entries( KINDS ) ) {
			if ( ! listChanged( kind ) ) {
				continue;
			}
			const now = storedKeys( fresh, kind, catalog( kind ) );
			const merged = mergeKeys( stored( kind ), selected( kind ), now );
			if ( ! merged.length ) {
				abort(
					__(
						'Nothing was saved: a library needs at least one codec and one resolution, and the others were removed in the meantime. Reload the page and choose again.',
						'videooptimizer'
					)
				);
				return null;
			}
			if ( ! sameKeys( merged, now ) ) {
				// Without stored resolutions the API rejects a list with one the plan does not include.
				if (
					kind === 'resolutions' &&
					! storedKeys( fresh, kind, [] ).length
				) {
					const locked = encodings.resolutions.filter(
						( option ) =>
							merged.includes( option.key ) &&
							! optionState( option, fresh, kind ).selectable
					);
					if ( locked.length ) {
						abort(
							sprintf(
								/* translators: %s: resolutions, e.g. "1440p, 4K" */
								__(
									'Nothing was saved: your plan does not include these resolutions: %s. Untick them and save again.',
									'videooptimizer'
								),
								locked
									.map( ( option ) =>
										label( kind, option.key )
									)
									.join( ', ' )
							)
						);
						return null;
					}
					plan.unlisted = true;
				}
				plan.payload[ field ] = joinKeys( merged, catalog( kind ) );
			}
			plan.removed.push(
				...now
					.filter( ( key ) => ! merged.includes( key ) )
					.map( ( key ) => label( kind, key ) )
			);
			plan.reencode =
				plan.reencode ||
				merged.some( ( key ) => ! now.includes( key ) );
		}
		return plan;
	};

	/**
	 * Reads the library again, others may have changed it, and plans the save from that.
	 *
	 * @param {Function} then Called with the plan.
	 */
	const replan = ( then ) => {
		setSaving( true );
		api.libraries().then(
			( list ) => {
				const fresh = list.find( ( l ) => l.id === library.id );
				if ( ! fresh ) {
					abort(
						__(
							'This library no longer exists, so nothing was saved.',
							'videooptimizer'
						)
					);
					return;
				}
				const plan = buildPlan( fresh );
				if ( plan ) {
					then( plan );
				}
			},
			( e ) =>
				abort(
					sprintf(
						/* translators: %s: error message */
						__(
							'The library could not be loaded, so nothing was saved: %s',
							'videooptimizer'
						),
						e.message
					)
				)
		);
	};

	const save = () => {
		setForceChecked( qualityChanged );
		if ( listsChanged ) {
			replan( ask );
			return;
		}
		ask( {
			library,
			payload: { encoding_quality: quality },
			removed: [],
			unlisted: false,
			reencode: true,
		} );
	};

	/**
	 * Saves what was confirmed, unless the library changed while the dialog was open so that
	 * something else would be deleted now.
	 *
	 * @param {Object}  plan     Confirmed save.
	 * @param {boolean} reencode Re-encode the existing videos right away.
	 */
	const confirm = ( plan, reencode ) => {
		if ( ! listsChanged ) {
			commit( plan, reencode );
			return;
		}
		setPending( null );
		replan( ( next ) => {
			if (
				sameKeys( plan.removed, next.removed ) &&
				plan.unlisted === next.unlisted
			) {
				commit( next, reencode );
				return;
			}
			ask( next );
		} );
	};

	const group = ( kind ) => {
		const list = selected( kind );
		const known = catalog( kind );
		// Stored keys the catalog does not list stay as they are.
		const unknown = known.length
			? stored( kind )
					.filter( ( key ) => ! known.includes( key ) )
					.map( ( key ) => ( { key, unknown: true } ) )
			: [];

		return (
			<fieldset className="vo-ladder__group">
				<legend>
					{ kind === 'codecs'
						? __( 'Codecs', 'videooptimizer' )
						: __( 'Resolutions', 'videooptimizer' ) }
				</legend>
				{ [ ...encodings[ kind ], ...unknown ].map( ( option ) => {
					const on = list.includes( option.key );
					const state = optionState( option, library, kind );
					const can = ! option.unknown && ( on || state.selectable );
					return (
						<div className="vo-ladder__option" key={ option.key }>
							<CheckboxControl
								__nextHasNoMarginBottom
								label={ option.label || option.key }
								checked={ on }
								disabled={
									readOnly ||
									! can ||
									( on && list.length === 1 )
								}
								onChange={ ( value ) =>
									toggle( kind, option.key, value )
								}
							/>
							{ state.locked ? (
								<span
									className="vo-badge vo-badge--none"
									title={ __(
										'A paid add-on that your organization has not unlocked yet. Unlock it in VideoOptimizer to use it.',
										'videooptimizer'
									) }
								>
									{ __(
										'Add-on not unlocked',
										'videooptimizer'
									) }
								</span>
							) : null }
							{ ! state.locked && option.access === 'addon' ? (
								<span className="vo-badge">
									{ __( 'Add-on', 'videooptimizer' ) }
								</span>
							) : null }
						</div>
					);
				} ) }
			</fieldset>
		);
	};

	return (
		<div className="vo-ladder">
			{ readOnly ? (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'This library is delivery-only (managed outside VideoOptimizer media) — encoding settings are read-only and uploads go to other libraries.',
						'videooptimizer'
					) }
				</Notice>
			) : null }
			<SelectControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'Encoding quality', 'videooptimizer' ) }
				help={ QUALITY_HELP() }
				value={ quality }
				options={ qualityOptions() }
				disabled={ readOnly }
				onChange={ setQuality }
			/>
			<div className="vo-ladder__groups">
				{ group( 'codecs' ) }
				{ group( 'resolutions' ) }
			</div>
			{ ! readOnly ? (
				<p className="description">
					{ __(
						'Removed codecs and resolutions are deleted from all videos of the library as soon as you save. New ones apply to new uploads; existing videos get them when you re-encode.',
						'videooptimizer'
					) }
				</p>
			) : null }
			{ ! readOnly ? (
				<Button
					variant="primary"
					onClick={ save }
					isBusy={ saving }
					disabled={
						! changed ||
						saving ||
						( listsChanged && ! encodingsLoaded )
					}
				>
					{ __( 'Save encoding settings', 'videooptimizer' ) }
				</Button>
			) : null }
			{ offerReprocess ? (
				<Notice
					status="info"
					onRemove={ () => setOfferReprocess( false ) }
				>
					{ __(
						'New uploads use the new settings. Re-encode the existing videos of this library too?',
						'videooptimizer'
					) }{ ' ' }
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __(
							'Re-encode all qualities (forced, 5 per hour)',
							'videooptimizer'
						) }
						checked={ offerForce }
						onChange={ setOfferForce }
					/>
					<Button
						variant="link"
						isBusy={ reprocessing }
						disabled={ reprocessing }
						onClick={ () =>
							runReprocess( () =>
								reprocess( offerForce ).catch( ( e ) =>
									notify( e.message, 'error' )
								)
							)
						}
					>
						{ __( 'Re-encode now', 'videooptimizer' ) }
					</Button>
				</Notice>
			) : null }
			{ pending ? (
				<SaveModal
					removed={ pending.removed }
					unlisted={ pending.unlisted }
					videos={
						pending.reencode ? pending.library.video_count || 0 : 0
					}
					force={ forceChecked }
					onForce={ setForceChecked }
					onCancel={ () => setPending( null ) }
					onSave={ ( reencode ) => confirm( pending, reencode ) }
				/>
			) : null }
		</div>
	);
}

const reencodeLabel = ( videos, deletes ) => {
	if ( deletes ) {
		return sprintf(
			/* translators: %d: number of videos */
			_n(
				'Save, delete & re-encode %d video',
				'Save, delete & re-encode %d videos',
				videos,
				'videooptimizer'
			),
			videos
		);
	}
	return sprintf(
		/* translators: %d: number of videos */
		_n(
			'Save & re-encode %d video',
			'Save & re-encode %d videos',
			videos,
			'videooptimizer'
		),
		videos
	);
};

/**
 * Confirmation before a save that deletes files, or that existing videos need a re-encode for.
 *
 * @param {Object}   props
 * @param {string[]} props.removed  Names of the codecs and resolutions the save removes.
 * @param {boolean}  props.unlisted Whether a library that used all resolutions gets a list.
 * @param {number}   props.videos   Videos that could be re-encoded, 0 when nothing needs it.
 * @param {boolean}  props.force    Forced re-encode checked.
 * @param {Function} props.onForce  Toggles the forced re-encode.
 * @param {Function} props.onCancel Keeps the form.
 * @param {Function} props.onSave   Saves; true re-encodes too.
 */
function SaveModal( {
	removed,
	unlisted,
	videos,
	force,
	onForce,
	onCancel,
	onSave,
} ) {
	const deletes = removed.length > 0;
	let plain = __( 'Only save', 'videooptimizer' );
	if ( deletes ) {
		plain = __( 'Save and delete', 'videooptimizer' );
	}

	return (
		<Modal
			title={
				deletes
					? __( 'Delete renditions?', 'videooptimizer' )
					: __( 'Re-encode existing videos?', 'videooptimizer' )
			}
			onRequestClose={ onCancel }
		>
			{ deletes ? (
				<p>
					{ sprintf(
						/* translators: %s: codecs and resolutions, e.g. "H.265, 1080p" */
						__(
							'Saving removes %s. The files of these are deleted from all videos of this library at once, including videos already in use. They only come back when you select them again and re-encode the videos.',
							'videooptimizer'
						),
						removed.join( ', ' )
					) }
				</p>
			) : null }
			{ unlisted ? (
				<p>
					{ __(
						'This library has used all resolutions so far: every resolution that is not selected is deleted, also ones that are no longer offered.',
						'videooptimizer'
					) }
				</p>
			) : null }
			{ videos > 0 ? (
				<>
					<p>
						{ sprintf(
							/* translators: %d: number of videos */
							_n(
								'Added codecs and resolutions and a changed quality apply to new uploads right away. %d existing video of this library only gets them when it is re-encoded. This runs in the background and can take a while.',
								'Added codecs and resolutions and a changed quality apply to new uploads right away. The %d existing videos of this library only get them when they are re-encoded. This runs in the background and can take a while, depending on the number and length of the videos.',
								videos,
								'videooptimizer'
							),
							videos
						) }
					</p>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __(
							'Re-encode all qualities (forced, 5 per hour)',
							'videooptimizer'
						) }
						help={ __(
							'Needed after changing the encoding quality: without it, already finished renditions are kept.',
							'videooptimizer'
						) }
						checked={ force }
						onChange={ onForce }
					/>
				</>
			) : null }
			<div className="vo-modal-actions">
				<Button variant="tertiary" onClick={ onCancel }>
					{ __( 'Cancel', 'videooptimizer' ) }
				</Button>
				<Button
					variant={ deletes && ! videos ? 'primary' : 'secondary' }
					isDestructive={ deletes }
					onClick={ () => onSave( false ) }
				>
					{ plain }
				</Button>
				{ videos > 0 ? (
					<Button
						variant="primary"
						isDestructive={ deletes }
						onClick={ () => onSave( true ) }
					>
						{ reencodeLabel( videos, deletes ) }
					</Button>
				) : null }
			</div>
		</Modal>
	);
}

function LibraryModal( { library, onClose, onSaved } ) {
	const [ name, setName ] = useState( library ? library.name : '' );
	const [ description, setDescription ] = useState(
		( library && library.description ) || ''
	);
	const [ quality, setQuality ] = useState( 'performance' );
	const [ busy, run ] = useGuardedAction();
	const [ error, setError ] = useState( '' );

	const save = () =>
		run( () => {
			setError( '' );
			const request = library
				? api.updateLibrary( library.id, { name, description } )
				: api.createLibrary( {
						name,
						description,
						encoding_quality: quality,
				  } );
			return request
				.then( onSaved )
				.catch( ( e ) => setError( e.message ) );
		} );

	return (
		<Modal
			title={
				library
					? __( 'Edit library', 'videooptimizer' )
					: __( 'New library', 'videooptimizer' )
			}
			onRequestClose={ onClose }
			focusOnMount="firstContentElement"
		>
			{ error ? (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) : null }
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'Name', 'videooptimizer' ) }
				value={ name }
				onChange={ setName }
			/>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Description', 'videooptimizer' ) }
				value={ description }
				onChange={ setDescription }
			/>
			{ ! library ? (
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Encoding quality', 'videooptimizer' ) }
					value={ quality }
					options={ qualityOptions() }
					onChange={ setQuality }
				/>
			) : null }
			<div className="vo-modal-actions">
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'videooptimizer' ) }
				</Button>
				<Button
					variant="primary"
					onClick={ save }
					isBusy={ busy }
					disabled={ busy || ! name.trim() }
				>
					{ busy && ! library
						? __( 'Creating…', 'videooptimizer' )
						: null }
					{ ! busy || library
						? [
								library
									? __( 'Save', 'videooptimizer' )
									: __( 'Create library', 'videooptimizer' ),
						  ]
						: null }
				</Button>
			</div>
		</Modal>
	);
}

export default function LibrariesPage() {
	const [ libraries, setLibraries ] = useState( null );
	const [ encodings, setEncodings ] = useState( {
		codecs: [],
		resolutions: [],
	} );
	const [ error, setError ] = useState( null );
	const [ editing, setEditing ] = useState( null );
	const [ deleting, setDeleting ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ open, setOpen ] = useState( '' );
	const notify = useNotify();

	const load = () => {
		resetLibraries();
		return api.libraries().then( setLibraries, ( e ) => {
			setError( e );
			setLibraries( [] );
		} );
	};

	useEffect( () => {
		load();
		api.encodings().then(
			( e ) =>
				setEncodings( {
					codecs: e.codecs || [],
					resolutions: e.resolutions || [],
				} ),
			() => {}
		);
	}, [] );

	const remove = () => {
		setBusy( true );
		api.deleteLibrary( deleting.id )
			.then( () => {
				notify( __( 'Library deleted.', 'videooptimizer' ) );
				setDeleting( null );
				load();
			} )
			.catch( ( e ) => notify( e.message, 'error' ) )
			.finally( () => setBusy( false ) );
	};

	if ( libraries === null ) {
		return <Spinner />;
	}

	return (
		<div className="vo-libraries">
			<div className="vo-libraries__head">
				<p className="vo-admin__intro">
					{ __(
						'Libraries group your videos and define how they are encoded (codecs and resolutions). New uploads go to the default library from the settings.',
						'videooptimizer'
					) }
				</p>
				<Button variant="primary" onClick={ () => setEditing( 'new' ) }>
					{ __( 'New library', 'videooptimizer' ) }
				</Button>
			</div>
			{ error ? (
				<Notice status="error" isDismissible={ false }>
					{ error.message }
				</Notice>
			) : null }
			{ libraries.map( ( library ) => (
				<Card key={ library.id } className="vo-library">
					<CardHeader>
						<div>
							<h2>{ library.name }</h2>
							{ library.description ? (
								<p className="description">
									{ library.description }
								</p>
							) : null }
						</div>
						<div className="vo-library__stats">
							<span>
								{ sprintf(
									/* translators: %d: number of videos */
									_n(
										'%d video',
										'%d videos',
										library.video_count || 0,
										'videooptimizer'
									),
									library.video_count || 0
								) }
							</span>
							<span>
								{ formatBytes( library.storage_usage ) }
							</span>
						</div>
					</CardHeader>
					<CardBody>
						<div className="vo-library__actions">
							<Button
								variant="secondary"
								onClick={ () =>
									setOpen(
										open === library.id ? '' : library.id
									)
								}
								aria-expanded={ open === library.id }
							>
								{ __( 'Encoding settings', 'videooptimizer' ) }
							</Button>
							<Button
								variant="tertiary"
								onClick={ () => setEditing( library ) }
							>
								{ __( 'Rename', 'videooptimizer' ) }
							</Button>
							<Button
								variant="tertiary"
								href={
									'#/library/' +
									encodeURIComponent( library.id )
								}
							>
								{ __( 'Show videos', 'videooptimizer' ) }
							</Button>
							<Button
								variant="tertiary"
								isDestructive
								onClick={ () => setDeleting( library ) }
							>
								{ __( 'Delete', 'videooptimizer' ) }
							</Button>
						</div>
						{ open === library.id ? (
							<Ladder
								library={ library }
								encodings={ encodings }
								onSaved={ ( updated ) =>
									setLibraries(
										libraries.map( ( l ) =>
											l.id === library.id
												? { ...l, ...updated }
												: l
										)
									)
								}
							/>
						) : null }
					</CardBody>
				</Card>
			) ) }

			{ editing ? (
				<LibraryModal
					library={ editing === 'new' ? null : editing }
					onClose={ () => setEditing( null ) }
					onSaved={ () => {
						notify( __( 'Library saved.', 'videooptimizer' ) );
						setEditing( null );
						load();
					} }
				/>
			) : null }

			{ deleting ? (
				<ConfirmModal
					title={ sprintf(
						/* translators: %s: library name */ __(
							'Delete "%s"?',
							'videooptimizer'
						),
						deleting.name
					) }
					confirmLabel={ __(
						'Delete library and all its videos',
						'videooptimizer'
					) }
					onConfirm={ remove }
					onCancel={ () => setDeleting( null ) }
					busy={ busy }
				>
					<p>
						{ sprintf(
							/* translators: %d: number of videos */
							_n(
								'The %d video of this library is deleted permanently and disappears from every page that embeds it.',
								'All %d videos of this library are deleted permanently and disappear from every page that embeds them.',
								deleting.video_count || 0,
								'videooptimizer'
							),
							deleting.video_count || 0
						) }
					</p>
				</ConfirmModal>
			) : null }
		</div>
	);
}
