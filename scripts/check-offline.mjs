#!/usr/bin/env node
/**
 * OFFLINE-FIRST guard: fails (exit 1) when the built front-end or any Blade view would load something from a remote host
 * (CDN script/style/font, remote image, iframe, CSS url()/@import). Run after `npm run build`:  npm run check:offline
 *
 * Built JS/CSS: every http(s) host must be on ALLOW (inert identifiers such as XML namespaces or doc links inside library error
 * messages; they are never fetched). Blade views: resource-loading attributes (src, link href, srcset, poster, data, action),
 * CSS url()/@import and JS fetch/import of remote URLs fail; plain <a href> links to the web are reported as warnings only.
 */
import { readdirSync, readFileSync, statSync, existsSync } from 'node:fs';
import { join, relative } from 'node:path';

const root = new URL('..', import.meta.url).pathname;
const ALLOW = new Set([
    'www.w3.org', // SVG / XHTML / MathML namespaces in React DOM and lucide
    'react.dev', // React production error decoder link (string only)
    'reactjs.org',
    'tailwindcss.com', // licence banner comment
    'localhost', // URL parsing base in libraries
    '127.0.0.1',
]);

function walk(dir, exts, out = []) {
    if (!existsSync(dir)) return out;
    for (const name of readdirSync(dir)) {
        const p = join(dir, name);
        const st = statSync(p);
        if (st.isDirectory()) walk(p, exts, out);
        else if (exts.some((e) => name.endsWith(e))) out.push(p);
    }
    return out;
}

const errors = [];
const warnings = [];
const URL_RE = /\bhttps?:\/\/([a-z0-9.-]+)/gi;

// 1) built assets
const buildDir = join(root, 'public/build');
const built = walk(buildDir, ['.js', '.css', '.html', '.json']);
if (built.length === 0) errors.push('public/build is empty: run `npm run build` first.');
for (const file of built) {
    const src = readFileSync(file, 'utf8');
    for (const m of src.matchAll(URL_RE)) {
        const host = (m[1] ?? '').toLowerCase();
        if (!ALLOW.has(host)) errors.push(`${relative(root, file)}: remote host "${host}"`);
    }
    if (file.endsWith('.css') && /url\(\s*['"]?\/\//i.test(src)) errors.push(`${relative(root, file)}: protocol-relative url()`);
}

// 2) Blade views
const RESOURCE_ATTR = /<(script|link|img|iframe|source|video|audio|embed|object|track|image|use|form)\b[^>]*?\s(src|href|srcset|poster|data|action|xlink:href)\s*=\s*["']\s*(https?:)?\/\/([^"'\/\s>]+)/gi;
const CSS_REMOTE = /(url\(\s*["']?|@import\s+["']?(url\()?\s*["']?)(https?:)?\/\/([^"')\s]+)/gi;
const JS_REMOTE = /\b(fetch|import)\s*\(\s*["'`](https?:)?\/\/([^"'`\/]+)/gi;
const ANCHOR = /<a\b[^>]*?\shref\s*=\s*["']https?:\/\/([^"'\/\s>]+)/gi;
for (const file of walk(join(root, 'resources/views'), ['.blade.php', '.html', '.php'])) {
    const src = readFileSync(file, 'utf8');
    const rel = relative(root, file);
    for (const m of src.matchAll(RESOURCE_ATTR)) errors.push(`${rel}: <${m[1]} ${m[2]}> loads from "${m[4]}"`);
    for (const m of src.matchAll(CSS_REMOTE)) if (!ALLOW.has((m[4] ?? '').split('/')[0])) errors.push(`${rel}: CSS loads from "${m[4]}"`);
    for (const m of src.matchAll(JS_REMOTE)) errors.push(`${rel}: ${m[1]}() from "${m[3]}"`);
    for (const m of src.matchAll(ANCHOR)) warnings.push(`${rel}: external link to "${m[1]}" (not fetched; fine for docs links, avoid in the app)`);
}

// 3) Vite config must not use remote font plugins
const vite = readFileSync(join(root, 'vite.config.js'), 'utf8');
if (/laravel-vite-plugin\/fonts|bunny\(|google\(/.test(vite)) errors.push('vite.config.js: remote font plugin (bunny/google) is not allowed; use @fontsource packages');

for (const w of [...new Set(warnings)]) console.warn(`warn  ${w}`);
if (errors.length) {
    for (const e of [...new Set(errors)]) console.error(`FAIL  ${e}`);
    console.error(`\ncheck:offline failed: ${new Set(errors).size} remote reference(s). The app must run with no internet.`);
    process.exit(1);
}
console.log(`check:offline OK (${built.length} built files, views scanned): no remote assets.`);
