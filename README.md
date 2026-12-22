# MRM-Витрина (`mrm-vitrina` v1.0.0)

**Машиночитаемая товарная витрина (`/llms.txt` + Schema.org `@graph` JSON-LD) и first-party сквозная атрибуция заказов (`YCLID` / `ClientID` / `UTM`) для электронной коммерции.**

Монорепозиторий и zero-dependency CLI/SDK пакет [экосистемы Машиночитаемого маркетинга (MRM)](https://kurzemnek.ru/method), объединяющий готовые нативные модули для **4 главных CMS российского e-commerce** и универсальный компилятор каталогов **Яндекс Маркет YML/XML → `/llms.txt` (`< 32 КБ`)**.

- Официальная страница инструмента: [https://kurzemnek.ru/tools/vitrina](https://kurzemnek.ru/tools/vitrina)
- Лицензия: **MIT** | Зависимости (`dependencies`): **0** | Среда Node.js: **>= 18.0.0** | Внешние сетевые вызовы на витрине: **0**

---

## Зачем магазину «MRM-Витрина»

1. **Видимость каталога для ИИ-поиска и торговых агентов (`/llms.txt` + `/llms-full.txt`)**
   Нейросетевые поисковики и шопинг-агенты плохо читают тяжелые клиентские витрины с фильтрами и трекинговым шумом. «MRM-Витрина» формирует детерминированный паспорт магазина `/llms.txt` строго **младше 32 КБ** (с равномерным покрытием всех категорий в наличии и чистыми каноническими URL) и полную спецификацию `/llms-full.txt` для RAG-индексации.
2. **Связанный граф Schema.org JSON-LD (`Organization` + `Product` + `Offer`)**
   Единая валидная микроразметка `@graph` с нормализацией валют (`RUR` → `RUB`), характеристиками товара (`PropertyValue`), брендом и актуальным статусом наличия (`InStock` / `OutOfStock`).
3. **First-party склейка первого `yclid` / `_ym_uid` / `UTM` прямо в заказ CMS и CRM/1С**
   Браузеры режут сторонние куки, а ретаргетинг перезаписывает источник первого клика. Легкий first-party скрипт (`< 3.5 КБ`, **0 внешних вызовов**, полное соответствие 152-ФЗ без передачи ПДн третьим лицам) сохраняет первый и последний рекламный визит (`yclid`, `ysclid`, `vkclid`, `rb_clickid`, `gclid`, `_ym_uid`, `utm_*`, `landing`) в first-party cookie на 90 дней и записывает их в штатные поля заказа вашей CMS — откуда они автоматически уходят в RetailCRM, Битрикс24, amoCRM, МойСклад и 1С.

---

## Платформы в монорепозитории (4 CMS + универсальный YML)

| Платформа / Каталог | Расположение в репо | Что входит в поставку |
| --- | --- | --- |
| **1. WordPress / WooCommerce** | `wordpress/` | Нативный плагин для WordPress.org / WooCommerce: маршруты `/llms.txt` и `/llms-full.txt`, товарный `@graph` JSON-LD и запись `mrm_*` атрибуции в мета-поля заказа WooCommerce (HPOS-совместимо). |
| **2. 1С-Битрикс: Управление сайтом (БУС)** | `bitrix-bus/` | Модуль маркетплейса **`kurzemnek.mrmvitrina`**: генерация `/llms.txt` по инфоблокам торгового каталога, JSON-LD разметка карточек и запись первого `yclid` / `_ym_uid` / `UTM` в свойства заказа `Bitrix\Sale\Order` для обмена с 1С и Битрикс24. |
| **3. Webasyst / Shop-Script** | `webasyst/` | Официальный плагин **`mrmvitrina`** (`wa-apps/shop/plugins/mrmvitrina/`, архив `webasyst/dist/mrmvitrina-1.0.0.zip`): контроллеры `/llms.txt` и `/llms-full.txt`, хук `frontend_head` (JSON-LD + `js/attribution.js`) и `order_action.create` (`shopOrderParamsModel`). |
| **4. InSales + Универсальный YML/XML** | `insales/`, `src/`, `bin/` | Пакет `npmjs.com/package/mrm-vitrina`: коннектор `insales/insales-scripttag.js` для полей заказа InSales (`order[fields_values_attributes]` и `Cart`, готов для `apps.insales.ru`) + CLI-компилятор любого фида Яндекс Маркета YML (`InSales`, `Tilda`, `CS-Cart`, `OpenCart`, `МойСклад`). |

---

## Быстрый старт (CLI `npx mrm-vitrina` и Node.js SDK)

### 1. Компиляция любого YML-фида в `/llms.txt`, `/llms-full.txt` и `product-schema.json`

Каждый российский интернет-магазин умеет выгружать каталог в формат Яндекс Маркета (`<yml_catalog><shop>...`). Скомпилируйте его одной командой без установки зависимостей:

```bash
# Из локального файла выгрузки YML (UTF-8 или Windows-1251):
npx mrm-vitrina yml ./catalog.yml --out ./public

# Или напрямую по HTTPS-ссылке магазина (встроена защита от XXE и SSRF + IP-pinning):
npx mrm-vitrina yml https://shop.example.ru/marketplace/feed.yml --out ./public
```

На выходе в `./public` создаются три детерминированных файла:
- `llms.txt` — строго `< 31 500` байт UTF-8 (`< 32 KiB`), сводка магазина, категории и ключевые товары в наличии с равномерным покрытием рубрик;
- `llms-full.txt` — полная товарная спецификация для RAG и ИИ-ассистентов;
- `product-schema.json` — готовые графы Schema.org (`Organization` + `Product` + `Offer`).

### 2. Генерация first-party сниппета атрибуции (HTML-формы и InSales)

```bash
# Универсальный минифицированный <script> для любых форм (Tilda, CS-Cart, OpenCart, кастомный фронт):
npx mrm-vitrina snippet

# Готовый сниппет для InSales Checkout с привязкой к ID дополнительных полей заказа:
npx mrm-vitrina snippet --insales --fields mrm_yclid=10451,mrm_ym_uid=10452,mrm_first_utm=10453

# Запись минифицированного бандла mrm-vitrina-attr.min.js на диск:
npx mrm-vitrina snippet --out ./public/js/mrm-vitrina-attr.min.js
```

### 3. Программное использование (ESM API)

```js
import {
  parseYml,
  compileLlmsTxt,
  compileLlmsFullTxt,
  buildProductJsonLd,
} from 'mrm-vitrina';
import fs from 'node:fs';

const catalog = parseYml(fs.readFileSync('./feed.yml'));
const llmsTxt = compileLlmsTxt(catalog); // Строго < 31 500 байт UTF-8
const fullTxt = compileLlmsFullTxt(catalog);
const firstOfferJsonLd = buildProductJsonLd(catalog.offers[0], catalog.shop);
```

---

## Архитектура безопасности

- **Ноль внешних зависимостей (`"dependencies": {}`):** минимальная поверхность атаки в цепочке поставок (`supply-chain safe`).
- **Защита от XXE и Billion Laughs:** парсер жестко отклоняет любые декларации `<!ENTITY`, внутренние DTD-подмножества `<!DOCTYPE ... [...]>` и внешние системные сущности.
- **Защита от SSRF и DNS Rebinding:** сетевой загрузчик блокирует приватные, loopback, link-local и облачные IMDS-адреса (`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `169.254.0.0/16`, сокращенную запись `127.1`, целочисленные/восьмеричные/hex IPv4, IPv6 `::1`, ULA `fc00::/7`, mapped `::ffff:127.0.0.1`) и привязывает сокет (`IP pinning`) к проверенному IP-адресу. Лимит размера YML — `32 МиБ`.
- **152-ФЗ by design на витрине:** клиентские скрипты `mrm-vitrina-attr.js`, `insales-scripttag.js` и `webasyst/mrmvitrina/js/attribution.js` работают исключительно в контуре домена магазина и совершают **0 внешних запросов**.

---

## Экосистема Машиночитаемого маркетинга (MRM)

- [**MRM-Витрина**](https://kurzemnek.ru/tools/vitrina) — `/llms.txt`, Schema.org `@graph` и сквозная first-party склейка `YCLID`/`ClientID`/`UTM` с заказом в CMS.
- [**Машинный мост**](https://kurzemnek.ru/tools/bridge) — передача подтвержденных офлайн-конверсий и оплат из CRM/1С обратно в рекламные системы.
- [**Трансграничный монстр**](https://kurzemnek.ru/tools/monstr) — аудит и устранение трансграничных утечек трафика и сторонних трекеров.
- [**Ревизор 152-ФЗ**](https://kurzemnek.ru/tools/revizor) — автоматизированная проверка сайта и форм на соответствие требованиям 152-ФЗ.
- [**Метод «Машиночитаемый маркетинг»**](https://kurzemnek.ru/method) — открытая методология и архитектурный стандарт MRM.

---

## English Overview

**MRM-Vitrina (`mrm-vitrina` v1.0.0)** is a zero-dependency e-commerce toolkit and CMS monorepo implementing the [Machine-Readable Marketing (MRM)](https://kurzemnek.ru/method) storefront standard:

1. **YML / XML Catalog → `/llms.txt` (`< 32 KiB`), `/llms-full.txt` & Schema.org `@graph` Compiler:**
   Converts standard Yandex Market YML feeds (`<yml_catalog><shop>...`, UTF-8 or Windows-1251) exported by InSales, Tilda, CS-Cart, OpenCart, 1C-Bitrix, or MoySklad into deterministic `< 32 KiB` `/llms.txt` summaries ranked by category coverage, full RAG catalogs (`/llms-full.txt`), and `@graph` JSON-LD (`Organization` + `Product` + `Offer`). Hardened against XXE (`<!ENTITY` bombs) and SSRF (private/shorthand IPv4 & IPv6 blocking with DNS-rebinding IP pinning and a `32 MiB` stream cap).
2. **Universal First-Party Storefront Attribution (`< 3.5 KiB`, 0 external requests):**
   Captures first-touch and last-touch click identifiers (`yclid`, `ysclid`, `vkclid`, `rb_clickid`, `gclid`), Yandex Metrika ClientID (`_ym_uid`), UTM parameters, and initial landing page in a 90-day first-party cookie (`mrm_attr_v1`, `SameSite=Lax`), automatically binding them to HTML checkout forms and **InSales Checkout** (`order[fields_values_attributes]` & `Cart` attributes).
3. **Native CMS Modules Included in Monorepo:**
   - **WordPress / WooCommerce** (`wordpress/`)
   - **1C-Bitrix Site Management** (`bitrix-bus/`, module `kurzemnek.mrmvitrina`)
   - **Webasyst / Shop-Script** (`webasyst/`, official plugin `mrmvitrina`)
   - **InSales & Universal YML CLI** (`insales/`, `src/`, `bin/`)

### Testing

```bash
npm test
```

## License

MIT © Valery Kurzemnek ([https://kurzemnek.ru](https://kurzemnek.ru))
