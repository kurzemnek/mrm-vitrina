<?php

namespace Kurzemnek\Mrmvitrina;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Event;
use Bitrix\Main\EventResult;
use Bitrix\Main\Page\Asset;

class EventHandlers
{
    const MODULE_ID = "kurzemnek.mrmvitrina";

    public static function isAdminSection()
    {
        if (defined("ADMIN_SECTION") && ADMIN_SECTION === true) {
            return true;
        }
        $uri = isset($_SERVER["REQUEST_URI"]) ? (string)$_SERVER["REQUEST_URI"] : "";
        return strpos($uri, "/bitrix/admin/") === 0;
    }

    public static function isModuleEnabled()
    {
        return Option::get(self::MODULE_ID, "enabled", "Y") === "Y";
    }

    public static function onPageStart()
    {
        if (self::isAdminSection() || !self::isModuleEnabled()) {
            return;
        }

        if (Option::get(self::MODULE_ID, "llms_enabled", "Y") !== "Y") {
            return;
        }

        $method = isset($_SERVER["REQUEST_METHOD"]) ? strtoupper((string)$_SERVER["REQUEST_METHOD"]) : "GET";
        if ($method !== "GET" && $method !== "HEAD") {
            return;
        }

        $reqUri = isset($_SERVER["REQUEST_URI"]) ? (string)$_SERVER["REQUEST_URI"] : "";
        $path = (string)parse_url($reqUri, PHP_URL_PATH);

        $isShort = ($path === "/llms.txt");
        $isFull = ($path === "/llms-full.txt");

        if (!$isShort && !$isFull) {
            return;
        }

        if ($isFull && Option::get(self::MODULE_ID, "llms_full_enabled", "Y") !== "Y") {
            return;
        }

        global $APPLICATION;
        if (is_object($APPLICATION) && method_exists($APPLICATION, "RestartBuffer")) {
            $APPLICATION->RestartBuffer();
        } else {
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
        }

        $body = LlmsGenerator::getCachedOrGenerate($isFull);

        if (!headers_sent()) {
            header("Content-Type: text/plain; charset=utf-8");
            header("X-Content-Type-Options: nosniff");
            header("Cache-Control: public, max-age=3600");
            header("Content-Length: " . strlen($body));
        }

        if ($method !== "HEAD") {
            echo $body;
        }

        if (class_exists("\\Bitrix\\Main\\Application")) {
            $app = \Bitrix\Main\Application::getInstance();
            if (method_exists($app, "terminate")) {
                $app->terminate();
            }
        }
        die();
    }

    public static function onProlog()
    {
        if (self::isAdminSection() || !self::isModuleEnabled()) {
            return;
        }

        if (Option::get(self::MODULE_ID, "attr_enabled", "Y") === "Y" && class_exists("\\Bitrix\\Main\\Page\\Asset")) {
            Asset::getInstance()->addJs("/bitrix/js/kurzemnek.mrmvitrina/attribution.js");
        }
    }

    public static function onEpilog()
    {
        if (self::isAdminSection() || !self::isModuleEnabled()) {
            return;
        }

        if (Option::get(self::MODULE_ID, "jsonld_enabled", "Y") !== "Y" || !class_exists("\\Bitrix\\Main\\Page\\Asset")) {
            return;
        }

        $productData = JsonLdBuilder::detectCurrentCatalogProduct();
        $graph = JsonLdBuilder::buildGraph(array(), $productData);
        $scriptTag = JsonLdBuilder::renderScriptTag($graph);
        if ($scriptTag !== "") {
            Asset::getInstance()->addString($scriptTag, true);
        }
    }

    public static function onAfterIBlockElementChange(&$arFields)
    {
        if (!is_array($arFields)) {
            return;
        }
        if (isset($arFields["RESULT"]) && $arFields["RESULT"] === false) {
            return;
        }

        $changedIblockId = isset($arFields["IBLOCK_ID"]) ? (int)$arFields["IBLOCK_ID"] : 0;
        $configuredIds = LlmsGenerator::getConfiguredIblockIds();
        if ($changedIblockId === 0 || empty($configuredIds) || in_array($changedIblockId, $configuredIds, true)) {
            LlmsGenerator::clearCache();
        }
    }

    public static function onAfterIBlockElementDelete($arFields)
    {
        $changedIblockId = is_array($arFields) && isset($arFields["IBLOCK_ID"])
            ? (int)$arFields["IBLOCK_ID"]
            : 0;
        $configuredIds = LlmsGenerator::getConfiguredIblockIds();
        if ($changedIblockId === 0 || empty($configuredIds) || in_array($changedIblockId, $configuredIds, true)) {
            LlmsGenerator::clearCache();
        }
    }

    public static function onSaleOrderBeforeSaved($eventOrOrder)
    {
        if (!self::isModuleEnabled() || Option::get(self::MODULE_ID, "attr_enabled", "Y") !== "Y") {
            return null;
        }

        $order = null;
        if ($eventOrOrder instanceof Event) {
            $order = $eventOrOrder->getParameter("ENTITY");
        } elseif (is_object($eventOrOrder) && method_exists($eventOrOrder, "getParameter")) {
            $order = $eventOrOrder->getParameter("ENTITY");
        } elseif (is_object($eventOrOrder) && method_exists($eventOrOrder, "getPropertyCollection")) {
            $order = $eventOrOrder;
        }

        if (!is_object($order)) {
            return null;
        }

        AttributionManager::populateOrderFromGlobals($order);

        if (class_exists("\\Bitrix\\Main\\EventResult")) {
            return new EventResult(EventResult::SUCCESS);
        }

        return null;
    }
}
