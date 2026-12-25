<?php
declare(strict_types=1);
/**
 * WP-Admin settings console and live Tier 1/Tier 2 RAG test sandbox.
 *
 * @package EositeHybridAiAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Haia_Admin {

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_eosite_haia_save', array( __CLASS__, 'handle_form_save' ) );
	}

	public static function register_menu(): void {
		add_options_page(
			__( 'EO-Pilot AI', 'eosite-hybrid-ai-assistant' ),
			__( 'EO-Pilot AI', 'eosite-hybrid-ai-assistant' ),
			'manage_options',
			'eosite-core-ai',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function enqueue_admin_assets( string $hook_suffix ): void {
		if ( 'settings_page_eosite-core-ai' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'eosite-haia-admin',
			EOSITE_HAIA_URL . 'assets/css/admin.css',
			array(),
			EOSITE_HAIA_VERSION
		);

		wp_enqueue_script(
			'eosite-haia-admin',
			EOSITE_HAIA_URL . 'assets/js/admin.js',
			array(),
			EOSITE_HAIA_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_add_inline_script(
			'eosite-haia-admin',
			'window.eositeHaiaAdmin = ' . wp_json_encode(
				array(
					'restUrl' => esc_url_raw( rest_url( 'eosite-ai/v1' ) ),
					'nonce'   => wp_create_nonce( 'wp_rest' ),
				),
				JSON_UNESCAPED_SLASHES
			) . ';',
			'before'
		);
	}

	public static function handle_form_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'eosite-hybrid-ai-assistant' ), 403 );
		}
		check_admin_referer( 'eosite_haia_save_settings', 'eosite_haia_nonce' );

		$raw_prompts = isset( $_POST['starter_prompts'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['starter_prompts'] ) ) : '';
		$raw_excl    = isset( $_POST['excluded_slugs'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['excluded_slugs'] ) ) : '';

		$input = array(
			'enabled'                 => isset( $_POST['enabled'] ),
			'bot_name'                => isset( $_POST['bot_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['bot_name'] ) ) : 'EO-Pilot',
			'bot_subtitle'            => isset( $_POST['bot_subtitle'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['bot_subtitle'] ) ) : 'Instant Docs & Tool Assistant',
			'welcome_message'         => isset( $_POST['welcome_message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['welcome_message'] ) ) : '',
			'position'                => isset( $_POST['position'] ) ? sanitize_key( wp_unslash( (string) $_POST['position'] ) ) : 'bottom-left',
			'theme_mode'              => isset( $_POST['theme_mode'] ) ? sanitize_key( wp_unslash( (string) $_POST['theme_mode'] ) ) : 'auto',
			'starter_prompts'         => $raw_prompts,
			'excluded_slugs'          => $raw_excl,
			'include_default_catalog' => isset( $_POST['include_default_catalog'] ),
			'enable_tier2'            => isset( $_POST['enable_tier2'] ),
			'worker_url'              => isset( $_POST['worker_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['worker_url'] ) ) : '',
			'gemini_model'            => isset( $_POST['gemini_model'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['gemini_model'] ) ) : 'gemini-2.5-flash-lite',
			'rate_limit_minute'       => isset( $_POST['rate_limit_minute'] ) ? absint( wp_unslash( (string) $_POST['rate_limit_minute'] ) ) : 12,
			'rate_limit_hour'         => isset( $_POST['rate_limit_hour'] ) ? absint( wp_unslash( (string) $_POST['rate_limit_hour'] ) ) : 50,
			'daily_quota_limit'       => isset( $_POST['daily_quota_limit'] ) ? absint( wp_unslash( (string) $_POST['daily_quota_limit'] ) ) : 1200,
		);

		if ( isset( $_POST['proxy_secret'] ) ) {
			$input['proxy_secret'] = sanitize_text_field( wp_unslash( (string) $_POST['proxy_secret'] ) );
		}
		if ( isset( $_POST['gemini_key'] ) ) {
			$input['gemini_key'] = sanitize_text_field( wp_unslash( (string) $_POST['gemini_key'] ) );
		}

		Eosite_Haia_Core::save_settings( $input );
		wp_safe_redirect( add_query_arg( array( 'page' => 'eosite-core-ai', 'updated' => '1' ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cfg            = Eosite_Haia_Core::get_settings();
		$meta           = Eosite_Haia_Indexer::get_index_meta();
		$pb_stats       = Eosite_Haia_Playbooks::get_stats();
		$has_const_url  = defined( 'EOSITE_HAIA_WORKER_URL' ) && '' !== trim( (string) EOSITE_HAIA_WORKER_URL );
		$has_const_sec  = defined( 'EOSITE_HAIA_PROXY_SECRET' ) && '' !== trim( (string) EOSITE_HAIA_PROXY_SECRET );
		$has_const_gem  = defined( 'EOSITE_HAIA_GEMINI_KEY' ) && '' !== trim( (string) EOSITE_HAIA_GEMINI_KEY );
		$proxy_display  = '' !== Eosite_Haia_Core::get_proxy_secret() ? Eosite_Haia_Core::SECRET_MASK : '';
		$gemini_display = '' !== Eosite_Haia_Core::get_gemini_key() ? Eosite_Haia_Core::SECRET_MASK : '';
		$updated        = isset( $_GET['updated'] ) && '1' === sanitize_key( wp_unslash( (string) $_GET['updated'] ) );
		?>
		<div class="wrap eosite-haia-admin">
			<h1><?php echo esc_html( (string) $cfg['bot_name'] ); ?> &mdash; <?php esc_html_e( 'Hybrid Zero-Cost AI Assistant', 'eosite-hybrid-ai-assistant' ); ?></h1>
			<p class="eosite-haia-lead"><?php esc_html_e( 'Tier 1 answers instantly from your local knowledge index (0ms AI latency, $0 cost). Tier 2 escalates only complex questions via HMAC-signed Cloudflare Workers AI or Gemini Free Tier.', 'eosite-hybrid-ai-assistant' ); ?></p>

			<?php if ( $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved securely.', 'eosite-hybrid-ai-assistant' ); ?></p></div>
			<?php endif; ?>

			<div class="eosite-haia-grid">
				<div class="eosite-haia-card">
					<h2><?php esc_html_e( 'Knowledge Index & Cache Telemetry', 'eosite-hybrid-ai-assistant' ); ?></h2>
					<ul class="eosite-haia-stats">
						<li><strong><?php esc_html_e( 'Indexed Items:', 'eosite-hybrid-ai-assistant' ); ?></strong> <span id="haia-stat-count"><?php echo esc_html( (string) ( $meta['count'] ?? 0 ) ); ?></span></li>
						<li><strong><?php esc_html_e( 'Server-Only Playbooks:', 'eosite-hybrid-ai-assistant' ); ?></strong> <span><?php echo esc_html( sprintf( '%d files (%d chunks, 0 browser bloat)', (int) $pb_stats['files'], (int) $pb_stats['chunks'] ) ); ?></span></li>
						<li><strong><?php esc_html_e( 'Index ETag:', 'eosite-hybrid-ai-assistant' ); ?></strong> <code id="haia-stat-etag"><?php echo esc_html( (string) ( $meta['etag'] ?? 'not-built' ) ); ?></code></li>
						<li><strong><?php esc_html_e( 'Payload Size:', 'eosite-hybrid-ai-assistant' ); ?></strong> <span><?php echo esc_html( number_format_i18n( (int) ( $meta['bytes'] ?? 0 ) ) ); ?> bytes</span></li>
						<li><strong><?php esc_html_e( 'Last Built (UTC):', 'eosite-hybrid-ai-assistant' ); ?></strong> <span><?php echo esc_html( (string) ( $meta['generated_at'] ?? 'Never' ) ); ?></span></li>
					</ul>
					<div class="eosite-haia-actions">
						<button type="button" id="haia-rebuild-btn" class="button button-primary"><?php esc_html_e( 'Rebuild Knowledge Index', 'eosite-hybrid-ai-assistant' ); ?></button>
						<button type="button" id="haia-purge-btn" class="button"><?php esc_html_e( 'Purge Response Cache', 'eosite-hybrid-ai-assistant' ); ?></button>
					</div>
					<p id="haia-action-status" class="description" aria-live="polite"></p>
				</div>

				<div class="eosite-haia-card">
					<h2><?php esc_html_e( 'Live Tier 1 / Tier 2 Sandbox', 'eosite-hybrid-ai-assistant' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Test retrieval confidence, routing decisions, and Cloudflare Worker / Gemini synthesis.', 'eosite-hybrid-ai-assistant' ); ?></p>
					<div class="eosite-haia-sandbox-row">
						<input type="text" id="haia-test-query" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Compare ImageForge vs AssetTrim', 'eosite-hybrid-ai-assistant' ); ?>" />
						<select id="haia-test-mode">
							<option value="auto"><?php esc_html_e( 'Hybrid Auto', 'eosite-hybrid-ai-assistant' ); ?></option>
							<option value="tier1"><?php esc_html_e( 'Force Tier 1 ($0)', 'eosite-hybrid-ai-assistant' ); ?></option>
							<option value="rag"><?php esc_html_e( 'Force Tier 2 RAG', 'eosite-hybrid-ai-assistant' ); ?></option>
						</select>
						<button type="button" id="haia-test-btn" class="button button-secondary"><?php esc_html_e( 'Run Test', 'eosite-hybrid-ai-assistant' ); ?></button>
					</div>
					<pre id="haia-test-output" class="eosite-haia-output"><?php esc_html_e( 'Ready.', 'eosite-hybrid-ai-assistant' ); ?></pre>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="eosite-haia-form">
				<input type="hidden" name="action" value="eosite_haia_save" />
				<?php wp_nonce_field( 'eosite_haia_save_settings', 'eosite_haia_nonce' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable Frontend Widget', 'eosite-hybrid-ai-assistant' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $cfg['enabled'] ) ); ?> /> <?php esc_html_e( 'Mount Shadow DOM assistant in wp_footer', 'eosite-hybrid-ai-assistant' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="haia_bot_name"><?php esc_html_e( 'Assistant Brand Name', 'eosite-hybrid-ai-assistant' ); ?></label></th>
						<td><input id="haia_bot_name" name="bot_name" type="text" class="regular-text" value="<?php echo esc_attr( (string) $cfg['bot_name'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="haia_bot_subtitle"><?php esc_html_e( 'Assistant Subtitle', 'eosite-hybrid-ai-assistant' ); ?></label></th>
						<td><input id="haia_bot_subtitle" name="bot_subtitle" type="text" class="regular-text" value="<?php echo esc_attr( (string) $cfg['bot_subtitle'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="haia_theme_mode"><?php esc_html_e( 'Theme Surface Sync', 'eosite-hybrid-ai-assistant' ); ?></label></th>
						<td>
							<select id="haia_theme_mode" name="theme_mode">
								<option value="auto" <?php selected( (string) $cfg['theme_mode'], 'auto' ); ?>><?php esc_html_e( 'Auto (Inherit Active EOSITE Theme Tokens)', 'eosite-hybrid-ai-assistant' ); ?></option>
								<option value="dark" <?php selected( (string) $cfg['theme_mode'], 'dark' ); ?>><?php esc_html_e( 'Midnight Glass (Dark)', 'eosite-hybrid-ai-assistant' ); ?></option>
								<option value="light" <?php selected( (string) $cfg['theme_mode'], 'light' ); ?>><?php esc_html_e( 'Frosted Light', 'eosite-hybrid-ai-assistant' ); ?></option>
							</select>
							<select name="position">
								<option value="bottom-left" <?php selected( (string) $cfg['position'], 'bottom-left' ); ?>><?php esc_html_e( 'Bottom Left (Clears Scroll-to-Top)', 'eosite-hybrid-ai-assistant' ); ?></option>
								<option value="bottom-right" <?php selected( (string) $cfg['position'], 'bottom-right' ); ?>><?php esc_html_e( 'Bottom Right', 'eosite-hybrid-ai-assistant' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="haia_welcome"><?php esc_html_e( 'Welcome Message', 'eosite-hybrid-ai-assistant' ); ?></label></th>
						<td><textarea id="haia_welcome" name="welcome_message" rows="2" class="large-text"><?php echo esc_textarea( (string) $cfg['welcome_message'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="haia_prompts"><?php esc_html_e( 'Starter Prompts (1 per line)', 'eosite-hybrid-ai-assistant' ); ?></label></th>
						<td><textarea id="haia_prompts" name="starter_prompts" rows="4" class="large-text"><?php echo esc_textarea( implode( "\n", (array) $cfg['starter_prompts'] ) ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="haia_excluded"><?php esc_html_e( 'Excluded Slugs (comma-separated)', 'eosite-hybrid-ai-assistant' ); ?></label></th>
						<td>
							<input id="haia_excluded" name="excluded_slugs" type="text" class="large-text" value="<?php echo esc_attr( implode( ', ', (array) $cfg['excluded_slugs'] ) ); ?>" />
							<p><label><input type="checkbox" name="include_default_catalog" value="1" <?php checked( ! empty( $cfg['include_default_catalog'] ) ); ?> /> <?php esc_html_e( 'Include built-in EOSITE Open-Source Plugin Catalog in Tier 1 index', 'eosite-hybrid-ai-assistant' ); ?></label></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Tier 2 Serverless AI Proxy', 'eosite-hybrid-ai-assistant' ); ?></th>
						<td>
							<label><input type="checkbox" name="enable_tier2" value="1" <?php checked( ! empty( $cfg['enable_tier2'] ) ); ?> /> <?php esc_html_e( 'Enable Tier 2 RAG Synthesis (gracefully falls back to Tier 1 if offline/quota reached)', 'eosite-hybrid-ai-assistant' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="haia_worker_url"><?php esc_html_e( 'Cloudflare Worker URL', 'eosite-hybrid-ai-assistant' ); ?></label></th>
						<td>
							<input id="haia_worker_url" name="worker_url" type="url" class="regular-text" value="<?php echo esc_attr( (string) ( $has_const_url ? EOSITE_HAIA_WORKER_URL : $cfg['worker_url'] ) ); ?>" <?php disabled( $has_const_url ); ?> placeholder="https://eosite-core-ai-proxy.example.workers.dev" />
							<?php if ( $has_const_url ) : ?><span class="eosite-haia-badge"><?php esc_html_e( 'Locked via wp-config.php', 'eosite-hybrid-ai-assistant' ); ?></span><?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="haia_proxy_secret"><?php esc_html_e( 'Worker HMAC Proxy Secret', 'eosite-hybrid-ai-assistant' ); ?></label></th>
						<td>
							<input id="haia_proxy_secret" name="proxy_secret" type="password" class="regular-text" autocomplete="new-password" value="<?php echo esc_attr( $proxy_display ); ?>" <?php disabled( $has_const_sec ); ?> />
							<?php if ( $has_const_sec ) : ?><span class="eosite-haia-badge"><?php esc_html_e( 'Locked via wp-config.php', 'eosite-hybrid-ai-assistant' ); ?></span><?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="haia_gemini_key"><?php esc_html_e( 'Google AI Studio Fallback Key (Optional)', 'eosite-hybrid-ai-assistant' ); ?></label></th>
						<td>
							<input id="haia_gemini_key" name="gemini_key" type="password" class="regular-text" autocomplete="new-password" value="<?php echo esc_attr( $gemini_display ); ?>" <?php disabled( $has_const_gem ); ?> />
							<input name="gemini_model" type="text" class="regular-text" value="<?php echo esc_attr( (string) $cfg['gemini_model'] ); ?>" placeholder="gemini-2.5-flash-lite" />
							<?php if ( $has_const_gem ) : ?><span class="eosite-haia-badge"><?php esc_html_e( 'Locked via wp-config.php', 'eosite-hybrid-ai-assistant' ); ?></span><?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Rate Limits (Tier 2 AI)', 'eosite-hybrid-ai-assistant' ); ?></th>
						<td>
							<label><?php esc_html_e( 'Per Min / IP:', 'eosite-hybrid-ai-assistant' ); ?> <input name="rate_limit_minute" type="number" min="2" max="120" value="<?php echo esc_attr( (string) $cfg['rate_limit_minute'] ); ?>" class="small-text" /></label>
							<label><?php esc_html_e( 'Per Hour / IP:', 'eosite-hybrid-ai-assistant' ); ?> <input name="rate_limit_hour" type="number" min="5" max="600" value="<?php echo esc_attr( (string) $cfg['rate_limit_hour'] ); ?>" class="small-text" /></label>
							<label><?php esc_html_e( 'Daily Global Cap:', 'eosite-hybrid-ai-assistant' ); ?> <input name="daily_quota_limit" type="number" min="20" max="50000" value="<?php echo esc_attr( (string) $cfg['daily_quota_limit'] ); ?>" class="small-text" /></label>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save EOSITE Core Settings', 'eosite-hybrid-ai-assistant' ) ); ?>
			</form>
		</div>
		<?php
	}
}