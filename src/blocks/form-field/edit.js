import { useBlockProps, useInnerBlocksProps } from '@wordpress/block-editor';

export default function FormFieldEdit( { attributes, context } ) {
	const { name } = attributes;
	const showNameField = context[ 'canwbe/showNameField' ];

	// Hide name field when toggle is off.
	if ( name === 'subscriber_name' && ! showNameField ) {
		return null;
	}

	const blockProps = useBlockProps( {
		className: 'canwbe-form-field',
	} );

	const innerBlocksProps = useInnerBlocksProps( blockProps, {
		templateLock: 'all',
		allowedBlocks: [ 'canwbe/form-label', 'canwbe/form-input' ],
	} );

	return <div { ...innerBlocksProps } />;
}
