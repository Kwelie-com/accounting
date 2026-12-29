(function () {
    'use strict';

    function getNested(el, path) {
        if (path == null) return undefined;
        var parts = String(path).split('.'), cur = el;
        for (var i = 0; i < parts.length; i++) {
            if (cur == null) return undefined;
            cur = cur[parts[i]];
        }
        return cur;
    }
    function setNested(el, path, val) {
        var parts = String(path).split('.'), cur = el;
        for (var i = 0; i < parts.length - 1; i++) {
            if (cur[parts[i]] == null || typeof cur[parts[i]] !== 'object') cur[parts[i]] = {};
            cur = cur[parts[i]];
        }
        cur[parts[parts.length - 1]] = val;
    }
    function fillEnabledRead(el) {
        var f = el.fill;
        if (f && typeof f === 'object') return !!f.enabled;
        return !!f;
    }
    function fillColorRead(el, def) {
        if (el.fill && typeof el.fill === 'object' && el.fill.color != null && el.fill.color !== '') return el.fill.color;
        if (el.fillColor != null && el.fillColor !== '') return el.fillColor;
        return def || '#ffffff';
    }
    function leafFields(arr) {
        var out = [];
        if (!arr) return out;
        for (var i = 0; i < arr.length; i++) {
            var f = arr[i];
            if (f && f.type === 'group' && Array.isArray(f.fields)) {
                for (var k = 0; k < f.fields.length; k++) out.push(f.fields[k]);
            } else out.push(f);
        }
        return out;
    }

    function specPopulate(el, f) {
        if (f.type === 'color') {
            if (f.field === 'fill.color') return fillColorRead(el, f.displayDefault || '#ffffff');
            var hex = getNested(el, f.field);
            return (hex != null && hex !== '') ? hex : (f.displayDefault || '#000000');
        }
        if (f.type === 'checkbox') {
            if (f.field === 'fill.enabled') return fillEnabledRead(el);
            return !!(getNested(el, f.field));
        }
        var d = (f.displayDefault != null) ? f.displayDefault : '';
        var v = getNested(el, f.field);
        return (v != null && v !== '') ? v : d;
    }

    function specWrite(el, f, raw) {
        if (f.type === 'color') {
            if (f.field === 'fill.color') {
                if (el.fill && typeof el.fill === 'object') el.fill.color = raw;
                else el.fillColor = raw;
                return;
            }
            setNested(el, f.field, raw);
            return;
        }
        if (f.type === 'checkbox') {
            if (f.field === 'fill.enabled') {
                if (el.fill && typeof el.fill === 'object') el.fill.enabled = !!(raw);
                else el.fill = !!(raw);
                return;
            }
            setNested(el, f.field, !!(raw));
            return;
        }
        if (f.kind === 'float') { setNested(el, f.field, parseFloat(raw) || (f.displayDefault || 0)); return; }
        setNested(el, f.field, raw);
    }

    var BASE_TYPES = ['Line', 'Rect', 'Cell', 'MultiCell', 'Image', 'Text'];

    class PropertyPanel {
        constructor(containerEl, noSelectionEl, propButtonsEl, editor) {
            this.container = containerEl;
            this.noSelection = noSelectionEl;
            this.propButtons = propButtonsEl;
            this.editor = editor;
            this.baseSpec = null;
            this.tableSpecs = {};
            this.imageList = null;
            this.currentBuiltType = null;
            this.currentBuiltFields = null;
            this._bound = false;
            this._bind();
            this._loadBaseSpec();
        }

        _loadBaseSpec() {
            var self = this;
            if (typeof fetch !== 'function') return Promise.resolve(null);
            return fetch('documents/type/_shared/base_properties.json?_=' + Date.now())
                .then(function (r) { return r.json(); })
                .then(function (j) { self.baseSpec = j; return j; })
                .catch(function (e) { console.error('base_properties.json load error:', e); return null; });
        }
        _tableSpec(typeFolder) {
            var self = this;
            if (this.tableSpecs[typeFolder]) return Promise.resolve(this.tableSpecs[typeFolder]);
            if (typeof fetch !== 'function') return Promise.resolve(null);
            var cfg = this.editor.currentTypeConfig;
            var file = (cfg && cfg.property) ? cfg.property : 'property.json';
            return fetch('documents/type/' + typeFolder + '/' + file + '?_=' + Date.now())
                .then(function (r) { return r.json(); })
                .then(function (j) { self.tableSpecs[typeFolder] = j; return j; })
                .catch(function (e) { console.error('property.json load error:', e); return null; });
        }
        _ensureImageList() {
            var self = this;
            if (this.imageList) return Promise.resolve(this.imageList);
            if (typeof fetch !== 'function') return Promise.resolve([]);
            return fetch('document_editor.php?action=listImages')
                .then(function (r) { return r.json(); })
                .then(function (files) { self.imageList = files || []; return self.imageList; })
                .catch(function (e) { console.error('listImages error:', e); self.imageList = []; return []; });
        }

        show(idx) {
            var self = this;
            if (idx < 0 || !this.editor.rawElements[idx]) { this._showNone(); return; }
            var el = this.editor.rawElements[idx];
            this.noSelection.style.display = 'none';
            this.propButtons.style.display = 'flex';
            this._clearDynamic();
            if (BASE_TYPES.indexOf(el.type) !== -1) {
                this._buildBase(el).catch(function (e) { console.error('buildBase error:', e); });
            } else {
                this._buildTable(el).catch(function (e) { console.error('buildTable error:', e); });
            }
        }

        _showNone() {
            this.noSelection.style.display = 'block';
            this.propButtons.style.display = 'none';
            this._clearDynamic();
            this.currentBuiltType = null;
            this.currentBuiltFields = null;
        }

        refreshValues(idx) {
            if (idx < 0 || !this.editor.rawElements[idx]) { return; }
            var el = this.editor.rawElements[idx];
            if (this.currentBuiltType !== el.type) { this.show(idx); return; }
            if (BASE_TYPES.indexOf(el.type) !== -1) {
                if (this.currentBuiltFields) this._populateBase(this.currentBuiltFields, el);
            } else {
                var strat = window.typeStrategies && window.typeStrategies[el.type];
                if (strat && typeof strat.populate === 'function') strat.populate(el);
            }
        }

        _clearDynamic() {
            if (!this.container) return;
            var dyn = this.container.querySelectorAll('.dynamic-property');
            for (var i = 0; i < dyn.length; i++) dyn[i].remove();
        }

        _buildBase(el) {
            var self = this;
            var p = this.baseSpec ? Promise.resolve(this.baseSpec) : this._loadBaseSpec();
            return p.then(function (spec) {
                if (!spec || !spec.properties || !spec.properties[el.type]) return;
                var fields = spec.properties[el.type];
                var needImages = fields.some(function (f) { return f.dynamic === 'imageList'; });
                var imgP = needImages ? self._ensureImageList() : Promise.resolve(null);
                return imgP.then(function () {
                    self._buildFields(fields, el, true);
                    self._populateBase(fields, el);
                    self._populateBaseFontDropdowns();
                    self.currentBuiltType = el.type;
                    self.currentBuiltFields = leafFields(fields);
                });
            });
        }

        _populateBaseFontDropdowns() {
            var go = function () {
                if (window.donnotec && typeof window.donnotec.populateAllFontDropdowns === 'function') {
                    window.donnotec.populateAllFontDropdowns();
                }
            };
            if (window.donnotec && window.donnotec.customFonts && window.donnotec.customFonts.length > 0) {
                go();
                return;
            }
            var tries = 0;
            var iv = setInterval(function () {
                if ((window.donnotec && window.donnotec.customFonts && window.donnotec.customFonts.length > 0) || ++tries > 20) {
                    clearInterval(iv);
                    go();
                }
            }, 100);
        }

        _buildFields(fields, el, isBase) {
            var self = this;
            var leaves = leafFields(fields);
            for (var i = 0; i < leaves.length; i++) {
                var f = leaves[i];
                if (isBase && f.dynamic === 'imageList') { this._buildImageSelect(f); continue; }
                var wrapper = document.createElement('div');
                wrapper.className = 'dynamic-property';
                var label = document.createElement('label');
                label.textContent = f.label || f.id;
                label.style.display = 'block';
                wrapper.appendChild(label);
                wrapper.appendChild(this._buildInput(f));
                this.container.insertBefore(wrapper, this.propButtons);
            }
        }

        _buildInput(f) {
            var el;
            if (f.type === 'select') {
                el = document.createElement('select');
                el.id = f.id;
                if (Array.isArray(f.options)) {
                    for (var i = 0; i < f.options.length; i++) {
                        var o = document.createElement('option');
                        o.value = f.options[i].value; o.textContent = f.options[i].text;
                        el.appendChild(o);
                    }
                }
            } else if (f.type === 'checkbox') {
                el = document.createElement('input');
                el.type = 'checkbox'; el.id = f.id;
            } else if (f.type === 'color') {
                el = document.createElement('input');
                el.type = 'color'; el.id = f.id;
            } else {
                el = document.createElement('input');
                el.type = f.type || 'text'; el.id = f.id;
                if (f.step) el.step = f.step;
            }
            return el;
        }

        _buildImageSelect(f) {
            var wrapper = document.createElement('div');
            wrapper.className = 'dynamic-property';
            var label = document.createElement('label');
            label.textContent = f.label || f.id; label.style.display = 'block';
            wrapper.appendChild(label);
            var sel = document.createElement('select');
            sel.id = f.id;
            var list = this.imageList || [];
            for (var i = 0; i < list.length; i++) {
                var o = document.createElement('option');
                o.value = list[i]; o.textContent = list[i];
                sel.appendChild(o);
            }
            wrapper.appendChild(sel);
            this.container.insertBefore(wrapper, this.propButtons);
        }

        _populateBase(fields, el) {
            var leaves = leafFields(fields);
            for (var i = 0; i < leaves.length; i++) {
                var f = leaves[i];
                var node = document.getElementById(f.id);
                if (!node) continue;
                var v = specPopulate(el, f);
                if (f.type === 'checkbox') node.checked = !!v;
                else node.value = v;
            }
        }

        _buildTable(el) {
            var self = this;
            var typeFolder = this.editor.loadedType;
            if (!typeFolder) return Promise.resolve();
            return this._tableSpec(typeFolder).then(function (propData) {
                if (!propData || !propData.properties || !propData.properties[el.type]) {
                    console.warn('No property definition for', el.type);
                    return;
                }
                var objProps = propData.properties[el.type];
                for (var i = 0; i < objProps.length; i++) {
                    var prop = objProps[i];
                    var wrapper = document.createElement('div');
                    wrapper.className = 'dynamic-property';
                    var label = document.createElement('label');
                    label.textContent = prop.label || prop.id;
                    label.style.display = 'block';
                    wrapper.appendChild(label);
                    var inputEl;
                    if (prop.type === 'select') {
                        inputEl = document.createElement('select');
                        inputEl.id = prop.id;
                        if (Array.isArray(prop.options)) {
                            for (var k = 0; k < prop.options.length; k++) {
                                var opt = document.createElement('option');
                                opt.value = prop.options[k].value; opt.textContent = prop.options[k].text;
                                inputEl.appendChild(opt);
                            }
                        }
                    } else if (prop.type === 'checkbox') {
                        inputEl = document.createElement('input');
                        inputEl.type = 'checkbox'; inputEl.id = prop.id;
                    } else if (prop.type === 'columns') {
                        inputEl = document.createElement('div');
                        inputEl.id = prop.id;
                    } else {
                        inputEl = document.createElement('input');
                        inputEl.type = prop.type || 'text'; inputEl.id = prop.id;
                        if (prop.step) inputEl.step = prop.step;
                    }
                    wrapper.appendChild(inputEl);
                    self.container.insertBefore(wrapper, self.propButtons);
                }
                var strat = window.typeStrategies && window.typeStrategies[el.type];
                if (strat && typeof strat.populate === 'function') strat.populate(el);
                self.currentBuiltType = el.type;
                self.currentBuiltFields = null;
            });
        }

        _bind() {
            if (this._bound || !this.container) return;
            var self = this;
            this.container.addEventListener('input', function (e) {
                var idx = activeElementIndex;
                if (idx < 0) return;
                var el = self.editor.rawElements[idx];
                if (!el || !e.target || !e.target.id) return;
                var target = e.target;
                if (BASE_TYPES.indexOf(el.type) !== -1) {
                    var spec = self.baseSpec;
                    if (!spec || !spec.properties || !spec.properties[el.type]) { self.editor.render(); return; }
                    var leaves = leafFields(spec.properties[el.type]);
                    var f = null;
                    for (var i = 0; i < leaves.length; i++) { if (leaves[i].id === target.id) { f = leaves[i]; break; } }
                    if (!f) { self.editor.render(); return; }
                    var raw = (target.type === 'checkbox') ? target.checked : target.value;
                    specWrite(el, f, raw);
                } else {
                    var val = (target.type === 'checkbox') ? (target.checked ? 'on' : '') : target.value;
                    var strat2 = window.typeStrategies && window.typeStrategies[el.type];
                    if (strat2 && typeof strat2.update === 'function') strat2.update(el, target.id, val);
                }
                self.editor.render();
            });
            this._bound = true;
        }
    }

    window.PropertyPanel = PropertyPanel;
})();