/**
 * Calendar Filter block: in the editor, a preview of the form (not usable there) with the site's topics; on the
 * site, rendered in PHP (render.php).
 */
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useInstanceId } from '@wordpress/compose';
import { __ } from '@wordpress/i18n';
import { search } from '@wordpress/icons';

import metadata from './block.json';
import './style.scss';

function Edit( { attributes, setAttributes } ) {
	const topics = useSelect(
		( select ) =>
			select( coreStore ).getEntityRecords(
				'taxonomy',
				'gatherpress_topic',
				{
					per_page: -1,
					hide_empty: true,
				}
			),
		[]
	);
	const blockProps = useBlockProps();
	const id = useInstanceId( Edit, 'flotille-calendar-filter-preview' );
	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Settings', 'flotille-bridge-to-gatherpress' ) }
				>
					<ToggleControl
						label={ __(
							'Topic dropdown',
							'flotille-bridge-to-gatherpress'
						) }
						checked={ attributes.showTopics }
						onChange={ ( showTopics ) =>
							setAttributes( { showTopics } )
						}
					/>
					<ToggleControl
						label={ __(
							'Search field',
							'flotille-bridge-to-gatherpress'
						) }
						checked={ attributes.showSearch }
						onChange={ ( showSearch ) =>
							setAttributes( { showSearch } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps } inert="">
				{ attributes.showTopics && (
					<p className="wp-block-flotille-bridge-to-gatherpress-calendar-filter__field">
						<label htmlFor={ `${ id }-topic` }>
							{ __( 'Topic', 'flotille-bridge-to-gatherpress' ) }
						</label>
						<select id={ `${ id }-topic` }>
							<option>
								{ __(
									'All topics',
									'flotille-bridge-to-gatherpress'
								) }
							</option>
							{ ( topics || [] ).map( ( topic ) => (
								<option key={ topic.id }>{ topic.name }</option>
							) ) }
						</select>
					</p>
				) }
				{ attributes.showSearch && (
					<p className="wp-block-flotille-bridge-to-gatherpress-calendar-filter__field">
						<label htmlFor={ `${ id }-search` }>
							{ __(
								'Search events',
								'flotille-bridge-to-gatherpress'
							) }
						</label>
						<input type="search" id={ `${ id }-search` } />
					</p>
				) }
				<p className="wp-block-flotille-bridge-to-gatherpress-calendar-filter__actions">
					<button type="button" className="wp-element-button">
						{ __(
							'Show events',
							'flotille-bridge-to-gatherpress'
						) }
					</button>
				</p>
			</div>
		</>
	);
}

registerBlockType( metadata.name, {
	icon: search,
	edit: Edit,
} );
