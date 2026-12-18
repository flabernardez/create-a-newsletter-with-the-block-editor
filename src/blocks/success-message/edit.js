import { useBlockProps, RichText, InspectorControls } from '@wordpress/block-editor';
import { TextControl, PanelBody } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function SuccessMessageEdit( { attributes, setAttributes } ) {
	const { text, redirectUrl } = attributes;
	const blockProps = useBlockProps( {
		className: 'canwbe-success-message',
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Redirect', 'create-a-newsletter-with-the-block-editor' ) }
					initialOpen={ true }
				>
					<TextControl
						label={ __( 'Redirect URL (optional)', 'create-a-newsletter-with-the-block-editor' ) }
						value={ redirectUrl }
						onChange={ ( value ) => setAttributes( { redirectUrl: value } ) }
						help={ __( 'Redirect to this URL after successful subscription. Leave empty to show the success message instead.', 'create-a-newsletter-with-the-block-editor' ) }
						type="url"
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				<RichText
					tagName="p"
					value={ text }
					onChange={ ( value ) => setAttributes( { text: value } ) }
					placeholder={ __( 'Success message...', 'create-a-newsletter-with-the-block-editor' ) }
					allowedFormats={ [ 'core/bold', 'core/italic', 'core/link' ] }
				/>
			</div>
		</>
	);
}
