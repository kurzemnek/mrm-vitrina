# MRM-Витрина для Webasyst / Shop-Script (`mrmvitrina` v1.0.0)

Официальный плагин для **Shop-Script** (`wa-apps/shop/plugins/mrmvitrina/`), объединяющий машиночитаемую витрину стандарта MRM v2.0 (`/llms.txt`, `/llms-full.txt`, микроразметку Schema.org `@graph`) и first-party сквозную атрибуцию рекламных кликов (`yclid`, `ysclid`, `vkclid`, `_ym_uid`, `UTM`) прямо в параметры заказа Shop-Script.

## Возможности

1. **`/llms.txt` (`< 32 КБ`) и `/llms-full.txt` на лету**
   Автоматически формирует индекс опубликованных категорий и товаров в наличии (`shopCategoryModel`, `shopProductsCollection`) по маршрутам витрины без внешних запросов и сторонних сервисов.
2. **Товарная разметка Schema.org JSON-LD (`@graph`)**
   Выводит связанные узлы `Organization` + `Product` + `Offer` в `<head>` страниц магазина с нормализацией валюты (`RUR` → `RUB`), актуальным статусом наличия и защитой от XSS.
3. **Запись первого `yclid` / `ClientID` / `UTM` в параметры заказа (`shopOrderParamsModel`)**
   Легкий first-party скрипт `js/attribution.js` (`< 3 КБ`, 0 внешних вызовов) сохраняет первый и последний источник трафика в cookie `wa_mrm_attr_v1` (90 дней, `SameSite=Lax`). При оформлении заказа хук `order_action.create` валидирует данные и записывает поля в карточку заказа без затирания стандартных параметров Shop-Script:
   - `mrm_yclid` — первый `yclid` Яндекс Директа (с фолбэком на последний клик);
   - `mrm_ysclid` — `ysclid` органического поиска Яндекса;
   - `mrm_vkclid` — идентификатор клика VK Рекламы;
   - `mrm_ym_uid` — `ClientID` Яндекс Метрики (`_ym_uid`) для офлайн-конверсий;
   - `mrm_first_utm` — UTM-метки первого касания;
   - `mrm_last_utm` — UTM-метки последнего касания;
   - `mrm_landing` — посадочная страница первого визита.

Все параметры отображаются штатно в карточке заказа Shop-Script и передаются при обмене с CRM (RetailCRM, Битрикс24, amoCRM) и 1С (CommerceML).

## Установка

1. Распакуйте архив `webasyst/dist/mrmvitrina-1.0.0.zip` в каталог `wa-apps/shop/plugins/` вашей установки Webasyst (итоговый путь: `wa-apps/shop/plugins/mrmvitrina/`).
2. Откройте `wa-config/apps/shop/plugins.php` и убедитесь, что плагин активирован:
   ```php
   'mrmvitrina' => true,
   ```
   *(либо включите плагин в разделе «Магазин → Плагины»).*
3. Сбросьте кеш маршрутизации в приложении «Инсталлер → Настройки → Очистить кеш» и проверьте доступность `https://ваш-магазин.ru/llms.txt`.
