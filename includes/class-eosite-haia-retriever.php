<?php
declare(strict_types=1);
/**
 * Tier 1 BM25-lite retriever, synonym expander, and MCP/theme search bridge.
 *
 * @package EositeHybridAiAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Haia_Retriever {

	/**
	 * Synonym clusters tailored to EOSITE Digital's tools, plugins & services.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const SYNONYMS = array(
		'speed'         => array( 'ttfb', 'cwv', 'lcp', 'cls', 'inp', 'tbt', 'pagespeed', 'audit', 'performance', 'fast', 'optimization' ),
		'ttfb'          => array( 'speed', 'latency', 'server', 'audit', 'socket', 'cache', 'litespeed', 'redis', 'hcdn' ),
		'cwv'           => array( 'core', 'web', 'vitals', 'lcp', 'cls', 'inp', 'pagespeed' ),
		'lcp'           => array( 'cwv', 'speed', 'hero', 'preload', 'avif', 'webp', 'pagespeed' ),
		'cls'           => array( 'cwv', 'layout', 'shift', 'fonts', 'dimensions' ),
		'inp'           => array( 'cwv', 'tbt', 'javascript', 'defer', 'hydration', 'main-thread' ),
		'image'         => array( 'avif', 'webp', 'imageforge', 'compression', 'optimize', 'media', 'thumbnails', 'imagick' ),
		'script'        => array( 'assettrim', 'js', 'css', 'dequeue', 'bloat', 'unused', 'defer' ),
		'database'      => array( 'autoload', 'wp_options', 'profiler', 'sqlite', 'mysql', 'mariadb', 'query', 'database connection', 'wp-config' ),
		'autoload'      => array( 'wp_options', 'database', 'bloat', 'ttfb', 'transients', 'profiler' ),
		'woocommerce'   => array( 'wc', 'checkout', 'cart', 'storeprobe', 'hookwatch', 'webhook', 'hpos', 'cart fragments', 'action scheduler' ),
		'hpos'          => array( 'woocommerce', 'checkout', 'orders', 'action scheduler', 'storeprobe' ),
		'security'      => array( 'bastion', 'malware', 'firewall', '2fa', 'totp', 'ssl', 'tls', 'scan', 'csp', '403' ),
		'ssl'           => array( 'tls', 'https', 'mixed content', 'redirect loop', 'err_too_many_redirects', 'hsts', 'cloudflare' ),
		'redirect'      => array( 'err_too_many_redirects', 'redirect loop', '301', 'ssl', 'cloudflare', 'htaccess', 'canonical' ),
		'seo'           => array( 'rankflow', 'schema', 'indexnow', 'redirect', 'noindex', 'robots.txt', 'canonical', 'sitemap', 'llms.txt', 'geo' ),
		'geo'           => array( 'llms.txt', 'llms-full.txt', 'ard.json', 'mcp', 'ai', 'schema', 'markdown' ),
		'mcp'           => array( 'llms', 'llms.txt', 'ard', 'markdown', 'agent', 'discovery', 'geo' ),
		'email'         => array( 'smtp', 'wp_mail', 'spf', 'dkim', 'dmarc', 'deliverability', 'contact form' ),
		'smtp'          => array( 'wp_mail', 'email', 'spf', 'dkim', 'dmarc', 'deliverability' ),
		'cron'          => array( 'wp-cron', 'missed schedule', 'action scheduler', 'admin-ajax', 'cpu' ),
		'elementor'     => array( 'gutenberg', 'editor', 'memory', '403', 'rest', 'css', '500' ),
		'gutenberg'     => array( 'block', 'editor', 'rest', 'json', '403', 'elementor' ),
		'permalink'     => array( '404', 'htaccess', 'rewrite', 'flush', 'mod_rewrite' ),
		'rest'          => array( 'api', 'cors', '401', '403', 'nonce', 'json', 'application password' ),
		'cors'          => array( 'rest', 'headers', 'preflight', 'options', 'origin' ),
		'php'           => array( 'php 8.3', 'fatal', 'typeerror', 'deprecated', 'memory', '500', 'wsod', 'plugin conflict' ),
		'cache'         => array( 'litespeed', 'hcdn', 'redis', 'cloudflare', 'ttfb', 'edgepurge', 'object cache' ),
		'litespeed'     => array( 'hcdn', 'cache', 'redis', 'ttfb', 'cloudflare', 'edge' ),
		'migration'     => array( 'dns', 'search-replace', 'cutover', 'ttl', 'mx', 'staging' ),
		'gdpr'          => array( 'consent', 'ga4', 'gtm', 'cookie', 'tracking', 'snipvault' ),
		'accessibility' => array( 'wcag', 'a11y', 'contrast', 'focus', 'tap target', 'forms' ),
		'pricing'       => array( 'cost', 'price', 'sprint', 'retainer', 'hire', 'quote', 'agency', 'contact' ),
		'agency'        => array( 'partner', 'white-label', 'whitelabel', 'subcontract', 'ireland', 'uk', 'usa', 'australia' ),
		'owner'         => array( 'founder', 'ceo', 'creator', 'abdullah', 'shoyeb', 'leadership' ),
		'founder'       => array( 'owner', 'ceo', 'creator', 'abdullah', 'shoyeb', 'leadership' ),
		'creator'       => array( 'owner', 'founder', 'ceo', 'abdullah', 'shoyeb', 'leadership' ),
		'slow'          => array( 'speed', 'ttfb', 'cwv', 'lcp', 'performance', 'autoload', 'cache', 'checkout' ),
		'500'           => array( 'error', 'fatal', 'wsod', 'white screen', 'critical error', 'php', 'triage', 'quick-fixes', 'memory', 'debug' ),
		'502'           => array( 'gateway', 'php-fpm', 'timeout', '504', 'triage', 'ttfb', 'nginx', 'litespeed' ),
		'504'           => array( 'gateway', 'timeout', '502', 'php-fpm', 'ttfb', 'cron' ),
		'403'           => array( 'forbidden', 'lockout', 'waf', 'rest', 'nonce', 'htaccess', 'security' ),
		'404'           => array( 'permalink', 'htaccess', 'redirect', 'not found', 'rewrite' ),
		'error'         => array( 'fatal', 'wsod', 'debug', 'triage', 'quick-fixes', 'log', 'php', '500' ),
	);

	/**
	 * Query triggers that warrant Tier 2 synthesis rather than a single card link.
	 *
	 * @var array<int, string>
	 */
	private const COMPLEX_TRIGGERS = array(
		'compare',
		' vs ',
		'versus',
		'difference',
		'between',
		'explain',
		'how to',
		'how do',
		'how does',
		'why ',
		'what ',
		'who ',
		'where ',
		'which ',
		'can ',
		'could ',
		'should ',
		'help',
		'need ',
		'want ',
		'my site',
		'my wordpress',
		'slow',
		'fix',
		'broken',
		'error',
		'tell me',
		'troubleshoot',
		'debug',
		'diagnose',
		'audit',
		'step by step',
		'recommend',
		'which one',
		'best way',
		'500',
		'502',
		'504',
		'403',
		'404',
		'wsod',
		'white screen',
		'critical error',
		'timeout',
		'smtp',
		'wp_mail',
		'spf',
		'dkim',
		'dmarc',
		'cron',
		'missed schedule',
		'elementor',
		'gutenberg',
		'permalink',
		'cors',
		'mixed content',
		'redirect loop',
		'err_too_many_redirects',
		'database connection',
		'wp-config',
		'htaccess',
		'php 8.3',
		'litespeed',
		'redis',
		'hpos',
		'cart fragments',
		'action scheduler',
		'noindex',
		'robots.txt',
		'canonical',
		'sitemap',
		'schema',
		'llms.txt',
		'geo',
		'lcp',
		'cls',
		'inp',
		'ttfb',
		'autoload',
		'ssl',
		'malware',
		'?',
	);

	/**
	 * Retrieve top matching items, canonical chunks, and Tier 1 vs Tier 2 routing decision.
	 *
	 * @param string $query Sanitized user query.
	 * @param int    $limit Maximum cards to return.
	 * @return array<string, mixed>
	 */
	public static function classify_and_retrieve( string $query, int $limit = 4 ): array {
		$index = Eosite_Haia_Indexer::get_index();
		$items = isset( $index['items'] ) && is_array( $index['items'] ) ? $index['items'] : array();

		$q_clean = trim( mb_strtolower( function_exists( 'eosite_haia_sanitize_query_text' ) ? eosite_haia_sanitize_query_text( $query ) : $query ) );
		if ( '' === $q_clean || empty( $items ) ) {
			return array(
				'query'           => $query,
				'top_score'       => 0.0,
				'should_escalate' => true,
				'reason'          => 'empty_index_or_query',
				'cards'           => array(),
				'chunks'          => array(),
				'direct_answer'   => 'No direct match found in the local EOSITE index.',
			);
		}

		$tokens          = self::tokenize( $q_clean );
		$expanded_tokens = self::expand_synonyms( $tokens );
		$scored          = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$score = self::score_item( $item, $q_clean, $tokens, $expanded_tokens );
			if ( $score >= 0.25 ) {
				$scored[] = array(
					'score' => round( $score, 4 ),
					'item'  => $item,
				);
			}
		}

		usort(
			$scored,
			static function ( array $a, array $b ): int {
				return $b['score'] <=> $a['score'];
			}
		);

		$top_score    = ! empty( $scored ) ? (float) $scored[0]['score'] : 0.0;
		$second_score = count( $scored ) > 1 ? (float) $scored[1]['score'] : 0.0;

		// Optional bridge to existing theme unified search & MCP server when local score is modest.
		if ( $top_score < 0.78 ) {
			$bridged = self::query_theme_and_mcp_bridges( $query );
			if ( ! empty( $bridged ) ) {
				$existing_urls = array();
				foreach ( $scored as $s ) {
					$existing_urls[ (string) ( $s['item']['url'] ?? '' ) ] = true;
				}
				foreach ( $bridged as $b_item ) {
					$b_url = (string) ( $b_item['url'] ?? '' );
					if ( '' === $b_url || isset( $existing_urls[ $b_url ] ) ) {
						continue;
					}
					if ( false !== stripos( $b_url . ' ' . (string) ( $b_item['title'] ?? '' ), 'mistculture' ) ) {
						continue;
					}
					$b_score = self::score_item( $b_item, $q_clean, $tokens, $expanded_tokens );
					if ( $b_score < 0.30 ) {
						continue;
					}
					$existing_urls[ $b_url ] = true;
					$scored[]                = array(
						'score' => round( $b_score, 4 ),
						'item'  => $b_item,
					);
				}
				usort(
					$scored,
					static function ( array $a, array $b ): int {
						return $b['score'] <=> $a['score'];
					}
				);
				$top_score    = ! empty( $scored ) ? (float) $scored[0]['score'] : 0.0;
				$second_score = count( $scored ) > 1 ? (float) $scored[1]['score'] : 0.0;
			}
		}

		$is_complex = self::has_complex_intent( ' ' . $q_clean . ' ' );
		$cards      = array();
		$chunks     = array();

		$slice = array_slice( $scored, 0, max( 1, min( 6, $limit ) ) );
		foreach ( $slice as $row ) {
			$row_score = (float) $row['score'];
			if ( $row_score < 0.28 ) {
				continue;
			}
			if ( $top_score >= 0.60 && ( $top_score - $row_score ) > 0.25 ) {
				continue;
			}
			$it      = $row['item'];
			$cards[] = array(
				'id'      => (string) ( $it['id'] ?? '' ),
				'kind'    => (string) ( $it['kind'] ?? 'page' ),
				'badge'   => (string) ( $it['badge'] ?? 'EOSITE' ),
				'title'   => (string) ( $it['title'] ?? '' ),
				'url'     => (string) ( $it['url'] ?? '' ),
				'summary' => (string) ( $it['summary'] ?? '' ),
				'score'   => (float) $row['score'],
			);

			if ( count( $chunks ) < 3 ) {
				$it_chunks  = isset( $it['chunks'] ) && is_array( $it['chunks'] ) ? $it['chunks'] : array();
				$chunk_text = ! empty( $it_chunks ) ? (string) $it_chunks[0] : (string) ( $it['summary'] ?? '' );
				if ( '' !== $chunk_text ) {
					$chunks[] = array(
						'title' => (string) ( $it['title'] ?? '' ),
						'url'   => (string) ( $it['url'] ?? '' ),
						'text'  => mb_substr( $chunk_text, 0, 500 ),
					);
				}
			}
		}

		if ( empty( $chunks ) || $top_score < 0.35 ) {
			$tool_count = function_exists( 'eosite_get_tools_registry' ) ? count( (array) eosite_get_tools_registry() ) : 0;
			$tools_note = $tool_count > 0 ? sprintf( '%d+ free browser developer tools (/tools/)', $tool_count ) : 'free browser developer tools (/tools/)';
			array_unshift(
				$chunks,
				array(
					'title' => 'EOSITE Digital Studio & Leadership',
					'url'   => home_url( '/about/' ),
					'text'  => sprintf(
						'EOSITE Digital (eosite.com) is founded and led by Abdullah Al Shoyeb (Senior WordPress, WooCommerce & Core Web Vitals Architect). We build sub-150ms TTFB WordPress architectures, %s, open-source WordPress plugins (/open-source/), and fixed-scope engineering sprints (/services/). Contact: admin@eosite.com or /contact/.',
						$tools_note
					),
				)
			);
			$chunks = array_slice( $chunks, 0, 3 );
		}

		$clear_direct_hit = ( $top_score >= 0.78 && ( $top_score - $second_score ) >= 0.12 && ! $is_complex );
		$should_escalate  = ! $clear_direct_hit;

		$playbook_chunks = array();
		if ( $should_escalate && class_exists( 'Eosite_Haia_Playbooks' ) ) {
			$playbook_chunks = Eosite_Haia_Playbooks::search( $query, 3 );
		}

		$reason = 'direct_match';
		if ( $is_complex ) {
			$reason = 'explanatory_or_comparison_intent';
		} elseif ( $top_score < 0.78 ) {
			$reason = 'low_confidence_or_synthesis_needed';
		} elseif ( ( $top_score - $second_score ) < 0.12 ) {
			$reason = 'multiple_close_candidates';
		}

		$direct_answer = self::build_extractive_summary( $cards );

		$filtered = apply_filters(
			'eosite_haia_tier1_results',
			array(
				'query'           => $query,
				'top_score'       => $top_score,
				'should_escalate' => $should_escalate,
				'reason'          => $reason,
				'cards'           => $cards,
				'chunks'          => $chunks,
				'playbook_chunks' => $playbook_chunks,
				'direct_answer'   => $direct_answer,
			),
			$query
		);

		return is_array( $filtered ) ? $filtered : array();
	}

	/**
	 * Build a concise zero-LLM extractive summary from top matched cards.
	 *
	 * @param array<int, array<string, mixed>> $cards Matched cards.
	 */
	public static function build_extractive_summary( array $cards ): string {
		if ( empty( $cards ) ) {
			return 'I could not find an exact match in the EOSITE knowledge index. Try asking about speed audits, WordPress plugins, WooCommerce monitoring, or agency sprints.';
		}
		$top = $cards[0];
		return sprintf(
			'%s — %s',
			(string) ( $top['title'] ?? 'EOSITE Resource' ),
			(string) ( $top['summary'] ?? '' )
		);
	}

	/**
	 * Score a single index item against query tokens + expanded synonyms.
	 *
	 * @param array<string, mixed> $item     Index item.
	 * @param string               $q_clean  Lowercase full query.
	 * @param array<int, string>   $tokens   Primary tokens.
	 * @param array<int, string>   $expanded Primary + synonym tokens.
	 */
	private static function score_item( array $item, string $q_clean, array $tokens, array $expanded ): float {
		$title    = mb_strtolower( (string) ( $item['title'] ?? '' ) );
		$summary  = mb_strtolower( (string) ( $item['summary'] ?? '' ) );
		$url      = mb_strtolower( (string) ( $item['url'] ?? '' ) );
		$keywords = mb_strtolower( implode( ' ', (array) ( $item['keywords'] ?? array() ) ) );
		$chunks   = mb_strtolower( implode( ' ', (array) ( $item['chunks'] ?? array() ) ) );

		$score = 0.0;

		// Strong phrase match in title or URL slug.
		if ( '' !== $q_clean && false !== mb_strpos( $title, $q_clean ) ) {
			$score += 0.55;
		}
		if ( '' !== $q_clean && false !== mb_strpos( $url, str_replace( ' ', '-', $q_clean ) ) ) {
			$score += 0.35;
		}

		$token_count = max( 1, count( $tokens ) );
		$matched_primary = 0;

		foreach ( $tokens as $tok ) {
			$hit = false;
			if ( self::contains_term( $title, $tok ) ) {
				$score += 0.32 / $token_count;
				$hit    = true;
			}
			if ( self::contains_term( $keywords, $tok ) ) {
				$score += 0.32 / $token_count;
				$hit    = true;
			}
			if ( self::contains_term( $url, $tok ) ) {
				$score += 0.16 / $token_count;
				$hit    = true;
			}
			if ( self::contains_term( $summary, $tok ) ) {
				$score += 0.14 / $token_count;
				$hit    = true;
			}
			if ( self::contains_term( $chunks, $tok ) ) {
				$score += 0.12 / $token_count;
				$hit    = true;
			}
			if ( $hit ) {
				++$matched_primary;
			}
		}

		// Coverage bonus when every primary token appears.
		if ( $matched_primary === count( $tokens ) && count( $tokens ) > 0 ) {
			$score += 0.22;
		}

		// Synonym boost (capped so exact terms always outrank synonyms).
		$syn_hits = 0;
		$combined = $title . ' ' . $keywords . ' ' . $summary;
		foreach ( $expanded as $syn ) {
			if ( in_array( $syn, $tokens, true ) ) {
				continue;
			}
			if ( self::contains_term( $combined, $syn ) ) {
				++$syn_hits;
			}
		}
		$score += min( 0.18, $syn_hits * 0.045 );

		// Slight authority tie-breaker for tools, plugins, and FAQs.
		$kind = (string) ( $item['kind'] ?? '' );
		if ( in_array( $kind, array( 'tool', 'plugin', 'faq' ), true ) && $matched_primary > 0 ) {
			$score += 0.03;
		}

		return min( 1.0, $score );
	}

	/**
	 * Query eosite-engine unified search & eosite-agent-discovery-for-mcp if active.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function query_theme_and_mcp_bridges( string $query ): array {
		$extra = array();

		if ( function_exists( 'eosite_execute_unified_search' ) ) {
			$res = eosite_execute_unified_search( $query, 'all', 6 );
			if ( is_array( $res ) ) {
				foreach ( array( 'tools', 'posts', 'case_study', 'pages' ) as $bucket ) {
					if ( empty( $res[ $bucket ] ) || ! is_array( $res[ $bucket ] ) ) {
						continue;
					}
					foreach ( $res[ $bucket ] as $entry ) {
						if ( ! is_array( $entry ) || empty( $entry['url'] ) ) {
							continue;
						}
						$extra[] = array(
							'id'       => 'theme:' . md5( (string) $entry['url'] ),
							'kind'     => (string) ( $entry['kind'] ?? 'page' ),
							'title'    => sanitize_text_field( (string) ( $entry['title'] ?? '' ) ),
							'url'      => esc_url_raw( (string) $entry['url'] ),
							'badge'    => sanitize_text_field( (string) ( $entry['badge'] ?? 'EOSITE' ) ),
							'summary'  => sanitize_text_field( (string) ( $entry['excerpt'] ?? '' ) ),
							'keywords' => array(),
							'chunks'   => array( sanitize_text_field( (string) ( $entry['excerpt'] ?? '' ) ) ),
						);
					}
				}
			}
		}

		return array_slice( $extra, 0, 4 );
	}

	/**
	 * SSRF-safe HTTP telemetry probe when a visitor asks to diagnose a live public URL.
	 * Tracks redirect chain (up to 5 hops), final status, TTFB, security/cache/compression headers,
	 * X-Robots-Tag, <meta name="robots">, <link rel="canonical">, and <title> within <= 32 KB body slice.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function probe_target_url_if_requested( string $query ): ?array {
		$q_lower     = mb_strtolower( $query );
		$diag_hints  = array( 'check', 'audit', 'diagnose', 'test', 'why is', 'slow', 'ttfb', 'ssl', 'header', 'fix', 'error', 'status', 'redirect', 'noindex', 'canonical', 'robots', 'hsts', 'csp', 'compression', 'gzip', 'brotli', '500', '502', '403', '404' );
		$wants_probe = false;
		foreach ( $diag_hints as $hint ) {
			if ( false !== mb_strpos( $q_lower, $hint ) ) {
				$wants_probe = true;
				break;
			}
		}
		if ( ! $wants_probe ) {
			return null;
		}

		if ( 1 !== preg_match( '/\b((?:https?:\/\/)?(?:[a-z0-9-]+\.)+[a-z]{2,24}(?:\/[^\s]*)?)\b/i', $query, $m ) ) {
			return null;
		}

		$raw_url = $m[1];
		// Skip common file/config tokens that look like domains (robots.txt, llms.txt, wp-config.php, admin-ajax.php).
		if ( preg_match( '/\.(txt|php|js|css|json|xml|sql|md|log|html)$/i', $raw_url ) && ! preg_match( '#^https?://#i', $raw_url ) ) {
			return null;
		}

		if ( ! preg_match( '#^https?://#i', $raw_url ) ) {
			$raw_url = 'https://' . $raw_url;
		}
		$candidate = self::validate_public_probe_url( $raw_url );
		if ( null === $candidate ) {
			return null;
		}

		$cache_key = 'eosite_haia_probe_v2_' . substr( hash( 'sha256', $candidate ), 0, 16 );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		if ( ! function_exists( 'wp_safe_remote_get' ) ) {
			return null;
		}

		$current_url    = $candidate;
		$redirect_chain = array();
		$res            = null;
		$ttfb_ms        = 0.0;
		$max_hops       = 5;

		for ( $hop = 0; $hop <= $max_hops; $hop++ ) {
			$start = microtime( true );
			$res   = wp_safe_remote_get(
				$current_url,
				array(
					'timeout'     => 4,
					'redirection' => 0,
					'sslverify'   => true,
					'headers'     => array(
						'User-Agent'      => 'EO-Pilot-Diagnostic-Probe/1.1 (+https://eosite.com/)',
						'Accept-Encoding' => 'gzip, deflate, br',
					),
				)
			);
			$ttfb_ms = round( ( microtime( true ) - $start ) * 1000, 1 );

			if ( is_wp_error( $res ) ) {
				return null;
			}

			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( $code >= 300 && $code < 400 && $hop < $max_hops ) {
				$loc = (string) wp_remote_retrieve_header( $res, 'location' );
				if ( '' === $loc ) {
					break;
				}
				if ( class_exists( 'WP_Http' ) && method_exists( 'WP_Http', 'make_absolute_url' ) ) {
					$loc = WP_Http::make_absolute_url( $loc, $current_url );
				}
				$next_url = self::validate_public_probe_url( $loc );
				if ( null === $next_url ) {
					$redirect_chain[] = array(
						'status' => $code,
						'url'    => $current_url,
						'error'  => 'blocked_or_invalid_redirect_target',
					);
					break;
				}
				$redirect_chain[] = array(
					'status' => $code,
					'url'    => $current_url,
					'to'     => $next_url,
				);
				$current_url = $next_url;
				continue;
			}
			break;
		}

		if ( ! is_array( $res ) && ! is_object( $res ) ) {
			return null;
		}

		$code                      = (int) wp_remote_retrieve_response_code( $res );
		$server                    = '';
		$cache                     = '';
		$content_encoding          = '';
		$strict_transport_security = '';
		$content_security_policy   = '';
		$x_robots_tag              = '';

		$hdrs_raw = wp_remote_retrieve_headers( $res );
		$hdrs     = is_object( $hdrs_raw ) && method_exists( $hdrs_raw, 'getAll' ) ? $hdrs_raw->getAll() : (array) $hdrs_raw;
		$hdrs     = array_change_key_case( $hdrs, CASE_LOWER );

		$get_hdr = static function ( array $map, string $key ): string {
			if ( ! isset( $map[ $key ] ) ) {
				return '';
			}
			$val = is_array( $map[ $key ] ) ? implode( ', ', $map[ $key ] ) : (string) $map[ $key ];
			return sanitize_text_field( mb_substr( $val, 0, 180 ) );
		};

		$server                    = $get_hdr( $hdrs, 'server' );
		$cache                     = $get_hdr( $hdrs, 'cf-cache-status' );
		if ( '' === $cache ) {
			$cache = $get_hdr( $hdrs, 'x-litespeed-cache' );
		}
		if ( '' === $cache ) {
			$cache = $get_hdr( $hdrs, 'x-eosite-cache' );
		}
		if ( '' === $cache ) {
			$cache = $get_hdr( $hdrs, 'x-cache' );
		}
		$content_encoding          = $get_hdr( $hdrs, 'content-encoding' );
		$strict_transport_security = $get_hdr( $hdrs, 'strict-transport-security' );
		$content_security_policy   = '' !== $get_hdr( $hdrs, 'content-security-policy' ) ? 'present' : '';
		$x_robots_tag              = $get_hdr( $hdrs, 'x-robots-tag' );

		$body_slice  = substr( (string) wp_remote_retrieve_body( $res ), 0, 32768 );
		$meta_robots = '';
		$canonical   = '';
		$title       = '';
		$noindex     = ( '' !== $x_robots_tag && false !== stripos( $x_robots_tag, 'noindex' ) );

		if ( '' !== $body_slice ) {
			if ( 1 === preg_match( '/<title[^>]*>(.*?)<\/title>/is', $body_slice, $tm ) ) {
				$title = sanitize_text_field( html_entity_decode( wp_strip_all_tags( $tm[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				$title = mb_substr( $title, 0, 140 );
			}
			if ( 1 === preg_match( '/<meta\b[^>]*\bname\s*=\s*["\']robots["\'][^>]*\bcontent\s*=\s*["\']([^"\']+)["\']/is', $body_slice, $rm )
				|| 1 === preg_match( '/<meta\b[^>]*\bcontent\s*=\s*["\']([^"\']+)["\'][^>]*\bname\s*=\s*["\']robots["\']/is', $body_slice, $rm ) ) {
				$meta_robots = sanitize_text_field( mb_substr( $rm[1], 0, 120 ) );
				if ( false !== stripos( $meta_robots, 'noindex' ) ) {
					$noindex = true;
				}
			}
			if ( 1 === preg_match( '/<link\b[^>]*\brel\s*=\s*["\']canonical["\'][^>]*\bhref\s*=\s*["\']([^"\']+)["\']/is', $body_slice, $cm )
				|| 1 === preg_match( '/<link\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\'][^>]*\brel\s*=\s*["\']canonical["\']/is', $body_slice, $cm ) ) {
				$canonical = esc_url_raw( mb_substr( $cm[1], 0, 260 ) );
			}
		}

		$probe = array(
			'url'                       => $candidate,
			'final_url'                 => $current_url,
			'redirects'                 => count( $redirect_chain ),
			'redirect_chain'            => $redirect_chain,
			'status'                    => $code,
			'ttfb_ms'                   => $ttfb_ms,
			'https'                     => str_starts_with( $current_url, 'https://' ),
			'server'                    => $server,
			'cache'                     => $cache,
			'content_encoding'          => $content_encoding,
			'strict_transport_security' => $strict_transport_security,
			'content_security_policy'   => $content_security_policy,
			'x_robots_tag'              => $x_robots_tag,
			'meta_robots'               => $meta_robots,
			'noindex'                   => $noindex,
			'canonical'                 => $canonical,
			'title'                     => $title,
		);
		set_transient( $cache_key, $probe, 300 );
		return $probe;
	}

	/**
	 * Validate a public HTTP/HTTPS URL and reject localhost/site_host for SSRF protection.
	 */
	private static function validate_public_probe_url( string $raw_url ): ?string {
		$candidate = esc_url_raw( $raw_url, array( 'https', 'http' ) );
		if ( '' === $candidate || false === wp_http_validate_url( $candidate ) ) {
			return null;
		}
		$host      = strtolower( (string) wp_parse_url( $candidate, PHP_URL_HOST ) );
		$site_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		if ( '' === $host || 'localhost' === $host || $host === $site_host || str_ends_with( $host, '.local' ) ) {
			return null;
		}
		return $candidate;
	}

	private static function contains_term( string $haystack, string $term ): bool {
		if ( '' === $haystack || '' === $term ) {
			return false;
		}
		if ( strlen( $term ) <= 4 ) {
			return 1 === preg_match( '/(?<![a-z0-9])' . preg_quote( $term, '/' ) . '(?![a-z0-9])/u', $haystack );
		}
		return false !== mb_strpos( $haystack, $term );
	}

	private static function has_complex_intent( string $padded_query ): bool {
		foreach ( self::COMPLEX_TRIGGERS as $trigger ) {
			if ( false !== mb_strpos( $padded_query, $trigger ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Tokenize query and strip common English filler words.
	 *
	 * @return array<int, string>
	 */
	private static function tokenize( string $q_clean ): array {
		$raw  = preg_split( '/[^a-z0-9._-]+/u', $q_clean ) ?: array();
		$stop = array( 'a', 'an', 'the', 'is', 'are', 'was', 'in', 'on', 'at', 'of', 'for', 'to', 'do', 'you', 'i', 'me', 'my', 'we', 'it', 'what', 'where', 'can', 'does', 'with', 'about', 'please', 'show', 'find', 'get' );
		$out  = array();
		foreach ( $raw as $tok ) {
			if ( strlen( $tok ) < 2 || in_array( $tok, $stop, true ) ) {
				continue;
			}
			$out[] = $tok;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Expand query tokens with EOSITE domain synonyms.
	 *
	 * @param array<int, string> $tokens Base tokens.
	 * @return array<int, string>
	 */
	private static function expand_synonyms( array $tokens ): array {
		$expanded = $tokens;
		foreach ( $tokens as $tok ) {
			if ( isset( self::SYNONYMS[ $tok ] ) ) {
				$expanded = array_merge( $expanded, self::SYNONYMS[ $tok ] );
			}
			foreach ( self::SYNONYMS as $root => $cluster ) {
				if ( in_array( $tok, $cluster, true ) ) {
					$expanded[] = (string) $root;
					$expanded   = array_merge( $expanded, $cluster );
				}
			}
		}
		return array_values( array_unique( array_map( 'strval', $expanded ) ) );
	}
}