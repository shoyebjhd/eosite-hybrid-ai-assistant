<?php
declare(strict_types=1);
/**
 * Server-Only Engineering Playbook Vault.
 * Indexes Markdown runbooks on the server (bundled + optional uploads/eosite-ai/playbooks/*.md)
 * without exposing heavy technical playbooks to the lightweight browser JSON index.
 *
 * @package EositeHybridAiAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Haia_Playbooks {

	private const TRANSIENT_PLAYBOOKS = 'eosite_haia_playbooks_cache_v2';

	/**
	 * Load and cache parsed server-only playbook chunks (0ms browser impact).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_chunks( bool $force_rebuild = false ): array {
		if ( ! $force_rebuild ) {
			$cached = get_transient( self::TRANSIENT_PLAYBOOKS );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$files  = self::discover_playbook_files();
		$chunks = array();

		foreach ( $files as $file_path ) {
			$raw = self::read_markdown_file( $file_path );
			if ( '' === $raw ) {
				continue;
			}
			$parsed = self::parse_playbook_markdown( $raw, basename( $file_path, '.md' ) );
			foreach ( $parsed as $chunk ) {
				$chunks[] = $chunk;
			}
		}

		set_transient( self::TRANSIENT_PLAYBOOKS, $chunks, 12 * HOUR_IN_SECONDS );
		return $chunks;
	}

	/**
	 * Purge compiled server-only playbook cache.
	 */
	public static function purge_cache(): void {
		delete_transient( self::TRANSIENT_PLAYBOOKS );
	}

	/**
	 * Return summary statistics for WP-Admin telemetry & WP-CLI.
	 *
	 * @return array{files:int,chunks:int}
	 */
	public static function get_stats(): array {
		$files  = self::discover_playbook_files();
		$chunks = self::get_chunks( false );
		return array(
			'files'  => count( $files ),
			'chunks' => count( $chunks ),
		);
	}

	/**
	 * Retrieve top relevant server-only playbook chunks for Tier 2 LLM grounding.
	 *
	 * @param string $query  Sanitized visitor query.
	 * @param int    $limit  Maximum playbook chunks to inject (1-4).
	 * @return array<int, array<string, mixed>>
	 */
	public static function search( string $query, int $limit = 3 ): array {
		$q_clean = trim( mb_strtolower( function_exists( 'eosite_haia_sanitize_query_text' ) ? eosite_haia_sanitize_query_text( $query ) : $query ) );
		if ( '' === $q_clean ) {
			return array();
		}

		$chunks = self::get_chunks( false );
		if ( empty( $chunks ) ) {
			return array();
		}

		$tokens = preg_split( '/[^a-z0-9._-]+/u', $q_clean ) ?: array();
		$stop   = array( 'a', 'an', 'the', 'is', 'are', 'was', 'in', 'on', 'at', 'of', 'for', 'to', 'do', 'you', 'i', 'me', 'my', 'we', 'it', 'what', 'where', 'can', 'does', 'with', 'about', 'please', 'show', 'find', 'get', 'how' );
		$tokens = array_values(
			array_unique(
				array_filter(
					$tokens,
					static fn( string $t ): bool => strlen( $t ) >= 2 && ! in_array( $t, $stop, true )
				)
			)
		);
		if ( empty( $tokens ) ) {
			return array();
		}

		// Expand common troubleshooting aliases so playbook matching stays crisp.
		$aliases = array(
			'wsod'                   => array( '500', 'fatal', 'memory' ),
			'wp_mail'                => array( 'smtp', 'email', 'spf', 'dkim' ),
			'err_too_many_redirects' => array( 'redirect', 'ssl', 'cloudflare' ),
			'hcdn'                   => array( 'litespeed', 'cloudflare', 'cache' ),
			'lscache'                => array( 'litespeed', 'cache' ),
			'missed'                 => array( 'cron', 'schedule' ),
			'checkout'               => array( 'woocommerce', 'hpos', 'cart' ),
			'lockout'                => array( 'wp-admin', '403', 'login' ),
		);
		$search_tokens = $tokens;
		foreach ( $tokens as $tok ) {
			if ( isset( $aliases[ $tok ] ) ) {
				$search_tokens = array_merge( $search_tokens, $aliases[ $tok ] );
			}
		}
		$search_tokens = array_values( array_unique( $search_tokens ) );

		$scored = array();
		foreach ( $chunks as $chunk ) {
			$title = mb_strtolower( (string) ( $chunk['title'] ?? '' ) );
			$tags  = mb_strtolower( (string) ( $chunk['tags'] ?? '' ) );
			$text  = mb_strtolower( (string) ( $chunk['text'] ?? '' ) );

			$score   = 0.0;
			$hits    = 0;
			$t_count = max( 1, count( $tokens ) );

			foreach ( $search_tokens as $tok ) {
				$is_primary = in_array( $tok, $tokens, true );
				$weight     = $is_primary ? 1.0 : 0.45;
				$matched    = false;
				if ( self::term_matches( $tags, $tok ) ) {
					$score  += ( 0.44 * $weight ) / $t_count;
					$matched = true;
				}
				if ( self::term_matches( $title, $tok ) ) {
					$score  += ( 0.34 * $weight ) / $t_count;
					$matched = true;
				}
				if ( self::term_matches( $text, $tok ) ) {
					$score  += ( 0.24 * $weight ) / $t_count;
					$matched = true;
				}
				if ( $matched && $is_primary ) {
					++$hits;
				}
			}

			if ( $hits >= 2 ) {
				$score += 0.14;
			}

			if ( $score >= 0.24 ) {
				$scored[] = array(
					'score' => round( min( 1.0, $score ), 4 ),
					'chunk' => $chunk,
				);
			}
		}

		usort(
			$scored,
			static fn( array $a, array $b ): int => $b['score'] <=> $a['score']
		);

		$out = array();
		foreach ( array_slice( $scored, 0, max( 1, min( 4, $limit ) ) ) as $row ) {
			$c     = $row['chunk'];
			$out[] = array(
				'title' => (string) ( $c['title'] ?? 'Engineering Playbook' ),
				'url'   => (string) ( $c['url'] ?? home_url( '/services/' ) ),
				'text'  => (string) ( $c['text'] ?? '' ),
				'score' => (float) $row['score'],
			);
		}
		return $out;
	}

	/**
	 * Discover bundled plugin playbooks and optional custom Markdown files in uploads.
	 *
	 * @return array<int, string>
	 */
	private static function discover_playbook_files(): array {
		$dirs = array();
		if ( defined( 'EOSITE_HAIA_PATH' ) ) {
			$dirs[] = trailingslashit( EOSITE_HAIA_PATH ) . 'data/playbooks';
		}
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['basedir'] ) ) {
			$dirs[] = trailingslashit( (string) $uploads['basedir'] ) . 'eosite-ai/playbooks';
		}

		$found = array();
		foreach ( $dirs as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			$list = glob( trailingslashit( $dir ) . '*.md' );
			if ( is_array( $list ) ) {
				sort( $list );
				foreach ( $list as $file ) {
					if ( is_string( $file ) && is_file( $file ) ) {
						$found[] = $file;
					}
				}
			}
		}
		return $found;
	}

	/**
	 * Read a Markdown playbook cleanly via WP_Filesystem when available.
	 */
	private static function read_markdown_file( string $file_path ): string {
		if ( function_exists( 'WP_Filesystem' ) && WP_Filesystem() ) {
			global $wp_filesystem;
			if ( isset( $wp_filesystem ) && is_object( $wp_filesystem ) && method_exists( $wp_filesystem, 'get_contents' ) ) {
				$raw = $wp_filesystem->get_contents( $file_path );
				if ( is_string( $raw ) ) {
					return $raw;
				}
			}
		}
		if ( is_readable( $file_path ) ) {
			$raw = file_get_contents( $file_path );
			return is_string( $raw ) ? $raw : '';
		}
		return '';
	}

	/**
	 * Parse frontmatter + body into compact LLM-ready server chunks preserving code blocks.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function parse_playbook_markdown( string $raw, string $slug ): array {
		$title = ucwords( str_replace( '-', ' ', $slug ) );
		$url   = home_url( '/services/' );
		$tags  = '';
		$body  = trim( $raw );

		if ( preg_match( '/\A---\s*\R(.*?)\R---\s*\R(.*)$/s', $body, $m ) ) {
			$meta_lines = preg_split( '/\R/', $m[1] ) ?: array();
			foreach ( $meta_lines as $line ) {
				if ( preg_match( '/^([a-z_]+)\s*:\s*(.+)$/i', trim( $line ), $kv ) ) {
					$k = strtolower( $kv[1] );
					$v = trim( $kv[2] );
					if ( 'title' === $k && '' !== $v ) {
						$title = sanitize_text_field( $v );
					} elseif ( 'url' === $k && '' !== $v ) {
						$url = esc_url_raw( $v );
					} elseif ( 'tags' === $k ) {
						$tags = sanitize_text_field( $v );
					}
				}
			}
			$body = trim( $m[2] );
		}

		if ( '' === $body ) {
			return array();
		}

		// Keep up to 4 deep segments (<= 850 chars each) so exact code snippets remain intact.
		$sections = preg_split( '/\R(?=##\s+)/', $body ) ?: array( $body );
		$out      = array();
		$buffer   = '';

		foreach ( $sections as $sec ) {
			$sec = trim( $sec );
			if ( '' === $sec ) {
				continue;
			}
			if ( '' !== $buffer && ( mb_strlen( $buffer ) + mb_strlen( $sec ) ) > 820 ) {
				$out[]  = array(
					'id'    => 'playbook:' . sanitize_key( $slug ) . ':' . count( $out ),
					'title' => $title,
					'url'   => $url,
					'tags'  => $tags,
					'text'  => mb_substr( $buffer, 0, 850 ),
				);
				$buffer = $sec;
			} else {
				$buffer = '' === $buffer ? $sec : $buffer . "\n\n" . $sec;
			}
			if ( count( $out ) >= 4 ) {
				break;
			}
		}

		if ( '' !== $buffer && count( $out ) < 4 ) {
			$out[] = array(
				'id'    => 'playbook:' . sanitize_key( $slug ) . ':' . count( $out ),
				'title' => $title,
				'url'   => $url,
				'tags'  => $tags,
				'text'  => mb_substr( $buffer, 0, 850 ),
			);
		}

		return $out;
	}

	private static function term_matches( string $haystack, string $term ): bool {
		if ( '' === $haystack || '' === $term ) {
			return false;
		}
		if ( strlen( $term ) <= 4 ) {
			return 1 === preg_match( '/(?<![a-z0-9])' . preg_quote( $term, '/' ) . '(?![a-z0-9])/u', $haystack );
		}
		return false !== mb_strpos( $haystack, $term );
	}
}