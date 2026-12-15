/*
 * 15-12-2026 (round 40, faster loading): a small PurgeCSS for the built stylesheets.
 *
 * The app's CSS (Bootstrap + ~5,300 lines of our own, grown over many rounds) was 656 KB on every page.
 * After `vite build` this drops every CSS rule whose selectors all name a class that appears nowhere in
 * the sources. It works like tools/build-icons.cjs and errs on the side of keeping:
 *  - every word in resources/, app/, config/, database/, routes/ and the JS of Bootstrap / flatpickr counts
 *    as a used class (so a class kept in a PHP array or added by JS stays);
 *  - a word ending in "-" (`text-{{ $tone }}`, `rt-${name}`, `'badge-' . $x`) keeps every class that
 *    starts with it;
 *  - SAFE_PREFIXES are always kept.
 * A selector is kept when all its classes are known; a rule goes only when none of its selectors is kept.
 * Rules without classes (html, body, :root, [data-*], #id) and @font-face / @keyframes are never touched.
 * If a class built in a new way goes missing, add its prefix to SAFE_PREFIXES.
 */
import fs from 'node:fs';
import path from 'node:path';
import postcss from 'postcss';

const SOURCE_DIRS = ['resources/views', 'resources/js', 'app', 'config', 'database', 'routes'];
const VENDOR_FILES = [
    'node_modules/bootstrap/dist/js/bootstrap.esm.js',
    'node_modules/flatpickr/dist/flatpickr.js',
    'node_modules/flatpickr/dist/plugins/monthSelect/index.js',
];
const EXT = /\.(php|js|cjs|mjs|json|html)$/;
const SAFE_PREFIXES = ['bi', 'bs-', 'flatpickr', 'fp-', 'numInput', 'arrow', 'cur-', 'show', 'fade', 'collapsing', 'modal-', 'tooltip', 'toast', 'dropdown', 'offcanvas', 'was-validated', 'is-', 'btn-check'];

export function collectWords(root) {
    const words = new Set();
    const prefixes = new Set();
    const read = (file) => {
        const text = fs.readFileSync(file, 'utf8');
        for (const m of text.matchAll(/[A-Za-z0-9_][A-Za-z0-9_-]*/g)) {
            const w = m[0];
            words.add(w);
            if (w.endsWith('-') && w.length >= 3) prefixes.add(w);
        }
    };
    const walk = (dir) => {
        for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
            const p = path.join(dir, e.name);
            if (e.isDirectory()) walk(p);
            else if (EXT.test(e.name)) read(p);
        }
    };
    SOURCE_DIRS.forEach((d) => fs.existsSync(path.join(root, d)) && walk(path.join(root, d)));
    VENDOR_FILES.forEach((f) => fs.existsSync(path.join(root, f)) && read(path.join(root, f)));
    return { words, prefixes: [...prefixes, ...SAFE_PREFIXES] };
}

const classesOf = (selector) => [...selector.matchAll(/\.((?:\\.|[A-Za-z0-9_-])+)/g)].map((m) => m[1].replace(/\\(.)/g, '$1'));

/** Removes unused rules from a parsed stylesheet in place; returns the unused class names. */
export function purgeRoot(ast, { words, prefixes }) {
    const known = (c) => words.has(c) || prefixes.some((p) => c.startsWith(p));
    const removed = new Set();
    ast.walkRules((rule) => {
        if (rule.parent?.type === 'atrule' && /keyframes$/i.test(rule.parent.name)) return;
        const keep = rule.selectors.filter((s) => {
            const bad = classesOf(s).filter((c) => !known(c));
            bad.forEach((c) => removed.add(c));
            return bad.length === 0;
        });
        if (keep.length === 0) rule.remove();
        else if (keep.length !== rule.selectors.length) rule.selectors = keep;
    });
    // drop @media / @supports blocks left empty
    let again = true;
    while (again) {
        again = false;
        ast.walkAtRules((at) => {
            if (at.nodes && at.nodes.length === 0) { at.remove(); again = true; }
        });
    }
    return removed;
}

/**
 * PostCSS plugin for vite.config.js (`css.postcss.plugins`, build only). It runs on app.scss before the
 * file is hashed, so the hashed name changes with the content (safe for long browser caching).
 */
export default function purgeCss(root) {
    let lists = null;
    return {
        postcssPlugin: 'si-purge-css',
        Once(ast) {
            const file = ast.source?.input?.file ?? '';
            if (!/resources[\\/]scss[\\/]app\.scss$/.test(file)) return;
            lists ??= collectWords(root);
            const removed = purgeRoot(ast, lists);
            if (process.env.PURGE_REPORT) fs.writeFileSync(path.join(root, 'storage/purged-classes.txt'), [...removed].sort().join('\n'));
        },
    };
}