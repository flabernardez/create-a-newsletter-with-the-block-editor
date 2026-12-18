import { useBlockProps, RichText, InspectorControls, PanelColorSettings } from '@wordpress/block-editor';
import {
	PanelBody,
	TextareaControl,
	RangeControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { RawHTML } from '@wordpress/element';

const DEFAULT_CHECK_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>';

export default function PrivacyCheckboxEdit( { attributes, setAttributes } ) {
	const {
		text,
		checkColor,
		checkedBackground,
		uncheckedBackground,
		checkSvg,
		checkboxSize,
	} = attributes;

	const blockProps = useBlockProps( {
		className: 'canwbe-privacy-field',
	} );

	const checkboxStyle = {
		'--checkbox-size': checkboxSize || '20px',
		'--check-color': checkColor || '#ffffff',
		'--checked-bg': checkedBackground || '#0073aa',
		'--unchecked-bg': uncheckedBackground || 'transparent',
	};

	return (
		<>
			<InspectorControls>
				<PanelColorSettings
					title={ __( 'Checkbox Colors', 'create-a-newsletter-with-the-block-editor' ) }
					initialOpen={ true }
					colorSettings={ [
						{
							value: checkColor || '#ffffff',
							onChange: ( value ) => setAttributes( { checkColor: value } ),
							label: __( 'Check Mark Color', 'create-a-newsletter-with-the-block-editor' ),
						},
						{
							value: checkedBackground || '#0073aa',
							onChange: ( value ) => setAttributes( { checkedBackground: value } ),
							label: __( 'Checked Background', 'create-a-newsletter-with-the-block-editor' ),
						},
						{
							value: uncheckedBackground || 'transparent',
							onChange: ( value ) => setAttributes( { uncheckedBackground: value || 'transparent' } ),
							label: __( 'Unchecked Background', 'create-a-newsletter-with-the-block-editor' ),
						},
					] }
				/>
				<PanelBody
					title={ __( 'Checkbox Settings', 'create-a-newsletter-with-the-block-editor' ) }
					initialOpen={ false }
				>
					<RangeControl
						label={ __( 'Checkbox Size (px)', 'create-a-newsletter-with-the-block-editor' ) }
						value={ parseInt( checkboxSize ) || 20 }
						onChange={ ( value ) => setAttributes( { checkboxSize: value + 'px' } ) }
						min={ 12 }
						max={ 40 }
						__nextHasNoMarginBottom
					/>

					<TextareaControl
						label={ __( 'Custom Check SVG', 'create-a-newsletter-with-the-block-editor' ) }
						value={ checkSvg || '' }
						onChange={ ( value ) => setAttributes( { checkSvg: value } ) }
						help={ __( 'Paste SVG code for the checkmark icon. Leave empty for the default checkmark.', 'create-a-newsletter-with-the-block-editor' ) }
						rows={ 4 }
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				<label className="canwbe-privacy-label" style={ checkboxStyle }>
					<span className="canwbe-checkbox-visual canwbe-checkbox-visual--checked">
						<RawHTML>{ checkSvg || DEFAULT_CHECK_SVG }</RawHTML>
					</span>
					<RichText
						tagName="span"
						className="canwbe-privacy-text"
						value={ text }
						onChange={ ( value ) => setAttributes( { text: value } ) }
						placeholder={ __( 'I accept the privacy policy', 'create-a-newsletter-with-the-block-editor' ) }
						allowedFormats={ [ 'core/bold', 'core/italic', 'core/link' ] }
					/>
				</label>
			</div>
		</>
	);
}
