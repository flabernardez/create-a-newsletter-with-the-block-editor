import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	TextControl,
	TextareaControl,
	ToggleControl,
	PanelBody,
	PanelRow
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';

registerBlockType( metadata.name, {
	edit: function ( props ) {
		const { attributes, setAttributes } = props;
		const blockProps = useBlockProps();

		const {
			title,
			description,
			buttonText,
			successMessage,
			showNameField,
			placeholderEmail,
			placeholderName,
			privacyText,
			gdprText,
			layout
		} = attributes;

		return (
			<>
				<InspectorControls>
					<PanelBody
						title={ __( 'Form Content', 'create-a-newsletter-with-the-block-editor' ) }
						initialOpen={ true }
					>
						<TextControl
							label={ __( 'Title', 'create-a-newsletter-with-the-block-editor' ) }
							value={ title }
							onChange={ ( value ) => setAttributes( { title: value } ) }
							__nextHasNoMarginBottom
						/>

						<TextareaControl
							label={ __( 'Description', 'create-a-newsletter-with-the-block-editor' ) }
							value={ description }
							onChange={ ( value ) => setAttributes( { description: value } ) }
							__nextHasNoMarginBottom
						/>

						<TextControl
							label={ __( 'Button Text', 'create-a-newsletter-with-the-block-editor' ) }
							value={ buttonText }
							onChange={ ( value ) => setAttributes( { buttonText: value } ) }
							__nextHasNoMarginBottom
						/>

						<TextControl
							label={ __( 'Success Message', 'create-a-newsletter-with-the-block-editor' ) }
							value={ successMessage }
							onChange={ ( value ) => setAttributes( { successMessage: value } ) }
							__nextHasNoMarginBottom
						/>

						<ToggleControl
							label={ __( 'Show Name Field', 'create-a-newsletter-with-the-block-editor' ) }
							checked={ showNameField }
							onChange={ ( value ) => setAttributes( { showNameField: value } ) }
							__nextHasNoMarginBottom
						/>

						<PanelRow>
							<label style={ { marginBottom: '8px' } }>
								{ __( 'Fields Layout', 'create-a-newsletter-with-the-block-editor' ) }
							</label>
						</PanelRow>
						<PanelRow>
							<select
								value={ layout }
								onChange={ ( e ) => setAttributes( { layout: e.target.value } ) }
								style={ { width: '100%' } }
							>
								<option value="vertical">{ __( 'Vertical', 'create-a-newsletter-with-the-block-editor' ) }</option>
								<option value="horizontal">{ __( 'Horizontal', 'create-a-newsletter-with-the-block-editor' ) }</option>
							</select>
						</PanelRow>
					</PanelBody>

					<PanelBody
						title={ __( 'Placeholders', 'create-a-newsletter-with-the-block-editor' ) }
						initialOpen={ false }
					>
						<TextControl
							label={ __( 'Email Placeholder', 'create-a-newsletter-with-the-block-editor' ) }
							value={ placeholderEmail }
							onChange={ ( value ) => setAttributes( { placeholderEmail: value } ) }
							__nextHasNoMarginBottom
						/>

						{ showNameField && (
							<TextControl
								label={ __( 'Name Placeholder', 'create-a-newsletter-with-the-block-editor' ) }
								value={ placeholderName }
								onChange={ ( value ) => setAttributes( { placeholderName: value } ) }
								__nextHasNoMarginBottom
							/>
						) }
					</PanelBody>

					<PanelBody
						title={ __( 'Privacy & GDPR', 'create-a-newsletter-with-the-block-editor' ) }
						initialOpen={ false }
					>
						<TextControl
							label={ __( 'Privacy Checkbox Text', 'create-a-newsletter-with-the-block-editor' ) }
							value={ privacyText }
							onChange={ ( value ) => setAttributes( { privacyText: value } ) }
							__nextHasNoMarginBottom
						/>

						<TextareaControl
							label={ __( 'GDPR Information Text', 'create-a-newsletter-with-the-block-editor' ) }
							value={ gdprText }
							onChange={ ( value ) => setAttributes( { gdprText: value } ) }
							rows={ 5 }
							__nextHasNoMarginBottom
						/>
					</PanelBody>
				</InspectorControls>

				<div { ...blockProps }>
					<div className="canwbe-subscription-form-wrapper">
						<div className="canwbe-subscription-form-container">
							<h3 className="canwbe-subscription-form-title">
								{ title }
							</h3>

							<p className="canwbe-subscription-form-description">
								{ description }
							</p>

							<div className={ `canwbe-form-fields canwbe-layout-${ layout || 'vertical' }` }>
								{ showNameField && (
									<div className="canwbe-form-field">
										<label className="canwbe-field-label">{ __( 'Name', 'create-a-newsletter-with-the-block-editor' ) }</label>
										<input
											type="text"
											placeholder={ placeholderName }
											className="canwbe-form-input canwbe-name-input"
											disabled
										/>
									</div>
								) }

								<div className="canwbe-form-field">
									<label className="canwbe-field-label">{ __( 'Email', 'create-a-newsletter-with-the-block-editor' ) }</label>
									<input
										type="email"
										placeholder={ placeholderEmail }
										className="canwbe-form-input canwbe-email-input"
										disabled
									/>
								</div>

								<div className="canwbe-form-field canwbe-privacy-field">
									<label className="canwbe-privacy-label">
										<input
											type="checkbox"
											className="canwbe-privacy-checkbox"
											disabled
										/>
										<span className="canwbe-privacy-text">{ privacyText }</span>
									</label>
								</div>

								{ gdprText && (
									<div className="canwbe-form-field canwbe-gdpr-field">
										<p className="canwbe-gdpr-text">{ gdprText }</p>
									</div>
								) }

								<div className="canwbe-form-field canwbe-button-field">
									<button
										type="button"
										className="wp-block-button__link wp-element-button canwbe-form-button"
										disabled
									>
										{ buttonText }
									</button>
								</div>
							</div>

							<div className="canwbe-editor-notice">
								{ __( 'Preview: This form will be functional on the frontend.', 'create-a-newsletter-with-the-block-editor' ) }
							</div>
						</div>
					</div>
				</div>
			</>
		);
	},

	save: function () {
		return null;
	}
} );
