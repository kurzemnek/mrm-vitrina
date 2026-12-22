<?php

$MESS["KURZEMNEK_MRMVITRINA_TAB_LLMS"] = "Витрина /llms.txt";
$MESS["KURZEMNEK_MRMVITRINA_TAB_LLMS_TITLE"] = "Общие настройки и генерация /llms.txt и /llms-full.txt (MRM v2.0)";
$MESS["KURZEMNEK_MRMVITRINA_TAB_JSONLD"] = "Schema.org JSON-LD";
$MESS["KURZEMNEK_MRMVITRINA_TAB_JSONLD_TITLE"] = "Микроразметка Organization, WebSite, Product и BreadcrumbList";
$MESS["KURZEMNEK_MRMVITRINA_TAB_ATTR"] = "Атрибуция заказов";
$MESS["KURZEMNEK_MRMVITRINA_TAB_ATTR_TITLE"] = "Склейка yclid, ysclid, vkclid, _ym_uid и UTM в заказ (выгрузка в 1С и Битрикс24)";

$MESS["KURZEMNEK_MRMVITRINA_OPT_ENABLED"] = "Включить модуль «MRM-Витрина»";
$MESS["KURZEMNEK_MRMVITRINA_HDR_LLMS"] = "Настройки /llms.txt (бюджет < 32 КиБ) и /llms-full.txt";
$MESS["KURZEMNEK_MRMVITRINA_OPT_LLMS_ENABLED"] = "Отдавать индекс /llms.txt";
$MESS["KURZEMNEK_MRMVITRINA_OPT_LLMS_FULL_ENABLED"] = "Отдавать расширенный каталог /llms-full.txt";
$MESS["KURZEMNEK_MRMVITRINA_OPT_IBLOCKS"] = "Инфоблоки витрины / торгового каталога";
$MESS["KURZEMNEK_MRMVITRINA_OPT_IBLOCKS_HINT"] = "Если ничего не выбрано, модуль автоматически определяет активные товарные инфоблоки.";
$MESS["KURZEMNEK_MRMVITRINA_OPT_NO_IBLOCKS"] = "Активные инфоблоки не найдены.";
$MESS["KURZEMNEK_MRMVITRINA_OPT_LLMS_MAX_ITEMS"] = "Максимум позиций для выборки в /llms.txt";
$MESS["KURZEMNEK_MRMVITRINA_OPT_LLMS_FULL_MAX_ITEMS"] = "Максимум позиций в /llms-full.txt";
$MESS["KURZEMNEK_MRMVITRINA_OPT_CACHE_TTL"] = "Время кеширования витрины (сек.)";
$MESS["KURZEMNEK_MRMVITRINA_BTN_CLEAR_CACHE"] = "Сбросить кеш /llms.txt";

$MESS["KURZEMNEK_MRMVITRINA_OPT_JSONLD_ENABLED"] = "Внедрять Schema.org JSON-LD (@graph) в публичной части";
$MESS["KURZEMNEK_MRMVITRINA_HDR_ORG"] = "Данные организации для JSON-LD и заголовка /llms.txt";
$MESS["KURZEMNEK_MRMVITRINA_OPT_ORG_NAME"] = "Название компании или магазина";
$MESS["KURZEMNEK_MRMVITRINA_OPT_ORG_DESC"] = "Краткое описание компании (для /llms.txt и Organization)";
$MESS["KURZEMNEK_MRMVITRINA_OPT_ORG_PHONE"] = "Публичный телефон компании";
$MESS["KURZEMNEK_MRMVITRINA_OPT_ORG_EMAIL"] = "Публичный e-mail компании";
$MESS["KURZEMNEK_MRMVITRINA_OPT_ORG_ADDRESS"] = "Публичный адрес (город, улица)";
$MESS["KURZEMNEK_MRMVITRINA_OPT_ORG_LOGO"] = "Путь к логотипу (например, /upload/logo.png)";
$MESS["KURZEMNEK_MRMVITRINA_OPT_SEARCH_URL"] = "Шаблон URL поиска по сайту ({search_term_string})";

$MESS["KURZEMNEK_MRMVITRINA_OPT_ATTR_ENABLED"] = "Включить first-party трекинг cookie и запись атрибуции в заказ";
$MESS["KURZEMNEK_MRMVITRINA_OPT_ATTR_OVERWRITE"] = "Перезаписывать непустые свойства заказа при повторном сохранении";
$MESS["KURZEMNEK_MRMVITRINA_HDR_PROP_CODES"] = "Символьные коды свойств заказа (Bitrix\\Sale\\Order)";
$MESS["KURZEMNEK_MRMVITRINA_OPT_PROP_YCLID"] = "Код свойства для Click ID (yclid / ysclid / vkclid / gclid)";
$MESS["KURZEMNEK_MRMVITRINA_OPT_PROP_YM_UID"] = "Код свойства для ClientID Яндекс.Метрики (_ym_uid)";
$MESS["KURZEMNEK_MRMVITRINA_OPT_PROP_FIRST_UTM"] = "Код свойства для первого касания (First UTM + Click ID)";
$MESS["KURZEMNEK_MRMVITRINA_OPT_PROP_LAST_UTM"] = "Код свойства для последнего касания (Last UTM + Click ID)";
$MESS["KURZEMNEK_MRMVITRINA_OPT_PROP_LANDING"] = "Код свойства для страницы входа (Landing URL)";

$MESS["KURZEMNEK_MRMVITRINA_HDR_AUTO_PROPS"] = "Автосоздание свойств заказа (для обмена CommerceML с 1С и Битрикс24)";
$MESS["KURZEMNEK_MRMVITRINA_OPT_PERSON_TYPES"] = "Типы плательщиков";
$MESS["KURZEMNEK_MRMVITRINA_BTN_CREATE_PROPS"] = "Создать свойства заказа для выбранных типов плательщика";
$MESS["KURZEMNEK_MRMVITRINA_OPT_AUTO_PROPS_HINT"] = "Создаются служебные строковые свойства (UTIL = Y): они не отображаются покупателю в форме оформления заказа, видны менеджеру в карточке заказа и автоматически передаются стандартным обменом CommerceML в 1С и Битрикс24.";
$MESS["KURZEMNEK_MRMVITRINA_OPT_SALE_UNAVAILABLE"] = "Модуль Интернет-магазина (sale) не установлен в текущей редакции (актуально для редакций Малый бизнес и Бизнес).";

$MESS["KURZEMNEK_MRMVITRINA_OPT_NOTE_SAVED"] = "Настройки сохранены, кеш /llms.txt обновлен.";
$MESS["KURZEMNEK_MRMVITRINA_OPT_NOTE_RESTORED"] = "Восстановлены настройки по умолчанию.";
$MESS["KURZEMNEK_MRMVITRINA_OPT_NOTE_CACHE_CLEARED"] = "Кеш /llms.txt и /llms-full.txt успешно очищен.";
$MESS["KURZEMNEK_MRMVITRINA_OPT_NOTE_PROPS_CREATED"] = "Готово! Создано новых свойств заказа: #CREATED#, уже существовало: #EXISTING#.";
$MESS["KURZEMNEK_MRMVITRINA_OPT_ERR_NO_PERSON_TYPES"] = "Выберите хотя бы один активный тип плательщика.";
