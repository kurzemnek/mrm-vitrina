<?php

namespace Kurzemnek\Mrmvitrina;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

class AttributionManager
{
    const MODULE_ID = "kurzemnek.mrmvitrina";
    const COOKIE_NAME = "b24_mrm_attr_v1";
    const MAX_COOKIE_BYTES = 8192;

    const CLICK_KEYS = array("yclid", "ysclid", "vkclid", "gclid");
    const UTM_KEYS = array("utm_source", "utm_medium", "utm_campaign", "utm_content", "utm_term");
    const PII_PARAM_PATTERN = "/^(e?-?mail|phone|tel|mobile|name|fio|first_?name|last_?name|surname|pass(word)?|token|auth|sessid|bitrix_include_areas|login|user|address)$/i";

    public static function sanitizeClickId($value)
    {
        $clean = preg_replace("/[^a-zA-Z0-9._-]/", "", (string)$value);
        return substr((string)$clean, 0, 128);
    }

    public static function sanitizeUtmValue($value, $maxBytes = 128)
    {
        $str = LlmsGenerator::ensureUtf8($value);
        $str = strip_tags($str);
        $str = preg_replace("/[\x00-\x1F\x7F<>'\"`\\\\]+/", "", (string)$str);
        $str = preg_replace("/\s+/", " ", (string)$str);
        $str = trim((string)$str);
        if (strpos($str, "@") !== false) {
            $str = preg_replace("/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/", "", $str);
            $str = trim((string)$str);
        }
        return LlmsGenerator::utf8TruncateBytes($str, (int)$maxBytes);
    }

    public static function sanitizeLanding($rawLanding)
    {
        $raw = trim(LlmsGenerator::ensureUtf8($rawLanding));
        if ($raw === "") {
            return "";
        }

        $parsed = @parse_url($raw);
        if (!is_array($parsed)) {
            return "";
        }

        $path = isset($parsed["path"]) ? (string)$parsed["path"] : "/";
        $path = preg_replace("/[\x00-\x1F\x7F<>'\"\\s]+/", "", $path);
        if ($path === "" || $path[0] !== "/") {
            $path = "/" . ltrim($path, "/");
        }
        $path = LlmsGenerator::utf8TruncateBytes($path, 180);

        $safeQueryParts = array();
        if (!empty($parsed["query"])) {
            $queryParams = array();
            parse_str((string)$parsed["query"], $queryParams);
            foreach ($queryParams as $k => $v) {
                if (!is_scalar($v)) {
                    continue;
                }
                $keyStr = trim((string)$k);
                if ($keyStr === "" || preg_match(self::PII_PARAM_PATTERN, $keyStr)) {
                    continue;
                }
                $valStr = self::sanitizeUtmValue((string)$v, 64);
                if ($valStr === "") {
                    continue;
                }
                $safeKey = preg_replace("/[^a-zA-Z0-9._-]/", "", $keyStr);
                if ($safeKey !== "") {
                    $safeQueryParts[] = rawurlencode($safeKey) . "=" . rawurlencode($valStr);
                }
            }
        }

        $full = !empty($safeQueryParts)
            ? ($path . "?" . implode("&", $safeQueryParts))
            : $path;

        return LlmsGenerator::utf8TruncateBytes($full, 250);
    }

    public static function sanitizeTouch($touch)
    {
        if (!is_array($touch)) {
            return array();
        }

        $clean = array();
        foreach (self::CLICK_KEYS as $ck) {
            if (!empty($touch[$ck]) && is_scalar($touch[$ck])) {
                $val = self::sanitizeClickId((string)$touch[$ck]);
                if ($val !== "") {
                    $clean[$ck] = $val;
                }
            }
        }
        foreach (self::UTM_KEYS as $uk) {
            if (!empty($touch[$uk]) && is_scalar($touch[$uk])) {
                $val = self::sanitizeUtmValue((string)$touch[$uk], 96);
                if ($val !== "") {
                    $clean[$uk] = $val;
                }
            }
        }

        return $clean;
    }

    public static function parseAndSanitizeCookie(
        $rawCookie,
        array $queryFallback = array(),
        $ymUidCookie = null,
        $requestUri = null
    ) {
        $result = array(
            "first" => array(),
            "last" => array(),
            "ym_uid" => "",
            "landing" => "",
        );

        if (is_string($rawCookie) && $rawCookie !== "" && strlen($rawCookie) <= self::MAX_COOKIE_BYTES) {
            $decodedStr = rawurldecode($rawCookie);
            $decoded = json_decode($decodedStr, true);
            if (!is_array($decoded)) {
                $decoded = json_decode($rawCookie, true);
            }

            if (is_array($decoded)) {
                if (isset($decoded["first"])) {
                    $result["first"] = self::sanitizeTouch($decoded["first"]);
                }
                if (isset($decoded["last"])) {
                    $result["last"] = self::sanitizeTouch($decoded["last"]);
                }
                if (!empty($decoded["ym_uid"]) && is_scalar($decoded["ym_uid"])) {
                    $result["ym_uid"] = self::sanitizeClickId((string)$decoded["ym_uid"]);
                }
                if (!empty($decoded["landing"]) && is_scalar($decoded["landing"])) {
                    $result["landing"] = self::sanitizeLanding((string)$decoded["landing"]);
                }
            }
        }

        $queryTouch = self::sanitizeTouch($queryFallback);
        if (!empty($queryTouch)) {
            if (empty($result["first"])) {
                $result["first"] = $queryTouch;
            }
            $result["last"] = $queryTouch;
        }

        if ($result["ym_uid"] === "" && is_scalar($ymUidCookie) && (string)$ymUidCookie !== "") {
            $result["ym_uid"] = self::sanitizeClickId((string)$ymUidCookie);
        }
        if ($result["ym_uid"] === "" && !empty($queryFallback["_ym_uid"]) && is_scalar($queryFallback["_ym_uid"])) {
            $result["ym_uid"] = self::sanitizeClickId((string)$queryFallback["_ym_uid"]);
        }

        if ($result["landing"] === "" && is_string($requestUri) && $requestUri !== "") {
            $result["landing"] = self::sanitizeLanding($requestUri);
        }

        if (empty($result["last"]) && !empty($result["first"])) {
            $result["last"] = $result["first"];
        }
        if (empty($result["first"]) && !empty($result["last"])) {
            $result["first"] = $result["last"];
        }

        return $result;
    }

    public static function formatTouchString(array $touch)
    {
        if (empty($touch)) {
            return "";
        }

        $pairs = array();
        foreach (self::UTM_KEYS as $uk) {
            if (!empty($touch[$uk])) {
                $pairs[] = $uk . "=" . $touch[$uk];
            }
        }
        foreach (self::CLICK_KEYS as $ck) {
            if (!empty($touch[$ck])) {
                $pairs[] = $ck . "=" . $touch[$ck];
            }
        }

        $joined = implode("&", $pairs);
        return LlmsGenerator::utf8TruncateBytes($joined, 500);
    }

    public static function resolvePrimaryClickId(array $firstTouch, array $lastTouch)
    {
        if (!empty($lastTouch["yclid"])) {
            return $lastTouch["yclid"];
        }
        if (!empty($firstTouch["yclid"])) {
            return $firstTouch["yclid"];
        }
        foreach (array("ysclid", "vkclid", "gclid") as $altKey) {
            if (!empty($lastTouch[$altKey])) {
                return $lastTouch[$altKey];
            }
            if (!empty($firstTouch[$altKey])) {
                return $firstTouch[$altKey];
            }
        }
        return "";
    }

    public static function extractOrderPropertyValues(array $sanitizedAttr)
    {
        $first = isset($sanitizedAttr["first"]) && is_array($sanitizedAttr["first"])
            ? $sanitizedAttr["first"]
            : array();
        $last = isset($sanitizedAttr["last"]) && is_array($sanitizedAttr["last"])
            ? $sanitizedAttr["last"]
            : array();

        return array(
            "MRM_YCLID" => self::resolvePrimaryClickId($first, $last),
            "MRM_YM_UID" => isset($sanitizedAttr["ym_uid"]) ? (string)$sanitizedAttr["ym_uid"] : "",
            "MRM_FIRST_UTM" => self::formatTouchString($first),
            "MRM_LAST_UTM" => self::formatTouchString($last),
            "MRM_LANDING" => isset($sanitizedAttr["landing"]) ? (string)$sanitizedAttr["landing"] : "",
        );
    }

    public static function getConfiguredPropertyCodeMap()
    {
        $map = array(
            "MRM_YCLID" => trim((string)Option::get(self::MODULE_ID, "prop_code_yclid", "MRM_YCLID")),
            "MRM_YM_UID" => trim((string)Option::get(self::MODULE_ID, "prop_code_ym_uid", "MRM_YM_UID")),
            "MRM_FIRST_UTM" => trim((string)Option::get(self::MODULE_ID, "prop_code_first_utm", "MRM_FIRST_UTM")),
            "MRM_LAST_UTM" => trim((string)Option::get(self::MODULE_ID, "prop_code_last_utm", "MRM_LAST_UTM")),
            "MRM_LANDING" => trim((string)Option::get(self::MODULE_ID, "prop_code_landing", "MRM_LANDING")),
        );

        foreach ($map as $canonical => $configured) {
            if ($configured === "") {
                $map[$canonical] = $canonical;
            }
        }

        return $map;
    }

    public static function applyToOrder($order, array $canonicalValues, array $codeMap = array(), $overwrite = false)
    {
        if (!is_object($order) || !method_exists($order, "getPropertyCollection")) {
            return 0;
        }

        $propertyCollection = $order->getPropertyCollection();
        if (!is_iterable($propertyCollection)) {
            return 0;
        }

        if (empty($codeMap)) {
            $codeMap = self::getConfiguredPropertyCodeMap();
        }

        $codeToValue = array();
        foreach ($codeMap as $canonicalKey => $targetCode) {
            if ($targetCode !== "" && isset($canonicalValues[$canonicalKey]) && $canonicalValues[$canonicalKey] !== "") {
                $codeToValue[$targetCode] = (string)$canonicalValues[$canonicalKey];
            }
        }

        if (empty($codeToValue)) {
            return 0;
        }

        $updatedCount = 0;
        foreach ($propertyCollection as $propItem) {
            if (!is_object($propItem)) {
                continue;
            }

            $code = "";
            if (method_exists($propItem, "getField")) {
                $code = (string)$propItem->getField("CODE");
            }
            if ($code === "" && method_exists($propItem, "getProperty")) {
                $propMeta = $propItem->getProperty();
                if (is_array($propMeta) && isset($propMeta["CODE"])) {
                    $code = (string)$propMeta["CODE"];
                }
            }

            if ($code === "" || !isset($codeToValue[$code])) {
                continue;
            }

            $existingValue = method_exists($propItem, "getValue") ? $propItem->getValue() : null;
            $hasExisting = ($existingValue !== null && trim((string)$existingValue) !== "");
            if ($hasExisting && !$overwrite) {
                continue;
            }

            $valToSet = $codeToValue[$code];
            if (defined("SITE_CHARSET") && strtoupper((string)SITE_CHARSET) !== "UTF-8") {
                if (class_exists("\\Bitrix\\Main\\Text\\Encoding")) {
                    $converted = \Bitrix\Main\Text\Encoding::convertEncoding($valToSet, "UTF-8", (string)SITE_CHARSET);
                    if (is_string($converted) && $converted !== "") {
                        $valToSet = $converted;
                    }
                }
            }

            if (method_exists($propItem, "setValue")) {
                $propItem->setValue($valToSet);
                $updatedCount++;
            }
        }

        return $updatedCount;
    }

    public static function populateOrderFromGlobals($order)
    {
        $rawCookie = isset($_COOKIE[self::COOKIE_NAME]) ? (string)$_COOKIE[self::COOKIE_NAME] : "";
        $ymCookie = isset($_COOKIE["_ym_uid"]) ? (string)$_COOKIE["_ym_uid"] : "";
        $query = isset($_GET) && is_array($_GET) ? $_GET : array();
        $reqUri = isset($_SERVER["REQUEST_URI"]) ? (string)$_SERVER["REQUEST_URI"] : "";

        $sanitized = self::parseAndSanitizeCookie($rawCookie, $query, $ymCookie, $reqUri);
        $values = self::extractOrderPropertyValues($sanitized);
        $overwrite = Option::get(self::MODULE_ID, "attr_overwrite_props", "N") === "Y";

        return self::applyToOrder($order, $values, array(), $overwrite);
    }

    public static function getPropertyDefinitions()
    {
        $codeMap = self::getConfiguredPropertyCodeMap();

        $nameYclid = Loc::getMessage("KURZEMNEK_MRMVITRINA_PROP_NAME_YCLID");
        $nameYmUid = Loc::getMessage("KURZEMNEK_MRMVITRINA_PROP_NAME_YM_UID");
        $nameFirstUtm = Loc::getMessage("KURZEMNEK_MRMVITRINA_PROP_NAME_FIRST_UTM");
        $nameLastUtm = Loc::getMessage("KURZEMNEK_MRMVITRINA_PROP_NAME_LAST_UTM");
        $nameLanding = Loc::getMessage("KURZEMNEK_MRMVITRINA_PROP_NAME_LANDING");

        return array(
            array(
                "CODE" => $codeMap["MRM_YCLID"],
                "NAME" => $nameYclid ?: "Click ID (yclid / ysclid / vkclid)",
                "SORT" => 500,
            ),
            array(
                "CODE" => $codeMap["MRM_YM_UID"],
                "NAME" => $nameYmUid ?: "Yandex.Metrika ClientID (_ym_uid)",
                "SORT" => 510,
            ),
            array(
                "CODE" => $codeMap["MRM_FIRST_UTM"],
                "NAME" => $nameFirstUtm ?: "First-touch UTM & Click ID",
                "SORT" => 520,
            ),
            array(
                "CODE" => $codeMap["MRM_LAST_UTM"],
                "NAME" => $nameLastUtm ?: "Last-touch UTM & Click ID",
                "SORT" => 530,
            ),
            array(
                "CODE" => $codeMap["MRM_LANDING"],
                "NAME" => $nameLanding ?: "First-touch Landing Page",
                "SORT" => 540,
            ),
        );
    }

    public static function ensureOrderProperties(array $personTypeIds)
    {
        $report = array(
            "created" => 0,
            "existing" => 0,
            "errors" => array(),
        );

        if (!class_exists("\\Bitrix\\Main\\Loader") || !Loader::includeModule("sale")) {
            $errMsg = Loc::getMessage("KURZEMNEK_MRMVITRINA_ERR_SALE_NOT_INSTALLED");
            $report["errors"][] = $errMsg ?: "Module sale is not installed.";
            return $report;
        }

        $cleanPersonTypes = array();
        foreach ($personTypeIds as $ptId) {
            $id = (int)$ptId;
            if ($id > 0) {
                $cleanPersonTypes[$id] = $id;
            }
        }

        if (empty($cleanPersonTypes)) {
            return $report;
        }

        $groupName = Loc::getMessage("KURZEMNEK_MRMVITRINA_PROP_GROUP_NAME");
        if (!$groupName) {
            $groupName = "MRM Attribution (1C / Bitrix24)";
        }

        $definitions = self::getPropertyDefinitions();

        foreach ($cleanPersonTypes as $personTypeId) {
            $groupId = self::ensurePropertyGroupForPersonType($personTypeId, $groupName, $report);
            if ($groupId <= 0) {
                continue;
            }

            foreach ($definitions as $def) {
                $code = $def["CODE"];
                if ($code === "") {
                    continue;
                }

                if (class_exists("\\Bitrix\\Sale\\Internals\\OrderPropsTable")) {
                    $existing = \Bitrix\Sale\Internals\OrderPropsTable::getList(array(
                        "select" => array("ID"),
                        "filter" => array(
                            "=PERSON_TYPE_ID" => $personTypeId,
                            "=CODE" => $code,
                        ),
                        "limit" => 1,
                    ))->fetch();

                    if ($existing && (int)$existing["ID"] > 0) {
                        $report["existing"]++;
                        continue;
                    }

                    $fields = array(
                        "PERSON_TYPE_ID" => $personTypeId,
                        "NAME" => $def["NAME"],
                        "TYPE" => "STRING",
                        "REQUIRED" => "N",
                        "DEFAULT_VALUE" => "",
                        "SORT" => (int)$def["SORT"],
                        "USER_PROPS" => "N",
                        "IS_LOCATION" => "N",
                        "PROPS_GROUP_ID" => $groupId,
                        "DESCRIPTION" => "",
                        "IS_EMAIL" => "N",
                        "IS_PROFILE_NAME" => "N",
                        "IS_PAYER" => "N",
                        "IS_LOCATION4TAX" => "N",
                        "IS_FILTERED" => "Y",
                        "CODE" => $code,
                        "IS_ZIP" => "N",
                        "IS_PHONE" => "N",
                        "IS_ADDRESS" => "N",
                        "ACTIVE" => "Y",
                        "UTIL" => "Y",
                        "INPUT_FIELD_LOCATION" => 0,
                        "MULTIPLE" => "N",
                        "ENTITY_REGISTRY_TYPE" => "ORDER",
                    );

                    $addRes = \Bitrix\Sale\Internals\OrderPropsTable::add($fields);
                    if ($addRes->isSuccess()) {
                        $report["created"]++;
                    } else {
                        $report["errors"] = array_merge($report["errors"], $addRes->getErrorMessages());
                    }
                } elseif (class_exists("\\CSaleOrderProps")) {
                    $dbExisting = \CSaleOrderProps::GetList(
                        array(),
                        array("PERSON_TYPE_ID" => $personTypeId, "CODE" => $code)
                    );
                    if ($dbExisting && $dbExisting->Fetch()) {
                        $report["existing"]++;
                        continue;
                    }
                    $newId = \CSaleOrderProps::Add(array(
                        "PERSON_TYPE_ID" => $personTypeId,
                        "NAME" => $def["NAME"],
                        "TYPE" => "STRING",
                        "REQUIED" => "N",
                        "DEFAULT_VALUE" => "",
                        "SORT" => (int)$def["SORT"],
                        "USER_PROPS" => "N",
                        "IS_LOCATION" => "N",
                        "PROPS_GROUP_ID" => $groupId,
                        "IS_EMAIL" => "N",
                        "IS_PROFILE_NAME" => "N",
                        "IS_PAYER" => "N",
                        "IS_LOCATION4TAX" => "N",
                        "IS_FILTERED" => "Y",
                        "CODE" => $code,
                        "ACTIVE" => "Y",
                        "UTIL" => "Y",
                    ));
                    if ($newId) {
                        $report["created"]++;
                    }
                }
            }
        }

        return $report;
    }

    protected static function ensurePropertyGroupForPersonType($personTypeId, $groupName, array &$report)
    {
        if (class_exists("\\Bitrix\\Sale\\Internals\\OrderPropsGroupTable")) {
            $existing = \Bitrix\Sale\Internals\OrderPropsGroupTable::getList(array(
                "select" => array("ID"),
                "filter" => array(
                    "=PERSON_TYPE_ID" => $personTypeId,
                    "=NAME" => $groupName,
                ),
                "limit" => 1,
            ))->fetch();

            if ($existing && (int)$existing["ID"] > 0) {
                return (int)$existing["ID"];
            }

            $res = \Bitrix\Sale\Internals\OrderPropsGroupTable::add(array(
                "PERSON_TYPE_ID" => $personTypeId,
                "NAME" => $groupName,
                "SORT" => 500,
            ));

            if ($res->isSuccess()) {
                return (int)$res->getId();
            }

            $report["errors"] = array_merge($report["errors"], $res->getErrorMessages());
            return 0;
        }

        if (class_exists("\\CSaleOrderPropsGroup")) {
            $dbGrp = \CSaleOrderPropsGroup::GetList(
                array(),
                array("PERSON_TYPE_ID" => $personTypeId, "NAME" => $groupName)
            );
            if ($dbGrp && ($row = $dbGrp->Fetch())) {
                return (int)$row["ID"];
            }
            return (int)\CSaleOrderPropsGroup::Add(array(
                "PERSON_TYPE_ID" => $personTypeId,
                "NAME" => $groupName,
                "SORT" => 500,
            ));
        }

        return 0;
    }
}
