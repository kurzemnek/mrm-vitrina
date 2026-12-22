<?php
/**
 * Admin settings module for MRM-Витрина.
 *
 * @package MRM_Vitrina
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages plugin options and the Settings -> MRM-Витрина admin screen.
 */
class KZMRM_Settings {

	/**
	 * Option key in wp_options.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'kzmrm_settings';

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_kzmrm_flush_cache', array( __CLASS__, 'handle_flush_cache' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( KZMRM_PLUGIN_FILE ), array( __CLASS__, 'add_plugin_action_links' ) );
	}

	/**
	 * Return default plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults() {
		return array(
			'enable_llms'            => 1,
			'enable_robots_ai'       => 1,
			'org_summary'            => '',
			'org_logo_url'           => '',
			'enable_schema'          => 1,
			'product_schema_mode'    => 'auto',
			'enable_attribution'     => 1,
			'enable_form_injection'  => 1,
		);
	}

	/**
	 * Get merged plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Sanitize settings array before saving to wp_options.
	 *
	 * @param mixed $input Raw form input.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $input ) {
		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$allowed_modes = array( 'auto', 'always', 'off' );
		$raw_mode      = isset( $input['product_schema_mode'] ) ? sanitize_key( wp_unslash( $input['product_schema_mode'] ) ) : 'auto';
		if ( ! in_array( $raw_mode, $allowed_modes, true ) ) {
			$raw_mode = 'auto';
		}

		$clean = array(
			'enable_llms'           => ! empty( $input['enable_llms'] ) ? 1 : 0,
			'enable_robots_ai'      => ! empty( $input['enable_robots_ai'] ) ? 1 : 0,
			'org_summary'           => isset( $input['org_summary'] ) ? sanitize_textarea_field( wp_unslash( $input['org_summary'] ) ) : '',
			'org_logo_url'          => isset( $input['org_logo_url'] ) ? esc_url_raw( trim( wp_unslash( $input['org_logo_url'] ) ) ) : '',
			'enable_schema'         => ! empty( $input['enable_schema'] ) ? 1 : 0,
			'product_schema_mode'   => $raw_mode,
			'enable_attribution'    => ! empty( $input['enable_attribution'] ) ? 1 : 0,
			'enable_form_injection' => ! empty( $input['enable_form_injection'] ) ? 1 : 0,
		);

		KZMRM_LLMS::invalidate_cache();

		return $clean;
	}

	/**
	 * Register settings with the WordPress Settings API.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'kzmrm_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => self::get_defaults(),
			)
		);
	}

	/**
	 * Register options page under Settings.
	 *
	 * @return void
	 */
	public static function register_menu() {
		add_options_page(
			'MRM-Витрина — Настройки',
			'MRM-Витрина',
			'manage_options',
			'kzmrm-settings',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Add Settings link on Plugins list screen.
	 *
	 * @param array<int, string> $links Existing action links.
	 * @return array<int, string>
	 */
	public static function add_plugin_action_links( $links ) {
		$url           = admin_url( 'options-general.php?page=kzmrm-settings' );
		$settings_link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Настройки', 'mrm-vitrina' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Handle explicit cache and rewrite flush action from admin screen.
	 *
	 * @return void
	 */
	public static function handle_flush_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Недостаточно прав для выполнения действия.', 'mrm-vitrina' ), 403 );
		}

		check_admin_referer( 'kzmrm_flush_cache_action', 'kzmrm_flush_nonce' );

		KZMRM_LLMS::invalidate_cache();
		KZMRM_LLMS::register_rewrites();
		if ( function_exists( 'flush_rewrite_rules' ) ) {
			flush_rewrite_rules();
		}

		$redirect_url = add_query_arg(
			array(
				'page'          => 'kzmrm-settings',
				'kzmrm_flushed' => '1',
			),
			admin_url( 'options-general.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Render Settings -> MRM-Витрина admin page.
	 *
	 * @return void
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings      = self::get_settings();
		$llms_url      = home_url( '/llms.txt' );
		$llms_full_url = home_url( '/llms-full.txt' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$flushed = isset( $_GET['kzmrm_flushed'] ) ? sanitize_key( wp_unslash( $_GET['kzmrm_flushed'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'MRM-Витрина — llms.txt, Schema.org и сквозная аналитика', 'mrm-vitrina' ); ?></h1>

			<?php if ( '1' === $flushed ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php echo esc_html__( 'Кэш /llms.txt и правила ЧПУ успешно обновлены.', 'mrm-vitrina' ); ?></p>
				</div>
			<?php endif; ?>

			<p>
				<?php echo esc_html__( 'Автономная подготовка сайта и каталога WooCommerce к ИИ-поиску (MRM v2.0) и сквозной атрибуции рекламных кликов без внешних запросов (152-ФЗ).', 'mrm-vitrina' ); ?>
			</p>
			<p>
				<strong>llms.txt:</strong> <a href="<?php echo esc_url( $llms_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $llms_url ); ?></a>
				&nbsp;|&nbsp;
				<strong>llms-full.txt:</strong> <a href="<?php echo esc_url( $llms_full_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $llms_full_url ); ?></a>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'kzmrm_settings_group' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Витрина /llms.txt и /llms-full.txt', 'mrm-vitrina' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="kzmrm_settings[enable_llms]" value="1" <?php checked( 1, (int) $settings['enable_llms'] ); ?> />
								<?php echo esc_html__( 'Включить динамическую генерацию /llms.txt (< 32 KiB MRM v2.0) и /llms-full.txt', 'mrm-vitrina' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php echo esc_html__( 'Правила robots.txt для ИИ-ботов', 'mrm-vitrina' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="kzmrm_settings[enable_robots_ai]" value="1" <?php checked( 1, (int) $settings['enable_robots_ai'] ); ?> />
								<?php echo esc_html__( 'Добавлять Allow: / и Sitemap для OAI-SearchBot, ChatGPT-User, GPTBot, ClaudeBot, PerplexityBot, Google-Extended, Applebot-Extended, Yandex', 'mrm-vitrina' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="kzmrm_org_summary"><?php echo esc_html__( 'Краткое описание компании для ИИ', 'mrm-vitrina' ); ?></label>
						</th>
						<td>
							<textarea id="kzmrm_org_summary" name="kzmrm_settings[org_summary]" rows="3" cols="60" class="large-text"><?php echo esc_textarea( (string) $settings['org_summary'] ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'Используется в шапке /llms.txt и в Schema.org Organization. Если пусто — берётся стандартное описание сайта.', 'mrm-vitrina' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="kzmrm_org_logo_url"><?php echo esc_html__( 'URL логотипа компании', 'mrm-vitrina' ); ?></label>
						</th>
						<td>
							<input type="url" id="kzmrm_org_logo_url" name="kzmrm_settings[org_logo_url]" value="<?php echo esc_attr( (string) $settings['org_logo_url'] ); ?>" class="regular-text" placeholder="https://example.ru/logo.png" />
							<p class="description"><?php echo esc_html__( 'Необязательно. Если не заполнено, используется логотип темы WordPress.', 'mrm-vitrina' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php echo esc_html__( 'Schema.org @graph JSON-LD', 'mrm-vitrina' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="kzmrm_settings[enable_schema]" value="1" <?php checked( 1, (int) $settings['enable_schema'] ); ?> />
								<?php echo esc_html__( 'Выводить связанный граф Organization + WebSite + BreadcrumbList + Product в <head>', 'mrm-vitrina' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="kzmrm_product_schema_mode"><?php echo esc_html__( 'Совместимость Product JSON-LD', 'mrm-vitrina' ); ?></label>
						</th>
						<td>
							<select id="kzmrm_product_schema_mode" name="kzmrm_settings[product_schema_mode]">
								<option value="auto" <?php selected( 'auto', (string) $settings['product_schema_mode'] ); ?>><?php echo esc_html__( 'Авто (отключать Product при активном Yoast SEO / Rank Math)', 'mrm-vitrina' ); ?></option>
								<option value="always" <?php selected( 'always', (string) $settings['product_schema_mode'] ); ?>><?php echo esc_html__( 'Всегда выводить Product JSON-LD от MRM-Витрины', 'mrm-vitrina' ); ?></option>
								<option value="off" <?php selected( 'off', (string) $settings['product_schema_mode'] ); ?>><?php echo esc_html__( 'Отключить Product JSON-LD (оставить схему WooCommerce / SEO-плагина)', 'mrm-vitrina' ); ?></option>
							</select>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php echo esc_html__( 'Сквозная атрибуция (YCLID / VKCLID / UTM)', 'mrm-vitrina' ); ?></th>
						<td>
							<fieldset>
								<label>
									<input type="checkbox" name="kzmrm_settings[enable_attribution]" value="1" <?php checked( 1, (int) $settings['enable_attribution'] ); ?> />
									<?php echo esc_html__( 'Сохранять first-touch и last-touch метки и _ym_uid в first-party cookie kzmrm_attr_v1 и заказы WooCommerce', 'mrm-vitrina' ); ?>
								</label>
								<br />
								<label>
									<input type="checkbox" name="kzmrm_settings[enable_form_injection]" value="1" <?php checked( 1, (int) $settings['enable_form_injection'] ); ?> />
									<?php echo esc_html__( 'Подставлять скрытые поля атрибуции в формы (Contact Form 7, WPForms и лид-формы)', 'mrm-vitrina' ); ?>
								</label>
							</fieldset>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Сохранить настройки', 'mrm-vitrina' ) ); ?>
			</form>

			<hr />

			<h2><?php echo esc_html__( 'Обслуживание кэша и маршрутов', 'mrm-vitrina' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="kzmrm_flush_cache" />
				<?php wp_nonce_field( 'kzmrm_flush_cache_action', 'kzmrm_flush_nonce' ); ?>
				<?php submit_button( __( 'Сбросить кэш /llms.txt и обновить ЧПУ', 'mrm-vitrina' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
