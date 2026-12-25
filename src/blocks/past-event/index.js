/**
 * Past Event Label block: in the editor its text, always shown (with a note that visitors see it only once the
 * event has ended); on the site, rendered in PHP (render.php).
 */
import { registerBlockType } from '@wordpress/blocks';
import { RichText, useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import { calendar } from '@wordpress/icons';

import metadata from './block.json';
import './style.scss';

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps( {
		title: __(
			'Shown only once the event has ended.',
			'flotille-bridge-to-gatherpress'
		),
	} );
	return (
		<RichText
			{ ...blockProps }
			tagName="p"
			allowedFormats={ [] }
			withoutInteractiveFormatting
			value={ attributes.label }
			placeholder={ __( 'Past event', 'flotille-bridge-to-gatherpress' ) }
			onChange={ ( label ) => setAttributes( { label } ) }
			aria-label={ __(
				'Past event label, shown only once the event has ended',
				'flotille-bridge-to-gatherpress'
			) }
		/>
	);
}

registerBlockType( metadata.name, {
	icon: calendar,
	edit: Edit,
} );
