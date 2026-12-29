
(function () {
    'use strict';

    function el(sel, root) { return (root || document).querySelector(sel); }
    function all(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

    function show(node, display) { if (node) node.style.display = display || 'block'; }
    function hide(node) { if (node) node.style.display = 'none'; }

    function fadeIn(node, display) {
        if (!node) return;
        node.style.opacity = '0';
        node.style.display = display || 'block';
        void node.offsetWidth;
        node.style.transition = 'opacity 200ms ease-in';
        node.style.opacity = '1';
    }

    function fadeOut(node, cb) {
        if (!node) { if (cb) cb(); return; }
        node.style.transition = 'opacity 200ms ease-out';
        node.style.opacity = '0';
        setTimeout(function () {
            node.style.display = 'none';
            node.style.opacity = '';
            node.style.transition = '';
            if (cb) cb();
        }, 200);
    }

    function ready(fn) {
        if (document.readyState !== 'loading') fn();
        else document.addEventListener('DOMContentLoaded', fn);
    }

    window.openHelpModal = function (guideType, guideName, isFirstTime) {
        isFirstTime = isFirstTime || false;
        var helpModal = el('#helpModal');
        var helpModalTitle = el('#helpModalTitle');
        var helpFrame = el('#helpFrame');
        var dontShowAgainLabel = el('.dont-show-again-label');
        if (!helpModal) return;

        var lastPage = localStorage.getItem('help-lastPage-' + guideType);
        var pageToLoad = lastPage || ('/help/' + guideType + '/index.html');

        var themeKey = (document.documentElement.getAttribute('data-theme') || 'default');
        pageToLoad = pageToLoad.split('?')[0] + '?theme=' + encodeURIComponent(themeKey);

        if (helpModalTitle) helpModalTitle.textContent = guideName;
        if (helpFrame) helpFrame.setAttribute('src', pageToLoad);

        if (isFirstTime) {
            show(dontShowAgainLabel, 'inline');
        } else {
            hide(dontShowAgainLabel);
        }

        fadeIn(helpModal, 'flex');
    };

    function syncScrollableTabindex() {
        all('.table-scroll').forEach(function (box) {
            var overflow = box.scrollWidth > box.clientWidth + 1 || box.scrollHeight > box.clientHeight + 1;
            if (overflow && box.getAttribute('tabindex') !== '0') {
                box.setAttribute('tabindex', '0');
                box.setAttribute('data-ux-tabindex', '1');
            } else if (!overflow && box.getAttribute('data-ux-tabindex') === '1') {
                box.removeAttribute('tabindex');
                box.removeAttribute('data-ux-tabindex');
            }
        });
    }

    ready(function () {
        syncScrollableTabindex();
        window.addEventListener('resize', syncScrollableTabindex);

        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.close-modal');
            if (!btn) return;
            var modal = btn.closest('.modal');
            if (modal) fadeOut(modal);
        });

        var successModal = el('.modal.success');
        if (successModal) {
            fadeIn(successModal, 'block');
            setTimeout(function () { fadeOut(successModal); }, 5000);
        }
        var errorModal = el('.modal.error');
        if (errorModal) {
            fadeIn(errorModal, 'block');
            setTimeout(function () { fadeOut(errorModal); }, 5000);
        }
        var importModal = el('.modal.import-result');
        if (importModal) {
            fadeIn(importModal, 'block');
            setTimeout(function () { fadeOut(importModal); }, 7000);
        }

        document.addEventListener('click', function (e) {
            var a = e.target.closest('nav > ul > li > a');
            if (!a) return;
            var li = a.closest('nav > ul > li');
            if (!li || !li.querySelector('ul.dropdown')) return;
            e.preventDefault();
            document.querySelectorAll('nav ul li.open').forEach(function (o) {
                if (o !== li) o.classList.remove('open');
            });
            li.classList.toggle('open');
        });
        document.addEventListener('click', function (e) {
            if (e.target.closest('nav')) return;
            document.querySelectorAll('nav ul li.open').forEach(function (li) {
                li.classList.remove('open');
            });
        });

        var helpModal = el('#helpModal');
        var helpModalClose = el('#helpModalClose');
        var dontShowAgainCheckbox = el('#dontShowAgain');
        var dontShowAgainLabel = el('.dont-show-again-label');
        var helpFrame = el('#helpFrame');

        var licenseModal = el('#licenseModal');
        var closeLicenseBtn = el('#closeLicenseModalBtn');
        var licenseTextContainer = el('#licenseTextContainer');

        function closeHelpModal() {
            if (!helpModal) return;
            try {
                var iframeSrc = helpFrame ? helpFrame.getAttribute('src') : '';
                if (iframeSrc && iframeSrc !== 'about:blank') {
                    var pathParts = new URL(iframeSrc, window.location.origin).pathname.split('/');
                    var helpIndex = pathParts.indexOf('help');
                    if (helpIndex > -1 && pathParts.length > helpIndex + 1) {
                        var guideType = pathParts[helpIndex + 1];
                        var scrollTop = (helpFrame.contentWindow ? helpFrame.contentWindow.scrollY : 0);
                        localStorage.setItem('help-scroll-' + guideType, scrollTop);
                    }
                }
            } catch (e) {
                console.warn("Could not save scroll position on close.", e);
            }

            if (dontShowAgainLabel && dontShowAgainLabel.offsetWidth > 0 && dontShowAgainCheckbox && dontShowAgainCheckbox.checked) {
                fetch('help_handler.php?action=dismiss_quickstart')
                    .catch(function (err) { console.error("Failed to dismiss quickstart guide:", err); });
                alert("Quick Guide will not be shown automatically again. You can access it any time from the 'Help' menu.");
            }

            fadeOut(helpModal);
            if (helpFrame) helpFrame.setAttribute('src', 'about:blank');
            if (dontShowAgainCheckbox) dontShowAgainCheckbox.checked = false;
        }

        document.addEventListener('click', function (e) {
            var link = e.target.closest('nav a[href^="#help-"]');
            if (!link) return;
            e.preventDefault();
            var href = link.getAttribute('href');
            var guideType = href.substring(6);
            var guideName = link.textContent.trim() + " Manual";
            window.openHelpModal(guideType, guideName);
        });

        all('nav a[href="#"]').forEach(function (a) {
            var text = a.textContent.trim();
            if (text === 'Quick Guide') {
                a.addEventListener('click', function (e) { e.preventDefault(); window.openHelpModal('quickguide', 'Quick Start Guide'); });
            } else if (text === 'User Manual') {
                a.addEventListener('click', function (e) { e.preventDefault(); window.openHelpModal('usermanual', 'User Manual'); });
            } else if (text === 'Developer Manual') {
                a.addEventListener('click', function (e) { e.preventDefault(); window.openHelpModal('developermanual', 'Developer Manual'); });
            }
        });

        if (helpModalClose) helpModalClose.addEventListener('click', closeHelpModal);
        window.addEventListener('click', function (event) {
            if (event.target === helpModal) {
                closeHelpModal();
            }
        });

        if (helpFrame) {
            helpFrame.addEventListener('load', function () {
                try {
                    var iframeWindow = helpFrame.contentWindow;
                    var iframeDoc = helpFrame.contentDocument;
                    if (!iframeWindow || !iframeDoc) return;
                    var iframeLocation = iframeWindow.location;
                    var iframeSrc = iframeLocation.href;

                    all('a', iframeDoc).forEach(function (a) {
                        a.addEventListener('click', function () { iframeWindow.internalHelpNav = true; });
                    });

                    if (iframeSrc && iframeSrc !== 'about:blank') {
                        var pathParts = iframeLocation.pathname.split('/');
                        var helpIndex = pathParts.indexOf('help');
                        if (helpIndex > -1 && pathParts.length > helpIndex + 1) {
                            var guideType = pathParts[helpIndex + 1];
                            localStorage.setItem('help-lastPage-' + guideType, iframeSrc);

                            if (iframeWindow.internalHelpNav) {
                                iframeWindow.scrollTo(0, 0);
                                iframeWindow.internalHelpNav = false;
                            } else {
                                var savedScroll = localStorage.getItem('help-scroll-' + guideType);
                                if (savedScroll) {
                                    iframeWindow.scrollTo(0, parseInt(savedScroll, 10));
                                }
                            }
                        }
                    }
                } catch (e) {
                }
            });
        }

        if (licenseModal) {
            if (licenseTextContainer) licenseTextContainer.scrollTop = 0;
            function enableButtonIfScrolledToEnd() {
                if (!licenseTextContainer || !closeLicenseBtn) return;
                if (licenseTextContainer.scrollTop + licenseTextContainer.clientHeight >= licenseTextContainer.scrollHeight - 10) {
                    closeLicenseBtn.disabled = false;
                }
            }
            enableButtonIfScrolledToEnd();
            if (licenseTextContainer) licenseTextContainer.addEventListener('scroll', enableButtonIfScrolledToEnd);
            if (closeLicenseBtn) closeLicenseBtn.addEventListener('click', function () {
                fadeOut(licenseModal, function () {
                    if (window.donnotec_show_quickstart) {
                        window.openHelpModal('quickguide', 'Quick Start Guide', true);
                    }
                });
            });
        } else if (window.donnotec_show_quickstart) {
            window.openHelpModal('quickguide', 'Quick Start Guide', true);
        }
    });
})();