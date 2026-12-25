<?php
declare(strict_types=1);
/**
 * Core configuration, encryption helpers, and privacy/indexing filters.
 *
 * @package EositeHybridAiAssistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Eosite_Haia_Core {

	public const SECRET_MASK = '••••••••';

	/**
	 * Return default plugin configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_settings(): array {
		return array(
			'enabled'                 => true,
			'bot_name'                => 'EO-Pilot',
			'bot_subtitle'            => 'Instant Docs & Tool Assistant',
			'welcome_message'         => 'Ask about our free developer tools, open-source WordPress plugins, Core Web Vitals optimization, or project sprints.',
			'position'                => 'bottom-right',
			'theme_mode'              => 'auto',
			'starter_prompts'         => array(
				'Fix WordPress 500 error or slow checkout',
				'Diagnose my site TTFB, SSL & SEO',
				'Fix wp_options autoload & Redis cache',
				'View agency partner kits & sprint pricing',
			),
			'indexed_post_types'      => array( 'post', 'page', 'case_study' ),
			'excluded_slugs'          => array( 'cart', 'checkout', 'my-account', 'privacy-policy', 'cookie-policy', 'terms-of-service' ),
			'include_default_catalog' => true,
			'enable_tier2'            => true,
			'worker_url'              => '',
			'proxy_secret_enc'        => '',
			'gemini_key_enc'          => '',
			'gemini_model'            => 'gemini-3.5-flash-lite',
			'rate_limit_minute'       => 12,
			'rate_limit_hour'         => 50,
			'daily_quota_limit'       => 1200,
			'custom_faqs'             => array(
				array(
					'title'    => 'About Abdullah Al Shoyeb & EOSITE Digital',
					'url'      => '/about/',
					'summary'  => 'EOSITE Digital (eosite.com) is founded and led by Abdullah Al Shoyeb, Senior WordPress, WooCommerce & Core Web Vitals Architect. Contact: admin@eosite.com or /contact/.',
					'keywords' => 'owner, founder, ceo, creator, built, made, developer, abdullah, shoyeb, contact, email, team',
				),
				array(
					'title'    => 'EOSITE Digital Engineering & Fixed-Scope Sprints',
					'url'      => '/services/',
					'summary'  => 'EOSITE Digital delivers sub-150ms TTFB WordPress engineering, WooCommerce scaling, Core Web Vitals 95+ tuning, and fixed-scope agency white-label sprints led by Abdullah Al Shoyeb.',
					'keywords' => 'hire, pricing, sprint, retainer, services, agency, abdullah, cost, contact, speed',
				),
				array(
					'title'    => 'Agency White-Label Partner Kit',
					'url'      => '/agency-partner/',
					'summary'  => 'White-label senior WordPress & WooCommerce development partner for UK, Ireland, USA, and Australia digital agencies with NDA protection and zero-bloat QA handoffs.',
					'keywords' => 'agency partner, white label, subcontract, ireland, uk, usa, australia',
				),
				array(
					'title'    => 'Quick Fixes & Single-Task WordPress Triage',
					'url'      => '/quick-fixes/',
					'summary'  => 'Rapid diagnostic triage and fixes for critical PHP errors, WooCommerce checkout bottlenecks, autoload bloat, mixed content, and Core Web Vitals regressions.',
					'keywords' => 'quick fix, triage, bug, error, slow admin, checkout slow',
				),
			),
		);
	}

	/**
	 * Merge stored non-autoloaded settings with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		$saved = get_option( EOSITE_HAIA_OPT_SETTINGS, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::get_default_settings(), $saved );
	}

	/**
	 * Sanitize and persist plugin settings non-autoloaded.
	 *
	 * @param array<string, mixed> $input Raw sanitized/unslashed input array.
	 * @return array<string, mixed>
	 */
	public static function save_settings( array $input ): array {
		$current  = self::get_settings();
		$defaults = self::get_default_settings();

		$bot_name     = sanitize_text_field( (string) ( $input['bot_name'] ?? $current['bot_name'] ) );
		$bot_subtitle = sanitize_text_field( (string) ( $input['bot_subtitle'] ?? $current['bot_subtitle'] ) );
		$welcome      = sanitize_textarea_field( (string) ( $input['welcome_message'] ?? $current['welcome_message'] ) );

		$position = sanitize_key( (string) ( $input['position'] ?? $current['position'] ) );
		if ( ! in_array( $position, array( 'bottom-left', 'bottom-right' ), true ) ) {
			$position = 'bottom-right';
		}

		$theme_mode = sanitize_key( (string) ( $input['theme_mode'] ?? $current['theme_mode'] ) );
		if ( ! in_array( $theme_mode, array( 'auto', 'dark', 'light' ), true ) ) {
			$theme_mode = 'auto';
		}

		$raw_prompts = $input['starter_prompts'] ?? $current['starter_prompts'];
		if ( is_string( $raw_prompts ) ) {
			$raw_prompts = preg_split( '/\r?\n/', $raw_prompts ) ?: array();
		}
		$starter_prompts = array();
		if ( is_array( $raw_prompts ) ) {
			foreach ( $raw_prompts as $line ) {
				$clean = sanitize_text_field( (string) $line );
				if ( '' !== $clean ) {
					$starter_prompts[] = $clean;
				}
				if ( count( $starter_prompts ) >= 6 ) {
					break;
				}
			}
		}

		$raw_types = $input['indexed_post_types'] ?? $current['indexed_post_types'];
		if ( is_string( $raw_types ) ) {
			$raw_types = explode( ',', $raw_types );
		}
		$indexed_post_types = array();
		if ( is_array( $raw_types ) ) {
			foreach ( $raw_types as $pt ) {
				$clean_pt = sanitize_key( (string) $pt );
				if ( '' !== $clean_pt ) {
					$indexed_post_types[] = $clean_pt;
				}
			}
		}
		if ( empty( $indexed_post_types ) ) {
			$indexed_post_types = $defaults['indexed_post_types'];
		}

		$raw_excl = $input['excluded_slugs'] ?? $current['excluded_slugs'];
		if ( is_string( $raw_excl ) ) {
			$raw_excl = preg_split( '/[,\r\n]+/', $raw_excl ) ?: array();
		}
		$excluded_slugs = array();
		if ( is_array( $raw_excl ) ) {
			foreach ( $raw_excl as $slug ) {
				$clean_slug = sanitize_title( (string) $slug );
				if ( '' !== $clean_slug ) {
					$excluded_slugs[] = $clean_slug;
				}
			}
		}

		$worker_url_raw = trim( (string) ( $input['worker_url'] ?? $current['worker_url'] ) );
		$worker_url     = '';
		if ( '' !== $worker_url_raw ) {
			$candidate = esc_url_raw( $worker_url_raw, array( 'https', 'http' ) );
			if ( '' !== $candidate && false !== wp_http_validate_url( $candidate ) ) {
				$worker_url = $candidate;
			} else {
				$worker_url = (string) $current['worker_url'];
			}
		}

		$proxy_secret_enc = (string) $current['proxy_secret_enc'];
		if ( array_key_exists( 'proxy_secret', $input ) ) {
			$raw_secret = trim( (string) $input['proxy_secret'] );
			if ( '' === $raw_secret ) {
				$proxy_secret_enc = '';
			} elseif ( self::SECRET_MASK !== $raw_secret ) {
				$proxy_secret_enc = self::encrypt_secret( $raw_secret );
			}
		}

		$gemini_key_enc = (string) $current['gemini_key_enc'];
		if ( array_key_exists( 'gemini_key', $input ) ) {
			$raw_key = trim( (string) $input['gemini_key'] );
			if ( '' === $raw_key ) {
				$gemini_key_enc = '';
			} elseif ( self::SECRET_MASK !== $raw_key ) {
				$gemini_key_enc = self::encrypt_secret( $raw_key );
			}
		}

		$gemini_model = sanitize_text_field( (string) ( $input['gemini_model'] ?? $current['gemini_model'] ) );
		if ( '' === $gemini_model || ! preg_match( '/^[a-zA-Z0-9._-]{3,64}$/', $gemini_model ) ) {
			$gemini_model = $defaults['gemini_model'];
		}

		$faqs = $current['custom_faqs'];
		if ( isset( $input['custom_faqs'] ) && is_array( $input['custom_faqs'] ) ) {
			$clean_faqs = array();
			foreach ( $input['custom_faqs'] as $faq ) {
				if ( ! is_array( $faq ) ) {
					continue;
				}
				$title   = sanitize_text_field( (string) ( $faq['title'] ?? '' ) );
				$url     = esc_url_raw( (string) ( $faq['url'] ?? '/' ) );
				$summary = sanitize_textarea_field( (string) ( $faq['summary'] ?? '' ) );
				$kw      = sanitize_text_field( (string) ( $faq['keywords'] ?? '' ) );
				if ( '' !== $title && '' !== $summary ) {
					$clean_faqs[] = array(
						'title'    => $title,
						'url'      => $url,
						'summary'  => $summary,
						'keywords' => $kw,
					);
				}
			}
			$faqs = $clean_faqs;
		}

		$merged = array(
			'enabled'                 => array_key_exists( 'enabled', $input ) ? ! empty( $input['enabled'] ) : ! empty( $current['enabled'] ),
			'bot_name'                => '' !== $bot_name ? $bot_name : $defaults['bot_name'],
			'bot_subtitle'            => '' !== $bot_subtitle ? $bot_subtitle : $defaults['bot_subtitle'],
			'welcome_message'         => '' !== $welcome ? $welcome : $defaults['welcome_message'],
			'position'                => $position,
			'theme_mode'              => $theme_mode,
			'starter_prompts'         => ! empty( $starter_prompts ) ? $starter_prompts : $defaults['starter_prompts'],
			'indexed_post_types'      => array_values( array_unique( $indexed_post_types ) ),
			'excluded_slugs'          => array_values( array_unique( $excluded_slugs ) ),
			'include_default_catalog' => array_key_exists( 'include_default_catalog', $input ) ? ! empty( $input['include_default_catalog'] ) : ! empty( $current['include_default_catalog'] ),
			'enable_tier2'            => array_key_exists( 'enable_tier2', $input ) ? ! empty( $input['enable_tier2'] ) : ! empty( $current['enable_tier2'] ),
			'worker_url'              => $worker_url,
			'proxy_secret_enc'        => $proxy_secret_enc,
			'gemini_key_enc'          => $gemini_key_enc,
			'gemini_model'            => $gemini_model,
			'rate_limit_minute'       => max( 2, min( 120, absint( $input['rate_limit_minute'] ?? $current['rate_limit_minute'] ) ) ),
			'rate_limit_hour'         => max( 5, min( 600, absint( $input['rate_limit_hour'] ?? $current['rate_limit_hour'] ) ) ),
			'daily_quota_limit'       => max( 20, min( 50000, absint( $input['daily_quota_limit'] ?? $current['daily_quota_limit'] ) ) ),
			'custom_faqs'             => $faqs,
		);

		update_option( EOSITE_HAIA_OPT_SETTINGS, $merged, false );
		return $merged;
	}

	/**
	 * Resolve Cloudflare Worker URL from wp-config constant first, then settings.
	 */
	public static function get_worker_url(): string {
		if ( defined( 'EOSITE_HAIA_WORKER_URL' ) && is_string( EOSITE_HAIA_WORKER_URL ) && '' !== trim( EOSITE_HAIA_WORKER_URL ) ) {
			return trim( EOSITE_HAIA_WORKER_URL );
		}
		$cfg = self::get_settings();
		return trim( (string) ( $cfg['worker_url'] ?? '' ) );
	}

	/**
	 * Resolve shared Worker HMAC secret from wp-config constant first, then encrypted option.
	 */
	public static function get_proxy_secret(): string {
		if ( defined( 'EOSITE_HAIA_PROXY_SECRET' ) && is_string( EOSITE_HAIA_PROXY_SECRET ) && '' !== trim( EOSITE_HAIA_PROXY_SECRET ) ) {
			return trim( EOSITE_HAIA_PROXY_SECRET );
		}
		$cfg = self::get_settings();
		return self::decrypt_secret( (string) ( $cfg['proxy_secret_enc'] ?? '' ) );
	}

	/**
	 * Resolve optional Google AI Studio API key from wp-config constant first, then encrypted option.
	 */
	public static function get_gemini_key(): string {
		if ( defined( 'EOSITE_HAIA_GEMINI_KEY' ) && is_string( EOSITE_HAIA_GEMINI_KEY ) && '' !== trim( EOSITE_HAIA_GEMINI_KEY ) ) {
			return trim( EOSITE_HAIA_GEMINI_KEY );
		}
		$cfg = self::get_settings();
		return self::decrypt_secret( (string) ( $cfg['gemini_key_enc'] ?? '' ) );
	}

	/**
	 * Derive a 32-byte encryption key from WordPress auth salt.
	 */
	private static function get_encryption_key(): string {
		$salt = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : 'eosite-haia-fallback-salt';
		return hash( 'sha256', 'eosite_haia_secret_v1|' . $salt, true );
	}

	/**
	 * Encrypt a server-side secret using Sodium or OpenSSL AES-256-GCM.
	 */
	public static function encrypt_secret( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}
		$key = self::get_encryption_key();
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plaintext, $nonce, $key );
			return 's1:' . base64_encode( $nonce . $cipher );
		}
		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv  = random_bytes( 12 );
			$tag = '';
			$enc = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			if ( false !== $enc ) {
				return 'o1:' . base64_encode( $iv . $tag . $enc );
			}
		}
		return 'h1:' . base64_encode( $plaintext );
	}

	/**
	 * Decrypt a previously encrypted secret safely.
	 */
	public static function decrypt_secret( string $encoded ): string {
		if ( '' === $encoded ) {
			return '';
		}
		$key = self::get_encryption_key();
		if ( str_starts_with( $encoded, 's1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$raw = base64_decode( substr( $encoded, 3 ), true );
			if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return '';
			}
			$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
			return false !== $plain ? $plain : '';
		}
		if ( str_starts_with( $encoded, 'o1:' ) && function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( substr( $encoded, 3 ), true );
			if ( false === $raw || strlen( $raw ) <= 28 ) {
				return '';
			}
			$iv    = substr( $raw, 0, 12 );
			$tag   = substr( $raw, 12, 16 );
			$enc   = substr( $raw, 28 );
			$plain = openssl_decrypt( $enc, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			return false !== $plain ? $plain : '';
		}
		if ( str_starts_with( $encoded, 'h1:' ) ) {
			$plain = base64_decode( substr( $encoded, 3 ), true );
			return false !== $plain ? $plain : '';
		}
		return '';
	}

	/**
	 * Enforce strict privacy, password, and SEO noindex exclusions.
	 *
	 * @param object $post WordPress post-like object.
	 */
	public static function is_post_excluded( object $post ): bool {
		$post_id = isset( $post->ID ) ? (int) $post->ID : 0;
		if ( $post_id <= 0 ) {
			return true;
		}
		if ( ( $post->post_status ?? '' ) !== 'publish' ) {
			return true;
		}
		if ( ! empty( $post->post_password ) || ( function_exists( 'post_password_required' ) && post_password_required( $post_id ) ) ) {
			return true;
		}

		$cfg            = self::get_settings();
		$excluded_slugs = array_map( 'strval', (array) ( $cfg['excluded_slugs'] ?? array() ) );
		$slug           = sanitize_title( (string) ( $post->post_name ?? '' ) );
		if ( '' !== $slug && in_array( $slug, $excluded_slugs, true ) ) {
			return true;
		}

		// Strict brand separation: exclude any residual mistculture content from EOSITE chatbot index.
		$brand_haystack = $slug . ' ' . (string) ( $post->post_title ?? '' ) . ' ' . (string) ( $post->post_content ?? '' );
		if ( false !== stripos( $brand_haystack, 'mistculture' ) ) {
			return true;
		}

		$noindex_keys = array(
			'_seopress_robots_index'       => 'yes',
			'_eosite_rflow_noindex'        => '1',
			'_yoast_wpseo_meta-robots-noindex' => '1',
			'_eosite_mcp_exclude'          => '1',
			'_eosite_haia_exclude'         => '1',
		);

		foreach ( $noindex_keys as $meta_key => $blocked_value ) {
			$val = (string) get_post_meta( $post_id, $meta_key, true );
			if ( $blocked_value === $val ) {
				return true;
			}
		}

		return false;
	}
}