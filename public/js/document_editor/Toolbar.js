(function () {
    'use strict';

    class Toolbar {
        constructor(toolbarEl, contentsEl, typeSelectEl, toggleEl, editor) {
            this.toolbar = toolbarEl;
            this.contents = contentsEl;
            this.typeSelect = typeSelectEl;
            this.toggle = toggleEl;
            this.editor = editor;
            this.minimized = false;
            this._wire();
        }

        _wire() {
            var self = this;
            var btns = this.contents.querySelectorAll('button[data-element-type]');
            for (var i = 0; i < btns.length; i++) {
                (function (btn) {
                    btn.addEventListener('click', function () {
                        self.editor.addBaseElement(btn.getAttribute('data-element-type'));
                    });
                })(btns[i]);
            }
            this.typeSelect.addEventListener('change', function () {
                self.editor.loadType(this.value.trim());
            });
            if (this.toggle) {
                this.toggle.addEventListener('click', function () {
                    if (!self.minimized) {
                        self.toolbar.style.width = '30px';
                        self.toggle.textContent = '>';
                        self.minimized = true;
                    } else {
                        self.toolbar.style.width = '180px';
                        self.toggle.textContent = '<';
                        self.minimized = false;
                    }
                });
            }
        }

        loadAvailableTypes() {
            var self = this;
            if (typeof fetch !== 'function') return Promise.resolve();
            return fetch('document_editor.php?action=listTypes&_=' + Date.now())
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    (data || []).forEach(function (t) {
                        var opt = document.createElement('option');
                        opt.value = t.folderName; opt.textContent = t.name;
                        self.typeSelect.appendChild(opt);
                    });
                })
                .catch(function (e) { console.error('Error loading types:', e); });
        }

        clearTypeToolbar() {
            var kids = Array.prototype.slice.call(this.contents.children);
            var hrIndex = kids.findIndex(function (el) { return el.tagName === 'HR'; });
            if (hrIndex === -1) return;
            while (this.contents.children.length > hrIndex + 1) {
                this.contents.removeChild(this.contents.lastChild);
            }
        }

        loadTypeToolbar(toolbarFile) {
            var self = this;
            this.clearTypeToolbar();
            if (!toolbarFile) return Promise.resolve();
            if (typeof fetch !== 'function') return Promise.resolve();
            return fetch('documents/type/' + this.editor.loadedType + '/' + toolbarFile + '?_=' + Date.now())
                .then(function (r) { return r.json(); })
                .then(function (tbData) {
                    (tbData || []).forEach(function (btnDef) {
                        var b = document.createElement('button');
                        b.textContent = btnDef.label;
                        b.style.width = '100%';
                        b.style.marginBottom = '6px';
                        b.addEventListener('click', function () { self.editor.addTypeObject(btnDef.type); });
                        self.contents.appendChild(b);
                    });
                })
                .catch(function (e) { console.error('Error loading type toolbar:', e); });
        }

        loadTypeObjectsJs(folder, file) {
            return new Promise(function (resolve, reject) {
                if (!file || typeof document === 'undefined') { resolve(); return; }
                var s = document.createElement('script');
                s.src = 'documents/type/' + folder + '/' + file + '?_=' + Date.now();
                s.onload = function () { resolve(); };
                s.onerror = function () { reject('Failed to load objects.js'); };
                document.body.appendChild(s);
            });
        }
    }

    window.Toolbar = Toolbar;
})();