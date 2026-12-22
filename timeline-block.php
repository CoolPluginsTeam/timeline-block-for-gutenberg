<?php
/**
 * Plugin Name:Timeline Block
 * Plugin URI:https://cooltimeline.com
 * Description:Responsive timeline block for Gutenberg editor.
 * Version:2.0.1
 * Author:Cool Plugins
 * Author URI:https://coolplugins.net/?utm_source=tbg_plugin&utm_medium=inside&utm_campaign=author_page&utm_content=plugins_list
 * License:GPLv2 or later
 * License URI:https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:timeline-block
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

if ( ! defined( 'CTLB_V' ) ) {
	define( 'CTLB_V', '2.0.1' );
}
define( 'Timeline_Block_File', __FILE__ );
define( 'Timeline_Block_Url', plugin_dir_url( Timeline_Block_File ) );
define( 'Timeline_Block_Dir', plugin_dir_path( __FILE__ ) );
if ( ! defined( 'CTLB_FEEDBACK_API' ) ) {
	define( 'CTLB_FEEDBACK_API', 'https://feedback.coolplugins.net/' );
}
if ( ! defined( 'Timeline_Block_Version' ) ) {
	define( 'Timeline_Block_Version', '2.0.0' );
}
// First install on this version or newer gets the new design; older installs see the migrate notice.
if ( ! defined( 'CTLB_DESIGN_REFRESH_VERSION' ) ) {
	define( 'CTLB_DESIGN_REFRESH_VERSION', '2.0.0' );
}
if ( ! defined( 'CTLB_CPFM_ID' ) ) {
	define( 'CTLB_CPFM_ID', 'timeline-block' );
}

// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

/**
 * This class is responsible for registering all block assets, making them available for enqueueing through the block editor in the appropriate context.
 * For more information on applying styles with stylesheets in the block editor, refer to the following resource:
 * @see https://developer.wordpress.org/block-editor/tutorials/block-tutorial/applying-styles-with-stylesheets/
 */
if ( ! class_exists( 'CoolTimelineBlock' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
	final class CoolTimelineBlock {


		

		/**
		 * This property holds the unique instance of the plugin.
		 */
		private static $instance;

		/**
		 * This method retrieves an instance of our plugin.
		 * It ensures that only one instance of the plugin is created, adhering to the singleton pattern.
		 */
		public static function get_instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/** Constructor */
		public function __construct() {
			// This section sets up the plugin object by hooking into the 'plugins_loaded' action to include required files.
			add_action( 'plugins_loaded', array( $this, 'ctlb_include_files' ) );

			// Load plugin textdomain
			add_action('init', array($this, 'ctlb_load_plugin_textdomain'));
			// Translated CPFM copy must wait for init (WP 6.7+ JIT textdomain).
			add_action( 'init', array( $this, 'ctlb_register_cpfm_notices' ) );
			register_activation_hook( __FILE__, array( $this, 'ctlb_plugin_activate' ));
			register_deactivation_hook( __FILE__, array( $this, 'ctlb_plugin_deactivate' ) );

			if ( is_admin() && $this->ctlb_should_load_onboarding() ) {
				add_action( 'enqueue_block_editor_assets', array( $this, 'ctlb_enqueue_onboarding_inserter' ) );
			}

			if ( is_admin() ) {
				// Must run before CPFM_Welcome_Notice::cpfm_handle_dismiss (admin_init, 10).
				add_action( 'admin_init', array( $this, 'ctlb_handle_design_upgrade' ), 5 );
			}
		}

		/**
		 * Whether Timeline Block onboarding should load.
		 *
		 * Skip when Cool Timeline (free) is active — it provides its own onboarding.
		 *
		 * @return bool
		 */
		private function ctlb_should_load_onboarding() {
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			return ! is_plugin_active( 'cool-timeline/cooltimeline.php' );
		}

		/**
		 * Initialize plugin options
		 * Note: load_plugin_textdomain() is not needed for WordPress.org hosted plugins
		 * as translations are automatically loaded since WordPress 4.6
		 */
		public function ctlb_load_plugin_textdomain() {
			$this->ctlb_ensure_install_options();
		}

		/**
		 * Set first-install tracking options once (idempotent).
		 *
		 * @return void
		 */
		private function ctlb_ensure_install_options() {
			if ( ! get_option( 'ctlb-initial-save-version' ) ) {
				// Sites that ran a release older than this option already have timelines; keep their legacy design.
				if ( $this->ctlb_has_existing_timelines() ) {
					add_option( 'ctlb_keep_legacy_design', 'yes' );
				}
				add_option( 'ctlb-initial-save-version', Timeline_Block_Version );
			}
			if ( ! get_option( 'ctlb-install-date' ) ) {
				add_option( 'ctlb-install-date', gmdate( 'Y-m-d H:i:s' ) );
			}
			// update_option( 'ctlb-install-date', gmdate( 'Y-m-d H:i:s' ) );
		}

		/**
		 * Whether any post already contains a Timeline Block.
		 *
		 * @return bool
		 */
		private function ctlb_has_existing_timelines() {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time check while seeding install options.
			$post_id = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s LIMIT 1",
					'%' . $wpdb->esc_like( '<!-- wp:cp-timeline/content-timeline-block' ) . '%'
				)
			);

			return ! empty( $post_id );
		}

		/**
		 * Save the new-design opt-in when an admin clicks "Yes, Upgrade Design" in the welcome notice.
		 *
		 * @return void
		 */
		public function ctlb_handle_design_upgrade() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce checked below once the request is ours.
			if ( empty( $_GET['cpfm-welcome'] ) || empty( $_GET['ctlb_upgrade_design'] ) ) {
				return;
			}
			if ( CTLB_CPFM_ID !== sanitize_key( wp_unslash( $_GET['cpfm-welcome'] ) ) ) {
				return;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			check_admin_referer( 'cpfm_welcome_' . CTLB_CPFM_ID );

			update_option( 'ctlb_migrate_new_design', 'yes' );
			update_option( 'ctlb_v2_welcome', 'done' );

			$referer = wp_get_referer();
			wp_safe_redirect( $referer ? $referer : admin_url( 'plugins.php' ) );
			exit;
		}

		public function ctlb_plugin_activate() {
			$is_new_user = false === get_option( 'ctlb-install-date' );

			if ( $is_new_user && $this->ctlb_should_load_onboarding() ) {
				update_option( 'ctlb_is_new_user', 'yes' );
				set_transient( 'ctlb_activation_redirect', 1, 5 * MINUTE_IN_SECONDS );
			}

			$this->ctlb_ensure_install_options();
		}

		public function ctlb_plugin_deactivate() {
			wp_clear_scheduled_hook( 'ctlb_extra_data_update' );
		}


		/**
		 * This method includes all the necessary files for the plugin to function.
		 * It loads files for the Gutenberg block, the Cool Timeline Block source, and admin feedback functionality.
		 */
		public function ctlb_include_files() {
			$name = 'Timeline Block';
			require Timeline_Block_Dir . 'includes/cool-timeline-block/src/init.php'; // Includes the Cool Timeline Block source initialization file.

			require_once Timeline_Block_Dir . 'admin/cpfm-feedback/class-cpfm-loader.php';
			CPFM_Loader::load();
			if ( class_exists( 'CPFM_Usage_Cron' ) ) {
				CPFM_Usage_Cron::cpfm_register(
					array(
						'id'                      => 'ctlb',
						'plugin_name'             => $name,
						'version'                 => CTLB_V,
						'api'                     => CTLB_FEEDBACK_API,
						'cron_hook'               => 'ctlb_extra_data_update',
						'consent_master_option'   => 'cpfm_opt_in_choice_cool-timeline',
						'consent_override_option' => 'ctlb-cpfm-data-sharing',
						'install_date_option'     => 'ctlb-install-date',
						'initial_version_option'  => 'ctlb-initial-save-version',
						'onboarding_data'         => 'ctlb_onboarding_telemetry',
						'site_key'                => '31',
					)
				);
				$usage_override = get_option( 'ctlb-cpfm-data-sharing' );
				if ( 'yes' === $usage_override || ( false === $usage_override && 'yes' === get_option( 'cpfm_opt_in_choice_cool-timeline' ) ) ) {
					CPFM_Usage_Cron::cpfm_schedule_event( 'ctlb_extra_data_update' );
				}
			}
			add_action(
				'cpfm_after_opt_in_timeline_block',
				static function () {
					update_option( 'ctlb-cpfm-data-sharing', 'yes' );
					if ( class_exists( 'CPFM_Usage_Cron' ) ) {
						CPFM_Usage_Cron::cpfm_schedule_event( 'ctlb_extra_data_update' );
					}
				}
			);
			add_action(
				'cpfm_after_opt_out_timeline_block',
				static function () {
					update_option( 'ctlb-cpfm-data-sharing', 'no' );
					wp_clear_scheduled_hook( 'ctlb_extra_data_update' );
				}
			);

			if ( is_admin() ) { // Checks if the current request is for an administrative interface page.
				$pluginpath = plugin_basename( __FILE__ );
				add_filter( "plugin_action_links_$pluginpath", array( $this, 'ctlb_settings_link' ) );

				if ( $this->ctlb_should_load_onboarding() ) {
					if ( ! class_exists( 'CTL_AI_Connector' ) && file_exists( Timeline_Block_Dir . 'includes/class-ctl-ai-connector.php' ) ) {
						require_once Timeline_Block_Dir . 'includes/class-ctl-ai-connector.php';
					}
					require_once Timeline_Block_Dir . 'admin/ctlb-timeline-header.php';
					require_once Timeline_Block_Dir . 'admin/cp-onboarding/loader.php';
					cpo_onboarding_register( '1.1.6', Timeline_Block_Dir . 'admin/cp-onboarding' );

					// after_setup_theme is before init; delay until after WP Connectors keys wire at init:20.
					add_action(
						'cpo_onboarding_loaded',
						static function () {
							add_action(
								'init',
								static function () {
									require_once Timeline_Block_Dir . 'admin/cp-onboarding/onboarding-config.php';
								},
								25
							);
						}
					);

					add_action( 'admin_init', array( $this, 'ctlb_maybe_redirect_to_onboarding' ) );
				}
			}
		}

		/**
		 * Register translated CPFM notices after init (same pattern as Cool Timeline).
		 *
		 * @return void
		 */
		public function ctlb_register_cpfm_notices() {
			if ( ! is_admin() ) {
				return;
			}

			static $registered = false;
			if ( $registered ) {
				return;
			}
			$registered = true;

			$name = 'Timeline Block';

			if ( class_exists( 'CPFM_Welcome_Notice' ) && function_exists( 'ctlb_is_new_design' ) && ! ctlb_is_new_design() ) {
				add_option( 'ctlb_v2_welcome', 'show' );

				CPFM_Welcome_Notice::cpfm_register(
					array(
						'id'           => CTLB_CPFM_ID,
						'option'       => 'ctlb_v2_welcome',
						// Must be a screen every admin can open, or WP dies before admin_init runs the upgrade handler.
						'settings_url' => admin_url( 'plugins.php?ctlb_upgrade_design=1' ),
						'screens'      => array(
							'dashboard',
							'plugins',
							'toplevel_page_cool-plugins-timeline-addon',
							'timeline-addons_page_ctl-getting-started',
							'settings_page_ctlb-getting-started',
							),
							// Getting Started prunes admin_notices. Render inside the
							// header slot instead, and keep the notice from being moved.
							'inline_screens' => array(
								'settings_page_ctlb-getting-started',
							),
						'i18n'         => array(
							/* translators: %s: design refresh version number. */
							'headline'    => sprintf( __( 'Timeline Block %s – Major Design Enhancement!', 'timeline-block' ), CTLB_DESIGN_REFRESH_VERSION ),
							'body'        => __( 'Would you like to upgrade your existing timelines to the new design?', 'timeline-block' ),
							'cta'         => __( 'Yes, Upgrade Design', 'timeline-block' ),
							'dismiss'     => __( 'No, Keep Current Design', 'timeline-block' ),
							'close_label' => __( 'Close', 'timeline-block' ),
						),
					)
				);
			}

			add_action(
				'cpfm_register_notice',
				static function () {
					if ( ! class_exists( 'CPFM_Feedback_Notice' ) || ! current_user_can( 'manage_options' ) ) {
						return;
					}

					CPFM_Feedback_Notice::cpfm_register_notice(
						'cool-timeline',
						array(
							'plugin_name'    => 'timeline_block',
							'title'          => __( 'Timeline Plugins by Cool Plugins', 'timeline-block' ),
							'message'        => __( 'Help us make this plugin more compatible with your site by sharing non-sensitive site data.', 'timeline-block' ),
							'pages'          => array(
								'ctlb-getting-started',
								'timeline-addons_page_ctl-getting-started',
							),
							'always_show_on' => array( 'ctlb-getting-started' ),
							'i18n'           => array(
								'panel_title'         => __( 'Help Improve Plugins', 'timeline-block' ),
								'more_info'           => __( 'More info', 'timeline-block' ),
								'consent_intro'       => __( 'Opt in to share basic site information that helps us improve compatibility and features. We will collect:', 'timeline-block' ),
								'consent_item_site'   => __( 'Your website home URL and WordPress admin email.', 'timeline-block' ),
								'consent_item_compat' => __( 'The active plugins and themes list, PHP, MySQL and WordPress versions, memory limit, multisite status, and site language.', 'timeline-block' ),
								'consent_link'        => __( 'Click here', 'timeline-block' ),
								'yes_label'           => __( "Yes, it's OK", 'timeline-block' ),
								'no_label'            => __( 'No, Thanks', 'timeline-block' ),
							),
						)
					);
				}
			);

			if ( class_exists( 'CPFM_Deactivation_Feedback' ) ) {
				CPFM_Deactivation_Feedback::cpfm_register(
					array(
						'id'                     => 'ctlb',
						'slug'                   => 'timeline-block',
						'plugin_name'            => $name,
						'version'                => CTLB_V,
						'api'                    => CTLB_FEEDBACK_API,
						'site_key'               => '31',
						'install_date_option'    => 'ctlb-install-date',
						'initial_version_option' => 'ctlb-initial-save-version',
						'onboarding_data'        => 'ctlb_onboarding_telemetry',
						'reasons'                => array(
							'not_working'  => array(
								'title'       => __( "The plugin isn't working", 'timeline-block' ),
								'placeholder' => __( 'Which problem did you run into? We read every reply.', 'timeline-block' ),
							),
							'not_expected' => array(
								'title'       => __( "It didn't do what I expected", 'timeline-block' ),
								'placeholder' => __( 'What were you hoping it would do?', 'timeline-block' ),
							),
							'found_better' => array(
								'title'       => __( 'I found a better plugin', 'timeline-block' ),
								'placeholder' => __( 'Mind sharing which one?', 'timeline-block' ),
							),
							'temporary'    => array(
								'title'       => __( "It's a temporary deactivation", 'timeline-block' ),
								'placeholder' => '',
							),
							'other'        => array(
								'title'       => __( 'Another reason', 'timeline-block' ),
								'placeholder' => __( 'Please tell us more', 'timeline-block' ),
							),
						),
						'i18n'                   => array(
							'title'           => __( 'Before you go...', 'timeline-block' ),
							/* translators: %s: plugin name (bold). */
							'intro'           => __( 'What made you deactivate %s? Your answer helps us fix it.', 'timeline-block' ),
							'submit'          => __( 'Submit & Deactivate', 'timeline-block' ),
							'skip'            => __( 'Skip & Deactivate', 'timeline-block' ),
							'deactivating'    => __( 'Deactivating...', 'timeline-block' ),
							'pick_reason'     => __( 'Please choose a reason.', 'timeline-block' ),
							'close_label'     => __( 'Close', 'timeline-block' ),
							/* translators: %s: company name. */
							'byline'          => __( 'A plugin by %s', 'timeline-block' ),
							'consent'         => __( 'Submitting shares your reason plus your site URL, admin email and basic environment details (PHP, WordPress, active plugins). Skip & Deactivate sends nothing.', 'timeline-block' ),
						),
					)
				);
			}

			if ( class_exists( 'CPFM_Review' ) ) {
				CPFM_Review::cpfm_register(
					array(
						'id'          => 'timeline-block',
						'name'        => $name,
						'plugin_file' => Timeline_Block_File,
						'review_url'  => 'https://wordpress.org/support/plugin/timeline-block/reviews/#new-post',
						'capability'  => 'activate_plugins',
						'quiet_days'  => 1,
						'own_screens' => array( 'timeline-addons_page_ctl-getting-started' ),
						'trigger'     => array(
							'type'  => 'install_age',
							'hours' => 24,
						),
						'notice'      => array(
							'enabled'        => true,
							'template'       => 'two_step',
							'screens'        => array(
								'plugins',
								'timeline-addons_page_ctl-getting-started',
								'timeline-addons_page_cool_timeline_settings',
								'toplevel_page_cool-plugins-timeline-addon',
							),
							'inline_screens' => array( 'timeline-addons_page_ctl-getting-started' ),
						),
						'row'         => array( 'enabled' => true ),
						'legacy'      => array(
							'done_options'    => array(
								'cool-timelne-ratingDiv'     => 'yes',
								'cool-timelne_review_prompt' => array( 'yes', 'done', 'dismissed' ),
								'cool-timelne_review_shown'  => array( 'yes', 'done', 'dismissed' ),
							),
							'done_user_meta'  => array(
								'eca_review_dismissed' => array( 'in_key' => 'countdown' ),
							),
							'install_dates'   => array( 'cool-timelne-installDate', 'ctl-install-date' ),
							'mirror_write'    => array( 'cool-timelne-ratingDiv' => 'yes' ),
						),
						'i18n'        => array(
							'like_question' => sprintf(
								/* translators: %s: plugin name. */
								__( 'Do you like the %s plugin?', 'timeline-block' ),
								$name
							),
							'yes_button'    => __( 'Yes, I like it', 'timeline-block' ),
							'dismiss_link'  => __( 'Not good, dismiss', 'timeline-block' ),
							'later_link'    => __( 'Ask me later', 'timeline-block' ),
							'thanks_line'   => __( 'That is great to hear! A quick review on WordPress.org would really help us.', 'timeline-block' ),
							'submit_button' => __( 'Submit review', 'timeline-block' ),
							'no_link'       => __( 'I do not like it, dismiss', 'timeline-block' ),
							'row_question'  => __( 'Do you like this plugin?', 'timeline-block' ),
							'inline_title'  => sprintf(
								/* translators: %s: plugin name. */
								__( 'Enjoying %s?', 'timeline-block' ),
								$name
							),
							'inline_text'   => __( 'A short review helps other event organisers find it.', 'timeline-block' ),
							'close_label'   => __( 'Close', 'timeline-block' ),
						),
					)
				);
			}
		}

		/**
		 * Redirect to onboarding after first activation.
		 *
		 * @return void
		 */
		public function ctlb_maybe_redirect_to_onboarding() {
			if ( ! get_transient( 'ctlb_activation_redirect' ) ) {
				return;
			}

			delete_transient( 'ctlb_activation_redirect' );

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only bulk activation check.
			if ( isset( $_GET['activate-multi'] ) ) {
				return;
			}

			wp_safe_redirect( admin_url( 'admin.php?page=ctlb-getting-started&mode=onboarding' ) );
			exit;
		}

		/**
		 * Enqueue block inserter helper for onboarding deep links.
		 *
		 * @return void
		 */
		public function ctlb_enqueue_onboarding_inserter() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
			$legacy = isset( $_GET['action'] ) && 'filter-ctlb-blocks' === sanitize_key( wp_unslash( $_GET['action'] ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
			$insert = isset( $_GET['ctlb_insert_block'] ) && '1' === $_GET['ctlb_insert_block'];

			if ( ! $legacy && ! $insert ) {
				return;
			}

			if ( $insert ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
				$nonce = isset( $_GET['ctlb_insert_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['ctlb_insert_nonce'] ) ) : '';
				if ( ! wp_verify_nonce( $nonce, 'ctlb_insert_block' ) ) {
					return;
				}
			}

			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || ! $screen->is_block_editor() ) {
				return;
			}

			$inserter_file = Timeline_Block_Dir . 'admin/cp-onboarding/assets/inserter.js';
			$inserter_ver  = file_exists( $inserter_file ) ? Timeline_Block_Version . '.' . (string) filemtime( $inserter_file ) : Timeline_Block_Version;

			wp_enqueue_script(
				'ctlb-block-inserter',
				Timeline_Block_Url . 'admin/cp-onboarding/assets/inserter.js',
				array( 'wp-dom-ready', 'wp-blocks', 'wp-data', 'wp-editor', 'wp-block-editor' ),
				$inserter_ver,
				true
			);

			// Pass AI stories to inserter.js if available for native Gutenberg insertion.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
			if ( $post_id && current_user_can( 'edit_post', $post_id ) ) {
				$ai_stories       = get_post_meta( $post_id, '_ctlb_ai_stories', true );
				$replace_existing = get_post_meta( $post_id, '_ctlb_ai_replace_existing', true );
				if ( ! empty( $ai_stories ) && is_array( $ai_stories ) ) {
					wp_localize_script(
						'ctlb-block-inserter',
						'ctlbAiData',
						array(
							'stories'         => $ai_stories,
							'replaceExisting' => ! empty( $replace_existing ),
						)
					);
					delete_post_meta( $post_id, '_ctlb_ai_stories' );
					delete_post_meta( $post_id, '_ctlb_ai_replace_existing' );
				}
			}
		}

		public function ctlb_settings_link( $links ) {
			if ( $this->ctlb_should_load_onboarding() ) {
				// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Plugin text domain is timeline-block.
				$links[] = '<a href="admin.php?page=ctlb-getting-started&mode=onboarding">' . esc_html__( 'Getting Started', 'timeline-block' ) . '</a>';
			}

			$links[] = '<a style="font-weight:bold; color:#852636;" href="https://cooltimeline.com/plugin/timeline-block-pro-for-gutenberg/?utm_source=tbg_plugin&utm_medium=inside&utm_campaign=get_pro&utm_content=plugins_list#pricing">Get Pro</a>';

			return $links;
		}

	}
}
CoolTimelineBlock::get_instance();
