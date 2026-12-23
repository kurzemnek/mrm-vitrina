<?php
/**
 * Webasyst / Shop-Script Plugin Test Suite for mrmvitrina v1.0.0
 * Runs via: docker run --rm -v "$(pwd)":/work php:8.2-cli php /work/tests/run_tests.php
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$pluginRoot = dirname(__DIR__) . '/mrmvitrina';
$assertions = 0;
$failures = 0;

function assertTrue($cond, $message)
{
    global $assertions, $failures;
    $assertions++;
    if (!$cond) {
        $failures++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    } else {
        fwrite(STDOUT, "[PASS] {$message}\n");
    }
}

function assertSame($expected, $actual, $message)
{
    $ok = ($expected === $actual);
    $detail = $ok
        ? $message
        : ($message . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
    assertTrue($ok, $detail);
}

// ---------------------------------------------------------------------------
// 1. PHP Lint (`php -l`) & Security Hygiene Check on every PHP file
// ---------------------------------------------------------------------------
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pluginRoot));
$phpFiles = array();
foreach ($rii as $file) {
    if ($file->isFile() && substr($file->getFilename(), -4) === '.php') {
        $phpFiles[] = $file->getPathname();
    }
}
sort($phpFiles);
assertTrue(count($phpFiles) >= 6, 'Found all plugin PHP files (' . count($phpFiles) . ')');

foreach ($phpFiles as $phpFile) {
    $rel = str_replace($pluginRoot . '/', '', $phpFile);
    $cmd = 'php -l ' . escapeshellarg($phpFile) . ' 2>&1';
    $out = array();
    $code = 0;
    exec($cmd, $out, $code);
    assertSame(0, $code, "php -l syntax check passed: {$rel}");

    $src = (string) file_get_contents($phpFile);
    $hasDebugDump = (bool) preg_match('/\b(var_dump|print_r|debug_print_backtrace)\s*\(/i', $src);
    assertTrue(!$hasDebugDump, "Zero debug dumps in {$rel}");
}

// ---------------------------------------------------------------------------
// 2. Minimal Webasyst / Shop-Script Framework Stubs
// ---------------------------------------------------------------------------
class waHtmlControl
{
    const INPUT = 'input';
    const TEXTAREA = 'textarea';
    const CHECKBOX = 'checkbox';
}

class waException extends Exception {}

class waRequest
{
    const TYPE_STRING = 'string';
    const TYPE_INT = 'int';

    public static $cookies = array();
    public static $server = array(
        'HTTP_HOST' => 'demo-shop.ru',
        'REQUEST_URI' => '/llms.txt',
    );
    public static $https = true;

    public static function cookie($name, $default = '', $type = self::TYPE_STRING)
    {
        return array_key_exists($name, self::$cookies) ? self::$cookies[$name] : $default;
    }

    public static function server($name, $default = '', $type = self::TYPE_STRING)
    {
        return array_key_exists($name, self::$server) ? self::$server[$name] : $default;
    }

    public static function isHttps()
    {
        return self::$https;
    }
}

class waResponse
{
    public $headers = array();
    public function addHeader($name, $value)
    {
        $this->headers[$name] = $value;
    }
    public function sendHeaders() {}
}

class waViewStub
{
    public $vars = array();
    public function getVars($name = null)
    {
        if ($name === null) {
            return $this->vars;
        }
        return isset($this->vars[$name]) ? $this->vars[$name] : null;
    }
}

class shopConfigStub
{
    public function getGeneralSettings($key)
    {
        $map = array(
            'name' => 'ТехноВитрина',
            'phone' => '',
            'email' => 'orders@demo-shop.ru',
        );
        return isset($map[$key]) ? $map[$key] : '';
    }

    public function getCurrency($default = true)
    {
        return 'RUR';
    }
}

class waSystemStub
{
    public static $instance;
    public $view;
    public $response;
    public $config;
    public $plugins = array();

    public function __construct()
    {
        $this->view = new waViewStub();
        $this->response = new waResponse();
        $this->config = new shopConfigStub();
    }

    public function getView()
    {
        return $this->view;
    }

    public function getResponse()
    {
        return $this->response;
    }

    public function getConfig()
    {
        return $this->config;
    }

    public function getRouting()
    {
        return true;
    }

    public function getRouteUrl($path, $params = array(), $absolute = false)
    {
        $base = $absolute ? 'https://demo-shop.ru/' : '/';
        if ($path === 'shop/frontend') {
            return $base;
        }
        if ($path === 'shop/frontend/category' && !empty($params['category_url'])) {
            return $base . 'category/' . trim($params['category_url'], '/') . '/';
        }
        if ($path === 'shop/frontend/product' && !empty($params['product_url'])) {
            return $base . 'product/' . trim($params['product_url'], '/') . '/';
        }
        return $base;
    }

    public function getPlugin($id)
    {
        return isset($this->plugins[$id]) ? $this->plugins[$id] : null;
    }
}

function wa($app = null)
{
    if (!waSystemStub::$instance) {
        waSystemStub::$instance = new waSystemStub();
    }
    return waSystemStub::$instance;
}

class shopPlugin
{
    protected $id = 'mrmvitrina';
    protected $app_id = 'shop';
    protected $path;
    protected $info = array();
    public $settings = array();

    public function __construct($info = array())
    {
        $this->path = dirname(__DIR__) . '/mrmvitrina';
        $this->info = $info;
    }

    public function getSettings($name = null)
    {
        if ($name === null) {
            return $this->settings;
        }
        return array_key_exists($name, $this->settings) ? $this->settings[$name] : null;
    }

    public function getVersion()
    {
        return isset($this->info['version']) ? $this->info['version'] : '1.0.0';
    }

    public function getPluginStaticUrl($absolute = false)
    {
        return ($absolute ? 'https://demo-shop.ru' : '') . '/wa-apps/shop/plugins/mrmvitrina/';
    }

    public function routing($route = array())
    {
        $file = $this->path . '/lib/config/routing.php';
        return is_file($file) ? include($file) : array();
    }
}

class waController
{
    public function getResponse()
    {
        return wa()->getResponse();
    }
}

class shopOrderParamsModel
{
    public static $storage = array();
    public static $lastDeleteOld = null;

    public function set($orderId, $params, $deleteOld = true)
    {
        self::$lastDeleteOld = $deleteOld;
        if ($deleteOld || !isset(self::$storage[$orderId])) {
            self::$storage[$orderId] = array();
        }
        foreach ($params as $k => $v) {
            self::$storage[$orderId][$k] = (string) $v;
        }
        return true;
    }
}

class shopCategoryModel
{
    public static $rows = array();
    public function getFullTree($fields = '', $publicOnly = true)
    {
        return self::$rows;
    }
}

class shopProductsCollection
{
    public static $items = array();
    protected $hash;

    public function __construct($hash = '')
    {
        $this->hash = $hash;
    }

    public function orderBy($field, $order = 'ASC')
    {
        return $this;
    }

    public function getProducts($fields = '*', $offset = 0, $limit = 50)
    {
        return array_slice(self::$items, $offset, $limit, true);
    }
}

// ---------------------------------------------------------------------------
// 3. Validate config files, PNG icon, and JS asset
// ---------------------------------------------------------------------------
$pluginConfig = include $pluginRoot . '/lib/config/plugin.php';
assertSame('MRM-Витрина (llms.txt, Schema.org и склейка YCLID/UTM)', $pluginConfig['name'], 'plugin.php name matches spec');
assertSame('1.0.0', $pluginConfig['version'], 'plugin.php version is 1.0.0');
assertSame('1343942', $pluginConfig['vendor'], 'plugin.php vendor is official numeric Webasyst ID 1343942');
assertTrue(!empty($pluginConfig['shop_settings']) && !empty($pluginConfig['frontend']), 'plugin.php enables shop_settings and frontend');
assertSame('frontendHead', $pluginConfig['handlers']['frontend_head'], 'handler frontend_head registered');
assertSame('orderActionCreate', $pluginConfig['handlers']['order_action.create'], 'handler order_action.create registered');
assertSame('routing', $pluginConfig['handlers']['routing'], 'handler routing registered');

$settingsConfig = include $pluginRoot . '/lib/config/settings.php';
assertTrue(isset($settingsConfig['enable_llms_txt'], $settingsConfig['enable_jsonld'], $settingsConfig['enable_attribution']), 'settings.php declares core toggles');
$settingsRaw = (string) file_get_contents($pluginRoot . '/lib/config/settings.php');
assertTrue(strpos($settingsRaw, 'http://') === false && strpos($settingsRaw, 'https://') === false, 'Zero external promo links in settings.php');

$routingConfig = include $pluginRoot . '/lib/config/routing.php';
assertSame('frontend/llms', $routingConfig['llms.txt'], 'routing.php maps llms.txt -> frontend/llms');
assertSame('frontend/llmsFull', $routingConfig['llms-full.txt'], 'routing.php maps llms-full.txt -> frontend/llmsFull');

$iconPath = $pluginRoot . '/' . $pluginConfig['img'];
assertTrue(is_file($iconPath), 'Plugin icon img/mrmvitrina.png exists');
$imgInfo = getimagesize($iconPath);
assertTrue(is_array($imgInfo) && $imgInfo[0] === 48 && $imgInfo[1] === 48 && $imgInfo['mime'] === 'image/png', 'Plugin icon is valid 48x48 PNG');

$jsPath = $pluginRoot . '/js/attribution.js';
assertTrue(is_file($jsPath), 'js/attribution.js exists');
$jsSize = filesize($jsPath);
$jsContent = (string) file_get_contents($jsPath);
assertTrue($jsSize > 200 && $jsSize < 3072, "js/attribution.js is strictly < 3 KiB ({$jsSize} bytes)");
assertTrue(!preg_match('/https?:\/\//i', $jsContent) && !preg_match('/\b(fetch|XMLHttpRequest|sendBeacon)\b/', $jsContent), 'js/attribution.js makes zero external network calls');
assertTrue(strpos($jsContent, 'wa_mrm_attr_v1') !== false, 'js/attribution.js writes wa_mrm_attr_v1 cookie');

// ---------------------------------------------------------------------------
// 4. Test Plugin Class: frontendHead JSON-LD, XSS escaping & script tag
// ---------------------------------------------------------------------------
require_once $pluginRoot . '/lib/shopMrmvitrina.plugin.php';
require_once $pluginRoot . '/lib/actions/frontend/shopMrmvitrinaPluginFrontendLlms.controller.php';
require_once $pluginRoot . '/lib/actions/frontend/shopMrmvitrinaPluginFrontendLlmsFull.controller.php';

$plugin = new shopMrmvitrinaPlugin($pluginConfig);
wa()->plugins['mrmvitrina'] = $plugin;

wa()->view->vars['product'] = array(
    'id' => 42,
    'name' => 'Кофемашина MRM Barista </script><script>alert(1)</script>',
    'summary' => '<p>Автоматическая кофемашина <b>19 бар</b> с капучинатором.</p>',
    'url' => 'kofemashina-mrm-barista',
    'price' => 49990,
    'currency' => 'RUR',
    'status' => 1,
    'count' => 7,
    'sku_id' => 101,
    'skus' => array(
        101 => array('sku' => 'MRM-BAR-19'),
    ),
);

$headHtml = $plugin->frontendHead();
assertTrue(strpos($headHtml, '/wa-apps/shop/plugins/mrmvitrina/js/attribution.js?v=1.0.0') !== false, 'frontendHead injects first-party js/attribution.js');
assertTrue(strpos($headHtml, '</script><script>alert') === false, 'frontendHead strictly escapes </script> breakout attempts');

preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $headHtml, $ldMatch);
assertTrue(!empty($ldMatch[1]), 'frontendHead outputs application/ld+json block');
$decodedLd = json_decode($ldMatch[1], true);
assertSame('https://schema.org', $decodedLd['@context'], 'JSON-LD @context is https://schema.org');
$types = array_column($decodedLd['@graph'], '@type');
assertTrue(in_array('Organization', $types, true) && in_array('Product', $types, true) && in_array('Offer', $types, true), 'JSON-LD @graph contains Organization + Product + Offer');
assertSame('RUB', $decodedLd['@graph'][1]['offers']['priceCurrency'], 'JSON-LD normalizes RUR currency to ISO 4217 RUB');
assertSame('49990.00', $decodedLd['@graph'][1]['offers']['price'], 'JSON-LD formats Offer price accurately');
assertSame('https://schema.org/InStock', $decodedLd['@graph'][1]['offers']['availability'], 'JSON-LD sets InStock availability');

// ---------------------------------------------------------------------------
// 5. Test orderActionCreate: Cookie parsing, sanitization & non-destructive save
// ---------------------------------------------------------------------------
shopOrderParamsModel::$storage[777] = array(
    'ip' => '203.0.113.10',
    'shipping_name' => 'СДЭК',
);

waRequest::$cookies['wa_mrm_attr_v1'] = rawurlencode(json_encode(array(
    'v' => 1,
    'f' => array(
        'yclid' => '17492011847291045',
        'ysclid' => 'ys_first_998877',
        'vkclid' => 'vk_first_554433',
        'utm' => 'utm_source=yandex&utm_medium=cpc&utm_campaign=coffee_search',
        'landing' => 'demo-shop.ru/category/kofemashiny/?yclid=17492011847291045&utm_source=yandex',
        'ts' => 1710000000,
    ),
    'l' => array(
        'yclid' => '99999999999999999',
        'utm' => 'utm_source=vk&utm_medium=retargeting&utm_campaign=cart_return',
        'ts' => 1710086400,
    ),
    'ym_uid' => '1710000000987654321',
)));

$plugin->orderActionCreate(array('order_id' => 777));

$savedParams = shopOrderParamsModel::$storage[777];
assertSame(false, shopOrderParamsModel::$lastDeleteOld, 'orderActionCreate calls shopOrderParamsModel::set with $delete_old=false');
assertSame('203.0.113.10', $savedParams['ip'], 'Preserves pre-existing Shop-Script order params');
assertSame('17492011847291045', $savedParams['mrm_yclid'], 'Records first-touch mrm_yclid into order params');
assertSame('ys_first_998877', $savedParams['mrm_ysclid'], 'Records first-touch mrm_ysclid into order params');
assertSame('vk_first_554433', $savedParams['mrm_vkclid'], 'Records first-touch mrm_vkclid into order params');
assertSame('1710000000987654321', $savedParams['mrm_ym_uid'], 'Records Metrika ClientID mrm_ym_uid into order params');
assertSame('utm_source=yandex&utm_medium=cpc&utm_campaign=coffee_search', $savedParams['mrm_first_utm'], 'Records mrm_first_utm');
assertSame('utm_source=vk&utm_medium=retargeting&utm_campaign=cart_return', $savedParams['mrm_last_utm'], 'Records mrm_last_utm');
assertSame('demo-shop.ru/category/kofemashiny/', $savedParams['mrm_landing'], 'Records clean mrm_landing stripped of tracking params');

// Malicious cookie payload rejection test
$malicious = shopMrmvitrinaPlugin::extractOrderAttributionParams(json_encode(array(
    'f' => array(
        'yclid' => '<script>alert(1)</script>',
        'utm' => 'utm_source=yandex"><svg/onload=alert(1)>',
        'landing' => "demo-shop.ru/test\r\nSet-Cookie:evil=1",
    ),
    'ym_uid' => '../../etc/passwd',
)), '1700000000111222333');
assertTrue(!isset($malicious['mrm_yclid']), 'Rejects XSS payload in yclid');
assertSame('1700000000111222333', $malicious['mrm_ym_uid'], 'Rejects path traversal in ym_uid and falls back to valid _ym_uid');
assertTrue(strpos($malicious['mrm_first_utm'], '<') === false && strpos($malicious['mrm_first_utm'], '"') === false, 'Sanitizes HTML/quotes from UTM values');

// ---------------------------------------------------------------------------
// 6. Test Frontend Controllers: /llms.txt (< 32 KiB) and /llms-full.txt
// ---------------------------------------------------------------------------
shopCategoryModel::$rows = array(
    1 => array('id' => 1, 'parent_id' => 0, 'depth' => 0, 'name' => 'Кофемашины', 'full_url' => 'kofemashiny', 'count' => 250, 'status' => 1),
    2 => array('id' => 2, 'parent_id' => 1, 'depth' => 1, 'name' => 'Рожковые станции', 'full_url' => 'kofemashiny/rozhkovye', 'count' => 120, 'status' => 1),
);

// Generate 450 verbose Cyrillic products to test strict < 32 KiB budget on /llms.txt
$syntheticProducts = array();
for ($i = 1; $i <= 450; $i++) {
    $syntheticProducts[$i] = array(
        'id' => $i,
        'name' => "Профессиональная эспрессо-станция MRM Серия Про #{$i}",
        'summary' => "<p>Двухбойлерная система термостабилизации PID, давление 19 бар, корпус из нержавеющей стали AISI 304, официальная гарантия 24 месяца по всей России.</p>",
        'price' => 35000 + ($i * 100),
        'compare_price' => 42000 + ($i * 100),
        'currency' => 'RUR',
        'url' => "espresso-stanciya-mrm-pro-{$i}?yclid=12345&utm_source=test",
        'category_id' => ($i % 2 === 0) ? 2 : 1,
        'count' => 5,
        'status' => 1,
    );
}
shopProductsCollection::$items = $syntheticProducts;
$plugin->settings['llms_max_products'] = '450';

waRequest::$server['REQUEST_URI'] = '/llms.txt';
$llmsCtrl = new shopMrmvitrinaPluginFrontendLlmsController();
ob_start();
$llmsCtrl->execute();
$llmsBody = (string) ob_get_clean();

$llmsBytes = strlen($llmsBody);
assertTrue($llmsBytes > 1000 && $llmsBytes < 31500, "/llms.txt strictly enforces < 31500 byte budget ({$llmsBytes} bytes)");
assertTrue(mb_check_encoding($llmsBody, 'UTF-8'), '/llms.txt preserves valid UTF-8 multi-byte Cyrillic encoding');
assertTrue(strpos($llmsBody, 'yclid=') === false && strpos($llmsBody, 'utm_source=') === false, '/llms.txt strips tracking query params from product links');
assertTrue(strpos($llmsBody, '# ТехноВитрина') === 0, '/llms.txt starts with H1 storefront header');

waRequest::$server['REQUEST_URI'] = '/llms-full.txt';
$fullCtrl = new shopMrmvitrinaPluginFrontendLlmsFullController();
ob_start();
$fullCtrl->execute();
$fullBody = (string) ob_get_clean();

assertTrue(strlen($fullBody) > $llmsBytes, '/llms-full.txt outputs complete catalog (' . strlen($fullBody) . ' bytes)');
assertTrue(strpos($fullBody, 'Профессиональная эспрессо-станция MRM Серия Про #450') !== false, '/llms-full.txt includes all 450 published products');

// Verify routing disable toggle
$plugin->settings['enable_llms_txt'] = 0;
assertSame(array(), $plugin->routing(), 'Disabling enable_llms_txt disables custom llms.txt routes');

fwrite(STDOUT, "\nWebasyst test summary: {$assertions} assertions, {$failures} failures.\n");
exit($failures > 0 ? 1 : 0);
