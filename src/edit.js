import { useBlockProps, useInnerBlocksProps, InspectorControls } from '@wordpress/block-editor';
import { ToggleControl, PanelBody, SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const TEMPLATE = [
	[ 'core/heading', {
		level: 3,
		placeholder: 'Newsletter title...',
		lock: { move: true, remove: true },
	} ],
	[ 'core/paragraph', {
		placeholder: 'Description...',
		lock: { move: true, remove: true },
	} ],
	[ 'canwbe/form-field', {
		name: 'subscriber_name',
		lock: { move: true, remove: true },
	}, [
		[ 'canwbe/form-label', {
			text: 'Name',
			showRequired: false,
			lock: { move: true, remove: true },
		} ],
		[ 'canwbe/form-input', {
			fieldType: 'text',
			name: 'subscriber_name',
			placeholder: 'Your name',
			required: false,
			lock: { move: true, remove: true },
		} ],
	] ],
	[ 'canwbe/form-field', {
		name: 'subscriber_email',
		lock: { move: true, remove: true },
	}, [
		[ 'canwbe/form-label', {
			text: 'Email',
			showRequired: true,
			lock: { move: true, remove: true },
		} ],
		[ 'canwbe/form-input', {
			fieldType: 'email',
			name: 'subscriber_email',
			placeholder: 'Your email',
			required: true,
			lock: { move: true, remove: true },
		} ],
	] ],
	[ 'canwbe/privacy-checkbox', {
		text: 'I accept the privacy policy',
		lock: { move: true, remove: true },
	} ],
	[ 'canwbe/gdpr-info', {
		lock: { move: true, remove: true },
	} ],
	[ 'canwbe/submit-button', {
		text: 'Subscribe',
		lock: { move: true, remove: true },
	} ],
	[ 'canwbe/success-message', {
		text: 'Thank you for subscribing!',
		lock: { move: true, remove: true },
	} ],
	[ 'canwbe/error-message', {
		text: 'An error occurred. Please try again.',
		lock: { move: true, remove: true },
	} ],
];

const ALLOWED_BLOCKS = [
	'core/heading',
	'core/paragraph',
	'core/group',
	'core/columns',
	'core/spacer',
	'core/separator',
	'canwbe/form-field',
	'canwbe/privacy-checkbox',
	'canwbe/gdpr-info',
	'canwbe/submit-button',
	'canwbe/success-message',
	'canwbe/error-message',
];

export default function Edit( { attributes, setAttributes } ) {
	const { showNameField, listRole } = attributes;

	// Printed by canwbe_add_list_roles_to_editor().
	const listRoles = window.canwbeListRoles || [];

	const blockProps = useBlockProps( {
		className: 'canwbe-subscription-form-wrapper',
	} );

	const innerBlocksProps = useInnerBlocksProps( blockProps, {
		template: TEMPLATE,
		templateLock: 'all',
		allowedBlocks: ALLOWED_BLOCKS,
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Form Settings', 'create-a-newsletter-with-the-block-editor' ) }
					initialOpen={ true }
				>
					<ToggleControl
						label={ __( 'Show Name Field', 'create-a-newsletter-with-the-block-editor' ) }
						checked={ showNameField }
						onChange={ ( value ) => setAttributes( { showNameField: value } ) }
						__nextHasNoMarginBottom
					/>
					<SelectControl
						label={ __( 'Subscription list', 'create-a-newsletter-with-the-block-editor' ) }
						value={ listRole }
						options={ [
							{ value: '', label: __( 'Main list (plugin settings)', 'create-a-newsletter-with-the-block-editor' ) },
							...listRoles,
						] }
						onChange={ ( value ) => setAttributes( { listRole: value } ) }
						help={ __( 'User role given to people who confirm through this form. Choose the same role under Recipient Roles in a newsletter to send it to this list.', 'create-a-newsletter-with-the-block-editor' ) }
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...innerBlocksProps } />
		</>
	);
}
