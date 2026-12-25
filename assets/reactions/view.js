import { getContext, store } from '@wordpress/interactivity';

/**
 * Refreshes the reader's state and optionally records an explicit choice.
 *
 * @since 4.0.0
 * @param {Object} context Block context.
 * @param {boolean} change Whether to submit a reaction.
 */
async function requestReaction( context, change ) {
	context.busy = true;
	context.notice = '';
	try {
		const body = new URLSearchParams( {
			action: 'canwbe_reaction',
			newsletter: context.newsletter,
		} );
		if ( change ) {
			body.set( 'nonce', context.nonce );
			body.set( 'liked', context.liked ? '0' : '1' );
		}
		const response = await fetch( context.endpoint, {
			method: 'POST',
			headers: { 'X-Requested-With': 'XMLHttpRequest' },
			body,
		} );
		const result = await response.json();
		if ( ! response.ok || ! result.success ) {
			throw new Error();
		}
		Object.assign( context, result.data );
	} catch {
		context.nonce = '';
		context.notice = context.error;
	} finally {
		context.busy = false;
	}
}

/**
 * Reveals the intended controls without treating navigation as a vote.
 *
 * @since 4.0.0
 */
function target() {
	const hash = window.location.hash;
	if ( hash === '#canwbe-like' || hash === '#canwbe-share' ) {
		const context = getContext();
		context.hidden = false;
		context.open = hash === '#canwbe-share';
		requestAnimationFrame( () => {
			const button = document.getElementById( hash.slice( 1 ) );
			button?.scrollIntoView( { block: 'center' } );
			button?.focus( { preventScroll: true } );
		} );
	}
}

/**
 * Creates a local portrait card with an optional, same-origin cover.
 *
 * @since 4.0.0
 * @param {Object} context Newsletter metadata.
 * @return {Promise<Blob>} Story PNG.
 */
async function storyImage( context ) {
	const canvas = document.createElement( 'canvas' );
	canvas.width = 1080;
	canvas.height = 1920;
	const ctx = canvas.getContext( '2d' );
	ctx.fillStyle = '#172d32';
	ctx.fillRect( 0, 0, 1080, 1920 );
	let top = 560;
	if ( context.cover && new URL( context.cover, location.href ).origin === location.origin ) {
		const image = new Image();
		image.crossOrigin = 'anonymous';
		image.src = context.cover;
		try {
			await image.decode();
			const scale = Math.max( 1080 / image.width, 810 / image.height );
			const width = 1080 / scale;
			const height = 810 / scale;
			ctx.drawImage( image, ( image.width - width ) / 2, ( image.height - height ) / 2, width, height, 0, 0, 1080, 810 );
			top = 930;
		} catch {
			// A missing cover still leaves a usable text card.
		}
	}
	ctx.fillStyle = '#ace3c4';
	ctx.font = '600 42px sans-serif';
	ctx.fillText( context.site, 84, top, 912 );
	ctx.fillStyle = '#fff';
	ctx.font = '700 82px serif';
	const lines = [];
	let line = '';
	for ( const word of context.title.split( /\s+/ ) ) {
		const next = line ? line + ' ' + word : word;
		if ( line && ctx.measureText( next ).width > 912 ) {
			lines.push( line );
			line = word;
		} else {
			line = next;
		}
	}
	lines.push( line );
	lines.slice( 0, 5 ).forEach( ( text, i ) => {
		ctx.fillText( text + ( i === 4 && lines.length > 5 ? '…' : '' ), 84, top + 138 + i * 100, 912 );
	} );
	ctx.fillStyle = '#ace3c4';
	ctx.font = '42px sans-serif';
	ctx.fillText( new URL( context.url ).hostname, 84, 1630, 912 );
	return new Promise( ( resolve, reject ) => canvas.toBlob( ( blob ) => blob ? resolve( blob ) : reject( new Error() ), 'image/png' ) );
}

store( 'canwbe/reactions', {
	state: {
		get heart() {
			return getContext().liked ? '♥' : '♡';
		},
	},
	callbacks: {
		/** Refreshes the fallback when a link opens it on the current page. */
		*target() {
			const context = getContext();
			const hidden = context.hidden;
			target();
			if ( hidden && ! context.hidden ) {
				yield requestReaction( context, false );
			}
		},
		/** Loads the current reader's vote outside the page cache. */
		*init() {
			const context = getContext();
			target();
			if ( ! context.hidden ) {
				yield requestReaction( context, false );
			}
		},
	},
	actions: {
		/** Submits a single vote or withdrawal. */
		*like() {
			const context = getContext();
			if ( context.busy ) {
				return;
			}
			if ( ! context.nonce ) {
				yield requestReaction( context, false );
				return;
			}
			yield requestReaction( context, true );
		},
		/** Toggles the sharing controls. */
		share() {
			const context = getContext();
			context.open = ! context.open;
			context.notice = '';
		},
		/** Offers native file sharing and keeps a download available. */
		*story() {
			const context = getContext();
			context.preparing = true;
			try {
				const blob = yield storyImage( context );
				if ( context.download ) {
					URL.revokeObjectURL( context.download );
				}
				context.download = URL.createObjectURL( blob );
				context.notice = context.storyHint;
				if ( navigator.share && navigator.canShare && window.File ) {
					const files = [ new File( [ blob ], 'newsletter.png', { type: 'image/png' } ) ];
					if ( navigator.canShare( { files } ) ) {
						yield navigator.share( { files } );
					}
				}
			} catch {
				context.notice = context.download ? context.storyHint : context.storyError;
			} finally {
				context.preparing = false;
			}
		},
	},
} );
