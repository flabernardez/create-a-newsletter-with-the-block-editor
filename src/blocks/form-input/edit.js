import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { TextControl, PanelBody } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function FormInputEdit( { attributes, setAttributes } ) {
	const { fieldType, placeholder } = attributes;
	const blockProps = useBlockProps( {
		className: 'canwbe-form-input',
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Input Settings', 'create-a-newsletter-with-the-block-editor' ) }
					initialOpen={ true }
				>
					<TextControl
						label={ __( 'Placeholder', 'create-a-newsletter-with-the-block-editor' ) }
						value={ placeholder }
						onChange={ ( value ) => setAttributes( { placeholder: value } ) }
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>

			<input
				{ ...blockProps }
				type={ fieldType }
				placeholder={ placeholder }
				disabled
			/>
		</>
	);
}
