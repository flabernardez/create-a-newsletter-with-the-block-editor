/**
 * Email media controls.
 *
 * Adds an "Email image" panel to blocks in newsletters, and gives videos a
 * poster taken from their first frame, which the email shows instead of the
 * player. The swap itself happens in includes/email-media.php.
 *
 * @since 1.21.0
 */
import { addFilter } from '@wordpress/hooks';
import { createHigherOrderComponent } from '@wordpress/compose';
import { InspectorControls, MediaUpload, MediaUploadCheck } from '@wordpress/block-editor';
import { PanelBody, Button, TextControl, Notice } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

const TEXT_DOMAIN = 'create-a-newsletter-with-the-block-editor';

// Stored on every block, so any of them can carry an image for the email.
addFilter( 'blocks.registerBlockType', 'canwbe/email-media-attributes', ( settings ) => ( {
	...settings,
	attributes: {
		...settings.attributes,
		canwbeEmailImage: { type: 'object' },
		canwbeEmailLink: { type: 'string' },
	},
} ) );

/**
 * Captures the first frame of a video and uploads it as a JPEG.
 *
 * @since 1.21.0
 *
 * @param {string} src Video URL, served from this site.
 * @return {Promise<Object>} Uploaded media object.
 */
export function uploadFirstFrame( src ) {
	return new Promise( ( resolve, reject ) => {
		const video = document.createElement( 'video' );
		video.crossOrigin = 'anonymous';
		video.muted = true;
		video.preload = 'auto';
		video.src = src;

		video.addEventListener( 'error', () => reject( new Error( 'video' ) ) );
		video.addEventListener( 'loadeddata', () => {
			// Not 0: some encoders leave the very first frame black.
			video.currentTime = Math.min( 0.1, video.duration || 0 );
		} );
		video.addEventListener( 'seeked', () => {
			const canvas = document.createElement( 'canvas' );
			canvas.width = video.videoWidth;
			canvas.height = video.videoHeight;
			canvas.getContext( '2d' ).drawImage( video, 0, 0 );

			canvas.toBlob( ( blob ) => {
				if ( ! blob ) {
					reject( new Error( 'canvas' ) );
					return;
				}

				const name = ( src.split( '/' ).pop() || 'video' ).replace( /\.[^.]+$/, '' );
				const body = new window.FormData();
				body.append( 'file', blob, `${ name }-poster.jpg` );

				apiFetch( { path: '/wp/v2/media', method: 'POST', body } ).then( resolve, reject );
			}, 'image/jpeg', 0.85 );
		}, { once: true } );
	} );
}

const withEmailMedia = createHigherOrderComponent( ( BlockEdit ) => ( props ) => {
	const { name, attributes, setAttributes, isSelected } = props;
	const isNewsletter = useSelect( ( select ) => 'newsletter' === select( 'core/editor' )?.getCurrentPostType(), [] );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const tried = useRef( false );

	const isVideo = 'core/video' === name;
	const isInstagram = 'core/html' === name && ( attributes.content || '' ).includes( 'instagram-media' );
	const generatePoster = () => {
		setBusy( true );
		setError( '' );
		uploadFirstFrame( attributes.src )
			.then( ( media ) => setAttributes( { poster: media.source_url } ) )
			.catch( () => setError( __( 'The first frame could not be captured.', TEXT_DOMAIN ) ) )
			.finally( () => setBusy( false ) );
	};

	// The email needs a picture of the video, so newsletters get one by default.
	useEffect( () => {
		if ( isNewsletter && isVideo && attributes.src && ! attributes.poster && ! tried.current ) {
			tried.current = true;
			generatePoster();
		}
	}, [ isNewsletter, isVideo, attributes.src, attributes.poster ] );

	if ( ! isNewsletter ) {
		return <BlockEdit { ...props } />;
	}

	const image = attributes.canwbeEmailImage;

	return (
		<>
			<BlockEdit { ...props } />
			{ isSelected && (
				<InspectorControls>
					<PanelBody title={ __( 'Email image', TEXT_DOMAIN ) } initialOpen={ !! image || isVideo || isInstagram }>
						<p>
							{ isVideo && __( 'In the email the video is shown as its poster (or this image) at 16:9 with a play icon, linked to the video on the web.', TEXT_DOMAIN ) }
							{ isInstagram && __( 'In the email this post becomes a card like the Instagram embed. Choose here the photo or a frame of the reel: Instagram does not let the server download it.', TEXT_DOMAIN ) }
							{ ! isVideo && ! isInstagram && __( 'In the email this block is replaced by this image, linked to the address below.', TEXT_DOMAIN ) }
						</p>
						{ image?.url && <img src={ image.url } alt="" style={ { width: '100%', marginBottom: 8 } } /> }
						<MediaUploadCheck>
							<MediaUpload
								allowedTypes={ [ 'image' ] }
								value={ image?.id }
								onSelect={ ( media ) => setAttributes( { canwbeEmailImage: { id: media.id, url: media.url } } ) }
								render={ ( { open } ) => (
									<Button variant="secondary" onClick={ open }>
										{ image ? __( 'Replace image', TEXT_DOMAIN ) : __( 'Choose image', TEXT_DOMAIN ) }
									</Button>
								) }
							/>
						</MediaUploadCheck>
						{ image && (
							<Button variant="link" isDestructive onClick={ () => setAttributes( { canwbeEmailImage: undefined } ) }>
								{ __( 'Remove', TEXT_DOMAIN ) }
							</Button>
						) }
						<TextControl
							label={ __( 'Link', TEXT_DOMAIN ) }
							value={ attributes.canwbeEmailLink || '' }
							placeholder={ isVideo ? __( 'The video on the web', TEXT_DOMAIN ) : __( 'Automatic', TEXT_DOMAIN ) }
							onChange={ ( value ) => setAttributes( { canwbeEmailLink: value || undefined } ) }
							__nextHasNoMarginBottom
						/>
						{ isVideo && attributes.src && (
							<Button variant="secondary" isBusy={ busy } disabled={ busy } onClick={ generatePoster } style={ { marginTop: 12 } }>
								{ __( 'Use the first frame as poster', TEXT_DOMAIN ) }
							</Button>
						) }
						{ error && <Notice status="error" isDismissible={ false }>{ error }</Notice> }
					</PanelBody>
				</InspectorControls>
			) }
		</>
	);
}, 'withEmailMedia' );

addFilter( 'editor.BlockEdit', 'canwbe/email-media-controls', withEmailMedia );
