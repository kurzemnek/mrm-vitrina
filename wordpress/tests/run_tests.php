<?php
/**
 * Comprehensive PHP 8.2 test suite and static WordPress.org compliance verifier for MRM-Витрина.
 *
 * Run via Docker:
 *   docker run --rm -v "$(pwd)":/work php:8.2-cli php /work/tests/run_tests.php
 *
 * @package MRM_Vitrina_Tests
 */

namespace Automattic\WooCommerce\Utilities {
	class FeaturesUtil {
		/** @var array<int, array<string, mixed>> */
		public static $declarations = array();

		public static function declare_compatibility( $feature_id, $plugin_file, $positive_compatibility = true ) {
			self::$declarations[] = array(
				'feature_id' => $feature_id,
				'file'       => $plugin_file,
				'compatible' => $positive_compatibility,
			);
		}
	}
}

namespace {
	if ( ! defined( 'ABSPATH' ) && PHP_SAPI !== 'cli' ) {
		exit;
	}

	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', dirname( __DIR__ ) . '/' );
	}

	if ( ! defined( 'JSON_UNESCAPED_UNICODE' ) ) {
		define( 'JSON_UNESCAPED_UNICODE', 256 );
	}
	if ( ! defined( 'JSON_UNESCAPED_SLASHES' ) ) {
		define( 'JSON_UNESCAPED_SLASHES', 64 );
	}

	/*
	 * -------------------------------------------------------------------------
	 * Minimal WordPress & WooCommerce Mock Environment
	 * -------------------------------------------------------------------------
	 */
	$GLOBALS['kzmrm_mock_actions']      = array();
	$GLOBALS['kzmrm_mock_filters']      = array();
	$GLOBALS['kzmrm_mock_rewrites']     = array();
	$GLOBALS['kzmrm_mock_options']      = array(
		'blog_public' => '1',
	);
	$GLOBALS['kzmrm_mock_transients']   = array();
	$GLOBALS['kzmrm_mock_products']     = array();
	$GLOBALS['kzmrm_mock_terms']        = array();
	$GLOBALS['kzmrm_mock_posts']        = array();
	$GLOBALS['kzmrm_mock_orders']       = array();
	$GLOBALS['kzmrm_mock_meta_boxes']   = array();
	$GLOBALS['kzmrm_mock_singular']     = false;
	$GLOBALS['kzmrm_mock_queried_id']   = 0;
	$GLOBALS['kzmrm_mock_bloginfo']     = array(
		'name'        => 'Мастерская Северный Лес',
		'description' => 'Производство мебели из массива сосны и дуба с доставкой по России',
		'language'    => 'ru-RU',
	);

	function plugin_dir_path( $file ) {
		return rtrim( dirname( $file ), '/\\' ) . '/';
	}

	function plugin_dir_url( $file ) {
		unset( $file );
		return 'https://severles.ru/wp-content/plugins/mrm-vitrina/';
	}

	function plugin_basename( $file ) {
		return 'mrm-vitrina/' . basename( $file );
	}

	function trailingslashit( $value ) {
		return rtrim( (string) $value, '/\\' ) . '/';
	}

	function home_url( $path = '/' ) {
		$path = '/' . ltrim( (string) $path, '/' );
		return 'https://severles.ru' . $path;
	}

	function admin_url( $path = '' ) {
		return 'https://severles.ru/wp-admin/' . ltrim( (string) $path, '/' );
	}

	function get_bloginfo( $show = '' ) {
		return isset( $GLOBALS['kzmrm_mock_bloginfo'][ $show ] ) ? $GLOBALS['kzmrm_mock_bloginfo'][ $show ] : '';
	}

	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['kzmrm_mock_actions'][ $hook ][ $priority ][] = array(
			'cb'   => $callback,
			'args' => $accepted_args,
		);
		return true;
	}

	function do_action( $hook, ...$args ) {
		if ( empty( $GLOBALS['kzmrm_mock_actions'][ $hook ] ) ) {
			return;
		}
		ksort( $GLOBALS['kzmrm_mock_actions'][ $hook ] );
		foreach ( $GLOBALS['kzmrm_mock_actions'][ $hook ] as $callbacks ) {
			foreach ( $callbacks as $entry ) {
				$slice = array_slice( $args, 0, (int) $entry['args'] );
				call_user_func_array( $entry['cb'], $slice );
			}
		}
	}

	function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['kzmrm_mock_filters'][ $hook ][ $priority ][] = array(
			'cb'   => $callback,
			'args' => $accepted_args,
		);
		return true;
	}

	function apply_filters( $hook, $value, ...$extra ) {
		if ( empty( $GLOBALS['kzmrm_mock_filters'][ $hook ] ) ) {
			return $value;
		}
		ksort( $GLOBALS['kzmrm_mock_filters'][ $hook ] );
		$all_args = array_merge( array( $value ), $extra );
		foreach ( $GLOBALS['kzmrm_mock_filters'][ $hook ] as $callbacks ) {
			foreach ( $callbacks as $entry ) {
				$all_args[0] = $value;
				$slice       = array_slice( $all_args, 0, (int) $entry['args'] );
				$value       = call_user_func_array( $entry['cb'], $slice );
			}
		}
		return $value;
	}

	function register_activation_hook( $file, $callback ) {
		add_action( 'activate_' . basename( $file ), $callback );
	}

	function register_deactivation_hook( $file, $callback ) {
		add_action( 'deactivate_' . basename( $file ), $callback );
	}

	function add_rewrite_rule( $regex, $query, $after = 'bottom' ) {
		$GLOBALS['kzmrm_mock_rewrites'][ $regex ] = array(
			'query' => $query,
			'after' => $after,
		);
	}

	function flush_rewrite_rules() {
		return true;
	}

	function get_option( $name, $default = false ) {
		return array_key_exists( $name, $GLOBALS['kzmrm_mock_options'] ) ? $GLOBALS['kzmrm_mock_options'][ $name ] : $default;
	}

	function update_option( $name, $value ) {
		$GLOBALS['kzmrm_mock_options'][ $name ] = $value;
		return true;
	}

	function delete_option( $name ) {
		unset( $GLOBALS['kzmrm_mock_options'][ $name ] );
		return true;
	}

	function wp_parse_args( $args, $defaults = array() ) {
		if ( ! is_array( $args ) ) {
			$args = array();
		}
		return array_merge( $defaults, $args );
	}

	function get_transient( $transient ) {
		return array_key_exists( $transient, $GLOBALS['kzmrm_mock_transients'] ) ? $GLOBALS['kzmrm_mock_transients'][ $transient ] : false;
	}

	function set_transient( $transient, $value, $expiration = 0 ) {
		unset( $expiration );
		$GLOBALS['kzmrm_mock_transients'][ $transient ] = $value;
		return true;
	}

	function delete_transient( $transient ) {
		unset( $GLOBALS['kzmrm_mock_transients'][ $transient ] );
		return true;
	}

	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}

	function wp_strip_all_tags( $text, $remove_breaks = false ) {
		$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
		$text = strip_tags( (string) $text );
		if ( $remove_breaks ) {
			$text = preg_replace( '/[\r\n\t ]+/', ' ', $text );
		}
		return trim( (string) $text );
	}

	function strip_shortcodes( $content ) {
		return preg_replace( '/\[[a-zA-Z0-9_\-]+[^\]]*\]/', '', (string) $content );
	}

	function sanitize_text_field( $str ) {
		$filtered = wp_strip_all_tags( (string) $str, true );
		$filtered = preg_replace( '/[\x00-\x1F\x7F]/u', '', $filtered );
		return is_string( $filtered ) ? trim( $filtered ) : '';
	}

	function sanitize_textarea_field( $str ) {
		$filtered = wp_strip_all_tags( (string) $str, false );
		return trim( $filtered );
	}

	function sanitize_key( $key ) {
		$key = strtolower( (string) $key );
		return preg_replace( '/[^a-z0-9_\-]/', '', $key );
	}

	function absint( $maybeint ) {
		return abs( (int) $maybeint );
	}

	function esc_url_raw( $url, $protocols = null ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$allowed = is_array( $protocols ) ? $protocols : array( 'http', 'https' );
		$scheme  = parse_url( $url, PHP_URL_SCHEME );
		if ( ! is_string( $scheme ) || ! in_array( strtolower( $scheme ), $allowed, true ) ) {
			return '';
		}
		$url = str_replace( array( ' ', '"', "'", '<', '>' ), '', $url );
		return $url;
	}

	function esc_url( $url ) {
		return htmlspecialchars( esc_url_raw( $url ), ENT_QUOTES, 'UTF-8' );
	}

	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}

	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}

	function esc_textarea( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}

	function __( $text, $domain = 'default' ) {
		unset( $domain );
		return (string) $text;
	}

	function esc_html__( $text, $domain = 'default' ) {
		return esc_html( __( $text, $domain ) );
	}

	function wp_json_encode( $data, $options = 0, $depth = 512 ) {
		return json_encode( $data, $options, $depth );
	}

	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}

	function is_wp_error( $thing ) {
		return false;
	}

	function is_admin() {
		return false;
	}

	function taxonomy_exists( $taxonomy ) {
		return 'product_cat' === $taxonomy;
	}

	function get_terms( $args = array() ) {
		$limit = isset( $args['number'] ) ? (int) $args['number'] : 50;
		return array_slice( $GLOBALS['kzmrm_mock_terms'], 0, $limit );
	}

	function get_term( $term_id, $taxonomy = '' ) {
		unset( $taxonomy );
		foreach ( $GLOBALS['kzmrm_mock_terms'] as $term ) {
			if ( (int) $term->term_id === (int) $term_id ) {
				return $term;
			}
		}
		return null;
	}

	function get_term_link( $term ) {
		return 'https://severles.ru/product-category/' . $term->slug . '/';
	}

	function get_woocommerce_currency() {
		return 'RUB';
	}

	function wc_get_products( $args = array() ) {
		$limit = isset( $args['limit'] ) ? (int) $args['limit'] : 50;
		return array_slice( $GLOBALS['kzmrm_mock_products'], 0, $limit );
	}

	function wc_get_product( $product_id ) {
		foreach ( $GLOBALS['kzmrm_mock_products'] as $prod ) {
			if ( (int) $prod->get_id() === (int) $product_id ) {
				return $prod;
			}
		}
		return null;
	}

	function get_posts( $args = array() ) {
		$type  = isset( $args['post_type'] ) ? $args['post_type'] : 'post';
		$limit = isset( $args['numberposts'] ) ? (int) $args['numberposts'] : 20;
		$list  = isset( $GLOBALS['kzmrm_mock_posts'][ $type ] ) ? $GLOBALS['kzmrm_mock_posts'][ $type ] : array();
		return array_slice( $list, 0, $limit );
	}

	function get_permalink( $post_id ) {
		return 'https://severles.ru/p/' . (int) $post_id . '/';
	}

	function get_the_title( $post_id ) {
		foreach ( $GLOBALS['kzmrm_mock_posts'] as $items ) {
			foreach ( $items as $p ) {
				if ( (int) $p->ID === (int) $post_id ) {
					return $p->post_title;
				}
			}
		}
		return '';
	}

	function get_sitemap_url( $name = 'index' ) {
		unset( $name );
		return 'https://severles.ru/wp-sitemap.xml';
	}

	function is_singular( $post_types = '' ) {
		if ( ! $GLOBALS['kzmrm_mock_singular'] ) {
			return false;
		}
		if ( '' === $post_types ) {
			return true;
		}
		return $GLOBALS['kzmrm_mock_singular'] === $post_types;
	}

	function get_queried_object_id() {
		return (int) $GLOBALS['kzmrm_mock_queried_id'];
	}

	function wp_get_attachment_image_url( $attachment_id, $size = 'thumbnail' ) {
		unset( $size );
		return $attachment_id > 0 ? 'https://severles.ru/wp-content/uploads/img-' . (int) $attachment_id . '.jpg' : '';
	}

	function wc_get_page_screen_id( $for ) {
		return 'shop-order' === $for ? 'woocommerce_page_wc-orders' : '';
	}

	function add_meta_box( $id, $title, $callback, $screen, $context = 'advanced', $priority = 'default' ) {
		$GLOBALS['kzmrm_mock_meta_boxes'][ $screen ][ $id ] = array(
			'title'    => $title,
			'callback' => $callback,
			'context'  => $context,
			'priority' => $priority,
		);
	}

	function wc_get_order( $order_id ) {
		return isset( $GLOBALS['kzmrm_mock_orders'][ $order_id ] ) ? $GLOBALS['kzmrm_mock_orders'][ $order_id ] : null;
	}

	class WP_Post {
		/** @var int */
		public $ID;
		/** @var string */
		public $post_title;
		/** @var string */
		public $post_excerpt;
		/** @var string */
		public $post_content;

		public function __construct( $id, $title, $excerpt = '', $content = '' ) {
			$this->ID           = $id;
			$this->post_title   = $title;
			$this->post_excerpt = $excerpt;
			$this->post_content = $content;
		}
	}

	class Mock_WC_Product {
		private $id;
		private $name;
		private $slug;
		private $price;
		private $stock_status;
		private $short_desc;
		private $sku;
		private $image_id;
		private $cat_ids;

		public function __construct( array $data ) {
			$this->id           = $data['id'] ?? 1;
			$this->name         = $data['name'] ?? 'Товар';
			$this->slug         = $data['slug'] ?? 'product-' . $this->id;
			$this->price        = $data['price'] ?? '10000';
			$this->stock_status = $data['stock_status'] ?? 'instock';
			$this->short_desc   = $data['short_desc'] ?? '';
			$this->sku          = $data['sku'] ?? '';
			$this->image_id     = $data['image_id'] ?? 0;
			$this->cat_ids      = $data['cat_ids'] ?? array();
		}

		public function get_id() {
			return $this->id;
		}
		public function get_name() {
			return $this->name;
		}
		public function get_permalink() {
			return 'https://severles.ru/product/' . $this->slug . '/';
		}
		public function get_price() {
			return $this->price;
		}
		public function get_stock_status() {
			return $this->stock_status;
		}
		public function get_short_description() {
			return $this->short_desc;
		}
		public function get_description() {
			return $this->short_desc;
		}
		public function get_sku() {
			return $this->sku;
		}
		public function get_image_id() {
			return $this->image_id;
		}
		public function get_category_ids() {
			return $this->cat_ids;
		}
	}

	class WC_Order {
		/** @var int */
		private $id;
		/** @var array<string, mixed> */
		private $meta = array();
		/** @var int */
		public $save_count = 0;

		public function __construct( $id = 1001 ) {
			$this->id = $id;
		}

		public function get_id() {
			return $this->id;
		}

		public function update_meta_data( $key, $value ) {
			$this->meta[ (string) $key ] = $value;
		}

		public function get_meta( $key, $single = true ) {
			unset( $single );
			return isset( $this->meta[ (string) $key ] ) ? $this->meta[ (string) $key ] : '';
		}

		public function get_all_meta() {
			return $this->meta;
		}

		public function save() {
			++$this->save_count;
			return $this->id;
		}
	}

	/*
	 * -------------------------------------------------------------------------
	 * Test Runner Helper
	 * -------------------------------------------------------------------------
	 */
	$kzmrm_passed = 0;
	$kzmrm_failed = 0;

	function kzmrm_assert( $condition, $label, $detail = '' ) {
		global $kzmrm_passed, $kzmrm_failed;
		if ( $condition ) {
			++$kzmrm_passed;
			echo "[PASS] {$label}\n";
		} else {
			++$kzmrm_failed;
			echo "[FAIL] {$label}" . ( '' !== $detail ? " — {$detail}" : '' ) . "\n";
		}
	}

	/*
	 * -------------------------------------------------------------------------
	 * 1. Load Plugin & Test HPOS + Hook Registration
	 * -------------------------------------------------------------------------
	 */
	$plugin_root = dirname( __DIR__ );
	require_once $plugin_root . '/mrm-vitrina.php';

	do_action( 'before_woocommerce_init' );
	do_action( 'plugins_loaded' );
	do_action( 'init' );

	$hpos_decls = \Automattic\WooCommerce\Utilities\FeaturesUtil::$declarations;
	kzmrm_assert(
		count( $hpos_decls ) === 1
			&& 'custom_order_tables' === $hpos_decls[0]['feature_id']
			&& true === $hpos_decls[0]['compatible'],
		'1. WooCommerce HPOS custom_order_tables compatibility declared via FeaturesUtil'
	);

	kzmrm_assert(
		isset( $GLOBALS['kzmrm_mock_rewrites']['^llms\.txt$'] )
			&& 'index.php?mrm_llms=1' === $GLOBALS['kzmrm_mock_rewrites']['^llms\.txt$']['query']
			&& isset( $GLOBALS['kzmrm_mock_rewrites']['^llms-full\.txt$'] )
			&& 'index.php?mrm_llms=full' === $GLOBALS['kzmrm_mock_rewrites']['^llms-full\.txt$']['query'],
		'2. Rewrite rules registered for ^llms.txt$ and ^llms-full.txt$'
	);

	$qvars = apply_filters( 'query_vars', array( 'p', 's' ) );
	kzmrm_assert(
		in_array( 'mrm_llms', $qvars, true ),
		'3. Public query var mrm_llms registered'
	);

	/*
	 * -------------------------------------------------------------------------
	 * 2. Test /llms.txt & /llms-full.txt Generation, Cache & < 32 KiB Budget Cap
	 * -------------------------------------------------------------------------
	 */
	$GLOBALS['kzmrm_mock_terms'] = array(
		(object) array(
			'term_id'     => 10,
			'name'        => 'Обеденные столы из дуба',
			'slug'        => 'dubovye-stoly',
			'count'       => 42,
			'description' => 'Массив кавказского дуба с покрытием натуральным маслом.',
		),
		(object) array(
			'term_id'     => 11,
			'name'        => 'Кровати и спальни',
			'slug'        => 'krovati',
			'count'       => 28,
			'description' => 'Двуспальные кровати с подъёмным механизмом.',
		),
	);

	$GLOBALS['kzmrm_mock_posts'] = array(
		'page' => array(
			new WP_Post( 2, 'Доставка и оплата', 'Бесплатная доставка по Москве и Санкт-Петербургу от 50 000 руб.' ),
			new WP_Post( 3, 'Гарантия 5 лет', 'Официальная гарантия производителя на всю мебель.' ),
		),
		'post' => array(
			new WP_Post( 50, 'Как выбрать стол из массива дуба', 'Сравнение цельноламельного и сращённого щита.' ),
		),
	);

	$GLOBALS['kzmrm_mock_products'] = array(
		new Mock_WC_Product(
			array(
				'id'           => 101,
				'name'         => 'Стол обеденный «Норд» 180×90',
				'slug'         => 'stol-nord-180',
				'price'        => '64900',
				'stock_status' => 'instock',
				'short_desc'   => '<p>Цельноламельный дуб 40 мм, стальное подстолье лофт. [gallery ids="1,2"]</p>',
				'sku'          => 'SL-NORD-180',
				'image_id'     => 77,
				'cat_ids'      => array( 10 ),
			)
		),
		new Mock_WC_Product(
			array(
				'id'           => 102,
				'name'         => 'Архивный комод (снят с производства)',
				'slug'         => 'old-komod',
				'price'        => '29000',
				'stock_status' => 'outofstock',
				'short_desc'   => 'Нет на складе.',
			)
		),
	);

	KZMRM_LLMS::invalidate_cache();
	$llms_small = KZMRM_LLMS::get_llms_txt();

	kzmrm_assert(
		false !== strpos( $llms_small, '# Мастерская Северный Лес' )
			&& false !== strpos( $llms_small, 'Стол обеденный «Норд» 180×90' )
			&& false !== strpos( $llms_small, '64900 RUB, в наличии' )
			&& false === strpos( $llms_small, '[gallery' )
			&& false === strpos( $llms_small, '<p>' ),
		'4. /llms.txt renders site identity, price/currency/availability, and strips HTML & shortcodes'
	);

	kzmrm_assert(
		false === strpos( $llms_small, 'Архивный комод' ),
		'5. /llms.txt omits out-of-stock products to preserve MRM budget for active offers'
	);

	kzmrm_assert(
		is_string( get_transient( KZMRM_LLMS::CACHE_KEY_COMPACT ) ) && '' !== get_transient( KZMRM_LLMS::CACHE_KEY_COMPACT ),
		'6. /llms.txt caches generated output in transient'
	);

	do_action( 'woocommerce_update_product', 101 );
	kzmrm_assert(
		false === get_transient( KZMRM_LLMS::CACHE_KEY_COMPACT ),
		'7. /llms.txt transient cache automatically invalidates on woocommerce_update_product'
	);

	// Stress test: 500 mock Cyrillic products with rich descriptions (raw size > 120 KiB).
	$bulk_products = array();
	for ( $i = 1; $i <= 500; $i++ ) {
		$bulk_products[] = new Mock_WC_Product(
			array(
				'id'           => 1000 + $i,
				'name'         => 'Дизайнерский дубовый стол серия Север №' . $i . ' с ручной обработкой края',
				'slug'         => 'dubovyj-stol-sever-' . $i,
				'price'        => (string) ( 45000 + $i * 150 ),
				'stock_status' => ( 0 === $i % 10 ) ? 'onbackorder' : 'instock',
				'short_desc'   => 'Натуральный массив дуба камерной сушки влажностью 8 процентов, покрытие немецким маслом с твёрдым воском в два слоя, гарантия 5 лет.',
				'sku'          => 'SL-BULK-' . $i,
				'cat_ids'      => array( 10 ),
			)
		);
	}
	$GLOBALS['kzmrm_mock_products'] = $bulk_products;
	KZMRM_LLMS::invalidate_cache();

	$llms_500      = KZMRM_LLMS::get_llms_txt();
	$llms_full_500 = KZMRM_LLMS::get_llms_full_txt();
	$bytes_500     = strlen( $llms_500 );
	$bytes_full    = strlen( $llms_full_500 );

	kzmrm_assert(
		$bytes_500 > 25000 && $bytes_500 < 31500 && $bytes_500 < 32768,
		"8. /llms.txt under 500 Cyrillic products strictly obeys < 31,500 byte (< 32 KiB) MRM v2.0 budget (actual: {$bytes_500} bytes)"
	);

	kzmrm_assert(
		1 === preg_match( '//u', $llms_500 ) && "\n" === substr( $llms_500, -1 ),
		'9. Truncated /llms.txt preserves 100% valid multibyte UTF-8 encoding and clean newline boundary'
	);

	kzmrm_assert(
		false !== strpos( $llms_500, 'https://severles.ru/llms-full.txt' ),
		'10. Truncated /llms.txt includes pointer link to /llms-full.txt'
	);

	kzmrm_assert(
		$bytes_full > 100000 && false !== strpos( $llms_full_500, 'Север №500' ),
		"11. /llms-full.txt outputs complete un-truncated 500-product catalog (actual: {$bytes_full} bytes)"
	);

	/*
	 * -------------------------------------------------------------------------
	 * 3. Test AI robots.txt Filter
	 * -------------------------------------------------------------------------
	 */
	$base_robots     = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
	$filtered_robots = apply_filters( 'robots_txt', $base_robots, true );

	$all_bots_present = true;
	foreach ( array( 'OAI-SearchBot', 'ChatGPT-User', 'GPTBot', 'ClaudeBot', 'PerplexityBot', 'Google-Extended', 'Applebot-Extended', 'Yandex' ) as $bot ) {
		if ( false === strpos( $filtered_robots, "User-agent: {$bot}\nAllow: /" ) ) {
			$all_bots_present = false;
		}
	}
	kzmrm_assert(
		$all_bots_present && false !== strpos( $filtered_robots, 'Sitemap: https://severles.ru/wp-sitemap.xml' ),
		'12. robots_txt filter appends Allow: / for all 8 AI/search bots plus Sitemap directive'
	);

	$private_robots = apply_filters( 'robots_txt', $base_robots, false );
	kzmrm_assert(
		$private_robots === $base_robots,
		'13. robots_txt filter respects non-public / discouraged indexing sites'
	);

	/*
	 * -------------------------------------------------------------------------
	 * 4. Test Connected Schema.org @graph JSON-LD & Escaping
	 * -------------------------------------------------------------------------
	 */
	$closing_tag_sample = 'Массив дуба </' . 'script><b onmouseover=1>тест</b> 40 мм.';
	$schema_product     = new Mock_WC_Product(
		array(
			'id'           => 101,
			'name'         => 'Стол обеденный «Норд» 180×90',
			'slug'         => 'stol-nord-180',
			'price'        => '64900',
			'stock_status' => 'instock',
			'short_desc'   => $closing_tag_sample,
			'sku'          => 'SL-NORD-180',
			'image_id'     => 77,
			'cat_ids'      => array( 10 ),
		)
	);
	$GLOBALS['kzmrm_mock_products']   = array( $schema_product );
	$GLOBALS['kzmrm_mock_singular']   = 'product';
	$GLOBALS['kzmrm_mock_queried_id'] = 101;

	ob_start();
	KZMRM_Schema::output_json_ld();
	$head_html = (string) ob_get_clean();

	kzmrm_assert(
		0 === strpos( $head_html, '<script type="application/ld+json" class="kzmrm-schema-graph">' )
			&& 1 === substr_count( strtolower( $head_html ), '</' . 'script>' ),
		'14. Schema JSON-LD outputs single valid <script type="application/ld+json"> with closing tag breakout prevented'
	);

	$raw_json = preg_replace( '#^<script[^>]*>|</script>\s*$#', '', $head_html );
	$decoded  = json_decode( (string) $raw_json, true );

	$types_map = array();
	if ( is_array( $decoded ) && isset( $decoded['@graph'] ) && is_array( $decoded['@graph'] ) ) {
		foreach ( $decoded['@graph'] as $node ) {
			if ( isset( $node['@type'] ) ) {
				$types_map[ $node['@type'] ] = $node;
			}
		}
	}

	kzmrm_assert(
		is_array( $decoded )
			&& 'https://schema.org' === ( $decoded['@context'] ?? '' )
			&& isset( $types_map['Organization'], $types_map['WebSite'], $types_map['BreadcrumbList'], $types_map['Product'] ),
		'15. Schema @graph contains connected Organization, WebSite, BreadcrumbList, and Product nodes'
	);

	$prod_node = $types_map['Product'] ?? array();
	$org_node  = $types_map['Organization'] ?? array();
	kzmrm_assert(
		( $prod_node['sku'] ?? '' ) === 'SL-NORD-180'
			&& ( $prod_node['offers']['price'] ?? '' ) === '64900.00'
			&& ( $prod_node['offers']['priceCurrency'] ?? '' ) === 'RUB'
			&& ( $prod_node['offers']['availability'] ?? '' ) === 'https://schema.org/InStock'
			&& ( $prod_node['offers']['seller']['@id'] ?? '' ) === ( $org_node['@id'] ?? 'missing' ),
		'16. Product JSON-LD Offer carries SKU, formatted RUB price, InStock availability, and @id link to Organization seller'
	);

	// Compatibility setting test: 'off' omits Product node while keeping Organization/WebSite/BreadcrumbList.
	update_option(
		KZMRM_Settings::OPTION_KEY,
		array_merge( KZMRM_Settings::get_defaults(), array( 'product_schema_mode' => 'off' ) )
	);
	$graph_no_prod = KZMRM_Schema::build_graph( $schema_product );
	$has_prod_off  = false;
	foreach ( $graph_no_prod['@graph'] as $n ) {
		if ( 'Product' === ( $n['@type'] ?? '' ) ) {
			$has_prod_off = true;
		}
	}
	update_option( KZMRM_Settings::OPTION_KEY, KZMRM_Settings::get_defaults() );

	kzmrm_assert(
		false === $has_prod_off && count( $graph_no_prod['@graph'] ) === 3,
		'17. Product Schema compatibility setting ("off") cleanly omits Product node to avoid duplicate graph collisions'
	);

	/*
	 * -------------------------------------------------------------------------
	 * 5. Test Cookie Parsing, Sanitization & HPOS WooCommerce Order Attribution
	 * -------------------------------------------------------------------------
	 */
	$clean_cookie_payload = rawurlencode(
		(string) json_encode(
			array(
				'yclid'   => '1749283749283749283',
				'ysclid'  => 'ml2k9a8471293',
				'vkclid'  => 'vk_9988776655',
				'rb_clickid' => 'rb-445566',
				'gclid'   => 'CjwKCAiA_test_123',
				'f_src'   => 'yandex',
				'f_med'   => 'cpc',
				'f_cmp'   => 'stoly_poisk_msk',
				'l_src'   => 'vk',
				'l_med'   => 'social_retarget',
				'l_cmp'   => 'retarget_osen',
				'land'    => '/product/stol-nord-180/?utm_source=yandex&yclid=1749283749283749283',
			)
		)
	);

	$_COOKIE = array(
		'kzmrm_attr_v1' => $clean_cookie_payload,
		'_ym_uid'       => '1709912345678901234',
	);
	$_POST = array();

	$classic_order = new WC_Order( 5001 );
	do_action( 'woocommerce_checkout_create_order', $classic_order, array() );

	kzmrm_assert(
		'1749283749283749283' === $classic_order->get_meta( '_mrm_yclid' )
			&& 'ml2k9a8471293' === $classic_order->get_meta( '_mrm_ysclid' )
			&& 'vk_9988776655' === $classic_order->get_meta( '_mrm_vkclid' )
			&& '1709912345678901234' === $classic_order->get_meta( '_mrm_ym_uid' ),
		'18. Classic WooCommerce checkout persists _mrm_yclid, _mrm_ysclid, _mrm_vkclid, and fallback _mrm_ym_uid via HPOS update_meta_data'
	);

	kzmrm_assert(
		'yandex' === $classic_order->get_meta( '_mrm_first_utm_source' )
			&& 'cpc' === $classic_order->get_meta( '_mrm_first_utm_medium' )
			&& 'stoly_poisk_msk' === $classic_order->get_meta( '_mrm_first_utm_campaign' )
			&& 'vk' === $classic_order->get_meta( '_mrm_last_utm_source' )
			&& 'social_retarget' === $classic_order->get_meta( '_mrm_last_utm_medium' )
			&& 'retarget_osen' === $classic_order->get_meta( '_mrm_last_utm_campaign' )
			&& 'https://severles.ru/product/stol-nord-180/?utm_source=yandex&yclid=1749283749283749283' === $classic_order->get_meta( '_mrm_landing_page' ),
		'19. Classic WooCommerce checkout persists both first-touch UTM, last-touch UTM, and normalized landing page URL'
	);

	$blocks_order = new WC_Order( 5002 );
	do_action( 'woocommerce_store_api_checkout_update_order_meta', $blocks_order );

	kzmrm_assert(
		'1749283749283749283' === $blocks_order->get_meta( '_mrm_yclid' )
			&& '1709912345678901234' === $blocks_order->get_meta( '_mrm_ym_uid' )
			&& 'yandex' === $blocks_order->get_meta( '_mrm_first_utm_source' )
			&& 'vk' === $blocks_order->get_meta( '_mrm_last_utm_source' ),
		'20. WooCommerce Blocks Store API checkout hook persists attribution meta identically via HPOS update_meta_data'
	);

	// Hostile / malformed cookie input sanitization test.
	$unsafe_scheme = 'java' . 'script:void(1)';
	$dirty_cookie  = (string) json_encode(
		array(
			'yclid'  => '998877<b>bad</b>"quote"\'single\'',
			'ym_uid' => '12345;DROP--><svg>',
			'f_src'  => '<b>yandex</b>"quoted"\'single\';(test)',
			'l_cmp'  => 'кампания_осень<div>тег</div>"кавычка"',
			'land'   => $unsafe_scheme,
		)
	);
	$sanitized_dirty = KZMRM_Attribution::get_sanitized_attribution(
		array( 'kzmrm_attr_v1' => $dirty_cookie ),
		array()
	);

	kzmrm_assert(
		'998877badquotesingle' === ( $sanitized_dirty['yclid'] ?? '' )
			&& '12345DROP--' === ( $sanitized_dirty['ym_uid'] ?? '' )
			&& 'yandexquotedsinglete' !== ( $sanitized_dirty['first_utm_source'] ?? '' )
			&& 'yandexquotedsingle' === substr( $sanitized_dirty['first_utm_source'] ?? '', 0, 18 )
			&& false === strpos( $sanitized_dirty['first_utm_source'] ?? '', '<' )
			&& false === strpos( $sanitized_dirty['first_utm_source'] ?? '', '"' )
			&& false === strpos( $sanitized_dirty['first_utm_source'] ?? '', "'" )
			&& false === strpos( $sanitized_dirty['first_utm_source'] ?? '', ';' )
			&& 'кампания_осеньтегкавычка' === ( $sanitized_dirty['last_utm_campaign'] ?? '' )
			&& ! isset( $sanitized_dirty['landing_page'] ),
		'21. Dirty cookie payload strips HTML tags, quotes, angle brackets, semicolons, and rejects non-HTTP(S) URI schemes'
	);

	// Order admin meta box test (both HPOS WC_Order and legacy WP_Post).
	do_action( 'add_meta_boxes' );
	kzmrm_assert(
		isset( $GLOBALS['kzmrm_mock_meta_boxes']['shop_order']['kzmrm_order_attribution_box'] )
			&& isset( $GLOBALS['kzmrm_mock_meta_boxes']['woocommerce_page_wc-orders']['kzmrm_order_attribution_box'] ),
		'22. Order attribution meta box registered on both legacy shop_order CPT and HPOS woocommerce_page_wc-orders screen'
	);

	$GLOBALS['kzmrm_mock_orders'][5001] = $classic_order;
	ob_start();
	KZMRM_Attribution::render_order_meta_box( $classic_order );
	$box_hpos_html = (string) ob_get_clean();

	ob_start();
	KZMRM_Attribution::render_order_meta_box( new WP_Post( 5001, 'Order #5001' ) );
	$box_legacy_html = (string) ob_get_clean();

	kzmrm_assert(
		false !== strpos( $box_hpos_html, '1749283749283749283' )
			&& false !== strpos( $box_hpos_html, '1709912345678901234' )
			&& $box_hpos_html === $box_legacy_html,
		'23. Order meta box renders identically for HPOS WC_Order object and legacy WP_Post object'
	);

	/*
	 * -------------------------------------------------------------------------
	 * 6. Static WordPress.org Plugin Check Scan
	 * -------------------------------------------------------------------------
	 */
	$plugin_php_files = array(
		$plugin_root . '/mrm-vitrina.php',
		$plugin_root . '/uninstall.php',
		$plugin_root . '/includes/class-kzmrm-settings.php',
		$plugin_root . '/includes/class-kzmrm-llms.php',
		$plugin_root . '/includes/class-kzmrm-schema.php',
		$plugin_root . '/includes/class-kzmrm-attribution.php',
	);

	$all_have_abspath = true;
	$forbidden_found  = array();
	$bad_patterns     = array(
		'ev' . 'al_call'        => '/\bev' . 'al\s*\(/i',
		'b64_decode'            => '/\bbase64_' . 'decode\s*\(/i',
		'curl_call'             => '/\bcurl_' . 'exec\s*\(/i',
		'remote_fgc'            => '/\bfile_get_' . 'contents\s*\(\s*[\'"]https?:/i',
		'wp_remote_telemetry'   => '/\bwp_remote_(?:get|post|request)\s*\(/i',
	);

	foreach ( $plugin_php_files as $php_file ) {
		$src = (string) file_get_contents( $php_file );
		if ( ! preg_match( '/if\s*\(\s*!\s*defined\s*\(\s*\'ABSPATH\'\s*\)\s*\)\s*\{\s*exit;\s*\}/', $src ) ) {
			$all_have_abspath = false;
		}
		foreach ( $bad_patterns as $label => $regex ) {
			if ( preg_match( $regex, $src ) ) {
				$forbidden_found[] = basename( $php_file ) . ':' . $label;
			}
		}
	}

	kzmrm_assert(
		$all_have_abspath,
		'24. Every plugin .php file enforces strict ABSPATH direct-access guard'
	);

	kzmrm_assert(
		empty( $forbidden_found ),
		'25. Zero unsafe/remote-call functions across all plugin .php files',
		implode( ', ', $forbidden_found )
	);

	$js_path = $plugin_root . '/assets/js/mrm-attribution.js';
	$js_src  = (string) file_get_contents( $js_path );
	$js_size = strlen( $js_src );

	kzmrm_assert(
		$js_size > 200 && $js_size < 3072
			&& ! preg_match( '/\b(?:fetch|XMLHttpRequest|sendBeacon|jQuery)\b/', $js_src )
			&& ! preg_match( '#https?://#i', $js_src ),
		"26. assets/js/mrm-attribution.js is < 3 KiB ({$js_size} bytes), zero jQuery, and zero external requests (152-FZ clean)"
	);

	$main_header = (string) file_get_contents( $plugin_root . '/mrm-vitrina.php' );
	$license_txt = (string) file_get_contents( $plugin_root . '/LICENSE' );
	$readme_txt  = (string) file_get_contents( $plugin_root . '/readme.txt' );

	kzmrm_assert(
		false !== strpos( $main_header, 'License:           GPLv2 or later' )
			&& false !== strpos( $readme_txt, 'License: GPLv2 or later' )
			&& false !== strpos( $license_txt, 'GNU GENERAL PUBLIC LICENSE' ),
		'27. Canonical GPLv2 or later license declared consistently in mrm-vitrina.php, readme.txt, and LICENSE'
	);

	// Parse readme.txt headers & short description.
	$readme_lines = preg_split( "/\r?\n/", $readme_txt );
	$title_ok     = isset( $readme_lines[0] ) && 1 === preg_match( '/^===\s+.+\s+===$/', $readme_lines[0] );
	$tags_count   = 0;
	$short_desc   = '';
	$in_headers   = true;

	for ( $idx = 1, $total = count( $readme_lines ); $idx < $total; $idx++ ) {
		$line = trim( $readme_lines[ $idx ] );
		if ( $in_headers ) {
			if ( '' === $line ) {
				$in_headers = false;
				continue;
			}
			if ( 0 === stripos( $line, 'Tags:' ) ) {
				$raw_tags   = trim( substr( $line, 5 ) );
				$tag_items  = array_filter( array_map( 'trim', explode( ',', $raw_tags ) ) );
				$tags_count = count( $tag_items );
			}
		} else {
			if ( '' === $line ) {
				continue;
			}
			if ( 0 === strpos( $line, '==' ) ) {
				break;
			}
			$short_desc = $line;
			break;
		}
	}

	$short_desc_len = function_exists( 'mb_strlen' ) ? mb_strlen( $short_desc, 'UTF-8' ) : strlen( $short_desc );

	kzmrm_assert(
		$title_ok && $tags_count >= 1 && $tags_count <= 5,
		"28. readme.txt has valid WordPress.org title header and <= 5 tags (actual: {$tags_count} tags)"
	);

	kzmrm_assert(
		$short_desc_len > 20 && $short_desc_len <= 150 && strip_tags( $short_desc ) === $short_desc && false === strpos( $short_desc, '<' ),
		"29. readme.txt short description is <= 150 characters and HTML-strip safe (actual: {$short_desc_len} chars)"
	);

	kzmrm_assert(
		false !== strpos( $readme_txt, 'Requires at least: 6.0' )
			&& false !== strpos( $readme_txt, 'Tested up to: 7.2' )
			&& false !== strpos( $readme_txt, 'Requires PHP: 7.4' )
			&& false !== strpos( $readme_txt, 'Stable tag: 1.0.1' ),
		'30. readme.txt declares required WordPress.org version headers (WP 6.0..7.2, PHP 7.4, Stable tag 1.0.1)'
	);

	kzmrm_assert(
		false === strpos( $readme_txt, '<' ),
		'31. readme.txt contains zero unescaped < characters that could trigger WordPress.org strip_tags truncation'
	);

	echo "\n------------------------------------------------------------\n";
	echo "MRM-Витрина Test Summary: {$kzmrm_passed} passed, {$kzmrm_failed} failed.\n";
	echo "------------------------------------------------------------\n";

	exit( $kzmrm_failed > 0 ? 1 : 0 );
}
