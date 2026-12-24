import { globSync } from 'node:fs';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { minify } from 'terser';

/**
 * Minifies the unmodified PDF.js scripts from web_src/pdfjs-viewer/ (copied there by docs/update-pdfjs.php)
 * 1:1 into web/js/pdfjs-viewer/. The non-JS resources of PDF.js (CSS, images, locales, ...) are copied
 * directly to web/js/pdfjs-viewer/ by the update script, as are the hand-written antragsgruen*.js files.
 *
 * No source maps: they would have to contain the unminified sources to be useful, and web_src/ is deliberately
 * not part of the distribution. The license headers (@licstart) are kept by terser's default comment handling.
 */
const SRC_DIR = 'web_src/pdfjs-viewer';
const OUT_DIR = 'web/js/pdfjs-viewer';

async function minifyFile(srcFile) {
    const outFile = path.join(OUT_DIR, path.relative(SRC_DIR, srcFile));
    const result = await minify(await readFile(srcFile, 'utf8'), {
        module: true,
        compress: true,
        mangle: true,
    });
    await mkdir(path.dirname(outFile), { recursive: true });
    await writeFile(outFile, result.code);
    return outFile;
}

export function pdfjsViewerPlugin() {
    let changedFiles = null; // null = first build, builds everything

    return {
        name: 'antragsgruen:pdfjs-viewer',
        buildStart() {
            for (const file of globSync(SRC_DIR + '/**/*.js')) {
                this.addWatchFile(path.resolve(file));
            }
        },
        watchChange(id) {
            (changedFiles ??= new Set()).add(id);
        },
        async closeBundle() {
            const files = globSync(SRC_DIR + '/**/*.js')
                .filter((file) => changedFiles === null || changedFiles.has(path.resolve(file)));
            const outFiles = await Promise.all(files.map(minifyFile));
            for (const outFile of outFiles) {
                console.log(`[pdfjs-viewer] minified ${outFile}`);
            }
            changedFiles = new Set();
        },
    };
}
