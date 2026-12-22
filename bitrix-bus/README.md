# MRM-Витрина для «1С-Битрикс: Управление сайтом» (`kurzemnek.mrmvitrina` v1.0.0)

Бесплатный (`0 руб.`) модуль на ядре **D7** для всех актуальных редакций **«1С-Битрикс: Управление сайтом»** (*Старт, Стандарт, Малый бизнес, Бизнес*).

- **Код модуля в Marketplace:** `kurzemnek.mrmvitrina`
- **Разработчик:** ИП Курземнек В.В. (`PARTNER_URI = https://kurzemnek.ru`, Partner ID `29414896`)
- **Документация:** `https://kurzemnek.ru/tools/vitrina`
- **Приватность и автономность:** `0` внешних сетевых запросов, `0` утечек ПДн (PII).

## Возможности модуля

1. **Автогенерация `/llms.txt` (`< 32 КиБ`, MRM v2.0) и `/llms-full.txt`**
   - Отдаёт актуальную машиночитаемую витрину по адресам `/llms.txt` (жесткий контроль бюджета `< 31 500` байт UTF-8 без разрыва строк и многобайтовых символов) и `/llms-full.txt` через `OnPageStart` с тегированным кешем D7 (`iblock_id_*`) и автосбросом на `OnAfterIBlockElementAdd` / `OnAfterIBlockElementUpdate` / `OnAfterIBlockElementDelete`.
   - Работает как с Торговым каталогом (`Bitrix\Catalog\PriceTable`, `ProductTable`), так и с обычными инфоблоками на редакциях «Старт» и «Стандарт».

2. **Микроразметка `Schema.org JSON-LD` (`@graph`)**
   - Внедряет единый граф `Organization` + `WebSite`, а на детальных карточках товаров — `Product` + `Offer` + `BreadcrumbList` через `Bitrix\Main\Page\Asset::getInstance()->addString(..., true)` с XSS-безопасным экранированием (`JSON_HEX_TAG`).

3. **Склейка первого и последнего `yclid`, `ysclid`, `vkclid`, `_ym_uid` и `UTM` в `Bitrix\Sale\Order` (выгрузка в 1С и Битрикс24)**
   - Легкий first-party скрипт `/bitrix/js/kurzemnek.mrmvitrina/attribution.js` (`< 3 КиБ`, 0 внешних запросов) сохраняет первое и последнее рекламное касание в first-party cookie `b24_mrm_attr_v1` (90 дней, `SameSite=Lax`).
   - Обработчик `sale:OnSaleOrderBeforeSaved` валидирует и очищает cookie от любых инъекций и ПДн и записывает значения в служебные свойства заказа (`MRM_YCLID`, `MRM_YM_UID`, `MRM_FIRST_UTM`, `MRM_LAST_UTM`, `MRM_LANDING`).
   - В настройках модуля предусмотрена кнопка **создания этих 5 свойств заказа в 1 клик** для выбранных типов плательщиков (`UTIL = Y`) — благодаря этому стандартный обмен **CommerceML** автоматически передает `yclid` и `UTM` напрямую в **1С** и **Битрикс24**.

## Сборка архивов для `partners.1c-bitrix.ru` и автотесты

```bash
# 1. Сборка UTF-8 и Windows-1251 архивов .last_version.tar.gz
bash ./build_packages.sh

# 2. Проверка синтаксиса PHP 8.2 (UTF-8 + CP1251) и запуск 35 assertions через Docker
docker run --rm -v "$(pwd)":/work php:8.2-cli php /work/tests/run_tests.php
```
