import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import {
  LLMS_STRICT_MAX_BYTES,
  parseYml,
  compileLlmsTxt,
  compileLlmsFullTxt,
  compileYmlToDirectory,
  buildProductJsonLd,
} from '../src/index.mjs';

const execFileAsync = promisify(execFile);

const SAMPLE_YML = `<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE yml_catalog SYSTEM "shops.dtd">
<yml_catalog date="2026-03-15 10:00">
  <shop>
    <name>КофеМаркет</name>
    <company>ООО «КофеМаркет Ру»</company>
    <url>https://kofemarket.example.ru/?utm_source=feed</url>
    <currencies>
      <currency id="RUR" rate="1"/>
    </currencies>
    <categories>
      <category id="1">Кофемашины</category>
      <category id="2" parentId="1">Автоматические кофемашины</category>
      <category id="3">Кофе в зернах</category>
    </categories>
    <offers>
      <offer id="101" available="true">
        <url>https://kofemarket.example.ru/product/barista-pro?yclid=998877&amp;utm_source=yandex&amp;sku=101</url>
        <price>54990</price>
        <oldprice>62990</oldprice>
        <currencyId>RUR</currencyId>
        <categoryId>2</categoryId>
        <picture>https://kofemarket.example.ru/img/101.jpg</picture>
        <vendor>MRM Technic</vendor>
        <vendorCode>MRM-101</vendorCode>
        <name>Кофемашина MRM Barista Pro</name>
        <description><![CDATA[<p>Давление <b>19 бар</b>.<br/>Капучинатор LatteGo.</p><script>alert('xss')</script>]]></description>
        <param name="Давление" unit="бар">19</param>
        <param name="Мощность" unit="Вт">1500</param>
      </offer>
      <offer id="102" type="vendor.model" available="true">
        <url>https://kofemarket.example.ru/product/arabica-ethiopia?vkclid=5544</url>
        <price>1890</price>
        <currencyId>RUR</currencyId>
        <categoryId>3</categoryId>
        <typePrefix>Зерновой кофе</typePrefix>
        <vendor>RoastLab</vendor>
        <model>Ethiopia Yirgacheffe 1 кг</model>
        <description>&lt;div&gt;Свежая обжарка.&lt;/div&gt;&lt;p&gt;Ноты бергамота и жасмина.&lt;/p&gt;</description>
        <param name="Вес" unit="г">1000</param>
      </offer>
      <offer id="103" available="false">
        <url>https://kofemarket.example.ru/product/archived</url>
        <price>990</price>
        <currencyId>RUR</currencyId>
        <categoryId>3</categoryId>
        <name>Архивный сорт (нет в наличии)</name>
      </offer>
    </offers>
  </shop>
</yml_catalog>`;

test('parseYml extracts shop, hierarchical categories, <name> offers, and vendor.model offers', () => {
  const catalog = parseYml(SAMPLE_YML);

  assert.equal(catalog.shop.name, 'КофеМаркет');
  assert.equal(catalog.shop.company, 'ООО «КофеМаркет Ру»');
  assert.equal(catalog.shop.url, 'https://kofemarket.example.ru/');
  assert.equal(catalog.shop.currency, 'RUB');

  assert.equal(catalog.stats.totalCategories, 3);
  assert.equal(catalog.stats.totalOffers, 3);
  assert.equal(catalog.stats.availableOffers, 2);

  const subCat = catalog.categories.find((c) => c.id === '2');
  assert.equal(subCat.fullPath, 'Кофемашины / Автоматические кофемашины');

  const offer1 = catalog.offers.find((o) => o.id === '101');
  assert.equal(offer1.name, 'Кофемашина MRM Barista Pro');
  assert.equal(offer1.price, 54990);
  assert.equal(offer1.oldprice, 62990);
  assert.equal(offer1.currencyId, 'RUB');
  assert.equal(offer1.url, 'https://kofemarket.example.ru/product/barista-pro?sku=101');
  assert.equal(offer1.description, 'Давление 19 бар. Капучинатор LatteGo.');
  assert.equal(offer1.params.length, 2);

  const offer2 = catalog.offers.find((o) => o.id === '102');
  assert.equal(offer2.name, 'Зерновой кофе RoastLab Ethiopia Yirgacheffe 1 кг');
  assert.equal(offer2.url, 'https://kofemarket.example.ru/product/arabica-ethiopia');
  assert.equal(offer2.description, 'Свежая обжарка. Ноты бергамота и жасмина.');
});

test('parseYml supports Windows-1251 encoded Russian YML buffers', () => {
  // Construct Windows-1251 XML bytes for Cyrillic "Магазин" and "Товар"
  const cp1251Map = {
    М: 0xcc, а: 0xe0, г: 0xe3, з: 0xe7, и: 0xe8, н: 0xed,
    Т: 0xd2, о: 0xee, в: 0xe2, р: 0xf0,
  };
  const encode1251 = (str) => {
    const bytes = [];
    for (const ch of str) {
      bytes.push(cp1251Map[ch] ?? ch.charCodeAt(0));
    }
    return Buffer.from(bytes);
  };

  const xml1251 = encode1251(
    '<?xml version="1.0" encoding="windows-1251"?><yml_catalog><shop><name>Магазин</name><url>https://shop.ru</url><offers><offer id="1" available="true"><name>Товар</name><price>500</price></offer></offers></shop></yml_catalog>'
  );
  const parsed = parseYml(xml1251);
  assert.equal(parsed.shop.name, 'Магазин');
  assert.equal(parsed.offers[0].name, 'Товар');
});

test('compileLlmsTxt enforces strict < 31,500 UTF-8 byte budget and category coverage on 1000-offer catalog', () => {
  const categoriesXml = Array.from({ length: 12 }, (_, idx) => {
    const id = idx + 1;
    return `<category id="${id}">Категория оборудования №${id}</category>`;
  }).join('\n');

  const offersXml = Array.from({ length: 1000 }, (_, idx) => {
    const id = idx + 1;
    const catId = (idx % 12) + 1;
    return `<offer id="${id}" available="true">
      <url>https://mega-store.example.ru/catalog/item-${id}?yclid=${id}999&amp;utm_source=direct</url>
      <price>${15000 + id * 10}</price>
      <oldprice>${19000 + id * 10}</oldprice>
      <currencyId>RUR</currencyId>
      <categoryId>${catId}</categoryId>
      <vendor>ТехноПром</vendor>
      <name>Промышленная станция фильтрации и подготовки воды ТехноПром Модель-${id}</name>
      <description><![CDATA[<p>Многоступенчатая система очистки воды с мембраной обратного осмоса, корпусом из нержавеющей стали и автоматикой контроля давления для кафе и ресторанов.</p>]]></description>
      <param name="Производительность" unit="л/ч">${120 + (id % 50)}</param>
    </offer>`;
  }).join('\n');

  const largeYml = `<?xml version="1.0" encoding="UTF-8"?>
    <yml_catalog date="2026-04-01 12:00">
      <shop>
        <name>МегаСтор Инжиниринг</name>
        <company>ООО «МегаСтор»</company>
        <url>https://mega-store.example.ru</url>
        <currencies><currency id="RUR" rate="1"/></currencies>
        <categories>${categoriesXml}</categories>
        <offers>${offersXml}</offers>
      </shop>
    </yml_catalog>`;

  const catalog = parseYml(largeYml);
  assert.equal(catalog.stats.availableOffers, 1000);

  const llmsTxt = compileLlmsTxt(catalog);
  const byteLength = Buffer.byteLength(llmsTxt, 'utf8');
  assert.ok(byteLength < LLMS_STRICT_MAX_BYTES, `Expected < ${LLMS_STRICT_MAX_BYTES} bytes, got ${byteLength}`);
  assert.ok(byteLength > 20000, `Expected rich Utilization > 20 KiB, got ${byteLength}`);
  assert.ok(!llmsTxt.includes('yclid='), 'Must strip yclid tracking params');
  assert.ok(!llmsTxt.includes('utm_source='), 'Must strip utm_source tracking params');

  // Verify round-robin category coverage: all 12 categories must have offers represented in llms.txt
  for (let c = 1; c <= 12; c++) {
    assert.ok(
      llmsTxt.includes(`Категория оборудования №${c}`),
      `Category #${c} must be covered in compact llms.txt`
    );
  }

  // Determinism check
  const llmsTxtSecondRun = compileLlmsTxt(catalog);
  assert.equal(llmsTxt, llmsTxtSecondRun, 'compileLlmsTxt output must be 100% deterministic');

  // Full catalog check
  const llmsFull = compileLlmsFullTxt(catalog);
  assert.ok(Buffer.byteLength(llmsFull, 'utf8') > 400000, 'llms-full.txt contains complete 1000-offer specification');
  assert.ok(llmsFull.includes('Модель-1000'), 'llms-full.txt includes last 1000th offer');
  assert.ok(!llmsFull.includes('Архивный'), 'Excludes unavailable items');
});

test('buildProductJsonLd outputs valid Schema.org @graph (Organization + Product + Offer)', () => {
  const catalog = parseYml(SAMPLE_YML);
  const jsonLd = buildProductJsonLd(catalog.offers[0], catalog.shop);

  assert.equal(jsonLd['@context'], 'https://schema.org');
  assert.ok(Array.isArray(jsonLd['@graph']));
  assert.deepEqual(
    jsonLd['@graph'].map((n) => n['@type']),
    ['Organization', 'Product', 'Offer']
  );

  const [org, prod, offer] = jsonLd['@graph'];
  assert.equal(org.name, 'КофеМаркет');
  assert.equal(org.legalName, 'ООО «КофеМаркет Ру»');
  assert.equal(prod.sku, 'MRM-101');
  assert.equal(prod.brand.name, 'MRM Technic');
  assert.equal(prod.additionalProperty.length, 2);
  assert.equal(offer.priceCurrency, 'RUB');
  assert.equal(offer.price, '54990');
  assert.equal(offer.availability, 'https://schema.org/InStock');
  assert.equal(offer.seller['@id'], org['@id']);

  const unavailableLd = buildProductJsonLd(catalog.offers[2], catalog.shop);
  assert.equal(unavailableLd['@graph'][2].availability, 'https://schema.org/OutOfStock');
});

test('compileYmlToDirectory and CLI commands compile YML and emit attribution snippets cleanly', async () => {
  const tmpDir = await fs.mkdtemp(path.join(os.tmpdir(), 'mrm-vitrina-test-'));
  try {
    const feedPath = path.join(tmpDir, 'feed.yml');
    const outDir = path.join(tmpDir, 'public');
    await fs.writeFile(feedPath, SAMPLE_YML, 'utf8');

    const compiled = await compileYmlToDirectory(feedPath, outDir);
    assert.ok(compiled.bytes.llmsTxt < LLMS_STRICT_MAX_BYTES);

    const schemaRaw = JSON.parse(await fs.readFile(compiled.files.productSchema, 'utf8'));
    assert.equal(schemaRaw.count, 2);

    // CLI `yml` test
    const cliPath = path.resolve('bin/mrm-vitrina.mjs');
    const cliOutDir = path.join(tmpDir, 'cli-out');
    const { stdout: ymlOut } = await execFileAsync(process.execPath, [cliPath, 'yml', feedPath, '--out', cliOutDir]);
    assert.ok(ymlOut.includes('КофеМаркет'));

    // CLI `snippet --insales` test
    const { stdout: snippetOut } = await execFileAsync(process.execPath, [
      cliPath,
      'snippet',
      '--insales',
      '--fields',
      'mrm_yclid=10451,mrm_ym_uid=10452',
    ]);
    assert.ok(snippetOut.trim().startsWith('<script>'));
    assert.ok(snippetOut.includes('MRM_INSALES_FIELDS={"mrm_yclid":"10451","mrm_ym_uid":"10452"}'));
  } finally {
    await fs.rm(tmpDir, { recursive: true, force: true });
  }
});
