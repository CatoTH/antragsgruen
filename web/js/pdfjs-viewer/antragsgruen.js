// Antragsgrün-specific configuration of the PDF.js viewer, loaded by views/motion/pdf_embed.php instead of web/viewer.js.
//
// The viewer's default resource paths ("../build/pdf.worker.mjs" etc.) are relative to the page URL, which is the
// embeddedpdf-action, not this directory, and use the upstream *.mjs names, while docs/update-pdfjs.php renames
// the files to *.js. Hence, all of them are set to absolute URLs here.
// This also works when static resources are served from a CDN (cross-origin workers are wrapped into a blob by PDF.js).
//
// Importing viewer.js evaluates it first; it starts the viewer synchronously up to its first await,
// so the options below are set before any document is loaded.
// ("webviewerloaded" cannot be used, as it is dispatched on the parent document when embedded in a same-origin iframe.)

import "./antragsgruen-restrictions.js"; // Needs to be evaluated before viewer.js
import { PDFViewerApplicationOptions } from "./web/viewer.js";

const base = new URL("./", import.meta.url);
const url = (path) => new URL(path, base).href;

PDFViewerApplicationOptions.setAll({
    disablePreferences: true,
    annotationEditorMode: -1, // AnnotationEditorType.DISABLE: no editing (highlight, text, ink, images, signatures)
    // Use the site language (set as <html lang> by pdf_embed.php), not the browser language
    localeProperties: { lang: document.documentElement.lang || navigator.language },
    // No JavaScript embedded in PDFs (form calculations etc.): less attack surface; docs/update-pdfjs.php
    // therefore also skips the scripting sandbox (build/pdf.sandbox.js, web/wasm/quickjs-eval.*).
    enableScripting: false,
    workerSrc: url("build/pdf.worker.js"),
    rendererSrc: url("build/pdf.renderer.js"),
    cMapUrl: url("web/cmaps/"),
    iccUrl: url("web/iccs/"),
    standardFontDataUrl: url("web/standard_fonts/"),
    wasmUrl: url("web/wasm/"),
    imageResourcesPath: url("web/images/"),
});

// viewer.js replaces window.print with its own print service; disable it, e.g. for print() calls by scripts within a PDF
window.print = () => {};
