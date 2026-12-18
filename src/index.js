import { registerBlockType } from '@wordpress/blocks';
import { registerPlugin } from '@wordpress/plugins';
import { useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import Edit from './edit';
import NewsletterMetaFields from './components/NewsletterMetaFields';
import './email-media';

import './style.css';
import './index.css';

// Child block edit components
import FormFieldEdit from './blocks/form-field/edit';
import FormLabelEdit from './blocks/form-label/edit';
import FormInputEdit from './blocks/form-input/edit';
import PrivacyCheckboxEdit from './blocks/privacy-checkbox/edit';
import GdprInfoEdit from './blocks/gdpr-info/edit';
import SubmitButtonEdit from './blocks/submit-button/edit';
import SuccessMessageEdit from './blocks/success-message/edit';
import ErrorMessageEdit from './blocks/error-message/edit';

// ─── Newsletter document panels (intro message, recipients, design) ──

registerPlugin( 'canwbe-newsletter-meta-fields', {
	render: NewsletterMetaFields,
	icon: 'email',
} );

// ─── Full supports shared by all child blocks ───────────────────

const FULL_SUPPORTS = {
	color: {
		text: true,
		background: true,
		gradients: true,
		link: true,
		__experimentalDefaultControls: { text: true, background: true },
	},
	__experimentalBorder: {
		color: true,
		radius: true,
		width: true,
		style: true,
		__experimentalDefaultControls: { color: true, radius: true, width: true, style: true },
	},
	spacing: {
		padding: true,
		margin: true,
		blockGap: true,
		__experimentalDefaultControls: { padding: true, margin: true },
	},
	typography: {
		fontSize: true,
		fontFamily: true,
		fontStyle: true,
		fontWeight: true,
		lineHeight: true,
		textDecoration: true,
		textTransform: true,
		letterSpacing: true,
		__experimentalDefaultControls: { fontSize: true, fontFamily: true },
	},
	shadow: true,
};

// ─── Form Label ─────────────────────────────────────────────────

registerBlockType( 'canwbe/form-label', {
	apiVersion: 3,
	title: __( 'Form Label', 'create-a-newsletter-with-the-block-editor' ),
	category: 'widgets',
	parent: [ 'canwbe/form-field' ],
	icon: 'tag',
	attributes: {
		text: { type: 'string', default: '' },
		showRequired: { type: 'boolean', default: false },
	},
	supports: FULL_SUPPORTS,
	edit: FormLabelEdit,
	save: () => null,
} );

// ─── Form Input ─────────────────────────────────────────────────

registerBlockType( 'canwbe/form-input', {
	apiVersion: 3,
	title: __( 'Form Input', 'create-a-newsletter-with-the-block-editor' ),
	category: 'widgets',
	parent: [ 'canwbe/form-field' ],
	icon: 'edit',
	attributes: {
		fieldType: { type: 'string', default: 'text' },
		name: { type: 'string', default: '' },
		placeholder: { type: 'string', default: '' },
		required: { type: 'boolean', default: false },
		style: {
			type: 'object',
			default: {
				border: {
					width: '1px',
					style: 'solid',
					color: '#cccccc',
					radius: '4px',
				},
				spacing: {
					padding: {
						top: '0.75rem',
						right: '0.75rem',
						bottom: '0.75rem',
						left: '0.75rem',
					},
				},
			},
		},
	},
	supports: FULL_SUPPORTS,
	edit: FormInputEdit,
	save: () => null,
} );

// ─── Form Field (container for label + input) ──────────────────

registerBlockType( 'canwbe/form-field', {
	apiVersion: 3,
	title: __( 'Form Field', 'create-a-newsletter-with-the-block-editor' ),
	category: 'widgets',
	ancestor: [ 'canwbe/subscription-form' ],
	icon: 'email',
	attributes: {
		name: { type: 'string', default: '' },
	},
	usesContext: [ 'canwbe/showNameField' ],
	supports: FULL_SUPPORTS,
	edit: FormFieldEdit,
	save: function SaveFormField() {
		const blockProps = useBlockProps.save( { className: 'canwbe-form-field' } );
		const innerBlocksProps = useInnerBlocksProps.save( blockProps );
		return <div { ...innerBlocksProps } />;
	},
} );

// ─── Privacy Checkbox ───────────────────────────────────────────

registerBlockType( 'canwbe/privacy-checkbox', {
	apiVersion: 3,
	title: __( 'Privacy Checkbox', 'create-a-newsletter-with-the-block-editor' ),
	category: 'widgets',
	ancestor: [ 'canwbe/subscription-form' ],
	icon: 'shield',
	attributes: {
		text: { type: 'string', default: 'I accept the privacy policy' },
		checkColor: { type: 'string', default: '#ffffff' },
		checkedBackground: { type: 'string', default: '#0073aa' },
		uncheckedBackground: { type: 'string', default: 'transparent' },
		checkSvg: { type: 'string', default: '' },
		checkboxSize: { type: 'string', default: '20px' },
	},
	supports: FULL_SUPPORTS,
	edit: PrivacyCheckboxEdit,
	save: () => null,
} );

// ─── GDPR Info ──────────────────────────────────────────────────

registerBlockType( 'canwbe/gdpr-info', {
	apiVersion: 3,
	title: __( 'GDPR Info', 'create-a-newsletter-with-the-block-editor' ),
	category: 'widgets',
	ancestor: [ 'canwbe/subscription-form' ],
	icon: 'info-outline',
	attributes: {
		text: { type: 'string', default: '' },
	},
	supports: FULL_SUPPORTS,
	edit: GdprInfoEdit,
	save: () => null,
} );

// ─── Submit Button ──────────────────────────────────────────────

registerBlockType( 'canwbe/submit-button', {
	apiVersion: 3,
	title: __( 'Submit Button', 'create-a-newsletter-with-the-block-editor' ),
	category: 'widgets',
	ancestor: [ 'canwbe/subscription-form' ],
	icon: 'button',
	attributes: {
		text: { type: 'string', default: 'Subscribe' },
	},
	supports: FULL_SUPPORTS,
	edit: SubmitButtonEdit,
	save: () => null,
} );

// ─── Success Message ────────────────────────────────────────────

registerBlockType( 'canwbe/success-message', {
	apiVersion: 3,
	title: __( 'Success Message', 'create-a-newsletter-with-the-block-editor' ),
	category: 'widgets',
	ancestor: [ 'canwbe/subscription-form' ],
	icon: 'yes-alt',
	attributes: {
		text: { type: 'string', default: 'Thank you for subscribing!' },
		redirectUrl: { type: 'string', default: '' },
	},
	supports: FULL_SUPPORTS,
	edit: SuccessMessageEdit,
	save: () => null,
} );

// ─── Error Message ──────────────────────────────────────────────

registerBlockType( 'canwbe/error-message', {
	apiVersion: 3,
	title: __( 'Error Message', 'create-a-newsletter-with-the-block-editor' ),
	category: 'widgets',
	ancestor: [ 'canwbe/subscription-form' ],
	icon: 'warning',
	attributes: {
		text: { type: 'string', default: 'An error occurred. Please try again.' },
	},
	supports: FULL_SUPPORTS,
	edit: ErrorMessageEdit,
	save: () => null,
} );

// ─── Parent Block ───────────────────────────────────────────────

registerBlockType( metadata.name, {
	edit: Edit,

	save: function Save() {
		const blockProps = useBlockProps.save( {
			className: 'canwbe-subscription-form-wrapper',
		} );
		const innerBlocksProps = useInnerBlocksProps.save( blockProps );
		return <div { ...innerBlocksProps } />;
	},

	deprecated: [
		{
			attributes: {
				...metadata.attributes,
				title: { type: 'string', default: 'Subscribe to Newsletter' },
				description: { type: 'string', default: 'Stay updated with our latest news and updates.' },
				buttonText: { type: 'string', default: 'Subscribe' },
				successMessage: { type: 'string', default: 'Thank you for subscribing!' },
				placeholderEmail: { type: 'string', default: 'Your email address' },
				placeholderName: { type: 'string', default: 'Your name (optional)' },
				privacyText: { type: 'string', default: 'I accept the privacy policy' },
				gdprText: { type: 'string', default: '' },
				alignment: { type: 'string', default: 'left' },
				layout: { type: 'string', default: 'vertical' },
			},
			supports: metadata.supports,
			save() {
				return null;
			},
		},
	],
} );
