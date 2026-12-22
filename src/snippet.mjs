import fs from 'node:fs/promises';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const UNIVERSAL_SCRIPT_PATH = path.join(__dirname, 'browser', 'mrm-vitrina-attr.js');
const INSALES_SCRIPT_PATH = path.resolve(__dirname, '..', 'insales', 'insales-scripttag.js');

/**
 * Deterministic zero-dependency JS minifier preserving string literals and regex literals safely.
 */
export function minifyAttributionScript(source) {
  const lines = String(source)
    .replace(/\/\*[\s\S]*?\*\//g, '')
    .split('\n')
    .map((line) => {
      // Strip full-line // comments safely without touching strings/regexes
      const trimmed = line.trim();
      if (!trimmed || trimmed.startsWith('//')) return '';
      return trimmed;
    })
    .filter(Boolean);

  return lines
    .join('\n')
    .replace(/([;{},()])\n+/g, '$1')
    .replace(/\n+([{}()])/g, '$1')
    .replace(/\n+/g, ' ')
    .replace(/\s{2,}/g, ' ')
    .trim();
}

/**
 * Parse comma-separated InSales field mapping (`mrm_yclid=101,mrm_ym_uid=102`) into clean object.
 */
export function parseInSalesFieldMapping(rawFields) {
  if (!rawFields) return null;
  if (typeof rawFields === 'object') return rawFields;
  const map = {};
  for (const pair of String(rawFields).split(',')) {
    const [k, v] = pair.split('=').map((s) => (s || '').trim());
    if (k && v && /^[A-Za-z0-9_]+$/.test(k) && /^[A-Za-z0-9_-]+$/.test(v)) {
      map[k] = v;
    }
  }
  return Object.keys(map).length > 0 ? map : null;
}

/**
 * Build ready-to-embed minified attribution JS or `<script>` HTML snippet.
 */
export function buildAttributionSnippet(options = {}) {
  const { insales = false, fields = null, wrapScriptTag = true } = options;
  const filePath = insales ? INSALES_SCRIPT_PATH : UNIVERSAL_SCRIPT_PATH;
  const rawSource = readFileSync(filePath, 'utf8');
  const minifiedCore = minifyAttributionScript(rawSource);

  const parsedFields = parseInSalesFieldMapping(fields);
  const configPrefix = parsedFields
    ? `window.MRM_INSALES_FIELDS=${JSON.stringify(parsedFields)};`
    : '';

  const js = `${configPrefix}${minifiedCore}`;
  if (!wrapScriptTag) {
    return js;
  }
  return `<script>${js}</script>`;
}

/**
 * Write minified attribution bundle (`mrm-vitrina-attr.min.js`) to disk.
 */
export async function writeAttributionBundle(outPath = './mrm-vitrina-attr.min.js', options = {}) {
  const js = buildAttributionSnippet({ ...options, wrapScriptTag: false });
  const resolved = path.resolve(outPath);
  await fs.mkdir(path.dirname(resolved), { recursive: true });
  await fs.writeFile(resolved, `${js}\n`, 'utf8');
  return {
    path: resolved,
    bytes: Buffer.byteLength(js, 'utf8'),
  };
}
