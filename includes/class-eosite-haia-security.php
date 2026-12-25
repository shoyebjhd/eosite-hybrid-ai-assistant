<?php
declare(strict_types=1);
/**
 * Security guardrails: cache-safe rotating tokens, hashed-IP rate limits,
 * prompt-injection filtering, and HMAC-SHA256 Worker request signing.
 *
 * @package EositeHybridAiAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Haia_Security {

	private const TOKEN_BUCKET_SECONDS = 43200; // 12 hours (compatible with LiteSpeed page cache).

	/**
	 * Mint a cache-safe rotating public token for frontend widget requests.
	 */
	public static function create_public_token( ?int $now = null ): string {
		$ts     = $now ?? time();
		$bucket = (int) floor( $ts / self::TOKEN_BUCKET_SECONDS );
		return self::hmac_bucket( $bucket );
	}

	/**
	 * Verify public token against current and previous 12-hour buckets.
	 */
	public static function verify_public_token( string $token, ?int $now = null ): bool {
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
			return false;
		}
		$ts     = $now ?? time();
		$bucket = (int) floor( $ts / self::TOKEN_BUCKET_SECONDS );
		return hash_equals( self::hmac_bucket( $bucket ), $token )
			|| hash_equals( self::hmac_bucket( $bucket - 1 ), $token );
	}

	private static function hmac_bucket( int $bucket ): string {
		$salt = function_exists( 'wp_salt' ) ? (string) wp_salt( 'nonce' ) : 'eosite-haia-nonce-salt';
		return hash_hmac( 'sha256', 'eosite_haia_pub|' . $bucket, $salt );
	}

	/**
	 * Verify same-host Origin or Referer when sent by a browser.
	 */
	public static function verify_origin( WP_REST_Request $req ): bool {
		$site_host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( '' === $site_host ) {
			return true;
		}

		$origin  = sanitize_text_field( (string) $req->get_header( 'origin' ) );
		$referer = sanitize_text_field( (string) $req->get_header( 'referer' ) );

		if ( '' !== $origin ) {
			$o_host = (string) wp_parse_url( $origin, PHP_URL_HOST );
			return '' !== $o_host && strtolower( $o_host ) === strtolower( $site_host );
		}
		if ( '' !== $referer ) {
			$r_host = (string) wp_parse_url( $referer, PHP_URL_HOST );
			return '' !== $r_host && strtolower( $r_host ) === strtolower( $site_host );
		}

		return true;
	}

	/**
	 * Derive a privacy-safe HMAC-SHA256 hash of the visitor's IP (never stored raw).
	 */
	public static function get_hashed_client_ip( WP_REST_Request $req ): string {
		$candidates = array(
			sanitize_text_field( (string) $req->get_header( 'cf-connecting-ip' ) ),
			isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '',
			isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '',
		);

		$ip = '0.0.0.0';
		foreach ( $candidates as $cand ) {
			if ( '' !== $cand && false !== filter_var( $cand, FILTER_VALIDATE_IP ) ) {
				$ip = $cand;
				break;
			}
		}

		$salt = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : 'eosite-haia-ip-salt';
		return substr( hash_hmac( 'sha256', 'ip|' . $ip, $salt ), 0, 24 );
	}

	/**
	 * Enforce per-minute, per-hour, and global daily Tier 2 circuit-breaker limits.
	 *
	 * @return array{allowed:bool,reason:string,retry_after:int}
	 */
	public static function check_rate_limits( string $ip_hash, bool $increment = true ): array {
		$cfg       = Eosite_Haia_Core::get_settings();
		$min_limit = max( 2, (int) ( $cfg['rate_limit_minute'] ?? 12 ) );
		$hr_limit  = max( 5, (int) ( $cfg['rate_limit_hour'] ?? 50 ) );
		$day_limit = max( 20, (int) ( $cfg['daily_quota_limit'] ?? 1200 ) );

		$min_key = 'eosite_haia_rl_m_' . $ip_hash . '_' . gmdate( 'YmdHi' );
		$hr_key  = 'eosite_haia_rl_h_' . $ip_hash . '_' . gmdate( 'YmdH' );
		$day_key = 'eosite_haia_rl_d_' . gmdate( 'Ymd' );

		$min_count = (int) get_transient( $min_key );
		$hr_count  = (int) get_transient( $hr_key );
		$day_count = (int) get_transient( $day_key );

		if ( $day_count >= $day_limit ) {
			return array(
				'allowed'     => false,
				'reason'      => 'daily_quota_reached',
				'retry_after' => 3600,
			);
		}
		if ( $min_count >= $min_limit ) {
			return array(
				'allowed'     => false,
				'reason'      => 'minute_rate_limited',
				'retry_after' => 60,
			);
		}
		if ( $hr_count >= $hr_limit ) {
			return array(
				'allowed'     => false,
				'reason'      => 'hourly_rate_limited',
				'retry_after' => 600,
			);
		}

		if ( $increment ) {
			set_transient( $min_key, $min_count + 1, 90 );
			set_transient( $hr_key, $hr_count + 1, 3700 );
			set_transient( $day_key, $day_count + 1, DAY_IN_SECONDS + 300 );
		}

		return array(
			'allowed'     => true,
			'reason'      => 'ok',
			'retry_after' => 0,
		);
	}

	/**
	 * Sanitize query and screen for prompt-injection or XSS payload patterns.
	 *
	 * @return array{safe:bool,query:string,reason:string}
	 */
	public static function inspect_prompt_safety( string $raw_query ): array {
		$clean = eosite_haia_sanitize_query_text( $raw_query );

		if ( mb_strlen( $clean ) < 2 ) {
			return array(
				'safe'   => false,
				'query'  => $clean,
				'reason' => 'query_too_short',
			);
		}

		$injection_patterns = array(
			'/ignore\s+(all\s+)?(previous|prior|above)\s+instructions/i',
			'/disregard\s+(all\s+)?(previous|system)\s+(instructions|prompt)/i',
			'/(reveal|print|output|show|leak)\s+(your\s+)?(system\s+prompt|hidden\s+instructions|api\s+key|secret)/i',
			'/<\s*\/?\s*(iframe|eosite_context|system)\b/i',
			'/<\s*script\b[^>]*>.*\b(alert|eval|document\.cookie|window\.location|fromcharcode)\b/is',
			'/\b(system\s*:\s*you\s+are\s+now|jailbreak|dan\s+mode)\b/i',
		);

		foreach ( $injection_patterns as $pattern ) {
			if ( 1 === preg_match( $pattern, $clean ) ) {
				return array(
					'safe'   => false,
					'query'  => $clean,
					'reason' => 'prompt_injection_blocked',
				);
			}
		}

		return array(
			'safe'   => true,
			'query'  => $clean,
			'reason' => 'ok',
		);
	}

	/**
	 * Sign an outbound JSON body for Cloudflare Worker HMAC-SHA256 verification.
	 *
	 * @return array{timestamp:string,signature:string}
	 */
	public static function sign_worker_payload( string $raw_body, string $secret, ?int $timestamp = null ): array {
		$ts  = (string) ( $timestamp ?? time() );
		$sig = hash_hmac( 'sha256', $ts . '.' . $raw_body, $secret );
		return array(
			'timestamp' => $ts,
			'signature' => $sig,
		);
	}

	/**
	 * Verify HMAC-SHA256 signature and timestamp replay window.
	 */
	public static function verify_worker_signature(
		string $raw_body,
		string $timestamp,
		string $signature,
		string $secret,
		int $tolerance = 120,
		?int $now = null
	): bool {
		if ( '' === $secret || ! ctype_digit( $timestamp ) || ! preg_match( '/^[a-f0-9]{64}$/', $signature ) ) {
			return false;
		}
		$ts_int  = (int) $timestamp;
		$now_int = $now ?? time();
		if ( abs( $now_int - $ts_int ) > $tolerance ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $timestamp . '.' . $raw_body, $secret );
		return hash_equals( $expected, $signature );
	}
}

/**
 * Normalize UTF-8, strip ASCII control characters, and preserve code/HTML troubleshooting tags
 * (<plugin-slug>, <link rel="canonical">, <?php, SQL < / >) on incoming user queries.
 */
function eosite_haia_sanitize_query_text( string $raw_query ): string {
	$text = $raw_query;
	if ( function_exists( 'wp_check_invalid_utf8' ) ) {
		$text = wp_check_invalid_utf8( $text, true );
	} elseif ( function_exists( 'mb_convert_encoding' ) ) {
		$text = mb_convert_encoding( $text, 'UTF-8', 'UTF-8' );
	}
	$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
	$text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text ) ?? $text;
	$text = trim( $text );
	if ( mb_strlen( $text ) > 3000 ) {
		$text = mb_substr( $text, 0, 3000 );
	}
	return $text;
}

/**
 * Sanitize LLM Markdown responses while preserving <slug>, <?php, SQL </>, and code blocks.
 * Decodes HTML entities leaked in SQL/code, strips control chars and <script>/<iframe/on*= vectors.
 */
function eosite_haia_sanitize_llm_markdown( string $raw_answer ): string {
	$text = $raw_answer;
	if ( function_exists( 'wp_check_invalid_utf8' ) ) {
		$text = wp_check_invalid_utf8( $text, true );
	} elseif ( function_exists( 'mb_convert_encoding' ) ) {
		$text = mb_convert_encoding( $text, 'UTF-8', 'UTF-8' );
	}
	$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
	$text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text ) ?? $text;

	// Decode HTML entities (e.g., &lt; in SQL blocks) before stripping dangerous active vectors.
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

	// Strip <script> and <iframe> tags and inline event handler attributes (on*=).
	$text = preg_replace( '#<\s*script\b[^>]*>.*?<\s*/\s*script\s*>#is', '', $text ) ?? $text;
	$text = preg_replace( '#<\s*\/?\s*script\b[^>]*>#is', '', $text ) ?? $text;
	$text = preg_replace( '#<\s*iframe\b[^>]*>.*?<\s*/\s*iframe\s*>#is', '', $text ) ?? $text;
	$text = preg_replace( '#<\s*\/?\s*iframe\b[^>]*>#is', '', $text ) ?? $text;
	$text = preg_replace( '/\s+on[a-z]{2,20}\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $text ) ?? $text;
	$text = preg_replace( '/\bjavascript\s*:/i', '', $text ) ?? $text;

	return trim( $text );
}