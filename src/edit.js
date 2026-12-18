import { store as blockEditorStore, useBlockProps, useInnerBlocksProps, InspectorControls } from '@wordpress/block-editor';
import { Button, ToggleControl, PanelBody, SelectControl } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';

const TEMPLATE = [
	[ 'core/heading', {
		level: 3,
		placeholder: 'Newsletter title...',
	} ],
	[ 'core/paragraph', {
		placeholder: 'Description...',
	} ],
	[ 'canwbe/form-field', {
		name: 'subscriber_name',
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
	} ],
	[ 'canwbe/gdpr-info' ],
	[ 'canwbe/submit-button', {
		text: 'Subscribe',
	} ],
	[ 'canwbe/success-message', {
		text: 'Thank you for subscribing!',
	} ],
	[ 'canwbe/error-message', {
		text: 'An error occurred. Please try again.',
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

export default function Edit( { attributes, setAttributes, clientId } ) {
	const { showNameField, listRole } = attributes;
	const { updateBlockAttributes } = useDispatch( blockEditorStore );
	const lockedBlocks = useSelect( ( select ) => {
		const editor = select( blockEditorStore );
		if ( editor.getSettings().canLockBlocks === false ) {
			return [];
		}
		return editor.getBlocks( clientId ).filter( ( block ) =>
			( block.attributes.lock?.move || block.attributes.lock?.remove ) && (
				block.name.startsWith( 'canwbe/' ) ||
				[ 'core/heading', 'core/paragraph' ].includes( block.name )
			)
		);
	}, [ clientId ] );

	/**
	 * Releases template locks so Gutenberg can replace selections with groups.
	 *
	 * @since 2.1.0
	 */
	function unlockLayout() {
		const updates = {};
		for ( const block of lockedBlocks ) {
			updates[ block.clientId ] = {
				lock: { ...block.attributes.lock, move: false, remove: false },
			};
		}
		updateBlockAttributes( Object.keys( updates ), updates, { uniqueByBlock: true } );
	}

	// Printed by canwbe_add_list_roles_to_editor().
	const listRoles = window.canwbeListRoles || [];

	const blockProps = useBlockProps( {
		className: 'canwbe-subscription-form-wrapper',
	} );

	const innerBlocksProps = useInnerBlocksProps( blockProps, {
		template: TEMPLATE,
		templateLock: false,
		allowedBlocks: ALLOWED_BLOCKS,
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Form Settings', 'create-a-newsletter-with-the-block-editor' ) }
					initialOpen={ true }
				>
					{ lockedBlocks.length > 0 && (
						<Button variant="secondary" onClick={ unlockLayout }>
							{ __( 'Unlock form layout', 'create-a-newsletter-with-the-block-editor' ) }
						</Button>
					) }
					<p>{ __( 'Move fields into groups, rows or columns using List View. For negative margins, choose a custom value in Styles → Dimensions → Margin.', 'create-a-newsletter-with-the-block-editor' ) }</p>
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
