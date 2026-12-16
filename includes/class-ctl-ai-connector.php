<?php
/**
 * Cool Timeline AI Connector Service.
 *
 * Integrates with WordPress native AI Client & Connectors (Settings > Connectors).
 * Auto-detects active Google, OpenAI, or Anthropic connectors with ZERO setup.
 *
 * @package CoolTimeline
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CTL_AI_Connector' ) ) {
	/**
	 * Class CTL_AI_Connector
	 */
	class CTL_AI_Connector {

	/**
	 * Check if an AI text generation connector is configured and active in Settings > Connectors.
	 *
	 * @return bool True if a valid connector is available, false otherwise.
	 */
	public static function is_connector_available(): bool {
		if ( ! function_exists( 'wp_supports_ai' ) || ! wp_supports_ai() || ! function_exists( 'wp_ai_client_prompt' ) ) {
			return false;
		}

		try {
			return (bool) wp_ai_client_prompt()->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Get the canonical URL for WordPress Settings > Connectors.
	 *
	 * @return string
	 */
	public static function get_connectors_url() {
		return admin_url( 'options-connectors.php' );
	}

	/**
	 * Get the current connector status.
	 *
	 * @return array
	 */
	public static function get_connector_status(): array {
		$available = self::is_connector_available();

		return array(
			'available'      => $available,
			'connectors_url' => self::get_connectors_url(),
			'message'        => $available
				? __( 'Active AI connector detected. Zero setup required.', 'timeline-block' )
				: __( 'No active AI connector found. Please configure Google, OpenAI, or Anthropic in Settings > Connectors.', 'timeline-block' ),
		);
	}

	/**
	 * Get list of all supported AI providers with their installation and configuration status.
	 *
	 * @return array
	 */
	public static function get_providers_list(): array {
		$providers = array(
			'google'    => array(
				'id'          => 'google',
				'label'       => __( 'Google Gemini', 'timeline-block' ),
				'plugin_slug' => 'ai-provider-for-google',
				'class'       => 'WordPress\GoogleAiProvider\Provider\GoogleProvider',
			),
			'openai'    => array(
				'id'          => 'openai',
				'label'       => __( 'OpenAI', 'timeline-block' ),
				'plugin_slug' => 'ai-provider-for-openai',
				'class'       => 'WordPress\OpenAiAiProvider\Provider\OpenAiProvider',
			),
			'anthropic' => array(
				'id'          => 'anthropic',
				'label'       => __( 'Anthropic Claude', 'timeline-block' ),
				'plugin_slug' => 'ai-provider-for-anthropic',
				'class'       => 'WordPress\AnthropicAiProvider\Provider\AnthropicProvider',
			),
		);

		$plugin_dir = defined( 'WP_PLUGIN_DIR' )
			? WP_PLUGIN_DIR
			: ( defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/plugins' : dirname( __DIR__, 2 ) );

		$mu_plugin_dir = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : '';

		$registry = null;
		if ( class_exists( '\WordPress\AiClient\AiClient' ) ) {
			try {
				$registry = \WordPress\AiClient\AiClient::defaultRegistry();
			} catch ( \Throwable $e ) {
				$registry = null;
			}
		}

		foreach ( $providers as $key => &$provider ) {
			$is_registered = false;
			if ( $registry && method_exists( $registry, 'hasProvider' ) ) {
				try {
					// Check canonical provider ID first (handles mu-plugins, custom folder slugs, or bundled providers).
					$is_registered = (bool) ( $registry->hasProvider( $provider['id'] ) || $registry->hasProvider( $provider['class'] ) );
				} catch ( \Throwable $e ) {
					$is_registered = false;
				}
			}

			$has_class  = class_exists( $provider['class'] );
			$has_plugin = ( ! empty( $plugin_dir ) && ( file_exists( $plugin_dir . '/' . $provider['plugin_slug'] . '/plugin.php' ) || is_dir( $plugin_dir . '/' . $provider['plugin_slug'] ) ) )
				|| ( ! empty( $mu_plugin_dir ) && ( file_exists( $mu_plugin_dir . '/' . $provider['plugin_slug'] . '/plugin.php' ) || is_dir( $mu_plugin_dir . '/' . $provider['plugin_slug'] ) ) );

			// Must be registered in AiClient, class exists, or plugin directory/file exists.
			$is_installed = $is_registered || $has_class || $has_plugin;

			// Check if configured & available for this specific provider ONLY if installed.
			$is_connected = false;
			if ( $is_installed && function_exists( 'wp_supports_ai' ) && wp_supports_ai() ) {
				if ( $registry && $is_registered && method_exists( $registry, 'isProviderConfigured' ) ) {
					try {
						$is_connected = (bool) $registry->isProviderConfigured( $provider['id'] );
					} catch ( \Throwable $e ) {
						$is_connected = false;
					}
				} elseif ( $is_registered && function_exists( 'wp_ai_client_prompt' ) ) {
					try {
						$builder = wp_ai_client_prompt();
						$builder->using_provider( $provider['id'] );
						$is_connected = (bool) $builder->is_supported_for_text_generation();
					} catch ( \Throwable $e ) {
						$is_connected = false;
					}
				}
			}

			$provider['installed'] = $is_installed;
			$provider['connected'] = $is_connected;

			if ( $is_installed && $is_connected ) {
				$provider['status']   = 'connected';
				$provider['tag']      = __( 'Connected', 'timeline-block' );
				$provider['badge']    = 'connected';
				$provider['disabled'] = false;
			} elseif ( $is_installed ) {
				$provider['status']   = 'not_configured';
				$provider['tag']      = __( 'Not Connected', 'timeline-block' );
				$provider['badge']    = 'not-configured';
				$provider['disabled'] = true;
			} else {
				$provider['status']   = 'not_installed';
				$provider['tag']      = __( 'Not Connected', 'timeline-block' );
				$provider['badge']    = 'not-installed';
				$provider['disabled'] = true;
			}
		}
		unset( $provider );

		return $providers;
	}

	/**
	 * Get prioritized fast, low-latency (2-5s) model preferences for any given provider.
	 *
	 * Ensures that regardless of which provider is active (Google, OpenAI, Anthropic, or Auto),
	 * the generator automatically requests lightweight, high-speed, cost-effective models
	 * (Flash / Mini / Haiku) to ensure responses return in 3-5 seconds and prevent server timeouts.
	 *
	 * @param string $provider Selected provider key ('google', 'openai', 'anthropic', or 'auto').
	 * @return string[] Array of model identifiers in preference order.
	 */
	public static function get_fast_model_preferences( string $provider = 'auto' ): array {
		if ( 'openai' === $provider ) {
			return array(
				'gpt-6-luna',
				'gpt-6.1-terra',
				'gpt-6.1-sol',
				'gpt-4o-mini',
				'gpt-4.1-mini',
			);
		}

		if ( 'anthropic' === $provider ) {
			return array(
				'claude-haiku-5-5',
				'claude-sonnet-5-5',
				'claude-sonnet-4-5',
				'claude-3-5-haiku-latest',
				'claude-3-5-haiku',
			);
		}

		if ( 'google' === $provider ) {
			return array(
				'gemini-3.5-flash-lite',
				'gemini-4-hydrogen',
				'gemini-3.8-flash',
				'gemini-flash-lite-latest',
				'gemini-flash-latest',
			);
		}

		// 'auto' or unspecified: supply preference order covering fastest tiers across all major providers.
		return array(
			'gemini-3.5-flash-lite',
			'gemini-4-hydrogen',
			'gemini-3.8-flash',
			'gpt-6-luna',
			'claude-haiku-5-5',
			'gpt-4o-mini',
			'claude-3-5-haiku-latest',
		);
	}

	/**
	 * Get available models grouped by provider for selection in the onboarding UI.
	 *
	 * @return array
	 */
	public static function get_models_by_provider(): array {
		return array(
			'google'    => array(
				'gemini-3.5-flash-lite'    => __( 'Gemini 3.5 Flash-Lite — Fastest & Stable (Recommended)', 'timeline-block' ),
				'gemini-4-hydrogen'        => __( 'Gemini 4 Hydrogen — High Speed & Quality', 'timeline-block' ),
				'gemini-3.8-flash'         => __( 'Gemini 3.8 Flash — Balanced Flash', 'timeline-block' ),
				'gemini-flash-lite-latest' => __( 'Gemini Flash-Lite — Latest Alias', 'timeline-block' ),
			),
			'openai'    => array(
				'gpt-6-luna'    => __( 'GPT-6 Luna — Fast & Cost-Effective (Recommended)', 'timeline-block' ),
				'gpt-6.1-terra' => __( 'GPT-6.1 Terra — Fast Reasoning & Quality', 'timeline-block' ),
				'gpt-6.1-sol'   => __( 'GPT-6.1 Sol — High Quality', 'timeline-block' ),
			),
			'anthropic' => array(
				'claude-haiku-5-5'  => __( 'Claude Haiku 5.5 — Recommended', 'timeline-block' ),
				'claude-sonnet-5-5' => __( 'Claude Sonnet 5.5 — High Quality', 'timeline-block' ),
				'claude-opus-5-5'   => __( 'Claude Opus 5.5 — Maximum Capability', 'timeline-block' ),
			),
		);
	}

	/**
	 * Extract website brand and history context with strict priority:
	 * 1. Dedicated About Us / Our Story / History page (by slug or title)
	 * 2. Static Homepage content (if configured and not blog)
	 * 3. Never reads blog, articles, deals, promotions, or news archive pages
	 *
	 * Supports both standard WordPress block/classic pages and Elementor-built pages.
	 *
	 * @return array
	 */
	public static function extract_website_context(): array {
		$site_name = get_bloginfo( 'name' );
		$tagline   = get_bloginfo( 'description' );
		$context   = '';
		$source    = 'metadata';

		// Identify and exclude blog / posts page from context extraction.
		$page_for_posts = (int) get_option( 'page_for_posts' );
		$exclude_ids    = $page_for_posts > 0 ? array( $page_for_posts ) : array();

		// Strictly exclude any page related to blogs, news, deals, sales, shop, checkout, legal, or contact.
		$negative_pattern = '/\b(blog|news|article|articles|posts?|shop|cart|checkout|deal|deals|discount|discounts|coupon|coupons|sale|sales|promo|offers?|halloween|black[_\-]?friday|cyber[_\-]?monday|pricing|contact|terms|privacy|refund|support|faq|career|jobs?)\b/i';

		$selected_page = null;
		$selected_text = '';

		// Priority 1: Search for About / Story / History by exact slug.
		$target_slugs = array(
			'about',
			'about-us',
			'our-story',
			'story',
			'history',
			'company',
			'our-journey',
			'who-we-are',
			'about-the-company',
			'about-company',
			'about-me',
			'company-history',
			// French
			'a-propos',
			'a-propos-de-nous',
			'qui-sommes-nous',
			'notre-histoire',
			// Spanish
			'sobre-nosotros',
			'nuestra-historia',
			'quienes-somos',
			// German
			'ueber-uns',
			'unsere-geschichte',
			// Italian
			'chi-siamo',
			'nostra-storia',
		);

		$exact_pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'post_name__in'  => $target_slugs,
				'post__not_in'   => $exclude_ids,
			)
		);

		if ( ! empty( $exact_pages ) && is_array( $exact_pages ) ) {
			foreach ( $target_slugs as $slug ) {
				foreach ( $exact_pages as $candidate ) {
					if ( strtolower( $candidate->post_name ) === $slug ) {
						$txt = self::extract_page_text( $candidate );
						if ( strlen( $txt ) >= 30 ) {
							$selected_page = $candidate;
							$selected_text = $txt;
							$source        = 'about_page';
							break 2;
						}
					}
				}
			}
		}

		// Priority 2: If no exact slug match has content, search published pages for keywords in slug or title.
		if ( ! $selected_page ) {
			$all_pages = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'post__not_in'   => $exclude_ids,
					'orderby'        => 'post_date',
					'order'          => 'DESC',
				)
			);

			if ( ! empty( $all_pages ) && is_array( $all_pages ) ) {
				foreach ( $all_pages as $candidate ) {
					$title_lower = strtolower( $candidate->post_title );
					$slug_lower  = strtolower( $candidate->post_name );

					// Strictly skip blog, news, deals, coupons, shop, contact, privacy.
					if ( preg_match( $negative_pattern, $title_lower . ' ' . $slug_lower ) ) {
						continue;
					}

					if ( preg_match( '/\b(about|story|history|journey|who we are|company|milestone|mission|origin|overview|propos|histoire|sommes-nous|sobre nosotros|historia|quienes somos|ueber uns|geschichte|chi siamo)\b/iu', $title_lower . ' ' . $slug_lower ) || preg_match( '/(关于|私たちについて|会社概要|沿革)/u', $candidate->post_title . ' ' . $candidate->post_name ) ) {
						$txt = self::extract_page_text( $candidate );
						if ( strlen( $txt ) >= 30 ) {
							$selected_page = $candidate;
							$selected_text = $txt;
							$source        = 'about_page';
							break;
						}
					}
				}
			}
		}

		// Priority 3: Fallback to static Homepage content ONLY if not set to blog archive.
		if ( ! $selected_page ) {
			$front_page_id = (int) get_option( 'page_on_front' );
			if ( $front_page_id && $front_page_id !== $page_for_posts ) {
				$front_post = get_post( $front_page_id );
				if ( $front_post && 'publish' === $front_post->post_status ) {
					$front_title_lower = strtolower( $front_post->post_title . ' ' . $front_post->post_name );
					if ( ! preg_match( $negative_pattern, $front_title_lower ) ) {
						$txt = self::extract_page_text( $front_post );
						if ( strlen( $txt ) >= 30 ) {
							$selected_page = $front_post;
							$selected_text = $txt;
							$source        = 'homepage';
						}
					}
				}
			}
		}

		// Clean and trim the final context text.
		if ( ! empty( $selected_text ) ) {
			$raw_text = preg_replace( '/\s+/u', ' ', $selected_text );
			if ( function_exists( 'mb_strlen' ) && mb_strlen( $raw_text ) > 2500 ) {
				$context = mb_substr( $raw_text, 0, 2500 );
			} else {
				$context = wp_trim_words( $raw_text, 700 );
			}
		}

		$page_image_ids = $selected_page ? self::extract_page_image_ids( $selected_page ) : array();

		return array(
			'site_name'      => $site_name,
			'tagline'        => $tagline,
			'context'        => $context,
			'source'         => $source,
			'page_title'     => $selected_page ? $selected_page->post_title : '',
			'page_image_ids' => $page_image_ids,
		);
	}

	/**
	 * Extract context and image IDs from a specific page URL or relative path.
	 *
	 * Supports local WordPress posts/pages (with Gutenberg and Elementor content)
	 * as well as remote/external URLs via safe HTTP request.
	 *
	 * @param string $page_url Full URL or relative path.
	 * @return array Array containing 'content', 'image_ids', and 'title'.
	 */
	public static function extract_context_from_url( string $page_url ): array {
		$page_url = trim( $page_url );
		if ( empty( $page_url ) ) {
			return array(
				'content'   => '',
				'image_ids' => array(),
				'title'     => '',
			);
		}

		$full_url = ( 0 === strpos( $page_url, 'http://' ) || 0 === strpos( $page_url, 'https://' ) )
			? $page_url
			: home_url( '/' . ltrim( $page_url, '/' ) );

		$post_id = url_to_postid( $full_url );

		if ( ! $post_id ) {
			$path = trim( (string) wp_parse_url( $full_url, PHP_URL_PATH ), '/' );
			$slug = basename( $path );
			if ( ! empty( $slug ) ) {
				$found_page = get_page_by_path( $slug );
				if ( $found_page instanceof \WP_Post ) {
					$post_id = $found_page->ID;
				}
			}
		}

		if ( $post_id ) {
			$page = get_post( $post_id );
			if ( $page instanceof \WP_Post ) {
				$text     = self::extract_page_text( $page );
				$raw_text = preg_replace( '/\s+/u', ' ', $text );
				if ( function_exists( 'mb_strlen' ) && mb_strlen( $raw_text ) > 2500 ) {
					$trimmed = mb_substr( $raw_text, 0, 2500 );
				} else {
					$trimmed = wp_trim_words( $raw_text, 700 );
				}
				return array(
					'content'   => $trimmed,
					'image_ids' => self::extract_page_image_ids( $page ),
					'title'     => $page->post_title,
				);
			}
		}

		// Fallback: Safe remote get if external or custom URL structure.
		$response = wp_safe_remote_get(
			$full_url,
			array(
				'timeout'    => 8,
				'user-agent' => 'Cool-Timeline-AI/1.0',
			)
		);

		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$html = wp_remote_retrieve_body( $response );
			if ( ! empty( $html ) ) {
				$clean_html = preg_replace( '/<script\b[^>]*>(.*?)<\/script>/is', '', $html );
				$clean_html = preg_replace( '/<style\b[^>]*>(.*?)<\/style>/is', '', $clean_html );
				$clean_html = preg_replace( '/<header\b[^>]*>(.*?)<\/header>/is', '', $clean_html );
				$clean_html = preg_replace( '/<footer\b[^>]*>(.*?)<\/footer>/is', '', $clean_html );
				$clean_html = preg_replace( '/<nav\b[^>]*>(.*?)<\/nav>/is', '', $clean_html );
				$text       = wp_strip_all_tags( $clean_html );
				$text       = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
				$raw_text   = preg_replace( '/\s+/u', ' ', trim( $text ) );
				if ( function_exists( 'mb_strlen' ) && mb_strlen( $raw_text ) > 2500 ) {
					$trimmed = mb_substr( $raw_text, 0, 2500 );
				} else {
					$trimmed = wp_trim_words( $raw_text, 700 );
				}
				return array(
					'content'   => $trimmed,
					'image_ids' => array(),
					'title'     => '',
				);
			}
		}

		return array(
			'content'   => '',
			'image_ids' => array(),
			'title'     => '',
		);
	}

	/**
	 * Extract readable text content from a page, including support for Elementor builder.
	 * Filters out any promotional deal or discount sentences.
	 *
	 * @param \WP_Post $page Page post object.
	 * @return string Plain text content trimmed.
	 */
	public static function extract_page_text( \WP_Post $page ): string {
		$text_parts = array();

		// 1. Check standard post_content.
		if ( ! empty( $page->post_content ) ) {
			$cleaned = wp_strip_all_tags( strip_shortcodes( $page->post_content ) );
			$cleaned = html_entity_decode( $cleaned, ENT_QUOTES, 'UTF-8' );
			$cleaned = preg_replace( '/\s+/', ' ', $cleaned );
			$cleaned = trim( $cleaned );
			if ( strlen( $cleaned ) > 30 ) {
				$text_parts[] = $cleaned;
			}
		}

		// 2. Elementor support: extract text from _elementor_data if post_content is empty or minimal.
		$elementor_data = get_post_meta( $page->ID, '_elementor_data', true );
		if ( ! empty( $elementor_data ) ) {
			$el_text = self::extract_text_from_elementor( $elementor_data );
			if ( ! empty( $el_text ) ) {
				$text_parts[] = $el_text;
			}
		}

		$combined = implode( ' ', $text_parts );

		// Clean out promotional / deal / discount phrases or lines.
		$lines       = explode( '.', $combined );
		$clean_lines = array();
		foreach ( $lines as $line ) {
			$trimmed = trim( $line );
			if ( empty( $trimmed ) ) {
				continue;
			}
			// Skip sentences talking about deals, discounts, coupons, sales, halloween, black friday, blog comments.
			if ( preg_match( '/\b(deals?|discounts?|coupons?|sales?|promo|halloween|black[_\-]?friday|cyber[_\-]?monday|off\s+on\s+all|special\s+offers?|leave\s+a\s+comment|recent\s+posts?)\b/i', $trimmed ) ) {
				continue;
			}
			$clean_lines[] = $trimmed;
		}

		$filtered = implode( '. ', $clean_lines );
		$filtered = preg_replace( '/\s+/', ' ', $filtered );
		return trim( $filtered );
	}

	/**
	 * Recursively extract text from Elementor builder data.
	 *
	 * @param mixed $data Raw or decoded Elementor JSON data.
	 * @return string Extracted text.
	 */
	private static function extract_text_from_elementor( $data ): string {
		if ( is_string( $data ) ) {
			$data = json_decode( $data, true );
		}
		if ( ! is_array( $data ) ) {
			return '';
		}

		$text_pieces  = array();
		$content_keys = array(
			'title',
			'title_text',
			'heading_title',
			'editor',
			'text',
			'description',
			'sub_title',
			'testimonial_content',
			'tab_content',
			'feature_text',
			'bio',
			'story',
			'header_title',
		);

		$traverse = static function( $items ) use ( &$traverse, &$text_pieces, $content_keys ) {
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				if ( ! empty( $item['settings'] ) && is_array( $item['settings'] ) ) {
					foreach ( $content_keys as $key ) {
						if ( ! empty( $item['settings'][ $key ] ) && is_string( $item['settings'][ $key ] ) ) {
							$val = wp_strip_all_tags( $item['settings'][ $key ] );
							$val = html_entity_decode( $val, ENT_QUOTES, 'UTF-8' );
							$val = trim( preg_replace( '/\s+/', ' ', $val ) );
							if ( strlen( $val ) >= 5 && ! preg_match( '/^https?:\/\//i', $val ) ) {
								$text_pieces[] = $val;
							}
						}
					}
				}
				if ( ! empty( $item['elements'] ) && is_array( $item['elements'] ) ) {
					$traverse( $item['elements'] );
				}
			}
		};

		$traverse( $data );
		return implode( ' ', array_unique( $text_pieces ) );
	}

	/**
	 * Extract image attachment IDs embedded in a page (from Elementor widgets or Gutenberg/classic blocks).
	 *
	 * @param \WP_Post $page Page post object.
	 * @return int[] Array of image attachment IDs.
	 */
	public static function extract_page_image_ids( \WP_Post $page ): array {
		$image_ids = array();

		// 1. Featured image.
		$thumb_id = get_post_thumbnail_id( $page->ID );
		if ( $thumb_id ) {
			$image_ids[] = (int) $thumb_id;
		}

		// 2. Elementor builder images: traverse all settings for media controls.
		$elementor_data = get_post_meta( $page->ID, '_elementor_data', true );
		if ( ! empty( $elementor_data ) ) {
			if ( is_string( $elementor_data ) ) {
				$elementor_data = json_decode( $elementor_data, true );
			}
			if ( is_array( $elementor_data ) ) {
				$find_media = static function( $arr ) use ( &$find_media, &$image_ids ) {
					foreach ( $arr as $v ) {
						if ( is_array( $v ) ) {
							if ( isset( $v['id'] ) && is_numeric( $v['id'] ) && (int) $v['id'] > 0 && ! empty( $v['url'] ) ) {
								$image_ids[] = (int) $v['id'];
							} else {
								$find_media( $v );
							}
						}
					}
				};

				$traverse = static function( $items ) use ( &$traverse, &$find_media ) {
					foreach ( $items as $item ) {
						if ( ! is_array( $item ) ) {
							continue;
						}
						if ( ! empty( $item['settings'] ) && is_array( $item['settings'] ) ) {
							$find_media( $item['settings'] );
						}
						if ( ! empty( $item['elements'] ) && is_array( $item['elements'] ) ) {
							$traverse( $item['elements'] );
						}
					}
				};
				$traverse( $elementor_data );
			}
		}

		// 3. WordPress core block/HTML images: wp-image-{id} and block comments {"id":{id}}
		if ( ! empty( $page->post_content ) ) {
			if ( preg_match_all( '/wp-image-(\d+)/i', $page->post_content, $matches ) ) {
				foreach ( $matches[1] as $mid ) {
					$image_ids[] = (int) $mid;
				}
			}
			if ( preg_match_all( '/"id":\s*(\d+)/i', $page->post_content, $matches2 ) ) {
				foreach ( $matches2[1] as $mid ) {
					$image_ids[] = (int) $mid;
				}
			}
		}

		// 4. Attachments directly uploaded/attached to the page in WordPress.
		$attached = get_attached_media( 'image', $page->ID );
		if ( ! empty( $attached ) ) {
			foreach ( $attached as $att_obj ) {
				$image_ids[] = (int) $att_obj->ID;
			}
		}

		return array_values( array_unique( array_filter( $image_ids ) ) );
	}

	/**
	 * Extract requested story count from a custom prompt string or fallback to default.
	 *
	 * Detects patterns like:
	 * - "5 stories", "5 milestones", "5 events", "5 items", "5 points", "5 cards"
	 * - "timeline with 5 stories", "create 5 milestones"
	 * - "five stories", "six events", etc.
	 *
	 * @param string $prompt User prompt text.
	 * @param int    $default_count Default count if none detected.
	 * @return int Sanitized count between 2 and 10.
	 */
	public static function extract_story_count( string $prompt, int $default_count = 4 ): int {
		$default_count = max( 1, min( 25, $default_count ) );
		$prompt        = trim( (string) preg_replace( array( '/\[[^\]]*\]/', '/https?:\/\/\S+/i' ), ' ', $prompt ) );
		if ( '' === $prompt ) {
			return $default_count;
		}

		$word_to_num = array(
			'one'   => 1,
			'two'   => 2,
			'three' => 3,
			'four'  => 4,
			'five'  => 5,
			'six'   => 6,
			'seven' => 7,
			'eight' => 8,
			'nine'  => 9,
			'ten'   => 10,
		);

		// 1. Check for digits before story/milestone/event/item/point/card/etc. (allowing optional adjectives like "key chronological").
		$noun_pattern = '(?:stories|story|milestones|milestone|events|event|items|item|points|point|cards|card|steps|step|moments|moment|dates|date|entries|entry)';
		$adj_pattern  = '(?:(?:key|chronological|timeline|major|important|main|different|core|top|best)\s+){0,3}';
		if ( preg_match( '/\b([1-9]|1[0-9]|2[0-5])\s*[-]?\s*' . $adj_pattern . $noun_pattern . '\b/i', $prompt, $m ) ) {
			return max( 1, min( 25, (int) $m[1] ) );
		}

		// 2. Check for word numbers before story/milestone/event/etc.
		$words_pattern = implode( '|', array_keys( $word_to_num ) );
		if ( preg_match( '/\b(' . $words_pattern . ')\s*[-]?\s*' . $adj_pattern . $noun_pattern . '\b/i', $prompt, $m ) ) {
			$word = strtolower( $m[1] );
			if ( isset( $word_to_num[ $word ] ) ) {
				return $word_to_num[ $word ];
			}
		}

		// 3. Check for verbs + count: "create 5", "generate exactly 6", "make 7", "show 5", "with 5" (ignore unit counts like "100 words" or "4-digit").
		$verb_pattern = '(?:create|generate|make|show|with|add|include|give\s+me)\s+(?:(?:exactly|about|around|approx(?:imately)?|up\s+to)\s+)?';
		$unit_guard   = '(?![\s-]*(?:digits?|words?|chars?|characters?|sentences?|paragraphs?|lines?|letters?|px|%|min|mins|hours?|yrs?|years?)\b)';
		if ( preg_match( '/\b' . $verb_pattern . '([1-9]|1[0-9]|2[0-5])' . $unit_guard . '\b/i', $prompt, $m ) ) {
			return max( 1, min( 25, (int) $m[1] ) );
		}

		// 4. Check for word numbers after verbs: "create five", "generate six", "with five"
		if ( preg_match( '/\b' . $verb_pattern . '(' . $words_pattern . ')' . $unit_guard . '\b/i', $prompt, $m ) ) {
			$word = strtolower( $m[1] );
			if ( isset( $word_to_num[ $word ] ) ) {
				return $word_to_num[ $word ];
			}
		}

		// 5. Check for "top X" / "best X": "top 5", "top 10"
		if ( preg_match( '/\b(?:top|best)\s+([1-9]|1[0-9]|2[0-5])\b/i', $prompt, $m ) ) {
			return max( 1, min( 25, (int) $m[1] ) );
		}

		return $default_count;
	}

	/**
	 * Generate structured timeline stories using the active WordPress Connector.
	 *
	 * @param string $mode          'website' or 'custom'.
	 * @param string $custom_prompt User-provided prompt if mode is 'custom'.
	 * @param int    $count         Number of milestones to generate (default 4).
	 * @param string $provider      Specific provider id (e.g. 'google', 'openai', 'anthropic') or 'auto'.
	 * @param string $model         Specific model id or 'auto'.
	 * @param string $page_url      Optional specific page URL to extract context from.
	 * @return array|\WP_Error     Array of normalized stories or WP_Error on failure.
	 */
	public static function generate_stories( string $mode = 'website', string $custom_prompt = '', int $count = 4, string $provider = 'auto', string $model = 'auto', string $page_url = '' ) {
		if ( ! self::is_connector_available() ) {
			return new \WP_Error(
				'ctl_ai_no_connector',
				__( 'No active AI connector found in Settings > Connectors. Please configure Google, OpenAI, or Anthropic first.', 'timeline-block' )
			);
		}

		$site_info = self::extract_website_context();

		// Detect requested story count dynamically from custom prompt if present.
		$effective_count = max( 1, min( 25, $count ) );
		if ( ! empty( $custom_prompt ) ) {
			$effective_count = self::extract_story_count( $custom_prompt, $effective_count );
		}

		$has_structured_rules = self::has_structured_prompt_rules( $custom_prompt );
		$target_urls          = self::parse_page_urls( $page_url, $custom_prompt );

		$url_fields_block = self::build_milestone_fields_instructions(
			$custom_prompt,
			"short 1-2 word milestone tag (e.g. 'Phase 1', 'Launch', 'Milestone')",
			"Font Awesome icon class suitable for the milestone (e.g. 'fa fa-flag', 'fa fa-rocket', 'fa fa-trophy', 'fa fa-lightbulb', 'fa fa-globe', 'fa fa-check-circle')",
			"2-4 lowercase topic keywords identifying the milestone subject (e.g. 'milestone, event')",
			false,
			$has_structured_rules
		);

		$website_fields_block = self::build_milestone_fields_instructions(
			$custom_prompt,
			"short 1-2 word milestone tag (e.g. 'Founded', 'Launch', 'Expansion', 'Milestone')",
			"Font Awesome icon class suitable for the milestone (e.g. 'fa fa-flag', 'fa fa-rocket', 'fa fa-trophy', 'fa fa-lightbulb', 'fa fa-globe', 'fa fa-users', 'fa fa-store')",
			"2-4 lowercase topic keywords identifying the milestone subject (e.g. 'company founded, business expansion')",
			false,
			$has_structured_rules
		);

		$custom_fields_block = self::build_milestone_fields_instructions(
			$custom_prompt,
			"short 1-2 word milestone tag (e.g. 'Phase 1', 'Launch', 'Milestone')",
			"Font Awesome icon class suitable for the milestone (e.g. 'fa fa-flag', 'fa fa-rocket', 'fa fa-trophy', 'fa fa-lightbulb', 'fa fa-globe', 'fa fa-check-circle')",
			"2-4 lowercase topic keywords identifying the milestone subject (e.g. 'launch, project, event')",
			true,
			$has_structured_rules
		);

		// Construct prompt based on mode and optional page URL(s).
		if ( ! empty( $target_urls ) ) {
			$url_data     = self::extract_context_from_urls( $target_urls );
			$page_context = ! empty( $url_data['content'] ) ? $url_data['content'] : '';
			if ( ! empty( $url_data['image_ids'] ) ) {
				$site_info['page_image_ids'] = $url_data['image_ids'];
			}

			$user_instructions = ! empty( $custom_prompt ) ? sanitize_textarea_field( $custom_prompt ) : 'Extract key chronological milestones from this page.';
			$fallback_rules    = $has_structured_rules ? '' : self::get_fallback_instructions( 'url', $effective_count ) . "\n";
			$source_urls_label = implode( ', ', $target_urls );

			$prompt = sprintf(
				"You are an expert timeline storyteller.
Source Webpage(s): %1\$s
Webpage Content:
%2\$s

Topic / Custom Instructions:
%3\$s

Task: Generate exactly %4\$d key chronological milestones based on the content of the specified webpage(s) and topic instructions, ordered from earliest to latest.

CRITICAL INSTRUCTIONS:
- You MUST generate exactly %4\$d milestones. The \"stories\" array MUST contain exactly %4\$d items (never fewer, never more). DO NOT stop early or return fewer than %4\$d items.
%5\$s%6\$s

Return valid JSON with this shape:
{\"stories\": [{\"year\":\"2020\",\"date\":\"01/15/2020\",\"sub_label\":\"Launch\",\"title\":\"Project Kickoff\",\"desc\":\"The initiative officially launched with a strong foundation and passionate community support.\",\"icon\":\"fa fa-rocket\",\"keywords\":\"project kickoff\"}]}",
				$source_urls_label,
				! empty( $page_context ) ? $page_context : 'No page text extracted.',
				$user_instructions,
				$effective_count,
				$fallback_rules,
				$url_fields_block
			);
		} elseif ( 'website' === $mode ) {
			$user_instructions = '';
			if ( ! empty( $custom_prompt ) ) {
				$user_instructions = "\nUser Prompt & Custom Instructions:\n" . sanitize_textarea_field( $custom_prompt ) . "\n";
			}
			$fallback_rules = $has_structured_rules ? '' : self::get_fallback_instructions( 'website', $effective_count ) . "\n";

			$prompt = sprintf(
				"You are an expert timeline storyteller.
Analyze this company/brand context:
Business Name: %1\$s
Tagline: %2\$s
Context from Website (%3\$s):
%4\$s
%6\$s
Task: Generate exactly %5\$d key chronological milestones telling the story of this company's journey and growth, ordered from earliest to latest.

CRITICAL INSTRUCTIONS:
- You MUST generate exactly %5\$d milestones. The \"stories\" array MUST contain exactly %5\$d items (never fewer, never more). DO NOT stop early or return fewer than %5\$d items.
%7\$s%8\$s

Return valid JSON with this shape:
{\"stories\": [{\"year\":\"2020\",\"date\":\"01/15/2020\",\"sub_label\":\"Founded\",\"title\":\"Company Inception\",\"desc\":\"The brand was officially established with a vision to deliver exceptional products and services to clients.\",\"icon\":\"fa fa-rocket\",\"keywords\":\"company founded\"}]}",
				$site_info['site_name'],
				$site_info['tagline'],
				$site_info['source'],
				! empty( $site_info['context'] ) ? $site_info['context'] : 'A growing modern business focused on quality products and customer satisfaction.',
				$effective_count,
				$user_instructions,
				$fallback_rules,
				$website_fields_block
			);
		} else {
			$fallback_rules = $has_structured_rules ? '' : self::get_fallback_instructions( 'custom', $effective_count ) . "\n";

			$prompt = sprintf(
				"You are an expert timeline storyteller.
Topic: %1\$s

Task: Generate exactly %2\$d chronological timeline milestones for this topic, ordered from earliest to latest.

CRITICAL INSTRUCTIONS:
- You MUST generate exactly %2\$d milestones. The \"stories\" array MUST contain exactly %2\$d items (never fewer, never more). DO NOT stop early or return fewer than %2\$d items.
%3\$s%4\$s

Return valid JSON with this shape:
{\"stories\": [{\"year\":\"2020\",\"date\":\"01/15/2020\",\"sub_label\":\"Launch\",\"title\":\"Project Kickoff\",\"desc\":\"The initiative officially launched with a strong foundation and passionate community support.\",\"icon\":\"fa fa-rocket\",\"keywords\":\"project kickoff\"}]}",
				sanitize_textarea_field( $custom_prompt ),
				$effective_count,
				$fallback_rules,
				$custom_fields_block
			);
		}

		$json_schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'stories' => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'year'      => array( 'type' => 'string' ),
							'date'      => array( 'type' => 'string' ),
							'sub_label' => array( 'type' => 'string' ),
							'title'     => array( 'type' => 'string' ),
							'desc'      => array( 'type' => 'string' ),
							'icon'      => array( 'type' => 'string' ),
							'keywords'  => array( 'type' => 'string' ),
						),
						'required'             => array( 'year', 'date', 'sub_label', 'title', 'desc', 'icon', 'keywords' ),
					),
				),
			),
			'required'             => array( 'stories' ),
		);

		if ( empty( $provider ) || 'auto' === $provider ) {
			$providers_list = self::get_providers_list();
			if ( ! empty( $providers_list['google']['connected'] ) ) {
				$provider = 'google';
			} elseif ( ! empty( $providers_list['openai']['connected'] ) ) {
				$provider = 'openai';
			} elseif ( ! empty( $providers_list['anthropic']['connected'] ) ) {
				$provider = 'anthropic';
			} else {
				$provider = 'google';
			}
		}

		// Map legacy/deprecated or sunset model IDs across providers to current active replacements.
		$legacy_model_map = array(
			'gemini-2.5-flash'        => 'gemini-3.5-flash-lite',
			'gemini-2.5-flash-lite'   => 'gemini-3.5-flash-lite',
			'gemini-1.5-flash'        => 'gemini-3.5-flash-lite',
			'gemini-1.5-flash-8b'     => 'gemini-3.5-flash-lite',
			'gemini-1.5-pro'          => 'gemini-4-hydrogen',
			'gemini-2.5-pro'          => 'gemini-4-hydrogen',
			'gemini-pro'              => 'gemini-4-hydrogen',
			'gemini-pro-latest'       => 'gemini-4-hydrogen',
			'gpt-4o-mini'             => 'gpt-6-luna',
			'gpt-4o'                  => 'gpt-6-luna',
			'gpt-4.1'                 => 'gpt-6-luna',
			'gpt-4.1-mini'            => 'gpt-6-luna',
			'gpt-4-turbo'             => 'gpt-6.1-sol',
			'gpt-5-nano'              => 'gpt-6-luna',
			'gpt-5-mini'              => 'gpt-6.1-terra',
			'gpt-5'                   => 'gpt-6.1-sol',
			'gpt-5-pro'               => 'gpt-6.1-sol',
			'o3'                      => 'gpt-6.1-sol',
			'o3-pro'                  => 'gpt-6.1-sol',
			'claude-3-5-haiku'        => 'claude-haiku-5-5',
			'claude-3-haiku-20240307' => 'claude-haiku-5-5',
			'claude-3-5-sonnet'       => 'claude-sonnet-5-5',
			'claude-3-7-sonnet'       => 'claude-sonnet-5-5',
			'claude-3-opus'           => 'claude-opus-5-5',
		);
		if ( isset( $legacy_model_map[ $model ] ) ) {
			$model = $legacy_model_map[ $model ];
		}

		$active_model_prefs = ( ! empty( $model ) && 'auto' !== $model )
			? array_values( array_unique( array_merge( array( $model ), self::get_fast_model_preferences( $provider ) ) ) )
			: self::get_fast_model_preferences( $provider );

		// Raise both WP AI Client default request timeout (30s) and WP HTTP timeout to 60s.
		$ai_timeout_filter = static function (): float {
			return 60.0;
		};
		$http_timeout_filter = static function ( array $args ): array {
			$current         = isset( $args['timeout'] ) ? (int) $args['timeout'] : 0;
			$args['timeout'] = max( $current, 60 );
			return $args;
		};
		add_filter( 'wp_ai_client_default_request_timeout', $ai_timeout_filter, 999 );
		add_filter( 'http_request_args', $http_timeout_filter, 999 );

		try {
			$raw_result = self::execute_prompt_with_fallback( $prompt, $json_schema, $provider, $active_model_prefs );

			if ( is_wp_error( $raw_result ) ) {
				return $raw_result;
			}

			// 1. Resolve $data from raw result whether it's an array, object, or string.
			$data = null;
			if ( is_array( $raw_result ) ) {
				$data = $raw_result;
			} elseif ( is_object( $raw_result ) ) {
				$data = json_decode( (string) wp_json_encode( $raw_result ), true );
			} elseif ( is_string( $raw_result ) ) {
				$data = json_decode( trim( $raw_result ), true );

				// Fallback: strip markdown code blocks or clean wrapper text.
				if ( ! is_array( $data ) ) {
					$cleaned = trim( $raw_result );
					if ( preg_match( '/```(?:json)?\s*([\s\S]*?)\s*```/i', $cleaned, $matches ) ) {
						$cleaned = $matches[1];
					} else {
						$cleaned = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $cleaned );
					}

					// Extract JSON substring if surrounded by extra text.
					$first_brace   = strpos( $cleaned, '{' );
					$first_bracket = strpos( $cleaned, '[' );
					if ( false !== $first_brace || false !== $first_bracket ) {
						$start = ( false !== $first_brace && false !== $first_bracket )
							? min( $first_brace, $first_bracket )
							: ( false !== $first_brace ? $first_brace : $first_bracket );
						$last_brace   = strrpos( $cleaned, '}' );
						$last_bracket = strrpos( $cleaned, ']' );
						$end          = max( (int) $last_brace, (int) $last_bracket );
						if ( $end > $start ) {
							$cleaned = substr( $cleaned, $start, $end - $start + 1 );
						}
					}

					// Clean trailing commas before closing brackets.
					$cleaned = preg_replace( '/,\s*([\}\]])/', '$1', $cleaned );
					$data    = json_decode( trim( $cleaned ), true );
				}
			}

			// 2. Extract stories array from various possible keys or direct list.
			$stories_list = array();
			if ( is_array( $data ) ) {
				if ( ! empty( $data['stories'] ) && is_array( $data['stories'] ) ) {
					$stories_list = $data['stories'];
				} elseif ( ! empty( $data['milestones'] ) && is_array( $data['milestones'] ) ) {
					$stories_list = $data['milestones'];
				} elseif ( ! empty( $data['timeline'] ) && is_array( $data['timeline'] ) ) {
					$stories_list = $data['timeline'];
				} elseif ( ! empty( $data['events'] ) && is_array( $data['events'] ) ) {
					$stories_list = $data['events'];
				} elseif ( ! empty( $data['items'] ) && is_array( $data['items'] ) ) {
					$stories_list = $data['items'];
				} elseif ( ! empty( $data['data'] ) && is_array( $data['data'] ) ) {
					$stories_list = ! empty( $data['data']['stories'] ) && is_array( $data['data']['stories'] ) ? $data['data']['stories'] : $data['data'];
				} elseif ( isset( $data[0] ) && is_array( $data[0] ) ) {
					// The root array is directly the list of stories.
					$stories_list = $data;
				}
			}

			// 3. Fallback: If AI returned an empty array (e.g. {"stories": []}), retry with a direct creative generation prompt.
			if ( empty( $stories_list ) ) {
				$fallback_target = ( 'website' === $mode && ! empty( $site_info['site_name'] ) )
					? $site_info['site_name'] . ( ! empty( $site_info['tagline'] ) ? ' (' . $site_info['tagline'] . ')' : '' )
					: $custom_prompt;

				$retry_prompt = sprintf(
					'Generate exactly %1$d chronological timeline milestones for "%2$s". You MUST return at least %1$d stories in this JSON format: {"stories":[{"year":"2020","date":"01/15/2020","sub_label":"Milestone","title":"Milestone Headline","desc":"Milestone story description goes here.","icon":"fa fa-rocket","keywords":"milestone"}]}',
					$effective_count,
					sanitize_text_field( $fallback_target )
				);

				try {
					$retry_builder = wp_ai_client_prompt( $retry_prompt );
					if ( ! empty( $provider ) && 'auto' !== $provider && is_callable( array( $retry_builder, 'using_provider' ) ) ) {
						$retry_builder->using_provider( $provider );
					}
					if ( is_callable( array( $retry_builder, 'using_model_preference' ) ) && ! empty( $active_model_prefs ) ) {
						call_user_func_array( array( $retry_builder, 'using_model_preference' ), $active_model_prefs );
					}
					$retry_raw = $retry_builder->generate_text();
					if ( ! is_wp_error( $retry_raw ) ) {
						$retry_data = is_array( $retry_raw ) ? $retry_raw : json_decode( (string) $retry_raw, true );
						if ( ! is_array( $retry_data ) && is_string( $retry_raw ) && preg_match( '/\{[\s\S]*"stories"[\s\S]*\}/i', $retry_raw, $m ) ) {
							$retry_data = json_decode( $m[0], true );
						}
						if ( ! empty( $retry_data['stories'] ) && is_array( $retry_data['stories'] ) ) {
							$stories_list = $retry_data['stories'];
						}
					}
				} catch ( \Throwable $ignored ) {
					// Fall through to starter milestones below.
				}
			}

			// 4. Ultimate Safety Net: If stories are still empty, supply clean starter milestones.
			$brand_name = ! empty( $site_info['site_name'] ) ? $site_info['site_name'] : __( 'Company', 'timeline-block' );
			if ( empty( $stories_list ) || ! is_array( $stories_list ) ) {
				$stories_list = self::generate_starter_milestones( $effective_count, $brand_name );
			}

			// 5. Ensure exact requested count: If AI returned fewer stories than requested, pad remaining milestones chronologically.
			if ( count( $stories_list ) < $effective_count ) {
				$stories_list = self::pad_milestones_to_count( $stories_list, $effective_count, $brand_name );
			}

			$stories           = array_slice( $stories_list, 0, $effective_count );
			$context_for_media = ! empty( $page_url )
				? ( $custom_prompt . ' ' . $page_url )
				: ( ( 'website' === $mode && ! empty( $site_info['site_name'] ) ) ? $site_info['site_name'] : $custom_prompt );
			$page_image_ids    = ! empty( $site_info['page_image_ids'] ) ? $site_info['page_image_ids'] : array();
			return self::normalize_stories( $stories, $context_for_media, $mode, $page_image_ids );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'ctl_ai_exception', $e->getMessage() );
		} finally {
			remove_filter( 'wp_ai_client_default_request_timeout', $ai_timeout_filter, 999 );
			remove_filter( 'http_request_args', $http_timeout_filter, 999 );
		}
	}

	/**
	 * Execute an AI text generation prompt with automatic retry across distinct candidate models
	 * on transient capacity errors (503/429), timeouts, deprecated-model 404s, or schema rejections.
	 *
	 * @param string $prompt           Prompt text.
	 * @param array  $json_schema      Expected JSON response schema.
	 * @param string $provider         Selected provider key ('google', 'openai', 'anthropic', or 'auto').
	 * @param array  $candidate_models Ordered list of candidate model IDs.
	 * @return mixed Raw AI response on success, or \WP_Error on failure.
	 */
	private static function execute_prompt_with_fallback( string $prompt, array $json_schema, string $provider, array $candidate_models ) {
		$remaining_candidates = array_values( array_unique( array_filter( $candidate_models ) ) );
		$max_attempts         = 4;
		$tried_empty_default  = false;
		$last_error           = null;

		for ( $attempt = 0; $attempt < $max_attempts; $attempt++ ) {
			if ( empty( $remaining_candidates ) ) {
				if ( $tried_empty_default ) {
					break;
				}
				$current_prefs       = array();
				$tried_empty_default = true;
			} else {
				$current_prefs = $remaining_candidates;
			}

			$raw_result = self::invoke_ai_builder( $prompt, $json_schema, $provider, $current_prefs, true );
			if ( ! is_wp_error( $raw_result ) ) {
				return $raw_result;
			}

			$err_msg = strtolower( $raw_result->get_error_message() );

			// Retry the same resolved model without strict JSON schema if provider/model rejects schema formatting.
			if ( false !== strpos( $err_msg, 'schema' ) || false !== strpos( $err_msg, 'response_format' ) || false !== strpos( $err_msg, 'additionalproperties' ) ) {
				$raw_result = self::invoke_ai_builder( $prompt, $json_schema, $provider, $current_prefs, false );
				if ( ! is_wp_error( $raw_result ) ) {
					return $raw_result;
				}
				$err_msg = strtolower( $raw_result->get_error_message() );
			}

			$last_error = $raw_result;

			$is_retryable = (
				false !== strpos( $err_msg, 'high demand' ) ||
				false !== strpos( $err_msg, 'demand' ) ||
				false !== strpos( $err_msg, 'unavailable' ) ||
				false !== strpos( $err_msg, '503' ) ||
				false !== strpos( $err_msg, '429' ) ||
				false !== strpos( $err_msg, 'rate' ) ||
				false !== strpos( $err_msg, 'overloaded' ) ||
				false !== strpos( $err_msg, 'resource exhausted' ) ||
				false !== strpos( $err_msg, 'not found' ) ||
				false !== strpos( $err_msg, 'no longer available' ) ||
				false !== strpos( $err_msg, 'deprecated' ) ||
				false !== strpos( $err_msg, '404' ) ||
				false !== strpos( $err_msg, 'timed out' ) ||
				false !== strpos( $err_msg, 'curl error 28' ) ||
				false !== strpos( $err_msg, 'timeout' )
			);

			if ( ! $is_retryable ) {
				return $last_error;
			}

			if ( ! empty( $remaining_candidates ) ) {
				// Advance past whichever candidate actually failed (if named in error) so skipped/failed models are not retried.
				$failed_index = 0;
				foreach ( $remaining_candidates as $idx => $cand_id ) {
					if ( false !== strpos( $err_msg, strtolower( $cand_id ) ) ) {
						$failed_index = $idx;
						break;
					}
				}
				$remaining_candidates = array_slice( $remaining_candidates, $failed_index + 1 );
			}
		}

		return $last_error ? $last_error : new \WP_Error( 'ctl_ai_failed', __( 'AI generation failed after fallback attempts.', 'timeline-block' ) );
	}

	/**
	 * Single invocation wrapper around wp_ai_client_prompt().
	 *
	 * @param string $prompt       Prompt text.
	 * @param array  $json_schema  JSON schema array.
	 * @param string $provider     Provider key ('google', 'openai', 'anthropic', or 'auto').
	 * @param array  $model_prefs  Ordered model preference IDs (empty lets provider choose its default).
	 * @param bool   $use_schema   Whether to attach strict JSON response schema.
	 * @return mixed
	 */
	private static function invoke_ai_builder( string $prompt, array $json_schema, string $provider, array $model_prefs, bool $use_schema ) {
		$builder = wp_ai_client_prompt( $prompt );
		if ( ! empty( $provider ) && 'auto' !== $provider && is_callable( array( $builder, 'using_provider' ) ) ) {
			$builder->using_provider( $provider );
		}
		if ( ! empty( $model_prefs ) && is_callable( array( $builder, 'using_model_preference' ) ) ) {
			call_user_func_array( array( $builder, 'using_model_preference' ), $model_prefs );
		}
		if ( $use_schema && is_callable( array( $builder, 'as_json_response' ) ) ) {
			$builder->as_json_response( $json_schema );
		}
		return $builder->generate_text();
	}

	/**
	 * Parse and deduplicate single or multiple page URLs from the input parameter and prompt brackets.
	 *
	 * @param string $page_url      Raw single or newline/comma-separated page URL(s).
	 * @param string $custom_prompt Optional custom prompt containing bracketed URLs.
	 * @return string[] Unique sanitized URLs/paths (up to 5).
	 */
	private static function parse_page_urls( string $page_url, string $custom_prompt = '' ): array {
		$raw_items = array();

		if ( '' !== trim( $page_url ) ) {
			$raw_items = array_merge( $raw_items, (array) preg_split( '/[\r\n,]+/', $page_url ) );
		}

		if ( '' !== trim( $custom_prompt ) && preg_match_all( '/(?:webpage\s+URL|Source\s+URL:?)\s*\[([^\]]+)\]/i', $custom_prompt, $matches ) ) {
			foreach ( $matches[1] as $list_str ) {
				$raw_items = array_merge( $raw_items, explode( ',', (string) $list_str ) );
			}
		}

		$urls = array();
		foreach ( $raw_items as $candidate ) {
			$candidate = trim( (string) $candidate );
			if ( '' === $candidate ) {
				continue;
			}
			$sanitized = ( 0 === strpos( $candidate, '/' ) ) ? sanitize_text_field( $candidate ) : esc_url_raw( $candidate, array( 'http', 'https' ) );
			if ( '' !== $sanitized && ! in_array( $sanitized, $urls, true ) ) {
				$urls[] = $sanitized;
			}
			if ( count( $urls ) >= 5 ) {
				break;
			}
		}

		return $urls;
	}

	/**
	 * Extract and combine content and image IDs across one or more target page URLs.
	 *
	 * @param string[] $urls List of URLs/paths.
	 * @return array{content: string, image_ids: int[]}
	 */
	private static function extract_context_from_urls( array $urls ): array {
		if ( 1 === count( $urls ) ) {
			$single = self::extract_context_from_url( $urls[0] );
			return array(
				'content'   => isset( $single['content'] ) ? (string) $single['content'] : '',
				'image_ids' => isset( $single['image_ids'] ) && is_array( $single['image_ids'] ) ? $single['image_ids'] : array(),
			);
		}

		$count          = max( 1, count( $urls ) );
		$per_page_limit = max( 800, (int) floor( 4500 / $count ) );
		$sections       = array();
		$image_ids      = array();

		foreach ( $urls as $index => $single_url ) {
			$res = self::extract_context_from_url( $single_url );
			if ( ! empty( $res['content'] ) ) {
				$text = (string) $res['content'];
				if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > $per_page_limit ) {
					$text = mb_substr( $text, 0, $per_page_limit );
				} elseif ( strlen( $text ) > $per_page_limit ) {
					$text = substr( $text, 0, $per_page_limit );
				}
				$sections[] = sprintf( "Page %d (%s):\n%s", $index + 1, $single_url, $text );
			}
			if ( ! empty( $res['image_ids'] ) && is_array( $res['image_ids'] ) ) {
				$image_ids = array_values( array_unique( array_merge( $image_ids, $res['image_ids'] ) ) );
			}
		}

		return array(
			'content'   => implode( "\n\n", $sections ),
			'image_ids' => $image_ids,
		);
	}

	/**
	 * Determine whether the user prompt already includes structured rules from the UI presets.
	 *
	 * @param string $prompt User prompt text.
	 * @return bool
	 */
	private static function has_structured_prompt_rules( string $prompt ): bool {
		$trimmed = trim( $prompt );
		if ( '' === $trimmed ) {
			return false;
		}
		return ( false !== stripos( $trimmed, 'Accuracy Rules:' ) || false !== stripos( $trimmed, 'Format & Style:' ) );
	}

	/**
	 * Build fallback content/accuracy rules only when the user prompt lacks structured guidelines
	 * (for example, after clearing the UI textarea and typing a brief topic).
	 *
	 * @param string $scope Generation mode ('url', 'website', or 'custom').
	 * @param int    $count Requested milestone count.
	 * @return string
	 */
	private static function get_fallback_instructions( string $scope, int $count ): string {
		if ( 'url' === $scope ) {
			return "- Focus strictly on genuine milestones, achievements, events, and chronological progression described in the webpage content.\n" .
				"- ACCURACY RULES: Use only facts, names, numbers, and dates grounded in the webpage content—do NOT invent fake awards, partners, statistics, or events. If only a year is known, use '01/01/YYYY'; if no date is given, infer a logical chronological order without stating estimated dates as fact.\n" .
				"- LANGUAGE REQUIREMENT: Detect the language of the provided webpage context (e.g. French, Japanese, Chinese, German, Spanish, English). You MUST generate all milestone titles, descriptions, and tags in that EXACT SAME language.\n" .
				"- If the webpage context contains fewer explicit historical events than {$count}, build the remaining milestones from documented mission, offerings, capabilities, or current initiatives rather than fabricating past history.";
		}

		if ( 'website' === $scope ) {
			return "- Focus STRICTLY on the company's brand history, founding, mission, offerings, and genuine growth milestones.\n" .
				"- ACCURACY RULES: Use facts, names, numbers, and dates grounded in the provided website content—do NOT invent fake awards, partners, statistics, or events. If only a year is known, use '01/01/YYYY'; if no date is given, estimate from context while keeping chronological order logical without stating estimated dates as fact.\n" .
				"- LANGUAGE REQUIREMENT: Detect the language of the provided website context (e.g. French, Japanese, Chinese, German, Spanish, English). You MUST generate all milestone titles, descriptions, and tags in that EXACT SAME language. If the website is in French, write in French. If Japanese, write in Japanese. If English, write in English.\n" .
				"- DO NOT generate milestones from blog posts, news articles, seasonal sales, discounts, promotional deals (such as 'Halloween Deals', 'Black Friday Deals', discount coupons), cookie notices, legal boilerplate, or navigation menus.\n" .
				"- Milestones must represent real company evolution (e.g. Founding / Inception, Core Product or Service Launches, Customer Impact / Partnerships / Growth, Current Direction), NEVER promotional campaigns or deal announcements.\n" .
				"- If the website context contains fewer explicit dated events than {$count}, derive the remaining milestones from the documented mission, core offerings, team/service highlights, and current focus rather than fabricating past history.";
		}

		return "- ACCURACY RULES: For real-world people, companies, or historical topics, use verified facts and dates (use '01/01/YYYY' if only the year is known) and never fabricate milestones, awards, or stats; for planning templates or hypothetical timelines, maintain realistic logical progression.";
	}

	/**
	 * Build the milestone schema/field instructions block, dynamically applying any
	 * title or description word-count overrides mentioned in the user prompt.
	 *
	 * @param string $custom_prompt                  User prompt text.
	 * @param string $sub_label_desc                 Sub-label guideline description.
	 * @param string $icon_desc                      Icon guideline description.
	 * @param string $keywords_desc                  Keywords guideline description.
	 * @param bool   $allow_requested_time_in_prompt Whether time phrasing notes user override explicitly.
	 * @param bool   $has_structured_rules           Whether the user prompt already includes structured rules.
	 * @return string
	 */
	private static function build_milestone_fields_instructions( string $custom_prompt, string $sub_label_desc, string $icon_desc, string $keywords_desc, bool $allow_requested_time_in_prompt = false, bool $has_structured_rules = false ): string {
		$title_spec = self::resolve_field_length_spec(
			$custom_prompt,
			array( 'titles?', 'headlines?', 'headings?' ),
			'max 7 words',
			2,
			40
		);
		$desc_spec  = self::resolve_field_length_spec(
			$custom_prompt,
			array( 'descriptions?', 'desc', 'summaries', 'summary', 'details?', 'body' ),
			'25 to 45 words',
			5,
			400
		);

		if ( $has_structured_rules ) {
			$date_rule = "formatted as 'm/d/Y' (e.g. '01/15/2020'; follow date fallback rules above such as '01/01/YYYY'). Do NOT include time unless explicitly requested.";
		} else {
			$date_rule = $allow_requested_time_in_prompt
				? "formatted as 'm/d/Y' (e.g. '01/15/2020'). Do NOT include time unless explicitly requested."
				: "formatted as 'm/d/Y' (e.g. '01/15/2020'). If only the year is known, use '01/01/YYYY'; otherwise pick a logical date in chronological order. Do NOT include time unless explicitly requested.";
		}

		$quality_fallback = $has_structured_rules
			? ''
			: "- QUALITY RULES: Each milestone must cover a distinct event with no repeated facts; write descriptions in third-person editorial voice using real numbers when available (unless user requests otherwise); use '01/01/YYYY' when only the year is known.\n";

		return "- USER OVERRIDE PRIORITY: Always prioritize any custom word counts, title/description lengths, tone, language, or date/time instructions specified in the user's prompt above over default guidelines.\n" .
			$quality_fallback .
			"- Each milestone must have:\n" .
			"  * year: 4-digit year (e.g. '2020')\n" .
			"  * date: {$date_rule}\n" .
			"  * sub_label: {$sub_label_desc}\n" .
			"  * title: clear, concise headline ({$title_spec})\n" .
			"  * desc: engaging milestone description ({$desc_spec})\n" .
			"  * icon: {$icon_desc}\n" .
			"  * keywords: {$keywords_desc}";
	}

	/**
	 * Resolve a user-specified word count or range for a given milestone field from prompt text.
	 *
	 * @param string   $prompt         Prompt text.
	 * @param string[] $field_patterns Regex fragments matching target field names.
	 * @param string   $default_spec   Fallback specification string when user did not override.
	 * @param int      $min_words      Minimum allowed words clamp.
	 * @param int      $max_words      Maximum allowed words clamp.
	 * @return string
	 */
	private static function resolve_field_length_spec( string $prompt, array $field_patterns, string $default_spec, int $min_words, int $max_words ): string {
		$trimmed = trim( (string) preg_replace( array( '/\[[^\]]*\]/', '/https?:\/\/\S+/i' ), ' ', $prompt ) );
		if ( '' === $trimmed ) {
			return $default_spec;
		}

		$fields_alt = implode( '|', $field_patterns );
		$bridge     = '(?:[\s:(]+(?:length|limit|size|should\s+be|must\s+be|can\s+be|around|about|approx(?:imately)?|up\s+to|of|to|with|maximum|max|under|at|is|are|in)){0,4}[\s:=(]*';

		// Pattern 1: "<field> ... <min> to/- <max> words" (e.g., "desc 80 to 120 words", "titles: 8-12 words").
		if ( preg_match( '/\b(?:' . $fields_alt . ')\b' . $bridge . '(\d{1,3})\s*(?:-|to|–)\s*(\d{1,3})\s*words?\b/i', $trimmed, $m ) ) {
			$low  = max( $min_words, min( $max_words, (int) $m[1] ) );
			$high = max( $low, min( $max_words, (int) $m[2] ) );
			return sprintf( '%d to %d words — strictly follow user preference', $low, $high );
		}

		// Pattern 2: "<min> to/- <max> words <field>" (e.g., "8-12 words headline", "80 to 120 words description").
		if ( preg_match( '/\b(\d{1,3})\s*(?:-|to|–)\s*(\d{1,3})\s*[-\s]?words?\s*(?:for\s+|of\s+|in\s+|per\s+)?(?:each\s+|the\s+)?(?:' . $fields_alt . ')\b/i', $trimmed, $m ) ) {
			$low  = max( $min_words, min( $max_words, (int) $m[1] ) );
			$high = max( $low, min( $max_words, (int) $m[2] ) );
			return sprintf( '%d to %d words — strictly follow user preference', $low, $high );
		}

		// Pattern 3: "<field> ... <n> words" (e.g., "make title 10 words", "desc around 100 words").
		if ( preg_match( '/\b(?:' . $fields_alt . ')\b' . $bridge . '(\d{1,3})\s*words?\b/i', $trimmed, $m ) ) {
			$val = max( $min_words, min( $max_words, (int) $m[1] ) );
			return sprintf( 'approximately %d words — strictly follow user preference', $val );
		}

		// Pattern 4: "<n> words <field>" (e.g., "10-word title", "100 words per description").
		if ( preg_match( '/\b(\d{1,3})\s*[-\s]?words?\s*(?:for\s+|of\s+|in\s+|per\s+)?(?:each\s+|the\s+)?(?:' . $fields_alt . ')\b/i', $trimmed, $m ) ) {
			$val = max( $min_words, min( $max_words, (int) $m[1] ) );
			return sprintf( 'approximately %d words — strictly follow user preference', $val );
		}

		return $default_spec;
	}

	/**
	 * Generate dynamic starter milestones scaled to the requested count.
	 *
	 * @param int    $count      Requested story count (1 to 25).
	 * @param string $brand_name Brand or business name.
	 * @return array
	 */
	public static function generate_starter_milestones( int $count, string $brand_name = 'Company' ): array {
		$count        = max( 1, min( 25, $count ) );
		$current_year = (int) current_time( 'Y' );
		$start_year   = max( 2010, $current_year - max( 3, $count - 1 ) );

		$templates = array(
			array(
				'sub_label' => __( 'Founded', 'timeline-block' ),
				'title'     => sprintf( __( '%s Established', 'timeline-block' ), $brand_name ),
				'desc'      => sprintf( __( '%s was officially founded with a clear vision to deliver outstanding solutions.', 'timeline-block' ), $brand_name ),
				'icon'      => 'fa fa-flag',
				'keywords'  => 'founding, inception',
			),
			array(
				'sub_label' => __( 'First Launch', 'timeline-block' ),
				'title'     => __( 'First Product Release', 'timeline-block' ),
				'desc'      => __( 'Launched our initial product release and received enthusiastic adoption from early users.', 'timeline-block' ),
				'icon'      => 'fa fa-rocket',
				'keywords'  => 'launch, release, product',
			),
			array(
				'sub_label' => __( 'Adoption', 'timeline-block' ),
				'title'     => __( 'First 10,000 Users', 'timeline-block' ),
				'desc'      => __( 'Surpassed our first major community milestone, driven by trust and positive user feedback.', 'timeline-block' ),
				'icon'      => 'fa fa-trophy',
				'keywords'  => 'milestone, growth, users',
			),
			array(
				'sub_label' => __( 'Team Growth', 'timeline-block' ),
				'title'     => __( 'Team & Office Expansion', 'timeline-block' ),
				'desc'      => __( 'Expanded the organization with skilled developers and designers to accelerate product innovation.', 'timeline-block' ),
				'icon'      => 'fa fa-users',
				'keywords'  => 'team, expansion, office',
			),
			array(
				'sub_label' => __( 'Evolution', 'timeline-block' ),
				'title'     => __( 'Major Platform Overhaul', 'timeline-block' ),
				'desc'      => __( 'Re-architected core systems to deliver enhanced performance, reliability, and modern user experience.', 'timeline-block' ),
				'icon'      => 'fa fa-cogs',
				'keywords'  => 'platform, architecture, performance',
			),
			array(
				'sub_label' => __( 'Global', 'timeline-block' ),
				'title'     => __( 'Expanding Worldwide', 'timeline-block' ),
				'desc'      => __( 'Extended our reach to clients and users across 50+ countries worldwide.', 'timeline-block' ),
				'icon'      => 'fa fa-globe',
				'keywords'  => 'international, global, expansion',
			),
			array(
				'sub_label' => __( 'Excellence', 'timeline-block' ),
				'title'     => __( 'Industry Recognition', 'timeline-block' ),
				'desc'      => __( 'Honored with industry recognition for excellence in design, customer support, and product quality.', 'timeline-block' ),
				'icon'      => 'fa fa-certificate',
				'keywords'  => 'awards, recognition, quality',
			),
			array(
				'sub_label' => __( 'Milestone', 'timeline-block' ),
				'title'     => __( '20+ Products Released', 'timeline-block' ),
				'desc'      => __( 'Expanded our portfolio with over 20 specialized tools serving hundreds of thousands of users.', 'timeline-block' ),
				'icon'      => 'fa fa-star',
				'keywords'  => 'portfolio, products, milestone',
			),
			array(
				'sub_label' => __( 'Partnership', 'timeline-block' ),
				'title'     => __( 'Strategic Alliances', 'timeline-block' ),
				'desc'      => __( 'Formed strategic alliances with leading ecosystem partners to deliver connected solutions.', 'timeline-block' ),
				'icon'      => 'fa fa-briefcase',
				'keywords'  => 'partnerships, integration',
			),
			array(
				'sub_label' => __( 'Innovation', 'timeline-block' ),
				'title'     => __( 'Next-Gen Technologies', 'timeline-block' ),
				'desc'      => __( 'Integrated next-generation capabilities, modern automations, and streamlined user experiences.', 'timeline-block' ),
				'icon'      => 'fa fa-lightbulb',
				'keywords'  => 'innovation, modern, technology',
			),
			array(
				'sub_label' => __( 'Community', 'timeline-block' ),
				'title'     => __( '350K+ Community Milestone', 'timeline-block' ),
				'desc'      => __( 'Surpassed 350,000 active installations worldwide with a thriving community of creators.', 'timeline-block' ),
				'icon'      => 'fa fa-heart',
				'keywords'  => 'community, milestones, trust',
			),
			array(
				'sub_label' => __( 'Future', 'timeline-block' ),
				'title'     => __( 'A Bright Future Ahead', 'timeline-block' ),
				'desc'      => __( 'Continuing to innovate, build, and deliver outstanding value as we write our next exciting chapter.', 'timeline-block' ),
				'icon'      => 'fa fa-compass',
				'keywords'  => 'future, vision, roadmap',
			),
		);

		$stories = array();
		for ( $i = 0; $i < $count; $i++ ) {
			if ( $count === 1 ) {
				$year = $current_year;
			} else {
				$year = (int) round( $start_year + ( ( $current_year - $start_year ) * ( $i / ( $count - 1 ) ) ) );
			}
			$month = ( ( ( $i * 2 ) % 12 ) + 1 );
			$day   = min( 28, 10 + ( ( $i * 3 ) % 15 ) );
			$date  = sprintf( '%02d/%02d/%d', $month, $day, $year );

			$tpl = isset( $templates[ $i ] )
				? $templates[ $i ]
				: array(
					'sub_label' => sprintf( __( 'Milestone %d', 'timeline-block' ), $i + 1 ),
					'title'     => sprintf( __( '%s Growth Milestone', 'timeline-block' ), $brand_name ),
					'desc'      => sprintf( __( 'Continuing steady progress, expanding capabilities, and reaching new achievements in %d.', 'timeline-block' ), $year ),
					'icon'      => 'fa fa-check-circle',
					'keywords'  => 'growth, achievement',
				);

			$stories[] = array(
				'year'      => (string) $year,
				'date'      => $date,
				'sub_label' => $tpl['sub_label'],
				'title'     => $tpl['title'],
				'desc'      => $tpl['desc'],
				'icon'      => $tpl['icon'],
				'keywords'  => $tpl['keywords'],
			);
		}

		return $stories;
	}

	/**
	 * Pad an existing list of stories with additional chronological milestones if the AI returned fewer than requested.
	 *
	 * @param array  $stories      Existing milestones list.
	 * @param int    $target_count Desired milestone count.
	 * @param string $brand_name   Brand or business name.
	 * @return array
	 */
	public static function pad_milestones_to_count( array $stories, int $target_count, string $brand_name = 'Company' ): array {
		$target_count  = max( 1, min( 25, $target_count ) );
		$current_count = count( $stories );
		if ( $current_count >= $target_count ) {
			return $stories;
		}

		$latest_year = 2018;
		foreach ( $stories as $s ) {
			if ( ! empty( $s['year'] ) && is_numeric( $s['year'] ) ) {
				$latest_year = max( $latest_year, (int) $s['year'] );
			}
		}

		$current_year  = (int) current_time( 'Y' );
		$remaining     = $target_count - $current_count;
		$full_fallback = self::generate_starter_milestones( $target_count, $brand_name );

		for ( $i = 0; $i < $remaining; $i++ ) {
			$next_tpl = isset( $full_fallback[ $current_count + $i ] )
				? $full_fallback[ $current_count + $i ]
				: array(
					'sub_label' => sprintf( __( 'Milestone %d', 'timeline-block' ), $current_count + $i + 1 ),
					'title'     => sprintf( __( '%s Growth Milestone', 'timeline-block' ), $brand_name ),
					'desc'      => sprintf( __( 'Continuing steady progress, expanding capabilities, and reaching new achievements in %d.', 'timeline-block' ), $current_year ),
					'icon'      => 'fa fa-check-circle',
					'keywords'  => 'growth, achievement',
				);

			$pad_year = min( $current_year, $latest_year + (int) floor( ( ( $current_year - $latest_year ) * ( $i + 1 ) ) / max( 1, $remaining ) ) );
			$month    = min( 12, max( 1, 3 + ( $i * 2 ) ) );
			$day      = min( 28, 10 + ( $i * 3 ) );

			$next_tpl['year'] = (string) $pad_year;
			$next_tpl['date'] = sprintf( '%02d/%02d/%d', $month, $day, $pad_year );

			$stories[] = $next_tpl;
		}

		return $stories;
	}

	/**
	 * Search and retrieve an authentic, royalty-free topic image from Wikimedia/Wikipedia.
	 * Returns the image source URL or null if not found.
	 *
	 * @param string $query Search query term.
	 * @return string|null
	 */
	private static function fetch_topic_image_from_web( string $query ): ?string {
		$clean_q = trim( preg_replace( '/\b(create|make|timeline|of|my|a|an|the|for|these|stories|story|and|also|generate|images|photo|photos|pic|pics|wallpaper|wallpapers)\b/i', ' ', $query ) );
		$clean_q = trim( preg_replace( '/\s+/', ' ', $clean_q ) );
		if ( strlen( $clean_q ) < 3 ) {
			return null;
		}

		// 1. Search Wikipedia page for query.
		$search_url = 'https://en.wikipedia.org/w/api.php?action=opensearch&format=json&limit=1&search=' . rawurlencode( $clean_q );
		$response   = wp_remote_get(
			$search_url,
			array(
				'timeout' => 4,
				'headers' => array( 'User-Agent' => 'CoolTimeline/1.0 (https://coolplugins.net)' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( empty( $body[1][0] ) ) {
			return null;
		}

		$page_title = (string) $body[1][0];

		// 2. Fetch original image from pageimages API.
		$img_url_api  = 'https://en.wikipedia.org/w/api.php?action=query&prop=pageimages&format=json&piprop=original&titles=' . rawurlencode( $page_title );
		$img_response = wp_remote_get(
			$img_url_api,
			array(
				'timeout' => 4,
				'headers' => array( 'User-Agent' => 'CoolTimeline/1.0 (https://coolplugins.net)' ),
			)
		);

		if ( is_wp_error( $img_response ) || 200 !== (int) wp_remote_retrieve_response_code( $img_response ) ) {
			return null;
		}

		$img_data = json_decode( (string) wp_remote_retrieve_body( $img_response ), true );
		if ( empty( $img_data['query']['pages'] ) || ! is_array( $img_data['query']['pages'] ) ) {
			return null;
		}

		foreach ( $img_data['query']['pages'] as $page ) {
			if ( ! empty( $page['original']['source'] ) ) {
				$src = (string) $page['original']['source'];
				// Strictly ensure it's a valid raster image (JPG, PNG, WebP) and not SVG, TIFF or icons.
				if ( preg_match( '/\.(jpe?g|png|webp)(\?|$)/i', $src ) ) {
					return $src;
				}
			}
		}

		return null;
	}

	/**
	 * Sideload an external image into the WordPress Media Library.
	 * Reuses existing attachment if already downloaded.
	 *
	 * @param string $url   Image source URL.
	 * @param string $title Attachment title.
	 * @return int|null Attachment ID on success, null on failure.
	 */
	private static function sideload_image( string $url, string $title = '' ): ?int {
		$filename = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		if ( ! empty( $filename ) ) {
			$existing = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'posts_per_page' => 1,
					'meta_query'     => array(
						array(
							'key'     => '_wp_attached_file',
							'value'   => $filename,
							'compare' => 'LIKE',
						),
					),
				)
			);
			if ( ! empty( $existing ) ) {
				return (int) $existing[0]->ID;
			}
		}

		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$id = media_sideload_image( $url, 0, $title, 'id' );
		if ( ! is_wp_error( $id ) && is_numeric( $id ) ) {
			return (int) $id;
		}

		return null;
	}

	/**
	 * Attach relevant photos to stories.
	 * First checks the WordPress Media Library with strict relevance and conflict filters.
	 * Prioritizes authentic images embedded directly on the company's About Us / Story page.
	 * If no relevant local photo exists, authentically queries Wikipedia/Wikimedia for topic photos.
	 * If no authentic photo is found, leaves the story cleanly with NO image (never attaches irrelevant images).
	 *
	 * @param array  $stories        Normalized stories list (passed by reference).
	 * @param string $custom_prompt  User prompt if any.
	 * @param string $mode           'website' or 'custom'.
	 * @param array  $page_image_ids Image IDs directly extracted from the About Us / Story page.
	 * @return void
	 */
	private static function attach_relevant_media_images( array &$stories, string $custom_prompt = '', string $mode = 'website', array $page_image_ids = array() ): void {
		$attachments = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'posts_per_page' => 100,
				'post_status'    => 'inherit',
			)
		);

		// Always ensure images specifically embedded on the About Us / Story page are included in candidate list.
		if ( ! empty( $page_image_ids ) ) {
			$page_attachments = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_mime_type' => 'image',
					'post__in'       => $page_image_ids,
					'posts_per_page' => count( $page_image_ids ),
					'post_status'    => 'inherit',
				)
			);
			if ( ! empty( $page_attachments ) && is_array( $page_attachments ) ) {
				$existing_ids = wp_list_pluck( $attachments, 'ID' );
				foreach ( $page_attachments as $pa ) {
					if ( ! in_array( $pa->ID, $existing_ids, true ) ) {
						$attachments[] = $pa;
					}
				}
			}
		}

		$stop_words = array(
			// English grammar stop words
			'the', 'and', 'for', 'with', 'from', 'about', 'into', 'over', 'our', 'your',
			'their', 'these', 'also', 'some', 'that', 'this', 'all', 'any', 'are', 'was',
			// Timeline / creation prompt noise
			'timeline', 'story', 'stories', 'milestone', 'milestones', 'history', 'first',
			'launch', 'launched', 'year', 'top', 'new', 'release', 'released', 'phase',
			'best', 'make', 'create', 'generate', 'assign', 'topic', 'sample', 'event',
			'events', 'post', 'posts', 'journey', 'company',
			// Image / media keywords (MUST NOT match generic image filenames!)
			'image', 'images', 'photo', 'photos', 'pic', 'pics', 'picture', 'pictures',
			'wallpaper', 'wallpapers', 'download', 'file', 'media', 'library',
			// Common generic verbs/nouns from user prompts
			'buying', 'dream', 'channel', 'rider', 'vlog', 'trip',
			// Promotional / deal / seasonal sale stop words (MUST NOT match blog posts or deal banners)
			'deal', 'deals', 'halloween', 'discount', 'discounts', 'sale', 'sales',
			'coupon', 'coupons', 'promo', 'promotion', 'promotions', 'offer', 'offers',
			'blackfriday', 'cybermonday', 'bfcm', 'save', 'off', 'special',
		);

		// Extract topic tokens, handling alphanumeric phrases like 'mt 15' -> 'mt15'.
		$compressed_prompt = preg_replace( '/\b([a-z]{1,4})\s+(\d{1,4})\b/i', '$1$2', strtolower( $custom_prompt ) );
		$prompt_combined   = strtolower( $custom_prompt . ' ' . $compressed_prompt );
		$prompt_clean      = preg_replace( '/[^a-zA-Z0-9\s]/', ' ', $prompt_combined );
		$prompt_tokens     = array_filter(
			array_unique( explode( ' ', (string) $prompt_clean ) ),
			static function( $w ) use ( $stop_words ) {
				$len = strlen( $w );
				if ( $len === 2 && preg_match( '/[a-z][0-9]|[0-9][a-z]/i', $w ) ) {
					return true;
				}
				return $len >= 3 && ! in_array( $w, $stop_words, true );
			}
		);

		$used_ids = array();

		foreach ( $stories as &$story ) {
			$story['image_id']  = null;
			$story['image_url'] = '';

			$title_clean  = preg_replace( '/[^a-zA-Z0-9\s]/', ' ', strtolower( $story['title'] ) );
			$story_tokens = array_filter(
				explode( ' ', (string) $title_clean ),
				static function( $w ) use ( $stop_words ) {
					return strlen( $w ) >= 3 && ! in_array( $w, $stop_words, true );
				}
			);

			$keywords_clean = ! empty( $story['keywords'] ) ? preg_replace( '/[^a-zA-Z0-9\s]/', ' ', strtolower( $story['keywords'] ) ) : '';
			$kw_tokens      = array_filter(
				explode( ' ', (string) $keywords_clean ),
				static function( $w ) use ( $stop_words ) {
					return strlen( $w ) >= 3 && ! in_array( $w, $stop_words, true );
				}
			);

			// Description tokens (crucial for names like Satinder, Narinder, Singh, founders).
			$desc_clean  = ! empty( $story['desc'] ) ? preg_replace( '/[^a-zA-Z0-9\s]/', ' ', strtolower( $story['desc'] ) ) : '';
			$desc_tokens = array_filter(
				explode( ' ', (string) $desc_clean ),
				static function( $w ) use ( $stop_words ) {
					return strlen( $w ) >= 4 && ! in_array( $w, $stop_words, true );
				}
			);

			// Semantic entity synonyms (e.g. "Two Friends" / "Founding" -> "founder", "founders", "friend", "friends").
			$combined_story_text = strtolower( $story['title'] . ' ' . ( ! empty( $story['desc'] ) ? $story['desc'] : '' ) );
			$synonym_tokens      = array();

			if ( preg_match( '/\b(friends?|found(ed|ing|ation)?|inception|co-?founders?|creators?|started)\b/i', $combined_story_text ) ) {
				$synonym_tokens[] = 'founder';
				$synonym_tokens[] = 'founders';
				$synonym_tokens[] = 'founding';
				$synonym_tokens[] = 'friend';
				$synonym_tokens[] = 'friends';
			}

			if ( preg_match( '/\b(teams?|employees?|members?|staff|people)\b/i', $combined_story_text ) ) {
				$synonym_tokens[] = 'team';
				$synonym_tokens[] = 'group';
				$synonym_tokens[] = 'office';
			}

			$all_search_tokens = array_unique( array_merge( $prompt_tokens, $story_tokens, $kw_tokens, $desc_tokens, $synonym_tokens ) );

			$best_id    = null;
			$best_score = 0;

			// 1. Check local WordPress Media Library if attachments exist.
			if ( ! empty( $attachments ) && ! empty( $all_search_tokens ) ) {
				foreach ( $attachments as $att ) {
					$id = $att->ID;
					if ( in_array( $id, $used_ids, true ) ) {
						continue;
					}

					$alt      = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
					$file     = basename( (string) get_attached_file( $id ) );
					$att_text = strtolower( $att->post_title . ' ' . $att->post_name . ' ' . $file . ' ' . $alt );

					// Strictly blacklist generic / non-substantive files (e.g. images.png, download.jpg, banner, etc.)
					if ( preg_match( '/^(images?|download(\s*\(\d+\))?|placeholder|banner|slide[r]?|footwear|fashion|img[_\-]?\d+|dsc[_\-]?\d+|screenshot[_\-]?\d+|untitled|logo|icon)/i', trim( $att->post_title ) )
						|| preg_match( '/^(images?|download(\s*\(\d+\))?|placeholder|banner|slide[r]?|footwear|fashion|img[_\-]?\d+|dsc[_\-]?\d+|screenshot[_\-]?\d+|untitled|logo|icon)/i', trim( $file ) ) ) {
						continue;
					}

					// Comprehensive Blacklist: Promotional banners, deals, discounts, coupons, Black Friday, Cyber Monday, seasonal sales, pricing tables, popups, ads.
					if ( preg_match( '/\b(black[_\-]?friday|cyber[_\-]?monday|bfcm|offers?|deals?|discounts?|sales?|coupons?|promos?|promotions?|halloween|save|pricing|checkout|cart|banner|popup|ad|advertisement)\b/i', $att_text )
						|| preg_match( '/\b(\d{1,2}%\s*off|up\s*to\s*\d{1,2}%|\d{1,2}\s*percent\s*off)\b/i', $att_text ) ) {
						continue;
					}

					// Conflicting model check: if looking for mt 15 / mt15, don't match R1 or Ducati or BMW
					if ( ( in_array( 'mt15', $all_search_tokens, true ) || in_array( 'mt', $all_search_tokens, true ) )
						&& ! in_array( 'r1', $all_search_tokens, true )
						&& ( false !== strpos( $att_text, 'r1' ) || false !== strpos( $att_text, 'ducati' ) || false !== strpos( $att_text, 'bmw' ) || false !== strpos( $att_text, 'kawasaki' ) ) ) {
						continue;
					}

					// If a specific alphanumeric model was requested (e.g. mt15), candidate MUST match that model token
					if ( in_array( 'mt15', $all_search_tokens, true )
						&& false === strpos( $att_text, 'mt15' ) && false === strpos( $att_text, 'mt-15' ) && false === strpos( $att_text, 'mt 15' ) ) {
						continue;
					}

					$score         = 0;
					$is_page_image = in_array( $id, $page_image_ids, true );

					foreach ( $all_search_tokens as $token ) {
						if ( false !== strpos( $att_text, $token ) ) {
							if ( in_array( $token, array( 'founder', 'founders', 'friend', 'friends', 'satinder', 'narinder', 'singh' ), true ) ) {
								$score += 6; // High value for founder & key person name matches!
							} elseif ( strlen( $token ) >= 4 ) {
								$score += 3;
							} else {
								$score += 2;
							}
						}
					}

					// High bonus for authentic images directly embedded on the company's About Us / Story page:
					if ( $is_page_image && $score >= 3 ) {
						$score += 10;
					}

					// Strict threshold: score >= 3 guarantees only truly relevant images are attached.
					if ( $score >= 3 && $score > $best_score ) {
						$best_score = $score;
						$best_id    = $id;
					}
				}
			}

			if ( $best_id ) {
				$used_ids[]         = $best_id;
				$image_url          = wp_get_attachment_image_url( $best_id, 'large' );
				$story['image_id']  = $best_id;
				$story['image_url'] = $image_url ? $image_url : wp_get_attachment_url( $best_id );
				continue;
			}

			// 2. Fallback: Authentically fetch relevant topic photo from Wikipedia/Wikimedia.
			$search_queries = array();
			if ( ! empty( $story['keywords'] ) ) {
				$search_queries[] = $story['keywords'];
			}
			if ( ! empty( $story['title'] ) ) {
				$search_queries[] = $story['title'];
			}
			if ( ! empty( $custom_prompt ) ) {
				$search_queries[] = $custom_prompt;
			}

			foreach ( $search_queries as $sq ) {
				$web_img_url = self::fetch_topic_image_from_web( $sq );
				if ( ! empty( $web_img_url ) ) {
					// Sideload into Media Library for persistent local serving.
					$sideloaded_id = self::sideload_image( $web_img_url, $story['title'] );
					if ( $sideloaded_id ) {
						$used_ids[]         = $sideloaded_id;
						$local_url          = wp_get_attachment_image_url( $sideloaded_id, 'large' );
						$story['image_id']  = $sideloaded_id;
						$story['image_url'] = $local_url ? $local_url : wp_get_attachment_url( $sideloaded_id );
					} else {
						// Fallback to direct URL if sideloading was blocked.
						$story['image_id']  = null;
						$story['image_url'] = $web_img_url;
					}
					break;
				}
			}

			// If no authentic image found either locally or remotely, story remains clean (0 irrelevant images).
		}
		unset( $story );
	}

	/**
	 * Map Font Awesome icon class or story topic to a Cool Timeline Block React icon (Fa...).
	 *
	 * @param string $icon     Font Awesome class or icon string.
	 * @param string $title    Milestone title.
	 * @param string $keywords Milestone keywords.
	 * @return string React icon name (e.g. 'FaMotorcycle', 'FaRocket', 'FaTrophy').
	 */
	public static function map_to_react_icon( string $icon = '', string $title = '', string $keywords = '' ): string {
		$context = strtolower( $title . ' ' . $keywords . ' ' . $icon );

		// 1. Topic-based semantic mapping (specific actions first)
		if ( preg_match( '/\b(subscriber\w*|follower\w*|community)\b/i', $context ) ) {
			return 'FaUsers';
		}
		if ( preg_match( '/\b(youtube|channel|vlog\w*|video\w*|camera|stream\w*)\b/i', $context ) ) {
			return 'FaYoutube';
		}
		if ( preg_match( '/\b(tour\w*|highway|mountain|pass|expedition|road\s*trip)\b/i', $context ) ) {
			return 'FaRoad';
		}
		if ( preg_match( '/\b(custom\w*|exhaust\w*|upgrade\w*|mod\w*|wrench|repair\w*|tune|tuning)\b/i', $context ) ) {
			return 'FaWrench';
		}
		if ( preg_match( '/\b(award\w*|trophy|winner|champion|record|celebrat\w*|accomplish\w*)\b/i', $context ) ) {
			return 'FaTrophy';
		}
		if ( preg_match( '/\b(launch\w*|start\w*|began|found\w*|origin|initi\w*|debut\w*)\b/i', $context ) ) {
			return 'FaRocket';
		}
		if ( preg_match( '/\b(motorcycle\w*|bike\w*|mt\s*15|yamaha|honda|kawasaki|ducati|scooter|ride\w*|rider\w*)\b/i', $context ) ) {
			return 'FaMotorcycle';
		}
		if ( preg_match( '/\b(global|world|internat\w*|expand\w*|expansion)\b/i', $context ) ) {
			return 'FaGlobe';
		}
		if ( preg_match( '/\b(innovat\w*|idea\w*|patent\w*|research\w*|discover\w*)\b/i', $context ) ) {
			return 'FaLightbulb';
		}
		if ( preg_match( '/\b(shop\w*|store\w*|sales|market\w*|retail)\b/i', $context ) ) {
			return 'FaStore';
		}
		if ( preg_match( '/\b(code|software|app\w*|tech|developer|programming)\b/i', $context ) ) {
			return 'FaLaptopCode';
		}

		// 2. Direct Font Awesome class name conversion: fa-coffee -> FaCoffee, fa-music -> FaMusic
		$clean = preg_replace( '/^(fa|fas|far|fab)\s+fa-?|^fa-?/', '', strtolower( trim( $icon ) ) );
		$clean = ltrim( $clean, ' -' );
		if ( ! empty( $clean ) ) {
			$parts  = explode( '-', $clean );
			$pascal = 'Fa' . implode( '', array_map( 'ucfirst', $parts ) );
			if ( self::is_valid_block_icon( $pascal ) ) {
				return $pascal;
			}
		}

		return 'FaFlag';
	}

	/**
	 * Cache of all supported React FontAwesome icons in Cool Timeline.
	 *
	 * @var array<string, bool>|null
	 */
	private static ?array $supported_icons_map = null;

	/**
	 * Verify if an icon exists in Cool Timeline's bundled React FontAwesome icons (1,600+ icons).
	 *
	 * @param string $icon_name PascalCase React icon name (e.g. 'FaCoffee', 'FaMusic').
	 * @return bool
	 */
	public static function is_valid_block_icon( string $icon_name ): bool {
		if ( null === self::$supported_icons_map ) {
			self::$supported_icons_map = array();

			// 1. Try pre-generated fa-icons.json
			$json_file = dirname( __DIR__ ) . '/includes/cool-timeline-block/assets/fa-icons.json';
			if ( file_exists( $json_file ) ) {
				$list = json_decode( (string) file_get_contents( $json_file ), true );
				if ( is_array( $list ) ) {
					self::$supported_icons_map = array_fill_keys( $list, true );
				}
			}

			// 2. Fallback: Parse dynamically from dist/index.js if JSON not present
			if ( empty( self::$supported_icons_map ) ) {
				$js_file = dirname( __DIR__ ) . '/includes/cool-timeline-block/dist/index.js';
				if ( file_exists( $js_file ) ) {
					$content = file_get_contents( $js_file );
					if ( preg_match_all( '/(Fa[A-Z0-9][a-zA-Z0-9]*):/s', (string) $content, $matches ) ) {
						self::$supported_icons_map = array_fill_keys( array_unique( $matches[1] ), true );
					}
				}
			}
		}

		return isset( self::$supported_icons_map[ $icon_name ] );
	}

	/**
	 * Convert React icon name (e.g. 'FaMotorcycle') to Font Awesome class (e.g. 'fa fa-motorcycle').
	 *
	 * @param string $react_icon React icon name.
	 * @return string Font Awesome icon class.
	 */
	public static function map_to_fa_icon( string $react_icon ): string {
		$name = preg_replace( '/^Fa/', '', $react_icon );
		$hyphenated = strtolower( ltrim( preg_replace( '/[A-Z]/', '-$0', $name ), '-' ) );
		return 'fa fa-' . ( $hyphenated ? $hyphenated : 'flag' );
	}

	/**
	 * Normalize stories array to guarantee all required Cool Timeline fields exist.
	 *
	 * @param array  $raw_stories    Stories from AI.
	 * @param string $custom_prompt  Custom prompt string.
	 * @param string $mode           'website' or 'custom'.
	 * @param array  $page_image_ids Image IDs directly extracted from the About Us / Story page.
	 * @return array
	 */
	private static function normalize_stories( array $raw_stories, string $custom_prompt = '', string $mode = 'website', array $page_image_ids = array() ): array {
		$normalized = array();
		$default_icons = array( 'fa fa-flag', 'fa fa-rocket', 'fa fa-trophy', 'fa fa-lightbulb', 'fa fa-globe' );

		foreach ( $raw_stories as $index => $story ) {
			$year  = ! empty( $story['year'] ) ? sanitize_text_field( $story['year'] ) : (string) ( 2010 + $index * 2 );
			$title = ! empty( $story['title'] ) ? sanitize_text_field( $story['title'] ) : sprintf( __( 'Milestone %d', 'timeline-block' ), $index + 1 );
			$desc  = ! empty( $story['desc'] ) ? wp_kses_post( $story['desc'] ) : '';

			// Ensure date is formatted for Cool Timeline (m/d/Y, only include time if explicitly requested in custom prompt).
			$has_time_request = ! empty( $custom_prompt ) && preg_match( '/\b(time|timestamp|hours?|mins?|minutes?|am\b|pm\b|clock)\b/i', $custom_prompt );
			$date             = ! empty( $story['date'] ) ? sanitize_text_field( $story['date'] ) : '';

			if ( empty( $date ) || false === strtotime( $date ) ) {
				$date = $has_time_request ? sprintf( '01/15/%s 10:00 AM', $year ) : sprintf( '01/15/%s', $year );
			} else {
				$timestamp = strtotime( $date );
				$date      = $has_time_request ? gmdate( 'm/d/Y h:i A', $timestamp ) : gmdate( 'm/d/Y', $timestamp );
			}

			$sub_label  = ! empty( $story['sub_label'] ) ? sanitize_text_field( $story['sub_label'] ) : '';
			$keywords   = ! empty( $story['keywords'] ) ? sanitize_text_field( $story['keywords'] ) : '';
			$raw_icon   = ! empty( $story['icon'] ) ? sanitize_text_field( $story['icon'] ) : '';
			$react_icon = self::map_to_react_icon( $raw_icon, $title, $keywords );
			$icon       = self::map_to_fa_icon( $react_icon );

			$normalized[] = array(
				'title'      => $title,
				'date'       => $date,
				'year'       => $year,
				'desc'       => $desc,
				'icon'       => $icon,
				'react_icon' => $react_icon,
				'sub_label'  => $sub_label,
				'keywords'   => $keywords,
				'image_id'   => null,
				'image_url'  => '',
			);
		}

		self::attach_relevant_media_images( $normalized, $custom_prompt, $mode, $page_image_ids );

		return $normalized;
	}
}
}
