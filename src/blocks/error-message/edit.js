import { useBlockProps, RichText } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

export default function ErrorMessageEdit( { attributes, setAttributes } ) {
	const { text } = attributes;
	const blockProps = useBlockProps( {
		className: 'canwbe-error-message',
	} );

	return (
		<div { ...blockProps }>
			<RichText
				tagName="p"
				value={ text }
				onChange={ ( value ) => setAttributes( { text: value } ) }
				placeholder={ __( 'Error message...', 'create-a-newsletter-with-the-block-editor' ) }
				allowedFormats={ [ 'core/bold', 'core/italic', 'core/link' ] }
			/>
		</div>
	);
}
