import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import metadata from './block.json';
import {
	PlayerPanel,
	VideoPanel,
	VideoPlaceholder,
	Preview,
	PlainText,
} from '../shared/editor';
import { videoIcon } from '../shared/icon';
import '../shared/editor.scss';

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps();
	return (
		<div { ...blockProps }>
			<InspectorControls>
				<VideoPanel
					attributes={ attributes }
					setAttributes={ setAttributes }
				/>
				<PlayerPanel
					attributes={ attributes }
					setAttributes={ setAttributes }
					initialOpen={ false }
				/>
			</InspectorControls>
			<div className="vo-editor-spotlight">
				<PlainText
					tagName="span"
					className="vo-eyebrow"
					label={ __( 'Eyebrow', 'videooptimizer' ) }
					identifier="eyebrow"
					placeholder={ __( 'Eyebrow', 'videooptimizer' ) }
					value={ attributes.eyebrow }
					onChange={ ( eyebrow ) => setAttributes( { eyebrow } ) }
				/>
				<PlainText
					tagName="h2"
					className="vo-heading"
					label={ __( 'Headline', 'videooptimizer' ) }
					identifier="headline"
					placeholder={ __( 'Headline', 'videooptimizer' ) }
					value={ attributes.headline }
					onChange={ ( headline ) => setAttributes( { headline } ) }
				/>
				{ attributes.uuid ? (
					<Preview
						block={ metadata.name }
						attributes={ {
							...attributes,
							eyebrow: '',
							headline: '',
							caption: '',
						} }
					/>
				) : (
					<VideoPlaceholder
						label={ __(
							'VideoOptimizer Spotlight',
							'videooptimizer'
						) }
						instructions={ __(
							'A centered headline with a large video. Type the texts above and below the video directly.',
							'videooptimizer'
						) }
						onChange={ ( uuid ) => setAttributes( { uuid } ) }
					/>
				) }
				<PlainText
					tagName="p"
					className="vo-spotlight__caption"
					label={ __( 'Caption', 'videooptimizer' ) }
					identifier="caption"
					placeholder={ __( 'Caption', 'videooptimizer' ) }
					value={ attributes.caption }
					onChange={ ( caption ) => setAttributes( { caption } ) }
				/>
			</div>
		</div>
	);
}

registerBlockType( metadata.name, {
	icon: videoIcon,
	edit: Edit,
	save: () => null,
} );
