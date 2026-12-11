/**
 * Frame picker of the poster section. Every frame shows a loading state until its image has
 * loaded and a failed state when it could not be loaded.
 */
import { __, sprintf } from '@wordpress/i18n';
import { Spinner } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { api, bumpPosterCache } from '../../components/api';
import { selectedFrameIndex } from '../../components/video-fields';
import { useNotify } from '../notices';

/**
 * Accessible name of a frame button; it replaces the content, so the state belongs in it.
 *
 * @param {number} number Frame number (1-based).
 * @param {string} state  loading, loaded or failed.
 * @return {string} The label.
 */
function frameLabel( number, state ) {
	if ( state === 'loading' ) {
		return sprintf(
			/* translators: %d: frame number */ __(
				'Use frame %d as poster (loading)',
				'videooptimizer'
			),
			number
		);
	}
	if ( state === 'failed' ) {
		return sprintf(
			/* translators: %d: frame number */ __(
				'Use frame %d as poster (could not be loaded)',
				'videooptimizer'
			),
			number
		);
	}
	return sprintf(
		/* translators: %d: frame number */ __(
			'Use frame %d as poster',
			'videooptimizer'
		),
		number
	);
}

function Frame( { frame, selected, busy, disabled, onPick } ) {
	const [ state, setState ] = useState( 'loading' );
	const number = frame.index + 1;
	return (
		<button
			type="button"
			className={
				'vo-frames__item' +
				( selected ? ' is-selected' : '' ) +
				( state === 'failed' ? ' is-failed' : '' )
			}
			aria-pressed={ selected }
			aria-busy={ state === 'loading' ? 'true' : undefined }
			onClick={ onPick }
			disabled={ disabled }
			aria-label={ frameLabel( number, state ) }
		>
			<img
				src={ frame.url }
				alt=""
				loading="lazy"
				onLoad={ () => setState( 'loaded' ) }
				onError={ () => setState( 'failed' ) }
			/>
			{ state === 'loading' ? (
				<>
					<Spinner />
					<span className="screen-reader-text">
						{ sprintf(
							/* translators: %d: frame number */ __(
								'Loading frame %d …',
								'videooptimizer'
							),
							number
						) }
					</span>
				</>
			) : null }
			{ state === 'failed' ? (
				<span className="vo-frames__failed">
					{ __( 'Could not be loaded', 'videooptimizer' ) }
				</span>
			) : null }
			{ busy ? <Spinner /> : null }
		</button>
	);
}

export default function Frames( { video, onChanged } ) {
	const [ frames, setFrames ] = useState( null );
	const [ busy, setBusy ] = useState( null );
	const notify = useNotify();

	useEffect( () => {
		api.thumbnails( video.uuid ).then( setFrames, () => setFrames( [] ) );
	}, [ video.uuid ] );

	const current = selectedFrameIndex( video );

	const pick = ( index ) => {
		setBusy( index );
		api.selectThumbnail( video.uuid, index )
			.then( () => {
				bumpPosterCache();
				notify( __( 'Poster updated.', 'videooptimizer' ) );
				onChanged();
			} )
			.catch( ( e ) => notify( e.message, 'error' ) )
			.finally( () => setBusy( null ) );
	};

	if ( frames === null ) {
		return <Spinner />;
	}
	if ( ! frames.length ) {
		return (
			<p>
				{ __(
					'Frames are available once the video has been processed.',
					'videooptimizer'
				) }
			</p>
		);
	}
	return (
		<div className="vo-frames">
			{ frames.map( ( frame ) => (
				<Frame
					key={ frame.index }
					frame={ frame }
					selected={ current === frame.index }
					busy={ busy === frame.index }
					disabled={ busy !== null }
					onPick={ () => pick( frame.index ) }
				/>
			) ) }
		</div>
	);
}
