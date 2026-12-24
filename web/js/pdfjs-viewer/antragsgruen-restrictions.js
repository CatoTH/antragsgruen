// Blocks the PDF.js keyboard shortcuts and drag & drop for saving, printing and opening files.
// The corresponding buttons are hidden in antragsgruen.css.
//
// This module must be evaluated BEFORE web/viewer.js (antragsgruen.js imports it first):
// viewer.js registers a capturing keydown listener on window for Ctrl/Cmd+P that stops propagation,
// so our listener only gets a chance if it is registered earlier.
//
// Note: this only declutters the UI. The PDF itself is still accessible via its URL.

const blockedKeys = ["s", "o", "p"]; // Save / download, open file, print

window.addEventListener("keydown", (event) => {
    if ((event.ctrlKey || event.metaKey) && !event.altKey && blockedKeys.includes(event.key.toLowerCase())) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
}, true);

// Dropping a file onto the viewer would open it
const blockFileDrop = (event) => {
    if (event.dataTransfer?.types.includes("Files")) {
        event.preventDefault();
        event.stopImmediatePropagation();
        event.dataTransfer.dropEffect = "none";
    }
};
window.addEventListener("dragover", blockFileDrop, true);
window.addEventListener("drop", blockFileDrop, true);
