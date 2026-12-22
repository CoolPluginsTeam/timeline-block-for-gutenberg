<?php
// phpcs:disable WordPress.WP.I18n.TextDomainMismatch,WordPress.NamingConventions.PrefixAllGlobals -- Shared framework view uses runtime text domains and legacy cpo_* identifiers.
/**
 * Shared onboarding page view.
 *
 * Rendered for every plugin/edition. Reads everything from $config; contains
 * no plugin-specific copy, slugs or URLs. CSS classes use the shared `cpo-`
 * prefix; brand colors are injected as CSS variables by the framework.
 *
 * Available vars:
 *   @var \CoolPlugins\Onboarding\Config         $config
 *   @var \CoolPlugins\Onboarding\Telemetry|null $telemetry
 *
 * @package CoolPlugins\Onboarding
 */

namespace CoolPlugins\Onboarding;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cpo_methods = $config->visible_methods();
$cpo_first   = $config->default_method_key( $cpo_methods );
$cpo_links   = $config->links();
$cpo_mode    = isset( $mode ) ? $mode : 'dashboard';

// Allowed HTML for a method's raw `content` field (post context strips <button>).
$cpo_content_allowed = array(
	'div'    => array( 'class' => true ),
	'h2'     => array( 'class' => true ),
	'h3'     => array( 'class' => true ),
	'p'      => array( 'class' => true ),
	'span'   => array( 'class' => true ),
	'strong' => array(),
	'em'     => array(),
	'ul'     => array( 'class' => true ),
	'ol'     => array( 'class' => true ),
	'li'     => array( 'class' => true ),
	'a'      => array( 'href' => true, 'target' => true, 'rel' => true, 'class' => true ),
	'button' => array( 'type' => true, 'class' => true ),
);

// Resolve cross-sell addons once (drops condition-failing addons) and index by slug,
// so a method can surface its own addon control inside its content tab.
$cpo_addons         = Addons::resolve( $config->addons(), $config );
$cpo_addons_by_slug = array();
$cpo_addons_by_group = array();

foreach ( $cpo_addons as $cpo_a ) {
	$cpo_addons_by_slug[ $cpo_a['slug'] ] = $cpo_a;
	$cpo_group = ! empty( $cpo_a['group'] ) ? $cpo_a['group'] : '';
	if ( '' !== $cpo_group ) {
		if ( ! isset( $cpo_addons_by_group[ $cpo_group ] ) ) {
			$cpo_addons_by_group[ $cpo_group ] = array();
		}
		$cpo_addons_by_group[ $cpo_group ][] = $cpo_a;
	}
}
$cpo_addons_in_content = array(); // Groups shown inside a content tab → skipped in the bottom section.

/**
 * Pick one addon card per method group (sequential flow).
 *
 * 1. Free plugin install/activate while it is not active.
 * 2. After free is active, Pro activate when Pro is installed but inactive.
 * 3. After free is active, Buy Pro when Pro is not installed.
 *
 * @param string $group Method type key (e.g. 'elementor-based').
 * @return array|null
 */
$cpo_pick_addon_for_group = function ( $group ) use ( $cpo_addons_by_group ) {
	if ( '' === $group || ! isset( $cpo_addons_by_group[ $group ] ) ) {
		return null;
	}

	$free_plugin  = null;
	$pro_activate = null;
	$pro_buy      = null;

	foreach ( $cpo_addons_by_group[ $group ] as $cpo_addon ) {
		$slug = isset( $cpo_addon['slug'] ) ? $cpo_addon['slug'] : '';
		$is_pro_slug = in_array(
			$slug,
			array(
				'timeline-widget-addon-for-elementor-pro',
				'cp-timeline-module-pro-for-divi',
			),
			true
		);

		if ( ! empty( $cpo_addon['type'] ) && 'pro' === $cpo_addon['type'] ) {
			$pro_buy = $cpo_addon;
		} elseif ( $is_pro_slug ) {
			$pro_activate = $cpo_addon;
		} else {
			$free_plugin = $cpo_addon;
		}
	}

	if ( $free_plugin && 'activated' !== $free_plugin['state'] ) {
		return $free_plugin;
	}

	if ( $pro_activate && 'activated' !== $pro_activate['state'] ) {
		return $pro_activate;
	}

	if ( $pro_buy ) {
		return $pro_buy;
	}

	return null;
};

/**
 * Render an addon's action buttons (install/activate, setup guide, learn more).
 *
 * Shared by the in-content control and the bottom cross-sell section.
 *
 * @param array $cpo_addon Resolved addon data from Addons::resolve().
 * @return void
 */
$cpo_addon_actions = function ( $cpo_addon ) {
	?>
	<?php if ( ! empty( $cpo_addon['type'] ) && 'pro' === $cpo_addon['type'] ) : ?>
		<?php // Pro promotion: external upgrade link only (no install/activate/setup). ?>
		<?php if ( ! empty( $cpo_addon['upgrade_url'] ) ) : ?>
			<a class="cpo-button cpo-button-primary cpo-upgrade"
				href="<?php echo esc_url( $cpo_addon['upgrade_url'] ); ?>"
				target="_blank" rel="noopener noreferrer"><?php echo esc_html( $cpo_addon['label'] ); ?></a>
		<?php endif; ?>
		<?php if ( ! empty( $cpo_addon['learn_more'] ) ) : ?>
			<a class="cpo-button cpo-button-secondary" href="<?php echo esc_url( $cpo_addon['learn_more'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Explore Layouts', 'default' ); ?>
			<span class="dashicons dashicons-arrow-right-alt2 cpo-button-chevron" aria-hidden="true"></span>
			</a>
		<?php endif; ?>
		<?php return; ?>
	<?php endif; ?>
	<?php if ( 'default' === $cpo_addon['install_method'] && 'activated' !== $cpo_addon['state'] && ! empty( $cpo_addon['search_url'] ) ) : ?>
		<?php // WordPress plugin-search method: a plain link to the native install screen (no inline AJAX). ?>
		<a class="cpo-button cpo-button-primary cpo-search-plugin"
			href="<?php echo esc_url( $cpo_addon['search_url'] ); ?>"
			data-slug="<?php echo esc_attr( $cpo_addon['slug'] ); ?>"><?php echo esc_html( $cpo_addon['label'] ); ?></a>
	<?php else : ?>
		<?php // 'manually' method (custom AJAX inline install) and the 'activated' state for both methods. ?>
		<button type="button"
			class="cpo-button cpo-button-primary cpo-install-plugin <?php echo ( 'activated' === $cpo_addon['state'] ) ? 'is-activated' : ''; ?>"
			data-slug="<?php echo esc_attr( $cpo_addon['slug'] ); ?>"
			data-nonce="<?php echo esc_attr( $cpo_addon['nonce'] ); ?>"
			data-state="<?php echo esc_attr( $cpo_addon['state'] ); ?>"
			data-setup-url="<?php echo esc_url( $cpo_addon['setup_url'] ); ?>"
			<?php disabled( 'activated', $cpo_addon['state'] ); ?>>
			<span class="cpo-install-label"><?php echo esc_html( $cpo_addon['label'] ); ?></span>
			<span class="spinner" aria-hidden="true"></span>
		</button>
	<?php endif; ?>
	<?php if ( 'activated' === $cpo_addon['state'] && ! empty( $cpo_addon['setup_url'] ) ) : ?>
		<a class="cpo-button cpo-button-secondary cpo-setup-guide" href="<?php echo esc_url( $cpo_addon['setup_url'] ); ?>"><?php echo esc_html__( 'Check Setup Guide', 'default' ); ?></a>
	<?php endif; ?>
	<?php if ( ! empty( $cpo_addon['learn_more'] ) ) : ?>
		<a class="cpo-button cpo-button-secondary" href="<?php echo esc_url( $cpo_addon['learn_more'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Explore Layouts', 'default' ); ?>
		<span class="dashicons dashicons-arrow-right-alt2 cpo-button-chevron" aria-hidden="true"></span>
		</a>
	<?php endif; ?>
	<?php
};

/**
 * Render a single addon card (icon, copy, actions).
 *
 * @param array $cpo_addon Resolved addon data.
 * @return void
 */
$cpo_render_addon_card = function ( $cpo_addon ) use ( $cpo_addon_actions ) {
	?>
	<?php if ( ! empty( $cpo_addon['label_text'] ) ) : ?>
		<p class="cpo-addon-section-label"><?php echo esc_html( $cpo_addon['label_text'] ); ?></p>
	<?php endif; ?>
	<div class="cpo-addon-card<?php echo ( ! empty( $cpo_addon['type'] ) && 'pro' === $cpo_addon['type'] ) ? ' cpo-addon-card--pro' : ''; ?>">
		<?php if ( ! empty( $cpo_addon['icon'] ) ) : ?>
		<div class="cpo-addon-icon" aria-hidden="true">
			<img width="48" height="48" src="<?php echo esc_url( $cpo_addon['icon'] ); ?>" alt="">
		</div>
		<?php endif; ?>
		<div class="cpo-addon-body">
			<h4><?php echo esc_html( $cpo_addon['title'] ); ?></h4>
			<?php if ( ! empty( $cpo_addon['description'] ) ) : ?>
				<p><?php echo esc_html( $cpo_addon['description'] ); ?></p>
			<?php endif; ?>
		</div>
		<div class="cpo-addon-actions">
			<?php $cpo_addon_actions( $cpo_addon ); ?>
		</div>
	</div>
	<?php
};
?>
<div class="wrap cpo-onboarding-page" data-js-global="<?php echo esc_attr( $config->js_global() ); ?>" data-mode="<?php echo esc_attr( $cpo_mode ); ?>">
	<div class="cpo-onboarding-wrapper">
<?php
// Per-mode body override: a plugin can replace the whole body (e.g. real dashboard
// content later) by returning a non-null string. Default keeps the shared markup.
$cpo_body = apply_filters( $config->prefix() . '_onboarding_body_' . $cpo_mode, null, $config, $cpo_mode );
if ( null !== $cpo_body ) :
	echo wp_kses_post( $cpo_body );
else :
?>

		<div class="cpo-header">
			<h1><?php echo esc_html( $config->page( 'heading' ) ); ?></h1>
			<?php if ( $config->page( 'subheading' ) ) : ?>
				<p><?php echo esc_html( $config->page( 'subheading' ) ); ?></p>
			<?php endif; ?>
		</div>

		<?php if ( $config->show_chooser() ) : ?>
		<div class="cpo-box cpo-method-selection">
			<?php if ( $config->page( 'chooser' ) ) : ?>
				<h2><?php echo esc_html( $config->page( 'chooser' ) ); ?></h2>
			<?php endif; ?>

			<div class="cpo-method-tabs" role="radiogroup" aria-label="<?php echo esc_attr( $config->page( 'chooser' ) ); ?>">
				<?php foreach ( $cpo_methods as $cpo_key => $cpo_method ) : ?>
					<?php $cpo_active = ( $cpo_key === $cpo_first );
					
					?>
					<button type="button"
						class="cpo-method-card<?php echo $cpo_active ? ' active' : ''; ?><?php echo ! empty( $cpo_method['_locked'] ) ? ' is-locked' : ''; ?>"
						data-type="<?php echo esc_attr( $cpo_method['type'] ); ?>"
						data-panel="<?php echo esc_attr( $cpo_key ); ?>"
						role="radio"
						aria-checked="<?php echo $cpo_active ? 'true' : 'false'; ?>">	
						<div class="cpo-method-top">
							<?php if ( ! empty( $cpo_method['icon'] ) ) : ?>
								<span class="cpo-method-icon" aria-hidden="true"><?php echo $cpo_method['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted admin SVG/dashicon markup from config. ?></span>
							<?php endif; ?>
							<?php if ( ! empty( $cpo_method['_locked'] ) ) : ?>
								<span class="cpo-badge cpo-badge-pro"><?php echo esc_html__( 'Pro', 'default' ); ?></span>
							<?php elseif ( ! empty( $cpo_method['badge'] ) ) : ?>
								<span class="cpo-badge"><?php echo esc_html( $cpo_method['badge'] ); ?></span>
							<?php endif; ?>
						</div>
						<h3><?php echo esc_html( $cpo_method['title'] ); ?></h3>
						<?php if ( ! empty( $cpo_method['description'] ) ) : ?>
							<p class="cpo-method-desc"><?php echo esc_html( $cpo_method['description'] ); ?></p>
						<?php endif; ?>
						<?php if ( ! empty( $cpo_method['best_for'] ) ) : ?>
							<div class="cpo-best-for-row">
								<p class="cpo-best-for">
									<span class="cpo-best-for-text">
										<strong class="cpo-best-for-label"><?php echo esc_html__( 'Best for', 'default' ); ?>:</strong>
										<span class="cpo-best-for-value"><?php echo esc_html( $cpo_method['best_for'] ); ?></span>
									</span>
								</p>
								<svg class="cpo-best-for-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9.25" fill="none" stroke="#2e9e9d" stroke-width="1.75"/><path fill="none" stroke="#2e9e9d" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M7.5 12.2l3 3 6-6.5"/></svg>
							</div>
						<?php endif; ?>
					</button>
				<?php endforeach; ?>
			</div>
		</div>
		<?php endif; ?>

		<?php foreach ( $cpo_methods as $cpo_key => $cpo_method ) : ?>
			<?php $cpo_active = ( $cpo_key === $cpo_first ); ?>
			<div class="cpo-box cpo-panel<?php echo $cpo_active ? ' active' : ''; ?>" id="cpo-panel-<?php echo esc_attr( $cpo_key ); ?>" data-panel-id="<?php echo esc_attr( $cpo_key ); ?>">

				<?php if ( ! empty( $cpo_method['content'] ) ) : ?>
					<div class="cpo-content-container">
						<div class="cpo-content-inner-left">
					<?php echo wp_kses( $cpo_method['content'], $cpo_content_allowed ); ?>
					</div>
					<div class="cpo-content-inner-right">
					<?php
					// Surface this method's own addon control inside its content tab (full edition only).
					// Method-level visibility (the `condition` callable) is handled in Config::visible_methods(),
					// so a method that reaches this branch has already passed its condition.
					$cpo_method_group = ! empty( $cpo_method['type'] ) ? $cpo_method['type'] : '';
					$cpo_picked_addon = $cpo_pick_addon_for_group( $cpo_method_group );
					if ( 'full' === $config->edition() && $cpo_picked_addon ) :
						$cpo_addons_in_content[ $cpo_method_group ] = true;
						?>
						<div class="cpo-content-addon">
							<div class="cpo-cta-bar">
								<?php $cpo_addon_actions( $cpo_picked_addon ); ?>
							</div>
							<div class="cpo-inline-notice" role="alert" hidden></div>
						</div>
					<?php endif; ?>
					</div>
					</div>
				<?php else : ?>

				<div class="cpo-content-header">
					<h2><?php echo esc_html( ! empty( $cpo_method['description'] ) ? $cpo_method['description'] : $cpo_method['title'] ); ?></h2>
					<?php if ( ! empty( $cpo_method['content_badge'] ) ) : ?>
						<span class="cpo-content-badge"><?php echo esc_html( $cpo_method['content_badge'] ); ?></span>
					<?php endif; ?>
				</div>

				<div class="cpo-content-grid">

					<?php if ( ! empty( $cpo_method['video']['id'] ) ) : ?>
					<div class="cpo-video">
						<?php if ( ! empty( $cpo_method['video']['title'] ) ) : ?>
							<h3><?php echo esc_html__( 'Watch how it works', 'default' ); ?></h3>
						<?php endif; ?>
						<button type="button"
							class="cpo-video-box"
							data-type="<?php echo esc_attr( $cpo_method['type'] ); ?>"
							data-video-id="<?php echo esc_attr( $cpo_method['video']['id'] ); ?>"
							<?php if ( ! empty( $cpo_method['video']['start'] ) ) : ?>data-start="<?php echo (int) $cpo_method['video']['start']; ?>"<?php endif; ?>
							aria-label="<?php echo esc_attr( ! empty( $cpo_method['video']['title'] ) ? $cpo_method['video']['title'] : $cpo_method['title'] ); ?>">
							<img class="cpo-video-thumb"
								src="<?php
								$cpo_video_thumb = ! empty( $cpo_method['video']['thumb'] )
									? $cpo_method['video']['thumb']
									: 'https://img.youtube.com/vi/' . rawurlencode( $cpo_method['video']['id'] ) . '/maxresdefault.jpg';
								$cpo_video_thumb_fallback = 'https://img.youtube.com/vi/' . rawurlencode( $cpo_method['video']['id'] ) . '/hqdefault.jpg';
								echo esc_url( $cpo_video_thumb );
								?>"
								onerror="this.onerror=null;this.src='<?php echo esc_js( $cpo_video_thumb_fallback ); ?>';"
								alt="<?php echo esc_attr( $cpo_method['title'] ); ?>">
							<span class="cpo-video-overlay">
								<span class="cpo-play" aria-hidden="true">
									<svg viewBox="0 0 68 48" focusable="false" aria-hidden="true">
										<path class="cpo-play-bg" d="M66.52 7.74a8.07 8.07 0 0 0-5.68-5.7C55.81.7 34 .7 34 .7s-21.81 0-26.84 1.34a8.07 8.07 0 0 0-5.68 5.7A85.4 85.4 0 0 0 .16 24a85.4 85.4 0 0 0 1.32 16.26 8.07 8.07 0 0 0 5.68 5.7C12.19 47.3 34 47.3 34 47.3s21.81 0 26.84-1.34a8.07 8.07 0 0 0 5.68-5.7A85.4 85.4 0 0 0 67.84 24a85.4 85.4 0 0 0-1.32-16.26z" fill="#ff0000"/>
										<path d="M27.2 33.6 45.12 24 27.2 14.4v19.2z" fill="#fff"/>
									</svg>
								</span>
								<?php if ( ! empty( $cpo_method['video']['title'] ) ) : ?>
									<span class="cpo-video-title"><?php echo esc_html( $cpo_method['video']['title'] ); ?></span>
								<?php endif; ?>
							</span>
							<?php if ( ! empty( $cpo_method['video']['duration'] ) ) : ?>
								<span class="cpo-video-duration"><?php echo esc_html( $cpo_method['video']['duration'] ); ?></span>
							<?php endif; ?>
						</button>
					</div>
					<?php endif; ?>

					<div class="cpo-guide">
						<?php if ( ! empty( $cpo_method['steps'] ) ) : ?>
							<div class="cpo-guide-heading">
								<h3><?php echo esc_html__( 'Quick Setup Guide', 'default' ); ?></h3>
								<?php if ( ! empty( $cpo_method['time_estimate'] ) ) : ?>
									<span class="cpo-time-badge">⏱ <?php echo esc_html( $cpo_method['time_estimate'] ); ?></span>
								<?php endif; ?>
							</div>

							<?php foreach ( $cpo_method['steps'] as $cpo_i => $cpo_step ) : ?>
								<div class="cpo-step">
									<div class="cpo-step-number" aria-hidden="true"><?php echo (int) ( $cpo_i + 1 ); ?></div>
									<div class="cpo-step-content">
										<strong><?php echo esc_html( $cpo_step['title'] ); ?></strong>
										<?php if ( ! empty( $cpo_step['desc'] ) ) : ?>
											<p><?php
											echo wp_kses(
												$cpo_step['desc'],
												array(
													'svg'  => array(
														'xmlns'       => true,
														'viewbox'     => true,
														'width'       => true,
														'height'      => true,
														'aria-hidden' => true,
														'focusable'   => true,
													),
													'path' => array(
														'd' => true,
													),
												)
											);
											?></p>
										<?php endif; ?>
									</div>
								</div>
							<?php endforeach; ?>
						<?php endif; ?>
					<?php
					$cpo_method_ai       = isset( $cpo_method['ai'] ) ? (bool) $cpo_method['ai'] : $config->supports_ai();
					$cpo_has_ai_class    = class_exists( '\CTL_AI_Connector' );
					$cpo_is_ai_connected = $cpo_method_ai && $cpo_has_ai_class && \CTL_AI_Connector::is_connector_available();
					$cpo_show_ai_box     = $cpo_method_ai && $cpo_has_ai_class && ! empty( $cpo_method['cta']['label'] );
					?>
						<?php if ( ! $cpo_show_ai_box ) : ?>
							<div class="cpo-cta-bar">
								<?php if ( ! empty( $cpo_method['_locked'] ) && ! empty( $cpo_method['upgrade_url'] ) ) : ?>
									<a class="button button-primary cpo-button-large cpo-upgrade"
										href="<?php echo esc_url( $cpo_method['upgrade_url'] ); ?>"
										target="_blank" rel="noopener noreferrer">
										<?php echo esc_html( ! empty( $cpo_method['upgrade_label'] ) ? $cpo_method['upgrade_label'] : __( 'Unlock in Pro →', 'default' ) ); ?>
									</a>
								<?php elseif ( ! empty( $cpo_method['cta']['label'] ) ) : ?>
									<button type="button" class="cpo-button cpo-button-primary cpo-button-large cpo-create" data-method-type="<?php echo esc_attr( $cpo_method['type'] ); ?>">
										<span class="cpo-btn-label"><?php echo esc_html( $cpo_method['cta']['label'] ); ?></span>
										<span class="spinner" aria-hidden="true"></span>
									</button>
								<?php endif; ?>

								<?php if ( ! empty( $cpo_method['secondary']['url'] ) ) : ?>
									<a class="cpo-button cpo-button-secondary" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $cpo_method['secondary']['url'] ); ?>">
										<?php echo esc_html( $cpo_method['secondary']['label'] ); ?>
										<span class="dashicons dashicons-arrow-right-alt2 cpo-button-chevron" aria-hidden="true"></span>
									</a>
								<?php endif; ?>
							</div>
							<div class="cpo-inline-notice" role="alert" hidden></div>
						<?php endif; ?>
					</div>

						<?php if ( $cpo_show_ai_box ) : ?>
							<?php
							$cpo_connectors_url = method_exists( '\CTL_AI_Connector', 'get_connectors_url' )
								? \CTL_AI_Connector::get_connectors_url()
								: admin_url( 'options-connectors.php' );
							$cpo_manual_url     = ! empty( $cpo_method['fallback_url'] )
								? $cpo_method['fallback_url']
								: admin_url( 'post-new.php?post_type=page' );
							?>
							<div class="ctl-ai-explore-card ctl-ai-explore-bar-top">
								<div class="ctl-ai-explore-bar">
									<div class="ctl-ai-explore-left">
										<strong class="ctl-ai-explore-title"><?php esc_html_e( 'Want to get started without AI?', 'cool-timeline' ); ?></strong>
										<p class="ctl-ai-explore-desc"><?php esc_html_e( 'Build your timeline manually or explore a live demo.', 'cool-timeline' ); ?></p>
									</div>
									<div class="ctl-ai-explore-right">
										<?php if ( ! empty( $cpo_method['cta']['label'] ) ) : ?>
											<button type="button" class="cpo-button cpo-button-secondary cpo-create ctl-ai-sample-btn" data-method-type="<?php echo esc_attr( $cpo_method['type'] ); ?>">
												<span class="cpo-btn-label"><?php echo esc_html( $cpo_method['cta']['label'] ); ?></span>
												<span class="spinner" aria-hidden="true"></span>
											</button>
										<?php endif; ?>

										<?php if ( ! empty( $cpo_method['secondary']['url'] ) ) : ?>
											<a class="ctl-ai-view-demo-link" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $cpo_method['secondary']['url'] ); ?>">
												<span><?php echo esc_html( $cpo_method['secondary']['label'] ); ?></span>
												<span class="dashicons dashicons-external" aria-hidden="true"></span>
											</a>
										<?php endif; ?>
									</div>
								</div>
							</div>

							<?php if ( $cpo_is_ai_connected ) : ?>
								<?php
								$cpo_last_ai        = ( ! empty( $cpo_method['last_ai'] ) && is_array( $cpo_method['last_ai'] ) ) ? $cpo_method['last_ai'] : array();
								$cpo_saved_prompt   = ! empty( $cpo_last_ai['prompt'] ) ? (string) $cpo_last_ai['prompt'] : '';
								$cpo_saved_mode     = ! empty( $cpo_last_ai['mode'] ) ? (string) $cpo_last_ai['mode'] : '';
								$cpo_saved_preset   = ! empty( $cpo_last_ai['preset'] ) ? (string) $cpo_last_ai['preset'] : '';
								$cpo_saved_count    = ! empty( $cpo_last_ai['count'] ) ? (int) $cpo_last_ai['count'] : 4;
								$cpo_saved_provider = ! empty( $cpo_last_ai['provider'] ) ? (string) $cpo_last_ai['provider'] : '';
								$cpo_saved_model    = ! empty( $cpo_last_ai['model'] ) ? (string) $cpo_last_ai['model'] : '';
								$cpo_can_update     = (
									! empty( $cpo_method['supports_update'] )
									&& ! empty( $cpo_last_ai['page_valid'] )
									&& ! empty( $cpo_last_ai['page_id'] )
								);
								?>
								<div class="ctl-ai-prompt-box ctl-ai-box-connected"
									<?php if ( '' !== $cpo_saved_mode ) : ?>data-saved-mode="<?php echo esc_attr( $cpo_saved_mode ); ?>"<?php endif; ?>
									<?php if ( '' !== $cpo_saved_preset ) : ?>data-saved-preset="<?php echo esc_attr( $cpo_saved_preset ); ?>"<?php endif; ?>
									<?php if ( '' !== $cpo_saved_provider ) : ?>data-saved-provider="<?php echo esc_attr( $cpo_saved_provider ); ?>"<?php endif; ?>
									<?php if ( '' !== $cpo_saved_model ) : ?>data-saved-model="<?php echo esc_attr( $cpo_saved_model ); ?>"<?php endif; ?>
									<?php if ( $cpo_saved_count ) : ?>data-saved-count="<?php echo (int) $cpo_saved_count; ?>"<?php endif; ?>>
									<div class="ctl-ai-header">
										<div class="ctl-ai-header-left">
											<div class="ctl-ai-header-icon">
												<svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor">
													<path d="M10 2L11.8 7.2L17 9L11.8 10.8L10 16L8.2 10.8L3 9L8.2 7.2L10 2Z"/>
													<path d="M18 14L18.9 16.6L21.5 17.5L18.9 18.4L18 21L17.1 18.4L14.5 17.5L17.1 16.6L18 14Z"/>
													<path d="M5 17L5.5 18.5L7 19L5.5 19.5L5 21L4.5 19.5L3 19L4.5 18.5L5 17Z"/>
												</svg>
											</div>
											<div class="ctl-ai-header-text">
												<h4 class="ctl-ai-title"><?php esc_html_e( 'AI Timeline Generator', 'cool-timeline' ); ?></h4>
												<p class="ctl-ai-subtitle"><?php esc_html_e( 'Create engaging timeline stories automatically with AI.', 'cool-timeline' ); ?></p>
											</div>
										</div>
										<div class="ctl-ai-header-right">
											<span class="ctl-ai-badge ctl-ai-badge-connected">
												<span class="ctl-ai-badge-dot" aria-hidden="true"></span>
												<span><?php esc_html_e( 'AI Connected', 'cool-timeline' ); ?></span>
											</span>
											<a class="ctl-ai-manage-btn" href="<?php echo esc_url( $cpo_connectors_url ); ?>" target="_blank" rel="noopener noreferrer">
												<span><?php esc_html_e( 'Manage AI Connectors', 'cool-timeline' ); ?></span>
												<span class="dashicons dashicons-external" aria-hidden="true"></span>
											</a>
										</div>
									</div>

									<div class="ctl-ai-custom-prompt-wrap">
										<div class="ctl-ai-prompt-label-row">
											<label class="ctl-ai-prompt-label">
												<span class="ctl-ai-prompt-label-text"><?php esc_html_e( 'Describe Your Timeline', 'cool-timeline' ); ?></span> <span class="ctl-ai-required">*</span>
											</label>
											<div class="ctl-ai-prompt-actions">
												<button type="button" class="ctl-ai-prompt-action-btn ctl-ai-prompt-reset">
													<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
														<path d="M3 12a9 9 0 1 0 3-6.7L3 8" />
														<path d="M3 3v5h5" />
													</svg>
													<span><?php esc_html_e( 'Reset to Default', 'cool-timeline' ); ?></span>
												</button>
												<span class="ctl-ai-prompt-action-sep" aria-hidden="true">&middot;</span>
												<button type="button" class="ctl-ai-prompt-action-btn ctl-ai-prompt-clear">
													<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
														<line x1="18" y1="6" x2="6" y2="18" />
														<line x1="6" y1="6" x2="18" y2="18" />
													</svg>
													<span><?php esc_html_e( 'Clear', 'cool-timeline' ); ?></span>
												</button>
											</div>
										</div>
										<?php
										$cpo_prompt_format_source = __( "\n\nFormat & Style:\n- Chronological order from earliest to latest, each with a 4-digit year and a MM/DD/YYYY date\n- Concise 1-2 word milestone sub-labels and clear headlines (max 7 words)\n- Engaging 25 to 45 word descriptions in a trustworthy editorial tone, written in third person using the brand or subject name\n- Include a real number from the content when available (customers, years, countries, team size)\n- Each milestone covers a different event, with no repeated facts\n- Write in the same language as the source content\n- One relevant icon per milestone\n- Use a Media Library image only if it clearly matches the milestone; otherwise leave the image empty", 'cool-timeline' );
										$cpo_prompt_format_topic  = __( "\n\nFormat & Style:\n- Chronological order from earliest to latest, each with a 4-digit year and a MM/DD/YYYY date\n- Concise 1-2 word milestone sub-labels and clear headlines (max 7 words)\n- Engaging 25 to 45 word descriptions in a trustworthy editorial tone, written in third person\n- Include real numbers or scale metrics when relevant\n- Each milestone covers a different event, with no repeated facts\n- Write in the same language as this prompt\n- One relevant icon per milestone\n- Use a Media Library image only if it clearly matches the milestone; otherwise leave the image empty", 'cool-timeline' );
										$cpo_prompt_presets       = array(
											array(
												'key'    => 'from_website',
												'label'  => __( 'From Website', 'cool-timeline' ),
												'mode'   => 'website',
												'active' => true,
												'prompt' => __( 'Goal: Analyze this website content (About Us, Our Story, Mission, and Homepage) and generate exactly %d key chronological milestones telling the brand journey from founding to today.', 'cool-timeline' )
													. "\n\n" . __( "Include (prioritize the strongest themes in this order):\n1. Founding story and early vision\n2. Core product or service launches\n3. Growth proof: customer impact, partnerships, team growth, or industry recognition\n4. Current direction and what the brand focuses on today", 'cool-timeline' )
													. "\n\n" . __( "Accuracy Rules:\n- Use only facts, names, numbers, and dates found in the website content. Do not invent awards, partners, statistics, or events.\n- If only the year is known, use 01/01/YYYY. If no date is given, estimate from context, keep the order logical, and do not state the estimate as fact in the description.\n- If the website content has fewer dated events than requested, build the remaining milestones from the mission and current offerings instead of making up history.", 'cool-timeline' )
													. "\n\n" . __( 'Avoid: Temporary seasonal sales, discount coupons, promotional banners, flash offers, cookie or legal text, menus, or unrelated generic blog articles.', 'cool-timeline' )
													. $cpo_prompt_format_source,
											),
											array(
												'key'    => 'company_history',
												'label'  => __( 'Company History', 'cool-timeline' ),
												'mode'   => 'custom',
												'prompt' => __( 'Goal: Build a timeline of Google company history and generate exactly %d key chronological milestones covering its growth from founding to today.', 'cool-timeline' )
													. "\n\n" . __( "Include (prioritize the strongest themes in this order):\n1. 1998 Stanford founding, early mission, and Google Search launch\n2. Core product growth: AdWords, Gmail, Maps, and Chrome browser\n3. Major acquisitions and platforms: YouTube, Android, and Google Cloud\n4. Modern innovations and current AI focus led by Gemini", 'cool-timeline' )
													. "\n\n" . __( "Accuracy Rules:\n- Use only historically verified facts, names, numbers, and dates for Google. Do not invent awards, partners, statistics, or unconfirmed events.\n- If only the year is known, use 01/01/YYYY. If an exact day is unknown, keep the chronological order accurate and do not state an estimated day as fact.\n- Focus strictly on verifiable company milestones rather than filler commentary.", 'cool-timeline' )
													. "\n\n" . __( 'Avoid: Minor search UI tweaks, temporary promotional ads, unverified product rumors, quarterly stock chatter, or unrelated blog posts.', 'cool-timeline' )
													. $cpo_prompt_format_topic,
											),
											array(
												'key'    => 'project_milestones',
												'label'  => __( 'Project Milestones', 'cool-timeline' ),
												'mode'   => 'custom',
												'prompt' => __( 'Goal: Create a project delivery timeline for launching a modern eCommerce mobile app and generate exactly %d key chronological milestones from kickoff to rollout.', 'cool-timeline' )
													. "\n\n" . __( "Include (prioritize the strongest phases in this order):\n1. Project kickoff, user research, UX wireframes, and technical architecture\n2. Core backend API development, catalog setup, and payment checkout integration\n3. Security QA audit, performance testing, and closed beta user rollout\n4. Public App Store and Google Play launch with post-launch optimization", 'cool-timeline' )
													. "\n\n" . __( "Accuracy Rules:\n- Keep project dates, phase dependencies, and deliverables realistic for a software rollout without inventing fake client awards or unrealistic metrics.\n- If only the year or quarter is specified, use 01/01/YYYY or logical monthly spacing while keeping chronological order clear.\n- Ensure every milestone represents a major delivery gate rather than minor subtasks.", 'cool-timeline' )
													. "\n\n" . __( 'Avoid: Trivial daily standup notes, minor typo fixes, internal team chatter, routine admin chores, or vague filler entries.', 'cool-timeline' )
													. $cpo_prompt_format_topic,
											),
											array(
												'key'    => 'product_roadmap',
												'label'  => __( 'Product Roadmap', 'cool-timeline' ),
												'mode'   => 'custom',
												'prompt' => __( 'Goal: Design a product roadmap timeline highlighting WordPress evolution and generate exactly %d key chronological milestones from its initial release to modern capabilities.', 'cool-timeline' )
													. "\n\n" . __( "Include (prioritize the strongest releases in this order):\n1. 2003 initial release and early theme and plugin ecosystem growth\n2. Core architecture upgrades: Custom Post Types and the REST API\n3. Modern editing experience: Gutenberg Block Editor and Full Site Editing\n4. Recent performance enhancements, interoperability, and native AI Workflows", 'cool-timeline' )
													. "\n\n" . __( "Accuracy Rules:\n- Use verified WordPress release history, feature names, and milestone years. Do not invent fake release dates, unconfirmed features, or fabricated statistics.\n- If only the year is known, use 01/01/YYYY. Keep all versions and platform shifts in strict chronological sequence.\n- Highlight genuine capability shifts rather than minor point releases.", 'cool-timeline' )
													. "\n\n" . __( 'Avoid: Unconfirmed third-party plugin rumors, internal trac ticket IDs, temporary promotional sales, or minor maintenance patches.', 'cool-timeline' )
													. $cpo_prompt_format_topic,
											),
											array(
												'key'    => 'career_journey',
												'label'  => __( 'Career Journey', 'cool-timeline' ),
												'mode'   => 'custom',
												'prompt' => __( 'Goal: Craft a career timeline following a Software Engineer advancing to VP of Engineering and generate exactly %d key chronological milestones across education and leadership.', 'cool-timeline' )
													. "\n\n" . __( "Include (prioritize the strongest career stages in this order):\n1. Computer Science degree and first software developer role at a growing startup\n2. Architecting and shipping a flagship cloud platform used at scale\n3. Promotion to Tech Lead, team mentorship, and measurable engineering recognition\n4. Stepping into VP of Engineering leading AI strategy and multi-team delivery", 'cool-timeline' )
													. "\n\n" . __( "Accuracy Rules:\n- Maintain a realistic multi-year career progression without inventing exaggerated credentials or implausible overnight promotions.\n- If only the year is specified, use 01/01/YYYY and keep dates chronologically coherent from education to executive leadership.\n- Make each stage reflect concrete technical or leadership growth.", 'cool-timeline' )
													. "\n\n" . __( 'Avoid: Routine daily job duties, unrelated personal hobbies, generic resume buzzwords, or repetitive job title changes.', 'cool-timeline' )
													. $cpo_prompt_format_topic,
											),
											array(
												'key'    => 'historical_timeline',
												'label'  => __( 'Historical Timeline', 'cool-timeline' ),
												'mode'   => 'custom',
												'prompt' => __( 'Goal: Compile a historical timeline of Space Exploration and generate exactly %d key chronological milestones from the 1957 orbital race to modern deep-space discoveries.', 'cool-timeline' )
													. "\n\n" . __( "Include (prioritize the strongest breakthroughs in this order):\n1. 1957 Sputnik satellite launch and 1961 first human spaceflight\n2. 1969 Apollo 11 Moon landing and planetary Voyager probes\n3. Hubble Space Telescope and International Space Station assembly\n4. Reusable rockets, Mars rovers, and James Webb Space Telescope", 'cool-timeline' )
													. "\n\n" . __( "Accuracy Rules:\n- Use only historically verified mission names, agencies, dates, and outcomes. Do not invent spacecraft, statistics, or fictional events.\n- If only the year is known, use 01/01/YYYY. Keep exact historical years accurate and in strict chronological order.\n- Focus on landmark missions that transformed human understanding of space.", 'cool-timeline' )
													. "\n\n" . __( 'Avoid: Science fiction stories, unverified UFO claims, minor orbital debris reports, or speculative conspiracy theories.', 'cool-timeline' )
													. $cpo_prompt_format_topic,
											),
											array(
												'key'    => 'from_webpage_url',
												'label'  => __( 'From Webpage URL', 'cool-timeline' ),
												'mode'   => 'custom',
												'is_url' => true,
												'prompt' => __( 'Goal: Analyze the specific webpage URL provided above and generate exactly %d key chronological milestones capturing its main timeline and progression.', 'cool-timeline' )
													. "\n\n" . __( "Include (prioritize the strongest events in this order):\n1. Earliest origin, founding, or starting point described on the page\n2. Core product, project, or historical breakthroughs in order\n3. Growth proof: verified metrics, customer impact, partnerships, or awards\n4. Latest update or current direction covered on the page", 'cool-timeline' )
													. "\n\n" . __( "Accuracy Rules:\n- Use only facts, names, numbers, and dates found in the webpage content. Do not invent awards, partners, statistics, or events.\n- If only the year is known, use 01/01/YYYY. If no date is given, estimate from context, keep the order logical, and do not state the estimate as fact in the description.\n- If the webpage content has fewer dated events than requested, build the remaining milestones from documented offerings and current focus instead of making up history.", 'cool-timeline' )
													. "\n\n" . __( 'Avoid: Navigation menus, sidebar widgets, cookie popups, footer links, legal boilerplate, or promotional ads.', 'cool-timeline' )
													. $cpo_prompt_format_source,
											),
										);
										$cpo_default_website_prompt = sprintf( $cpo_prompt_presets[0]['prompt'], 4 );
										?>
										<div class="ctl-ai-prompt-editor">
											<div class="ctl-ai-page-url-field" style="display: none;">
												<div class="ctl-ai-page-url-inline">
													<label class="ctl-ai-page-url-label" for="ctl-ai-page-url-<?php echo esc_attr( $cpo_key ); ?>">
														<span class="dashicons dashicons-admin-links"></span>
														<span><?php esc_html_e( 'Webpage URL', 'cool-timeline' ); ?></span>
													</label>
													<div class="ctl-ai-page-url-input-wrap">
														<input type="text" class="ctl-ai-page-url-input" id="ctl-ai-page-url-<?php echo esc_attr( $cpo_key ); ?>" placeholder="<?php esc_attr_e( 'e.g. https://yoursite.com/history or /about-company', 'cool-timeline' ); ?>">
														<button type="button" class="ctl-ai-page-url-clear" title="<?php esc_attr_e( 'Hide URL bar', 'cool-timeline' ); ?>" aria-label="<?php esc_attr_e( 'Hide URL bar', 'cool-timeline' ); ?>">&times;</button>
													</div>
													<button type="button" class="ctl-ai-page-url-insert">
														<?php esc_html_e( 'Insert', 'cool-timeline' ); ?>
													</button>
												</div>
												<span class="ctl-ai-page-url-hint"><?php esc_html_e( 'Paste a URL or site path and click Insert — you can add multiple URLs into your prompt.', 'cool-timeline' ); ?></span>
											</div>
											<textarea class="ctl-ai-prompt-textarea" rows="8" placeholder="<?php esc_attr_e( 'Describe your timeline or select a preset below...', 'cool-timeline' ); ?>"><?php echo esc_textarea( '' !== $cpo_saved_prompt ? $cpo_saved_prompt : $cpo_default_website_prompt ); ?></textarea>
										</div>
										<div class="ctl-ai-website-examples">
											<span class="ctl-ai-website-examples-label"><?php esc_html_e( 'Example pages checked:', 'cool-timeline' ); ?></span>
											<code>/about-us</code>
											<span aria-hidden="true">&middot;</span>
											<code>/our-story</code>
											<span aria-hidden="true">&middot;</span>
											<code>/company-history</code>
											<span aria-hidden="true">&middot;</span>
											<code><?php esc_html_e( 'Homepage', 'cool-timeline' ); ?></code>
										</div>
										<div class="ctl-ai-chips">
											<?php foreach ( $cpo_prompt_presets as $cpo_preset ) : ?>
												<?php if ( ! empty( $cpo_preset['is_url'] ) ) : ?>
													<button type="button" class="ctl-ai-chip ctl-ai-chip-page-url" data-action="toggle-page-url" data-mode="custom" data-preset="<?php echo esc_attr( $cpo_preset['key'] ); ?>" data-prompt="<?php echo esc_attr( $cpo_preset['prompt'] ); ?>" title="<?php esc_attr_e( 'Create timeline from a specific page URL', 'cool-timeline' ); ?>">
														<span class="dashicons dashicons-admin-links"></span> <?php echo esc_html( $cpo_preset['label'] ); ?>
													</button>
												<?php else : ?>
													<button type="button" class="ctl-ai-chip<?php echo ! empty( $cpo_preset['active'] ) ? ' active' : ''; ?>" data-mode="<?php echo esc_attr( $cpo_preset['mode'] ); ?>" data-preset="<?php echo esc_attr( $cpo_preset['key'] ); ?>" data-prompt="<?php echo esc_attr( $cpo_preset['prompt'] ); ?>"><?php echo esc_html( $cpo_preset['label'] ); ?></button>
												<?php endif; ?>
											<?php endforeach; ?>
										</div>
									</div>

									<?php
									$cpo_ai_providers = method_exists( '\CTL_AI_Connector', 'get_providers_list' )
										? \CTL_AI_Connector::get_providers_list()
										: array();
									$cpo_ai_models    = method_exists( '\CTL_AI_Connector', 'get_models_by_provider' )
										? \CTL_AI_Connector::get_models_by_provider()
										: array();

									// Priority: Google Gemini first if connected, then OpenAI, then Anthropic.
									$cpo_default_provider = 'google';
									if ( ! empty( $cpo_ai_providers['google']['connected'] ) ) {
										$cpo_default_provider = 'google';
									} elseif ( ! empty( $cpo_ai_providers['openai']['connected'] ) ) {
										$cpo_default_provider = 'openai';
									} elseif ( ! empty( $cpo_ai_providers['anthropic']['connected'] ) ) {
										$cpo_default_provider = 'anthropic';
									}

									$cpo_initial_models = ! empty( $cpo_ai_models[ $cpo_default_provider ] ) ? $cpo_ai_models[ $cpo_default_provider ] : array();
									?>
									<div class="ctl-ai-settings-section">
										<h5 class="ctl-ai-settings-heading"><?php esc_html_e( 'Generation Settings', 'cool-timeline' ); ?></h5>
										<div class="ctl-ai-settings-bar">
											<div class="ctl-ai-settings-left">
												<div class="ctl-ai-provider-field">
													<label class="ctl-ai-provider-label" for="ctl-ai-provider-<?php echo esc_attr( $cpo_key ); ?>">
														<?php esc_html_e( 'AI Provider', 'cool-timeline' ); ?>
													</label>
													<select class="ctl-ai-provider-select" id="ctl-ai-provider-<?php echo esc_attr( $cpo_key ); ?>" name="ctl_ai_provider">
														<?php if ( ! empty( $cpo_ai_providers ) ) : ?>
															<?php foreach ( $cpo_ai_providers as $p_key => $p_data ) : ?>
																<option value="<?php echo esc_attr( $p_key ); ?>" <?php selected( $cpo_default_provider, $p_key ); ?> <?php echo ! empty( $p_data['disabled'] ) ? 'disabled' : ''; ?>>
																	<?php echo esc_html( ! empty( $p_data['disabled'] ) ? $p_data['label'] . ' (' . $p_data['tag'] . ')' : $p_data['label'] ); ?>
																</option>
															<?php endforeach; ?>
														<?php endif; ?>
													</select>
												</div>
												<div class="ctl-ai-model-field">
													<label class="ctl-ai-model-label" for="ctl-ai-model-<?php echo esc_attr( $cpo_key ); ?>">
														<?php esc_html_e( 'AI Model', 'cool-timeline' ); ?>
													</label>
													<select class="ctl-ai-model-select" id="ctl-ai-model-<?php echo esc_attr( $cpo_key ); ?>" name="ctl_ai_model" data-models="<?php echo esc_attr( wp_json_encode( $cpo_ai_models ) ); ?>">
														<?php if ( ! empty( $cpo_initial_models ) ) : ?>
															<?php foreach ( $cpo_initial_models as $m_val => $m_lbl ) : ?>
																<option value="<?php echo esc_attr( $m_val ); ?>"><?php echo esc_html( $m_lbl ); ?></option>
															<?php endforeach; ?>
														<?php else : ?>
															<option value="gemini-3.5-flash-lite"><?php esc_html_e( 'Gemini 3.5 Flash-Lite — Fastest & Stable (Recommended)', 'cool-timeline' ); ?></option>
														<?php endif; ?>
													</select>
												</div>
												<div class="ctl-ai-count-field">
													<label class="ctl-ai-count-label" for="ctl-ai-count-<?php echo esc_attr( $cpo_key ); ?>">
														<?php esc_html_e( 'Stories to generate', 'cool-timeline' ); ?>
													</label>
													<input type="number" class="ctl-ai-count-input ctl-ai-count-select" id="ctl-ai-count-<?php echo esc_attr( $cpo_key ); ?>" min="1" max="25" step="1" value="<?php echo (int) $cpo_saved_count; ?>" placeholder="<?php esc_attr_e( '4', 'cool-timeline' ); ?>">
													<span class="ctl-ai-count-max-hint"><?php esc_html_e( 'Max 25', 'cool-timeline' ); ?></span>
												</div>
											</div>
											<div class="ctl-ai-actions-right">
												<button type="button" class="cpo-button cpo-button-primary cpo-create ctl-ai-generate-btn" data-method-type="<?php echo esc_attr( $cpo_method['type'] ); ?>">
													<span class="cpo-btn-label"><?php esc_html_e( 'Generate Timeline with AI', 'cool-timeline' ); ?></span>
													<span class="spinner" aria-hidden="true"></span>
												</button>
												<div class="ctl-ai-progress-container" style="display: none;" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
													<div class="ctl-ai-progress-track">
														<div class="ctl-ai-progress-bar-fill"></div>
													</div>
													<div class="ctl-ai-progress-meta">
														<span class="ctl-ai-progress-status"><?php esc_html_e( 'Generating timeline with AI...', 'cool-timeline' ); ?></span>
														<span class="ctl-ai-progress-percentage">0%</span>
													</div>
												</div>
											</div>
										</div>
										<?php if ( $cpo_can_update ) : ?>
											<div class="ctl-ai-target-wrap">
												<div class="ctl-ai-target-options" role="radiogroup" aria-label="<?php esc_attr_e( 'Timeline destination', 'cool-timeline' ); ?>">
													<label class="ctl-ai-target-option">
														<input type="radio" class="ctl-ai-target-radio" name="ctl_ai_target_<?php echo esc_attr( $cpo_key ); ?>" value="new" checked>
														<span><?php esc_html_e( 'Create new page', 'cool-timeline' ); ?></span>
													</label>
													<label class="ctl-ai-target-option">
														<input type="radio" class="ctl-ai-target-radio" name="ctl_ai_target_<?php echo esc_attr( $cpo_key ); ?>" value="update" data-page-id="<?php echo (int) $cpo_last_ai['page_id']; ?>">
														<span>
															<?php esc_html_e( 'Update existing page:', 'cool-timeline' ); ?>
															<strong class="ctl-ai-target-page-name"><?php echo esc_html( ! empty( $cpo_last_ai['page_title'] ) ? $cpo_last_ai['page_title'] : sprintf( __( 'Page #%d', 'cool-timeline' ), (int) $cpo_last_ai['page_id'] ) ); ?></strong>
														</span>
													</label>
												</div>
												<p class="ctl-ai-target-warning" hidden>
													<?php esc_html_e( 'Replaces the previous AI-generated stories on this page (manual story edits will be overwritten).', 'cool-timeline' ); ?>
												</p>
											</div>
										<?php endif; ?>
										<div class="ctl-ai-review-note">
											<svg class="ctl-ai-info-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
												<circle cx="12" cy="12" r="10"></circle>
												<line x1="12" y1="16" x2="12" y2="12"></line>
												<line x1="12" y1="8" x2="12.01" y2="8"></line>
											</svg>
											<span><?php esc_html_e( 'Review generated stories before publishing. Images are added from your website when available; otherwise, they\'re skipped to keep generation fast.', 'cool-timeline' ); ?></span>
										</div>
									</div>
								</div>
							<?php else : ?>
								<div class="ctl-ai-prompt-box ctl-ai-box-not-connected">
									<div class="ctl-ai-header">
										<div class="ctl-ai-header-left">
											<div class="ctl-ai-header-icon">
												<svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor">
													<path d="M12 2L3 9l9 13 9-13-9-7zm0 3.2L17.2 9H6.8L12 5.2zM5.5 10.5h4.1l2.4 7.2-6.5-7.2zm6.5 7.6l-2.2-6.6h4.4l-2.2 6.6zm1-7.6h4.1l-6.5 7.2 2.4-7.2z"/>
												</svg>
											</div>
											<div class="ctl-ai-header-text">
												<h4 class="ctl-ai-title"><?php esc_html_e( 'AI Timeline Generator', 'cool-timeline' ); ?></h4>
												<p class="ctl-ai-subtitle"><?php esc_html_e( 'Create engaging timeline stories automatically with AI.', 'cool-timeline' ); ?></p>
											</div>
										</div>
										<div class="ctl-ai-header-status">
											<span class="ctl-ai-badge ctl-ai-badge-disconnected">
												<span class="dashicons dashicons-info" aria-hidden="true"></span>
												<span><?php esc_html_e( 'AI Not Connected', 'cool-timeline' ); ?></span>
											</span>
										</div>
									</div>

									<div class="ctl-ai-connect-banner">
										<div class="ctl-ai-connect-banner-left">
											<div class="ctl-ai-connect-banner-heading">
												<svg class="ctl-ai-plug-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
													<path d="M12 22v-5"/>
													<path d="M9 8V2"/>
													<path d="M15 8V2"/>
													<path d="M18 8v5a6 6 0 0 1-12 0V8z"/>
												</svg>
												<strong><?php esc_html_e( 'Connect an AI provider to get started', 'cool-timeline' ); ?></strong>
											</div>
											<p class="ctl-ai-connect-banner-text">
												<?php esc_html_e( 'Connect an AI provider through WordPress Connectors to generate timeline stories automatically. This is a one-time setup.', 'cool-timeline' ); ?>
											</p>
										</div>
										<div class="ctl-ai-connect-banner-right">
											<a class="cpo-button cpo-button-primary ctl-ai-connect-btn" href="<?php echo esc_url( $cpo_connectors_url ); ?>" target="_blank" rel="noopener noreferrer">
												<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
													<path d="M12 22v-5"/><path d="M9 8V2"/><path d="M15 8V2"/><path d="M18 8v5a6 6 0 0 1-12 0V8z"/>
												</svg>
												<span><?php esc_html_e( 'Connect AI Provider', 'cool-timeline' ); ?></span>
												<span class="dashicons dashicons-external" aria-hidden="true"></span>
											</a>
										</div>
									</div>

									<div class="ctl-ai-steps-box">
										<div class="ctl-ai-steps-box-header">
											<h5 class="ctl-ai-steps-heading"><?php esc_html_e( 'How to Enable AI Timeline Generation', 'cool-timeline' ); ?></h5>
											<span class="ctl-ai-steps-badge"><?php esc_html_e( '3 Simple Steps', 'cool-timeline' ); ?></span>
										</div>
										<div class="ctl-ai-steps-grid">
											<div class="ctl-ai-step-card">
												<span class="ctl-ai-step-num">1</span>
												<div class="ctl-ai-step-body">
													<a class="ctl-ai-step-title ctl-ai-step-link" href="<?php echo esc_url( $cpo_connectors_url ); ?>" target="_blank" rel="noopener noreferrer">
														<span><?php esc_html_e( 'Open Connectors', 'cool-timeline' ); ?></span>
														<span class="dashicons dashicons-external" aria-hidden="true"></span>
													</a>
													<p class="ctl-ai-step-desc"><?php esc_html_e( 'Go to WordPress Settings → Connectors.', 'cool-timeline' ); ?></p>
												</div>
											</div>
											<div class="ctl-ai-step-card">
												<span class="ctl-ai-step-num">2</span>
												<div class="ctl-ai-step-body">
													<strong class="ctl-ai-step-title"><?php esc_html_e( 'Connect an AI Provider', 'cool-timeline' ); ?></strong>
													<p class="ctl-ai-step-desc"><?php esc_html_e( 'Install a supported provider, configure your credentials, and save the connection.', 'cool-timeline' ); ?></p>
												</div>
											</div>
											<div class="ctl-ai-step-card">
												<span class="ctl-ai-step-num">3</span>
												<div class="ctl-ai-step-body">
													<strong class="ctl-ai-step-title"><?php esc_html_e( 'Generate Your Timeline', 'cool-timeline' ); ?></strong>
													<p class="ctl-ai-step-desc"><?php esc_html_e( 'Return here, choose your settings, and generate timeline stories.', 'cool-timeline' ); ?></p>
												</div>
											</div>
										</div>
									</div>
								</div>
							<?php endif; ?>
						<div class="cpo-inline-notice" role="alert" hidden></div>
						<?php endif; ?>
				</div>

				<?php endif; ?>
			</div>
		<?php endforeach; ?>

		<?php
		// --- Cross-sell addon cards (per-method, switches with active editor selection) ---
		// Addons already surfaced inside a content tab are skipped here to avoid duplication.
		if ( ! empty( $cpo_methods ) ) :
			foreach ( $cpo_methods as $cpo_key => $cpo_method ) :
				$cpo_method_group = ! empty( $cpo_method['type'] ) ? $cpo_method['type'] : '';
				if ( isset( $cpo_addons_in_content[ $cpo_method_group ] ) ) {
					continue;
				}
				$cpo_picked_addon = $cpo_pick_addon_for_group( $cpo_method_group );
				if ( ! $cpo_picked_addon ) {
					continue;
				}
				$cpo_active = ( $cpo_key === $cpo_first );
				?>
		<div class="cpo-addon-section cpo-addon-switch<?php echo $cpo_active ? ' active' : ''; ?>" data-addon-for="<?php echo esc_attr( $cpo_key ); ?>">
			<?php $cpo_render_addon_card( $cpo_picked_addon ); ?>
		</div>
				<?php
			endforeach;
		endif;
		?>

		<?php
		// --- Footer link cards (docs / support / tutorials) ---
		// The footer follows the active editor selection: each method may define its
		// own `footer` (same shape as the global `links.footer`); methods without one
		// fall back to the global footer. JS toggles the matching block with the panel.
		$cpo_global_footer = isset( $cpo_links['footer'] ) && is_array( $cpo_links['footer'] ) ? $cpo_links['footer'] : array();

		/**
		 * Render a set of footer cards.
		 *
		 * @param array $cpo_cards Footer card definitions.
		 * @return void
		 */
		$cpo_render_footer_cards = function ( $cpo_cards ) use ( $cpo_content_allowed ) {
			foreach ( $cpo_cards as $cpo_card ) :
				?>
			<div class="cpo-footer-card">
				<?php if ( ! empty( $cpo_card['icon'] ) ) : ?>
					<div class="cpo-footer-icon" aria-hidden="true"><?php echo $cpo_card['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted admin SVG/dashicon markup from config. ?></div>
				<?php endif; ?>
				<h3><?php echo esc_html( $cpo_card['title'] ); ?></h3>

				<?php if ( ! empty( $cpo_card['text'] ) ) : ?>
				<?php echo wp_kses( $cpo_card['text'], $cpo_content_allowed ); ?>

				<?php endif; ?>

				<?php if ( ! empty( $cpo_card['links'] ) && is_array( $cpo_card['links'] ) ) : ?>
					<div class="cpo-footer-links-container">
					<?php foreach ( $cpo_card['links'] as $cpo_link ) :
						$cls='';
						if(isset($cpo_link['class'])){
							$cls=$cpo_link['class'];
						}
						$cpo_is_button = false !== strpos( $cls, 'cpo-button' );
						?>
						<a class="<?php echo esc_attr( $cls ); ?>" href="<?php echo esc_url( $cpo_link['url'] ); ?>" target="_blank" rel="noopener noreferrer">
							<?php echo esc_html( $cpo_link['label'] ); ?>
							<?php if ( $cpo_is_button ) : ?>
								<span class="dashicons dashicons-arrow-right-alt2 cpo-button-chevron" aria-hidden="true"></span>
							<?php endif; ?>
						</a>
					<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
				<?php
			endforeach;
		};

		if ( ! empty( $cpo_methods ) ) :
			foreach ( $cpo_methods as $cpo_key => $cpo_method ) :
				$cpo_method_footer = ( ! empty( $cpo_method['footer'] ) && is_array( $cpo_method['footer'] ) )
					? $cpo_method['footer']
					: $cpo_global_footer;
				if ( empty( $cpo_method_footer ) ) {
					continue;
				}
				$cpo_active = ( $cpo_key === $cpo_first );
				?>
		<footer class="cpo-footer<?php echo $cpo_active ? ' active' : ''; ?>" data-footer-for="<?php echo esc_attr( $cpo_key ); ?>">
			<?php $cpo_render_footer_cards( $cpo_method_footer ); ?>
		</footer>
				<?php
			endforeach;
		elseif ( ! empty( $cpo_global_footer ) ) :
			// No methods at all: render the global footer once.
			?>
		<footer class="cpo-footer active">
			<?php $cpo_render_footer_cards( $cpo_global_footer ); ?>
		</footer>
		<?php endif; ?>

<?php endif; // End per-mode body override. ?>
	</div>
</div>
