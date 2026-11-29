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
import { optionState } from '../../components/ladder';
import { resetLibraries } from '../../components/VideoBrowser';
import { useGuardedAction } from '../../components/busy';
import { ConfirmModal } from '../../components/ui';
import { useNotify } from '../notices';

const csv = ( value ) =>
	String( value || '' )
		.split( ',' )
		.map( ( s ) => s.trim() )
		.filter( Boolean );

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
	const [ codecs, setCodecs ] = useState( csv( library.codec ) );
	const [ resolutions, setResolutions ] = useState(
		csv( library.resolutions )
	);
	const [ saving, setSaving ] = useState( false );
	const storedQuality = library.encoding_quality || 'performance';
	const [ quality, setQuality ] = useState( storedQuality );
	const [ ladderChanged, setLadderChanged ] = useState( false );
	const [ forceChecked, setForceChecked ] = useState( false );
	const [ offerReprocess, setOfferReprocess ] = useState( false );
	const [ offerForce, setOfferForce ] = useState( false );
	const [ confirming, setConfirming ] = useState( false );
	const notify = useNotify();
	const readOnly = library.media_managed === false;

	const toggle = ( list, setList, key, on ) => {
		setList( on ? [ ...list, key ] : list.filter( ( k ) => k !== key ) );
		setLadderChanged( true );
	};

	// Keep the API's order when joining.
	const ordered = ( keys, options ) =>
		options
			.map( ( o ) => o.key )
			.filter( ( k ) => keys.includes( k ) )
			.join( ',' );

	// A changed quality needs a forced run, otherwise finished renditions are kept as they are.
	const qualityChanged = quality !== storedQuality;
	const changed = ladderChanged || qualityChanged;
	// Without the catalog nothing can be ordered; never send an empty ladder.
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

	/**
	 * Saves the ladder; existing videos only get the new renditions when they are re-encoded.
	 *
	 * @param {boolean} reencode Re-encode the existing videos right away.
	 */
	const save = ( reencode ) => {
		const force = forceChecked;
		setConfirming( false );
		setSaving( true );
		api.updateLibrary( library.id, {
			...( ladderChanged
				? {
						codec: ordered( codecs, encodings.codecs ),
						resolutions: ordered(
							resolutions,
							encodings.resolutions
						),
				  }
				: {} ),
			...( qualityChanged ? { encoding_quality: quality } : {} ),
		} )
			.then( ( updated ) => {
				setLadderChanged( false );
				onSaved( updated );
				if ( reencode ) {
					return reprocess( force );
				}
				notify( __( 'Encoding settings saved.', 'videooptimizer' ) );
				setOfferForce( ( prev ) => prev || force );
				setOfferReprocess( library.video_count > 0 );
			} )
			.catch( ( e ) => notify( e.message, 'error' ) )
			.finally( () => setSaving( false ) );
	};

	const group = ( kind, list, setList, options ) => (
		<fieldset className="vo-ladder__group">
			<legend>
				{ kind === 'codecs'
					? __( 'Codecs', 'videooptimizer' )
					: __( 'Resolutions', 'videooptimizer' ) }
			</legend>
			{ options.map( ( option ) => {
				const on = list.includes( option.key );
				const state = optionState( option, library, kind );
				const can = on || state.selectable;
				return (
					<div className="vo-ladder__option" key={ option.key }>
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ option.label || option.key }
							checked={ on }
							disabled={
								readOnly || ! can || ( on && list.length === 1 )
							}
							onChange={ ( value ) =>
								toggle( list, setList, option.key, value )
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
				{ group( 'codecs', codecs, setCodecs, encodings.codecs ) }
				{ group(
					'resolutions',
					resolutions,
					setResolutions,
					encodings.resolutions
				) }
			</div>
			{ ! readOnly ? (
				<Button
					variant="primary"
					onClick={ () =>
						library.video_count > 0
							? ( setForceChecked( qualityChanged ),
							  setConfirming( true ) )
							: save( false )
					}
					isBusy={ saving }
					disabled={ ! changed || saving || ! encodingsLoaded }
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
			{ confirming ? (
				<Modal
					title={ __(
						'Re-encode existing videos?',
						'videooptimizer'
					) }
					onRequestClose={ () => setConfirming( false ) }
				>
					<p>
						{ sprintf(
							/* translators: %d: number of videos */
							_n(
								'The new settings apply to new uploads right away. %d existing video of this library only gets them when it is re-encoded. This runs in the background and can take a while.',
								'The new settings apply to new uploads right away. The %d existing videos of this library only get them when they are re-encoded. This runs in the background and can take a while, depending on the number and length of the videos.',
								library.video_count,
								'videooptimizer'
							),
							library.video_count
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
						checked={ forceChecked }
						onChange={ setForceChecked }
					/>
					<div className="vo-modal-actions">
						<Button
							variant="tertiary"
							onClick={ () => setConfirming( false ) }
						>
							{ __( 'Cancel', 'videooptimizer' ) }
						</Button>
						<Button
							variant="secondary"
							onClick={ () => save( false ) }
						>
							{ __( 'Only save', 'videooptimizer' ) }
						</Button>
						<Button
							variant="primary"
							onClick={ () => save( true ) }
						>
							{ sprintf(
								/* translators: %d: number of videos */
								_n(
									'Save & re-encode %d video',
									'Save & re-encode %d videos',
									library.video_count,
									'videooptimizer'
								),
								library.video_count
							) }
						</Button>
					</div>
				</Modal>
			) : null }
		</div>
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
