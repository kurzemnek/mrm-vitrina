<?php

use Bitrix\Main\Localization\Loc;

if (!check_bitrix_sessid()) {
    return;
}

Loc::loadMessages(__FILE__);

global $APPLICATION;
?>
<form action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>">
    <?= bitrix_sessid_post() ?>
    <input type="hidden" name="lang" value="<?= htmlspecialcharsbx(LANGUAGE_ID) ?>">
    <input type="hidden" name="id" value="kurzemnek.mrmvitrina">
    <input type="hidden" name="uninstall" value="Y">
    <input type="hidden" name="step" value="2">
    <?php echo CAdminMessage::ShowMessage(Loc::getMessage("MOD_UNINST_WARN")); ?>
    <p><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_UNSTEP_ORDERS_SAFE")) ?></p>
    <p>
        <input type="checkbox" name="savedata" id="savedata" value="Y" checked>
        <label for="savedata"><?= htmlspecialcharsbx(Loc::getMessage("KURZEMNEK_MRMVITRINA_UNSTEP_SAVE_OPTIONS")) ?></label>
    </p>
    <input type="submit" name="inst" value="<?= htmlspecialcharsbx(Loc::getMessage("MOD_UNINST_DEL")) ?>">
</form>
