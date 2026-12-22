<?php
/**
 * First-touch & last-touch ad attribution (YCLID, YSCLID, VKCLID, _ym_uid, UTM) for WooCommerce & forms.
 *
 * @package MRM_Vitrina
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Captures 152-FZ clean first-party attribution cookie into WooCommerce orders (Classic + Blocks + HPOS) and admin UI.
 */
class KZMRM_Attribution {

	/**
	 * First-party attribution cookie name.
	 *
	 * @var string
	 */
	const COOKIE_NAME = 'kzmrm_attr_v1';

	/**
	 * Register WordPress & WooCommerce hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_script' ) );

		// Classic WooCommerce checkout hook.
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_order_attribution_classic' ), 20, 2 );

		// Modern WooCommerce Blocks Store API checkout hook.
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( __CLASS__, 'save_order_attribution_store_api' ), 20, 1 );

		// Admin read-only meta box on WooCommerce order screen (HPOS + legacy CPT).
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_order_meta_box' ) );

		// Contact Form 7 server-side fallback enrichment from cookie if JS was disabled.
		add_filter( 'wpcf7_posted_data', array( __CLASS__, 'enrich_cf7_posted_data' ) );
	}

	/**
	 * Return mapping of normalized attribution keys to WooCommerce order meta keys.
	 *
	 * @return array<string, string>
	 */
	public static function get_order_meta_map() {
		return array(
			'yclid'              => '_mrm_yclid',
			'ysclid'             => '_mrm_ysclid',
			'vkclid'             => '_mrm_vkclid',
			'rb_clickid'         => '_mrm_rb_clickid',
			'gclid'              => '_mrm_gclid',
			'ym_uid'             => '_mrm_ym_uid',
			'first_utm_source'   => '_mrm_first_utm_source',
			'first_utm_medium'   => '_mrm_first_utm_medium',
			'first_utm_campaign' => '_mrm_first_utm_campaign',
			'last_utm_source'    => '_mrm_last_utm_source',
			'last_utm_medium'    => '_mrm_last_utm_medium',
			'last_utm_campaign'  => '_mrm_last_utm_campaign',
			'landing_page'       => '_mrm_landing_page',
		);
	}

	/**
	 * Enqueue lightweight vanilla JS attribution script (< 3 KiB, zero jQuery, zero external requests).
	 *
	 * @return void
	 */
	public static function enqueue_script() {
		if ( is_admin() ) {
			return;
		}

		$settings = KZMRM_Settings::get_settings();
		if ( empty( $settings['enable_attribution'] ) ) {
			return;
		}

		wp_enqueue_script(
			'kzmrm-attribution',
			KZMRM_PLUGIN_URL . 'assets/js/mrm-attribution.js',
			array(),
			KZMRM_VERSION,
			true
		);

		$inject_forms = ! empty( $settings['enable_form_injection'] ) ? '1' : '0';
		wp_add_inline_script(
			'kzmrm-attribution',
			'window.kzmrmAttrConfig = { injectForms: ' . ( '1' === $inject_forms ? 'true' : 'false' ) . ' };',
			'before'
		);
	}

	/**
	 * Parse and strictly sanitize attribution payload from $_COOKIE and optional $_POST hidden fields.
	 *
	 * @param array<string, mixed>|null $cookie_source Optional cookie array override (for deterministic testing).
	 * @param array<string, mixed>|null $post_source   Optional POST array override.
	 * @return array<string, string>
	 */
	public static function get_sanitized_attribution( $cookie_source = null, $post_source = null ) {
		if ( null === $cookie_source ) {
			$cookie_source = $_COOKIE; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		if ( null === $post_source ) {
			$post_source = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		$decoded = array();
		if ( isset( $cookie_source[ self::COOKIE_NAME ] ) && is_string( $cookie_source[ self::COOKIE_NAME ] ) ) {
			$raw_cookie = $cookie_source[ self::COOKIE_NAME ];
			// Guard maximum raw cookie size (4 KiB) before decoding.
			if ( strlen( $raw_cookie ) <= 4096 && '' !== $raw_cookie ) {
				$candidates = array(
					rawurldecode( wp_unslash( $raw_cookie ) ),
					rawurldecode( $raw_cookie ),
					wp_unslash( $raw_cookie ),
					$raw_cookie,
				);
				foreach ( $candidates as $candidate ) {
					if ( '' !== $candidate && '{' === $candidate[0] ) {
						$json_data = json_decode( $candidate, true );
						if ( is_array( $json_data ) ) {
							$decoded = $json_data;
							break;
						}
					}
				}
			}
		}

		// Map compact cookie JSON keys and full keys alike.
		$key_aliases = array(
			'yclid'              => array( 'yclid' ),
			'ysclid'             => array( 'ysclid' ),
			'vkclid'             => array( 'vkclid' ),
			'rb_clickid'         => array( 'rb_clickid', 'rb' ),
			'gclid'              => array( 'gclid' ),
			'ym_uid'             => array( 'ym_uid', '_ym_uid' ),
			'first_utm_source'   => array( 'f_src', 'first_utm_source' ),
			'first_utm_medium'   => array( 'f_med', 'first_utm_medium' ),
			'first_utm_campaign' => array( 'f_cmp', 'first_utm_campaign' ),
			'last_utm_source'    => array( 'l_src', 'last_utm_source' ),
			'last_utm_medium'    => array( 'l_med', 'last_utm_medium' ),
			'last_utm_campaign'  => array( 'l_cmp', 'last_utm_campaign' ),
			'landing_page'       => array( 'land', 'landing_page' ),
		);

		$result = array();
		foreach ( $key_aliases as $canonical => $aliases ) {
			$raw_val = '';
			foreach ( $aliases as $alias ) {
				if ( isset( $decoded[ $alias ] ) && is_scalar( $decoded[ $alias ] ) && '' !== (string) $decoded[ $alias ] ) {
					$raw_val = (string) $decoded[ $alias ];
					break;
				}
			}

			// Fallback to hidden form POST field kzmrm_<canonical> if cookie wasn't sent.
			$post_key = 'kzmrm_' . $canonical;
			if ( '' === $raw_val && isset( $post_source[ $post_key ] ) && is_scalar( $post_source[ $post_key ] ) ) {
				$raw_val = (string) wp_unslash( $post_source[ $post_key ] );
			}

			if ( 'landing_page' === $canonical ) {
				$clean_val = self::sanitize_landing_url( $raw_val );
			} elseif ( 'ym_uid' === $canonical ) {
				$clean_val = self::sanitize_click_token( $raw_val, 64 );
			} elseif ( in_array( $canonical, array( 'yclid', 'ysclid', 'vkclid', 'rb_clickid', 'gclid' ), true ) ) {
				$clean_val = self::sanitize_click_token( $raw_val, 128 );
			} else {
				$clean_val = self::sanitize_utm_value( $raw_val, 128 );
			}

			if ( '' !== $clean_val ) {
				$result[ $canonical ] = $clean_val;
			}
		}

		// Direct fallback to Yandex Metrika first-party cookie _ym_uid if not already in kzmrm_attr_v1.
		if ( empty( $result['ym_uid'] ) && isset( $cookie_source['_ym_uid'] ) && is_scalar( $cookie_source['_ym_uid'] ) ) {
			$ym_fallback = self::sanitize_click_token( (string) wp_unslash( $cookie_source['_ym_uid'] ), 64 );
			if ( '' !== $ym_fallback ) {
				$result['ym_uid'] = $ym_fallback;
			}
		}

		return $result;
	}

	/**
	 * Sanitize click IDs and _ym_uid tokens (strictly alphanumeric + safe token chars, zero HTML/JS).
	 *
	 * @param string $value   Raw token string.
	 * @param int    $max_len Maximum allowed character length.
	 * @return string
	 */
	public static function sanitize_click_token( $value, $max_len = 128 ) {
		$value = wp_strip_all_tags( (string) $value, true );
		$value = sanitize_text_field( $value );
		// Click IDs (yclid, ysclid, vkclid, rb_clickid, gclid, _ym_uid) only contain ASCII letters, digits, _, -, ., :
		$value = preg_replace( '/[^A-Za-z0-9_\-\.:]/', '', $value );
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( strlen( $value ) > $max_len ) {
			$value = substr( $value, 0, $max_len );
		}
		return $value;
	}

	/**
	 * Sanitize UTM tag value (supports Cyrillic & Latin campaign names while stripping HTML, tags, quotes, and control chars).
	 *
	 * @param string $value   Raw UTM string.
	 * @param int    $max_len Maximum UTF-8 characters.
	 * @return string
	 */
	public static function sanitize_utm_value( $value, $max_len = 128 ) {
		$value = (string) $value;
		// Remove any <...> tag constructs completely alongside their tag names, plus strip quotes/angle brackets/script keywords.
		$value = wp_strip_all_tags( $value, true );
		$value = sanitize_text_field( $value );
		$value = str_replace( array( '<', '>', '"', "'", '`', '\\', ';', '(', ')' ), '', $value );
		$value = trim( $value );

		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $value, 'UTF-8' ) > $max_len ) {
				$value = mb_substr( $value, 0, $max_len, 'UTF-8' );
			}
		} elseif ( strlen( $value ) > $max_len ) {
			$value = substr( $value, 0, $max_len );
		}

		return $value;
	}

	/**
	 * Sanitize landing page URL or relative path (strictly HTTP/HTTPS or leading slash, zero javascript:/data: schemes).
	 *
	 * @param string $value Raw URL or path.
	 * @return string
	 */
	public static function sanitize_landing_url( $value ) {
		$value = trim( wp_strip_all_tags( (string) $value, true ) );
		if ( '' === $value ) {
			return '';
		}

		// Relative path on current site -> convert to full home_url or keep clean relative path.
		if ( '/' === $value[0] && ( strlen( $value ) < 2 || '/' !== $value[1] ) ) {
			$value = home_url( $value );
		}

		$clean = esc_url_raw( $value, array( 'http', 'https' ) );
		if ( ! is_string( $clean ) || '' === $clean ) {
			return '';
		}

		// Remove angle brackets, quotes, and cap length.
		$clean = str_replace( array( '<', '>', '"', "'", '`' ), '', $clean );
		if ( strlen( $clean ) > 500 ) {
			$clean = substr( $clean, 0, 500 );
		}

		return $clean;
	}

	/**
	 * Classic WooCommerce checkout handler (woocommerce_checkout_create_order).
	 *
	 * @param object               $order WC_Order object (unsaved yet; WC calls $order->save() right after).
	 * @param array<string, mixed> $data  Posted checkout fields.
	 * @return void
	 */
	public static function save_order_attribution_classic( $order, $data = array() ) {
		unset( $data );
		self::apply_attribution_to_order( $order, false );
	}

	/**
	 * WooCommerce Blocks Store API checkout handler (woocommerce_store_api_checkout_update_order_meta).
	 *
	 * @param object $order WC_Order object.
	 * @return void
	 */
	public static function save_order_attribution_store_api( $order ) {
		self::apply_attribution_to_order( $order, false );
	}

	/**
	 * Persist sanitized attribution values onto a WC_Order instance via HPOS-safe update_meta_data().
	 *
	 * @param object               $order         WC_Order object.
	 * @param bool                 $save_explicit Whether to explicitly invoke $order->save().
	 * @param array<string, mixed> $cookie_source Optional cookie source array for testing.
	 * @param array<string, mixed> $post_source   Optional POST source array for testing.
	 * @return int Number of attribution meta fields written.
	 */
	public static function apply_attribution_to_order( $order, $save_explicit = false, $cookie_source = null, $post_source = null ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) ) {
			return 0;
		}

		$settings = KZMRM_Settings::get_settings();
		if ( empty( $settings['enable_attribution'] ) ) {
			return 0;
		}

		$attribution = self::get_sanitized_attribution( $cookie_source, $post_source );
		if ( empty( $attribution ) ) {
			return 0;
		}

		$meta_map = self::get_order_meta_map();
		$written  = 0;

		foreach ( $meta_map as $attr_key => $meta_key ) {
			if ( ! empty( $attribution[ $attr_key ] ) ) {
				$order->update_meta_data( $meta_key, $attribution[ $attr_key ] );
				++$written;
			}
		}

		if ( $written > 0 && $save_explicit && method_exists( $order, 'save' ) ) {
			$order->save();
		}

		return $written;
	}

	/**
	 * Enrich Contact Form 7 submission array with sanitized cookie attribution fields if missing.
	 *
	 * @param array<string, mixed> $posted_data Contact Form 7 posted fields.
	 * @return array<string, mixed>
	 */
	public static function enrich_cf7_posted_data( $posted_data ) {
		if ( ! is_array( $posted_data ) ) {
			return $posted_data;
		}

		$settings = KZMRM_Settings::get_settings();
		if ( empty( $settings['enable_attribution'] ) || empty( $settings['enable_form_injection'] ) ) {
			return $posted_data;
		}

		$attribution = self::get_sanitized_attribution();
		foreach ( $attribution as $key => $val ) {
			$field_name = 'kzmrm_' . $key;
			if ( empty( $posted_data[ $field_name ] ) ) {
				$posted_data[ $field_name ] = $val;
			}
		}

		return $posted_data;
	}

	/**
	 * Register read-only attribution meta box on WooCommerce order admin screens (both HPOS and legacy CPT).
	 *
	 * @return void
	 */
	public static function register_order_meta_box() {
		$screens = array( 'shop_order' );

		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos_screen = wc_get_page_screen_id( 'shop-order' );
			if ( is_string( $hpos_screen ) && '' !== $hpos_screen ) {
				$screens[] = $hpos_screen;
			}
		} else {
			$screens[] = 'woocommerce_page_wc-orders';
		}

		$screens = array_unique( $screens );

		foreach ( $screens as $screen ) {
			add_meta_box(
				'kzmrm_order_attribution_box',
				__( 'MRM Сквозная аналитика (источник заказа)', 'mrm-vitrina' ),
				array( __CLASS__, 'render_order_meta_box' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render read-only attribution summary inside WooCommerce order admin screen.
	 *
	 * Supports both HPOS ($post_or_order_object is WC_Order) and legacy CPT ($post_or_order_object is WP_Post).
	 *
	 * @param object $post_or_order_object WC_Order or WP_Post instance.
	 * @return void
	 */
	public static function render_order_meta_box( $post_or_order_object ) {
		$order = null;
		if ( is_object( $post_or_order_object ) && method_exists( $post_or_order_object, 'get_meta' ) ) {
			$order = $post_or_order_object;
		} elseif ( is_object( $post_or_order_object ) && isset( $post_or_order_object->ID ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( absint( $post_or_order_object->ID ) );
		}

		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			echo '<p>' . esc_html__( 'Данные заказа недоступны.', 'mrm-vitrina' ) . '</p>';
			return;
		}

		$labels = array(
			'_mrm_yclid'              => 'YCLID (Яндекс Директ)',
			'_mrm_ysclid'             => 'YSCLID (Поиск Яндекса)',
			'_mrm_vkclid'             => 'VKCLID (VK Реклама)',
			'_mrm_rb_clickid'         => 'RB ClickID',
			'_mrm_gclid'              => 'GCLID',
			'_mrm_ym_uid'             => 'Яндекс Метрика (_ym_uid)',
			'_mrm_first_utm_source'   => 'First UTM Source',
			'_mrm_first_utm_medium'   => 'First UTM Medium',
			'_mrm_first_utm_campaign' => 'First UTM Campaign',
			'_mrm_last_utm_source'    => 'Last UTM Source',
			'_mrm_last_utm_medium'    => 'Last UTM Medium',
			'_mrm_last_utm_campaign'  => 'Last UTM Campaign',
			'_mrm_landing_page'       => 'Страница входа',
		);

		$rows = array();
		foreach ( $labels as $meta_key => $label ) {
			$val = (string) $order->get_meta( $meta_key, true );
			if ( '' !== $val ) {
				$rows[] = array(
					'key'   => $meta_key,
					'label' => $label,
					'value' => $val,
				);
			}
		}

		if ( empty( $rows ) ) {
			echo '<p class="description">' . esc_html__( 'Рекламные метки (YCLID, VKCLID, UTM, _ym_uid) для этого заказа не зафиксированы (прямой заход или блокировка cookies).', 'mrm-vitrina' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped" style="border:0;box-shadow:none;"><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			echo '<th style="padding:6px 4px;font-weight:600;font-size:12px;">' . esc_html( $row['label'] ) . '</th>';
			echo '<td style="padding:6px 4px;word-break:break-all;font-size:12px;">';
			if ( '_mrm_landing_page' === $row['key'] ) {
				echo '<a href="' . esc_url( $row['value'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $row['value'] ) . '</a>';
			} else {
				echo '<code>' . esc_html( $row['value'] ) . '</code>';
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
}
