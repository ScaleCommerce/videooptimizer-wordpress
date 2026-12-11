/**
 * VideoOptimizer admin app (WP-Admin → VideoOptimizer). Hash routes:
 *   #/            videos
 *   #/video/:uuid video detail (#/video/:uuid/poster opens at the poster section)
 *   #/libraries   libraries (admins)
 *   #/settings    settings (admins)
 *   #/send/:ids   transfer media library videos
 */
import { __ } from '@wordpress/i18n';
import { createRoot, useEffect, useRef, useState } from '@wordpress/element';
import { Notice, SnackbarList } from '@wordpress/components';
import VideosPage from './pages/Videos';
import VideoDetail from './pages/VideoDetail';
import LibrariesPage from './pages/Libraries';
import SettingsPage from './pages/Settings';
import SendPage from './pages/Send';
import { parseVideoParam } from './routes';
import { NoticesContext } from './notices';
import { setPageTitle } from './page-title';
import '../components/components.scss';
import './admin.scss';

const config = window.videooptimizerAdmin || {};

function parseHash() {
	const hash = window.location.hash.replace( /^#\/?/, '' );
	const [ route, ...rest ] = hash.split( '/' );
	return { route: route || 'videos', param: rest.join( '/' ) };
}

function useRoute() {
	const [ route, setRoute ] = useState( parseHash() );
	useEffect( () => {
		const onChange = () => setRoute( parseHash() );
		window.addEventListener( 'hashchange', onChange );
		return () => window.removeEventListener( 'hashchange', onChange );
	}, [] );
	return route;
}

// Keep the WP admin submenu highlight in sync with the hash route.
function syncSubmenu( route ) {
	const links = document.querySelectorAll(
		'#toplevel_page_videooptimizer .wp-submenu a'
	);
	links.forEach( ( a ) => {
		const target =
			( a.getAttribute( 'href' ) || '' ).split( '#/' )[ 1 ] || 'videos';
		const current = [ 'video', 'send', 'library' ].includes( route )
			? 'videos'
			: route;
		a.parentElement.classList.toggle( 'current', target === current );
		a.classList.toggle( 'current', target === current );
	} );
}

function App() {
	const { route, param } = useRoute();
	const [ notices, setNotices ] = useState( [] );
	const errorsRef = useRef( null );
	const errorCount = notices.filter( ( n ) => n.status === 'error' ).length;

	useEffect( () => syncSubmenu( route ), [ route ] );
	useEffect( () => {
		const labels = {
			libraries: __( 'Libraries', 'videooptimizer' ),
			settings: __( 'Settings', 'videooptimizer' ),
			send: __( 'Send to VideoOptimizer', 'videooptimizer' ),
		};
		setPageTitle( labels[ route ] || __( 'Videos', 'videooptimizer' ) );
	}, [ route, param ] );

	// Errors from another screen do not belong to this one.
	useEffect( () => {
		setNotices( ( list ) => list.filter( ( n ) => n.status !== 'error' ) );
	}, [ route, param ] );

	// A new error may be far above the viewport on a long page: bring it into view.
	useEffect( () => {
		if ( errorCount && errorsRef.current ) {
			errorsRef.current.scrollIntoView( { block: 'center' } );
			errorsRef.current.focus( { preventScroll: true } );
		}
	}, [ errorCount ] );

	const dismiss = ( id ) =>
		setNotices( ( list ) => list.filter( ( n ) => n.id !== id ) );

	const notify = ( content, status = 'success' ) => {
		const id = Math.random().toString( 36 ).slice( 2 );
		setNotices( ( list ) => [ ...list, { id, content, status } ] );
		// Errors stay until dismissed; confirmations fade out.
		if ( status !== 'error' ) {
			setTimeout(
				() =>
					setNotices( ( list ) =>
						list.filter( ( n ) => n.id !== id )
					),
				6000
			);
		}
	};

	const tabs = [
		{ key: 'videos', label: __( 'Videos', 'videooptimizer' ), show: true },
		{
			key: 'libraries',
			label: __( 'Libraries', 'videooptimizer' ),
			show: config.canManage,
		},
		{
			key: 'settings',
			label: __( 'Settings', 'videooptimizer' ),
			show: config.canManage,
		},
	];
	const active = [ 'video', 'send', 'library' ].includes( route )
		? 'videos'
		: route;

	let page;
	const video = route === 'video' ? parseVideoParam( param ) : null;
	if ( video && video.uuid ) {
		const { uuid, section } = video;
		page = <VideoDetail key={ uuid } uuid={ uuid } section={ section } />;
	} else if ( route === 'libraries' && config.canManage ) {
		page = <LibrariesPage />;
	} else if ( route === 'settings' && config.canManage ) {
		page = <SettingsPage />;
	} else if ( route === 'send' ) {
		page = (
			<SendPage
				ids={ param.split( ',' ).map( Number ).filter( Boolean ) }
			/>
		);
	} else if ( route === 'library' ) {
		page = (
			<VideosPage
				key={ 'library-' + param }
				library={ decodeURIComponent( param ) }
			/>
		);
	} else {
		page = <VideosPage key="videos" />;
	}

	return (
		<NoticesContext.Provider value={ notify }>
			<header className="vo-admin__header">
				<nav
					className="vo-admin__tabs"
					aria-label={ __(
						'VideoOptimizer sections',
						'videooptimizer'
					) }
				>
					{ tabs
						.filter( ( t ) => t.show )
						.map( ( t ) => (
							<a
								key={ t.key }
								href={
									'#/' + ( t.key === 'videos' ? '' : t.key )
								}
								className={
									'vo-admin__tab' +
									( active === t.key ? ' is-active' : '' )
								}
								aria-current={
									active === t.key ? 'page' : undefined
								}
							>
								{ t.label }
							</a>
						) ) }
				</nav>
				<a
					className="vo-admin__app-link"
					href={ config.appUrl }
					target="_blank"
					rel="noreferrer"
				>
					{ __( 'Open VideoOptimizer app', 'videooptimizer' ) } ↗
				</a>
			</header>
			{ notices.some( ( n ) => n.status === 'error' ) ? (
				<div
					className="vo-admin__errors"
					ref={ errorsRef }
					tabIndex={ -1 }
				>
					{ notices
						.filter( ( n ) => n.status === 'error' )
						.map( ( n ) => (
							<Notice
								key={ n.id }
								status="error"
								onRemove={ () => dismiss( n.id ) }
							>
								{ n.content }
							</Notice>
						) ) }
				</div>
			) : null }
			<div className="vo-admin__main">{ page }</div>
			<SnackbarList
				className="vo-admin__snackbars"
				notices={ notices
					.filter( ( n ) => n.status !== 'error' )
					.map( ( n ) => ( {
						id: n.id,
						content: n.content,
						spokenMessage: n.content,
					} ) ) }
				onRemove={ dismiss }
			/>
		</NoticesContext.Provider>
	);
}

const root = document.getElementById( 'videooptimizer-admin' );
if ( root ) {
	createRoot( root ).render( <App /> );
}
