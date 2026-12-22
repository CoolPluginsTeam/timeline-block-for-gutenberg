/**
 * Timeline Block — Auto-insert block on the new page / draft screen.
 *
 * Triggers when the URL contains ?action=filter-ctlb-blocks or ?ctlb_insert_block=1
 * (the latter loaded only after PHP verifies ctlb_insert_nonce on the editor URL).
 * Uses the Gutenberg data layer (no DOM scraping).
 */
( function ( wp ) {
	'use strict';

	wp.domReady( function () {
		const urlParams = new URLSearchParams( window.location.search );
		const isLegacy = urlParams.get( 'action' ) === 'filter-ctlb-blocks';
		const isInsert = urlParams.get( 'ctlb_insert_block' ) === '1';

		if ( ! isLegacy && ! isInsert ) {
			return;
		}

		const { createBlock, getBlockType } = wp.blocks;
		const { dispatch, select } = wp.data;

		const BLOCK_NAME = 'cp-timeline/content-timeline-block';
		const CHILD_BLOCK_NAME = 'cp-timeline/content-timeline-block-child';

		let done = false;
		let attempts = 0;
		const MAX_ATTEMPTS = 100; // ~20s at 200ms — hard stop so we never spin forever.

		/**
		 * Attempt to insert the block once all the editor preconditions are met.
		 *
		 * @return {boolean} True once the block has been inserted (or already exists),
		 *                   meaning no further attempts are needed.
		 */
		function tryInsert() {
			if ( done ) {
				return true;
			}

			attempts++;

			const blockEditor = select( 'core/block-editor' );
			const editor = select( 'core/editor' );

			// Make sure stores exist.
			if ( ! blockEditor || ! editor ) {
				return false;
			}

			// Wait until the editor has finished loading existing content.
			const isReady =
				typeof editor.__unstableIsEditorReady === 'function'
					? editor.__unstableIsEditorReady()
					: true;

			if ( ! isReady ) {
				return false;
			}

			// Make sure the block type is actually registered before inserting.
			if ( ! getBlockType( BLOCK_NAME ) ) {
				return false;
			}

			function findTimelineBlock( blocks ) {
				for ( let i = 0; i < blocks.length; i++ ) {
					if ( blocks[ i ].name === BLOCK_NAME ) {
						return blocks[ i ];
					}
					if ( blocks[ i ].innerBlocks && blocks[ i ].innerBlocks.length ) {
						const nested = findTimelineBlock( blocks[ i ].innerBlocks );
						if ( nested ) {
							return nested;
						}
					}
				}
				return null;
			}

			const existingBlock = findTimelineBlock( blockEditor.getBlocks() );
			const shouldReplace = Boolean( existingBlock && window.ctlbAiData && window.ctlbAiData.replaceExisting && Array.isArray( window.ctlbAiData.stories ) && window.ctlbAiData.stories.length > 0 );

			if ( existingBlock && ! shouldReplace ) {
				done = true;
				return true;
			}

			// Lock it in.
			done = true;

			let timelineBlock;
			let usedAiData = false;

			// If AI stories are available, construct the parent block with native child story blocks.
			if ( window.ctlbAiData && Array.isArray( window.ctlbAiData.stories ) && window.ctlbAiData.stories.length > 0 ) {
				usedAiData = true;
				const stories = window.ctlbAiData.stories;
				const tmContent = [];
				const childBlocks = [];

				stories.forEach( function ( s, i ) {
					const pos = ( i % 2 === 0 ) ? 'left' : 'right';
					const hasImage = !! s.image_url;
					const imgId = s.image_id ? parseInt( s.image_id, 10 ) : 0;

					tmContent.push( {
						time_heading: s.title || '',
						time_desc: s.desc || '',
						t_date: s.date || '',
						blockPosition: pos,
						timeLineImage: hasImage ? s.image_url : '',
						imageSize: 'full'
					} );

					const innerBlocks = [];
					if ( hasImage ) {
						innerBlocks.push( createBlock( 'core/image', {
							url: s.image_url,
							id: imgId,
							sizeSlug: 'large',
							className: 'ctlb-block-image',
							aspectRatio: '4/3',
							scale: 'cover'
						} ) );
					}
					innerBlocks.push( createBlock( 'core/heading', {
						level: 3,
						content: s.title || '',
						className: 'ctlb-block-title'
					} ) );
					innerBlocks.push( createBlock( 'core/paragraph', {
						content: s.desc || '',
						placeholder: 'Add your description here',
						className: 'ctlb-block-desc'
					} ) );

					const childBlock = createBlock( CHILD_BLOCK_NAME, {
						time_heading: s.title || '',
						time_desc: s.desc || '',
						t_date: s.date || '',
						icon: s.react_icon || 'FaFlag',
						iconToggle: 'true',
						blockPosition: pos,
						storyPositionHide: false,
						headingTag: 'h3',
						wodpressBlock: true,
						mediaBlock: hasImage,
						timeLineImage: hasImage ? s.image_url : '',
						imageSize: 'full',
						time_image: hasImage ? { id: imgId, url: s.image_url } : {}
					}, innerBlocks );

					childBlocks.push( childBlock );
				} );

				const lineColor = '#000000';
				const baseAttrs = {
					Orientation: 'right',
					timelineDesign: 'both-sided',
					timelineLayout: 'vertical',
					timelineItem: stories.length,
					tm_content: tmContent,
					LineColor: lineColor,
					iconBg: lineColor,
					iconColor: '#ffffff',
					coreSpacingReset: true
				};
				const mergedAttrs = ( shouldReplace && existingBlock && existingBlock.attributes )
					? Object.assign( {}, existingBlock.attributes, {
						timelineItem: stories.length,
						tm_content: tmContent,
					} )
					: baseAttrs;

				timelineBlock = createBlock( BLOCK_NAME, mergedAttrs, childBlocks );
			} else {
				timelineBlock = createBlock( BLOCK_NAME, {} );
			}

			if ( shouldReplace && existingBlock ) {
				dispatch( 'core/block-editor' ).replaceBlock( existingBlock.clientId, timelineBlock );
			} else {
				// Insert at the top of the page, then select it.
				dispatch( 'core/block-editor' ).insertBlocks( timelineBlock, 0 );
			}
			dispatch( 'core/block-editor' ).selectBlock( timelineBlock.clientId );

			// Save initial clean draft so AI-generated blocks persist immediately.
			if ( usedAiData ) {
				setTimeout( function () {
					const editorDispatch = dispatch( 'core/editor' );
					if ( editorDispatch && typeof editorDispatch.savePost === 'function' ) {
						editorDispatch.savePost();
					}
				}, 600 );
			}

			return true;
		}

		// The script loads in the footer, so the editor may already be initialized
		// and idle by the time this runs — try immediately first.
		if ( tryInsert() ) {
			return;
		}

		// Otherwise poll until the editor is ready and the block type is registered.
		const timer = setInterval( function () {
			if ( tryInsert() || attempts >= MAX_ATTEMPTS ) {
				clearInterval( timer );
			}
		}, 200 );
	} );
} )( window.wp );
