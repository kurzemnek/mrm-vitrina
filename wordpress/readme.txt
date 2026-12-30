=== MRM Vitrina ===
Contributors: kurzemnek
Tags: woocommerce, attribution, utm, schema, llms-txt
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WooCommerce HPOS first/last-touch ad attribution (YCLID, VKCLID, GCLID, UTM), connected @graph Product JSON-LD, and 32 KiB /llms.txt.

== Description ==

**MRM Vitrina (`mrm-vitrina`)** unifies first-party multi-touch ad attribution for WooCommerce HPOS and lead forms, conflict-aware `@graph` Product JSON-LD, and a strict 32 KiB catalog `/llms.txt` endpoint — with zero external trackers, zero telemetry, and full 152-FZ / GDPR local data residency.

= Why MRM Vitrina Stands Out =

Unlike standalone `llms.txt` post exporters, **MRM Vitrina** is built specifically for e-commerce and B2B lead-generation stores that need machine-readable catalog discovery **and** verifiable revenue attribution in one zero-dependency plugin:

* **WooCommerce HPOS + Blocks Store API Order Attribution:** Captures both **first-touch** and **last-touch** ad click IDs (`yclid`, `ysclid`, `vkclid`, `rb_clickid`, `gclid`, Yandex Metrika `_ym_uid`, and `utm_*`) in a first-party cookie and persists them directly into WooCommerce order metadata across both classic checkout and React-based WooCommerce Blocks Store API checkout, plus Contact Form 7 and WPForms.
* **Collision-Safe `@graph` Product & Offer JSON-LD:** Links `Organization`, `WebSite`, `BreadcrumbList`, and live WooCommerce `Product`/`Offer` stock and pricing into a single `@graph`, automatically yielding Product schema when Yoast SEO, Rank Math, or WooCommerce schema is preferred.
* **Deterministic 32 KiB WooCommerce Catalog `/llms.txt`:** Compiles live, in-stock WooCommerce products (SKU, price, currency, availability, canonical URL) and categories within a strict 31,500-byte UTF-8 budget so AI shopping and answer engines never truncate your storefront catalog.

= Three Core Modules =

1. **First-Touch & Last-Touch Ad Attribution (`yclid`, `ysclid`, `vkclid`, `rb_clickid`, `gclid`, `_ym_uid`, `utm_*`)**
   * Lightweight vanilla JavaScript (under 3 KiB, zero jQuery, zero external network requests, 100% 152-FZ compliant) stores first-touch and last-touch click IDs, UTM tags, landing page, and Yandex Metrika `_ym_uid` in a first-party cookie `kzmrm_attr_v1` (90 days, `SameSite=Lax`).
   * Injects hidden attribution inputs into Contact Form 7, WPForms, and lead `form` elements.
   * Saves attribution metadata into both classic WooCommerce checkout (`woocommerce_checkout_create_order`) and WooCommerce Blocks Store API checkout (`woocommerce_store_api_checkout_update_order_meta`) using HPOS-compatible `$order->update_meta_data()`.
   * Displays a read-only **MRM Order Attribution** meta box on WooCommerce order admin screens (both HPOS `wc-orders` and legacy `shop_order`).

2. **Connected `@graph` Schema.org JSON-LD**
   * Outputs valid `application/ld+json` structured data in `wp_head` connecting `Organization`, `WebSite`, `Product` / `Offer`, and `BreadcrumbList`.
   * Includes a smart compatibility mode to disable Product JSON-LD when Yoast SEO, Rank Math, or WooCommerce default schema is preferred, preventing duplicate graph collisions.

3. **Dynamic `/llms.txt` (under 32 KiB MRM v2.0 budget), `/llms-full.txt` & AI `robots.txt` directives**
   * Serves `/llms.txt` and `/llms-full.txt` as `text/plain; charset=utf-8` via clean WordPress rewrite rules and query var fallbacks (`?mrm_llms=1` and `?mrm_llms=full`).
   * Aggregates site identity, WooCommerce product categories, active published/in-stock products (price, currency, availability, summary, canonical URL), and key pages/posts.
   * Enforces a deterministic 31,500 UTF-8 byte cap on `/llms.txt` so it strictly complies with the 32 KiB MRM v2.0 budget.
   * Caches output via WordPress transients and invalidates automatically on `save_post`, `deleted_post`, and WooCommerce product updates.
   * Optional toggle (enabled by default) appending `Allow: /` and `Sitemap:` directives in `robots.txt` for `OAI-SearchBot`, `ChatGPT-User`, `GPTBot`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`, `Applebot-Extended`, and `Yandex`.

= Links =

* Product page: [https://kurzemnek.ru/tools/vitrina](https://kurzemnek.ru/tools/vitrina)
* GitHub repository: [https://github.com/kurzemnek/mrm-vitrina](https://github.com/kurzemnek/mrm-vitrina)
* Author: [Valery Kurzemnek](https://kurzemnek.ru)

== Installation ==

1. Upload the `mrm-vitrina` folder to `/wp-content/plugins/` or install the ZIP archive via **Plugins -> Add New -> Upload Plugin**.
2. Activate **MRM Vitrina** through the **Plugins** screen in WordPress.
3. Visit **Settings -> MRM-Витрина** to configure attribution, `Schema.org`, and `/llms.txt` options.
4. If `/llms.txt` returns 404 on Nginx/Apache before rewrite flush, click **Settings -> Permalinks -> Save Changes** or use `?mrm_llms=1`.

== Frequently Asked Questions ==

= Does MRM Vitrina send data to external servers? =

No. The plugin contains zero telemetry, zero external API calls, and zero third-party scripts or fonts. All attribution data stays in a first-party cookie on your domain and inside your WordPress/WooCommerce database.

= Is WooCommerce High-Performance Order Storage (HPOS) supported? =

Yes. Official `custom_order_tables` compatibility is declared via `FeaturesUtil::declare_compatibility`, and all order metadata uses `$order->update_meta_data()` and `$order->get_meta()`.

= Does it work without WooCommerce? =

Yes. On standard WordPress sites without WooCommerce, lead form UTM/YCLID/VKCLID/GCLID attribution injection, `Organization` + `WebSite` + `BreadcrumbList` JSON-LD, `/llms.txt`, `/llms-full.txt`, and AI `robots.txt` rules all work out of the box.

== Changelog ==

= 1.0.1 =
* Fixed `readme.txt` short description truncation caused by an unescaped less-than sign before `32 KiB`.
* Clarified core WooCommerce HPOS & Blocks Store API first/last-touch ad attribution (`yclid`, `vkclid`, `gclid`, `_ym_uid`, `utm_*`) and `@graph` JSON-LD differentiation in plugin documentation.

= 1.0.0 =
* Initial release: HPOS-compatible first/last-touch ad attribution for WooCommerce & forms, `@graph` Schema.org JSON-LD, dynamic `/llms.txt` (under 32 KiB) & `/llms-full.txt`, and AI `robots.txt` rules.
