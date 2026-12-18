import { useBlockProps, RichText } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

export default function FormLabelEdit( { attributes, setAttributes } ) {
	const { text, showRequired } = attributes;
	const blockProps = useBlockProps( {
		className: 'canwbe-field-label',
	} );

	return (
		<div { ...blockProps }>
			<RichText
				tagName="span"
				value={ text }
				onChange={ ( value ) => setAttributes( { text: value } ) }
				placeholder={ __( 'Field label...', 'create-a-newsletter-with-the-block-editor' ) }
				allowedFormats={ [ 'core/bold', 'core/italic' ] }
			/>
			{ showRequired && <span className="canwbe-required"> *</span> }
		</div>
	);
}
