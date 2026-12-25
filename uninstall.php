<?php
declare(strict_types=1);
/**
 * Uninstall cleanup for EOSITE Hybrid AI Assistant.
 *
 * @package EositeHybridAiAssistant
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'eosite_haia_settings' );
delete_option( 'eosite_haia_index_meta' );
delete_option( 'eosite_haia_db_version' );

wp_clear_scheduled_hook( 'eosite_haia_rebuild_index' );

global $wpdb;
if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) ) {
	$like_val = $wpdb->esc_like( '_transient_eosite_haia_' ) . '%';
	$like_exp = $wpdb->esc_like( '_transient_timeout_eosite_haia_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like_val,
			$like_exp
		)
	);
}

$eosite_haia_uploads = wp_upload_dir();
if ( ! empty( $eosite_haia_uploads['basedir'] ) ) {
	$eosite_haia_dir = trailingslashit( (string) $eosite_haia_uploads['basedir'] ) . 'eosite-ai';
	if ( is_dir( $eosite_haia_dir ) ) {
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( WP_Filesystem() ) {
			global $wp_filesystem;
			if ( isset( $wp_filesystem ) && is_object( $wp_filesystem ) ) {
				$wp_filesystem->delete( $eosite_haia_dir, true );
			}
		}
	}
}