import fs from 'node:fs/promises';
import path from 'node:path';
import { MAX_YML_BYTES, fetchYmlBuffer } from './ssrf.mjs';
import {
  buildProductJsonLd,
  cleanCanonicalUrl,
  compileCatalogJsonLd,
  normalizeCurrency,
} from './jsonld.mjs';

export const LLMS_STRICT_MAX_BYTES = 31500;

export class YmlSecurityError extends Error {
  constructor(message) {
    super(message);
    this.name = 'YmlSecurityError';
    this.code = 'ERR_MRM_YML_SECURITY';
  }
}

export class YmlParseError extends Error {
  constructor(message) {
    super(message);
    this.name = 'YmlParseError';
    this.code = 'ERR_MRM_YML_PARSE';
  }
}

const NAMED_ENTITIES = {
  amp: '&',
  lt: '<',
  gt: '>',
  quot: '"',
  apos: "'",
  nbsp: ' ',
  mdash: '—',
  ndash: '–',
  laquo: '«',
  raquo: '»',
  copy: '©',
  reg: '®',
  trade: '™',
  rub: '₽',
};

/**
 * Decode standard XML/HTML character entities once (non-recursive -> zero expansion amplification).
 */
export function decodeXmlEntities(input) {
  if (!input || !input.includes('&')) return input || '';
  return input.replace(/&(?:#(\d{1,7})|#x([0-9a-fA-F]{1,6})|([a-zA-Z]{2,8}));/g, (full, dec, hex, named) => {
    if (dec !== undefined) {
      const cp = Number.parseInt(dec, 10);
      return cp > 0 && cp <= 0x10ffff ? String.fromCodePoint(cp) : ' ';
    }
    if (hex !== undefined) {
      const cp = Number.parseInt(hex, 16);
      return cp > 0 && cp <= 0x10ffff ? String.fromCodePoint(cp) : ' ';
    }
    const key = named.toLowerCase();
    return Object.prototype.hasOwnProperty.call(NAMED_ENTITIES, key) ? NAMED_ENTITIES[key] : full;
  });
}

/**
 * Extract CDATA sections and strip all HTML tags cleanly from YML <description> or text fields.
 */
export function stripHtmlTags(raw) {
  if (!raw) return '';
  let text = String(raw);

  // Unwrap <![CDATA[ ... ]]> blocks
  text = text.replace(/<!\[CDATA\[([\s\S]*?)\]\]>/g, '$1');

  // Decode XML entities first so entity-escaped HTML (&lt;p&gt;...&lt;/p&gt;) is stripped cleanly too
  text = decodeXmlEntities(text);

  // Remove script/style/noscript blocks completely
  text = text.replace(/<(script|style|noscript|iframe|svg)\b[^>]*>[\s\S]*?<\/\1>/gi, ' ');

  // Replace block boundaries with spaces so adjacent words never glue together
  text = text.replace(/<\/?(?:br|hr|p|div|li|tr|td|th|h[1-6]|ul|ol|blockquote|section|article)\b[^>]*>/gi, ' ');

  // Strip remaining inline HTML/XML tags (<b>, <i>, <span>, <a>, etc.) without inserting spaces before punctuation
  text = text.replace(/<[^>]+>/g, '');

  // Second pass for HTML entities that were double-encoded inside CDATA (e.g. &amp;nbsp;)
  text = decodeXmlEntities(text);

  // Remove ASCII control characters, collapse spaces before punctuation, and normalize whitespace
  text = text
    .replace(/[\x00-\x1f\x7f]+/g, ' ')
    .replace(/\s+([.,;:!?])/g, '$1')
    .replace(/\s+/g, ' ')
    .trim();
  return text;
}

/**
 * Decode raw Buffer/Uint8Array/string with 32 MiB size cap and Windows-1251 / UTF-8 prolog support.
 */
export function decodeYmlInput(input, maxBytes = MAX_YML_BYTES) {
  if (typeof input === 'string') {
    const byteLen = Buffer.byteLength(input, 'utf8');
    if (byteLen > maxBytes) {
      throw new YmlSecurityError(`YML payload exceeds ${maxBytes} bytes (${byteLen} bytes)`);
    }
    return input;
  }

  if (Buffer.isBuffer(input) || input instanceof Uint8Array) {
    if (input.byteLength > maxBytes) {
      throw new YmlSecurityError(`YML buffer exceeds ${maxBytes} bytes (${input.byteLength} bytes)`);
    }
    const headAscii = Buffer.from(input.subarray(0, Math.min(256, input.byteLength))).toString('latin1');
    const encMatch = headAscii.match(/<\?xml[^>]*encoding=["']([^"']+)["']/i);
    const enc = encMatch ? encMatch[1].trim().toLowerCase() : 'utf-8';
    if (enc === 'windows-1251' || enc === 'cp1251' || enc === 'win-1251') {
      return new TextDecoder('windows-1251').decode(input);
    }
    return new TextDecoder('utf-8').decode(input);
  }

  throw new TypeError('YML input must be a string, Buffer, or Uint8Array');
}

/**
 * Strictly reject XXE & Billion Laughs payloads (<!ENTITY, internal DTD subsets, external SYSTEM/PUBLIC DTDs).
 * Permits only the standard inert Yandex Market header `<!DOCTYPE yml_catalog SYSTEM "shops.dtd">` (stripped immediately).
 */
export function assertSafeXml(xml) {
  if (typeof xml !== 'string' || !xml.trim()) {
    throw new YmlParseError('Empty YML document');
  }

  if (/<!ENTITY\b/i.test(xml)) {
    throw new YmlSecurityError('XML <!ENTITY declarations are strictly forbidden (XXE / Billion Laughs guard)');
  }

  if (/<!ELEMENT\b|<!ATTLIST\b|<!NOTATION\b/i.test(xml)) {
    throw new YmlSecurityError('XML DTD declarations are strictly forbidden');
  }

  const doctypeRegex = /<!DOCTYPE\b[\s\S]*?>/gi;
  let match;
  while ((match = doctypeRegex.exec(xml)) !== null) {
    const dt = match[0];
    if (dt.includes('[')) {
      throw new YmlSecurityError('XML <!DOCTYPE with internal subset [...] is forbidden (Billion Laughs guard)');
    }
    const isBenignYmlDtd = /^<!DOCTYPE\s+yml_catalog\s+SYSTEM\s+["']shops\.dtd["']\s*>$/i.test(dt.trim());
    if (!isBenignYmlDtd) {
      throw new YmlSecurityError(`Forbidden XML <!DOCTYPE declaration: ${dt.slice(0, 80)}`);
    }
  }

  if (/<!DOCTYPE\b/i.test(xml.replace(/^[\s\S]*?<!DOCTYPE\s+yml_catalog\s+SYSTEM\s+["']shops\.dtd["']\s*>/i, ''))) {
    throw new YmlSecurityError('Unclosed or multiple <!DOCTYPE declarations are forbidden');
  }
}

/**
 * Parse XML attributes from an opening tag's attribute substring.
 */
function parseAttributes(attrSource) {
  const attrs = {};
  if (!attrSource) return attrs;
  const re = /([A-Za-z_:][A-Za-z0-9_.:-]*)\s*=\s*(?:"([^"]*)"|'([^']*)')/g;
  let m;
  while ((m = re.exec(attrSource)) !== null) {
    const rawVal = m[2] !== undefined ? m[2] : m[3];
    attrs[m[1]] = decodeXmlEntities(rawVal).trim();
  }
  return attrs;
}

/**
 * Extract the inner content of the first matching simple tag `<tagName ...>...</tagName>`.
 */
function extractTagRaw(block, tagName) {
  const openRe = new RegExp(`<${tagName}(?:\\s[^>]*)?>`, 'i');
  const openMatch = openRe.exec(block);
  if (!openMatch) return '';
  const contentStart = openMatch.index + openMatch[0].length;
  if (openMatch[0].endsWith('/>')) return '';
  const closeRe = new RegExp(`</${tagName}\\s*>`, 'i');
  const closeMatch = closeRe.exec(block.slice(contentStart));
  if (!closeMatch) return '';
  return block.slice(contentStart, contentStart + closeMatch.index);
}

function extractTagClean(block, tagName) {
  const raw = extractTagRaw(block, tagName);
  return raw ? stripHtmlTags(raw) : '';
}

function parsePositiveNumber(raw) {
  if (!raw) return null;
  const normalized = String(raw).replace(/\s+/g, '').replace(',', '.');
  const num = Number.parseFloat(normalized);
  return Number.isFinite(num) && num >= 0 ? num : null;
}

/**
 * Parse Yandex Market YML / XML catalog safely with zero external dependencies.
 */
export function parseYml(input, options = {}) {
  const maxBytes = options.maxBytes ?? MAX_YML_BYTES;
  const rawXml = decodeYmlInput(input, maxBytes);
  assertSafeXml(rawXml);

  // Strip XML comments so commented-out tags never pollute extraction
  const xml = rawXml.replace(/<!--[\s\S]*?-->/g, '');

  const ymlOpen = xml.match(/<yml_catalog\b([^>]*)>/i);
  if (!ymlOpen) {
    throw new YmlParseError('Missing root <yml_catalog> element');
  }
  const rootAttrs = parseAttributes(ymlOpen[1]);

  const shopStartMatch = xml.match(/<shop\b[^>]*>/i);
  const shopEndIdx = xml.lastIndexOf('</shop>');
  if (!shopStartMatch || shopEndIdx === -1) {
    throw new YmlParseError('Missing <shop>...</shop> section inside <yml_catalog>');
  }

  const shopBodyStart = shopStartMatch.index + shopStartMatch[0].length;
  const shopBody = xml.slice(shopBodyStart, shopEndIdx);

  // Slice header metadata before <categories> or <offers> so <shop><name> never collides with <offer><name>
  const categoriesIdx = shopBody.search(/<categories\b/i);
  const offersIdx = shopBody.search(/<offers\b/i);
  const firstCollectionIdx = [categoriesIdx, offersIdx]
    .filter((idx) => idx !== -1)
    .reduce((min, idx) => Math.min(min, idx), shopBody.length);
  const shopHeader = shopBody.slice(0, firstCollectionIdx);

  const currenciesBlock = extractTagRaw(shopBody, 'currencies');
  const currencies = [];
  if (currenciesBlock) {
    const currRe = /<currency\b([^>]*)\/?\s*>/gi;
    let cm;
    while ((cm = currRe.exec(currenciesBlock)) !== null) {
      const ca = parseAttributes(cm[1]);
      if (ca.id) {
        currencies.push({
          id: normalizeCurrency(ca.id),
          rawId: ca.id.toUpperCase(),
          rate: ca.rate || '1',
        });
      }
    }
  }
  const primaryCurrency = currencies[0]?.id || 'RUB';

  const shopUrlRaw = extractTagClean(shopHeader, 'url') || options.siteUrl || '';
  const shopUrl = cleanCanonicalUrl(shopUrlRaw);

  const shop = {
    name: extractTagClean(shopHeader, 'name') || 'Интернет-магазин',
    company: extractTagClean(shopHeader, 'company') || '',
    url: shopUrl,
    platform: extractTagClean(shopHeader, 'platform') || '',
    version: extractTagClean(shopHeader, 'version') || '',
    currency: primaryCurrency,
    currencies,
    date: rootAttrs.date || '',
  };

  // Parse <categories>
  const categoriesBlock = extractTagRaw(shopBody, 'categories');
  const categoryMap = new Map();
  if (categoriesBlock) {
    const catRe = /<category\b([^>]*)>([\s\S]*?)<\/category\s*>/gi;
    let m;
    while ((m = catRe.exec(categoriesBlock)) !== null) {
      const attrs = parseAttributes(m[1]);
      const id = String(attrs.id || '').trim();
      const name = stripHtmlTags(m[2]);
      if (!id || !name) continue;
      categoryMap.set(id, {
        id,
        parentId: attrs.parentId ? String(attrs.parentId).trim() : '',
        name,
        fullPath: name,
        availableOffersCount: 0,
      });
    }
  }

  // Build hierarchical breadcrumb paths with cycle guard
  for (const cat of categoryMap.values()) {
    const chain = [cat.name];
    const visited = new Set([cat.id]);
    let currParent = cat.parentId;
    while (currParent && categoryMap.has(currParent) && !visited.has(currParent) && chain.length < 8) {
      visited.add(currParent);
      const parentObj = categoryMap.get(currParent);
      chain.unshift(parentObj.name);
      currParent = parentObj.parentId;
    }
    cat.fullPath = chain.join(' / ');
  }

  // Parse <offers> linearly without nested catastrophic backtracking
  const offersOpenMatch = /<offers\b[^>]*>/i.exec(shopBody);
  const offers = [];
  if (offersOpenMatch) {
    const offersCloseIdx = shopBody.lastIndexOf('</offers>');
    const offersSlice = offersCloseIdx > offersOpenMatch.index
      ? shopBody.slice(offersOpenMatch.index + offersOpenMatch[0].length, offersCloseIdx)
      : shopBody.slice(offersOpenMatch.index + offersOpenMatch[0].length);

    let cursor = 0;
    while (cursor < offersSlice.length) {
      const openIdx = offersSlice.indexOf('<offer', cursor);
      if (openIdx === -1) break;
      const afterName = offersSlice[openIdx + 6];
      if (afterName && !/[\s>/]/.test(afterName)) {
        cursor = openIdx + 6;
        continue;
      }
      const tagEndIdx = offersSlice.indexOf('>', openIdx + 6);
      if (tagEndIdx === -1) break;

      const attrStr = offersSlice.slice(openIdx + 6, tagEndIdx);
      if (attrStr.endsWith('/')) {
        cursor = tagEndIdx + 1;
        continue;
      }

      const closeIdx = offersSlice.indexOf('</offer>', tagEndIdx + 1);
      if (closeIdx === -1) break;

      const offerAttrs = parseAttributes(attrStr);
      const offerBody = offersSlice.slice(tagEndIdx + 1, closeIdx);
      cursor = closeIdx + 8;

      const id = String(offerAttrs.id || offers.length + 1).trim();
      const availableAttr = String(offerAttrs.available ?? 'true').trim().toLowerCase();
      const available = availableAttr !== 'false' && availableAttr !== '0';

      const explicitName = extractTagClean(offerBody, 'name');
      const typePrefix = extractTagClean(offerBody, 'typePrefix');
      const vendor = extractTagClean(offerBody, 'vendor');
      const vendorCode = extractTagClean(offerBody, 'vendorCode');
      const model = extractTagClean(offerBody, 'model');

      const compositeName = [typePrefix, vendor, model].filter(Boolean).join(' ').replace(/\s+/g, ' ').trim();
      const resolvedName = explicitName || compositeName || model || vendor || `Товар #${id}`;

      const price = parsePositiveNumber(extractTagClean(offerBody, 'price'));
      const oldprice = parsePositiveNumber(extractTagClean(offerBody, 'oldprice'));
      const currencyId = normalizeCurrency(extractTagClean(offerBody, 'currencyId') || primaryCurrency);
      const categoryId = extractTagClean(offerBody, 'categoryId');
      const rawUrl = extractTagClean(offerBody, 'url');
      const url = cleanCanonicalUrl(rawUrl, shop.url || undefined);
      const picture = cleanCanonicalUrl(extractTagClean(offerBody, 'picture'), shop.url || undefined);
      const description = extractTagClean(offerBody, 'description');

      const params = [];
      const paramRe = /<param\b([^>]*)>([\s\S]*?)<\/param\s*>/gi;
      let pm;
      while ((pm = paramRe.exec(offerBody)) !== null) {
        const pa = parseAttributes(pm[1]);
        const pName = stripHtmlTags(pa.name || '');
        const pVal = stripHtmlTags(pm[2]);
        if (pName && pVal) {
          params.push({
            name: pName,
            unit: pa.unit ? stripHtmlTags(pa.unit) : '',
            value: pVal,
          });
        }
      }

      const categoryObj = categoryId ? categoryMap.get(categoryId) : undefined;
      if (available && categoryObj) {
        categoryObj.availableOffersCount += 1;
      }

      offers.push({
        id,
        type: offerAttrs.type || 'simple',
        available,
        name: resolvedName,
        typePrefix,
        vendor,
        vendorCode,
        model,
        price,
        oldprice,
        currencyId,
        categoryId,
        categoryName: categoryObj ? categoryObj.fullPath : '',
        url,
        picture,
        description,
        params,
      });
    }
  }

  const categories = [...categoryMap.values()];
  const availableOffers = offers.filter((o) => o.available);

  return {
    shop,
    categories,
    offers,
    stats: {
      totalCategories: categories.length,
      totalOffers: offers.length,
      availableOffers: availableOffers.length,
    },
  };
}

/**
 * Deterministically rank available offers by category coverage (round-robin across active categories).
 */
export function rankOffersByCategoryCoverage(offers, categories = []) {
  const available = offers.filter((o) => o.available !== false);
  const buckets = new Map();

  for (const offer of available) {
    const key = offer.categoryId || '__uncategorized__';
    if (!buckets.has(key)) buckets.set(key, []);
    buckets.get(key).push(offer);
  }

  // Sort items deterministically inside each category: rich items (description + discount + price) first
  for (const list of buckets.values()) {
    list.sort((a, b) => {
      const scoreA = (a.description ? 2 : 0) + (a.oldprice && a.price && a.oldprice > a.price ? 1 : 0) + (a.price !== null ? 1 : 0);
      const scoreB = (b.description ? 2 : 0) + (b.oldprice && b.price && b.oldprice > b.price ? 1 : 0) + (b.price !== null ? 1 : 0);
      if (scoreB !== scoreA) return scoreB - scoreA;
      return String(a.id).localeCompare(String(b.id), 'ru', { numeric: true });
    });
  }

  const catOrder = [...buckets.keys()].sort((ka, kb) => {
    const lenDiff = buckets.get(kb).length - buckets.get(ka).length;
    if (lenDiff !== 0) return lenDiff;
    return String(ka).localeCompare(String(kb), 'ru', { numeric: true });
  });
  void categories;

  const ranked = [];
  let depth = 0;
  let addedInRound = true;
  while (addedInRound) {
    addedInRound = false;
    for (const catKey of catOrder) {
      const bucket = buckets.get(catKey);
      if (depth < bucket.length) {
        ranked.push(bucket[depth]);
        addedInRound = true;
      }
    }
    depth += 1;
  }
  return ranked;
}

function formatPriceLabel(offer) {
  if (offer.price === null || offer.price === undefined) return 'цена по запросу';
  const curr = normalizeCurrency(offer.currencyId || 'RUB');
  const p = Number.isInteger(offer.price) ? String(offer.price) : offer.price.toFixed(2);
  if (offer.oldprice && offer.oldprice > offer.price) {
    const old = Number.isInteger(offer.oldprice) ? String(offer.oldprice) : offer.oldprice.toFixed(2);
    return `${p} ${curr} (старая цена ${old} ${curr})`;
  }
  return `${p} ${curr}`;
}

function truncateChars(str, maxChars) {
  if (!str) return '';
  if (str.length <= maxChars) return str;
  return `${str.slice(0, maxChars - 1).trimEnd()}…`;
}

/**
 * Deterministically compile compact `/llms.txt` strictly < 31,500 UTF-8 bytes (< 32 KiB).
 */
export function compileLlmsTxt(catalog, options = {}) {
  const maxBytes = Math.min(options.maxBytes ?? LLMS_STRICT_MAX_BYTES, LLMS_STRICT_MAX_BYTES);
  const shop = catalog.shop || {};
  const siteUrl = cleanCanonicalUrl(options.siteUrl || shop.url || 'https://localhost/') || 'https://localhost/';
  const baseUrl = siteUrl.endsWith('/') ? siteUrl : `${siteUrl}/`;
  const fullTxtUrl = `${baseUrl}llms-full.txt`;

  const availableOffers = (catalog.offers || []).filter((o) => o.available !== false);
  const activeCategories = (catalog.categories || []).filter((c) => c.availableOffersCount > 0);
  const displayCategories = activeCategories.length > 0 ? activeCategories : (catalog.categories || []);

  const summaryParts = [
    shop.company ? `${shop.name} (${shop.company})` : (shop.name || 'Интернет-магазин'),
    `официальная товарная витрина стандарта MRM v2.0`,
    `активных категорий: ${displayCategories.length}`,
    `товаров в наличии: ${availableOffers.length}`,
  ];

  const headerLines = [
    `# ${shop.name || 'Интернет-магазин'}`,
    '',
    `> ${summaryParts.join(' — ')}.`,
    '',
    `- Официальный сайт: ${baseUrl}`,
    ...(shop.company ? [`- Организация: ${shop.company}`] : []),
    `- Валюта каталога: ${normalizeCurrency(shop.currency || 'RUB')}`,
    `- Полная спецификация каталога (RAG / ИИ-агенты): ${fullTxtUrl}`,
    ...(shop.date ? [`- Дата выгрузки YML: ${shop.date}`] : []),
    '',
  ];

  const footer = `\n## Полный каталог\n\n- [Полная спецификация всех товаров (${availableOffers.length} поз.)](${fullTxtUrl})\n`;
  const footerBytes = Buffer.byteLength(footer, 'utf8');
  const hardBudget = maxBytes - footerBytes - 32;

  let out = headerLines.join('\n');
  let usedBytes = Buffer.byteLength(out, 'utf8');

  if (displayCategories.length > 0) {
    const catHeading = '## Категории каталога\n\n';
    const catHeadingBytes = Buffer.byteLength(catHeading, 'utf8');
    const categoryCapBytes = Math.floor(hardBudget * 0.28);

    if (usedBytes + catHeadingBytes < hardBudget) {
      out += catHeading;
      usedBytes += catHeadingBytes;

      const sortedCats = [...displayCategories].sort((a, b) => {
        if (b.availableOffersCount !== a.availableOffersCount) {
          return b.availableOffersCount - a.availableOffersCount;
        }
        return String(a.id).localeCompare(String(b.id), 'ru', { numeric: true });
      });

      for (const cat of sortedCats) {
        const countSuffix = cat.availableOffersCount > 0 ? ` — ${cat.availableOffersCount} тов.` : '';
        const line = `- ${cat.fullPath}${countSuffix}\n`;
        const lineBytes = Buffer.byteLength(line, 'utf8');
        if (usedBytes + lineBytes > categoryCapBytes || usedBytes + lineBytes >= hardBudget) {
          break;
        }
        out += line;
        usedBytes += lineBytes;
      }
      out += '\n';
      usedBytes += 1;
    }
  }

  const rankedOffers = rankOffersByCategoryCoverage(availableOffers, catalog.categories);
  if (rankedOffers.length > 0) {
    const offersHeading = '## Ключевые товары в наличии\n\n';
    const offersHeadingBytes = Buffer.byteLength(offersHeading, 'utf8');
    if (usedBytes + offersHeadingBytes < hardBudget) {
      out += offersHeading;
      usedBytes += offersHeadingBytes;

      for (const offer of rankedOffers) {
        const linkTarget = offer.url || baseUrl;
        const meta = [formatPriceLabel(offer)];
        if (offer.categoryName) meta.push(truncateChars(offer.categoryName, 60));
        if (offer.vendor && !offer.name.toLowerCase().includes(offer.vendor.toLowerCase())) {
          meta.push(offer.vendor);
        }

        const paramPreview = offer.params.length > 0
          ? offer.params.slice(0, 3).map((p) => `${p.name}: ${p.value}${p.unit ? ` ${p.unit}` : ''}`).join(', ')
          : '';
        const brief = truncateChars(offer.description || paramPreview, 130);

        let line = `- [${offer.name}](${linkTarget}) — ${meta.join(' | ')}`;
        if (brief) line += `: ${brief}`;
        line += '\n';

        const lineBytes = Buffer.byteLength(line, 'utf8');
        if (usedBytes + lineBytes >= hardBudget) {
          break;
        }
        out += line;
        usedBytes += lineBytes;
      }
    }
  }

  let result = `${out.trimEnd()}\n${footer}`;
  while (Buffer.byteLength(result, 'utf8') >= maxBytes) {
    result = `${result.slice(0, Math.max(0, result.length - 64)).trimEnd()}\n`;
  }
  return result;
}

/**
 * Deterministically compile `/llms-full.txt` (complete catalog specification for RAG & AI agents).
 */
export function compileLlmsFullTxt(catalog, options = {}) {
  const shop = catalog.shop || {};
  const siteUrl = cleanCanonicalUrl(options.siteUrl || shop.url || 'https://localhost/') || 'https://localhost/';
  const baseUrl = siteUrl.endsWith('/') ? siteUrl : `${siteUrl}/`;
  const availableOffers = (catalog.offers || []).filter((o) => o.available !== false);

  const lines = [
    `# ${shop.name || 'Интернет-магазин'} — Полный товарный каталог (MRM v2.0)`,
    '',
    `> Полная машиночитаемая спецификация ассортимента магазина «${shop.name || 'Интернет-магазин'}» для поисковых систем, RAG-индексов и ИИ-ассистентов покупок.`,
    '',
    `- Витрина: ${baseUrl}`,
    `- Компактный индекс: ${baseUrl}llms.txt`,
    ...(shop.company ? [`- Юридическое лицо / компания: ${shop.company}`] : []),
    `- Валюта: ${normalizeCurrency(shop.currency || 'RUB')}`,
    `- Категорий: ${(catalog.categories || []).length}`,
    `- Товаров в наличии: ${availableOffers.length} (всего в фиде: ${(catalog.offers || []).length})`,
    '',
  ];

  if (Array.isArray(catalog.categories) && catalog.categories.length > 0) {
    lines.push('## Дерево категорий', '');
    for (const cat of catalog.categories) {
      lines.push(`- [${cat.id}] ${cat.fullPath} (в наличии: ${cat.availableOffersCount})`);
    }
    lines.push('');
  }

  lines.push('## Спецификация товаров в наличии', '');
  for (const offer of availableOffers) {
    const linkTarget = offer.url || baseUrl;
    lines.push(`### ${offer.name}`);
    lines.push(`- ID: ${offer.id}${offer.vendorCode ? ` | Артикул: ${offer.vendorCode}` : ''}`);
    lines.push(`- Ссылка: ${linkTarget}`);
    lines.push(`- Цена: ${formatPriceLabel(offer)}`);
    if (offer.categoryName) lines.push(`- Категория: ${offer.categoryName}`);
    if (offer.vendor) lines.push(`- Бренд / Производитель: ${offer.vendor}`);
    if (offer.description) lines.push(`- Описание: ${offer.description}`);
    if (offer.params.length > 0) {
      const specs = offer.params
        .map((p) => `${p.name}: ${p.value}${p.unit ? ` ${p.unit}` : ''}`)
        .join('; ');
      lines.push(`- Характеристики: ${specs}`);
    }
    lines.push('');
  }

  return `${lines.join('\n').trimEnd()}\n`;
}

/**
 * Load YML from local file path or HTTP(S) URL (with SSRF + IP pinning guard) and compile output artifacts.
 */
export async function compileYmlToDirectory(source, outDir = './public', options = {}) {
  const isUrl = /^https?:\/\//i.test(String(source || '').trim());
  let rawBuffer;
  let pinnedIp = null;

  if (isUrl || /^[a-z][a-z0-9+.-]*:\/\//i.test(String(source || '').trim())) {
    const fetched = await fetchYmlBuffer(source, {
      allowLocal: Boolean(options.allowLocal),
      maxBytes: options.maxBytes ?? MAX_YML_BYTES,
      timeoutMs: options.timeoutMs ?? 15000,
      lookupFn: options.lookupFn,
    });
    rawBuffer = fetched.buffer;
    pinnedIp = fetched.pinnedIp;
  } else {
    const resolvedPath = path.resolve(String(source));
    const stat = await fs.stat(resolvedPath);
    const limit = options.maxBytes ?? MAX_YML_BYTES;
    if (stat.size > limit) {
      throw new YmlSecurityError(`Local YML file exceeds ${limit} bytes (${stat.size} bytes)`);
    }
    rawBuffer = await fs.readFile(resolvedPath);
  }

  const catalog = parseYml(rawBuffer, options);
  const llmsTxt = compileLlmsTxt(catalog, options);
  const llmsFullTxt = compileLlmsFullTxt(catalog, options);
  const productSchema = compileCatalogJsonLd(catalog, options);

  const targetDir = path.resolve(outDir);
  await fs.mkdir(targetDir, { recursive: true });

  const llmsPath = path.join(targetDir, 'llms.txt');
  const llmsFullPath = path.join(targetDir, 'llms-full.txt');
  const schemaPath = path.join(targetDir, 'product-schema.json');

  await Promise.all([
    fs.writeFile(llmsPath, llmsTxt, 'utf8'),
    fs.writeFile(llmsFullPath, llmsFullTxt, 'utf8'),
    fs.writeFile(schemaPath, `${JSON.stringify(productSchema, null, 2)}\n`, 'utf8'),
  ]);

  return {
    catalog,
    pinnedIp,
    files: {
      llmsTxt: llmsPath,
      llmsFullTxt: llmsFullPath,
      productSchema: schemaPath,
    },
    bytes: {
      llmsTxt: Buffer.byteLength(llmsTxt, 'utf8'),
      llmsFullTxt: Buffer.byteLength(llmsFullTxt, 'utf8'),
    },
  };
}

export { buildProductJsonLd, compileCatalogJsonLd };
