<?php
declare(strict_types=1);
/**
 * Frontend deferred widget loader and safe public configuration emitter.
 *
 * @package EositeHybridAiAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Haia_Widget {

	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_mount_point' ), 95 );
	}

	/**
	 * Enqueue ultra-light deferred loader and expose zero-secret public config.
	 */
	public static function enqueue_assets(): void {
		if ( is_admin() ) {
			return;
		}
		$cfg = Eosite_Haia_Core::get_settings();
		if ( empty( $cfg['enabled'] ) ) {
			return;
		}

		wp_enqueue_script(
			'eosite-haia-loader',
			EOSITE_HAIA_URL . 'assets/js/widget-loader.js',
			array(),
			EOSITE_HAIA_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$meta       = Eosite_Haia_Indexer::get_index_meta();
		$public_cfg = array(
			'restUrl'        => esc_url_raw( rest_url( 'eosite-ai/v1' ) ),
			'indexUrl'       => esc_url_raw( rest_url( 'eosite-ai/v1/index' ) ),
			'appScriptUrl'   => esc_url_raw( EOSITE_HAIA_URL . 'assets/js/widget-app.js?ver=' . rawurlencode( EOSITE_HAIA_VERSION ) ),
			'publicToken'    => Eosite_Haia_Security::create_public_token(),
			'indexEtag'      => sanitize_text_field( (string) ( $meta['etag'] ?? EOSITE_HAIA_VERSION ) ),
			'siteOrigin'     => esc_url_raw( home_url( '/' ) ),
			'botName'        => sanitize_text_field( (string) ( $cfg['bot_name'] ?? 'EO-Pilot' ) ),
			'botSubtitle'    => sanitize_text_field( (string) ( $cfg['bot_subtitle'] ?? 'Instant Docs & Tool Assistant' ) ),
			'welcomeMessage' => sanitize_text_field( (string) ( $cfg['welcome_message'] ?? '' ) ),
			'position'       => sanitize_key( (string) ( $cfg['position'] ?? 'bottom-right' ) ),
			'themeMode'      => sanitize_key( (string) ( $cfg['theme_mode'] ?? 'auto' ) ),
			'starterPrompts' => array_values( array_map( 'sanitize_text_field', (array) ( $cfg['starter_prompts'] ?? array() ) ) ),
			'enableTier2'    => ! empty( $cfg['enable_tier2'] ),
		);

		wp_add_inline_script(
			'eosite-haia-loader',
			'window.eositeHaiaConfig = ' . wp_json_encode( $public_cfg, JSON_UNESCAPED_SLASHES ) . ';',
			'before'
		);
	}

	/**
	 * Render zero-CLS Shadow DOM host container in wp_footer.
	 */
	public static function render_mount_point(): void {
		$cfg = Eosite_Haia_Core::get_settings();
		if ( empty( $cfg['enabled'] ) ) {
			return;
		}
		echo "\n<!-- EO-Pilot Hybrid AI Assistant (0.000 CLS Shadow DOM Host) -->\n";
		echo '<div id="eosite-haia-root" class="eosite-haia-host"></div>' . "\n";
	}
}