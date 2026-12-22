=== MRM Vitrina — llms.txt, Product Schema & YCLID Attribution ===
Contributors: kurzemnek
Tags: llms-txt, woocommerce, schema, utm, seo
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Dynamic /llms.txt (<32 KiB MRM v2.0), Schema.org Product JSON-LD, and 152-FZ clean YCLID/VKCLID/UTM attribution for WordPress & WooCommerce.

== Description ==

**MRM-Витрина (`mrm-vitrina`)** prepares Russian WordPress and WooCommerce websites for Machine-Readable Marketing (MRM v2.0), AI search engines, and end-to-end ad attribution without external trackers or telemetry.

= Three Core Modules =

1. **Dynamic `/llms.txt` (< 32 KiB MRM v2.0 budget), `/llms-full.txt` & AI `robots.txt` directives**
   * Serves `/llms.txt` and `/llms-full.txt` as `text/plain; charset=utf-8` via clean WordPress rewrite rules and query var fallbacks (`?mrm_llms=1` and `?mrm_llms=full`).
   * Aggregates site identity, WooCommerce product categories, active published/in-stock products (price, currency, availability, summary, canonical URL), and key pages/posts.
   * Enforces a deterministic `< 31500` UTF-8 byte cap on `/llms.txt` so it strictly complies with the `< 32 KiB` MRM v2.0 budget.
   * Caches output via WordPress transients and invalidates automatically on `save_post`, `deleted_post`, and WooCommerce product updates.
   * Optional toggle (enabled by default) appending `Allow: /` and `Sitemap:` directives in `robots.txt` for `OAI-SearchBot`, `ChatGPT-User`, `GPTBot`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`, `Applebot-Extended`, and `Yandex`.

2. **Connected `@graph` Schema.org JSON-LD**
   * Outputs valid `<script type="application/ld+json">` in `wp_head` connecting `Organization`, `WebSite`, `Product` / `Offer`, and `BreadcrumbList`.
   * Includes a smart compatibility mode to disable Product JSON-LD when Yoast SEO, Rank Math, or WooCommerce default schema is preferred, preventing duplicate graph collisions.

3. **First-Touch & Last-Touch Ad Attribution (`yclid`, `ysclid`, `vkclid`, `rb_clickid`, `gclid`, `_ym_uid`, `utm_*`)**
   * Lightweight vanilla JavaScript (`< 3 KiB`, zero jQuery, zero external network requests, 100% 152-FZ compliant) stores first-touch and last-touch click IDs, UTM tags, landing page, and Yandex Metrika `_ym_uid` in a first-party cookie `kzmrm_attr_v1` (90 days, `SameSite=Lax`).
   * Injects hidden attribution inputs into Contact Form 7, WPForms, and lead `<form>` elements.
   * Saves attribution metadata into both classic WooCommerce checkout (`woocommerce_checkout_create_order`) and WooCommerce Blocks Store API checkout (`woocommerce_store_api_checkout_update_order_meta`) using HPOS-compatible `$order->update_meta_data()`.
   * Displays a read-only **«MRM Сквозная аналитика (источник заказа)»** meta box on WooCommerce order admin screens (both HPOS `wc-orders` and legacy `shop_order`).

= Links =

* Product page: [https://kurzemnek.ru/tools/vitrina](https://kurzemnek.ru/tools/vitrina)
* GitHub repository: [https://github.com/kurzemnek/mrm-vitrina](https://github.com/kurzemnek/mrm-vitrina)
* Author: [Valery Kurzemnek](https://kurzemnek.ru)

== Installation ==

1. Upload the `mrm-vitrina` folder to `/wp-content/plugins/` or install the ZIP archive via **Plugins -> Add New -> Upload Plugin**.
2. Activate **MRM-Витрина** through the **Plugins** screen in WordPress.
3. Visit **Settings -> MRM-Витрина** (`Настройки -> MRM-Витрина`) to review `/llms.txt`, `Schema.org`, and attribution options.
4. If `/llms.txt` returns 404 on Nginx/Apache before rewrite flush, click **Settings -> Permalinks -> Save Changes** or use `?mrm_llms=1`.

== Frequently Asked Questions ==

= Does MRM-Витрина send data to external servers? =

No. The plugin contains zero telemetry, zero external API calls, and zero third-party scripts or fonts. All attribution data stays in a first-party cookie on your domain and inside your WordPress/WooCommerce database.

= Is WooCommerce High-Performance Order Storage (HPOS) supported? =

Yes. Official `custom_order_tables` compatibility is declared via `FeaturesUtil::declare_compatibility`, and all order metadata uses `$order->update_meta_data()` and `$order->get_meta()`.

= Does it work without WooCommerce? =

Yes. On standard WordPress sites without WooCommerce, `/llms.txt`, `/llms-full.txt`, AI `robots.txt` rules, `Organization` + `WebSite` + `BreadcrumbList` JSON-LD, and lead form UTM/YCLID injection all work seamlessly.

== Changelog ==

= 1.0.0 =
* Initial release: dynamic `/llms.txt` (< 32 KiB) & `/llms-full.txt`, AI `robots.txt` rules, `@graph` Schema.org JSON-LD, and HPOS-compatible first/last-touch ad attribution for WooCommerce & forms.
