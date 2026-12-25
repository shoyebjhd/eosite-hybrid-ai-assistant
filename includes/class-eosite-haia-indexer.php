<?php
declare(strict_types=1);
/**
 * Multi-source knowledge indexer and debounced WP-Cron auto-sync pipeline.
 *
 * @package EositeHybridAiAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Haia_Indexer {

	private const TRANSIENT_INDEX = 'eosite_haia_index_cache';
	private const TRANSIENT_LOCK  = 'eosite_haia_rebuild_lock';

	/**
	 * Register post-lifecycle hooks and debounced cron rebuild handler.
	 */
	public static function init(): void {
		add_action( 'save_post', array( __CLASS__, 'on_post_change' ), 20, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'schedule_debounced_rebuild' ), 20 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status_transition' ), 20, 3 );
		add_action( EOSITE_HAIA_CRON_REBUILD, array( __CLASS__, 'run_scheduled_rebuild' ) );
	}

	/**
	 * Debounce index rebuilds when a public post type is saved.
	 *
	 * @param int    $post_id Post ID.
	 * @param object $post    Post object.
	 */
	public static function on_post_change( int $post_id, object $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		$cfg   = Eosite_Haia_Core::get_settings();
		$types = (array) ( $cfg['indexed_post_types'] ?? array( 'post', 'page', 'case_study' ) );
		$ptype = (string) ( $post->post_type ?? '' );
		if ( '' !== $ptype && ! in_array( $ptype, $types, true ) ) {
			return;
		}
		self::schedule_debounced_rebuild();
	}

	/**
	 * Queue rebuild on visibility transitions.
	 *
	 * @param string $new_status New post status.
	 * @param string $old_status Previous post status.
	 * @param object $post       Post object.
	 */
	public static function on_status_transition( string $new_status, string $old_status, object $post ): void {
		if ( $new_status === $old_status ) {
			return;
		}
		if ( 'publish' === $new_status || 'publish' === $old_status ) {
			self::on_post_change( (int) ( $post->ID ?? 0 ), $post );
		}
	}

	/**
	 * Schedule a debounced single cron rebuild guarded by a 60s transient lock.
	 */
	public static function schedule_debounced_rebuild(): void {
		if ( false !== get_transient( self::TRANSIENT_LOCK ) ) {
			return;
		}
		set_transient( self::TRANSIENT_LOCK, 1, 60 );
		if ( ! wp_next_scheduled( EOSITE_HAIA_CRON_REBUILD ) ) {
			wp_schedule_single_event( time() + 30, EOSITE_HAIA_CRON_REBUILD );
		}
	}

	/**
	 * Cron callback to rebuild index and release mutex lock.
	 */
	public static function run_scheduled_rebuild(): void {
		delete_transient( self::TRANSIENT_LOCK );
		self::build_index( true );
	}

	/**
	 * Retrieve cached knowledge index or build if missing.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_index(): array {
		$cached = get_transient( self::TRANSIENT_INDEX );
		if ( is_array( $cached ) && isset( $cached['items'] ) && is_array( $cached['items'] ) ) {
			return $cached;
		}

		$file_data = self::read_index_file();
		if ( is_array( $file_data ) && isset( $file_data['items'] ) && is_array( $file_data['items'] ) ) {
			set_transient( self::TRANSIENT_INDEX, $file_data, 12 * HOUR_IN_SECONDS );
			return $file_data;
		}

		return self::build_index( true );
	}

	/**
	 * Build the complete knowledge index across all configured sources.
	 *
	 * @param bool $persist Whether to write JSON file, transient, and meta option.
	 * @return array<string, mixed>
	 */
	public static function build_index( bool $persist = true ): array {
		$cfg   = Eosite_Haia_Core::get_settings();
		$items = array();
		$seen  = array();

		// 1. Registered EOSITE Browser Tools (eosite_get_tools_registry).
		if ( function_exists( 'eosite_get_tools_registry' ) ) {
			$tools = eosite_get_tools_registry();
			if ( is_array( $tools ) ) {
				foreach ( $tools as $slug => $tool ) {
					if ( ! is_array( $tool ) ) {
						continue;
					}
					$url = home_url( '/tools/' . sanitize_title( (string) $slug ) . '/' );
					if ( isset( $seen[ $url ] ) ) {
						continue;
					}
					$seen[ $url ] = true;

					$title    = sanitize_text_field( (string) ( $tool['title'] ?? $slug ) );
					$tagline  = sanitize_text_field( (string) ( $tool['tagline'] ?? '' ) );
					$category = sanitize_text_field( (string) ( $tool['category'] ?? 'Engineering' ) );
					$features = array_map( 'sanitize_text_field', (array) ( $tool['features'] ?? array() ) );
					$method   = '';
					if ( isset( $tool['methodology'] ) && is_array( $tool['methodology'] ) ) {
						$method = self::clean_text( (string) ( $tool['methodology']['content'] ?? '' ) );
					}

					$raw_body = trim( $tagline . '. ' . implode( '. ', $features ) . ' ' . $method );
					$items[]  = array(
						'id'       => 'tool:' . sanitize_key( (string) $slug ),
						'kind'     => 'tool',
						'title'    => $title,
						'url'      => $url,
						'badge'    => 'PRO TOOL • ' . $category,
						'summary'  => self::trim_words( $tagline !== '' ? $tagline : $raw_body, 28 ),
						'keywords' => self::extract_keywords( $title . ' ' . $category . ' ' . (string) $slug . ' ' . implode( ' ', $features ) ),
						'chunks'   => self::chunk_text( $raw_body, 130, 3 ),
						'updated'  => time(),
					);
				}
			}
		}

		// 2. EOSITE Open-Source Plugin Catalog (filterable).
		if ( ! empty( $cfg['include_default_catalog'] ) ) {
			$catalog = apply_filters( 'eosite_haia_plugin_catalog', self::get_default_plugin_catalog() );
			if ( is_array( $catalog ) ) {
				foreach ( $catalog as $entry ) {
					if ( ! is_array( $entry ) || empty( $entry['title'] ) ) {
						continue;
					}
					$url = self::normalize_url( (string) ( $entry['url'] ?? '/open-source/' ) );
					$id  = 'plugin:' . sanitize_key( (string) ( $entry['slug'] ?? $entry['title'] ) );
					if ( isset( $seen[ $id ] ) ) {
						continue;
					}
					$seen[ $id ] = true;

					$summary = sanitize_text_field( (string) ( $entry['summary'] ?? '' ) );
					$kw_str  = sanitize_text_field( (string) ( $entry['keywords'] ?? '' ) );
					$items[] = array(
						'id'       => $id,
						'kind'     => 'plugin',
						'title'    => sanitize_text_field( (string) $entry['title'] ),
						'url'      => $url,
						'badge'    => 'WP PLUGIN',
						'summary'  => self::trim_words( $summary, 30 ),
						'keywords' => self::extract_keywords( $entry['title'] . ' ' . $kw_str . ' ' . $summary ),
						'chunks'   => self::chunk_text( $entry['title'] . '. ' . $summary . ' Keywords: ' . $kw_str, 130, 2 ),
						'updated'  => time(),
					);
				}
			}
		}

		// 3. Published WordPress Posts, Pages & Case Studies.
		$post_types = array_values( array_filter( array_map( 'sanitize_key', (array) ( $cfg['indexed_post_types'] ?? array( 'post', 'page', 'case_study' ) ) ) ) );
		if ( ! empty( $post_types ) ) {
			$wq = new WP_Query(
				array(
					'post_type'      => $post_types,
					'post_status'    => 'publish',
					'posts_per_page' => 250,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'no_found_rows'  => true,
				)
			);

			if ( ! empty( $wq->posts ) && is_array( $wq->posts ) ) {
				foreach ( $wq->posts as $post ) {
					if ( ! is_object( $post ) || Eosite_Haia_Core::is_post_excluded( $post ) ) {
						continue;
					}
					$post_id = (int) $post->ID;
					$url     = (string) get_permalink( $post_id );
					if ( '' === $url || isset( $seen[ $url ] ) ) {
						continue;
					}
					$seen[ $url ] = true;

					$title   = self::clean_text( (string) get_the_title( $post_id ) );
					$content = self::clean_text( (string) ( $post->post_content ?? '' ) );
					$excerpt = self::clean_text( (string) ( $post->post_excerpt ?? '' ) );
					if ( '' === $title || ( '' === $content && '' === $excerpt ) ) {
						continue;
					}

					$pt    = (string) ( $post->post_type ?? 'post' );
					$kind  = 'post';
					$badge = 'ENGINEERING GUIDE';
					if ( 'case_study' === $pt ) {
						$kind  = 'case_study';
						$badge = 'CASE STUDY';
					} elseif ( 'page' === $pt ) {
						$is_service = ( false !== strpos( $url, 'services' ) || false !== strpos( $url, 'agency-partner' ) || false !== strpos( $url, 'quick-fixes' ) || false !== strpos( $url, 'speed-optimization' ) || false !== strpos( $url, 'malware' ) || false !== strpos( $url, 'care-plans' ) );
						$kind       = $is_service ? 'service' : 'page';
						$badge      = $is_service ? 'SERVICE' : 'STUDIO PAGE';
					} else {
						$cats = function_exists( 'get_the_category' ) ? get_the_category( $post_id ) : array();
						if ( is_array( $cats ) && ! empty( $cats ) && isset( $cats[0]->name ) ) {
							$badge = strtoupper( self::clean_text( (string) $cats[0]->name ) );
						}
					}

					$summary_src = '' !== $excerpt ? $excerpt : $content;
					$items[]     = array(
						'id'       => $kind . ':' . $post_id,
						'kind'     => $kind,
						'title'    => $title,
						'url'      => $url,
						'badge'    => $badge,
						'summary'  => self::trim_words( $summary_src, 28 ),
						'keywords' => self::extract_keywords( $title . ' ' . (string) ( $post->post_name ?? '' ) . ' ' . $summary_src ),
						'chunks'   => self::chunk_text( $content !== '' ? $content : $excerpt, 130, 4 ),
						'updated'  => strtotime( (string) ( $post->post_modified_gmt ?? 'now' ) ) ?: time(),
					);
				}
			}
		}

		// 4. Optional WooCommerce visible catalog items.
		if ( class_exists( 'WooCommerce' ) && function_exists( 'wc_get_products' ) ) {
			$products = wc_get_products(
				array(
					'status'     => 'publish',
					'visibility' => 'visible',
					'limit'      => 60,
				)
			);
			if ( is_array( $products ) ) {
				foreach ( $products as $product ) {
					if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
						continue;
					}
					$pid = (int) $product->get_id();
					$url = (string) get_permalink( $pid );
					if ( '' === $url || isset( $seen[ $url ] ) ) {
						continue;
					}
					$seen[ $url ] = true;
					$title        = sanitize_text_field( (string) $product->get_name() );
					$desc         = self::clean_text( (string) ( $product->get_short_description() ?: $product->get_description() ) );
					$price        = sanitize_text_field( (string) $product->get_price() );
					$stock        = sanitize_text_field( (string) $product->get_stock_status() );
					$items[]      = array(
						'id'       => 'product:' . $pid,
						'kind'     => 'product',
						'title'    => $title,
						'url'      => $url,
						'badge'    => 'PRODUCT',
						'summary'  => self::trim_words( trim( $desc . ' Price: ' . $price . ' (' . $stock . ')' ), 28 ),
						'keywords' => self::extract_keywords( $title . ' ' . $desc . ' ' . (string) $product->get_sku() ),
						'chunks'   => self::chunk_text( $title . '. ' . $desc . ' Price: ' . $price . '. Stock: ' . $stock, 120, 2 ),
						'updated'  => time(),
					);
				}
			}
		}

		// 5. Custom Admin FAQs & Studio Core Knowledge.
		foreach ( (array) ( $cfg['custom_faqs'] ?? array() ) as $idx => $faq ) {
			if ( ! is_array( $faq ) || empty( $faq['title'] ) || empty( $faq['summary'] ) ) {
				continue;
			}
			$url     = self::normalize_url( (string) ( $faq['url'] ?? '/' ) );
			$title   = sanitize_text_field( (string) $faq['title'] );
			$summary = sanitize_text_field( (string) $faq['summary'] );
			$kw      = sanitize_text_field( (string) ( $faq['keywords'] ?? '' ) );
			$items[] = array(
				'id'       => 'faq:' . $idx,
				'kind'     => 'faq',
				'title'    => $title,
				'url'      => $url,
				'badge'    => 'STUDIO FAQ',
				'summary'  => self::trim_words( $summary, 32 ),
				'keywords' => self::extract_keywords( $title . ' ' . $kw . ' ' . $summary ),
				'chunks'   => self::chunk_text( $title . '. ' . $summary, 130, 2 ),
				'updated'  => time(),
			);
		}

		// Strict brand separation: filter out any residual mistculture items across all sources.
		$items = array_values(
			array_filter(
				$items,
				static function ( array $item ): bool {
					$haystack = (string) ( $item['id'] ?? '' ) . ' '
						. (string) ( $item['title'] ?? '' ) . ' '
						. (string) ( $item['url'] ?? '' ) . ' '
						. (string) ( $item['summary'] ?? '' ) . ' '
						. implode( ' ', (array) ( $item['chunks'] ?? array() ) );
					return false === stripos( $haystack, 'mistculture' );
				}
			)
		);

		$payload = array(
			'version'      => EOSITE_HAIA_VERSION,
			'generated_at' => gmdate( 'c' ),
			'site_url'     => home_url( '/' ),
			'count'        => count( $items ),
			'items'        => $items,
		);

		$json = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES );
		$etag = substr( hash( 'sha256', is_string( $json ) ? $json : '' ), 0, 16 );
		$payload['etag'] = $etag;

		if ( $persist ) {
			set_transient( self::TRANSIENT_INDEX, $payload, 12 * HOUR_IN_SECONDS );
			self::write_index_file( $payload );
			update_option(
				EOSITE_HAIA_OPT_INDEX_META,
				array(
					'count'        => count( $items ),
					'generated_at' => $payload['generated_at'],
					'etag'         => $etag,
					'bytes'        => is_string( $json ) ? strlen( $json ) : 0,
				),
				false
			);
			do_action( 'litespeed_purge_tag', 'eosite_haia_index' );
		}

		return $payload;
	}

	/**
	 * Return stored index metadata without loading the full corpus.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_index_meta(): array {
		$meta = get_option( EOSITE_HAIA_OPT_INDEX_META, array() );
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * Resolve upload directory path for eosite-knowledge-index.json.
	 */
	public static function get_index_file_path(): string {
		$uploads = wp_upload_dir();
		$base    = ! empty( $uploads['basedir'] ) ? (string) $uploads['basedir'] : WP_CONTENT_DIR . '/uploads';
		return trailingslashit( $base ) . 'eosite-ai/eosite-knowledge-index.json';
	}

	/**
	 * Persist index JSON atomically using WP_Filesystem (zero direct FS calls).
	 *
	 * @param array<string, mixed> $payload Index payload.
	 */
	private static function write_index_file( array $payload ): bool {
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! WP_Filesystem() ) {
			return false;
		}
		global $wp_filesystem;
		if ( ! isset( $wp_filesystem ) || ! is_object( $wp_filesystem ) ) {
			return false;
		}

		$file_path = self::get_index_file_path();
		$dir_path  = dirname( $file_path );

		if ( ! $wp_filesystem->is_dir( $dir_path ) ) {
			wp_mkdir_p( $dir_path );
		}
		$silence_file = trailingslashit( $dir_path ) . 'index.php';
		if ( ! $wp_filesystem->exists( $silence_file ) ) {
			$wp_filesystem->put_contents( $silence_file, "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}

		$encoded = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $encoded ) ) {
			return false;
		}

		return (bool) $wp_filesystem->put_contents( $file_path, $encoded, FS_CHMOD_FILE );
	}

	/**
	 * Read persisted JSON index via WP_Filesystem.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function read_index_file(): ?array {
		$file_path = self::get_index_file_path();
		if ( ! file_exists( $file_path ) ) {
			return null;
		}
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! WP_Filesystem() ) {
			return null;
		}
		global $wp_filesystem;
		if ( ! isset( $wp_filesystem ) || ! is_object( $wp_filesystem ) ) {
			return null;
		}
		$raw = $wp_filesystem->get_contents( $file_path );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Strip shortcodes, script/style blocks, and HTML tags into clean plain text.
	 */
	public static function clean_text( string $raw ): string {
		$text = preg_replace( '#<(script|style|svg|noscript)\b[^>]*>.*?</\1>#is', ' ', $raw ) ?? $raw;
		if ( function_exists( 'strip_shortcodes' ) ) {
			$text = strip_shortcodes( $text );
		}
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/\s+/', ' ', $text ) ?? $text;
		return trim( $text );
	}

	/**
	 * Split plain text into bounded overlapping word chunks.
	 *
	 * @return array<int, string>
	 */
	public static function chunk_text( string $text, int $max_words = 130, int $max_chunks = 4 ): array {
		$clean = self::clean_text( $text );
		if ( '' === $clean ) {
			return array();
		}
		$words = preg_split( '/\s+/', $clean ) ?: array();
		if ( count( $words ) <= $max_words ) {
			return array( implode( ' ', $words ) );
		}

		$chunks = array();
		$step   = max( 40, $max_words - 20 );
		$total  = count( $words );
		for ( $i = 0; $i < $total && count( $chunks ) < $max_chunks; $i += $step ) {
			$slice = array_slice( $words, $i, $max_words );
			if ( empty( $slice ) ) {
				break;
			}
			$chunks[] = implode( ' ', $slice );
			if ( $i + $max_words >= $total ) {
				break;
			}
		}
		return $chunks;
	}

	/**
	 * Extract top deduplicated lowercase keywords.
	 *
	 * @return array<int, string>
	 */
	public static function extract_keywords( string $text ): array {
		$lower = mb_strtolower( self::clean_text( $text ) );
		$tokens = preg_split( '/[^a-z0-9._-]+/u', $lower ) ?: array();
		$stop   = array( 'the', 'and', 'for', 'with', 'that', 'this', 'from', 'your', 'into', 'have', 'will', 'are', 'was', 'you', 'our', 'all', 'can', 'not', 'but', 'use', 'using', 'via' );
		$freq   = array();
		foreach ( $tokens as $tok ) {
			if ( strlen( $tok ) < 2 || in_array( $tok, $stop, true ) ) {
				continue;
			}
			$freq[ $tok ] = ( $freq[ $tok ] ?? 0 ) + 1;
		}
		arsort( $freq );
		return array_slice( array_keys( $freq ), 0, 18 );
	}

	private static function trim_words( string $text, int $limit ): string {
		return function_exists( 'wp_trim_words' ) ? wp_trim_words( $text, $limit ) : $text;
	}

	private static function normalize_url( string $url ): string {
		if ( str_starts_with( $url, 'http://' ) || str_starts_with( $url, 'https://' ) ) {
			return esc_url_raw( $url );
		}
		return home_url( '/' . ltrim( $url, '/' ) );
	}

	/**
	 * Default EOSITE Digital open-source WordPress plugin portfolio metadata.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function get_default_plugin_catalog(): array {
		return array(
			array(
				'slug'     => 'eosite-agent-discovery-for-mcp',
				'title'    => 'EOSITE Agent Discovery for MCP',
				'url'      => '/open-source/',
				'summary'  => 'Publishes cached /llms.txt and /llms-full.txt Markdown feeds, per-post Markdown (?eosite_md=1), /.well-known/ard.json, and a read-only MCP JSON-RPC 2.0 server.',
				'keywords' => 'mcp, llms.txt, ard.json, markdown, woocommerce catalog, ai discovery',
			),
			array(
				'slug'     => 'eosite-local-image-optimizer',
				'title'    => 'EOSITE ImageForge – Local AVIF & WebP Optimizer',
				'url'      => '/open-source/',
				'summary'  => 'Zero-cloud local AVIF and WebP image conversion using native GD and Imagick with Before/After compression inspector and automatic picture fallback.',
				'keywords' => 'imageforge, avif, webp, image compression, lcp, pagespeed',
			),
			array(
				'slug'     => 'eosite-assettrim-scripts',
				'title'    => 'EOSITE AssetTrim – Script Manager & Bloat Cleaner',
				'url'      => '/open-source/',
				'summary'  => 'Per-page JS/CSS dequeue controls, emoji/dashicons/embed trimming, and render-blocking script deferral to eliminate TBT and unused CSS.',
				'keywords' => 'assettrim, dequeue, unused css, tbt, render blocking, bloat',
			),
			array(
				'slug'     => 'eosite-autoload-profiler',
				'title'    => 'EOSITE Autoload Profiler & DB Optimizer',
				'url'      => '/open-source/',
				'summary'  => 'Audits wp_options autoloaded payload size, isolates orphaned plugin bloat, and safely toggles autoload flags without breaking active themes.',
				'keywords' => 'autoload, wp_options, database, ttfb, memory, sqlite, mysql',
			),
			array(
				'slug'     => 'eosite-rankflow-seo',
				'title'    => 'EOSITE RankFlow – Technical SEO, Schema & IndexNow',
				'url'      => '/open-source/',
				'summary'  => 'Lightweight technical SEO suite with JSON-LD schema graphs, Gutenberg SEO sidebar, 301 redirect manager, and instant IndexNow submission.',
				'keywords' => 'rankflow, seo, schema, json-ld, indexnow, redirects, noindex',
			),
			array(
				'slug'     => 'eosite-storeprobe-for-woocommerce',
				'title'    => 'EOSITE StoreProbe Monitor for WooCommerce',
				'url'      => '/open-source/',
				'summary'  => 'Synthetic WooCommerce cart and checkout canary monitor detecting gateway errors, HPOS bottlenecks, and broken checkout blocks.',
				'keywords' => 'storeprobe, woocommerce, checkout, cart, hpos, canary, monitor',
			),
			array(
				'slug'     => 'eosite-hookwatch-for-woocommerce',
				'title'    => 'EOSITE HookWatch Monitor for WooCommerce',
				'url'      => '/open-source/',
				'summary'  => 'Tracks WooCommerce webhook delivery health, HMAC signature verification, failed Action Scheduler queues, and retry alerts.',
				'keywords' => 'hookwatch, woocommerce, webhook, hmac, action scheduler, monitor',
			),
			array(
				'slug'     => 'eosite-bastion-security',
				'title'    => 'EOSITE Bastion – Malware Scanner & Security Firewall',
				'url'      => '/open-source/',
				'summary'  => 'Core integrity scanner, WP_Filesystem Quarantine Vault, pure-PHP RFC 6238 TOTP 2FA, and zero-bloat login/XML-RPC hardening.',
				'keywords' => 'bastion, malware, security, firewall, 2fa, totp, quarantine',
			),
			array(
				'slug'     => 'eosite-edgepurge-for-cloudflare',
				'title'    => 'EOSITE EdgePurge Cache for Cloudflare',
				'url'      => '/open-source/',
				'summary'  => 'Selective Cloudflare edge URL and cache-tag purging on post update without external bloat.',
				'keywords' => 'edgepurge, cloudflare, cache purge, cdn, ttfb',
			),
			array(
				'slug'     => 'eosite-snipvault-snippets',
				'title'    => 'EOSITE SnipVault – Code Snippets & Consent Mode',
				'url'      => '/open-source/',
				'summary'  => 'Safe PHP/CSS/JS snippet vault with revision rollback, fatal-error guard, and GDPR Consent Mode v2 controls.',
				'keywords' => 'snipvault, snippets, consent mode, gdpr, rollback',
			),
			array(
				'slug'     => 'eosite-shelfgrid-affiliate',
				'title'    => 'EOSITE ShelfGrid – Affiliate Product Cards & Link Cloaker',
				'url'      => '/open-source/',
				'summary'  => 'High-converting Gutenberg product showcase blocks and clean affiliate link cloaking without third-party scripts.',
				'keywords' => 'shelfgrid, affiliate, gutenberg, product cards, link cloaker',
			),
			array(
				'slug'     => 'eosite-careledger-reports',
				'title'    => 'EOSITE CareLedger – Agency Client Reports & Launch QA',
				'url'      => '/open-source/',
				'summary'  => 'Automated agency maintenance reports, launch QA checklists, and scheduled wp_mail SMTP health digests.',
				'keywords' => 'careledger, agency, client reports, launch qa, smtp',
			),
		);
	}
}