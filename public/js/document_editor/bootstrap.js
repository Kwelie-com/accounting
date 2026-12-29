
let isDragging = false,
    offsetX = 0,
    offsetY = 0;
let activeElementDiv = null,
    activeElementIndex = -1;
let scale = 1.0,
    draggingLineEnd = null;
let resizingElementIndex = -1,
    resizingCorner = '';
let nextObjectId = 1,
    loadedType = null;
let currentLayout = {
    pageWidth: 210,
    pageHeight: 297,
    orientation: 'P',
    elements: [],
    type: '',
    dialogData: {}
};
let objectListSel = null;

function loadProperties(idx) {
    if (!window.__editor) return;
    if (typeof idx === 'number' && idx >= 0) {
        window.__editor.selectedIdx = idx;
        activeElementIndex = idx;
    }
    if (window.__editor.propertyPanel) window.__editor.propertyPanel.show(idx);
    if (window.__editor.pageCanvas && window.__editor.pageCanvas._stampSelection) window.__editor.pageCanvas._stampSelection();
}
function drawElements() {
    if (window.__editor) window.__editor.render();
}
function postLayoutToPdf() {
    if (window.__editor) window.__editor.postLayoutToPdf();
}

(function () {
    'use strict';
    function boot() {
        if (!window.DocumentEditor) { console.error('v2 editor: DocumentEditor class missing — bundle order wrong'); return; }
        objectListSel = document.getElementById('object-list');
        try {
            window.__editor = new window.DocumentEditor();
        } catch (e) {
            console.error('v2 editor boot failed:', e);
        }
    }
    if (typeof document !== 'undefined') {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
        else boot();
    }
})();