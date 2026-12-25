/**
 * The event editor's Price panel (document sidebar of GatherPress events): the price as free text, saved in the
 * post meta the Event Price block shows.
 */
import { TextControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useEntityProp } from '@wordpress/core-data';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

const META = 'flotille_bridge_to_gatherpress_price';

function PricePanel() {
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);
	const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );
	if ( 'gatherpress_event' !== postType || ! meta ) {
		return null;
	}
	return (
		<PluginDocumentSettingPanel
			name="flotille-bridge-to-gatherpress-price"
			title={ __( 'Price', 'flotille-bridge-to-gatherpress' ) }
		>
			<TextControl
				__next40pxDefaultSize
				label={ __( 'Price', 'flotille-bridge-to-gatherpress' ) }
				help={ __(
					'As it should read, for example “CHF 25, members 15”. Shown by the Event Price block; empty: nothing.',
					'flotille-bridge-to-gatherpress'
				) }
				value={ meta[ META ] || '' }
				onChange={ ( value ) =>
					setMeta( { ...meta, [ META ]: value } )
				}
				maxLength={ 200 }
			/>
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'flotille-bridge-to-gatherpress-price', {
	render: PricePanel,
} );
