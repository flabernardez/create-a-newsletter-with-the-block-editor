/**
 * Registers individually styled controls with fixed actions.
 *
 * @since 4.0.0
 */
( function ( wp, labels ) {
	const el = wp.element.createElement;
	const { useBlockProps, useInnerBlocksProps, InnerBlocks } = wp.blockEditor;
	const template = Object.entries( labels.actions ).map( ( [ action, name ] ) => [
		'canwbe/reaction-button', { action, metadata: { name } },
	] );

	wp.blocks.registerBlockType( 'canwbe/reaction-button', {
		title: labels.button,
		/** Previews the control without activating its frontend behaviour. */
		edit( { attributes: { action } } ) {
			const icon = { like: '♡', share: '↗' }[ action ];
			return el( 'span', useBlockProps(),
				icon && el( 'span', { 'aria-hidden': true }, icon ),
				labels.actions[ action ],
				action === 'like' && el( 'span', null, '0' )
			);
		},
		save: () => null,
	} );

	wp.blocks.registerBlockType( 'canwbe/reactions', {
		title: labels.title,
		/** Shows even the secondary controls so their styles can be edited. */
		edit() {
			const props = useBlockProps();
			const inner = useInnerBlocksProps( { className: 'canwbe-actions' }, {
				template,
				templateLock: 'all',
				orientation: 'horizontal',
				renderAppender: false,
			} );
			return el( 'div', props, el( 'div', inner ) );
		},
		save: () => el( InnerBlocks.Content ),
	} );
} )( window.wp, window.canwbeReactions );
