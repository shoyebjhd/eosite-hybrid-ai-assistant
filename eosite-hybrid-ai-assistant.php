<?php
declare(strict_types=1);
/**
 * Plugin Name:       EOSITE Hybrid AI Assistant
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       EOSITE Core — hybrid zero-cost AI assistant combining instant local JSON & MCP retrieval with free-tier Cloudflare Workers AI / Google AI Studio RAG fallback.
 * Version:           1.2.3
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eosite-hybrid-ai-assistant
 * Domain Path:       /languages
 *
 * @package EositeHybridAiAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_HAIA_VERSION', '1.2.3' );
define( 'EOSITE_HAIA_PATH', plugin_dir_path( __FILE__ ) );
define( 'EOSITE_HAIA_URL', plugin_dir_url( __FILE__ ) );
define( 'EOSITE_HAIA_BASENAME', plugin_basename( __FILE__ ) );
define( 'EOSITE_HAIA_OPT_SETTINGS', 'eosite_haia_settings' );
define( 'EOSITE_HAIA_OPT_INDEX_META', 'eosite_haia_index_meta' );
define( 'EOSITE_HAIA_CRON_REBUILD', 'eosite_haia_rebuild_index' );

require_once EOSITE_HAIA_PATH . 'includes/class-eosite-haia-core.php';
require_once EOSITE_HAIA_PATH . 'includes/class-eosite-haia-playbooks.php';
require_once EOSITE_HAIA_PATH . 'includes/class-eosite-haia-indexer.php';
require_once EOSITE_HAIA_PATH . 'includes/class-eosite-haia-retriever.php';
require_once EOSITE_HAIA_PATH . 'includes/class-eosite-haia-security.php';
require_once EOSITE_HAIA_PATH . 'includes/class-eosite-haia-proxy.php';
require_once EOSITE_HAIA_PATH . 'includes/class-eosite-haia-rest.php';
require_once EOSITE_HAIA_PATH . 'includes/class-eosite-haia-widget.php';
require_once EOSITE_HAIA_PATH . 'includes/class-eosite-haia-admin.php';
require_once EOSITE_HAIA_PATH . 'includes/class-eosite-haia-cli.php';

/**
 * Retrieve sanitized merged plugin settings.
 *
 * @return array<string, mixed>
 */
function eosite_haia_get_settings(): array {
	return Eosite_Haia_Core::get_settings();
}

/**
 * Activation hook: store non-autoloaded defaults and queue initial index build.
 */
function eosite_haia_activate(): void {
	if ( false === get_option( EOSITE_HAIA_OPT_SETTINGS, false ) ) {
		add_option( EOSITE_HAIA_OPT_SETTINGS, Eosite_Haia_Core::get_default_settings(), '', false );
	}
	if ( false === get_option( EOSITE_HAIA_OPT_INDEX_META, false ) ) {
		add_option( EOSITE_HAIA_OPT_INDEX_META, array(), '', false );
	}
	if ( ! wp_next_scheduled( EOSITE_HAIA_CRON_REBUILD ) ) {
		wp_schedule_single_event( time() + 5, EOSITE_HAIA_CRON_REBUILD );
	}
}
register_activation_hook( __FILE__, 'eosite_haia_activate' );

/**
 * Deactivation hook: clear scheduled index rebuilds and transient locks.
 */
function eosite_haia_deactivate(): void {
	wp_clear_scheduled_hook( EOSITE_HAIA_CRON_REBUILD );
	delete_transient( 'eosite_haia_rebuild_lock' );
}
register_deactivation_hook( __FILE__, 'eosite_haia_deactivate' );

/**
 * Initialize plugin modules cleanly after plugins load.
 */
function eosite_haia_boot(): void {
	Eosite_Haia_Indexer::init();
	Eosite_Haia_Rest::init();
	Eosite_Haia_Widget::init();
	if ( is_admin() ) {
		Eosite_Haia_Admin::init();
	}
	Eosite_Haia_Cli::init();
}
add_action( 'plugins_loaded', 'eosite_haia_boot' );

/**
 * Version-gated post-deploy auto-upgrade hook (runs automatically after hosting_deploy).
 */
function eosite_haia_maybe_upgrade(): void {
	$db_ver = (string) get_option( 'eosite_haia_db_version', '' );
	if ( version_compare( $db_ver, EOSITE_HAIA_VERSION, '>=' ) ) {
		return;
	}
	if ( ! isset( $GLOBALS['wp_rewrite'] ) || ! is_object( $GLOBALS['wp_rewrite'] ) ) {
		return;
	}
	if ( false !== get_transient( 'eosite_haia_upgrade_lock' ) ) {
		return;
	}
	set_transient( 'eosite_haia_upgrade_lock', 1, 30 );

	// 1. Purge cached Tier 2 answers, index cache, and probe caches.
	delete_transient( 'eosite_haia_index_cache' );
	global $wpdb;
	if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) ) {
		$ans_val   = $wpdb->esc_like( '_transient_eosite_haia_ans_' ) . '%';
		$ans_exp   = $wpdb->esc_like( '_transient_timeout_eosite_haia_ans_' ) . '%';
		$probe_val = $wpdb->esc_like( '_transient_eosite_haia_probe_' ) . '%';
		$probe_exp = $wpdb->esc_like( '_transient_timeout_eosite_haia_probe_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$ans_val,
				$ans_exp,
				$probe_val,
				$probe_exp
			)
		);
	}

	// 2. Flush and rebuild server-only playbook cache.
	Eosite_Haia_Playbooks::purge_cache();
	Eosite_Haia_Playbooks::get_chunks( true );

	// 3. Refresh starter_prompts when unset or still on v1.0.5 defaults.
	$saved_settings = get_option( EOSITE_HAIA_OPT_SETTINGS, false );
	$defaults       = Eosite_Haia_Core::get_default_settings();
	$v105_prompts   = array(
		'Run a 40-point speed & TTFB test',
		'Compare ImageForge vs AssetTrim',
		'How do WooCommerce StoreProbe & HookWatch work?',
		'View agency partner kits & sprint pricing',
	);
	if ( is_array( $saved_settings ) ) {
		$cur_prompts = isset( $saved_settings['starter_prompts'] ) && is_array( $saved_settings['starter_prompts'] )
			? array_values( $saved_settings['starter_prompts'] )
			: array();
		if ( empty( $cur_prompts ) || $cur_prompts === $v105_prompts ) {
			$saved_settings['starter_prompts'] = $defaults['starter_prompts'];
			update_option( EOSITE_HAIA_OPT_SETTINGS, $saved_settings, false );
		}
	}

	// 4. Rebuild knowledge index cleanly (excluding any removed posts) and purge edge/plugin caches.
	Eosite_Haia_Indexer::build_index( true );
	do_action( 'litespeed_purge_tag', 'eosite_haia_index' );
	do_action( 'litespeed_purge_all' );

	// 5. Persist upgraded DB version.
	update_option( 'eosite_haia_db_version', EOSITE_HAIA_VERSION, false );
	delete_transient( 'eosite_haia_upgrade_lock' );
}
add_action( 'init', 'eosite_haia_maybe_upgrade', 30 );

/**
 * Supplement robots.txt with modern Anthropic AI search crawlers (Claude-SearchBot, Claude-User).
 */
add_filter( 'robots_txt', static function ( string $output, $public ): string {
	if ( '0' === (string) $public ) {
		return $output;
	}
	foreach ( array( 'Claude-SearchBot', 'Claude-User' ) as $bot ) {
		if ( false === stripos( $output, $bot ) ) {
			$block = "\nUser-agent: {$bot}\nAllow: /\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
			if ( preg_match( '/^Sitemap:/mi', $output ) ) {
				$output = (string) preg_replace( '/^Sitemap:/mi', ltrim( $block ) . "\nSitemap:", $output, 1 );
			} else {
				$output .= $block;
			}
		}
	}
	return $output;
}, 999, 2 );