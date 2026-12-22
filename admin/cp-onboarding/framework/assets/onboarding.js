( function () {
	'use strict';

	// The localized data object name is per-plugin (e.g. ctlOnboardingData),
	// announced on the page root so one shared script serves every plugin.
	var root = document.querySelector( '.cpo-onboarding-page' );
	if ( ! root ) {
		return;
	}
	var globalName = root.getAttribute( 'data-js-global' );
	var data = globalName ? window[ globalName ] : null;
	if ( typeof data !== 'object' || data === null ) {
		return;
	}

	/**
	 * Fire-and-forget telemetry. Uses sendBeacon so events survive the
	 * redirect that follows a Create click.
	 *
	 * @param {string} event  Event name.
	 * @param {string} bucket Optional bucket.
	 */
	function track( event, bucket ) {
		if ( ! data.track || ! data.track.action ) {
			return;
		}
		var params = new URLSearchParams();
		params.set( 'action', data.track.action );
		params.set( 'nonce', data.track.nonce );
		params.set( 'event', event );
		if ( bucket ) {
			params.set( 'bucket', bucket );
		}

		try {
			if ( typeof navigator !== 'undefined' && typeof navigator.sendBeacon === 'function' ) {
				navigator.sendBeacon(
					data.ajaxUrl,
					new Blob( [ params.toString() ], { type: 'application/x-www-form-urlencoded' } )
				);
				return;
			}
		} catch ( e ) {}

		try {
			fetch( data.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				keepalive: true,
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: params.toString(),
			} ).catch( function () {} );
		} catch ( e ) {}
	}

	var cards = root.querySelectorAll( '.cpo-method-card' );
	var panels = root.querySelectorAll( '.cpo-panel' );
	var footers = root.querySelectorAll( '.cpo-footer[data-footer-for]' );
	var addonBlocks = root.querySelectorAll( '.cpo-addon-section[data-addon-for]' );
	var ctaButtons = root.querySelectorAll( '.cpo-create' );
	var videoBoxes = root.querySelectorAll( '.cpo-video-box' );

	// --- Inline notice helper (replaces window.alert) ---
	function showNotice( scope, message ) {
		if ( ! scope ) {
			return;
		}
		var notice = scope.querySelector( '.cpo-inline-notice' );
		if ( ! notice ) {
			return;
		}
		notice.textContent = message;
		notice.hidden = false;
	}

	function clearNotice( scope ) {
		if ( ! scope ) {
			return;
		}
		var notice = scope.querySelector( '.cpo-inline-notice' );
		if ( notice ) {
			notice.hidden = true;
			notice.textContent = '';
		}
	}

	// --- Inline video playback ---
	videoBoxes.forEach( function ( box ) {
		var played = false;
		box.addEventListener( 'click', function () {
			if ( played ) {
				return;
			}
			played = true;
			track( 'video_played', box.getAttribute( 'data-type' ) || '' );

			var videoId = box.getAttribute( 'data-video-id' );
			if ( ! videoId ) {
				return;
			}
			var start = parseInt( box.getAttribute( 'data-start' ) || '0', 10 );
			var params = new URLSearchParams( {
				autoplay: '1', rel: '0', modestbranding: '1', playsinline: '1',
			} );
			if ( start > 0 ) {
				params.set( 'start', String( start ) );
			}

			var iframe = document.createElement( 'iframe' );
			iframe.src = 'https://www.youtube.com/embed/' + encodeURIComponent( videoId ) + '?' + params.toString();
			iframe.title = box.getAttribute( 'aria-label' ) || 'YouTube video';
			iframe.setAttribute( 'allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share' );
			iframe.setAttribute( 'allowfullscreen', '' );
			iframe.setAttribute( 'frameborder', '0' );
			iframe.style.position = 'absolute';
			iframe.style.inset = '0';
			iframe.style.width = '100%';
			iframe.style.height = '100%';
			iframe.style.border = '0';

			box.innerHTML = '';
			box.appendChild( iframe );
			box.classList.add( 'is-playing' );
		} );
	} );

	// --- Method card switching ---
	function setActivePanel( panelKey ) {
		panels.forEach( function ( p ) {
			p.classList.toggle( 'active', p.id === 'cpo-panel-' + panelKey );
		} );
		// Footer follows the active editor selection. If no footer matches the picked
		// method (e.g. only a global footer exists), leave the current footer in place.
		if ( footers.length ) {
			var hasMatch = false;
			footers.forEach( function ( f ) {
				if ( f.getAttribute( 'data-footer-for' ) === panelKey ) {
					hasMatch = true;
				}
			} );
			if ( hasMatch ) {
				footers.forEach( function ( f ) {
					f.classList.toggle( 'active', f.getAttribute( 'data-footer-for' ) === panelKey );
				} );
			}
		}
		// Always sync addon sections to the active method tab.
		if ( addonBlocks.length ) {
			addonBlocks.forEach( function ( block ) {
				block.classList.toggle( 'active', block.getAttribute( 'data-addon-for' ) === panelKey );
			} );
		}
		// Recalculate layout on newly visible prompt textareas.
		resizeVisiblePromptTextareas();
	}

	function resizePromptTextarea( el ) {
		// Textarea uses fixed scrollable CSS height so long full prompts stay compact.
		if ( el && el.style.height ) {
			el.style.height = '';
		}
	}

	function resizeVisiblePromptTextareas() {
		root.querySelectorAll( '.ctl-ai-prompt-textarea' ).forEach( resizePromptTextarea );
	}

	cards.forEach( function ( card ) {
		card.addEventListener( 'click', function () {
			if ( this.classList.contains( 'active' ) ) {
				return;
			}
			cards.forEach( function ( c ) {
				c.classList.remove( 'active' );
				c.setAttribute( 'aria-checked', 'false' );
			} );
			this.classList.add( 'active' );
			this.setAttribute( 'aria-checked', 'true' );

			var pickedType = this.getAttribute( 'data-type' );
			if ( pickedType ) {
				track( 'method_picked', pickedType );
			}
			var panelKey = this.getAttribute( 'data-panel' );
			if ( panelKey ) {
				setActivePanel( panelKey );
			}
		} );
		card.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' || e.key === ' ' ) {
				e.preventDefault();
				this.click();
			}
		} );
	} );

	var initialCard = root.querySelector( '.cpo-method-card.active' );
	if ( initialCard ) {
		setActivePanel( initialCard.getAttribute( 'data-panel' ) );
	}

	// --- Create / prepare ---
	function prepareMethod( btn ) {
		if ( btn.classList.contains( 'is-loading' ) ) {
			return;
		}
		var methodType = btn.getAttribute( 'data-method-type' );
		if ( ! methodType ) {
			return;
		}

		var scope = btn.closest( '.cpo-panel' );
		clearNotice( scope );
		track( 'cta_clicked', methodType );

		var didNavigate = false;
		var handled = false;
		var labelEl = btn.querySelector( '.cpo-btn-label' );
		var defaultLabel = labelEl ? labelEl.textContent : '';
		var isAiGenerateBtn = btn.classList.contains( 'ctl-ai-generate-btn' );
		var progressContainer = null;
		var progressInterval = null;
		var progressBarFill = null;
		var progressPctEl = null;
		var progressStatusEl = null;

		if ( isAiGenerateBtn ) {
			var actionsRight = btn.closest( '.ctl-ai-actions-right' );
			if ( actionsRight ) {
				progressContainer = actionsRight.querySelector( '.ctl-ai-progress-container' );
			}
			if ( progressContainer ) {
				progressStatusEl = progressContainer.querySelector( '.ctl-ai-progress-status' );
				progressPctEl = progressContainer.querySelector( '.ctl-ai-progress-percentage' );
				progressBarFill = progressContainer.querySelector( '.ctl-ai-progress-bar-fill' );

				btn.style.display = 'none';
				progressContainer.style.display = 'flex';
				progressContainer.setAttribute( 'aria-valuenow', '12' );
				if ( progressBarFill ) {
					progressBarFill.style.width = '12%';
				}
				if ( progressPctEl ) {
					progressPctEl.textContent = '12%';
				}
				if ( progressStatusEl ) {
					progressStatusEl.textContent = 'Connecting to AI service...';
				}

				var currentProgress = 12;
				progressInterval = setInterval( function () {
					if ( currentProgress < 90 ) {
						var increment = currentProgress < 35 ? 6 : ( currentProgress < 65 ? 3 : 1 );
						currentProgress = Math.min( currentProgress + increment, 92 );
						if ( progressBarFill ) {
							progressBarFill.style.width = currentProgress + '%';
						}
						if ( progressPctEl ) {
							progressPctEl.textContent = currentProgress + '%';
						}
						progressContainer.setAttribute( 'aria-valuenow', String( currentProgress ) );

						if ( progressStatusEl ) {
							if ( currentProgress < 30 ) {
								progressStatusEl.textContent = 'Connecting to AI service...';
							} else if ( currentProgress < 60 ) {
								progressStatusEl.textContent = 'Analyzing content & extracting milestones...';
							} else if ( currentProgress < 85 ) {
								progressStatusEl.textContent = 'Generating timeline stories...';
							} else {
								progressStatusEl.textContent = 'Finalizing timeline data...';
							}
						}
					}
				}, 350 );
			}
		}

		function stopProgress( revertToButton ) {
			if ( progressInterval ) {
				clearInterval( progressInterval );
				progressInterval = null;
			}
			if ( revertToButton && isAiGenerateBtn && progressContainer ) {
				progressContainer.style.display = 'none';
				btn.style.display = '';
				if ( progressBarFill ) {
					progressBarFill.style.width = '0%';
				}
				if ( progressPctEl ) {
					progressPctEl.textContent = '0%';
				}
				progressContainer.setAttribute( 'aria-valuenow', '0' );
			}
		}

		var isSampleBtn = btn.classList.contains( 'ctl-ai-sample-btn' );

		btn.classList.add( 'is-loading' );
		btn.setAttribute( 'aria-busy', 'true' );
		btn.disabled = true;
		if ( labelEl ) {
			if ( isSampleBtn ) {
				labelEl.textContent = ( data.labels && data.labels.sampleLoading ) || 'Creating Timeline…';
			} else if ( data.labels && data.labels.loading ) {
				labelEl.textContent = data.labels.loading;
			}
		}

		var body = new URLSearchParams();
		body.set( 'action', data.action );
		body.set( 'nonce', data.nonce );
		body.set( 'method_type', methodType );

		// Read AI Story mode, custom prompt, and story count if available.
		if ( isSampleBtn ) {
			body.set( 'skip_ai', '1' );
			body.set( 'ai_mode', 'none' );
		} else {
			var promptBox = scope ? scope.querySelector( '.ctl-ai-prompt-box' ) : null;
			if ( ! promptBox ) {
				promptBox = root.querySelector( '.cpo-panel.active .ctl-ai-prompt-box' ) || root.querySelector( '.ctl-ai-prompt-box' );
			}
			if ( promptBox ) {
				var promptText = promptBox.querySelector( '.ctl-ai-prompt-textarea' );
				var promptVal = promptText ? promptText.value.trim() : '';
				var activePageUrlField = promptBox.querySelector( '.ctl-ai-page-url-field' );
				var isPageUrlOpen = activePageUrlField && activePageUrlField.style.display !== 'none';
				var pageUrlInput = promptBox.querySelector( '.ctl-ai-page-url-input' );
				var pageUrlVal = ( isPageUrlOpen && pageUrlInput ) ? pageUrlInput.value.trim() : '';
				var extractedUrls = [];
				var bracketMatch = promptVal.match( /(?:webpage\s+URL|Source\s+URL:?)\s*\[([^\]]+)\]/i );
				if ( bracketMatch && bracketMatch[1] ) {
					bracketMatch[1].split( ',' ).forEach( function ( u ) {
						var cleaned = u.trim();
						if ( cleaned && extractedUrls.indexOf( cleaned ) === -1 ) {
							extractedUrls.push( cleaned );
						}
					} );
				}
				if ( pageUrlVal && extractedUrls.indexOf( pageUrlVal ) === -1 ) {
					extractedUrls.push( pageUrlVal );
				}

				var activeChip = promptBox.querySelector( '.ctl-ai-chip.active' );
				var activeMode = 'website';
				var activePreset = 'custom';

				if ( extractedUrls.length > 0 ) {
					activeMode = 'custom';
					activePreset = 'from_webpage_url';
				} else if ( activeChip ) {
					activeMode = activeChip.getAttribute( 'data-mode' ) || 'custom';
					activePreset = activeChip.getAttribute( 'data-preset' ) || ( activeChip.textContent || '' ).toLowerCase().trim().replace( /[^a-z0-9]+/g, '_' ).replace( /^_+|_+$/g, '' ) || 'custom';
					// If From Website chip is selected, but user completely replaced the prompt with a custom standalone topic:
					if ( 'website' === activeMode && promptVal && ! /\b(website|web\s*site|site|our\s+company|our\s+business|about\s+us|founding|milestones\s+telling\s+our)\b/i.test( promptVal ) ) {
						activeMode = 'custom';
					}
				} else {
					// No chip active (user typed their own custom prompt)
					activeMode = ( promptVal && /\b(website|web\s*site|site|our\s+company|our\s+business|about\s+us)\b/i.test( promptVal ) ) ? 'website' : 'custom';
					activePreset = 'custom';
				}

				var countInput = promptBox.querySelector( '.ctl-ai-count-input, .ctl-ai-count-select' ) || root.querySelector( '.ctl-ai-count-input, .ctl-ai-count-select' );
				var countVal = countInput ? parseInt( countInput.value, 10 ) : 4;
				if ( isNaN( countVal ) || countVal < 1 ) {
					countVal = 4;
				} else if ( countVal > 25 ) {
					countVal = 25;
				}

				var providerSelect = promptBox.querySelector( '.ctl-ai-provider-select' ) || root.querySelector( '.ctl-ai-provider-select' );
				var providerVal = providerSelect ? providerSelect.value : 'google';
				var modelSelect = promptBox.querySelector( '.ctl-ai-model-select' ) || root.querySelector( '.ctl-ai-model-select' );
				var modelVal = modelSelect ? modelSelect.value : 'auto';

				body.set( 'ai_mode', activeMode );
				body.set( 'ai_preset', activePreset );
				body.set( 'ai_count', countVal );
				body.set( 'ai_provider', providerVal );
				body.set( 'ai_model', modelVal );
				if ( promptVal ) {
					body.set( 'ai_prompt', promptVal );
				}
				if ( extractedUrls.length > 0 ) {
					body.set( 'ai_page_url', extractedUrls[0] );
					extractedUrls.forEach( function ( u ) {
						body.append( 'ai_page_urls[]', u );
					} );
				}

				var targetRadio = promptBox.querySelector( '.ctl-ai-target-radio:checked' );
				if ( targetRadio && targetRadio.value === 'update' ) {
					var targetPageId = targetRadio.getAttribute( 'data-page-id' );
					if ( targetPageId ) {
						body.set( 'ai_update_page_id', targetPageId );
					}
				}
			}
		}

		fetch( data.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString(),
		} )
			.then( function ( res ) {
				return res.json();
			} )
			.then( function ( json ) {
				var url = json && json.success && json.data && json.data.redirectUrl
					? json.data.redirectUrl
					: '';
				if ( url ) {
					didNavigate = true;
					if ( progressInterval ) {
						clearInterval( progressInterval );
						progressInterval = null;
					}
					if ( progressBarFill ) {
						progressBarFill.style.width = '100%';
					}
					if ( progressPctEl ) {
						progressPctEl.textContent = '100%';
					}
					if ( progressStatusEl ) {
						progressStatusEl.textContent = 'Timeline generated! Opening editor...';
					}
					if ( progressContainer ) {
						progressContainer.setAttribute( 'aria-valuenow', '100' );
					}
					if ( labelEl && data.labels && data.labels.redirecting ) {
						labelEl.textContent = data.labels.redirecting;
					}
					setTimeout( function () {
						window.location.assign( url );
					}, 350 );
					return;
				}
				stopProgress( true );
				track( 'cta_failed', methodType );
				var serverMessage = json && json.data && json.data.message ? json.data.message : '';
				if ( serverMessage ) {
					showNotice( scope, serverMessage );
					btn.classList.remove( 'is-loading' );
					btn.removeAttribute( 'aria-busy' );
					btn.disabled = false;
					if ( labelEl ) {
						labelEl.textContent = defaultLabel;
					}
					handled = true;
					return;
				}
				var fallback = data.redirects && data.redirects[ methodType ];
				if ( fallback ) {
					didNavigate = true;
					window.location.assign( fallback );
				}
			} )
			.catch( function () {
				stopProgress( true );
				track( 'cta_failed', methodType );
				btn.classList.remove( 'is-loading' );
				btn.removeAttribute( 'aria-busy' );
				btn.disabled = false;
				if ( labelEl ) {
					labelEl.textContent = defaultLabel;
				}
			} )
			.finally( function () {
				if ( didNavigate ) {
					return;
				}
				stopProgress( true );
				btn.classList.remove( 'is-loading' );
				btn.removeAttribute( 'aria-busy' );
				btn.disabled = false;
				if ( labelEl ) {
					labelEl.textContent = defaultLabel;
				}
				if ( ! handled ) {
					showNotice( scope, ( data.labels && data.labels.error ) || 'Something went wrong. Please try again.' );
				}
			} );
	}

	ctaButtons.forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			prepareMethod( btn );
		} );
	} );

	// --- Addon install / activate ---
	// Cool Timeline Pro pollutes/breaks AJAX JSON on activate (plugin boot),
	// even though activation succeeds. Reload only for that slug so the Pro
	// dashboard appears. Other addons keep Activated + Check Setup Guide.
	function isCoolTimelinePro( slug ) {
		return slug === 'cool-timeline-pro';
	}

	function finishActivate( btn, labelEl, slug ) {
		if ( isCoolTimelinePro( slug ) ) {
			window.location.reload();
			return;
		}
		markActivated( btn, labelEl );
	}

	function installPlugin( btn ) {
		if ( btn.disabled || btn.classList.contains( 'is-loading' ) ) {
			return;
		}
		var slug = btn.getAttribute( 'data-slug' );
		var nonce = btn.getAttribute( 'data-nonce' );
		var install = data.install;
		if ( ! slug || ! nonce || ! install || ! install.action ) {
			return;
		}

		track( 'addon_install_clicked', slug );

		var state = btn.getAttribute( 'data-state' );
		var labelEl = btn.querySelector( '.cpo-install-label' );
		var originalLabel = labelEl ? labelEl.textContent : '';
		var isActivate = state === 'activate';
		var reloadCtlPro = isActivate && isCoolTimelinePro( slug );

		btn.classList.add( 'is-loading' );
		btn.disabled = true;
		if ( labelEl ) {
			labelEl.textContent = isActivate ? install.labels.activating : install.labels.installing;
		}

		var body = new URLSearchParams();
		body.set( 'action', install.action );
		body.set( 'wp_nonce', nonce );
		body.set( 'slug', slug );

		fetch( data.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString(),
		} )
			.then( function ( res ) {
				return res.text();
			} )
			.then( function ( text ) {
				// CTL Pro activate: response is often unreadable / falsely "failed"
				// while the plugin did activate — always reload to show Pro UI.
				if ( reloadCtlPro ) {
					window.location.reload();
					return;
				}

				var trimmed = ( text || '' ).trim();
				var looksLikeHtml = trimmed.indexOf( '<!' ) === 0
					|| trimmed.indexOf( '<html' ) !== -1
					|| trimmed.indexOf( '<!DOCTYPE' ) !== -1;

				if ( looksLikeHtml && trimmed.length > 2000 ) {
					finishActivate( btn, labelEl, slug );
					return;
				}

				var response = null;
				var idx = text.indexOf( '{' );
				if ( idx !== -1 ) {
					try {
						response = JSON.parse( text.substring( idx ) );
					} catch ( e ) {}
				}
				if ( response && response.success ) {
					finishActivate( btn, labelEl, slug );
					return;
				}
				var errMsg = response && response.data
					? ( response.data.errorMessage || response.data.message || '' )
					: '';
				resetButton( btn, labelEl, originalLabel, errMsg || install.labels.error );
			} )
			.catch( function () {
				if ( reloadCtlPro ) {
					window.location.reload();
					return;
				}
				resetButton( btn, labelEl, originalLabel, install.labels.error );
			} );
	}

	function markActivated( btn, labelEl ) {
		btn.classList.remove( 'is-loading' );
		btn.classList.add( 'is-activated' );
		btn.setAttribute( 'data-state', 'activated' );
		btn.disabled = true;
		if ( labelEl && data.install && data.install.labels ) {
			labelEl.textContent = data.install.labels.activated;
		}
		appendSetupGuideLink( btn );
	}

	function appendSetupGuideLink( btn ) {
		var setupUrl = btn.getAttribute( 'data-setup-url' );
		if ( ! setupUrl ) {
			return;
		}
		var container = btn.parentNode;
		if ( ! container || container.querySelector( '.cpo-setup-guide' ) ) {
			return;
		}
		var link = document.createElement( 'a' );
		link.className = 'cpo-button cpo-button-secondary cpo-setup-guide';
		link.href = setupUrl;
		link.textContent = ( data.install.labels && data.install.labels.setupGuide ) || 'Check Setup Guide';
		btn.insertAdjacentElement( 'afterend', link );
	}

	function resetButton( btn, labelEl, originalLabel, errorMessage ) {
		btn.classList.remove( 'is-loading' );
		btn.disabled = false;
		if ( labelEl ) {
			labelEl.textContent = originalLabel;
		}
		if ( errorMessage ) {
			var scope = btn.closest( '.cpo-addon-card' );
			showNotice( scope, errorMessage );
		}
	}

	root.querySelectorAll( '.cpo-install-plugin' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			installPlugin( btn );
		} );
	} );

	// --- AI Prompt Mode & Suggestions Wiring ---
	root.querySelectorAll( '.ctl-ai-prompt-box' ).forEach( function ( box ) {
		var textarea = box.querySelector( '.ctl-ai-prompt-textarea' );
		var chips = box.querySelectorAll( '.ctl-ai-chip' );
		var countInput = box.querySelector( '.ctl-ai-count-input, .ctl-ai-count-select' );
		var providerSelect = box.querySelector( '.ctl-ai-provider-select' );
		var pageUrlField = box.querySelector( '.ctl-ai-page-url-field' );
		var pageUrlInput = box.querySelector( '.ctl-ai-page-url-input' );
		var pageUrlInsertBtn = box.querySelector( '.ctl-ai-page-url-insert' );
		var pageUrlClearBtn = box.querySelector( '.ctl-ai-page-url-clear' );
		var pageUrlChip = box.querySelector( '.ctl-ai-chip-page-url' );
		var clearPromptBtn = box.querySelector( '.ctl-ai-prompt-clear' );
		var resetPromptBtn = box.querySelector( '.ctl-ai-prompt-reset' );
		var websiteExamplesBar = box.querySelector( '.ctl-ai-website-examples' );
		var currentMode = 'website';

		function syncWebsiteExamplesVisibility( show ) {
			if ( websiteExamplesBar ) {
				websiteExamplesBar.style.display = show ? 'flex' : 'none';
			}
		}

		function autoResize() {
			resizePromptTextarea( textarea );
		}

		function getWebsitePromptTemplate( count ) {
			var num = count || ( countInput ? countInput.value : '4' ) || '4';
			var defaultWebsiteChip = box.querySelector( '.ctl-ai-chip[data-mode="website"]' );
			var chipTpl = defaultWebsiteChip ? defaultWebsiteChip.getAttribute( 'data-prompt' ) : '';
			if ( chipTpl ) {
				return chipTpl.replace( '%d', num );
			}
			return 'Goal: Analyze this website content (About Us, Our Story, Mission, and Homepage) and generate exactly ' + num + ' key chronological milestones telling the brand journey from founding to today.';
		}

		function getWebpageUrlPromptTemplate( count ) {
			var num = count || ( countInput ? countInput.value : '4' ) || '4';
			var urlTpl = pageUrlChip ? pageUrlChip.getAttribute( 'data-prompt' ) : '';
			if ( urlTpl ) {
				return urlTpl.replace( '%d', num );
			}
			return 'Goal: Analyze the specific webpage URL provided above and generate exactly ' + num + ' key chronological milestones capturing its main timeline and progression.';
		}

		function insertUrlIntoPrompt( rawUrl ) {
			var cleanUrl = String( rawUrl || '' ).replace( /[\[\]]/g, '' ).trim();
			if ( ! cleanUrl || ! textarea ) {
				return false;
			}
			var val = textarea.value;
			var targetPattern = /(the\s+specific\s+webpage\s+URL|webpage\s+URL|Source\s+URL:?)(?:\s+provided\s+(?:above|below))?(?:\s*\[([^\]]*)\])?/i;

			if ( targetPattern.test( val ) ) {
				textarea.value = val.replace(
					targetPattern,
					function ( match, prefix, existingList ) {
						var items = [];
						if ( existingList ) {
							existingList.split( ',' ).forEach( function ( item ) {
								var trimmedItem = item.trim();
								if ( trimmedItem && items.indexOf( trimmedItem ) === -1 ) {
									items.push( trimmedItem );
								}
							} );
						}
						if ( items.indexOf( cleanUrl ) === -1 ) {
							items.push( cleanUrl );
						}
						return prefix + ' [' + items.join( ', ' ) + ']';
					}
				);
			} else if ( val.trim() === '' ) {
				textarea.value = 'Source URL: [' + cleanUrl + ']';
			} else {
				textarea.value = 'Source URL: [' + cleanUrl + ']\n\n' + val;
			}

			if ( pageUrlInput ) {
				pageUrlInput.value = '';
				pageUrlInput.focus();
			}
			return true;
		}

		function updatePromptCountInTextarea( newCount ) {
			if ( ! textarea || ! textarea.value ) {
				return;
			}
			if ( /\b(?:generate|create|with|of)\s+(?:exactly\s+)?\d+\s+key\s+(?:chronological\s+)?milestones/i.test( textarea.value ) ) {
				textarea.value = textarea.value.replace(
					/(\b(?:generate|create|with|of)\s+(?:exactly\s+)?)\d+(\s+key\s+(?:chronological\s+)?milestones)/i,
					'$1' + newCount + '$2'
				);
			} else if ( /\b\d+\s+(?:key\s+)?(?:milestones?|stories|events?|items?)\b/i.test( textarea.value ) ) {
				textarea.value = textarea.value.replace(
					/\b\d+(\s+(?:key\s+)?(?:milestones?|stories|events?|items?)\b)/i,
					newCount + '$1'
				);
			}
		}

		chips.forEach( function ( chip ) {
			chip.addEventListener( 'click', function ( e ) {
				if ( this.getAttribute( 'data-action' ) === 'toggle-page-url' ) {
					return;
				}
				e.preventDefault();
				chips.forEach( function ( c ) {
					c.classList.remove( 'active' );
				} );
				this.classList.add( 'active' );

				if ( pageUrlField ) {
					pageUrlField.style.display = 'none';
				}
				if ( pageUrlInput ) {
					pageUrlInput.value = '';
				}
				if ( pageUrlChip ) {
					pageUrlChip.classList.remove( 'active' );
				}

				var template = this.getAttribute( 'data-prompt' );
				var count = countInput ? countInput.value : '4';
				currentMode = this.getAttribute( 'data-mode' ) || 'custom';
				syncWebsiteExamplesVisibility( 'website' === currentMode );

				if ( textarea && template ) {
					textarea.value = template.replace( '%d', count );
					autoResize();
					textarea.focus();
				}
			} );
		} );

		function resetToWebsiteDefault( shouldFocusTextarea ) {
			if ( pageUrlField ) {
				pageUrlField.style.display = 'none';
			}
			if ( pageUrlInput ) {
				pageUrlInput.value = '';
			}
			chips.forEach( function ( c ) {
				c.classList.remove( 'active' );
			} );
			var defaultWebsiteChip = box.querySelector( '.ctl-ai-chip[data-mode="website"]' );
			if ( defaultWebsiteChip ) {
				defaultWebsiteChip.classList.add( 'active' );
			}
			currentMode = 'website';
			syncWebsiteExamplesVisibility( true );
			var targetRadios = box.querySelectorAll( '.ctl-ai-target-radio' );
		var targetWarning = box.querySelector( '.ctl-ai-target-warning' );
		if ( targetRadios.length && targetWarning ) {
			targetRadios.forEach( function ( radio ) {
				radio.addEventListener( 'change', function () {
					targetWarning.hidden = ! ( this.checked && this.value === 'update' );
				} );
			} );
		}

		var savedMode = box.getAttribute( 'data-saved-mode' );
		var savedPreset = box.getAttribute( 'data-saved-preset' );
		if ( savedMode || savedPreset ) {
			currentMode = savedMode || 'custom';
			syncWebsiteExamplesVisibility( 'website' === currentMode );
			chips.forEach( function ( c ) {
				c.classList.remove( 'active' );
			} );
			if ( savedPreset && 'custom' !== savedPreset ) {
				var savedChip = box.querySelector( '.ctl-ai-chip[data-preset="' + savedPreset + '"]' );
				if ( savedChip ) {
					savedChip.classList.add( 'active' );
				}
			}
		}

		if ( textarea ) {
				textarea.value = getWebsitePromptTemplate();
				autoResize();
				if ( shouldFocusTextarea ) {
					textarea.focus();
				}
			}
		}

		// Handle From Webpage URL preset chip toggle
		if ( pageUrlChip && pageUrlField ) {
			pageUrlChip.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var isHidden = ( 'none' === pageUrlField.style.display || ! pageUrlField.style.display );
				var wasActive = pageUrlChip.classList.contains( 'active' );
				if ( isHidden ) {
					chips.forEach( function ( c ) {
						c.classList.remove( 'active' );
					} );
					pageUrlField.style.display = 'block';
					pageUrlChip.classList.add( 'active' );
					currentMode = 'custom';
					syncWebsiteExamplesVisibility( false );
					if ( pageUrlInput ) {
						pageUrlInput.focus();
					}
					if ( textarea && ( ! wasActive || ! textarea.value.trim() ) ) {
						textarea.value = getWebpageUrlPromptTemplate();
						if ( pageUrlInput && pageUrlInput.value.trim() ) {
							insertUrlIntoPrompt( pageUrlInput.value );
						}
						autoResize();
					}
				} else {
					resetToWebsiteDefault( false );
				}
			} );
		}

		if ( pageUrlInsertBtn && pageUrlInput ) {
			pageUrlInsertBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				if ( ! insertUrlIntoPrompt( pageUrlInput.value ) ) {
					pageUrlInput.focus();
				}
			} );
		}

		if ( pageUrlInput ) {
			pageUrlInput.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' ) {
					e.preventDefault();
					insertUrlIntoPrompt( this.value );
				}
			} );
		}

		// Hide the URL bar while keeping the From Webpage URL preset active and any inserted URLs in the prompt.
		if ( pageUrlClearBtn && pageUrlField ) {
			pageUrlClearBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				if ( pageUrlInput ) {
					pageUrlInput.value = '';
				}
				pageUrlField.style.display = 'none';
			} );
		}

		// Handle Clear prompt action
		if ( clearPromptBtn && textarea ) {
			clearPromptBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				track( 'ai_prompt_action', 'clear' );
				textarea.value = '';
				currentMode = 'custom';
				syncWebsiteExamplesVisibility( false );
				chips.forEach( function ( c ) {
					if ( c.getAttribute( 'data-action' ) !== 'toggle-page-url' ) {
						c.classList.remove( 'active' );
					}
				} );
				autoResize();
				textarea.focus();
			} );
		}

		// Handle Reset Default prompt action
		if ( resetPromptBtn && textarea ) {
			resetPromptBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				track( 'ai_prompt_action', 'reset' );
				resetToWebsiteDefault( true );
			} );
		}

		function syncModelsForProvider( providerVal ) {
			var modelSelects = root.querySelectorAll( '.ctl-ai-model-select' );
			modelSelects.forEach( function ( sel ) {
				var rawData = sel.getAttribute( 'data-models' );
				var modelsMap = {};
				if ( rawData ) {
					try {
						modelsMap = JSON.parse( rawData );
					} catch ( e ) {
						modelsMap = {};
					}
				}

				var activeOpt = providerSelect ? providerSelect.querySelector( 'option[value="' + providerVal + '"]' ) : null;
				var isProviderDisabled = activeOpt && activeOpt.disabled;

				sel.innerHTML = '';

				if ( isProviderDisabled ) {
					var disOpt = document.createElement( 'option' );
					disOpt.value = 'auto';
					disOpt.textContent = 'Provider Not Connected';
					disOpt.disabled = true;
					disOpt.selected = true;
					sel.appendChild( disOpt );
					sel.disabled = true;
					return;
				}

				sel.disabled = false;
				var models = modelsMap[ providerVal ] || modelsMap['google'] || {};
				var isFirst = true;
				for ( var mKey in models ) {
					if ( Object.prototype.hasOwnProperty.call( models, mKey ) ) {
						var opt = document.createElement( 'option' );
						opt.value = mKey;
						opt.textContent = models[ mKey ];
						if ( isFirst ) {
							opt.selected = true;
							isFirst = false;
						}
						sel.appendChild( opt );
					}
				}
			} );
		}

		if ( providerSelect ) {
			syncModelsForProvider( providerSelect.value );

			var savedProvider = box.getAttribute( 'data-saved-provider' );
			var savedModel = box.getAttribute( 'data-saved-model' );
			if ( savedProvider && providerSelect.querySelector( 'option[value="' + savedProvider + '"]:not(:disabled)' ) ) {
				providerSelect.value = savedProvider;
				syncModelsForProvider( savedProvider );
			}
			var modelSelectInit = box.querySelector( '.ctl-ai-model-select' );
			if ( savedModel && modelSelectInit && modelSelectInit.querySelector( 'option[value="' + savedModel + '"]' ) ) {
				modelSelectInit.value = savedModel;
			}

			providerSelect.addEventListener( 'change', function () {
				var val = this.value;
				root.querySelectorAll( '.ctl-ai-provider-select' ).forEach( function ( el ) {
					if ( el !== providerSelect ) {
						el.value = val;
					}
				} );
				syncModelsForProvider( val );
			} );
		}

		root.querySelectorAll( '.ctl-ai-model-select' ).forEach( function ( sel ) {
			sel.addEventListener( 'change', function () {
				var val = this.value;
				root.querySelectorAll( '.ctl-ai-model-select' ).forEach( function ( el ) {
					if ( el !== sel ) {
						el.value = val;
					}
				} );
			} );
		} );

		if ( countInput ) {
			countInput.addEventListener( 'input', function () {
				var val = this.value;
				var parsed = parseInt( val, 10 );
				if ( ! isNaN( parsed ) && parsed > 25 ) {
					this.value = '25';
					val = '25';
					parsed = 25;
				}
				root.querySelectorAll( '.ctl-ai-count-input, .ctl-ai-count-select' ).forEach( function ( el ) {
					if ( el !== countInput ) {
						el.value = val;
					}
				} );
				if ( ! isNaN( parsed ) && parsed >= 1 && parsed <= 25 ) {
					updatePromptCountInTextarea( parsed );
				}
			} );
			countInput.addEventListener( 'change', function () {
				var parsed = parseInt( this.value, 10 );
				if ( isNaN( parsed ) || parsed < 1 ) {
					parsed = 4;
				} else if ( parsed > 25 ) {
					parsed = 25;
				}
				this.value = String( parsed );
				root.querySelectorAll( '.ctl-ai-count-input, .ctl-ai-count-select' ).forEach( function ( el ) {
					el.value = String( parsed );
				} );
				updatePromptCountInTextarea( parsed );
			} );
		}

		var targetRadios = box.querySelectorAll( '.ctl-ai-target-radio' );
		var targetWarning = box.querySelector( '.ctl-ai-target-warning' );
		if ( targetRadios.length && targetWarning ) {
			targetRadios.forEach( function ( radio ) {
				radio.addEventListener( 'change', function () {
					targetWarning.hidden = ! ( this.checked && this.value === 'update' );
				} );
			} );
		}

		var savedMode = box.getAttribute( 'data-saved-mode' );
		var savedPreset = box.getAttribute( 'data-saved-preset' );
		if ( savedMode || savedPreset ) {
			currentMode = savedMode || 'custom';
			syncWebsiteExamplesVisibility( 'website' === currentMode );
			chips.forEach( function ( c ) {
				c.classList.remove( 'active' );
			} );
			if ( savedPreset && 'custom' !== savedPreset ) {
				var savedChip = box.querySelector( '.ctl-ai-chip[data-preset="' + savedPreset + '"]' );
				if ( savedChip ) {
					savedChip.classList.add( 'active' );
				}
			}
		}

		if ( textarea ) {
			autoResize();
			textarea.addEventListener( 'input', function () {
				autoResize();
				var val = this.value.trim();

				// If user manually changed the prompt so it no longer matches any preset chip, unhighlight chips
				var count = countInput ? countInput.value : '4';
				var normalizedVal = val.replace( /\s+/g, ' ' );
				var matchedChip = null;
				chips.forEach( function ( c ) {
					var tmpl = c.getAttribute( 'data-prompt' );
					if ( tmpl && tmpl.replace( '%d', count ).replace( /\s+/g, ' ' ) === normalizedVal ) {
						matchedChip = c;
					}
				} );
				chips.forEach( function ( c ) {
					if ( c.getAttribute( 'data-action' ) !== 'toggle-page-url' ) {
						if ( matchedChip && c === matchedChip ) {
							c.classList.add( 'active' );
						} else if ( ! matchedChip ) {
							c.classList.remove( 'active' );
						}
					}
				} );
				if ( matchedChip ) {
					syncWebsiteExamplesVisibility( matchedChip.getAttribute( 'data-mode' ) === 'website' );
				} else {
					syncWebsiteExamplesVisibility( Boolean( val && /\b(website|web\s*site|site|about\s+us)\b/i.test( val ) ) );
				}

				// Auto-sync story count input if prompt specifies a number (ignore bracketed/HTTP URL slugs).
				var countCheckVal = val.replace( /\[[^\]]*\]/g, ' ' ).replace( /https?:\/\/\S+/gi, ' ' );
				var countMatch = countCheckVal.match( /\b(\d{1,2})\s*[-]?\s*(?:key\s+)?(?:chronological\s+)?(?:stories|story|milestones|milestone|events|event|items|item|points|point|cards|card|steps|step|moments|moment)\b/i );
				if ( countMatch && countInput ) {
					var parsedNum = parseInt( countMatch[1], 10 );
					if ( parsedNum >= 1 && parsedNum <= 25 ) {
						countInput.value = String( parsedNum );
						root.querySelectorAll( '.ctl-ai-count-input, .ctl-ai-count-select' ).forEach( function ( el ) {
							el.value = String( parsedNum );
						} );
					}
				}
			} );
		}
	} );

	window.addEventListener( 'resize', resizeVisiblePromptTextareas );

	// Restore generate button state when navigating back via browser history/bfcache
	window.addEventListener( 'pageshow', function ( event ) {
		if ( event.persisted ) {
			root.querySelectorAll( '.ctl-ai-generate-btn' ).forEach( function ( btn ) {
				btn.classList.remove( 'is-loading' );
				btn.removeAttribute( 'aria-busy' );
				btn.disabled = false;
				btn.style.display = '';
			} );
			root.querySelectorAll( '.ctl-ai-progress-container' ).forEach( function ( p ) {
				p.style.display = 'none';
			} );
		}
	} );
} )();
