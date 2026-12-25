/**
 * Event Price block: in the editor, the price of the event being edited (or of the event a Query Loop shows), from
 * the post meta the Price panel saves; on the site, rendered in PHP (render.php).
 */
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, TextControl } from '@wordpress/components';
import { useEntityProp } from '@wordpress/core-data';
import { __ } from '@wordpress/i18n';
import { currencyDollar } from '@wordpress/icons';

import metadata from './block.json';

const META = 'flotille_bridge_to_gatherpress_price';

function Edit( { attributes, setAttributes, context } ) {
	const { postId, postType } = context;
	const [ meta ] = useEntityProp( 'postType', postType, 'meta', postId );
	const price = meta?.[ META ] || '';
	const blockProps = useBlockProps();
	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Settings', 'flotille-bridge-to-gatherpress' ) }
				>
					<TextControl
						__next40pxDefaultSize
						label={ __(
							'Text before the price',
							'flotille-bridge-to-gatherpress'
						) }
						help={ __(
							'For example “Price:”. Empty: the price alone.',
							'flotille-bridge-to-gatherpress'
						) }
						value={ attributes.textBefore }
						onChange={ ( textBefore ) =>
							setAttributes( { textBefore } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<p { ...blockProps }>
				{ attributes.textBefore && (
					<span className="wp-block-flotille-bridge-to-gatherpress-event-price__before">
						{ attributes.textBefore }{ ' ' }
					</span>
				) }
				<span className="wp-block-flotille-bridge-to-gatherpress-event-price__value">
					{ price ||
						__( 'Event price', 'flotille-bridge-to-gatherpress' ) }
				</span>
			</p>
		</>
	);
}

registerBlockType( metadata.name, {
	icon: currencyDollar,
	edit: Edit,
} );
