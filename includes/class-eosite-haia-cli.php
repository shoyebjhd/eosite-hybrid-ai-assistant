<?php
declare(strict_types=1);
/**
 * WP-CLI commands for EOSITE Core Hybrid AI Assistant.
 *
 * @package EositeHybridAiAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Haia_Cli {

	public static function init(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'eosite-ai', __CLASS__ );
		}
	}

	/**
	 * Rebuild or inspect the EOSITE knowledge index.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : Action to perform: rebuild or stats.
	 *
	 * @param array<int, string> $args Positional args.
	 */
	public function index( array $args ): void {
		$sub = $args[0] ?? 'stats';
		if ( 'rebuild' === $sub ) {
			$res = Eosite_Haia_Indexer::build_index( true );
			WP_CLI::success(
				sprintf(
					'Rebuilt EOSITE Core index (%d items, etag=%s).',
					(int) ( $res['count'] ?? 0 ),
					(string) ( $res['etag'] ?? '' )
				)
			);
			return;
		}

		$meta = Eosite_Haia_Indexer::get_index_meta();
		WP_CLI::log( wp_json_encode( $meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ?: '{}' );
	}

	/**
	 * Run a Tier 1 or Tier 2 query from CLI.
	 *
	 * ## OPTIONS
	 *
	 * <question>
	 * : Question string.
	 *
	 * [--tier=<auto|1|2>]
	 * : Execution tier. Default: auto.
	 *
	 * @param array<int, string>   $args       Positional args.
	 * @param array<string, mixed> $assoc_args Flag args.
	 */
	public function query( array $args, array $assoc_args ): void {
		$question = sanitize_text_field( (string) ( $args[0] ?? '' ) );
		$tier     = sanitize_key( (string) ( $assoc_args['tier'] ?? 'auto' ) );

		$tier1 = Eosite_Haia_Retriever::classify_and_retrieve( $question, 4 );
		if ( '1' === $tier || ( 'auto' === $tier && empty( $tier1['should_escalate'] ) ) ) {
			WP_CLI::log( wp_json_encode( $tier1, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ?: '{}' );
			return;
		}

		$tier2 = Eosite_Haia_Proxy::synthesize( $question, (array) ( $tier1['chunks'] ?? array() ) );
		WP_CLI::log( wp_json_encode( array( 'tier1' => $tier1, 'tier2' => $tier2 ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ?: '{}' );
	}

	/**
	 * Purge cached Tier 2 answers and index transient.
	 */
	public function cache(): void {
		Eosite_Haia_Rest::handle_admin_purge();
		WP_CLI::success( 'Purged EOSITE Core caches.' );
	}
}