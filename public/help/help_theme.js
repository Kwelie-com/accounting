(function () {
    'use strict';

    var TOKENS = [
        '--color-primary',
        '--color-primary-hover',
        '--color-primary-darker',
        '--color-bg',
        '--color-surface',
        '--color-text',
        '--color-muted',
        '--color-table-border',
        '--color-form-tint',
        '--color-filter-chip',
        '--color-danger',
        '--color-orange',
        '--color-orange-hover',
        '--color-footer-text'
    ];

    function applyParentTheme() {
        var parentWin;
        try {
            parentWin = window.parent;
            if (!parentWin || parentWin === window) return;
            var parentDoc = parentWin.document;
            if (!parentDoc || !parentDoc.documentElement) return;
        } catch (e) {
            return;
        }
        try {
            var parentStyle = parentWin.getComputedStyle(parentDoc.documentElement);
            var root = document.documentElement;
            for (var i = 0; i < TOKENS.length; i++) {
                var name = TOKENS[i];
                var val = parentStyle.getPropertyValue(name);
                if (val) root.style.setProperty(name, val.trim());
            }
        } catch (e) {
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', applyParentTheme);
    } else {
        applyParentTheme();
    }
})();