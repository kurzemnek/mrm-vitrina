const TRACKING_PARAMS = new Set([
  'yclid',
  'ysclid',
  'vkclid',
  'rb_clickid',
  'gclid',
  'fbclid',
  'ymclid',
  'openstat',
  '_openstat',
  'from',
]);

/**
 * Normalize Russian/CIS YML currency codes (e.g. RUR -> RUB) to ISO 4217.
 */
export function normalizeCurrency(code = 'RUB') {
  const upper = String(code || 'RUB').trim().toUpperCase();
  if (!upper || upper === 'RUR') return 'RUB';
  if (upper === 'BYR') return 'BYN';
  return /^[A-Z]{3}$/.test(upper) ? upper : 'RUB';
}

/**
 * Strip marketing tracking parameters from product/category URLs while keeping canonical query params.
 */
export function cleanCanonicalUrl(rawUrl, baseUrl = '') {
  const trimmed = String(rawUrl || '').trim();
  if (!trimmed) return baseUrl || '';

  try {
    const u = baseUrl ? new URL(trimmed, baseUrl) : new URL(trimmed);
    for (const key of [...u.searchParams.keys()]) {
      const lower = key.toLowerCase();
      if (lower.startsWith('utm_') || TRACKING_PARAMS.has(lower)) {
        u.searchParams.delete(key);
      }
    }
    return u.toString();
  } catch {
    return trimmed.replace(/[?&](?:utm_[^=&]+|yclid|ysclid|vkclid|rb_clickid|gclid)=[^&#]*/gi, '');
  }
}

/**
 * Build valid Schema.org @graph JSON-LD (Organization + Product + Offer) for a single YML offer.
 */
export function buildProductJsonLd(offer, shop = {}) {
  if (!offer || typeof offer !== 'object') {
    throw new TypeError('buildProductJsonLd requires an offer object');
  }

  const shopUrl = cleanCanonicalUrl(shop.url || 'https://localhost/') || 'https://localhost/';
  const normalizedBase = shopUrl.endsWith('/') ? shopUrl : `${shopUrl}/`;
  const orgId = `${normalizedBase}#organization`;

  const orgNode = {
    '@type': 'Organization',
    '@id': orgId,
    name: String(shop.name || shop.company || 'Интернет-магазин').trim(),
    url: normalizedBase,
  };
  if (shop.company && String(shop.company).trim() && shop.company !== orgNode.name) {
    orgNode.legalName = String(shop.company).trim();
  }

  const offerUrl = cleanCanonicalUrl(offer.url || normalizedBase, normalizedBase);
  const baseOfferRef = offerUrl.split('#')[0];
  const prodId = `${baseOfferRef}#product-${encodeURIComponent(String(offer.id || 'item'))}`;
  const offerId = `${baseOfferRef}#offer-${encodeURIComponent(String(offer.id || 'item'))}`;

  const currency = normalizeCurrency(offer.currencyId || shop.currency || 'RUB');
  const numericPrice = Number(offer.price);
  const formattedPrice = Number.isFinite(numericPrice) && numericPrice >= 0
    ? (Number.isInteger(numericPrice) ? String(numericPrice) : numericPrice.toFixed(2))
    : '0';

  const available = offer.available !== false;

  const offerNode = {
    '@type': 'Offer',
    '@id': offerId,
    url: offerUrl,
    priceCurrency: currency,
    price: formattedPrice,
    availability: available
      ? 'https://schema.org/InStock'
      : 'https://schema.org/OutOfStock',
    itemCondition: 'https://schema.org/NewCondition',
    seller: { '@id': orgId },
  };

  const productNode = {
    '@type': 'Product',
    '@id': prodId,
    name: String(offer.name || 'Товар').trim(),
    url: offerUrl,
  };

  if (offer.vendorCode || offer.id) {
    productNode.sku = String(offer.vendorCode || offer.id).trim();
  }
  if (offer.description) {
    productNode.description = String(offer.description).trim().slice(0, 1200);
  }
  if (offer.picture) {
    productNode.image = cleanCanonicalUrl(offer.picture, normalizedBase);
  }
  if (offer.categoryName) {
    productNode.category = String(offer.categoryName).trim();
  }
  if (offer.vendor) {
    productNode.brand = {
      '@type': 'Brand',
      name: String(offer.vendor).trim(),
    };
  }
  if (Array.isArray(offer.params) && offer.params.length > 0) {
    productNode.additionalProperty = offer.params.slice(0, 25).map((p) => ({
      '@type': 'PropertyValue',
      name: p.unit ? `${p.name} (${p.unit})` : p.name,
      value: p.value,
    }));
  }

  productNode.offers = offerNode;

  return {
    '@context': 'https://schema.org',
    '@graph': [orgNode, productNode, offerNode],
  };
}

/**
 * Compile Schema.org JSON-LD bundle for top catalog offers (for product-schema.json).
 */
export function compileCatalogJsonLd(catalog, options = {}) {
  const maxItems = options.maxItems ?? 100;
  const shop = catalog?.shop || {};
  const availableOffers = (catalog?.offers || []).filter((o) => o.available !== false);
  const selected = availableOffers.slice(0, maxItems);

  return {
    '@context': 'https://schema.org',
    generator: 'mrm-vitrina/1.0.0',
    shop: {
      name: shop.name || '',
      company: shop.company || '',
      url: shop.url || '',
    },
    count: selected.length,
    items: selected.map((offer) => buildProductJsonLd(offer, shop)),
  };
}
