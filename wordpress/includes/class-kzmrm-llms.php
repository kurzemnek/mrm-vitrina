<?php
/**
 * Dynamic /llms.txt (< 32 KiB MRM v2.0), /llms-full.txt, and AI robots.txt generator.
 *
 * @package MRM_Vitrina
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves /llms.txt and /llms-full.txt with transient caching and byte-budget enforcement.
 */
class KZMRM_LLMS {

	/**
	 * Transient cache key for compact /llms.txt.
	 *
	 * @var string
	 */
	const CACHE_KEY_COMPACT = 'kzmrm_llms_txt_cache';

	/**
	 * Transient cache key for full /llms-full.txt.
	 *
	 * @var string
	 */
	const CACHE_KEY_FULL = 'kzmrm_llms_full_txt_cache';

	/**
	 * Cache lifetime in seconds (6 hours).
	 *
	 * @var int
	 */
	const CACHE_TTL = 21600;

	/**
	 * Supported AI & search crawlers for robots.txt directives.
	 *
	 * @var array<int, string>
	 */
	const AI_BOTS = array(
		'OAI-SearchBot',
		'ChatGPT-User',
		'GPTBot',
		'ClaudeBot',
		'PerplexityBot',
		'Google-Extended',
		'Applebot-Extended',
		'Yandex',
	);

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrites' ) );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_llms' ), 1 );
		add_filter( 'robots_txt', array( __CLASS__, 'filter_robots_txt' ), 20, 2 );

		// Automatic cache invalidation hooks.
		add_action( 'save_post', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'trashed_post', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'woocommerce_new_product', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'woocommerce_delete_product', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'created_product_cat', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'edited_product_cat', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'delete_product_cat', array( __CLASS__, 'invalidate_cache' ) );
	}

	/**
	 * Register clean URL rewrite rules for /llms.txt and /llms-full.txt.
	 *
	 * @return void
	 */
	public static function register_rewrites() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?mrm_llms=1', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?mrm_llms=full', 'top' );
	}

	/**
	 * Register mrm_llms public query variable.
	 *
	 * @param array<int, string> $vars Public query variables.
	 * @return array<int, string>
	 */
	public static function register_query_vars( $vars ) {
		$vars[] = 'mrm_llms';
		return $vars;
	}

	/**
	 * Invalidate cached /llms.txt and /llms-full.txt transients.
	 *
	 * @return void
	 */
	public static function invalidate_cache() {
		delete_transient( self::CACHE_KEY_COMPACT );
		delete_transient( self::CACHE_KEY_FULL );
	}

	/**
	 * Intercept /llms.txt, /llms-full.txt, or ?mrm_llms=1|full requests and serve plain text.
	 *
	 * @return void
	 */
	public static function maybe_serve_llms() {
		$settings = KZMRM_Settings::get_settings();
		if ( empty( $settings['enable_llms'] ) ) {
			return;
		}

		$mode = '';
		if ( function_exists( 'get_query_var' ) ) {
			$qv = get_query_var( 'mrm_llms', '' );
			if ( is_string( $qv ) && '' !== $qv ) {
				$mode = sanitize_key( $qv );
			}
		}

		// Fallback to ?mrm_llms=1 or ?mrm_llms=full when rewrite rules have not been flushed yet.
		if ( '' === $mode && isset( $_GET['mrm_llms'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$mode = sanitize_key( wp_unslash( $_GET['mrm_llms'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		if ( '1' !== $mode && 'full' !== $mode ) {
			return;
		}

		$is_full = ( 'full' === $mode );
		$content = $is_full ? self::get_llms_full_txt() : self::get_llms_txt();

		if ( ! headers_sent() ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: all' );
			header( 'Cache-Control: public, max-age=3600' );
		}

		// Output is plain text (text/plain; charset=utf-8), already sanitized for Markdown control characters.
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Get cached or freshly built /llms.txt (< 31,500 UTF-8 bytes).
	 *
	 * @return string
	 */
	public static function get_llms_txt() {
		$cached = get_transient( self::CACHE_KEY_COMPACT );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$content = self::build_llms_content( false );
		set_transient( self::CACHE_KEY_COMPACT, $content, self::CACHE_TTL );
		return $content;
	}

	/**
	 * Get cached or freshly built /llms-full.txt.
	 *
	 * @return string
	 */
	public static function get_llms_full_txt() {
		$cached = get_transient( self::CACHE_KEY_FULL );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$content = self::build_llms_content( true );
		set_transient( self::CACHE_KEY_FULL, $content, self::CACHE_TTL );
		return $content;
	}

	/**
	 * Build deterministic Markdown for /llms.txt or /llms-full.txt.
	 *
	 * When $is_full is false, strictly enforces strlen($output) < KZMRM_LLMS_MAX_BYTES (31,500 UTF-8 bytes)
	 * without ever splitting multibyte UTF-8 characters or truncating mid-line.
	 *
	 * @param bool $is_full True for /llms-full.txt, false for compact /llms.txt.
	 * @return string
	 */
	public static function build_llms_content( $is_full = false ) {
		$max_bytes = defined( 'KZMRM_LLMS_MAX_BYTES' ) ? (int) KZMRM_LLMS_MAX_BYTES : 31500;
		$settings  = KZMRM_Settings::get_settings();

		$site_name = self::clean_inline_text( get_bloginfo( 'name' ) );
		if ( '' === $site_name ) {
			$site_name = self::clean_inline_text( wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		}
		if ( '' === $site_name ) {
			$site_name = 'WordPress Site';
		}

		$summary = ! empty( $settings['org_summary'] )
			? self::clean_inline_text( (string) $settings['org_summary'], 360 )
			: self::clean_inline_text( get_bloginfo( 'description' ), 360 );

		$home_url      = esc_url_raw( home_url( '/' ) );
		$full_file_url = esc_url_raw( home_url( '/llms-full.txt' ) );

		$header_lines   = array();
		$header_lines[] = '# ' . $site_name;
		if ( '' !== $summary ) {
			$header_lines[] = '';
			$header_lines[] = '> ' . $summary;
		}
		$header_lines[] = '';
		$header_lines[] = '- Сайт: ' . $home_url;
		$header_lines[] = '- Полная витрина: ' . $full_file_url;

		if ( function_exists( 'get_woocommerce_currency' ) ) {
			$currency = self::clean_inline_text( (string) get_woocommerce_currency(), 16 );
			if ( '' !== $currency ) {
				$header_lines[] = '- Валюта каталога: ' . $currency;
			}
		}

		$output    = implode( "\n", $header_lines ) . "\n";
		$truncated = false;

		$truncation_footer = "\n## Полный каталог\n\n- Полная версия витрины без ограничения 32 КиБ: [" . $full_file_url . '](' . $full_file_url . ")\n";
		$footer_bytes      = strlen( $truncation_footer );

		$sections = array(
			array(
				'title' => 'Категории товаров',
				'lines' => self::collect_category_lines( $is_full ? 200 : 50 ),
			),
			array(
				'title' => 'Товары и предложения',
				'lines' => self::collect_product_lines( $is_full ? 2000 : 400 ),
			),
			array(
				'title' => 'Ключевые страницы',
				'lines' => self::collect_post_type_lines( 'page', $is_full ? 200 : 40 ),
			),
			array(
				'title' => 'Статьи и материалы',
				'lines' => self::collect_post_type_lines( 'post', $is_full ? 300 : 40 ),
			),
		);

		foreach ( $sections as $section ) {
			if ( empty( $section['lines'] ) ) {
				continue;
			}

			$section_heading = "\n## " . $section['title'] . "\n\n";
			$first_line      = $section['lines'][0] . "\n";

			if ( ! $is_full && ( strlen( $output ) + strlen( $section_heading ) + strlen( $first_line ) + $footer_bytes ) >= $max_bytes ) {
				$truncated = true;
				break;
			}

			$output .= $section_heading;

			foreach ( $section['lines'] as $line ) {
				$line_with_nl = $line . "\n";
				if ( ! $is_full && ( strlen( $output ) + strlen( $line_with_nl ) + $footer_bytes ) >= $max_bytes ) {
					$truncated = true;
					break 2;
				}
				$output .= $line_with_nl;
			}
		}

		if ( ! $is_full && $truncated ) {
			if ( ( strlen( $output ) + $footer_bytes ) < $max_bytes ) {
				$output .= $truncation_footer;
			}
		}

		// Final safety guard: ensure compact /llms.txt is strictly < $max_bytes on valid UTF-8 boundary.
		if ( ! $is_full && strlen( $output ) >= $max_bytes ) {
			$output = self::utf8_safe_truncate_lines( $output, $max_bytes - 1 );
		}

		return $output;
	}

	/**
	 * Collect Markdown bullet lines for WooCommerce product categories.
	 *
	 * @param int $limit Maximum categories to collect.
	 * @return array<int, string>
	 */
	protected static function collect_category_lines( $limit ) {
		if ( ! function_exists( 'get_terms' ) || ! taxonomy_exists( 'product_cat' ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'number'     => absint( $limit ),
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);

		if ( ! is_array( $terms ) || is_wp_error( $terms ) ) {
			return array();
		}

		$lines = array();
		foreach ( $terms as $term ) {
			if ( ! is_object( $term ) || empty( $term->name ) ) {
				continue;
			}
			$name      = self::clean_inline_text( (string) $term->name, 120 );
			$term_link = get_term_link( $term );
			if ( is_wp_error( $term_link ) || ! is_string( $term_link ) ) {
				continue;
			}
			$url   = esc_url_raw( $term_link );
			$desc  = ! empty( $term->description ) ? self::clean_inline_text( (string) $term->description, 140 ) : '';
			$count = isset( $term->count ) ? absint( $term->count ) : 0;

			$line = '- [' . $name . '](' . $url . ')';
			if ( $count > 0 ) {
				$line .= ' — товаров: ' . $count;
			}
			if ( '' !== $desc ) {
				$line .= '. ' . $desc;
			}
			$lines[] = $line;
		}

		return $lines;
	}

	/**
	 * Collect Markdown bullet lines for active published WooCommerce products.
	 *
	 * @param int $limit Maximum products to collect.
	 * @return array<int, string>
	 */
	protected static function collect_product_lines( $limit ) {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$products = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => absint( $limit ),
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);

		if ( ! is_array( $products ) ) {
			return array();
		}

		$default_currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'RUB';
		$lines            = array();

		foreach ( $products as $product ) {
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_name' ) ) {
				continue;
			}

			$name = self::clean_inline_text( (string) $product->get_name(), 140 );
			$url  = method_exists( $product, 'get_permalink' ) ? esc_url_raw( (string) $product->get_permalink() ) : '';
			if ( '' === $name || '' === $url ) {
				continue;
			}

			$price        = method_exists( $product, 'get_price' ) ? trim( (string) $product->get_price() ) : '';
			$stock_status = method_exists( $product, 'get_stock_status' ) ? (string) $product->get_stock_status() : 'instock';
			if ( 'outofstock' === $stock_status ) {
				// Skip out-of-stock items so active/available offers get priority in the MRM budget.
				continue;
			}

			$availability_label = ( 'onbackorder' === $stock_status ) ? 'под заказ' : 'в наличии';

			$raw_desc = '';
			if ( method_exists( $product, 'get_short_description' ) ) {
				$raw_desc = (string) $product->get_short_description();
			}
			if ( '' === trim( $raw_desc ) && method_exists( $product, 'get_description' ) ) {
				$raw_desc = (string) $product->get_description();
			}
			$desc = self::clean_inline_text( $raw_desc, 160 );

			$meta_parts = array();
			if ( '' !== $price ) {
				$meta_parts[] = $price . ' ' . $default_currency;
			}
			$meta_parts[] = $availability_label;

			$line = '- [' . $name . '](' . $url . ') (' . implode( ', ', $meta_parts ) . ')';
			if ( '' !== $desc ) {
				$line .= ': ' . $desc;
			}
			$lines[] = $line;
		}

		return $lines;
	}

	/**
	 * Collect Markdown bullet lines for published WordPress pages or posts.
	 *
	 * @param string $post_type Post type slug ('page' or 'post').
	 * @param int    $limit     Maximum items to fetch.
	 * @return array<int, string>
	 */
	protected static function collect_post_type_lines( $post_type, $limit ) {
		if ( ! function_exists( 'get_posts' ) ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => 'publish',
				'numberposts'      => absint( $limit ),
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => true,
			)
		);

		if ( ! is_array( $posts ) ) {
			return array();
		}

		$lines = array();
		foreach ( $posts as $post ) {
			if ( ! is_object( $post ) || empty( $post->ID ) ) {
				continue;
			}

			$title = isset( $post->post_title ) ? self::clean_inline_text( (string) $post->post_title, 140 ) : '';
			$url   = esc_url_raw( (string) get_permalink( $post->ID ) );
			if ( '' === $title || '' === $url ) {
				continue;
			}

			$raw_excerpt = ! empty( $post->post_excerpt ) ? (string) $post->post_excerpt : ( isset( $post->post_content ) ? (string) $post->post_content : '' );
			$summary     = self::clean_inline_text( $raw_excerpt, 150 );

			$line = '- [' . $title . '](' . $url . ')';
			if ( '' !== $summary ) {
				$line .= ': ' . $summary;
			}
			$lines[] = $line;
		}

		return $lines;
	}

	/**
	 * Append clean AI crawler Allow + Sitemap directives to virtual robots.txt.
	 *
	 * @param string $output Existing robots.txt content.
	 * @param bool   $public Whether the site is public (blog_public != 0).
	 * @return string
	 */
	public static function filter_robots_txt( $output, $public ) {
		$settings = KZMRM_Settings::get_settings();
		if ( empty( $settings['enable_robots_ai'] ) ) {
			return $output;
		}

		// Respect WordPress "Discourage search engines from indexing this site" setting.
		if ( ! $public || '0' === (string) get_option( 'blog_public', '1' ) ) {
			return $output;
		}

		$sitemap_url = '';
		if ( function_exists( 'get_sitemap_url' ) ) {
			$candidate = get_sitemap_url( 'index' );
			if ( is_string( $candidate ) && '' !== $candidate ) {
				$sitemap_url = $candidate;
			}
		}
		if ( '' === $sitemap_url ) {
			$sitemap_url = home_url( '/wp-sitemap.xml' );
		}

		$lines   = array();
		$lines[] = '';
		$lines[] = '# MRM-Vitrina: AI Search & Answer Engine Directives';

		foreach ( self::AI_BOTS as $bot ) {
			if ( false !== stripos( (string) $output, 'User-agent: ' . $bot ) ) {
				continue;
			}
			$lines[] = 'User-agent: ' . $bot;
			$lines[] = 'Allow: /';
			$lines[] = '';
		}

		if ( '' !== $sitemap_url && false === stripos( (string) $output, 'Sitemap: ' . $sitemap_url ) ) {
			$lines[] = 'Sitemap: ' . esc_url_raw( $sitemap_url );
		}

		return rtrim( (string) $output ) . "\n" . implode( "\n", $lines ) . "\n";
	}

	/**
	 * Strip HTML/shortcodes/newlines and cap character count safely in UTF-8.
	 *
	 * @param string $text      Raw input text.
	 * @param int    $max_chars Maximum UTF-8 characters.
	 * @return string
	 */
	public static function clean_inline_text( $text, $max_chars = 200 ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}

		if ( function_exists( 'strip_shortcodes' ) ) {
			$text = strip_shortcodes( $text );
		}
		$text = wp_strip_all_tags( $text, true );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// Replace Markdown link brackets and control characters so link syntax cannot break.
		$text = str_replace( array( '[', ']', "\r", "\n", "\t" ), array( '(', ')', ' ', ' ', ' ' ), $text );
		$text = preg_replace( '/\s+/u', ' ', $text );
		$text = is_string( $text ) ? trim( $text ) : '';

		if ( $max_chars > 0 ) {
			if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
				if ( mb_strlen( $text, 'UTF-8' ) > $max_chars ) {
					$text = rtrim( mb_substr( $text, 0, $max_chars - 1, 'UTF-8' ) ) . '…';
				}
			} elseif ( strlen( $text ) > $max_chars * 2 ) {
				$text = substr( $text, 0, $max_chars );
			}
		}

		return $text;
	}

	/**
	 * Truncate multi-line UTF-8 text strictly below $max_bytes on whole-line boundaries.
	 *
	 * @param string $text      UTF-8 text.
	 * @param int    $max_bytes Maximum byte length.
	 * @return string
	 */
	protected static function utf8_safe_truncate_lines( $text, $max_bytes ) {
		$lines  = explode( "\n", $text );
		$result = '';
		foreach ( $lines as $line ) {
			$candidate = $line . "\n";
			if ( ( strlen( $result ) + strlen( $candidate ) ) > $max_bytes ) {
				break;
			}
			$result .= $candidate;
		}
		return $result;
	}
}
