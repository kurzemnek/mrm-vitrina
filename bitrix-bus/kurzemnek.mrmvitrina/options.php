<?php

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Kurzemnek\Mrmvitrina\AttributionManager;
use Kurzemnek\Mrmvitrina\LlmsGenerator;

$module_id = "kurzemnek.mrmvitrina";

global $APPLICATION;
$POST_RIGHT = $APPLICATION->GetGroupRight($module_id);
if ($POST_RIGHT < "R") {
    return;
}

Loc::loadMessages($_SERVER["DOCUMENT_ROOT"] . BX_ROOT . "/modules/main/options.php");
Loc::loadMessages(__FILE__);

Loader::includeModule($module_id);

$request = Application::getInstance()->getContext()->getRequest();
$hasIblock = Loader::includeModule("iblock");
$hasSale = Loader::includeModule("sale");

$availableIblocks = array();
if ($hasIblock && class_exists("\\CIBlock")) {
    $dbIb = \CIBlock::GetList(
        array("IBLOCK_TYPE_ID" => "ASC", "SORT" => "ASC", "ID" => "ASC"),
        array("ACTIVE" => "Y", "CHECK_PERMISSIONS" => "Y", "MIN_PERMISSION" => "R")
    );
    while ($arIb = $dbIb->Fetch()) {
        $ibId = (int)$arIb["ID"];
        $availableIblocks[$ibId] = "[" . $ibId . "] " . (string)$arIb["NAME"] . " (" . (string)$arIb["IBLOCK_TYPE_ID"] . ")";
    }
}

$personTypes = array();
if ($hasSale) {
    if (class_exists("\\Bitrix\\Sale\\Internals\\PersonTypeTable")) {
        $ptRes = \Bitrix\Sale\Internals\PersonTypeTable::getList(array(
            "select" => array("ID", "NAME", "LID"),
            "filter" => array("=ACTIVE" => "Y"),
            "order" => array("SORT" => "ASC", "ID" => "ASC"),
        ));
        while ($pt = $ptRes->fetch()) {
            $ptId = (int)$pt["ID"];
            $personTypes[$ptId] = "[" . $ptId . "] " . (string)$pt["NAME"] . " (" . (string)$pt["LID"] . ")";
        }
    } elseif (class_exists("\\CSalePersonType")) {
        $dbPt = \CSalePersonType::GetList(array("SORT" => "ASC", "ID" => "ASC"), array("ACTIVE" => "Y"));
        while ($pt = $dbPt->Fetch()) {
            $ptId = (int)$pt["ID"];
            $personTypes[$ptId] = "[" . $ptId . "] " . (string)$pt["NAME"] . " (" . (string)$pt["LID"] . ")";
        }
    }
}

$adminNote = "";
$adminError = "";

if ($request->isPost() && $POST_RIGHT >= "W" && check_bitrix_sessid()) {
    if ($request->getPost("RestoreDefaults") !== null) {
        Option::delete($module_id);
        LlmsGenerator::clearCache();
        $adminNote = Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_NOTE_RESTORED");
    } elseif ($request->getPost("clear_llms_cache") !== null) {
        LlmsGenerator::clearCache();
        $adminNote = Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_NOTE_CACHE_CLEARED");
    } elseif ($request->getPost("create_order_props") !== null) {
        $selectedPt = $request->getPost("mrm_person_types");
        $ptIds = is_array($selectedPt) ? $selectedPt : array_keys($personTypes);
        if (empty($ptIds)) {
            $adminError = Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_ERR_NO_PERSON_TYPES");
        } else {
            $propCodeFields = array(
                "prop_code_yclid" => "MRM_YCLID",
                "prop_code_ym_uid" => "MRM_YM_UID",
                "prop_code_first_utm" => "MRM_FIRST_UTM",
                "prop_code_last_utm" => "MRM_LAST_UTM",
                "prop_code_landing" => "MRM_LANDING",
            );
            foreach ($propCodeFields as $optKey => $defCode) {
                $postedCode = preg_replace("/[^A-Z0-9_]/i", "", (string)$request->getPost($optKey));
                Option::set($module_id, $optKey, $postedCode !== "" ? strtoupper($postedCode) : $defCode);
            }

            $report = AttributionManager::ensureOrderProperties($ptIds);
            if (!empty($report["errors"])) {
                $adminError = implode("; ", $report["errors"]);
            } else {
                $adminNote = str_replace(
                    array("#CREATED#", "#EXISTING#"),
                    array((string)(int)$report["created"], (string)(int)$report["existing"]),
                    (string)Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_NOTE_PROPS_CREATED")
                );
            }
        }
    } elseif ($request->getPost("Update") !== null || $request->getPost("Apply") !== null) {
        $checkboxKeys = array(
            "enabled",
            "llms_enabled",
            "llms_full_enabled",
            "jsonld_enabled",
            "attr_enabled",
            "attr_overwrite_props",
        );
        foreach ($checkboxKeys as $cbKey) {
            Option::set($module_id, $cbKey, $request->getPost($cbKey) === "Y" ? "Y" : "N");
        }

        $postedIblocks = $request->getPost("llms_iblock_ids");
        $cleanIbIds = array();
        if (is_array($postedIblocks)) {
            foreach ($postedIblocks as $rawIb) {
                $ibId = (int)$rawIb;
                if ($ibId > 0) {
                    $cleanIbIds[$ibId] = $ibId;
                }
            }
        }
        Option::set($module_id, "llms_iblock_ids", implode(",", $cleanIbIds));

        $maxItems = max(10, min(2000, (int)$request->getPost("llms_max_items")));
        $fullMaxItems = max(10, min(50000, (int)$request->getPost("llms_full_max_items")));
        $cacheTtl = max(0, min(604800, (int)$request->getPost("llms_cache_ttl")));
        Option::set($module_id, "llms_max_items", (string)$maxItems);
        Option::set($module_id, "llms_full_max_items", (string)$fullMaxItems);
        Option::set($module_id, "llms_cache_ttl", (string)$cacheTtl);

        $textKeys = array(
            "org_name" => 200,
            "org_description" => 500,
            "org_phone" => 80,
            "org_email" => 120,
            "org_address" => 250,
            "org_logo" => 250,
            "jsonld_search_url" => 250,
        );
        foreach ($textKeys as $tKey => $maxLen) {
            $rawVal = trim((string)$request->getPost($tKey));
            $rawVal = strip_tags($rawVal);
            if (strlen($rawVal) > $maxLen) {
                $rawVal = substr($rawVal, 0, $maxLen);
            }
            Option::set($module_id, $tKey, $rawVal);
        }

        $propCodeFields = array(
            "prop_code_yclid" => "MRM_YCLID",
            "prop_code_ym_uid" => "MRM_YM_UID",
            "prop_code_first_utm" => "MRM_FIRST_UTM",
            "prop_code_last_utm" => "MRM_LAST_UTM",
            "prop_code_landing" => "MRM_LANDING",
        );
        foreach ($propCodeFields as $optKey => $defCode) {
            $postedCode = preg_replace("/[^A-Z0-9_]/i", "", (string)$request->getPost($optKey));
            Option::set($module_id, $optKey, $postedCode !== "" ? strtoupper($postedCode) : $defCode);
        }

        LlmsGenerator::clearCache();
        $adminNote = Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_NOTE_SAVED");
    }
}

if ($adminNote !== "") {
    echo CAdminMessage::ShowNote($adminNote);
}
if ($adminError !== "") {
    echo CAdminMessage::ShowMessage(array("MESSAGE" => $adminError, "TYPE" => "ERROR"));
}

$aTabs = array(
    array(
        "DIV" => "edit1",
        "TAB" => Loc::getMessage("KURZEMNEK_MRMVITRINA_TAB_LLMS"),
        "TITLE" => Loc::getMessage("KURZEMNEK_MRMVITRINA_TAB_LLMS_TITLE"),
    ),
    array(
        "DIV" => "edit2",
        "TAB" => Loc::getMessage("KURZEMNEK_MRMVITRINA_TAB_JSONLD"),
        "TITLE" => Loc::getMessage("KURZEMNEK_MRMVITRINA_TAB_JSONLD_TITLE"),
    ),
    array(
        "DIV" => "edit3",
        "TAB" => Loc::getMessage("KURZEMNEK_MRMVITRINA_TAB_ATTR"),
        "TITLE" => Loc::getMessage("KURZEMNEK_MRMVITRINA_TAB_ATTR_TITLE"),
    ),
    array(
        "DIV" => "edit4",
        "TAB" => Loc::getMessage("MAIN_TAB_RIGHTS"),
        "TITLE" => Loc::getMessage("MAIN_TAB_TITLE_RIGHTS"),
    ),
);

$tabControl = new CAdminTabControl("tabControl", $aTabs);

$selectedIblocks = array();
$rawSelectedIb = (string)Option::get($module_id, "llms_iblock_ids", "");
if ($rawSelectedIb !== "") {
    foreach (explode(",", $rawSelectedIb) as $part) {
        $id = (int)trim($part);
        if ($id > 0) {
            $selectedIblocks[$id] = true;
        }
    }
}

$formAction = $APPLICATION->GetCurPage() . "?mid=" . urlencode($module_id) . "&lang=" . urlencode(LANGUAGE_ID);

$tabControl->Begin();
?>
<form method="post" action="<?= htmlspecialcharsbx($formAction) ?>">
    <?= bitrix_sessid_post() ?>

    <?php $tabControl->BeginNextTab(); ?>
    <tr>
        <td width="40%">
            <label for="mrm_enabled"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_ENABLED")) ?>:</label>
        </td>
        <td width="60%">
            <input type="checkbox" id="mrm_enabled" name="enabled" value="Y"
                <?= Option::get($module_id, "enabled", "Y") === "Y" ? "checked" : "" ?>>
        </td>
    </tr>
    <tr class="heading">
        <td colspan="2"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_HDR_LLMS")) ?></td>
    </tr>
    <tr>
        <td>
            <label for="mrm_llms_enabled"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_LLMS_ENABLED")) ?>:</label>
        </td>
        <td>
            <input type="checkbox" id="mrm_llms_enabled" name="llms_enabled" value="Y"
                <?= Option::get($module_id, "llms_enabled", "Y") === "Y" ? "checked" : "" ?>>
        </td>
    </tr>
    <tr>
        <td>
            <label for="mrm_llms_full_enabled"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_LLMS_FULL_ENABLED")) ?>:</label>
        </td>
        <td>
            <input type="checkbox" id="mrm_llms_full_enabled" name="llms_full_enabled" value="Y"
                <?= Option::get($module_id, "llms_full_enabled", "Y") === "Y" ? "checked" : "" ?>>
        </td>
    </tr>
    <tr>
        <td class="adm-detail-valign-top">
            <label for="mrm_llms_iblock_ids"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_IBLOCKS")) ?>:</label>
        </td>
        <td>
            <?php if (!empty($availableIblocks)): ?>
                <select id="mrm_llms_iblock_ids" name="llms_iblock_ids[]" multiple size="6">
                    <?php foreach ($availableIblocks as $ibId => $ibLabel): ?>
                        <option value="<?= (int)$ibId ?>" <?= isset($selectedIblocks[$ibId]) ? "selected" : "" ?>>
                            <?= htmlspecialcharsbx($ibLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <br><small><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_IBLOCKS_HINT")) ?></small>
            <?php else: ?>
                <span><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_NO_IBLOCKS")) ?></span>
            <?php endif; ?>
        </td>
    </tr>
    <tr>
        <td>
            <label for="mrm_llms_max_items"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_LLMS_MAX_ITEMS")) ?>:</label>
        </td>
        <td>
            <input type="number" id="mrm_llms_max_items" name="llms_max_items" min="10" max="2000"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "llms_max_items", "250")) ?>">
        </td>
    </tr>
    <tr>
        <td>
            <label for="mrm_llms_full_max_items"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_LLMS_FULL_MAX_ITEMS")) ?>:</label>
        </td>
        <td>
            <input type="number" id="mrm_llms_full_max_items" name="llms_full_max_items" min="10" max="50000"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "llms_full_max_items", "5000")) ?>">
        </td>
    </tr>
    <tr>
        <td>
            <label for="mrm_llms_cache_ttl"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_CACHE_TTL")) ?>:</label>
        </td>
        <td>
            <input type="number" id="mrm_llms_cache_ttl" name="llms_cache_ttl" min="0" max="604800"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "llms_cache_ttl", "3600")) ?>">
            &nbsp;
            <input type="submit" name="clear_llms_cache"
                value="<?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_BTN_CLEAR_CACHE")) ?>"
                <?= $POST_RIGHT < "W" ? "disabled" : "" ?>>
        </td>
    </tr>

    <?php $tabControl->BeginNextTab(); ?>
    <tr>
        <td width="40%">
            <label for="mrm_jsonld_enabled"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_JSONLD_ENABLED")) ?>:</label>
        </td>
        <td width="60%">
            <input type="checkbox" id="mrm_jsonld_enabled" name="jsonld_enabled" value="Y"
                <?= Option::get($module_id, "jsonld_enabled", "Y") === "Y" ? "checked" : "" ?>>
        </td>
    </tr>
    <tr class="heading">
        <td colspan="2"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_HDR_ORG")) ?></td>
    </tr>
    <tr>
        <td>
            <label for="mrm_org_name"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_ORG_NAME")) ?>:</label>
        </td>
        <td>
            <input type="text" id="mrm_org_name" name="org_name" size="45"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "org_name", "")) ?>">
        </td>
    </tr>
    <tr>
        <td class="adm-detail-valign-top">
            <label for="mrm_org_description"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_ORG_DESC")) ?>:</label>
        </td>
        <td>
            <textarea id="mrm_org_description" name="org_description" rows="3" cols="45"><?= htmlspecialcharsbx(Option::get($module_id, "org_description", "")) ?></textarea>
        </td>
    </tr>
    <tr>
        <td>
            <label for="mrm_org_phone"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_ORG_PHONE")) ?>:</label>
        </td>
        <td>
            <input type="text" id="mrm_org_phone" name="org_phone" size="30"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "org_phone", "")) ?>">
        </td>
    </tr>
    <tr>
        <td>
            <label for="mrm_org_email"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_ORG_EMAIL")) ?>:</label>
        </td>
        <td>
            <input type="text" id="mrm_org_email" name="org_email" size="30"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "org_email", "")) ?>">
        </td>
    </tr>
    <tr>
        <td>
            <label for="mrm_org_address"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_ORG_ADDRESS")) ?>:</label>
        </td>
        <td>
            <input type="text" id="mrm_org_address" name="org_address" size="45"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "org_address", "")) ?>">
        </td>
    </tr>
    <tr>
        <td>
            <label for="mrm_org_logo"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_ORG_LOGO")) ?>:</label>
        </td>
        <td>
            <input type="text" id="mrm_org_logo" name="org_logo" size="45"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "org_logo", "")) ?>">
        </td>
    </tr>
    <tr>
        <td>
            <label for="mrm_jsonld_search_url"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_SEARCH_URL")) ?>:</label>
        </td>
        <td>
            <input type="text" id="mrm_jsonld_search_url" name="jsonld_search_url" size="45"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "jsonld_search_url", "/catalog/?q={search_term_string}")) ?>">
        </td>
    </tr>

    <?php $tabControl->BeginNextTab(); ?>
    <tr>
        <td width="40%">
            <label for="mrm_attr_enabled"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_ATTR_ENABLED")) ?>:</label>
        </td>
        <td width="60%">
            <input type="checkbox" id="mrm_attr_enabled" name="attr_enabled" value="Y"
                <?= Option::get($module_id, "attr_enabled", "Y") === "Y" ? "checked" : "" ?>>
        </td>
    </tr>
    <tr>
        <td>
            <label for="mrm_attr_overwrite"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_ATTR_OVERWRITE")) ?>:</label>
        </td>
        <td>
            <input type="checkbox" id="mrm_attr_overwrite" name="attr_overwrite_props" value="Y"
                <?= Option::get($module_id, "attr_overwrite_props", "N") === "Y" ? "checked" : "" ?>>
        </td>
    </tr>
    <tr class="heading">
        <td colspan="2"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_HDR_PROP_CODES")) ?></td>
    </tr>
    <tr>
        <td><label for="mrm_prop_yclid"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_PROP_YCLID")) ?>:</label></td>
        <td>
            <input type="text" id="mrm_prop_yclid" name="prop_code_yclid" size="25"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "prop_code_yclid", "MRM_YCLID")) ?>">
        </td>
    </tr>
    <tr>
        <td><label for="mrm_prop_ym_uid"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_PROP_YM_UID")) ?>:</label></td>
        <td>
            <input type="text" id="mrm_prop_ym_uid" name="prop_code_ym_uid" size="25"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "prop_code_ym_uid", "MRM_YM_UID")) ?>">
        </td>
    </tr>
    <tr>
        <td><label for="mrm_prop_first_utm"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_PROP_FIRST_UTM")) ?>:</label></td>
        <td>
            <input type="text" id="mrm_prop_first_utm" name="prop_code_first_utm" size="25"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "prop_code_first_utm", "MRM_FIRST_UTM")) ?>">
        </td>
    </tr>
    <tr>
        <td><label for="mrm_prop_last_utm"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_PROP_LAST_UTM")) ?>:</label></td>
        <td>
            <input type="text" id="mrm_prop_last_utm" name="prop_code_last_utm" size="25"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "prop_code_last_utm", "MRM_LAST_UTM")) ?>">
        </td>
    </tr>
    <tr>
        <td><label for="mrm_prop_landing"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_PROP_LANDING")) ?>:</label></td>
        <td>
            <input type="text" id="mrm_prop_landing" name="prop_code_landing" size="25"
                value="<?= htmlspecialcharsbx(Option::get($module_id, "prop_code_landing", "MRM_LANDING")) ?>">
        </td>
    </tr>
    <tr class="heading">
        <td colspan="2"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_HDR_AUTO_PROPS")) ?></td>
    </tr>
    <tr>
        <td class="adm-detail-valign-top">
            <?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_PERSON_TYPES")) ?>:
        </td>
        <td>
            <?php if ($hasSale && !empty($personTypes)): ?>
                <?php foreach ($personTypes as $ptId => $ptLabel): ?>
                    <div style="margin-bottom:4px;">
                        <label>
                            <input type="checkbox" name="mrm_person_types[]" value="<?= (int)$ptId ?>" checked>
                            <?= htmlspecialcharsbx($ptLabel) ?>
                        </label>
                    </div>
                <?php endforeach; ?>
                <div style="margin-top:8px;">
                    <input type="submit" name="create_order_props" class="adm-btn-save"
                        value="<?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_BTN_CREATE_PROPS")) ?>"
                        <?= $POST_RIGHT < "W" ? "disabled" : "" ?>>
                </div>
                <p><small><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_AUTO_PROPS_HINT")) ?></small></p>
            <?php else: ?>
                <span><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_OPT_SALE_UNAVAILABLE")) ?></span>
            <?php endif; ?>
        </td>
    </tr>

    <?php $tabControl->BeginNextTab(); ?>
    <?php
    $rightsFile = $_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/admin/group_rights.php";
    if (is_file($rightsFile)) {
        require_once $rightsFile;
    }
    ?>

    <?php $tabControl->Buttons(); ?>
    <input type="submit" name="Update"
        value="<?= htmlspecialcharsbx(Loc::getMessage("MAIN_SAVE")) ?>"
        title="<?= htmlspecialcharsbx(Loc::getMessage("MAIN_OPT_SAVE_TITLE")) ?>"
        class="adm-btn-save"
        <?= $POST_RIGHT < "W" ? "disabled" : "" ?>>
    <input type="submit" name="Apply"
        value="<?= htmlspecialcharsbx(Loc::getMessage("MAIN_OPT_APPLY")) ?>"
        title="<?= htmlspecialcharsbx(Loc::getMessage("MAIN_OPT_APPLY_TITLE")) ?>"
        <?= $POST_RIGHT < "W" ? "disabled" : "" ?>>
    <input type="submit" name="RestoreDefaults"
        value="<?= htmlspecialcharsbx(Loc::getMessage("MAIN_RESTORE_DEFAULTS")) ?>"
        title="<?= htmlspecialcharsbx(Loc::getMessage("MAIN_HINT_RESTORE_DEFAULTS")) ?>"
        <?= $POST_RIGHT < "W" ? "disabled" : "" ?>>
    <?php $tabControl->End(); ?>
</form>
