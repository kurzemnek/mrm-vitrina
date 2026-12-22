<?php
/**
 * Connected @graph Schema.org JSON-LD generator for MRM-Витрина.
 *
 * @package MRM_Vitrina
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Outputs Organization, WebSite, Product/Offer, and BreadcrumbList JSON-LD in wp_head.
 */
class KZMRM_Schema {

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'output_json_ld' ), 20 );
	}

	/**
	 * Render <script type="application/ld+json"> in document head.
	 *
	 * @return void
	 */
	public static function output_json_ld() {
		$settings = KZMRM_Settings::get_settings();
		if ( empty( $settings['enable_schema'] ) ) {
			return;
		}

		$schema = self::build_graph();
		if ( empty( $schema['@graph'] ) ) {
			return;
		}

		$json = self::encode_schema_json( $schema );
		if ( '' === $json ) {
			return;
		}

		// JSON is produced by wp_json_encode and closing script tags are neutralized via <\/.
		echo '<script type="application/ld+json" class="kzmrm-schema-graph">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Encode schema payload safely for embedding inside <script type="application/ld+json">.
	 *
	 * @param array<string, mixed> $schema Schema payload.
	 * @return string
	 */
	public static function encode_schema_json( $schema ) {
		$json = wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) || '' === $json ) {
			return '';
		}
		// Prevent any "</script>" sequence inside strings from closing the HTML script element.
		return str_replace( '</', '<\/', $json );
	}

	/**
	 * Determine whether Product JSON-LD should be emitted according to compatibility settings.
	 *
	 * @return bool
	 */
	public static function should_output_product_schema() {
		$settings = KZMRM_Settings::get_settings();
		$mode     = isset( $settings['product_schema_mode'] ) ? (string) $settings['product_schema_mode'] : 'auto';

		if ( 'off' === $mode ) {
			$enabled = false;
		} elseif ( 'always' === $mode ) {
			$enabled = true;
		} else {
			// 'auto': disable Product JSON-LD if Yoast SEO or Rank Math is active to avoid duplicate @graph collisions.
			$seo_plugin_active = defined( 'WPSEO_VERSION' )
				|| defined( 'RANK_MATH_VERSION' )
				|| class_exists( 'WPSEO_Options' )
				|| class_exists( 'RankMath' );
			$enabled           = ! $seo_plugin_active;
		}

		return (bool) apply_filters( 'kzmrm_enable_product_schema', $enabled, $mode );
	}

	/**
	 * Build the complete connected Schema.org @graph array for the current request.
	 *
	 * @param object|null $explicit_product Optional WC_Product instance (facilitates unit testing & direct calls).
	 * @return array<string, mixed>
	 */
	public static function build_graph( $explicit_product = null ) {
		$settings  = KZMRM_Settings::get_settings();
		$home_url  = trailingslashit( esc_url_raw( home_url( '/' ) ) );
		$org_id    = $home_url . '#organization';
		$site_id   = $home_url . '#website';
		$site_name = wp_strip_all_tags( (string) get_bloginfo( 'name' ) );
		if ( '' === $site_name ) {
			$site_name = 'WordPress';
		}

		$org_desc = ! empty( $settings['org_summary'] )
			? wp_strip_all_tags( (string) $settings['org_summary'] )
			: wp_strip_all_tags( (string) get_bloginfo( 'description' ) );

		$logo_url = ! empty( $settings['org_logo_url'] ) ? esc_url_raw( (string) $settings['org_logo_url'] ) : self::detect_theme_logo_url();

		$organization = array(
			'@type' => 'Organization',
			'@id'   => $org_id,
			'name'  => $site_name,
			'url'   => $home_url,
		);
		if ( '' !== $org_desc ) {
			$organization['description'] = $org_desc;
		}
		if ( '' !== $logo_url ) {
			$organization['logo'] = array(
				'@type' => 'ImageObject',
				'@id'   => $home_url . '#logo',
				'url'   => $logo_url,
			);
		}

		$language = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'language' ) : 'ru-RU';
		if ( '' === $language ) {
			$language = 'ru-RU';
		}

		$website = array(
			'@type'           => 'WebSite',
			'@id'             => $site_id,
			'url'             => $home_url,
			'name'            => $site_name,
			'inLanguage'      => $language,
			'publisher'       => array( '@id' => $org_id ),
			'potentialAction' => array(
				array(
					'@type'       => 'SearchAction',
					'target'      => array(
						'@type'       => 'EntryPoint',
						'urlTemplate' => $home_url . '?s={search_term_string}',
					),
					'query-input' => 'required name=search_term_string',
				),
			),
		);

		$graph = array( $organization, $website );

		$product = $explicit_product;
		if ( null === $product && function_exists( 'is_singular' ) && is_singular( 'product' ) && function_exists( 'wc_get_product' ) ) {
			$queried_id = function_exists( 'get_queried_object_id' ) ? absint( get_queried_object_id() ) : 0;
			if ( $queried_id > 0 ) {
				$product = wc_get_product( $queried_id );
			}
		}

		$breadcrumb = self::build_breadcrumb_node( $home_url, $site_name, $product );
		if ( ! empty( $breadcrumb ) ) {
			$graph[] = $breadcrumb;
		}

		if ( is_object( $product ) && self::should_output_product_schema() ) {
			$product_node = self::build_product_node( $product, $org_id, $site_id, $site_name );
			if ( ! empty( $product_node ) ) {
				$graph[] = $product_node;
			}
		}

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}

	/**
	 * Build Schema.org Product + Offer node from a WooCommerce product object.
	 *
	 * @param object $product   WC_Product instance.
	 * @param string $org_id    Organization @id URI.
	 * @param string $site_id   WebSite @id URI.
	 * @param string $site_name Brand fallback name.
	 * @return array<string, mixed>
	 */
	public static function build_product_node( $product, $org_id, $site_id, $site_name ) {
		if ( ! method_exists( $product, 'get_name' ) || ! method_exists( $product, 'get_permalink' ) ) {
			return array();
		}

		$name        = wp_strip_all_tags( (string) $product->get_name() );
		$product_url = esc_url_raw( (string) $product->get_permalink() );
		if ( '' === $name || '' === $product_url ) {
			return array();
		}

		$raw_desc = '';
		if ( method_exists( $product, 'get_short_description' ) ) {
			$raw_desc = (string) $product->get_short_description();
		}
		if ( '' === trim( $raw_desc ) && method_exists( $product, 'get_description' ) ) {
			$raw_desc = (string) $product->get_description();
		}
		$description = KZMRM_LLMS::clean_inline_text( $raw_desc, 500 );

		$sku   = method_exists( $product, 'get_sku' ) ? sanitize_text_field( (string) $product->get_sku() ) : '';
		$price = method_exists( $product, 'get_price' ) ? trim( (string) $product->get_price() ) : '';

		$currency = function_exists( 'get_woocommerce_currency' ) ? sanitize_text_field( (string) get_woocommerce_currency() ) : 'RUB';
		if ( '' === $currency ) {
			$currency = 'RUB';
		}

		$stock_status = method_exists( $product, 'get_stock_status' ) ? (string) $product->get_stock_status() : 'instock';
		$availability = 'https://schema.org/InStock';
		if ( 'outofstock' === $stock_status ) {
			$availability = 'https://schema.org/OutOfStock';
		} elseif ( 'onbackorder' === $stock_status ) {
			$availability = 'https://schema.org/BackOrder';
		}

		$node = array(
			'@type'      => 'Product',
			'@id'        => $product_url . '#product',
			'name'       => $name,
			'url'        => $product_url,
			'isPartOf'   => array( '@id' => $site_id ),
			'brand'      => array(
				'@type' => 'Brand',
				'name'  => $site_name,
			),
		);

		if ( '' !== $description ) {
			$node['description'] = $description;
		}
		if ( '' !== $sku ) {
			$node['sku'] = $sku;
		}

		if ( method_exists( $product, 'get_image_id' ) && function_exists( 'wp_get_attachment_image_url' ) ) {
			$image_id = absint( $product->get_image_id() );
			if ( $image_id > 0 ) {
				$img_url = wp_get_attachment_image_url( $image_id, 'full' );
				if ( is_string( $img_url ) && '' !== $img_url ) {
					$node['image'] = esc_url_raw( $img_url );
				}
			}
		}

		$offer = array(
			'@type'         => 'Offer',
			'@id'           => $product_url . '#offer',
			'url'           => $product_url,
			'priceCurrency' => $currency,
			'availability'  => $availability,
			'itemCondition' => 'https://schema.org/NewCondition',
			'seller'        => array( '@id' => $org_id ),
		);

		if ( '' !== $price && is_numeric( $price ) ) {
			$offer['price'] = number_format( (float) $price, 2, '.', '' );
		}

		$node['offers'] = $offer;

		return $node;
	}

	/**
	 * Build Schema.org BreadcrumbList node for singular pages/posts/products.
	 *
	 * @param string      $home_url  Trailing-slashed home URL.
	 * @param string      $site_name Site title.
	 * @param object|null $product   Optional WC_Product instance.
	 * @return array<string, mixed>
	 */
	protected static function build_breadcrumb_node( $home_url, $site_name, $product = null ) {
		$items    = array();
		$position = 1;

		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $position++,
			'name'     => $site_name,
			'item'     => $home_url,
		);

		$current_url = '';

		if ( is_object( $product ) && method_exists( $product, 'get_name' ) && method_exists( $product, 'get_permalink' ) ) {
			if ( method_exists( $product, 'get_category_ids' ) && function_exists( 'get_term' ) ) {
				$cat_ids = $product->get_category_ids();
				if ( is_array( $cat_ids ) && ! empty( $cat_ids ) ) {
					$primary_term = get_term( absint( $cat_ids[0] ), 'product_cat' );
					if ( is_object( $primary_term ) && ! is_wp_error( $primary_term ) && ! empty( $primary_term->name ) ) {
						$term_link = get_term_link( $primary_term );
						if ( is_string( $term_link ) && '' !== $term_link ) {
							$items[] = array(
								'@type'    => 'ListItem',
								'position' => $position++,
								'name'     => wp_strip_all_tags( (string) $primary_term->name ),
								'item'     => esc_url_raw( $term_link ),
							);
						}
					}
				}
			}

			$current_url = esc_url_raw( (string) $product->get_permalink() );
			$prod_name   = wp_strip_all_tags( (string) $product->get_name() );
			if ( '' !== $current_url && '' !== $prod_name ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $position++,
					'name'     => $prod_name,
					'item'     => $current_url,
				);
			}
		} elseif ( function_exists( 'is_singular' ) && is_singular() && function_exists( 'get_queried_object_id' ) ) {
			$post_id = absint( get_queried_object_id() );
			if ( $post_id > 0 ) {
				$title       = wp_strip_all_tags( (string) get_the_title( $post_id ) );
				$current_url = esc_url_raw( (string) get_permalink( $post_id ) );
				if ( '' !== $title && '' !== $current_url && $current_url !== $home_url ) {
					$items[] = array(
						'@type'    => 'ListItem',
						'position' => $position++,
						'name'     => $title,
						'item'     => $current_url,
					);
				}
			}
		}

		if ( count( $items ) < 2 || '' === $current_url ) {
			return array();
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $current_url . '#breadcrumb',
			'itemListElement' => $items,
		);
	}

	/**
	 * Detect custom logo or site icon URL if no custom logo URL is configured.
	 *
	 * @return string
	 */
	protected static function detect_theme_logo_url() {
		if ( function_exists( 'get_theme_mod' ) && function_exists( 'wp_get_attachment_image_url' ) ) {
			$custom_logo_id = absint( get_theme_mod( 'custom_logo' ) );
			if ( $custom_logo_id > 0 ) {
				$url = wp_get_attachment_image_url( $custom_logo_id, 'full' );
				if ( is_string( $url ) && '' !== $url ) {
					return esc_url_raw( $url );
				}
			}
		}
		if ( function_exists( 'get_site_icon_url' ) ) {
			$icon = get_site_icon_url();
			if ( is_string( $icon ) && '' !== $icon ) {
				return esc_url_raw( $icon );
			}
		}
		return '';
	}
}
