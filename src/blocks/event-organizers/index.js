/**
 * Event Organizers block: in the editor, the organizers chosen in the event's Organizers panel (or those of the
 * event a Query Loop shows); on the site, rendered in PHP (render.php).
 */
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';
import { store as coreStore, useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { people } from '@wordpress/icons';

import metadata from './block.json';
import './style.scss';

const TAXONOMY = 'flotille_btg_organizer';

function Edit( { attributes, setAttributes, context } ) {
	const { postId, postType } = context;
	const [ ids ] = useEntityProp( 'postType', postType, TAXONOMY, postId );
	const terms = useSelect(
		( select ) =>
			ids?.length
				? select( coreStore ).getEntityRecords( 'taxonomy', TAXONOMY, {
						include: ids,
						per_page: -1,
					} )
				: [],
		[ ids ]
	);
	const blockProps = useBlockProps();
	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Settings', 'flotille-bridge-to-gatherpress' ) }
				>
					<ToggleControl
						label={ __(
							'Show email addresses',
							'flotille-bridge-to-gatherpress'
						) }
						checked={ attributes.showEmail }
						onChange={ ( showEmail ) =>
							setAttributes( { showEmail } )
						}
					/>
					<ToggleControl
						label={ __(
							'Show phone numbers',
							'flotille-bridge-to-gatherpress'
						) }
						checked={ attributes.showPhone }
						onChange={ ( showPhone ) =>
							setAttributes( { showPhone } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<ul { ...blockProps }>
				{ terms?.length ? (
					terms.map( ( term ) => (
						<li key={ term.id }>
							{ term.name }
							{ attributes.showEmail &&
								term.meta
									?.flotille_bridge_to_gatherpress_email && (
									<span>
										{ ' ' }
										{
											term.meta
												.flotille_bridge_to_gatherpress_email
										}
									</span>
								) }
							{ attributes.showPhone &&
								term.meta
									?.flotille_bridge_to_gatherpress_phone && (
									<span>
										{ ' ' }
										{
											term.meta
												.flotille_bridge_to_gatherpress_phone
										}
									</span>
								) }
						</li>
					) )
				) : (
					<li>
						{ __(
							'Event organizers',
							'flotille-bridge-to-gatherpress'
						) }
					</li>
				) }
			</ul>
		</>
	);
}

registerBlockType( metadata.name, {
	icon: people,
	edit: Edit,
} );
