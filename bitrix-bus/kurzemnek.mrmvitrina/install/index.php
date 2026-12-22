<?php

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\EventManager;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadMessages(__FILE__);

class kurzemnek_mrmvitrina extends CModule
{
    public $MODULE_ID = "kurzemnek.mrmvitrina";
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME;
    public $MODULE_DESCRIPTION;
    public $PARTNER_NAME;
    public $PARTNER_URI;
    public $MODULE_GROUP_RIGHTS = "Y";

    public function __construct()
    {
        $arModuleVersion = array();
        include __DIR__ . "/version.php";

        if (is_array($arModuleVersion) && isset($arModuleVersion["VERSION"])) {
            $this->MODULE_VERSION = $arModuleVersion["VERSION"];
            $this->MODULE_VERSION_DATE = $arModuleVersion["VERSION_DATE"];
        }

        $this->MODULE_NAME = Loc::getMessage("KURZEMNEK_MRMVITRINA_MODULE_NAME");
        $this->MODULE_DESCRIPTION = Loc::getMessage("KURZEMNEK_MRMVITRINA_MODULE_DESC");
        $this->PARTNER_NAME = Loc::getMessage("KURZEMNEK_MRMVITRINA_PARTNER_NAME");
        $this->PARTNER_URI = "https://kurzemnek.ru";
    }

    public function isD7Supported()
    {
        return CheckVersion(ModuleManager::getVersion("main"), "20.00.00");
    }

    public function InstallDB($installParams = array())
    {
        ModuleManager::registerModule($this->MODULE_ID);
        return true;
    }

    public function UnInstallDB($uninstallParams = array())
    {
        if (empty($uninstallParams["savedata"]) || $uninstallParams["savedata"] !== "Y") {
            Option::delete($this->MODULE_ID);
        }

        ModuleManager::unRegisterModule($this->MODULE_ID);
        return true;
    }

    public function InstallEvents()
    {
        $eventManager = EventManager::getInstance();

        $eventManager->registerEventHandler(
            "main",
            "OnPageStart",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onPageStart"
        );
        $eventManager->registerEventHandler(
            "main",
            "OnProlog",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onProlog"
        );
        $eventManager->registerEventHandler(
            "main",
            "OnEpilog",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onEpilog"
        );
        $eventManager->registerEventHandler(
            "iblock",
            "OnAfterIBlockElementAdd",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onAfterIBlockElementChange"
        );
        $eventManager->registerEventHandler(
            "iblock",
            "OnAfterIBlockElementUpdate",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onAfterIBlockElementChange"
        );
        $eventManager->registerEventHandler(
            "iblock",
            "OnAfterIBlockElementDelete",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onAfterIBlockElementDelete"
        );
        $eventManager->registerEventHandler(
            "sale",
            "OnSaleOrderBeforeSaved",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onSaleOrderBeforeSaved"
        );

        return true;
    }

    public function UnInstallEvents()
    {
        $eventManager = EventManager::getInstance();

        $eventManager->unRegisterEventHandler(
            "main",
            "OnPageStart",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onPageStart"
        );
        $eventManager->unRegisterEventHandler(
            "main",
            "OnProlog",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onProlog"
        );
        $eventManager->unRegisterEventHandler(
            "main",
            "OnEpilog",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onEpilog"
        );
        $eventManager->unRegisterEventHandler(
            "iblock",
            "OnAfterIBlockElementAdd",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onAfterIBlockElementChange"
        );
        $eventManager->unRegisterEventHandler(
            "iblock",
            "OnAfterIBlockElementUpdate",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onAfterIBlockElementChange"
        );
        $eventManager->unRegisterEventHandler(
            "iblock",
            "OnAfterIBlockElementDelete",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onAfterIBlockElementDelete"
        );
        $eventManager->unRegisterEventHandler(
            "sale",
            "OnSaleOrderBeforeSaved",
            $this->MODULE_ID,
            "\\Kurzemnek\\Mrmvitrina\\EventHandlers",
            "onSaleOrderBeforeSaved"
        );

        return true;
    }

    public function InstallFiles($installParams = array())
    {
        $docRoot = Application::getDocumentRoot();
        if (is_dir(__DIR__ . "/js")) {
            CopyDirFiles(
                __DIR__ . "/js",
                $docRoot . "/bitrix/js",
                true,
                true
            );
        }
        return true;
    }

    public function UnInstallFiles()
    {
        if (function_exists("DeleteDirFilesEx")) {
            DeleteDirFilesEx("/bitrix/js/" . $this->MODULE_ID);
        } elseif (function_exists("DeleteDirFiles")) {
            $docRoot = Application::getDocumentRoot();
            DeleteDirFiles(
                __DIR__ . "/js/" . $this->MODULE_ID,
                $docRoot . "/bitrix/js/" . $this->MODULE_ID
            );
        }
        return true;
    }

    public function DoInstall()
    {
        global $APPLICATION;

        if (!$this->isD7Supported()) {
            $APPLICATION->ThrowException(Loc::getMessage("KURZEMNEK_MRMVITRINA_INSTALL_ERROR_D7"));
            return false;
        }

        $this->InstallFiles();
        $this->InstallDB();
        $this->InstallEvents();

        $APPLICATION->IncludeAdminFile(
            Loc::getMessage("KURZEMNEK_MRMVITRINA_INSTALL_TITLE"),
            __DIR__ . "/step.php"
        );
        return true;
    }

    public function DoUninstall()
    {
        global $APPLICATION;

        $request = Application::getInstance()->getContext()->getRequest();
        $step = (int)$request->get("step");

        if ($step < 2) {
            $APPLICATION->IncludeAdminFile(
                Loc::getMessage("KURZEMNEK_MRMVITRINA_UNINSTALL_TITLE"),
                __DIR__ . "/unstep1.php"
            );
        } else {
            $savedata = ($request->get("savedata") === "Y") ? "Y" : "N";
            $this->UnInstallEvents();
            $this->UnInstallFiles();
            $this->UnInstallDB(array("savedata" => $savedata));

            $APPLICATION->IncludeAdminFile(
                Loc::getMessage("KURZEMNEK_MRMVITRINA_UNINSTALL_TITLE"),
                __DIR__ . "/unstep2.php"
            );
        }

        return true;
    }

    public function GetModuleRightList()
    {
        return array(
            "reference_id" => array("D", "R", "W"),
            "reference" => array(
                "[D] " . Loc::getMessage("KURZEMNEK_MRMVITRINA_RIGHT_DENIED"),
                "[R] " . Loc::getMessage("KURZEMNEK_MRMVITRINA_RIGHT_READ"),
                "[W] " . Loc::getMessage("KURZEMNEK_MRMVITRINA_RIGHT_WRITE"),
            ),
        );
    }
}
