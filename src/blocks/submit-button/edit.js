import { useBlockProps, RichText } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

export default function SubmitButtonEdit( { attributes, setAttributes } ) {
	const { text } = attributes;
	const blockProps = useBlockProps( {
		className: 'wp-block-button__link wp-element-button canwbe-form-button',
	} );

	return (
		<RichText
			{ ...blockProps }
			tagName="div"
			value={ text }
			onChange={ ( value ) => setAttributes( { text: value } ) }
			placeholder={ __( 'Subscribe', 'create-a-newsletter-with-the-block-editor' ) }
			allowedFormats={ [] }
		/>
	);
}
