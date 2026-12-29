window.donnotec = window.donnotec || {};
window.donnotec.customFonts = [];

(function() {
    let customFonts = [];
    let fontsLoaded = false;

    function populateSelect(selectElement) {
        if (!selectElement || !fontsLoaded || selectElement.dataset.customFontsAdded === 'true') {
            return;
        }

        if (customFonts.length > 0 && !selectElement.querySelector('option.separator')) {
            const separator = document.createElement('option');
            separator.disabled = true;
            separator.textContent = '--- Custom ---';
            separator.className = 'separator';
            selectElement.appendChild(separator);
        }

        customFonts.forEach(font => {
            const option = document.createElement('option');
            option.value = font.family;
            option.textContent = font.name;
            option.className = 'custom-font';
            selectElement.appendChild(option);
        });

        selectElement.dataset.customFontsAdded = 'true';
    }

    window.donnotec.populateAllFontDropdowns = () => {
        document.querySelectorAll('select[id$="-fontfam"], select[id$="-fontFamily"]').forEach(populateSelect);
    };

    async function initializeCustomFonts() {
        try {
            const response = await fetch('get_font_manifest.php?_=' + Date.now());
            if (!response.ok) {
                console.warn('Could not load font manifest. Custom fonts will not be available.');
                return;
            }

            const fonts = await response.json();
            if (!fonts || !Array.isArray(fonts) || fonts.length === 0) {
                fontsLoaded = true;
                return;
            }

            window.donnotec.customFonts = fonts;
            customFonts = fonts;
            fontsLoaded = true;

            let styleContent = '';
            fonts.forEach(font => {
                if (font.family && font.files && font.files.regular) {
                    const fontFile = font.files.regular;
                    styleContent += `
                        @font-face {
                            font-family: '${font.family}';
                            src: url('font_proxy.php?file=${encodeURIComponent(font.family + '/' + fontFile)}');
                        }
                    `;
                }
            });

            const oldStyleEl = document.getElementById('custom-font-faces');
            if (oldStyleEl) oldStyleEl.remove();

            const styleEl = document.createElement('style');
            styleEl.id = 'custom-font-faces';
            styleEl.textContent = styleContent;
            document.head.appendChild(styleEl);

            window.donnotec.populateAllFontDropdowns();

        } catch (error) {
            console.error("Error initializing custom fonts:", error);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        if (!/document_editor\.php$/.test(window.location.pathname)) return;
        if (!document.getElementById('toolbar')) return;
        initializeCustomFonts();
    });

})();
