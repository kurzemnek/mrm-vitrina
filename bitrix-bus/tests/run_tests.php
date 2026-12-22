<?php

declare(strict_types=1);

namespace Bitrix\Main\Config {
    class Option
    {
        public static array $store = array();

        public static function get(string $moduleId, string $name, string $default = ""): string
        {
            return self::$store[$moduleId][$name] ?? $default;
        }

        public static function set(string $moduleId, string $name, string $value = ""): void
        {
            self::$store[$moduleId][$name] = $value;
        }

        public static function delete(string $moduleId, array $filter = array()): void
        {
            unset(self::$store[$moduleId]);
        }
    }
}

namespace Bitrix\Main\Localization {
    class Loc
    {
        public static array $messages = array();

        public static function loadMessages(string $filePath): void
        {
            $norm = str_replace("\\", "/", $filePath);
            $marker = "/kurzemnek.mrmvitrina/";
            $pos = strpos($norm, $marker);
            if ($pos === false) {
                return;
            }
            $base = substr($norm, 0, $pos + strlen($marker));
            $rel = substr($norm, $pos + strlen($marker));
            $langFile = $base . "lang/ru/" . $rel;
            if (is_file($langFile)) {
                $MESS = array();
                include $langFile;
                foreach ($MESS as $k => $v) {
                    self::$messages[$k] = (string)$v;
                }
            }
        }

        public static function getMessage(string $code, ?array $replace = null): ?string
        {
            if (!isset(self::$messages[$code])) {
                return null;
            }
            $val = self::$messages[$code];
            if (is_array($replace)) {
                foreach ($replace as $rk => $rv) {
                    $val = str_replace((string)$rk, (string)$rv, $val);
                }
            }
            return $val;
        }
    }
}

namespace Bitrix\Main {
    class Loader
    {
        public static array $classMap = array();
        public static array $installedModules = array(
            "main" => true,
            "iblock" => true,
            "catalog" => true,
            "sale" => true,
        );

        public static function registerAutoLoadClasses(string $moduleId, array $classes): void
        {
            $baseDir = dirname(__DIR__) . "/kurzemnek.mrmvitrina/";
            foreach ($classes as $className => $relPath) {
                $normalized = ltrim($className, "\\");
                self::$classMap[$normalized] = $baseDir . ltrim($relPath, "/");
            }

            spl_autoload_register(static function (string $class): void {
                $normalized = ltrim($class, "\\");
                if (isset(self::$classMap[$normalized]) && is_file(self::$classMap[$normalized])) {
                    require_once self::$classMap[$normalized];
                }
            });
        }

        public static function includeModule(string $moduleName): bool
        {
            if ($moduleName === "kurzemnek.mrmvitrina") {
                require_once dirname(__DIR__) . "/kurzemnek.mrmvitrina/include.php";
                return true;
            }
            return !empty(self::$installedModules[$moduleName]);
        }
    }

    class ModuleManager
    {
        public static array $registered = array("main" => "23.500.100");

        public static function getVersion(string $moduleId): string
        {
            return self::$registered[$moduleId] ?? "23.500.100";
        }

        public static function registerModule(string $moduleId): void
        {
            self::$registered[$moduleId] = "1.0.0";
        }

        public static function unRegisterModule(string $moduleId): void
        {
            unset(self::$registered[$moduleId]);
        }
    }

    class EventManager
    {
        private static ?EventManager $instance = null;
        public array $handlers = array();

        public static function getInstance(): self
        {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        public function registerEventHandler(
            string $fromModuleId,
            string $eventType,
            string $toModuleId,
            string $toClass,
            string $toMethod
        ): void {
            $key = $fromModuleId . ":" . $eventType . ":" . $toModuleId . ":" . $toClass . ":" . $toMethod;
            $this->handlers[$key] = true;
        }

        public function unRegisterEventHandler(
            string $fromModuleId,
            string $eventType,
            string $toModuleId,
            string $toClass,
            string $toMethod
        ): void {
            $key = $fromModuleId . ":" . $eventType . ":" . $toModuleId . ":" . $toClass . ":" . $toMethod;
            unset($this->handlers[$key]);
        }
    }

    class RequestMock
    {
        public array $params = array();

        public function get(string $name)
        {
            return $this->params[$name] ?? null;
        }
    }

    class ContextMock
    {
        private RequestMock $request;

        public function __construct()
        {
            $this->request = new RequestMock();
        }

        public function getRequest(): RequestMock
        {
            return $this->request;
        }
    }

    class TaggedCacheMock
    {
        public array $clearedTags = array();
        public array $registeredTags = array();

        public function startTagCache(string $dir): void {}
        public function registerTag(string $tag): void
        {
            $this->registeredTags[] = $tag;
        }
        public function endTagCache(): void {}
        public function clearByTag(string $tag): void
        {
            $this->clearedTags[] = $tag;
        }
    }

    class Application
    {
        private static ?Application $instance = null;
        private ContextMock $context;
        private TaggedCacheMock $taggedCache;
        public static string $docRoot = "/tmp/mrm_bitrix_docroot";

        public function __construct()
        {
            $this->context = new ContextMock();
            $this->taggedCache = new TaggedCacheMock();
        }

        public static function getInstance(): self
        {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        public static function getDocumentRoot(): string
        {
            return self::$docRoot;
        }

        public function getContext(): ContextMock
        {
            return $this->context;
        }

        public function getTaggedCache(): TaggedCacheMock
        {
            return $this->taggedCache;
        }
    }

    class Event
    {
        private string $moduleId;
        private string $type;
        private array $parameters;

        public function __construct(string $moduleId, string $type, array $parameters = array())
        {
            $this->moduleId = $moduleId;
            $this->type = $type;
            $this->parameters = $parameters;
        }

        public function getParameter(string $key)
        {
            return $this->parameters[$key] ?? null;
        }
    }

    class EventResult
    {
        const SUCCESS = 1;
        public int $type;

        public function __construct(int $type)
        {
            $this->type = $type;
        }
    }
}

namespace Bitrix\Main\Page {
    class Asset
    {
        private static ?Asset $instance = null;
        public array $js = array();
        public array $strings = array();

        public static function getInstance(): self
        {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        public function addJs(string $path): void
        {
            $this->js[] = $path;
        }

        public function addString(string $str, bool $unique = false): void
        {
            $this->strings[] = $str;
        }

        public function reset(): void
        {
            $this->js = array();
            $this->strings = array();
        }
    }
}

namespace Bitrix\Sale\Internals {
    class AddResultMock
    {
        private int $id;
        private array $errors;

        public function __construct(int $id, array $errors = array())
        {
            $this->id = $id;
            $this->errors = $errors;
        }

        public function isSuccess(): bool
        {
            return empty($this->errors);
        }

        public function getId(): int
        {
            return $this->id;
        }

        public function getErrorMessages(): array
        {
            return $this->errors;
        }
    }

    class ArrayResultMock
    {
        private array $rows;
        private int $idx = 0;

        public function __construct(array $rows)
        {
            $this->rows = array_values($rows);
        }

        public function fetch()
        {
            if (!isset($this->rows[$this->idx])) {
                return false;
            }
            return $this->rows[$this->idx++];
        }
    }

    class OrderPropsGroupTable
    {
        public static array $rows = array();
        private static int $nextId = 10;

        public static function getList(array $params = array()): ArrayResultMock
        {
            $filter = $params["filter"] ?? array();
            $matched = array();
            foreach (self::$rows as $r) {
                if (isset($filter["=PERSON_TYPE_ID"]) && (int)$r["PERSON_TYPE_ID"] !== (int)$filter["=PERSON_TYPE_ID"]) {
                    continue;
                }
                if (isset($filter["=NAME"]) && (string)$r["NAME"] !== (string)$filter["=NAME"]) {
                    continue;
                }
                $matched[] = $r;
            }
            return new ArrayResultMock($matched);
        }

        public static function add(array $fields): AddResultMock
        {
            $id = self::$nextId++;
            $fields["ID"] = $id;
            self::$rows[$id] = $fields;
            return new AddResultMock($id);
        }
    }

    class OrderPropsTable
    {
        public static array $rows = array();
        private static int $nextId = 100;

        public static function getList(array $params = array()): ArrayResultMock
        {
            $filter = $params["filter"] ?? array();
            $matched = array();
            foreach (self::$rows as $r) {
                if (isset($filter["=PERSON_TYPE_ID"]) && (int)$r["PERSON_TYPE_ID"] !== (int)$filter["=PERSON_TYPE_ID"]) {
                    continue;
                }
                if (isset($filter["=CODE"]) && (string)$r["CODE"] !== (string)$filter["=CODE"]) {
                    continue;
                }
                $matched[] = $r;
            }
            return new ArrayResultMock($matched);
        }

        public static function add(array $fields): AddResultMock
        {
            $id = self::$nextId++;
            $fields["ID"] = $id;
            self::$rows[$id] = $fields;
            return new AddResultMock($id);
        }
    }
}

namespace Bitrix\Sale {
    class PropertyValueMock
    {
        private string $code;
        private ?string $value;

        public function __construct(string $code, ?string $value = null)
        {
            $this->code = $code;
            $this->value = $value;
        }

        public function getField(string $name): ?string
        {
            return $name === "CODE" ? $this->code : null;
        }

        public function getProperty(): array
        {
            return array("CODE" => $this->code);
        }

        public function getValue(): ?string
        {
            return $this->value;
        }

        public function setValue(string $value): void
        {
            $this->value = $value;
        }
    }

    class PropertyValueCollection implements \IteratorAggregate
    {
        /** @var array<string, PropertyValueMock> */
        private array $items = array();

        public function __construct(array $codesWithDefaults)
        {
            foreach ($codesWithDefaults as $code => $val) {
                $this->items[$code] = new PropertyValueMock((string)$code, $val);
            }
        }

        public function getIterator(): \Traversable
        {
            return new \ArrayIterator(array_values($this->items));
        }

        public function getByCode(string $code): ?PropertyValueMock
        {
            return $this->items[$code] ?? null;
        }
    }

    class Order
    {
        private PropertyValueCollection $propertyCollection;

        public function __construct(PropertyValueCollection $collection)
        {
            $this->propertyCollection = $collection;
        }

        public function getPropertyCollection(): PropertyValueCollection
        {
            return $this->propertyCollection;
        }
    }
}

namespace {
    class CModule {}

    class BitrixApplicationGlobalMock
    {
        public array $includedAdminFiles = array();
        public ?string $thrownException = null;

        public function IncludeAdminFile(string $title, string $path): void
        {
            $this->includedAdminFiles[] = array("title" => $title, "path" => $path);
        }

        public function ThrowException(string $msg): void
        {
            $this->thrownException = $msg;
        }
    }

    function CheckVersion(string $current, string $required): bool
    {
        return version_compare($current, $required, ">=");
    }

    function CopyDirFiles(string $from, string $to, bool $rewrite = true, bool $recursive = true): bool
    {
        if (!is_dir($from)) {
            return false;
        }
        if (!is_dir($to)) {
            mkdir($to, 0755, true);
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $item) {
            $dest = $to . "/" . $it->getSubPathName();
            if ($item->isDir()) {
                if (!is_dir($dest)) {
                    mkdir($dest, 0755, true);
                }
            } else {
                copy($item->getPathname(), $dest);
            }
        }
        return true;
    }

    function DeleteDirFilesEx(string $relPath): bool
    {
        $target = \Bitrix\Main\Application::getDocumentRoot() . "/" . ltrim($relPath, "/");
        if (!is_dir($target)) {
            return true;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($target);
        return true;
    }

    // ---- Test Harness ----
    $passed = 0;
    $failed = 0;

    function assertTrue(bool $condition, string $label): void
    {
        global $passed, $failed;
        if ($condition) {
            $passed++;
            echo "[PASS] {$label}\n";
        } else {
            $failed++;
            echo "[FAIL] {$label}\n";
        }
    }

    $rootDir = dirname(__DIR__);
    $moduleDir = $rootDir . "/kurzemnek.mrmvitrina";

    echo "=== MRM-Vitrina (kurzemnek.mrmvitrina v1.0.0) Marketplace Test Suite ===\n\n";

    // 1. install/version.php strict double-quote & version checks
    $versionFile = $moduleDir . "/install/version.php";
    $versionRaw = (string)file_get_contents($versionFile);
    assertTrue(strpos($versionRaw, "'") === false, "1. install/version.php contains ZERO single quotes (double-quote rule)");
    assertTrue(
        (bool)preg_match('/\$arModuleVersion\s*=\s*array\(\s*"VERSION"\s*=>\s*"([0-9]+\.[0-9]+\.[0-9]+)"\s*,\s*"VERSION_DATE"\s*=>\s*"([0-9]{4}-[0-9]{2}-[0-9]{2}\s+[0-9]{2}:[0-9]{2}:[0-9]{2})"\s*\);/', $versionRaw, $vMatch),
        "2. install/version.php strictly matches Bitrix Marketplace double-quote regex"
    );
    $arModuleVersion = array();
    include $versionFile;
    assertTrue(
        isset($arModuleVersion["VERSION"]) && version_compare($arModuleVersion["VERSION"], "0.0.0", ">") && $arModuleVersion["VERSION"] === "1.0.0",
        "3. install/version.php defines non-zero VERSION === 1.0.0"
    );

    // 2. Pure ASCII outside lang/ru + JS budget (< 3 KiB) & zero external requests
    $nonLangAsciiOk = true;
    $nonLangOffender = "";
    $rii = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($moduleDir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($rii as $f) {
        if (!$f->isFile()) {
            continue;
        }
        $p = str_replace("\\", "/", $f->getPathname());
        if (strpos($p, "/lang/") !== false) {
            continue;
        }
        $contents = (string)file_get_contents($p);
        if (preg_match("/[\x80-\xFF]/", $contents)) {
            $nonLangAsciiOk = false;
            $nonLangOffender = $p;
            break;
        }
    }
    assertTrue($nonLangAsciiOk, "4. All non-lang PHP/JS files are 100% pure ASCII for CP1251/UTF-8 compatibility" . ($nonLangOffender ? " ({$nonLangOffender})" : ""));

    $jsFile = $moduleDir . "/install/js/kurzemnek.mrmvitrina/attribution.js";
    $jsRaw = (string)file_get_contents($jsFile);
    assertTrue(strlen($jsRaw) > 200 && strlen($jsRaw) < 3072, "5. attribution.js size (" . strlen($jsRaw) . " bytes) is strictly < 3 KiB (3072 bytes)");
    assertTrue(
        !preg_match("/(fetch\\s*\\(|XMLHttpRequest|sendBeacon|https?:\\/\\/)/i", $jsRaw),
        "6. attribution.js makes ZERO external HTTP calls"
    );

    // 3. Zero external promotional links in options.php and lang/ru/options.php
    $optionsPhp = (string)file_get_contents($moduleDir . "/options.php");
    $optionsLang = (string)file_get_contents($moduleDir . "/lang/ru/options.php");
    assertTrue(
        !preg_match("#https?://#i", $optionsPhp) && !preg_match("#https?://#i", $optionsLang),
        "7. options.php and lang/ru/options.php contain ZERO external promo URLs"
    );
    assertTrue(
        strpos($optionsPhp, "check_bitrix_sessid()") !== false
        && strpos($optionsPhp, "GetGroupRight") !== false
        && strpos($optionsPhp, "CAdminTabControl") !== false
        && strpos($optionsPhp, "htmlspecialcharsbx") !== false,
        "8. options.php enforces GetGroupRight, check_bitrix_sessid(), CAdminTabControl, and htmlspecialcharsbx()"
    );

    // 4. Module installer lifecycle (kurzemnek_mrmvitrina extends CModule)
    \Bitrix\Main\Application::$docRoot = sys_get_temp_dir() . "/mrm_test_docroot_" . getmypid();
    @mkdir(\Bitrix\Main\Application::$docRoot, 0755, true);
    $GLOBALS["APPLICATION"] = new BitrixApplicationGlobalMock();

    require_once $moduleDir . "/install/index.php";
    $installer = new kurzemnek_mrmvitrina();
    assertTrue($installer->MODULE_ID === "kurzemnek.mrmvitrina", "9. Installer MODULE_ID === kurzemnek.mrmvitrina");
    assertTrue($installer->PARTNER_URI === "https://kurzemnek.ru", "10. Installer PARTNER_URI === https://kurzemnek.ru");
    assertTrue($installer->PARTNER_NAME === "ИП Курземнек В.В.", "11. Installer PARTNER_NAME loaded from lang/ru === ИП Курземнек В.В.");

    $installer->DoInstall();
    assertTrue(
        isset(\Bitrix\Main\ModuleManager::$registered["kurzemnek.mrmvitrina"]),
        "12. DoInstall registers module via ModuleManager::registerModule"
    );
    assertTrue(
        is_file(\Bitrix\Main\Application::$docRoot . "/bitrix/js/kurzemnek.mrmvitrina/attribution.js"),
        "13. DoInstall copies attribution.js into /bitrix/js/kurzemnek.mrmvitrina/"
    );
    $evHandlers = \Bitrix\Main\EventManager::getInstance()->handlers;
    assertTrue(
        isset($evHandlers["sale:OnSaleOrderBeforeSaved:kurzemnek.mrmvitrina:\\Kurzemnek\\Mrmvitrina\\EventHandlers:onSaleOrderBeforeSaved"])
        && isset($evHandlers["main:OnPageStart:kurzemnek.mrmvitrina:\\Kurzemnek\\Mrmvitrina\\EventHandlers:onPageStart"]),
        "14. DoInstall registers OnPageStart and OnSaleOrderBeforeSaved event handlers"
    );

    \Bitrix\Main\Config\Option::set("kurzemnek.mrmvitrina", "org_name", "Тестовый Магазин");
    \Bitrix\Main\Application::getInstance()->getContext()->getRequest()->params = array("step" => 2, "savedata" => "Y");
    $installer->DoUninstall();
    assertTrue(
        \Bitrix\Main\Config\Option::get("kurzemnek.mrmvitrina", "org_name", "") === "Тестовый Магазин",
        "15. DoUninstall with savedata=Y preserves module settings cleanly"
    );
    $installer->InstallDB();
    $installer->InstallEvents();

    // 5. Autoloader via Loader::includeModule
    \Bitrix\Main\Loader::includeModule("kurzemnek.mrmvitrina");
    assertTrue(
        class_exists("\\Kurzemnek\\Mrmvitrina\\LlmsGenerator")
        && class_exists("\\Kurzemnek\\Mrmvitrina\\JsonLdBuilder")
        && class_exists("\\Kurzemnek\\Mrmvitrina\\AttributionManager")
        && class_exists("\\Kurzemnek\\Mrmvitrina\\EventHandlers"),
        "16. include.php registers all 4 D7 library classes via Loader::registerAutoLoadClasses"
    );

    // 6. LlmsGenerator < 31500 UTF-8 bytes enforcement, PII scrubbing & /llms-full.txt formatting
    $hugeCatalog = array(
        "sections" => array(
            array("id" => 1, "name" => "Промышленное оборудование", "description" => "Станки и комплектующие", "url" => "/catalog/industrial/"),
            array("id" => 2, "name" => "Автоматика и датчики", "description" => "Контроллеры ПЛК и реле", "url" => "/catalog/automation/"),
        ),
        "items" => array(),
    );
    for ($i = 1; $i <= 650; $i++) {
        $hugeCatalog["items"][] = array(
            "id" => $i,
            "name" => "Частотный преобразователь векторный промышленный серия ПЧВ-{$i} (380В, 15 кВт)",
            "description" => "<p>Надежный привод для насосов и вентиляции. Менеджер ivan.petrov@secret-mail.ru карта 4276 1234 5678 9012</p>",
            "url" => "/catalog/industrial/pchv-{$i}/",
            "section" => "Промышленное оборудование",
            "sku" => "SKU-PCHV-{$i}",
            "price" => 45900 + ($i * 10),
            "currency" => "RUR",
            "available" => ($i % 5 !== 0) ? "Y" : "N",
        );
    }

    $meta = array(
        "base_url" => "https://shop.example.ru",
        "org_name" => "ТехноВитрина РФ",
        "org_description" => "Поставка промышленной автоматики по всей России.",
        "org_phone" => "+7 (495) 123-45-67",
        "org_email" => "info@shop.example.ru",
        "full_enabled" => true,
        "generated_at" => "2026-12-22T18:00:00Z",
    );

    $llmsShort = \Kurzemnek\Mrmvitrina\LlmsGenerator::buildLlmsTxt($hugeCatalog, $meta);
    $shortBytes = strlen($llmsShort);
    assertTrue(
        $shortBytes > 1000 && $shortBytes < 31500,
        "17. /llms.txt byte length ({$shortBytes} UTF-8 bytes) strictly enforces < 31500 (< 32 KiB) budget on 650-SKU catalog"
    );
    assertTrue(
        (bool)preg_match("//u", $llmsShort) && substr($llmsShort, -1) === "\n",
        "18. /llms.txt preserves valid UTF-8 multibyte boundaries and clean line endings"
    );
    assertTrue(
        strpos($llmsShort, "ivan.petrov@secret-mail.ru") === false
        && strpos($llmsShort, "4276 1234 5678 9012") === false
        && strpos($llmsShort, "<p>") === false,
        "19. /llms.txt scrubs HTML tags, accidental personal emails, and card numbers from product descriptions"
    );
    assertTrue(
        strpos($llmsShort, "Protocol: MRM v2.0") !== false
        && strpos($llmsShort, "https://shop.example.ru/llms-full.txt") !== false,
        "20. /llms.txt includes MRM v2.0 header and canonical pointer to /llms-full.txt"
    );

    $llmsFull = \Kurzemnek\Mrmvitrina\LlmsGenerator::buildLlmsFullTxt($hugeCatalog, $meta);
    assertTrue(
        strpos($llmsFull, "## Products (650)") !== false
        && strpos($llmsFull, "SKU: SKU-PCHV-650") !== false
        && strpos($llmsFull, "RUB") !== false,
        "21. /llms-full.txt renders all 650 products with normalized RUB currency and SKU metadata"
    );

    // 7. Schema.org JSON-LD (@graph) validity & XSS prevention
    $xssProduct = array(
        "id" => 77,
        "name" => "Сварочный аппарат </script><script>alert('XSS')</script> ПРОФИ-200",
        "description" => "Инвертор <b>IGBT</b> & аксессуары",
        "url" => "/catalog/welding/profi-200/",
        "sku" => "WELD-200",
        "image" => "/upload/iblock/weld200.jpg",
        "brand" => "ТехноСвар",
        "section_name" => "Сварочное оборудование",
        "section_url" => "/catalog/welding/",
        "price" => 18990.5,
        "currency" => "RUR",
        "available" => "Y",
    );

    $graphPayload = \Kurzemnek\Mrmvitrina\JsonLdBuilder::buildGraph($meta, $xssProduct);
    $scriptHtml = \Kurzemnek\Mrmvitrina\JsonLdBuilder::renderScriptTag($graphPayload);

    assertTrue(
        substr_count(strtolower($scriptHtml), "</script>") === 1
        && strpos($scriptHtml, "<script>alert") === false,
        "22. JsonLdBuilder hex-escapes HTML tags to prevent </script> XSS breakout"
    );

    $innerJson = preg_replace('#^<script type="application/ld\+json">|</script>$#', "", $scriptHtml);
    $decodedGraph = json_decode((string)$innerJson, true);
    assertTrue(
        is_array($decodedGraph)
        && ($decodedGraph["@context"] ?? "") === "https://schema.org"
        && isset($decodedGraph["@graph"])
        && count($decodedGraph["@graph"]) === 4,
        "23. JsonLdBuilder produces valid JSON-LD @graph with Organization, WebSite, BreadcrumbList, and Product"
    );

    $typesFound = array_column($decodedGraph["@graph"], "@type");
    $productNode = $decodedGraph["@graph"][3];
    assertTrue(
        $typesFound === array("Organization", "WebSite", "BreadcrumbList", "Product")
        && ($productNode["offers"]["@type"] ?? "") === "Offer"
        && ($productNode["offers"]["price"] ?? "") === "18990.50"
        && ($productNode["offers"]["priceCurrency"] ?? "") === "RUB"
        && ($productNode["offers"]["availability"] ?? "") === "https://schema.org/InStock",
        "24. JSON-LD Product + Offer node contains valid Schema.org price, RUB currency, and InStock availability"
    );

    // Asset injection via EventHandlers::onProlog and onEpilog
    $_SERVER["REQUEST_URI"] = "/catalog/welding/profi-200/";
    \Bitrix\Main\Page\Asset::getInstance()->reset();
    \Kurzemnek\Mrmvitrina\JsonLdBuilder::setPageProduct($xssProduct);
    \Kurzemnek\Mrmvitrina\EventHandlers::onProlog();
    \Kurzemnek\Mrmvitrina\EventHandlers::onEpilog();
    \Kurzemnek\Mrmvitrina\JsonLdBuilder::clearPageProduct();
    assertTrue(
        in_array("/bitrix/js/kurzemnek.mrmvitrina/attribution.js", \Bitrix\Main\Page\Asset::getInstance()->js, true)
        && count(\Bitrix\Main\Page\Asset::getInstance()->strings) === 1,
        "25. EventHandlers::onProlog & onEpilog register attribution.js and JSON-LD via Bitrix\\Main\\Page\\Asset"
    );

    // 8. AttributionManager cookie sanitization + OnSaleOrderBeforeSaved + 1-click property creation
    $maliciousCookiePayload = rawurlencode((string)json_encode(array(
        "v" => 1,
        "first" => array(
            "yclid" => "17263548192837465<script>",
            "utm_source" => "yandex",
            "utm_medium" => "cpc",
            "utm_campaign" => "poisk_brand\"onclick=alert(1)",
            "utm_term" => "купить станок client@private.ru",
        ),
        "last" => array(
            "yclid" => "99887766554433221",
            "vkclid" => "vk_abc_123",
            "utm_source" => "yandex_retarg",
            "utm_medium" => "cpc",
            "utm_campaign" => "retargeting_q4",
        ),
        "ym_uid" => "1700001234567890123;DROP TABLE",
        "landing" => "/catalog/industrial/?yclid=17263548192837465&email=secret@user.ru&phone=+79991112233&token=abc&utm_source=yandex",
    )));

    $_COOKIE["b24_mrm_attr_v1"] = $maliciousCookiePayload;
    $_GET = array();
    $_SERVER["REQUEST_URI"] = "/personal/order/make/";

    $propCollection = new \Bitrix\Sale\PropertyValueCollection(array(
        "MRM_YCLID" => "",
        "MRM_YM_UID" => "",
        "MRM_FIRST_UTM" => "",
        "MRM_LAST_UTM" => "",
        "MRM_LANDING" => "",
        "FIO" => "Иванов Иван",
    ));
    $order = new \Bitrix\Sale\Order($propCollection);
    $saleEvent = new \Bitrix\Main\Event("sale", "OnSaleOrderBeforeSaved", array("ENTITY" => $order));
    $eventResult = \Kurzemnek\Mrmvitrina\EventHandlers::onSaleOrderBeforeSaved($saleEvent);

    assertTrue(
        $eventResult instanceof \Bitrix\Main\EventResult && $eventResult->type === \Bitrix\Main\EventResult::SUCCESS,
        "26. EventHandlers::onSaleOrderBeforeSaved returns EventResult::SUCCESS"
    );
    assertTrue(
        $propCollection->getByCode("MRM_YCLID")->getValue() === "99887766554433221"
        && $propCollection->getByCode("MRM_YM_UID")->getValue() === "1700001234567890123DROPTABLE",
        "27. MRM_YCLID and MRM_YM_UID are populated and sanitized of injection characters"
    );

    $firstUtmVal = (string)$propCollection->getByCode("MRM_FIRST_UTM")->getValue();
    $lastUtmVal = (string)$propCollection->getByCode("MRM_LAST_UTM")->getValue();
    $landingVal = (string)$propCollection->getByCode("MRM_LANDING")->getValue();
    assertTrue(
        strpos($firstUtmVal, "utm_source=yandex") !== false
        && strpos($firstUtmVal, "yclid=17263548192837465script") !== false
        && strpos($firstUtmVal, "client@private.ru") === false
        && strpos($firstUtmVal, "\"") === false
        && strpos($lastUtmVal, "utm_source=yandex_retarg") !== false
        && strpos($lastUtmVal, "yclid=99887766554433221") !== false,
        "28. MRM_FIRST_UTM and MRM_LAST_UTM capture distinct first/last touches with zero XSS or PII leaks"
    );
    assertTrue(
        strpos($landingVal, "/catalog/industrial/?") === 0
        && strpos($landingVal, "email=") === false
        && strpos($landingVal, "phone=") === false
        && strpos($landingVal, "token=") === false
        && strpos($landingVal, "secret@user.ru") === false,
        "29. MRM_LANDING preserves path and non-PII params while stripping email, phone, and token query params"
    );

    // Non-overwrite protection check
    $_COOKIE["b24_mrm_attr_v1"] = rawurlencode((string)json_encode(array(
        "last" => array("yclid" => "000000000"),
    )));
    \Kurzemnek\Mrmvitrina\EventHandlers::onSaleOrderBeforeSaved($saleEvent);
    assertTrue(
        $propCollection->getByCode("MRM_YCLID")->getValue() === "99887766554433221",
        "30. OnSaleOrderBeforeSaved does not overwrite already-populated order properties when attr_overwrite_props=N"
    );

    // 1-click Order Properties auto-creation idempotency
    $report1 = \Kurzemnek\Mrmvitrina\AttributionManager::ensureOrderProperties(array(1, 2));
    $report2 = \Kurzemnek\Mrmvitrina\AttributionManager::ensureOrderProperties(array(1, 2));
    assertTrue(
        $report1["created"] === 10 && $report1["existing"] === 0 && empty($report1["errors"])
        && $report2["created"] === 0 && $report2["existing"] === 10,
        "31. ensureOrderProperties idempotently creates 5 UTIL=Y properties per Person Type for CommerceML 1C/B24 export"
    );

    // 9. Marketplace Archive Audit (UTF-8 .last_version.tar.gz & CP1251 .last_version.tar.gz)
    $utf8Archive = $rootDir . "/dist/.last_version.tar.gz";
    $cp1251Archive = $rootDir . "/dist/kurzemnek.mrmvitrina-1.0.0-cp1251.last_version.tar.gz";
    assertTrue(is_file($utf8Archive) && filesize($utf8Archive) > 1024, "32. UTF-8 dist/.last_version.tar.gz exists and is non-empty");
    assertTrue(is_file($cp1251Archive) && filesize($cp1251Archive) > 1024, "33. CP1251 dist/kurzemnek.mrmvitrina-1.0.0-cp1251.last_version.tar.gz exists and is non-empty");

    if (is_file($utf8Archive) && is_file($cp1251Archive)) {
        $pharUtf8 = new PharData($utf8Archive);
        $utf8Entries = array();
        foreach (new RecursiveIteratorIterator($pharUtf8) as $entry) {
            $pos = strpos($entry->getPathname(), ".last_version/");
            if ($pos !== false) {
                $utf8Entries[substr($entry->getPathname(), $pos)] = true;
            }
        }
        assertTrue(
            isset($utf8Entries[".last_version/kurzemnek.mrmvitrina/install/index.php"])
            && isset($utf8Entries[".last_version/kurzemnek.mrmvitrina/install/version.php"])
            && isset($utf8Entries[".last_version/kurzemnek.mrmvitrina/options.php"])
            && isset($utf8Entries[".last_version/kurzemnek.mrmvitrina/include.php"]),
            "34. UTF-8 .last_version.tar.gz contains .last_version/kurzemnek.mrmvitrina/install/index.php & version.php"
        );

        $pharCp = new PharData($cp1251Archive);
        $cpEntries = array();
        $cpLangSample = "";
        foreach (new RecursiveIteratorIterator($pharCp) as $entry) {
            $pos = strpos($entry->getPathname(), ".last_version/");
            if ($pos !== false) {
                $relEntry = substr($entry->getPathname(), $pos);
                $cpEntries[$relEntry] = true;
                if ($relEntry === ".last_version/kurzemnek.mrmvitrina/lang/ru/install/index.php") {
                    $cpLangSample = (string)file_get_contents($entry->getPathname());
                }
            }
        }
        $roundtripUtf8 = function_exists("iconv") ? (string)@iconv("WINDOWS-1251", "UTF-8", $cpLangSample) : "";
        assertTrue(
            isset($cpEntries[".last_version/kurzemnek.mrmvitrina/install/index.php"])
            && isset($cpEntries[".last_version/kurzemnek.mrmvitrina/install/version.php"])
            && !preg_match("//u", $cpLangSample)
            && strpos($roundtripUtf8, "ИП Курземнек В.В.") !== false,
            "35. CP1251 archive has valid .last_version layout and genuine Windows-1251 encoded lang/ru files"
        );
    }

    DeleteDirFilesEx("");
    @rmdir(\Bitrix\Main\Application::$docRoot);

    echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
    exit($failed > 0 ? 1 : 0);
}
