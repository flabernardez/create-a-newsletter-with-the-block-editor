import { useBlockProps, RichText } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

export default function GdprInfoEdit( { attributes, setAttributes } ) {
	const { text } = attributes;
	const blockProps = useBlockProps( {
		className: 'canwbe-gdpr-field',
	} );

	return (
		<div { ...blockProps }>
			<RichText
				tagName="p"
				className="canwbe-gdpr-text"
				value={ text }
				onChange={ ( value ) => setAttributes( { text: value } ) }
				placeholder={ __( 'GDPR information text (optional)...', 'create-a-newsletter-with-the-block-editor' ) }
			/>
		</div>
	);
}
