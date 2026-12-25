/**
 * Registers the dynamic block and a non-interactive template preview.
 *
 * @since 4.0.0
 */
( function ( wp, labels ) {
	const el = wp.element.createElement;
	wp.blocks.registerBlockType( 'canwbe/reactions', {
		title: labels.title,
		edit() {
			return el( 'div', wp.blockEditor.useBlockProps(),
				el( 'div', { className: 'canwbe-actions' },
					el( 'span', null, '♡ ' + labels.like + ' 0' ),
					el( 'span', null, labels.comment ),
					el( 'span', null, '↗ ' + labels.share )
				)
			);
		},
		save: () => null,
	} );
} )( window.wp, window.canwbeReactions );
