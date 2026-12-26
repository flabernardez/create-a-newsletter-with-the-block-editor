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
		edit( { attributes: { action, heartColor }, setAttributes, isSelected } ) {
			const like = action === 'like';
			const color = labels.palette.find( ( preset ) => preset.slug === heartColor ) ||
				labels.palette.find( ( preset ) => preset.slug === labels.active );
			const icon = { like: isSelected ? '♥' : '♡', share: '↗' }[ action ];
			return el( wp.element.Fragment, null,
				like && labels.palette.length > 0 && el( wp.blockEditor.InspectorControls, { group: 'styles' },
					el( wp.components.PanelBody, { title: labels.heart },
						el( wp.components.ColorPalette, {
							colors: labels.palette,
							value: color?.color,
							disableCustomColors: true,
							onChange: ( value ) => setAttributes( {
								heartColor: labels.palette.find( ( preset ) => preset.color === value )?.slug,
							} ),
						} )
					)
				),
				el( 'span', useBlockProps(),
					icon && el( 'span', {
						'aria-hidden': true,
						style: like && isSelected && color ? { color: `var(--wp--preset--color--${ color.slug })` } : undefined,
					}, icon ),
					labels.actions[ action ],
					like && el( 'span', null, '0' )
				)
			);
		},
		save: () => null,
	} );

	wp.blocks.registerBlockType( 'canwbe/reactions', {
		title: labels.title,
		/** Shows even the secondary controls so their styles can be edited. */
		edit() {
			const props = useBlockProps( {
				style: labels.hover ? { '--canwbe-hover': `var(--wp--preset--color--${ labels.hover })` } : undefined,
			} );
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
