#!/usr/bin/env node
import process from 'node:process';
import { compileYmlToDirectory } from '../src/yml.mjs';
import { buildAttributionSnippet, writeAttributionBundle } from '../src/snippet.mjs';

const VERSION = '1.0.0';

function printHelp() {
  process.stdout.write(`mrm-vitrina v${VERSION} — MRM-Витрина (YML -> /llms.txt + JSON-LD + First-Party YCLID/UTM Attribution)

Usage:
  npx mrm-vitrina yml <feed.yml|url> [--out ./public] [--site-url https://shop.ru] [--allow-local]
  npx mrm-vitrina snippet [--insales] [--fields mrm_yclid=101,mrm_ym_uid=102] [--out ./mrm-vitrina-attr.min.js]

Commands:
  yml <source>     Compile Yandex Market YML/XML catalog into llms.txt (<32 KiB), llms-full.txt & product-schema.json
  snippet          Output minified first-party attribution <script> tag (or write .min.js file with --out / --write)

Options:
  --out <path>     Output directory for 'yml' (default: ./public) or output JS file for 'snippet'
  --site-url <url> Override canonical storefront URL when missing in YML <shop><url>
  --allow-local    Allow private/loopback IPs when fetching YML feeds in local staging environments
  --insales        Generate InSales Storefront / ScriptTag checkout connector snippet
  --fields <map>   Comma-separated InSales custom order field IDs (e.g. mrm_yclid=10451,mrm_ym_uid=10452)
  --write          Write mrm-vitrina-attr.min.js to disk instead of printing <script> tag
  -v, --version    Print package version
  -h, --help       Show this help message
`);
}

function parseCliArgs(argv) {
  const positionals = [];
  const flags = {
    out: null,
    siteUrl: '',
    allowLocal: false,
    insales: false,
    fields: '',
    write: false,
    help: false,
    version: false,
  };

  for (let i = 0; i < argv.length; i++) {
    const arg = argv[i];
    if (arg === '-h' || arg === '--help') {
      flags.help = true;
    } else if (arg === '-v' || arg === '--version') {
      flags.version = true;
    } else if (arg === '--allow-local') {
      flags.allowLocal = true;
    } else if (arg === '--insales') {
      flags.insales = true;
    } else if (arg === '--write') {
      flags.write = true;
    } else if (arg === '--out' || arg === '-o') {
      const next = argv[i + 1];
      if (next && !next.startsWith('-')) {
        flags.out = next;
        i += 1;
      } else {
        flags.write = true;
      }
    } else if (arg.startsWith('--out=')) {
      flags.out = arg.slice(6);
    } else if (arg === '--site-url') {
      flags.siteUrl = argv[++i] || '';
    } else if (arg.startsWith('--site-url=')) {
      flags.siteUrl = arg.slice(11);
    } else if (arg === '--fields') {
      flags.fields = argv[++i] || '';
    } else if (arg.startsWith('--fields=')) {
      flags.fields = arg.slice(9);
    } else {
      positionals.push(arg);
    }
  }

  return { positionals, flags };
}

async function main() {
  const { positionals, flags } = parseCliArgs(process.argv.slice(2));

  if (flags.version) {
    process.stdout.write(`${VERSION}\n`);
    return;
  }

  const command = positionals[0];
  if (flags.help || !command) {
    printHelp();
    process.exitCode = command ? 0 : (flags.help ? 0 : 1);
    return;
  }

  if (command === 'yml') {
    const source = positionals[1];
    if (!source) {
      process.stderr.write('Error: missing YML file path or URL. Usage: mrm-vitrina yml <feed.yml|url> [--out ./public]\n');
      process.exitCode = 1;
      return;
    }
    const outDir = flags.out || './public';
    const res = await compileYmlToDirectory(source, outDir, {
      allowLocal: flags.allowLocal,
      siteUrl: flags.siteUrl || undefined,
    });
    process.stdout.write(
      [
        `Compiled YML catalog "${res.catalog.shop.name}"`,
        `  Categories: ${res.catalog.stats.totalCategories} | Available offers: ${res.catalog.stats.availableOffers}/${res.catalog.stats.totalOffers}`,
        `  llms.txt:           ${res.files.llmsTxt} (${res.bytes.llmsTxt} bytes < 31500 B)`,
        `  llms-full.txt:      ${res.files.llmsFullTxt} (${res.bytes.llmsFullTxt} bytes)`,
        `  product-schema.json: ${res.files.productSchema}`,
      ].join('\n') + '\n'
    );
    return;
  }

  if (command === 'snippet') {
    if (flags.out || flags.write) {
      const targetFile = flags.out || (flags.insales ? './mrm-vitrina-insales.min.js' : './mrm-vitrina-attr.min.js');
      const written = await writeAttributionBundle(targetFile, {
        insales: flags.insales,
        fields: flags.fields || null,
      });
      process.stdout.write(`Wrote minified attribution bundle: ${written.path} (${written.bytes} bytes)\n`);
      return;
    }

    const snippet = buildAttributionSnippet({
      insales: flags.insales,
      fields: flags.fields || null,
      wrapScriptTag: true,
    });
    process.stdout.write(`${snippet}\n`);
    return;
  }

  process.stderr.write(`Unknown command "${command}". Run "mrm-vitrina --help" for usage.\n`);
  process.exitCode = 1;
}

main().catch((err) => {
  process.stderr.write(`Error [${err.code || err.name || 'ERR'}]: ${err.message}\n`);
  process.exitCode = 1;
});
