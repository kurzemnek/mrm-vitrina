<?php

class shopMrmvitrinaPlugin extends shopPlugin
{
    const COOKIE_NAME = 'wa_mrm_attr_v1';
    const LLMS_MAX_BYTES = 31500;

    /**
     * Register frontend routes for /llms.txt and /llms-full.txt when enabled.
     *
     * @param array $route
     * @return array
     */
    public function routing($route = array())
    {
        if (!$this->isSettingEnabled('enable_llms_txt', true)) {
            return array();
        }
        return parent::routing($route);
    }

    /**
     * Hook: frontend_head
     * Outputs @graph JSON-LD (Organization + Product + Offer) and loads first-party js/attribution.js.
     *
     * @param mixed $route
     * @return string
     */
    public function frontendHead($route = null)
    {
        $chunks = array();

        if ($this->isSettingEnabled('enable_attribution', true)) {
            $version = rawurlencode((string) $this->getVersion());
            $jsUrl = $this->getPluginStaticUrl(false) . 'js/attribution.js?v=' . $version;
            $escapedUrl = htmlspecialchars($jsUrl, ENT_QUOTES, 'UTF-8');
            $chunks[] = '<script src="' . $escapedUrl . '" defer></script>';
        }

        if ($this->isSettingEnabled('enable_jsonld', true)) {
            $shopInfo = $this->resolveShopInfo();
            $product = $this->resolveCurrentProduct($shopInfo['url']);
            $graph = self::buildJsonLdGraph($shopInfo, $product);
            $json = json_encode(
                $graph,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
            );
            if (is_string($json) && $json !== '') {
                $chunks[] = '<script type="application/ld+json">' . $json . '</script>';
            }
        }

        return $chunks ? ("\n" . implode("\n", $chunks) . "\n") : '';
    }

    /**
     * Hook: order_action.create
     * Reads & sanitizes first-party cookie wa_mrm_attr_v1 and saves mrm_* params into shopOrderParamsModel.
     *
     * @param array $params
     * @return void
     */
    public function orderActionCreate($params)
    {
        if (!$this->isSettingEnabled('enable_attribution', true)) {
            return;
        }
        if (!is_array($params) || empty($params['order_id'])) {
            return;
        }

        $orderId = (int) $params['order_id'];
        if ($orderId <= 0) {
            return;
        }

        $rawCookie = waRequest::cookie(self::COOKIE_NAME, '', waRequest::TYPE_STRING);
        $fallbackYmUid = waRequest::cookie('_ym_uid', '', waRequest::TYPE_STRING);

        $orderParams = self::extractOrderAttributionParams($rawCookie, $fallbackYmUid);
        if (empty($orderParams)) {
            return;
        }

        $model = $this->createOrderParamsModel();
        // Pass $delete_old = false to preserve native Shop-Script order parameters.
        $model->set($orderId, $orderParams, false);
    }

    /**
     * Check boolean setting with safe default when plugin was freshly installed.
     *
     * @param string $key
     * @param bool   $default
     * @return bool
     */
    public function isSettingEnabled($key, $default = true)
    {
        $val = $this->getSettings($key);
        if ($val === null) {
            return (bool) $default;
        }
        return !empty($val);
    }

    /**
     * Resolve storefront metadata for JSON-LD and /llms.txt generation.
     *
     * @return array
     */
    public function resolveShopInfo()
    {
        $brandName = trim((string) $this->getSettings('brand_name'));
        $brandDesc = trim((string) $this->getSettings('brand_description'));
        $shopName = '';
        $currency = 'RUB';
        $phone = '';
        $email = '';

        try {
            $appConfig = wa('shop')->getConfig();
            if ($appConfig && method_exists($appConfig, 'getGeneralSettings')) {
                $shopName = trim((string) $appConfig->getGeneralSettings('name'));
                $phone = trim((string) $appConfig->getGeneralSettings('phone'));
                $email = trim((string) $appConfig->getGeneralSettings('email'));
            }
            if ($appConfig && method_exists($appConfig, 'getCurrency')) {
                $curr = strtoupper(trim((string) $appConfig->getCurrency(true)));
                if ($curr !== '') {
                    $currency = ($curr === 'RUR') ? 'RUB' : $curr;
                }
            }
        } catch (Exception $e) {
            // Fallback gracefully outside full Shop-Script context.
        }

        if ($brandName === '') {
            $brandName = $shopName !== '' ? $shopName : 'Интернет-магазин';
        }

        $baseUrl = '';
        try {
            $routing = wa()->getRouting();
            if ($routing) {
                $baseUrl = (string) wa()->getRouteUrl('shop/frontend', array(), true);
            }
        } catch (Exception $e) {
            $baseUrl = '';
        }
        if ($baseUrl === '') {
            $host = waRequest::server('HTTP_HOST', 'localhost', waRequest::TYPE_STRING);
            $https = waRequest::isHttps();
            $baseUrl = ($https ? 'https://' : 'http://') . preg_replace('/[^A-Za-z0-9.:-]/', '', $host) . '/';
        }

        $maxProducts = (int) $this->getSettings('llms_max_products');
        if ($maxProducts <= 0) {
            $maxProducts = 120;
        }

        return array(
            'name' => self::cleanPlainText($brandName, 200),
            'description' => self::cleanPlainText($brandDesc, 600),
            'url' => rtrim($baseUrl, '/') . '/',
            'currency' => $currency,
            'phone' => self::cleanPlainText($phone, 64),
            'email' => self::cleanPlainText($email, 128),
            'max_products' => min($maxProducts, 500),
        );
    }

    /**
     * Build Schema.org @graph (Organization + Product + Offer when product is present).
     *
     * @param array      $shopInfo
     * @param array|null $product
     * @return array
     */
    public static function buildJsonLdGraph(array $shopInfo, $product = null)
    {
        $baseUrl = isset($shopInfo['url']) && $shopInfo['url'] !== ''
            ? rtrim((string) $shopInfo['url'], '/') . '/'
            : 'https://localhost/';
        $orgId = $baseUrl . '#organization';

        $orgNode = array(
            '@type' => 'Organization',
            '@id' => $orgId,
            'name' => isset($shopInfo['name']) && $shopInfo['name'] !== ''
                ? self::cleanPlainText($shopInfo['name'], 200)
                : 'Интернет-магазин',
            'url' => $baseUrl,
        );
        if (!empty($shopInfo['description'])) {
            $orgNode['description'] = self::cleanPlainText($shopInfo['description'], 500);
        }
        if (!empty($shopInfo['email'])) {
            $orgNode['email'] = self::cleanPlainText($shopInfo['email'], 128);
        }
        if (!empty($shopInfo['phone'])) {
            $orgNode['telephone'] = self::cleanPlainText($shopInfo['phone'], 64);
        }

        $graph = array($orgNode);

        if (is_array($product) && !empty($product['name'])) {
            $prodUrl = !empty($product['url']) ? (string) $product['url'] : $baseUrl;
            $prodId = rtrim($prodUrl, '#') . '#product';
            $offerId = rtrim($prodUrl, '#') . '#offer';

            $currency = !empty($product['currency'])
                ? strtoupper((string) $product['currency'])
                : (!empty($shopInfo['currency']) ? strtoupper((string) $shopInfo['currency']) : 'RUB');
            if ($currency === 'RUR') {
                $currency = 'RUB';
            }

            $priceVal = isset($product['price']) ? (float) $product['price'] : 0.0;
            $inStock = !isset($product['in_stock']) || (bool) $product['in_stock'];

            $offerNode = array(
                '@type' => 'Offer',
                '@id' => $offerId,
                'url' => $prodUrl,
                'priceCurrency' => preg_replace('/[^A-Z]/', '', $currency) ?: 'RUB',
                'price' => number_format(max(0.0, $priceVal), 2, '.', ''),
                'availability' => $inStock
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'seller' => array('@id' => $orgId),
            );

            $prodNode = array(
                '@type' => 'Product',
                '@id' => $prodId,
                'name' => self::cleanPlainText($product['name'], 250),
                'url' => $prodUrl,
            );
            if (!empty($product['description'])) {
                $prodNode['description'] = self::cleanPlainText($product['description'], 1000);
            }
            if (!empty($product['sku'])) {
                $prodNode['sku'] = self::cleanPlainText($product['sku'], 100);
            }
            if (!empty($product['image'])) {
                $prodNode['image'] = (string) $product['image'];
            }
            if (!empty($product['category'])) {
                $prodNode['category'] = self::cleanPlainText($product['category'], 160);
            }
            $prodNode['offers'] = $offerNode;

            $graph[] = $prodNode;
            $graph[] = $offerNode;
        }

        return array(
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        );
    }

    /**
     * Parse & strictly sanitize wa_mrm_attr_v1 cookie into Shop-Script order parameters.
     *
     * @param string $rawCookie
     * @param string $fallbackYmUid
     * @return array
     */
    public static function extractOrderAttributionParams($rawCookie, $fallbackYmUid = '')
    {
        $result = array();
        $data = array();

        if (is_string($rawCookie) && $rawCookie !== '' && strlen($rawCookie) <= 4096) {
            $decoded = json_decode($rawCookie, true);
            if (!is_array($decoded)) {
                $urldecoded = rawurldecode($rawCookie);
                if (strlen($urldecoded) <= 4096) {
                    $decoded = json_decode($urldecoded, true);
                }
            }
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }

        $first = array();
        if (isset($data['f']) && is_array($data['f'])) {
            $first = $data['f'];
        } elseif (isset($data['first']) && is_array($data['first'])) {
            $first = $data['first'];
        }

        $last = array();
        if (isset($data['l']) && is_array($data['l'])) {
            $last = $data['l'];
        } elseif (isset($data['last']) && is_array($data['last'])) {
            $last = $data['last'];
        }

        $yclid = self::sanitizeClickId(
            !empty($first['yclid']) ? $first['yclid'] : (isset($last['yclid']) ? $last['yclid'] : '')
        );
        if ($yclid !== '') {
            $result['mrm_yclid'] = $yclid;
        }

        $ysclid = self::sanitizeClickId(
            !empty($first['ysclid']) ? $first['ysclid'] : (isset($last['ysclid']) ? $last['ysclid'] : '')
        );
        if ($ysclid !== '') {
            $result['mrm_ysclid'] = $ysclid;
        }

        $vkclid = self::sanitizeClickId(
            !empty($first['vkclid']) ? $first['vkclid'] : (isset($last['vkclid']) ? $last['vkclid'] : '')
        );
        if ($vkclid !== '') {
            $result['mrm_vkclid'] = $vkclid;
        }

        $ymUid = self::sanitizeClickId(!empty($data['ym_uid']) ? $data['ym_uid'] : '', 64);
        if ($ymUid === '') {
            $ymUid = self::sanitizeClickId($fallbackYmUid, 64);
        }
        if ($ymUid !== '') {
            $result['mrm_ym_uid'] = $ymUid;
        }

        $firstUtm = self::sanitizeUtmValue(isset($first['utm']) ? $first['utm'] : '');
        if ($firstUtm !== '') {
            $result['mrm_first_utm'] = $firstUtm;
        }

        $lastUtm = self::sanitizeUtmValue(isset($last['utm']) ? $last['utm'] : '');
        if ($lastUtm === '' && $firstUtm !== '') {
            $lastUtm = $firstUtm;
        }
        if ($lastUtm !== '') {
            $result['mrm_last_utm'] = $lastUtm;
        }

        $landing = self::sanitizeLanding(
            !empty($first['landing']) ? $first['landing'] : (isset($data['landing']) ? $data['landing'] : '')
        );
        if ($landing !== '') {
            $result['mrm_landing'] = $landing;
        }

        return $result;
    }

    /**
     * Deterministically compile /llms.txt (< 32 KiB) or /llms-full.txt from categories and products.
     *
     * @param array $shopInfo
     * @param array $categories
     * @param array $products
     * @param bool  $isFull
     * @param int   $maxBytes
     * @return string
     */
    public static function compileLlmsTxt(
        array $shopInfo,
        array $categories,
        array $products,
        $isFull = false,
        $maxBytes = self::LLMS_MAX_BYTES
    ) {
        $name = !empty($shopInfo['name']) ? self::cleanPlainText($shopInfo['name'], 200) : 'Интернет-магазин';
        $baseUrl = !empty($shopInfo['url']) ? rtrim((string) $shopInfo['url'], '/') . '/' : 'https://localhost/';
        $currency = !empty($shopInfo['currency']) ? strtoupper((string) $shopInfo['currency']) : 'RUB';
        if ($currency === 'RUR') {
            $currency = 'RUB';
        }
        $desc = !empty($shopInfo['description'])
            ? self::cleanPlainText($shopInfo['description'], 500)
            : ('Официальная витрина магазина «' . $name . '» на платформе Shop-Script.');

        $header = array(
            '# ' . $name,
            '',
            '> ' . $desc,
            '',
            '- Витрина: ' . $baseUrl,
            '- Полный каталог для ИИ-агентов: ' . $baseUrl . 'llms-full.txt',
            '- Валюта цен: ' . $currency,
            '- Активных категорий: ' . count($categories),
            '- Доступных товаров в выборке: ' . count($products),
            '',
        );

        $footerLines = $isFull
            ? array('', '---', 'Сформировано модулем MRM-Витрина для Shop-Script (стандарт MRM v2.0).', '')
            : array('', '## Полная спецификация', '', '- [Полный каталог товаров и характеристик](' . $baseUrl . 'llms-full.txt)', '');

        $footer = implode("\n", $footerLines);
        $footerBytes = strlen($footer);
        $budget = $isFull ? PHP_INT_MAX : max(2048, (int) $maxBytes - $footerBytes - 64);

        $out = implode("\n", $header);

        if (!empty($categories)) {
            $catHeader = "## Категории каталога\n\n";
            if ($isFull || (strlen($out) + strlen($catHeader) < $budget)) {
                $out .= $catHeader;
                foreach ($categories as $cat) {
                    $cName = self::cleanPlainText(isset($cat['name']) ? $cat['name'] : '', 140);
                    if ($cName === '') {
                        continue;
                    }
                    $cUrl = !empty($cat['url']) ? self::stripTrackingParams($cat['url']) : $baseUrl;
                    $depth = isset($cat['depth']) ? max(0, min(4, (int) $cat['depth'])) : 0;
                    $indent = str_repeat('  ', $depth);
                    $countInfo = isset($cat['count']) && (int) $cat['count'] > 0 ? ' (' . (int) $cat['count'] . ')' : '';
                    $line = $indent . '- [' . $cName . '](' . $cUrl . ')' . $countInfo . "\n";
                    if (!$isFull && (strlen($out) + strlen($line) >= (int) ($budget * 0.35))) {
                        break;
                    }
                    $out .= $line;
                }
                $out .= "\n";
            }
        }

        if (!empty($products)) {
            $prodHeader = $isFull ? "## Полный каталог товаров\n\n" : "## Ключевые товары в наличии\n\n";
            if ($isFull || (strlen($out) + strlen($prodHeader) < $budget)) {
                $out .= $prodHeader;
                foreach ($products as $prod) {
                    $pName = self::cleanPlainText(isset($prod['name']) ? $prod['name'] : '', 180);
                    if ($pName === '') {
                        continue;
                    }
                    $pUrl = !empty($prod['url']) ? self::stripTrackingParams($prod['url']) : $baseUrl;
                    $pCurr = !empty($prod['currency']) ? strtoupper((string) $prod['currency']) : $currency;
                    if ($pCurr === 'RUR') {
                        $pCurr = 'RUB';
                    }
                    $price = isset($prod['price']) ? (float) $prod['price'] : 0.0;
                    $priceFormatted = ($price == (int) $price)
                        ? number_format($price, 0, '.', '')
                        : number_format($price, 2, '.', '');

                    $meta = array($priceFormatted . ' ' . $pCurr);
                    if (!empty($prod['compare_price']) && (float) $prod['compare_price'] > $price) {
                        $old = (float) $prod['compare_price'];
                        $oldFmt = ($old == (int) $old) ? number_format($old, 0, '.', '') : number_format($old, 2, '.', '');
                        $meta[] = 'старая цена ' . $oldFmt . ' ' . $pCurr;
                    }
                    if (!empty($prod['category_name'])) {
                        $meta[] = self::cleanPlainText($prod['category_name'], 80);
                    }
                    if (!empty($prod['sku'])) {
                        $meta[] = 'арт. ' . self::cleanPlainText($prod['sku'], 48);
                    }

                    $summaryMax = $isFull ? 700 : 140;
                    $rawSummary = !empty($prod['summary'])
                        ? $prod['summary']
                        : (isset($prod['description']) ? $prod['description'] : '');
                    $summary = self::cleanPlainText($rawSummary, $summaryMax);

                    $line = '- [' . $pName . '](' . $pUrl . ') — ' . implode(' | ', $meta);
                    if ($summary !== '') {
                        $line .= ': ' . $summary;
                    }
                    $line .= "\n";

                    if ($isFull && !empty($prod['features']) && is_array($prod['features'])) {
                        $featParts = array();
                        foreach ($prod['features'] as $fKey => $fVal) {
                            $fk = self::cleanPlainText((string) $fKey, 60);
                            $fv = self::cleanPlainText(is_scalar($fVal) ? (string) $fVal : '', 80);
                            if ($fk !== '' && $fv !== '') {
                                $featParts[] = $fk . ': ' . $fv;
                            }
                        }
                        if (!empty($featParts)) {
                            $line .= '  Характеристики: ' . implode('; ', $featParts) . "\n";
                        }
                    }

                    if (!$isFull && (strlen($out) + strlen($line) >= $budget)) {
                        break;
                    }
                    $out .= $line;
                }
            }
        }

        $final = rtrim($out, "\n") . "\n" . $footer;
        if (!$isFull && strlen($final) >= (int) $maxBytes) {
            $final = self::utf8SafeTruncate($final, max(1, (int) $maxBytes - 2)) . "\n";
        }
        return $final;
    }

    /**
     * Strip HTML tags, decode entities, collapse whitespace, and truncate safely on UTF-8 boundary.
     *
     * @param mixed $text
     * @param int   $maxChars
     * @return string
     */
    public static function cleanPlainText($text, $maxChars = 300)
    {
        if (!is_scalar($text)) {
            return '';
        }
        $str = (string) $text;
        if ($str === '') {
            return '';
        }
        $str = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $str);
        $str = preg_replace('/<(br|\/p|\/div|\/li|\/tr|\/h[1-6])\b[^>]*>/i', ' ', $str);
        $str = strip_tags($str);
        $str = html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $str = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $str);
        $str = preg_replace('/\s+/u', ' ', $str);
        $str = trim((string) $str);

        if ($maxChars > 0 && function_exists('mb_strlen') && mb_strlen($str, 'UTF-8') > $maxChars) {
            $str = rtrim(mb_substr($str, 0, $maxChars - 1, 'UTF-8')) . '…';
        } elseif ($maxChars > 0 && strlen($str) > $maxChars * 2) {
            $str = self::utf8SafeTruncate($str, $maxChars * 2);
        }
        return $str;
    }

    /**
     * Strip marketing click IDs and UTM parameters from canonical catalog URLs.
     *
     * @param string $url
     * @return string
     */
    public static function stripTrackingParams($url)
    {
        $url = trim((string) $url);
        if ($url === '' || strpos($url, '?') === false) {
            return $url;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['query'])) {
            return $url;
        }
        parse_str($parts['query'], $query);
        if (!is_array($query)) {
            return $url;
        }
        $blocked = array(
            'yclid', 'ysclid', 'vkclid', 'gclid', 'fbclid', 'rb_clickid',
            'ymclid', '_openstat', 'openstat', 'from',
        );
        foreach (array_keys($query) as $k) {
            $kl = strtolower((string) $k);
            if (strpos($kl, 'utm_') === 0 || in_array($kl, $blocked, true)) {
                unset($query[$k]);
            }
        }
        $rebuilt = '';
        if (!empty($parts['scheme'])) {
            $rebuilt .= $parts['scheme'] . '://';
        }
        if (!empty($parts['host'])) {
            $rebuilt .= $parts['host'];
            if (!empty($parts['port'])) {
                $rebuilt .= ':' . (int) $parts['port'];
            }
        }
        $rebuilt .= isset($parts['path']) ? $parts['path'] : '/';
        if (!empty($query)) {
            $rebuilt .= '?' . http_build_query($query);
        }
        return $rebuilt;
    }

    /**
     * Inspect current Smarty/Webasyst view context for a Shop-Script product.
     *
     * @param string $baseUrl
     * @return array|null
     */
    protected function resolveCurrentProduct($baseUrl)
    {
        try {
            $view = wa()->getView();
            if (!$view || !method_exists($view, 'getVars')) {
                return null;
            }
            $raw = $view->getVars('product');
        } catch (Exception $e) {
            return null;
        }

        if (empty($raw)) {
            return null;
        }

        $getField = function ($src, $key, $default = null) {
            if (is_array($src)) {
                return array_key_exists($key, $src) ? $src[$key] : $default;
            }
            if ($src instanceof ArrayAccess && $src->offsetExists($key)) {
                return $src[$key];
            }
            if (is_object($src) && isset($src->{$key})) {
                return $src->{$key};
            }
            return $default;
        };

        $name = (string) $getField($raw, 'name', '');
        if ($name === '') {
            return null;
        }

        $status = $getField($raw, 'status', 1);
        if ((int) $status <= 0) {
            return null;
        }

        $prodUrl = (string) $getField($raw, 'frontend_url', '');
        if ($prodUrl === '') {
            $slug = (string) $getField($raw, 'url', '');
            if ($slug !== '') {
                try {
                    $prodUrl = (string) wa()->getRouteUrl(
                        'shop/frontend/product',
                        array('product_url' => $slug),
                        true
                    );
                } catch (Exception $e) {
                    $prodUrl = rtrim($baseUrl, '/') . '/' . ltrim($slug, '/') . '/';
                }
            } else {
                $prodUrl = $baseUrl;
            }
        } elseif (strpos($prodUrl, 'http') !== 0) {
            $prodUrl = rtrim($baseUrl, '/') . '/' . ltrim($prodUrl, '/');
        }

        $skuCode = '';
        $skus = $getField($raw, 'skus', array());
        $skuId = $getField($raw, 'sku_id', null);
        if (is_array($skus) && !empty($skus)) {
            if ($skuId !== null && isset($skus[$skuId]['sku'])) {
                $skuCode = (string) $skus[$skuId]['sku'];
            } else {
                $firstSku = reset($skus);
                if (is_array($firstSku) && !empty($firstSku['sku'])) {
                    $skuCode = (string) $firstSku['sku'];
                }
            }
        }

        $count = $getField($raw, 'count', null);
        $inStock = ($count === null || (float) $count > 0);

        $desc = (string) $getField($raw, 'summary', '');
        if ($desc === '') {
            $desc = (string) $getField($raw, 'description', '');
        }

        return array(
            'name' => $name,
            'description' => $desc,
            'url' => self::stripTrackingParams($prodUrl),
            'price' => (float) $getField($raw, 'price', 0),
            'currency' => (string) $getField($raw, 'currency', 'RUB'),
            'sku' => $skuCode,
            'in_stock' => $inStock,
        );
    }

    /**
     * Instantiate shopOrderParamsModel (overridable in unit tests).
     *
     * @return shopOrderParamsModel
     */
    protected function createOrderParamsModel()
    {
        return new shopOrderParamsModel();
    }

    protected static function sanitizeClickId($value, $maxLen = 128)
    {
        if (!is_scalar($value)) {
            return '';
        }
        $clean = trim((string) $value);
        if ($clean === '') {
            return '';
        }
        $clean = substr($clean, 0, (int) $maxLen);
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $clean)) {
            return '';
        }
        return $clean;
    }

    protected static function sanitizeUtmValue($value)
    {
        if (is_array($value)) {
            $allowed = array('utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term');
            $pairs = array();
            foreach ($allowed as $k) {
                if (!empty($value[$k]) && is_scalar($value[$k])) {
                    $v = self::cleanUtmToken((string) $value[$k]);
                    if ($v !== '') {
                        $pairs[] = $k . '=' . $v;
                    }
                }
            }
            return substr(implode('&', $pairs), 0, 512);
        }
        if (!is_scalar($value)) {
            return '';
        }
        $raw = trim((string) $value);
        if ($raw === '') {
            return '';
        }
        if (strpos($raw, '=') !== false) {
            parse_str(ltrim($raw, '?'), $parsed);
            if (is_array($parsed) && !empty($parsed)) {
                return self::sanitizeUtmValue($parsed);
            }
        }
        return self::cleanUtmToken($raw, 512);
    }

    protected static function cleanUtmToken($val, $max = 96)
    {
        $val = strip_tags((string) $val);
        $val = preg_replace('/[\x00-\x1F\x7F<> "\'\\\\]+/u', '', $val);
        return substr(trim((string) $val), 0, (int) $max);
    }

    protected static function sanitizeLanding($value)
    {
        if (!is_scalar($value)) {
            return '';
        }
        $val = trim((string) $value);
        if ($val === '') {
            return '';
        }
        $val = strip_tags($val);
        $val = preg_replace('/[\x00-\x1F\x7F<>"\'\s]+/u', '', $val);
        $val = self::stripTrackingParams($val);
        return substr($val, 0, 512);
    }

    protected static function utf8SafeTruncate($str, $maxBytes)
    {
        if (strlen($str) <= $maxBytes) {
            return $str;
        }
        $cut = substr($str, 0, $maxBytes);
        while ($cut !== '' && (ord($cut[strlen($cut) - 1]) & 0xC0) === 0x80) {
            $cut = substr($cut, 0, -1);
        }
        if ($cut !== '' && (ord($cut[strlen($cut) - 1]) & 0x80) === 0x80) {
            $cut = substr($cut, 0, -1);
        }
        return $cut;
    }
}
