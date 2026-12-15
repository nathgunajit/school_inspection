// Vendor prefixes for the supported browsers (see "browserslist" in package.json and Product Details/BROWSER_SUPPORT.md)
import autoprefixer from 'autoprefixer';
import { fileURLToPath } from 'node:url';
import purgeCss from './tools/purge-css.mjs';

// 15-12-2026 (round 40, faster loading): on `npm run build`, drop app.scss rules for classes the app never uses
// (tools/purge-css.mjs). Not in `npm run dev`, so a new class works at once while developing.
const building = process.argv.includes('build');

export default {
    plugins: [
        ...(building ? [purgeCss(fileURLToPath(new URL('.', import.meta.url)))] : []),
        autoprefixer(),
    ],
};
