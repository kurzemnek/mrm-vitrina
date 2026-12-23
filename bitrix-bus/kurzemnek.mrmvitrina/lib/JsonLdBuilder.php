<?php

namespace Kurzemnek\Mrmvitrina;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

class JsonLdBuilder
{
    const MODULE_ID = "kurzemnek.mrmvitrina";

    protected static $pageProduct = null;

    public static function setPageProduct(array $productData)
    {
        self::$pageProduct = $productData;
    }

    public static function getPageProduct()
    {
        return self::$pageProduct;
    }

    public static function clearPageProduct()
    {
        self::$pageProduct = null;
    }

    public static function normalizeCurrency($currency)
    {
        $cur = strtoupper(trim(LlmsGenerator::ensureUtf8($currency)));
        if ($cur === "" || $cur === "RUR") {
            return "RUB";
        }
        $cur = preg_replace("/[^A-Z]/", "", $cur);
        return strlen($cur) === 3 ? $cur : "RUB";
    }

    public static function buildGraph(array $siteContext = array(), ?array $productData = null, array $breadcrumbs = array())
    {
        $defaults = LlmsGenerator::getDefaultMeta();
        $ctx = array_merge($defaults, $siteContext);

        $baseUrl = LlmsGenerator::getBaseUrl($ctx);
        $orgId = $baseUrl . "/#organization";
        $websiteId = $baseUrl . "/#website";

        $orgName = LlmsGenerator::scrubText(isset($ctx["org_name"]) ? $ctx["org_name"] : "Storefront", 180);
        if ($orgName === "") {
            $orgName = "Storefront";
        }

        $orgNode = array(
            "@type" => "Organization",
            "@id" => $orgId,
            "name" => $orgName,
            "url" => $baseUrl . "/",
        );

        $orgDesc = LlmsGenerator::scrubText(isset($ctx["org_description"]) ? $ctx["org_description"] : "", 350);
        if ($orgDesc !== "") {
            $orgNode["description"] = $orgDesc;
        }

        $phone = trim(LlmsGenerator::ensureUtf8(isset($ctx["org_phone"]) ? $ctx["org_phone"] : ""));
        if ($phone !== "") {
            $orgNode["telephone"] = preg_replace("/[\x00-\x1F\x7F<>]+/", "", $phone);
        }

        $email = trim(LlmsGenerator::ensureUtf8(isset($ctx["org_email"]) ? $ctx["org_email"] : ""));
        if ($email !== "") {
            $orgNode["email"] = preg_replace("/[\x00-\x1F\x7F<>\\s]+/", "", $email);
        }

        $logo = trim(LlmsGenerator::ensureUtf8(
            isset($ctx["org_logo"]) ? $ctx["org_logo"] : Option::get(self::MODULE_ID, "org_logo", "")
        ));
        if ($logo !== "") {
            $orgNode["logo"] = LlmsGenerator::toAbsoluteUrl($logo, $baseUrl);
        }

        $address = LlmsGenerator::scrubText(isset($ctx["org_address"]) ? $ctx["org_address"] : "", 220);
        if ($address !== "") {
            $orgNode["address"] = array(
                "@type" => "PostalAddress",
                "streetAddress" => $address,
            );
        }

        $websiteNode = array(
            "@type" => "WebSite",
            "@id" => $websiteId,
            "url" => $baseUrl . "/",
            "name" => $orgName,
            "publisher" => array("@id" => $orgId),
        );

        $searchPath = trim(LlmsGenerator::ensureUtf8(
            isset($ctx["search_url"])
                ? $ctx["search_url"]
                : Option::get(self::MODULE_ID, "jsonld_search_url", "/catalog/?q={search_term_string}")
        ));
        if ($searchPath !== "" && strpos($searchPath, "{search_term_string}") !== false) {
            $websiteNode["potentialAction"] = array(
                "@type" => "SearchAction",
                "target" => array(
                    "@type" => "EntryPoint",
                    "urlTemplate" => LlmsGenerator::toAbsoluteUrl($searchPath, $baseUrl),
                ),
                "query-input" => "required name=search_term_string",
            );
        }

        $graph = array($orgNode, $websiteNode);

        if ($productData !== null && !empty($productData["name"])) {
            $prodUrl = LlmsGenerator::toAbsoluteUrl(
                isset($productData["url"]) ? $productData["url"] : "/",
                $baseUrl
            );
            $prodName = LlmsGenerator::scrubText($productData["name"], 220);

            if (empty($breadcrumbs)) {
                $breadcrumbs = self::buildDefaultProductBreadcrumbs($baseUrl, $orgName, $productData, $prodUrl, $prodName);
            }

            if (!empty($breadcrumbs)) {
                $itemList = array();
                $pos = 1;
                foreach ($breadcrumbs as $crumb) {
                    $cName = LlmsGenerator::scrubText(isset($crumb["name"]) ? $crumb["name"] : "", 160);
                    if ($cName === "") {
                        continue;
                    }
                    $cUrl = LlmsGenerator::toAbsoluteUrl(
                        isset($crumb["url"]) ? $crumb["url"] : "/",
                        $baseUrl
                    );
                    $itemList[] = array(
                        "@type" => "ListItem",
                        "position" => $pos++,
                        "name" => $cName,
                        "item" => $cUrl,
                    );
                }
                if (!empty($itemList)) {
                    $graph[] = array(
                        "@type" => "BreadcrumbList",
                        "@id" => $prodUrl . "#breadcrumb",
                        "itemListElement" => $itemList,
                    );
                }
            }

            $productNode = array(
                "@type" => "Product",
                "@id" => $prodUrl . "#product",
                "name" => $prodName,
                "url" => $prodUrl,
            );

            $prodDesc = LlmsGenerator::scrubText(
                isset($productData["description"]) ? $productData["description"] : "",
                500
            );
            if ($prodDesc !== "") {
                $productNode["description"] = $prodDesc;
            }

            if (!empty($productData["sku"])) {
                $sku = LlmsGenerator::scrubText($productData["sku"], 80);
                if ($sku !== "") {
                    $productNode["sku"] = $sku;
                }
            }

            if (!empty($productData["image"])) {
                $productNode["image"] = LlmsGenerator::toAbsoluteUrl($productData["image"], $baseUrl);
            }

            if (!empty($productData["brand"])) {
                $brandName = LlmsGenerator::scrubText($productData["brand"], 120);
                if ($brandName !== "") {
                    $productNode["brand"] = array(
                        "@type" => "Brand",
                        "name" => $brandName,
                    );
                }
            }

            $inStock = true;
            if (array_key_exists("available", $productData) && $productData["available"] !== null) {
                $inStock = (
                    $productData["available"] === true
                    || $productData["available"] === "Y"
                    || $productData["available"] === 1
                    || $productData["available"] === "1"
                );
            }

            $offerNode = array(
                "@type" => "Offer",
                "url" => $prodUrl,
                "availability" => $inStock
                    ? "https://schema.org/InStock"
                    : "https://schema.org/OutOfStock",
                "seller" => array("@id" => $orgId),
            );

            if (isset($productData["price"]) && $productData["price"] !== null && $productData["price"] !== "") {
                $priceFloat = max(0.0, (float)$productData["price"]);
                $offerNode["price"] = number_format($priceFloat, 2, ".", "");
                $offerNode["priceCurrency"] = self::normalizeCurrency(
                    isset($productData["currency"]) ? $productData["currency"] : "RUB"
                );
            } else {
                $offerNode["price"] = "0.00";
                $offerNode["priceCurrency"] = "RUB";
            }

            $productNode["offers"] = $offerNode;
            $graph[] = $productNode;
        }

        return array(
            "@context" => "https://schema.org",
            "@graph" => $graph,
        );
    }

    protected static function buildDefaultProductBreadcrumbs($baseUrl, $orgName, array $productData, $prodUrl, $prodName)
    {
        $crumbs = array(
            array(
                "name" => $orgName,
                "url" => $baseUrl . "/",
            ),
        );

        if (!empty($productData["section_name"])) {
            $crumbs[] = array(
                "name" => $productData["section_name"],
                "url" => !empty($productData["section_url"])
                    ? LlmsGenerator::toAbsoluteUrl($productData["section_url"], $baseUrl)
                    : ($baseUrl . "/"),
            );
        }

        $crumbs[] = array(
            "name" => $prodName,
            "url" => $prodUrl,
        );

        return $crumbs;
    }

    public static function encodeJson(array $payload)
    {
        $flags = JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_APOS
            | JSON_HEX_QUOT;

        $json = json_encode($payload, $flags);
        return is_string($json) ? $json : "{}";
    }

    public static function renderScriptTag(array $payload)
    {
        $json = self::encodeJson($payload);
        if ($json === "{}" || $json === "") {
            return "";
        }
        return "<script type=\"application/ld+json\">" . $json . "</script>";
    }

    public static function detectCurrentCatalogProduct()
    {
        if (self::$pageProduct !== null) {
            return self::$pageProduct;
        }

        if (!class_exists("\\Bitrix\\Main\\Loader") || !Loader::includeModule("iblock")) {
            return null;
        }

        $iblockIds = LlmsGenerator::getConfiguredIblockIds();
        if (empty($iblockIds) || !class_exists("\\CIBlockElement")) {
            return null;
        }

        $reqUri = isset($_SERVER["REQUEST_URI"]) ? (string)$_SERVER["REQUEST_URI"] : "";
        $reqPath = (string)parse_url($reqUri, PHP_URL_PATH);
        if ($reqPath === "") {
            return null;
        }

        $elementId = 0;
        if (!empty($_GET["ELEMENT_ID"]) && ctype_digit((string)$_GET["ELEMENT_ID"])) {
            $elementId = (int)$_GET["ELEMENT_ID"];
        }

        $elementCode = "";
        if ($elementId <= 0) {
            if (!empty($_GET["ELEMENT_CODE"])) {
                $elementCode = preg_replace("/[^a-zA-Z0-9_-]/", "", (string)$_GET["ELEMENT_CODE"]);
            } else {
                $trimmed = trim($reqPath, "/");
                if ($trimmed !== "" && substr_count($trimmed, "/") >= 1) {
                    $segments = explode("/", $trimmed);
                    $lastSeg = (string)end($segments);
                    $lastSeg = preg_replace("/\\.html?$/i", "", $lastSeg);
                    if ($lastSeg !== "" && $lastSeg !== "index" && preg_match("/^[a-zA-Z0-9_-]{2,120}$/", $lastSeg)) {
                        $elementCode = $lastSeg;
                    }
                }
            }
        }

        if ($elementId <= 0 && $elementCode === "") {
            return null;
        }

        $filter = array(
            "IBLOCK_ID" => $iblockIds,
            "ACTIVE" => "Y",
            "ACTIVE_DATE" => "Y",
            "CHECK_PERMISSIONS" => "Y",
            "MIN_PERMISSION" => "R",
            "PERMISSIONS_BY" => 0,
        );
        if ($elementId > 0) {
            $filter["ID"] = $elementId;
        } else {
            $filter["=CODE"] = $elementCode;
        }

        $res = \CIBlockElement::GetList(
            array("ID" => "DESC"),
            $filter,
            false,
            array("nTopCount" => 1),
            array(
                "ID",
                "IBLOCK_ID",
                "IBLOCK_SECTION_ID",
                "NAME",
                "PREVIEW_TEXT",
                "DETAIL_TEXT",
                "DETAIL_PICTURE",
                "PREVIEW_PICTURE",
                "DETAIL_PAGE_URL",
                "XML_ID",
            )
        );

        $el = $res->GetNext();
        if (!$el) {
            return null;
        }

        $detailUrl = isset($el["~DETAIL_PAGE_URL"]) ? (string)$el["~DETAIL_PAGE_URL"] : (string)$el["DETAIL_PAGE_URL"];
        $detailPath = (string)parse_url($detailUrl, PHP_URL_PATH);
        if ($detailUrl === "" || $detailPath === "" || rtrim($reqPath, "/") !== rtrim($detailPath, "/")) {
            return null;
        }
        $detailQuery = (string)parse_url($detailUrl, PHP_URL_QUERY);
        if ($detailQuery !== "") {
            $expectedParams = array();
            parse_str($detailQuery, $expectedParams);
            if (isset($expectedParams["ELEMENT_ID"]) && (int)$expectedParams["ELEMENT_ID"] !== (int)$el["ID"]) {
                return null;
            }
        }

        $elId = (int)$el["ID"];
        $imageUrl = "";
        $picId = (int)($el["DETAIL_PICTURE"] ?: $el["PREVIEW_PICTURE"]);
        if ($picId > 0 && class_exists("\\CFile")) {
            $src = \CFile::GetPath($picId);
            if (is_string($src) && $src !== "") {
                $imageUrl = $src;
            }
        }

        $sectionName = "";
        $sectionUrl = "";
        $secId = (int)$el["IBLOCK_SECTION_ID"];
        if ($secId > 0 && class_exists("\\CIBlockSection")) {
            $secRes = \CIBlockSection::GetList(
                array("ID" => "ASC"),
                array(
                    "ID" => $secId,
                    "IBLOCK_ID" => (int)$el["IBLOCK_ID"],
                    "ACTIVE" => "Y",
                    "GLOBAL_ACTIVE" => "Y",
                    "CHECK_PERMISSIONS" => "Y",
                    "MIN_PERMISSION" => "R",
                    "PERMISSIONS_BY" => 0,
                ),
                false,
                array("ID", "NAME", "SECTION_PAGE_URL"),
                array("nTopCount" => 1)
            );
            $sec = $secRes ? $secRes->GetNext() : false;
            if (!$sec) {
                return null;
            }
            $sectionName = isset($sec["~NAME"]) ? (string)$sec["~NAME"] : (string)$sec["NAME"];
            $sectionUrl = isset($sec["~SECTION_PAGE_URL"]) ? (string)$sec["~SECTION_PAGE_URL"] : (string)$sec["SECTION_PAGE_URL"];
        }

        $price = null;
        $currency = "RUB";
        $available = true;
        if (Loader::includeModule("catalog")) {
            if (class_exists("\\Bitrix\\Catalog\\ProductTable")) {
                $prodRow = \Bitrix\Catalog\ProductTable::getRowById($elId);
                if (is_array($prodRow) && isset($prodRow["AVAILABLE"])) {
                    $available = ($prodRow["AVAILABLE"] === "Y");
                }
            }
            if (class_exists("\\Bitrix\\Catalog\\PriceTable") && class_exists("\\Bitrix\\Catalog\\GroupTable")) {
                $baseGrp = \Bitrix\Catalog\GroupTable::getList(array(
                    "select" => array("ID"),
                    "filter" => array("=BASE" => "Y"),
                    "limit" => 1,
                ))->fetch();
                $pFilter = array("=PRODUCT_ID" => $elId);
                if ($baseGrp && (int)$baseGrp["ID"] > 0) {
                    $pFilter["=CATALOG_GROUP_ID"] = (int)$baseGrp["ID"];
                }
                $pr = \Bitrix\Catalog\PriceTable::getList(array(
                    "select" => array("PRICE", "CURRENCY"),
                    "filter" => $pFilter,
                    "limit" => 1,
                ))->fetch();
                if ($pr) {
                    $price = (float)$pr["PRICE"];
                    $currency = (string)$pr["CURRENCY"];
                }
            } elseif (class_exists("\\CPrice")) {
                $bp = \CPrice::GetBasePrice($elId);
                if (is_array($bp) && isset($bp["PRICE"])) {
                    $price = (float)$bp["PRICE"];
                    $currency = (string)$bp["CURRENCY"];
                }
            }
        }

        $rawPreview = isset($el["~PREVIEW_TEXT"]) ? (string)$el["~PREVIEW_TEXT"] : (string)$el["PREVIEW_TEXT"];
        $rawDetail = isset($el["~DETAIL_TEXT"]) ? (string)$el["~DETAIL_TEXT"] : (string)$el["DETAIL_TEXT"];

        return array(
            "id" => $elId,
            "name" => isset($el["~NAME"]) ? $el["~NAME"] : $el["NAME"],
            "description" => trim($rawPreview) !== "" ? $rawPreview : $rawDetail,
            "url" => $detailUrl,
            "sku" => isset($el["~XML_ID"]) ? $el["~XML_ID"] : $el["XML_ID"],
            "image" => $imageUrl,
            "section_name" => $sectionName,
            "section_url" => $sectionUrl,
            "price" => $price,
            "currency" => $currency,
            "available" => $available,
        );
    }
}
