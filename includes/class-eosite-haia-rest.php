<?php
declare(strict_types=1);
/**
 * WordPress REST API routes for EOSITE Core Hybrid AI Assistant.
 *
 * @package EositeHybridAiAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Haia_Rest {

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes(): void {
		register_rest_route(
			'eosite-ai/v1',
			'/index',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'handle_get_index' ),
			)
		);

		register_rest_route(
			'eosite-ai/v1',
			'/chat',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'handle_chat' ),
				'args'                => array(
					'query'   => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'eosite_haia_sanitize_query_text',
					),
					'mode'    => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => 'auto',
						'sanitize_callback' => 'sanitize_key',
					),
					'token'   => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'hp'      => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'history' => array(
						'required' => false,
						'type'     => 'array',
						'default'  => array(),
					),
					'image'   => array(
						'required' => false,
						'type'     => 'object',
						'default'  => null,
					),
				),
			)
		);

		register_rest_route(
			'eosite-ai/v1',
			'/admin/rebuild',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_admin_rebuild' ),
			)
		);

		register_rest_route(
			'eosite-ai/v1',
			'/admin/purge',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_admin_purge' ),
			)
		);

		register_rest_route(
			'eosite-ai/v1',
			'/admin/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'callback'            => array( __CLASS__, 'handle_admin_test' ),
				'args'                => array(
					'query' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'eosite_haia_sanitize_query_text',
					),
					'mode'  => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => 'auto',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Serve compact knowledge index with ETag and LiteSpeed cache headers.
	 */
	public static function handle_get_index( WP_REST_Request $req ): WP_REST_Response {
		$index = Eosite_Haia_Indexer::get_index();
		$etag  = '"' . (string) ( $index['etag'] ?? 'v1' ) . '"';

		$if_none_match = sanitize_text_field( (string) $req->get_header( 'if-none-match' ) );
		if ( '' !== $if_none_match && $if_none_match === $etag ) {
			$res = new WP_REST_Response( null, 304 );
			$res->header( 'ETag', $etag );
			return $res;
		}

		$res = new WP_REST_Response( $index, 200 );
		$res->header( 'ETag', $etag );
		$res->header( 'Cache-Control', 'public, max-age=3600' );
		$res->header( 'X-LiteSpeed-Tag', 'eosite_haia_index' );
		return $res;
	}

	/**
	 * Handle public visitor chat queries across Tier 1 retrieval and Tier 2 RAG fallback.
	 */
	public static function handle_chat( WP_REST_Request $req ): WP_REST_Response {
		$hp = trim( (string) $req->get_param( 'hp' ) );
		if ( '' !== $hp ) {
			return new WP_REST_Response(
				array(
					'status'  => 'rejected',
					'message' => __( 'Invalid submission.', 'eosite-hybrid-ai-assistant' ),
				),
				400
			);
		}

		if ( ! Eosite_Haia_Security::verify_origin( $req ) ) {
			return new WP_REST_Response(
				array(
					'status'  => 'forbidden',
					'message' => __( 'Cross-origin request rejected.', 'eosite-hybrid-ai-assistant' ),
				),
				403
			);
		}

		$token = (string) $req->get_param( 'token' );
		if ( ! Eosite_Haia_Security::verify_public_token( $token ) && ! current_user_can( 'manage_options' ) ) {
			return new WP_REST_Response(
				array(
					'status'  => 'forbidden',
					'message' => __( 'Invalid or expired assistant session token.', 'eosite-hybrid-ai-assistant' ),
				),
				403
			);
		}

		$raw_image = $req->get_param( 'image' );
		$has_image = is_array( $raw_image ) && ! empty( $raw_image['data'] );
		$raw_query = (string) $req->get_param( 'query' );
		if ( $has_image && mb_strlen( trim( $raw_query ) ) < 2 ) {
			$raw_query = 'Analyze this WordPress or browser DevTools screenshot and list the root cause and fix steps.';
		}

		$safety = Eosite_Haia_Security::inspect_prompt_safety( $raw_query );
		if ( empty( $safety['safe'] ) ) {
			$code = 400;
			return new WP_REST_Response(
				array(
					'status'  => 'blocked',
					'reason'  => $safety['reason'],
					'message' => 'query_too_short' === $safety['reason']
						? __( 'Please enter at least 2 characters.', 'eosite-hybrid-ai-assistant' )
						: __( 'EOSITE Core only answers questions about EOSITE Digital tools, plugins, and engineering guides.', 'eosite-hybrid-ai-assistant' ),
				),
				$code
			);
		}

		$query = (string) $safety['query'];
		if ( ! $has_image && self::is_off_topic_query( $query ) ) {
			return new WP_REST_Response(
				array(
					'status' => 'ok',
					'is_ai'  => false,
					'no_cta' => true,
					'answer' => __( 'I can only help with WordPress, WooCommerce, website speed, technical SEO, and EOSITE Digital services or tools. Feel free to ask about your website performance, errors, or how to speed up your site.', 'eosite-hybrid-ai-assistant' ),
					'cards'  => array(),
					'cached' => false,
				),
				200
			);
		}

		$mode  = (string) $req->get_param( 'mode' );
		if ( ! in_array( $mode, array( 'auto', 'tier1', 'rag' ), true ) ) {
			$mode = 'auto';
		}

		$tier1 = Eosite_Haia_Retriever::classify_and_retrieve( $query, 4 );

		// Screenshot / error-log vision route (bypasses Tier 1 keyword short-circuit).
		if ( $has_image ) {
			$ip_hash = Eosite_Haia_Security::get_hashed_client_ip( $req );
			$rl      = Eosite_Haia_Security::check_rate_limits( $ip_hash, true );
			if ( empty( $rl['allowed'] ) ) {
				return new WP_REST_Response(
					array(
						'status'       => 'ok',
						'is_ai'        => false,
						'rate_limited' => true,
						'retry_after'  => (int) ( $rl['retry_after'] ?? 60 ),
						'answer'       => (string) ( $tier1['direct_answer'] ?? 'Rate limit reached. Please wait a moment and retry.' ),
						'cards'        => self::filter_public_cards( $query, (array) ( $tier1['cards'] ?? array() ) ),
					),
					200
				);
			}
			$visionChunks = self::merge_rag_chunks(
				(array) ( $tier1['playbook_chunks'] ?? array() ),
				(array) ( $tier1['chunks'] ?? array() )
			);
			$vision = Eosite_Haia_Proxy::analyze_image( $query, $raw_image, $visionChunks );
			return new WP_REST_Response(
				array(
					'status' => 'ok',
					'is_ai'  => ( 'tier2_ai' === (string) ( $vision['status'] ?? '' ) ),
					'answer' => (string) ( $vision['answer'] ?? '' ),
					'cards'  => self::filter_public_cards( $query, (array) ( $tier1['cards'] ?? array() ) ),
					'cached' => false,
				),
				200
			);
		}

		// Tier 1 short-circuit: zero AI latency & zero cost.
		if ( 'tier1' === $mode || ( 'auto' === $mode && empty( $tier1['should_escalate'] ) ) ) {
			return new WP_REST_Response(
				array(
					'status' => 'ok',
					'is_ai'  => false,
					'answer' => (string) ( $tier1['direct_answer'] ?? '' ),
					'cards'  => self::filter_public_cards( $query, (array) ( $tier1['cards'] ?? array() ) ),
					'cached' => false,
				),
				200
			);
		}

		// Rate limit check applies only before invoking Tier 2 AI synthesis.
		$ip_hash = Eosite_Haia_Security::get_hashed_client_ip( $req );
		$rl      = Eosite_Haia_Security::check_rate_limits( $ip_hash, true );
		if ( empty( $rl['allowed'] ) ) {
			return new WP_REST_Response(
				array(
					'status'       => 'ok',
					'is_ai'        => false,
					'rate_limited' => true,
					'retry_after'  => (int) ( $rl['retry_after'] ?? 60 ),
					'answer'       => (string) ( $tier1['direct_answer'] ?? '' ),
					'cards'        => self::filter_public_cards( $query, (array) ( $tier1['cards'] ?? array() ) ),
				),
				200
			);
		}

		$history   = $req->get_param( 'history' );
		$history   = is_array( $history ) ? $history : array();
		$probe     = Eosite_Haia_Retriever::probe_target_url_if_requested( $query );
		$ragChunks = self::merge_rag_chunks(
			(array) ( $tier1['playbook_chunks'] ?? array() ),
			(array) ( $tier1['chunks'] ?? array() )
		);

		$tier2 = Eosite_Haia_Proxy::synthesize(
			$query,
			$ragChunks,
			$history,
			$probe
		);

		return new WP_REST_Response(
			array(
				'status' => 'ok',
				'is_ai'  => ( 'tier2_ai' === (string) ( $tier2['status'] ?? '' ) ),
				'answer' => (string) ( $tier2['answer'] ?? ( $tier1['direct_answer'] ?? '' ) ),
				'cards'  => self::filter_public_cards( $query, (array) ( $tier1['cards'] ?? array() ) ),
				'cached' => ! empty( $tier2['cached'] ),
			),
			200
		);
	}

	/**
	 * Admin REST: Rebuild knowledge index immediately.
	 */
	public static function handle_admin_rebuild(): WP_REST_Response {
		$start = microtime( true );
		$index = Eosite_Haia_Indexer::build_index( true );
		Eosite_Haia_Playbooks::get_chunks( true );
		$pb    = Eosite_Haia_Playbooks::get_stats();
		$ms    = round( ( microtime( true ) - $start ) * 1000, 1 );

		return rest_ensure_response(
			array(
				'rebuilt'          => true,
				'count'            => (int) ( $index['count'] ?? 0 ),
				'playbook_files'   => (int) $pb['files'],
				'playbook_chunks'  => (int) $pb['chunks'],
				'etag'             => (string) ( $index['etag'] ?? '' ),
				'duration_ms'      => $ms,
			)
		);
	}

	/**
	 * Admin REST: Purge cached answers, index transient, and server playbook cache.
	 */
	public static function handle_admin_purge(): WP_REST_Response {
		delete_transient( 'eosite_haia_index_cache' );
		Eosite_Haia_Playbooks::purge_cache();
		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) ) {
			$like_val = $wpdb->esc_like( '_transient_eosite_haia_ans_' ) . '%';
			$like_exp = $wpdb->esc_like( '_transient_timeout_eosite_haia_ans_' ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
					$like_val,
					$like_exp
				)
			);
		}
		do_action( 'litespeed_purge_tag', 'eosite_haia_index' );
		return rest_ensure_response( array( 'purged' => true ) );
	}

	/**
	 * Admin REST: Live Tier 1 / Tier 2 sandbox test with latency telemetry.
	 */
	public static function handle_admin_test( WP_REST_Request $req ): WP_REST_Response {
		$start = microtime( true );
		$query = eosite_haia_sanitize_query_text( (string) $req->get_param( 'query' ) );
		$mode  = sanitize_key( (string) $req->get_param( 'mode' ) );

		$safety = Eosite_Haia_Security::inspect_prompt_safety( $query );
		if ( empty( $safety['safe'] ) ) {
			return new WP_REST_Response(
				array(
					'status'      => 'blocked',
					'reason'      => $safety['reason'],
					'duration_ms' => round( ( microtime( true ) - $start ) * 1000, 1 ),
				),
				200
			);
		}

		$tier1 = Eosite_Haia_Retriever::classify_and_retrieve( (string) $safety['query'], 4 );
		if ( 'tier1' === $mode || ( 'auto' === $mode && empty( $tier1['should_escalate'] ) ) ) {
			return rest_ensure_response(
				array(
					'status'      => 'tier1_direct',
					'provider'    => 'local_index',
					'model'       => 'bm25-lite',
					'answer'      => $tier1['direct_answer'],
					'cards'       => $tier1['cards'],
					'top_score'   => $tier1['top_score'],
					'reason'      => $tier1['reason'],
					'duration_ms' => round( ( microtime( true ) - $start ) * 1000, 1 ),
				)
			);
		}

		$probe     = Eosite_Haia_Retriever::probe_target_url_if_requested( (string) $safety['query'] );
		$ragChunks = self::merge_rag_chunks(
			(array) ( $tier1['playbook_chunks'] ?? array() ),
			(array) ( $tier1['chunks'] ?? array() )
		);
		$tier2 = Eosite_Haia_Proxy::synthesize( (string) $safety['query'], $ragChunks, array(), $probe );
		return rest_ensure_response(
			array(
				'status'      => $tier2['status'],
				'provider'    => $tier2['provider'],
				'model'       => $tier2['model'],
				'answer'      => $tier2['answer'],
				'cards'       => $tier1['cards'],
				'top_score'   => $tier1['top_score'],
				'reason'      => $tier2['reason'] ?? $tier1['reason'],
				'cached'      => ! empty( $tier2['cached'] ),
				'duration_ms' => round( ( microtime( true ) - $start ) * 1000, 1 ),
			)
		);
	}

	/**
	 * Detect clearly off-topic non-web queries (poems, politics, stories, etc.) so they are
	 * politely refused without generating off-topic content or appending sales CTAs.
	 */
	private static function is_off_topic_query( string $query ): bool {
		$has_web_topic = 1 === preg_match( '/\b(wordpress|woocommerce|elementor|eosite|plugin|theme|website|site|speed|seo|cwv|ttfb|lcp|cls|inp|php|mysql|cloudflare|hosting|ssl|dns|smtp|price|pricing|sprint|retainer|quote|audit|500|502|403|404)\b/i', $query );
		if ( $has_web_topic ) {
			return false;
		}
		return 1 === preg_match( '/\b(poem|poetry|haiku|sonnet|politics|political|election|president|prime\s+minister|parliament|government|war\b|crypto|bitcoin|stock\s+market|write\s+a\s+story|novel|song\s+lyrics|sports|football|cricket|celebrity|horoscope|joke)\b/i', $query );
	}

	/**
	 * Filter public resource cards: suppress low-relevance matches and return exact
	 * Services + Contact cards on pricing/quote/hire queries.
	 *
	 * @param string                           $query Visitor query.
	 * @param array<int, array<string, mixed>> $cards Raw retrieved cards.
	 * @return array<int, array<string, mixed>>
	 */
	private static function filter_public_cards( string $query, array $cards ): array {
		if ( 1 === preg_match( '/\b(price|pricing|cost|quote|hire|retainer|sprint|care\s+plan|how\s+much)\b/i', $query ) ) {
			return array(
				array(
					'id'      => 'eosite-services',
					'kind'    => 'page',
					'badge'   => 'PRICING',
					'title'   => 'EOSITE Services & Published Pricing',
					'url'     => 'https://eosite.com/services/',
					'summary' => 'Quick fixes ($49–$199), speed optimization ($99–$199), fixed sprints ($149–$499), care plans ($79–$199/mo), and retainers (from $1,100/mo).',
					'score'   => 1.0,
				),
				array(
					'id'      => 'eosite-contact',
					'kind'    => 'page',
					'badge'   => 'QUOTE',
					'title'   => 'Request an Exact Quote',
					'url'     => 'https://eosite.com/contact/?scope=quick-fix',
					'summary' => 'Share your name, email, and site URL for a scoped reply under 4 business hours.',
					'score'   => 0.99,
				),
			);
		}

		$filtered = array();
		foreach ( $cards as $card ) {
			if ( ! is_array( $card ) || empty( $card['url'] ) ) {
				continue;
			}
			$score = isset( $card['score'] ) ? (float) $card['score'] : 0.0;
			if ( $score < 0.45 ) {
				continue;
			}
			$filtered[] = $card;
			if ( count( $filtered ) >= 2 ) {
				break;
			}
		}
		return $filtered;
	}

	/**
	 * Merge up to 3 server-only playbook chunks with up to 2 public site chunks (max 5 total).
	 *
	 * @param array<int, array<string, mixed>> $playbooks Playbook chunks.
	 * @param array<int, array<string, mixed>> $site      Site index chunks.
	 * @return array<int, array<string, mixed>>
	 */
	private static function merge_rag_chunks( array $playbooks, array $site ): array {
		$merged = array();
		foreach ( array_slice( $playbooks, 0, 3 ) as $pb ) {
			$merged[] = $pb;
		}
		$site_added = 0;
		foreach ( $site as $sc ) {
			if ( count( $merged ) >= 5 || ( count( $playbooks ) >= 3 && $site_added >= 2 ) ) {
				break;
			}
			$merged[] = $sc;
			++$site_added;
		}
		return $merged;
	}
}