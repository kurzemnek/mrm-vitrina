<?php

namespace Kurzemnek\Mrmvitrina;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Data\Cache;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

class LlmsGenerator
{
    const MODULE_ID = "kurzemnek.mrmvitrina";
    const MAX_LLMS_TXT_BYTES = 31500;
    const CACHE_DIR = "/kurzemnek.mrmvitrina/llms";
    const CACHE_TAG = "kurzemnek_mrmvitrina_llms";

    public static function ensureUtf8($value)
    {
        $str = (string)$value;
        if ($str === "") {
            return "";
        }

        if (defined("SITE_CHARSET") && strtoupper((string)SITE_CHARSET) !== "UTF-8") {
            if (class_exists("\\Bitrix\\Main\\Text\\Encoding")) {
                $converted = \Bitrix\Main\Text\Encoding::convertEncoding($str, (string)SITE_CHARSET, "UTF-8");
                if (is_string($converted) && $converted !== "") {
                    $str = $converted;
                }
            } elseif (function_exists("iconv")) {
                $converted = @iconv((string)SITE_CHARSET, "UTF-8//IGNORE", $str);
                if (is_string($converted) && $converted !== "") {
                    $str = $converted;
                }
            }
        }

        if (!preg_match("//u", $str) && function_exists("iconv")) {
            $str = (string)@iconv("UTF-8", "UTF-8//IGNORE", $str);
        }

        return $str;
    }

    public static function utf8TruncateBytes($str, $maxBytes)
    {
        $str = self::ensureUtf8($str);
        $maxBytes = (int)$maxBytes;
        if ($maxBytes <= 0) {
            return "";
        }
        if (strlen($str) <= $maxBytes) {
            return $str;
        }

        $cut = substr($str, 0, $maxBytes);
        $len = strlen($cut);
        while ($len > 0) {
            $byte = ord($cut[$len - 1]);
            if (($byte & 0x80) === 0x00) {
                break;
            }
            if (($byte & 0xC0) === 0xC0) {
                $cut = substr($cut, 0, $len - 1);
                break;
            }
            $cut = substr($cut, 0, $len - 1);
            $len--;
        }

        if (!preg_match("//u", $cut) && function_exists("iconv")) {
            $cut = (string)@iconv("UTF-8", "UTF-8//IGNORE", $cut);
        }

        return rtrim($cut);
    }

    public static function scrubText($raw, $maxBytes = 220)
    {
        $str = self::ensureUtf8($raw);
        if ($str === "") {
            return "";
        }

        $str = preg_replace("/<(br|\/p|\/li|\/div|\/tr)\b[^>]*>/i", " ", $str);
        $str = strip_tags((string)$str);
        $str = html_entity_decode($str, ENT_QUOTES | ENT_HTML5, "UTF-8");
        $str = preg_replace("/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/", "", (string)$str);
        $str = preg_replace("/\b(?:\d[ -]*?){13,19}\b/", "", (string)$str);
        $str = str_replace(array("[", "]", "\r", "\n", "\t"), " ", (string)$str);
        $str = preg_replace("/[\x00-\x1F\x7F]+/", " ", (string)$str);
        $str = preg_replace("/\s+/", " ", (string)$str);
        $str = trim((string)$str);

        if (strlen($str) > $maxBytes) {
            $str = self::utf8TruncateBytes($str, $maxBytes - 3) . "...";
        }

        return $str;
    }

    public static function getBaseUrl(array $meta = array())
    {
        if (!empty($meta["base_url"])) {
            return rtrim(self::ensureUtf8($meta["base_url"]), "/");
        }

        $isHttps = (
            (!empty($_SERVER["HTTPS"]) && strtolower((string)$_SERVER["HTTPS"]) !== "off")
            || (!empty($_SERVER["SERVER_PORT"]) && (int)$_SERVER["SERVER_PORT"] === 443)
            || (!empty($_SERVER["HTTP_X_FORWARDED_PROTO"]) && strtolower((string)$_SERVER["HTTP_X_FORWARDED_PROTO"]) === "https")
        );
        $scheme = $isHttps ? "https" : "http";

        $host = "";
        if (!empty($_SERVER["HTTP_HOST"])) {
            $host = (string)$_SERVER["HTTP_HOST"];
        } elseif (defined("SITE_SERVER_NAME") && SITE_SERVER_NAME !== "") {
            $host = (string)SITE_SERVER_NAME;
        } elseif (!empty($_SERVER["SERVER_NAME"])) {
            $host = (string)$_SERVER["SERVER_NAME"];
        } else {
            $host = "localhost";
        }

        $host = preg_replace("/[^a-zA-Z0-9.:-]/", "", $host);
        if ($host === "") {
            $host = "localhost";
        }

        return $scheme . "://" . $host;
    }

    public static function toAbsoluteUrl($url, $baseUrl)
    {
        $u = trim(self::ensureUtf8($url));
        $base = rtrim(self::ensureUtf8($baseUrl), "/");
        if ($u === "") {
            return $base . "/";
        }
        if (preg_match("#^https?://#i", $u)) {
            return $u;
        }
        if ($u[0] !== "/") {
            $u = "/" . $u;
        }
        return $base . $u;
    }

    public static function getDefaultMeta()
    {
        $orgName = trim(self::ensureUtf8(Option::get(self::MODULE_ID, "org_name", "")));
        if ($orgName === "" && defined("SITE_NAME") && SITE_NAME !== "") {
            $orgName = trim(self::ensureUtf8(SITE_NAME));
        }
        if ($orgName === "") {
            $orgName = trim(self::ensureUtf8(Option::get("main", "site_name", "Storefront")));
        }
        if ($orgName === "") {
            $orgName = "Storefront";
        }

        $orgDesc = trim(self::ensureUtf8(Option::get(self::MODULE_ID, "org_description", "")));
        if ($orgDesc === "") {
            $fallbackDesc = self::ensureUtf8(Loc::getMessage("KURZEMNEK_MRMVITRINA_LLMS_DEFAULT_SUMMARY"));
            $orgDesc = $fallbackDesc !== "" ? $fallbackDesc : "Official catalog and product availability feed (MRM v2.0).";
        }

        return array(
            "base_url" => self::getBaseUrl(),
            "org_name" => $orgName,
            "org_description" => $orgDesc,
            "org_phone" => trim(self::ensureUtf8(Option::get(self::MODULE_ID, "org_phone", ""))),
            "org_email" => trim(self::ensureUtf8(Option::get(self::MODULE_ID, "org_email", ""))),
            "org_address" => trim(self::ensureUtf8(Option::get(self::MODULE_ID, "org_address", ""))),
            "full_enabled" => Option::get(self::MODULE_ID, "llms_full_enabled", "Y") === "Y",
            "generated_at" => gmdate("Y-m-d\\TH:i:s\\Z"),
        );
    }

    public static function buildLlmsTxt($catalogData = null, array $meta = array())
    {
        $resolvedMeta = array_merge(self::getDefaultMeta(), $meta);
        if ($catalogData === null) {
            $maxItems = max(1, (int)Option::get(self::MODULE_ID, "llms_max_items", "250"));
            $catalogData = self::collectCatalogData($maxItems);
        }

        $baseUrl = self::getBaseUrl($resolvedMeta);
        $title = self::scrubText($resolvedMeta["org_name"], 160);
        if ($title === "") {
            $title = "Storefront";
        }
        $summary = self::scrubText($resolvedMeta["org_description"], 400);
        if ($summary === "") {
            $summary = "Official storefront index (MRM v2.0).";
        }

        $fullUrl = $baseUrl . "/llms-full.txt";
        $footerLines = array();
        if (!empty($resolvedMeta["full_enabled"])) {
            $footerLines[] = "";
            $footerLines[] = "## Full Catalog";
            $footerLines[] = "- [Complete Catalog (/llms-full.txt)](" . $fullUrl . "): Full product list with prices and stock";
        }
        $footerBlock = implode("\n", $footerLines) . "\n";
        $truncationReserveBytes = 140;
        $hardBudget = self::MAX_LLMS_TXT_BYTES - strlen($footerBlock) - $truncationReserveBytes;

        $lines = array();
        $lines[] = "# " . $title;
        $lines[] = "";
        $lines[] = "> " . $summary;
        $lines[] = "";
        $lines[] = "- Protocol: MRM v2.0";
        $lines[] = "- Canonical: " . $baseUrl . "/";
        if (!empty($resolvedMeta["full_enabled"])) {
            $lines[] = "- Extended-Feed: " . $fullUrl;
        }
        if (!empty($resolvedMeta["generated_at"])) {
            $lines[] = "- Updated: " . self::ensureUtf8($resolvedMeta["generated_at"]);
        }

        $contactLines = array();
        if (!empty($resolvedMeta["org_phone"])) {
            $phone = preg_replace("/[\x00-\x1F\x7F<>]+/", "", self::ensureUtf8($resolvedMeta["org_phone"]));
            $contactLines[] = "- Phone: " . self::utf8TruncateBytes(trim((string)$phone), 64);
        }
        if (!empty($resolvedMeta["org_email"])) {
            $email = preg_replace("/[\x00-\x1F\x7F<>\\s]+/", "", self::ensureUtf8($resolvedMeta["org_email"]));
            $contactLines[] = "- Email: " . self::utf8TruncateBytes(trim((string)$email), 96);
        }
        if (!empty($resolvedMeta["org_address"])) {
            $contactLines[] = "- Address: " . self::scrubText($resolvedMeta["org_address"], 160);
        }
        if (!empty($contactLines)) {
            $lines[] = "";
            $lines[] = "## Contacts";
            foreach ($contactLines as $cl) {
                $lines[] = $cl;
            }
        }

        $output = implode("\n", $lines) . "\n";

        $sections = isset($catalogData["sections"]) && is_array($catalogData["sections"])
            ? $catalogData["sections"]
            : array();
        if (!empty($sections)) {
            $sectionHeader = "\n## Sections\n";
            $sectionCap = min((int)($hardBudget * 0.35), $hardBudget - 1024);
            if (strlen($output) + strlen($sectionHeader) < $sectionCap) {
                $addedSectionHeader = false;
                foreach ($sections as $sec) {
                    $secName = self::scrubText(isset($sec["name"]) ? $sec["name"] : "", 120);
                    if ($secName === "") {
                        continue;
                    }
                    $secUrl = self::toAbsoluteUrl(isset($sec["url"]) ? $sec["url"] : "/", $baseUrl);
                    $secDesc = self::scrubText(isset($sec["description"]) ? $sec["description"] : "", 120);
                    $line = "- [" . $secName . "](" . $secUrl . ")" . ($secDesc !== "" ? ": " . $secDesc : "") . "\n";

                    $needed = strlen($line) + ($addedSectionHeader ? 0 : strlen($sectionHeader));
                    if (strlen($output) + $needed > $sectionCap) {
                        break;
                    }
                    if (!$addedSectionHeader) {
                        $output .= $sectionHeader;
                        $addedSectionHeader = true;
                    }
                    $output .= $line;
                }
            }
        }

        $items = isset($catalogData["items"]) && is_array($catalogData["items"])
            ? $catalogData["items"]
            : array();
        $totalItems = count($items);
        $includedItems = 0;

        if ($totalItems > 0) {
            $catalogHeader = "\n## Catalog\n";
            if (strlen($output) + strlen($catalogHeader) < $hardBudget) {
                $output .= $catalogHeader;
                foreach ($items as $item) {
                    $line = self::formatProductLine($item, $baseUrl, false);
                    if ($line === "") {
                        continue;
                    }
                    if (strlen($output) + strlen($line) > $hardBudget) {
                        break;
                    }
                    $output .= $line;
                    $includedItems++;
                }
            }
        }

        if ($totalItems > $includedItems) {
            $remaining = $totalItems - $includedItems;
            $moreTarget = !empty($resolvedMeta["full_enabled"]) ? $fullUrl : ($baseUrl . "/");
            $moreLine = "- ... +" . $remaining . " more items in " . $moreTarget . "\n";
            if (strlen($output) + strlen($moreLine) + strlen($footerBlock) < self::MAX_LLMS_TXT_BYTES) {
                $output .= $moreLine;
            }
        }

        if (strlen($output) + strlen($footerBlock) < self::MAX_LLMS_TXT_BYTES) {
            $output .= $footerBlock;
        }

        if (strlen($output) >= self::MAX_LLMS_TXT_BYTES) {
            $safeCut = self::utf8TruncateBytes($output, self::MAX_LLMS_TXT_BYTES - 2);
            $lastNl = strrpos($safeCut, "\n");
            if ($lastNl !== false && $lastNl > 0) {
                $output = substr($safeCut, 0, $lastNl + 1);
            } else {
                $output = $safeCut . "\n";
            }
        }

        return $output;
    }

    public static function buildLlmsFullTxt($catalogData = null, array $meta = array())
    {
        $resolvedMeta = array_merge(self::getDefaultMeta(), $meta);
        if ($catalogData === null) {
            $maxItems = max(1, (int)Option::get(self::MODULE_ID, "llms_full_max_items", "5000"));
            $catalogData = self::collectCatalogData($maxItems);
        }

        $baseUrl = self::getBaseUrl($resolvedMeta);
        $title = self::scrubText($resolvedMeta["org_name"], 160);
        if ($title === "") {
            $title = "Storefront";
        }
        $summary = self::scrubText($resolvedMeta["org_description"], 500);

        $lines = array();
        $lines[] = "# " . $title . " - Full Catalog";
        $lines[] = "";
        if ($summary !== "") {
            $lines[] = "> " . $summary;
            $lines[] = "";
        }
        $lines[] = "- Protocol: MRM v2.0 (Extended Feed)";
        $lines[] = "- Index-Feed: " . $baseUrl . "/llms.txt";
        $lines[] = "- Canonical: " . $baseUrl . "/";
        if (!empty($resolvedMeta["generated_at"])) {
            $lines[] = "- Updated: " . self::ensureUtf8($resolvedMeta["generated_at"]);
        }

        $sections = isset($catalogData["sections"]) && is_array($catalogData["sections"])
            ? $catalogData["sections"]
            : array();
        if (!empty($sections)) {
            $lines[] = "";
            $lines[] = "## Sections";
            foreach ($sections as $sec) {
                $secName = self::scrubText(isset($sec["name"]) ? $sec["name"] : "", 160);
                if ($secName === "") {
                    continue;
                }
                $secUrl = self::toAbsoluteUrl(isset($sec["url"]) ? $sec["url"] : "/", $baseUrl);
                $secDesc = self::scrubText(isset($sec["description"]) ? $sec["description"] : "", 240);
                $lines[] = "- [" . $secName . "](" . $secUrl . ")" . ($secDesc !== "" ? ": " . $secDesc : "");
            }
        }

        $items = isset($catalogData["items"]) && is_array($catalogData["items"])
            ? $catalogData["items"]
            : array();
        $lines[] = "";
        $lines[] = "## Products (" . count($items) . ")";
        foreach ($items as $item) {
            $formatted = rtrim(self::formatProductLine($item, $baseUrl, true), "\n");
            if ($formatted !== "") {
                $lines[] = $formatted;
            }
        }

        return implode("\n", $lines) . "\n";
    }

    public static function formatProductLine(array $item, $baseUrl, $extended = false)
    {
        $name = self::scrubText(isset($item["name"]) ? $item["name"] : "", $extended ? 200 : 120);
        if ($name === "") {
            return "";
        }

        $url = self::toAbsoluteUrl(isset($item["url"]) ? $item["url"] : "/", $baseUrl);
        $parts = array();

        if (isset($item["price"]) && $item["price"] !== null && $item["price"] !== "" && (float)$item["price"] > 0) {
            $priceVal = (float)$item["price"];
            $priceStr = (floor($priceVal) == $priceVal)
                ? number_format($priceVal, 0, ".", "")
                : number_format($priceVal, 2, ".", "");
            $currency = strtoupper(trim(self::ensureUtf8(isset($item["currency"]) ? $item["currency"] : "RUB")));
            if ($currency === "RUR" || $currency === "") {
                $currency = "RUB";
            }
            $currency = preg_replace("/[^A-Z0-9]/", "", $currency);
            $parts[] = $priceStr . " " . ($currency !== "" ? $currency : "RUB");
        }

        if (array_key_exists("available", $item) && $item["available"] !== null) {
            $inStock = ($item["available"] === true || $item["available"] === "Y" || $item["available"] === 1 || $item["available"] === "1");
            $parts[] = $inStock ? "In stock" : "Out of stock";
        }

        if ($extended && !empty($item["sku"])) {
            $sku = self::scrubText($item["sku"], 64);
            if ($sku !== "") {
                $parts[] = "SKU: " . $sku;
            }
        }

        if (!empty($item["section"])) {
            $sec = self::scrubText($item["section"], 80);
            if ($sec !== "" && $extended) {
                $parts[] = "Category: " . $sec;
            }
        }

        $descMax = $extended ? 320 : 110;
        $desc = self::scrubText(isset($item["description"]) ? $item["description"] : "", $descMax);
        if ($desc !== "") {
            $parts[] = $desc;
        }

        $suffix = !empty($parts) ? ": " . implode(" | ", $parts) : "";
        return "- [" . $name . "](" . $url . ")" . $suffix . "\n";
    }

    public static function getConfiguredIblockIds()
    {
        $raw = (string)Option::get(self::MODULE_ID, "llms_iblock_ids", "");
        $candidateIds = array();
        if ($raw !== "") {
            foreach (explode(",", $raw) as $chunk) {
                $id = (int)trim($chunk);
                if ($id > 0) {
                    $candidateIds[$id] = $id;
                }
            }
        }

        if (empty($candidateIds) && class_exists("\\Bitrix\\Main\\Loader") && Loader::includeModule("iblock")) {
            if (Loader::includeModule("catalog") && class_exists("\\Bitrix\\Catalog\\CatalogIblockTable")) {
                $res = \Bitrix\Catalog\CatalogIblockTable::getList(array(
                    "select" => array("IBLOCK_ID", "PRODUCT_IBLOCK_ID"),
                ));
                while ($row = $res->fetch()) {
                    if ((int)$row["PRODUCT_IBLOCK_ID"] === 0 && (int)$row["IBLOCK_ID"] > 0) {
                        $ibId = (int)$row["IBLOCK_ID"];
                        $candidateIds[$ibId] = $ibId;
                    }
                }
            }
        }

        if (empty($candidateIds)) {
            return array();
        }

        if (class_exists("\\Bitrix\\Main\\Loader") && Loader::includeModule("iblock") && class_exists("\\CIBlock")) {
            $publicIds = array();
            $siteId = defined("SITE_ID") ? SITE_ID : false;
            $ibFilter = array(
                "ID" => array_values($candidateIds),
                "ACTIVE" => "Y",
                "CHECK_PERMISSIONS" => "Y",
                "MIN_PERMISSION" => "R",
                "PERMISSIONS_BY" => 0,
            );
            if ($siteId && $siteId !== "ru" && strlen((string)$siteId) === 2) {
                $ibFilter["SITE_ID"] = $siteId;
            }
            $dbIb = \CIBlock::GetList(array("SORT" => "ASC", "ID" => "ASC"), $ibFilter);
            while ($dbIb && ($arIb = $dbIb->Fetch())) {
                $ibId = (int)$arIb["ID"];
                if ($ibId <= 0 || !isset($candidateIds[$ibId])) {
                    continue;
                }
                if (method_exists("\\CIBlock", "GetGroupPermissions")) {
                    $perms = \CIBlock::GetGroupPermissions($ibId);
                    if (is_array($perms) && (!isset($perms[2]) || (string)$perms[2] < "R")) {
                        continue;
                    }
                }
                $publicIds[$ibId] = $ibId;
            }
            return array_values($publicIds);
        }

        return array_values($candidateIds);
    }

    public static function collectCatalogData($limit = 250)
    {
        $result = array(
            "iblock_ids" => array(),
            "sections" => array(),
            "items" => array(),
        );

        if (!class_exists("\\Bitrix\\Main\\Loader") || !Loader::includeModule("iblock")) {
            return $result;
        }

        $iblockIds = self::getConfiguredIblockIds();
        if (empty($iblockIds)) {
            return $result;
        }
        $result["iblock_ids"] = $iblockIds;

        $hasCatalog = Loader::includeModule("catalog");
        $basePriceGroupId = self::resolveBasePriceGroupId($hasCatalog);

        $sectionMap = array();
        if (class_exists("\\CIBlockSection")) {
            $secRes = \CIBlockSection::GetList(
                array("IBLOCK_ID" => "ASC", "LEFT_MARGIN" => "ASC", "SORT" => "ASC"),
                array(
                    "IBLOCK_ID" => $iblockIds,
                    "ACTIVE" => "Y",
                    "GLOBAL_ACTIVE" => "Y",
                    "CHECK_PERMISSIONS" => "Y",
                    "MIN_PERMISSION" => "R",
                    "PERMISSIONS_BY" => 0,
                ),
                false,
                array("ID", "IBLOCK_ID", "NAME", "DESCRIPTION", "SECTION_PAGE_URL"),
                array("nTopCount" => 2000)
            );
            while ($sec = $secRes->GetNext()) {
                $secId = (int)$sec["ID"];
                $sectionMap[$secId] = (string)$sec["NAME"];
                if (count($result["sections"]) < 100) {
                    $result["sections"][] = array(
                        "id" => $secId,
                        "name" => isset($sec["~NAME"]) ? $sec["~NAME"] : $sec["NAME"],
                        "description" => isset($sec["~DESCRIPTION"]) ? $sec["~DESCRIPTION"] : $sec["DESCRIPTION"],
                        "url" => isset($sec["~SECTION_PAGE_URL"]) ? $sec["~SECTION_PAGE_URL"] : $sec["SECTION_PAGE_URL"],
                    );
                }
            }
        }

        if (!class_exists("\\CIBlockElement")) {
            return $result;
        }

        $elementsById = array();
        $elRes = \CIBlockElement::GetList(
            array("SORT" => "ASC", "ID" => "DESC"),
            array(
                "IBLOCK_ID" => $iblockIds,
                "ACTIVE" => "Y",
                "ACTIVE_DATE" => "Y",
                "CHECK_PERMISSIONS" => "Y",
                "MIN_PERMISSION" => "R",
                "PERMISSIONS_BY" => 0,
            ),
            false,
            array("nTopCount" => max(1, (int)$limit)),
            array(
                "ID",
                "IBLOCK_ID",
                "IBLOCK_SECTION_ID",
                "NAME",
                "PREVIEW_TEXT",
                "DETAIL_TEXT",
                "DETAIL_PAGE_URL",
                "XML_ID",
            )
        );

        while ($el = $elRes->GetNext()) {
            $elId = (int)$el["ID"];
            if ($elId <= 0) {
                continue;
            }
            $secId = (int)$el["IBLOCK_SECTION_ID"];
            if ($secId > 0 && !empty($sectionMap) && !isset($sectionMap[$secId])) {
                continue;
            }
            if ($secId > 0 && empty($sectionMap) && class_exists("\\CIBlockSection")) {
                continue;
            }
            $rawPreview = isset($el["~PREVIEW_TEXT"]) ? $el["~PREVIEW_TEXT"] : $el["PREVIEW_TEXT"];
            $rawDetail = isset($el["~DETAIL_TEXT"]) ? $el["~DETAIL_TEXT"] : $el["DETAIL_TEXT"];

            $elementsById[$elId] = array(
                "id" => $elId,
                "iblock_id" => (int)$el["IBLOCK_ID"],
                "name" => isset($el["~NAME"]) ? $el["~NAME"] : $el["NAME"],
                "description" => trim((string)$rawPreview) !== "" ? $rawPreview : $rawDetail,
                "url" => isset($el["~DETAIL_PAGE_URL"]) ? $el["~DETAIL_PAGE_URL"] : $el["DETAIL_PAGE_URL"],
                "section" => isset($sectionMap[$secId]) ? $sectionMap[$secId] : "",
                "sku" => isset($el["~XML_ID"]) ? $el["~XML_ID"] : $el["XML_ID"],
                "price" => null,
                "currency" => null,
                "available" => null,
            );
        }

        if ($hasCatalog && !empty($elementsById)) {
            $elementIds = array_keys($elementsById);
            self::enrichCatalogPricesAndStock($elementsById, $elementIds, $basePriceGroupId);
        }

        $result["items"] = array_values($elementsById);
        return $result;
    }

    protected static function resolveBasePriceGroupId($hasCatalog)
    {
        if (!$hasCatalog) {
            return 0;
        }
        if (class_exists("\\Bitrix\\Catalog\\GroupTable")) {
            $row = \Bitrix\Catalog\GroupTable::getList(array(
                "select" => array("ID"),
                "filter" => array("=BASE" => "Y"),
                "limit" => 1,
            ))->fetch();
            if ($row && (int)$row["ID"] > 0) {
                return (int)$row["ID"];
            }
        }
        if (class_exists("\\CCatalogGroup")) {
            $base = \CCatalogGroup::GetBaseGroup();
            if (is_array($base) && !empty($base["ID"])) {
                return (int)$base["ID"];
            }
        }
        return 0;
    }

    protected static function enrichCatalogPricesAndStock(array &$elementsById, array $elementIds, $basePriceGroupId)
    {
        if (class_exists("\\Bitrix\\Catalog\\ProductTable")) {
            $prodRes = \Bitrix\Catalog\ProductTable::getList(array(
                "select" => array("ID", "AVAILABLE", "QUANTITY"),
                "filter" => array("@ID" => $elementIds),
            ));
            while ($prod = $prodRes->fetch()) {
                $pid = (int)$prod["ID"];
                if (isset($elementsById[$pid])) {
                    $elementsById[$pid]["available"] = ($prod["AVAILABLE"] === "Y");
                }
            }
        }

        if (class_exists("\\Bitrix\\Catalog\\PriceTable")) {
            $priceFilter = array("@PRODUCT_ID" => $elementIds);
            if ($basePriceGroupId > 0) {
                $priceFilter["=CATALOG_GROUP_ID"] = $basePriceGroupId;
            }
            $priceRes = \Bitrix\Catalog\PriceTable::getList(array(
                "select" => array("PRODUCT_ID", "PRICE", "CURRENCY", "QUANTITY_FROM"),
                "filter" => $priceFilter,
            ));
            while ($pr = $priceRes->fetch()) {
                $pid = (int)$pr["PRODUCT_ID"];
                if (!isset($elementsById[$pid])) {
                    continue;
                }
                if ($elementsById[$pid]["price"] === null || (int)$pr["QUANTITY_FROM"] <= 1) {
                    $elementsById[$pid]["price"] = (float)$pr["PRICE"];
                    $elementsById[$pid]["currency"] = (string)$pr["CURRENCY"];
                }
            }
        } elseif (class_exists("\\CPrice")) {
            foreach ($elementIds as $pid) {
                $basePrice = \CPrice::GetBasePrice($pid);
                if (is_array($basePrice) && isset($basePrice["PRICE"])) {
                    $elementsById[$pid]["price"] = (float)$basePrice["PRICE"];
                    $elementsById[$pid]["currency"] = (string)$basePrice["CURRENCY"];
                }
            }
        }
    }

    public static function getCachedOrGenerate($isFull = false)
    {
        $ttl = max(0, (int)Option::get(self::MODULE_ID, "llms_cache_ttl", "3600"));
        $siteId = defined("SITE_ID") ? (string)SITE_ID : "s1";
        $baseUrl = self::getBaseUrl();
        $cacheId = md5(self::MODULE_ID . "|" . ($isFull ? "full" : "short") . "|" . $siteId . "|" . $baseUrl);

        if ($ttl > 0 && class_exists("\\Bitrix\\Main\\Data\\Cache")) {
            $cache = Cache::createInstance();
            if ($cache->initCache($ttl, $cacheId, self::CACHE_DIR)) {
                $vars = $cache->getVars();
                if (is_array($vars) && isset($vars["content"]) && is_string($vars["content"])) {
                    return $vars["content"];
                }
            } elseif ($cache->startDataCache()) {
                $maxItems = $isFull
                    ? max(1, (int)Option::get(self::MODULE_ID, "llms_full_max_items", "5000"))
                    : max(1, (int)Option::get(self::MODULE_ID, "llms_max_items", "250"));
                $catalogData = self::collectCatalogData($maxItems);

                if (class_exists("\\Bitrix\\Main\\Application")) {
                    $app = Application::getInstance();
                    if (method_exists($app, "getTaggedCache")) {
                        $taggedCache = $app->getTaggedCache();
                        $taggedCache->startTagCache(self::CACHE_DIR);
                        $taggedCache->registerTag(self::CACHE_TAG);
                        if (!empty($catalogData["iblock_ids"])) {
                            foreach ($catalogData["iblock_ids"] as $ibId) {
                                $taggedCache->registerTag("iblock_id_" . (int)$ibId);
                            }
                        }
                        $taggedCache->endTagCache();
                    }
                }

                $content = $isFull
                    ? self::buildLlmsFullTxt($catalogData)
                    : self::buildLlmsTxt($catalogData);

                $cache->endDataCache(array("content" => $content));
                return $content;
            }
        }

        return $isFull ? self::buildLlmsFullTxt() : self::buildLlmsTxt();
    }

    public static function clearCache()
    {
        if (class_exists("\\Bitrix\\Main\\Application")) {
            $app = Application::getInstance();
            if (method_exists($app, "getTaggedCache")) {
                $app->getTaggedCache()->clearByTag(self::CACHE_TAG);
            }
        }
        if (class_exists("\\Bitrix\\Main\\Data\\Cache")) {
            $cache = Cache::createInstance();
            $cache->cleanDir(self::CACHE_DIR);
        }
    }
}
