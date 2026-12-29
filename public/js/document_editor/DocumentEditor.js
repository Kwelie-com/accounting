(function () {
    'use strict';

    function round2(n) { return Math.round(n * 100) / 100; }

    var BASE_TYPES = ['Line', 'Rect', 'Cell', 'MultiCell', 'Image', 'Text'];

    function baseDefaults(type, id) {
        var e = { type: type, id: id };
        switch (type) {
            case 'Line':
                e.x1 = 10; e.y1 = 10; e.x2 = 60; e.y2 = 10; e.lineWidth = 1; e.r = 0; e.g = 0; e.b = 0; break;
            case 'Rect':
                e.x = 20; e.y = 20; e.width = 40; e.height = 30; e.style = 'D'; e.lineWidth = 0.2;
                e.r = 0; e.g = 0; e.b = 0; e.fillR = 255; e.fillG = 255; e.fillB = 255; break;
            case 'Cell':
                e.x = 20; e.y = 20; e.width = 40; e.height = 10; e.value = 'New Cell';
                e.fontFamily = 'Helvetica'; e.fontStyle = ''; e.fontSize = 12;
                e.r = 0; e.g = 0; e.b = 0; e.fillR = 255; e.fillG = 255; e.fillB = 255;
                e.borderLeft = true; e.borderTop = true; e.borderRight = true; e.borderBottom = true; break;
            case 'MultiCell':
                e.width = 40; e.height = 15; e.value = 'New MultiCell';
                e.fontFamily = 'Helvetica'; e.fontStyle = ''; e.fontSize = 12;
                e.borderLeft = true; e.borderTop = true; e.borderRight = true; e.borderBottom = true;
                e.fillR = 255; e.fillG = 255; e.fillB = 255; e.r = 0; e.g = 0; e.b = 0; break;
            case 'Image':
                e.image = ''; e.x = 25; e.y = 25; e.width = 30; e.height = 20; e.imgType = '';
                e.r = 0; e.g = 0; e.b = 0; break;
            case 'Text':
                e.x = 30; e.y = 30; e.value = 'New Text';
                e.fontFamily = 'Helvetica'; e.fontStyle = ''; e.fontSize = 12; e.r = 0; e.g = 0; e.b = 0; break;
        }
        return e;
    }

    class DocumentEditor {
        constructor() {
            this.layoutSelect = document.getElementById('layout-select');
            this.pageSizeSelect = document.getElementById('page-size-select');
            this.orientationSel = document.getElementById('orientation-select');
            this.pageDiv = document.getElementById('page');
            this.zoomLevelSpan = document.getElementById('zoom-level');
            this.objectListSel = document.getElementById('object-list');
            this.propertyBox = document.getElementById('property-box');
            this.typeSelect = document.getElementById('type-select');

            currentLayout = { pageWidth: 210, pageHeight: 297, orientation: 'P', elements: [], type: '', dialogData: {} };
            this.rawElements = currentLayout.elements;
            this.elements = [];
            this.selectedIdx = -1;
            this.loadedType = null;
            this.currentTypeConfig = null;
            this.nextObjectId = 1;
            this.commandStack = new window.CommandStack();
            this._propMinimized = false;
            this.docModel = new window.DocumentModel(currentLayout.elements);

            this.pageCanvas = new window.PageCanvas(this.pageDiv, this);
            this.toolbar = new window.Toolbar(
                document.getElementById('toolbar'), document.getElementById('toolbar-contents'),
                this.typeSelect, document.getElementById('toolbar-toggle'), this);
            this.propertyPanel = new window.PropertyPanel(
                this.propertyBox, document.getElementById('no-selection'),
                document.getElementById('prop-buttons'), this);

            this._wireTopBar();
            this._wireKeyboard();
            this.pageCanvas.bind();

            this.updatePageSizeFromSelects();
            this.select(-1);
            this.updateButtonStates();
            this.refreshObjectList();

            var self = this;
            this.toolbar.loadAvailableTypes().then(function () { });
        }

        _syncElements() {
            this.rawElements = currentLayout.elements;
            this.elements = currentLayout.elements.map(function (d) { return window.EditorObject.fromData(d); });
        }

        elementDataAt(idx) {
            return (idx >= 0 && this.rawElements && this.rawElements[idx]) ? this.rawElements[idx] : null;
        }

        render() { this.pageCanvas.render(); }

        select(idx) {
            this.selectedIdx = idx;
            activeElementIndex = idx;
            this.propertyPanel.show(idx);
            if (this.pageCanvas && this.pageCanvas._stampSelection) this.pageCanvas._stampSelection();
            if (this.objectListSel) {
                var el = (idx >= 0) ? this.elementDataAt(idx) : null;
                this.objectListSel.value = (el && el.id != null) ? String(el.id) : '';
            }
        }
        refreshProperties(idx) { this.propertyPanel.refreshValues(idx); }

        toggleLock(idx) {
            if (idx == null) idx = this.selectedIdx;
            const el = this.elementDataAt(idx);
            if (!el) return;
            el.locked = !window.LayerManager.isLocked(el);
            if (this.pageCanvas && this.pageCanvas._stampSelection) this.pageCanvas._stampSelection();
        }

        addBaseElement(type) {
            var e = baseDefaults(type, this.nextObjectId);
            this.nextObjectId++; nextObjectId = this.nextObjectId;
            currentLayout.elements.push(e);
            this._syncElements();
            this.render();
            this.select(currentLayout.elements.length - 1);
            this.updateButtonStates();
            this.refreshObjectList();
        }

        addTypeObject(objectType) {
            if (!currentLayout.type) { alert('No type selected.'); return; }
            if (typeof window.typeObjectCreators[objectType] !== 'function') {
                alert('No creator for object type: ' + objectType); return;
            }
            var newObj = window.typeObjectCreators[objectType](this.nextObjectId);
            this.nextObjectId++; nextObjectId = this.nextObjectId;
            currentLayout.elements.push(newObj);
            this._syncElements();
            this.render();
            this.select(currentLayout.elements.length - 1);
            this.updateButtonStates();
            this.refreshObjectList();
        }

        deleteSelected() {
            if (this.selectedIdx < 0) return;
            currentLayout.elements.splice(this.selectedIdx, 1);
            this.selectedIdx = -1; activeElementIndex = -1;
            this._syncElements();
            this.render();
            this.select(-1);
            this.updateButtonStates();
            this.refreshObjectList();
        }

        _afterCommand() {
            currentLayout.elements = this.docModel.currentElements();
            this.rawElements = currentLayout.elements;
            this._syncElements();
            this.render();
            if (this.selectedIdx >= 0 && this.selectedIdx < (this.rawElements || []).length) {
                this.refreshProperties(this.selectedIdx);
            }
            this.updateButtonStates();
            this.refreshObjectList();
        }
        undo() { const cmd = this.commandStack.undo(); if (cmd) this._afterCommand(); return cmd; }
        redo() { const cmd = this.commandStack.redo(); if (cmd) this._afterCommand(); return cmd; }

        addPage() {
            this.commandStack.run(new window.AddPageCommand(this.docModel));
            currentLayout.elements = this.docModel.currentElements();
            this.rawElements = currentLayout.elements;
            this._syncElements(); this.render(); this.select(-1);
            this.updateButtonStates(); this.refreshObjectList();
        }
        removePage() {
            if (!this.docModel.canRemovePage()) { alert('Cannot remove the only remaining page.'); return; }
            this.commandStack.run(new window.RemovePageCommand(this.docModel, null));
            currentLayout.elements = this.docModel.currentElements();
            this.rawElements = currentLayout.elements;
            this._syncElements(); this.render(); this.select(-1);
            this.updateButtonStates(); this.refreshObjectList();
        }
        setPage(idx) {
            if (!this.docModel.setPage(idx)) return;
            currentLayout.elements = this.docModel.currentElements();
            this.rawElements = currentLayout.elements;
            this._syncElements(); this.render(); this.select(-1);
            this.updateButtonStates(); this.refreshObjectList();
        }
        nextPage() { this.setPage(this.docModel.currentPage + 1); }
        prevPage() { this.setPage(this.docModel.currentPage - 1); }

        _resetDocModel() {
            this.docModel = new window.DocumentModel(currentLayout.elements);
            this.commandStack.clear();
        }

        toggleSnap() {
            const on = this.pageCanvas.toggleSnap();
            if (this.pageDiv && this.pageDiv.classList) this.pageDiv.classList.toggle('snap-grid', on);
            return on;
        }

        async loadType(newType) {
            var self = this;
            if (!newType) {
                if (this.loadedType) {
                    if (!confirm("Switching to no type will remove all objects from type '" + this.loadedType + "'. Continue?")) {
                        this.typeSelect.value = this.loadedType; return;
                    }
                    this.removeOldTypedObjects();
                    this.toolbar.clearTypeToolbar();
                    currentLayout.type = '';
                    this.loadedType = null; loadedType = null;
                    this.currentTypeConfig = null;
                    this.render(); this.refreshObjectList();
                }
                return;
            }
            if (this.loadedType && this.loadedType !== newType) {
                if (!confirm("Changing from type '" + this.loadedType + "' to '" + newType + "' will remove old typed objects. Proceed?")) {
                    this.typeSelect.value = this.loadedType; return;
                }
                this.removeOldTypedObjects();
                this.toolbar.clearTypeToolbar();
            }
            try {
                var resp = await fetch('documents/type/' + newType + '/type.json?_=' + Date.now());
                var cfg = await resp.json();
                this.loadedType = newType; loadedType = newType;
                this.currentTypeConfig = cfg;
                currentLayout.type = newType;
                await this.toolbar.loadTypeToolbar(cfg.toolbar);
                if (cfg.objectsJs) await this.toolbar.loadTypeObjectsJs(newType, cfg.objectsJs);
                this._syncElements();
                this.render();
                this.refreshObjectList();
            } catch (err) {
                console.error('Error loading type config:', err);
                alert("Failed to load type config for '" + newType + "'");
                this.typeSelect.value = this.loadedType || '';
            }
        }

        removeOldTypedObjects() {
            currentLayout.elements = currentLayout.elements.filter(function (el) {
                return BASE_TYPES.indexOf(el.type) !== -1;
            });
            this._syncElements();
            this.render();
            this.refreshObjectList();
        }

        async loadLayout(filename) {
            var self = this;
            filename = (filename || '').trim();
            if (!filename) {
                document.getElementById('btn-delete-layout').disabled = true;
                currentLayout = { pageWidth: 210, pageHeight: 297, orientation: 'P', elements: [], type: '', dialogData: {} };
                this.rawElements = currentLayout.elements;
                this._resetDocModel();
                this._syncElements();
                this.render(); this.select(-1);
                this.updateButtonStates(); this.refreshObjectList();
                return;
            }
            document.getElementById('btn-delete-layout').disabled = false;
            try {
                var r = await fetch('documents/' + filename + '?_=' + Date.now());
                var data = await r.json();
                if (data.type) {
                    await this.loadType(data.type);
                    this.typeSelect.value = data.type;
                } else {
                    this.loadedType = null; loadedType = null;
                    this.currentTypeConfig = null;
                    currentLayout.type = '';
                }
                currentLayout = window.EditorSerializer.deserialize(data);
                if (!currentLayout.dialogData) currentLayout.dialogData = {};
                this.rawElements = currentLayout.elements;
                this._resetDocModel();
                var maxId = 0;
                (data.elements || []).forEach(function (el) { if (el.id && el.id > maxId) maxId = el.id; });
                this.nextObjectId = maxId + 1; nextObjectId = this.nextObjectId;
                this.pageSizeSelect.value = this._guessSizeFromLayout(data.pageWidth, data.pageHeight);
                this.orientationSel.value = (data.orientation === 'L') ? 'L' : 'P';
                this.updatePageSizeFromSelects();
                this._syncElements();
                this.render(); this.select(-1);
                this.updateButtonStates(); this.refreshObjectList();
            } catch (err) {
                alert('Error loading layout: ' + err);
            }
        }

        _guessSizeFromLayout(w, h) {
            if ((w === 210 && h === 297) || (w === 297 && h === 210)) return 'A4';
            if ((w === 297 && h === 420) || (w === 420 && h === 297)) return 'A3';
            if ((w === 216 && h === 279) || (w === 279 && h === 216)) return 'Letter';
            return 'Custom';
        }

        _postSave(filename) {
            var payload = window.EditorSerializer.serialize(currentLayout);
            return fetch('document_editor.php?action=saveLayout', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN || '' },
                body: JSON.stringify({ filename: filename, data: payload })
            }).then(function (r) { return r.json(); });
        }

        save() {
            if (!currentLayout.type) { alert('Cannot save layout: please select a Type first.'); return; }
            var layoutName = this.layoutSelect.value.trim();
            if (!layoutName) {
                layoutName = prompt('Enter new layout name (no extension):', 'my_layout');
                if (!layoutName) return;
                layoutName = layoutName.replace(/[^a-zA-Z0-9_-]/g, '_');
            }
            this._postSave(layoutName).then(this._onSaveResult.bind(this, layoutName))
                .catch(function (e) { alert('Save error: ' + e); });
        }

        newSave() {
            if (!currentLayout.type) { alert('Cannot save layout: please select a Type first.'); return; }
            var layoutName = prompt('Enter new layout name (no extension):', 'my_layout');
            if (!layoutName) return;
            layoutName = layoutName.replace(/[^a-zA-Z0-9_-]/g, '_');
            this._postSave(layoutName).then(this._onSaveResult.bind(this, layoutName))
                .catch(function (e) { alert('Save error: ' + e); });
        }

        _onSaveResult(layoutName, j) {
            if (j && j.success) {
                alert('Layout [' + j.filename + '] saved!');
                var found = false;
                var opts = this.layoutSelect.options;
                for (var i = 0; i < opts.length; i++) { if (opts[i].value === j.filename) found = true; }
                if (!found) {
                    var opt = document.createElement('option');
                    opt.value = j.filename; opt.textContent = j.filename;
                    this.layoutSelect.appendChild(opt);
                }
                this.layoutSelect.value = j.filename;
                document.getElementById('btn-delete-layout').disabled = false;
                this.updateButtonStates();
            } else {
                alert('Error saving: ' + ((j && j.message) || 'unknown'));
            }
        }

        deleteLayout() {
            var v = this.layoutSelect.value.trim();
            if (!v) return;
            if (!confirm("Delete layout '" + v + "'? This cannot be undone.")) return;
            fetch('document_editor.php?action=deleteLayout&filename=' + encodeURIComponent(v), {
                method: 'POST', headers: { 'X-CSRF-Token': window.CSRF_TOKEN || '' }
            }).then(function (r) { return r.json(); })
              .then(this._onDeleteResult.bind(this, v))
              .catch(function (e) { alert('Delete error: ' + e); });
        }
        _onDeleteResult(v, j) {
            if (j && j.success) {
                alert('Deleted layout [' + j.filename + ']!');
                var opts = this.layoutSelect.options;
                for (var i = 0; i < opts.length; i++) { if (opts[i].value === j.filename) opts[i].remove(); }
                this.layoutSelect.value = '';
                currentLayout = { pageWidth: 210, pageHeight: 297, orientation: 'P', elements: [], type: '', dialogData: {} };
                this.rawElements = currentLayout.elements;
                this._resetDocModel();
                this._syncElements();
                this.render(); this.select(-1);
                this.updateButtonStates(); this.refreshObjectList();
            } else {
                alert('Error deleting: ' + ((j && j.message) || 'unknown'));
            }
        }

        async generate() {
            if (!currentLayout.type) { alert('No type selected. Cannot generate PDF.'); return; }
            try {
                var resp = await fetch('document_editor.php?action=showTypeDialog&typeFolder=' + encodeURIComponent(currentLayout.type) + '&_=' + Date.now());
                var j = await resp.json();
                if (!j.success) { if (!j.message) j.message = 'No type dialog.'; console.warn('No type dialog:', j.message); this.postLayoutToPdf(); return; }
                this.showTypeDialog(j.dialog, j.dialogCss || '');
            } catch (err) { console.error('Error retrieving dialog:', err); this.postLayoutToPdf(); }
        }

        postLayoutToPdf() {
            var f = document.createElement('form');
            f.method = 'POST'; f.action = 'document_display_pdf.php'; f.target = '_blank';
            var inp = document.createElement('input');
            inp.type = 'hidden'; inp.name = 'layoutJSON'; inp.value = JSON.stringify(currentLayout);
            f.appendChild(inp); document.body.appendChild(f); f.submit();
        }

        showTypeDialog(dialogObj, dialogCss) {
            var strat = window.typeStrategies && window.typeStrategies[currentLayout.type];
            var dlg = null;
            if (strat && typeof strat.dialog === 'function') dlg = strat.dialog;
            else if (window.typeFunctions && window.typeFunctions[currentLayout.type] && typeof window.typeFunctions[currentLayout.type].showTypeDialog === 'function') dlg = window.typeFunctions[currentLayout.type].showTypeDialog;
            if (dlg) dlg(dialogObj, dialogCss);
            else { console.warn('No showTypeDialog for type: ' + currentLayout.type); this.postLayoutToPdf(); }
        }

        updatePageSizeFromSelects() {
            var size = this.pageSizeSelect.value, orientation = this.orientationSel.value;
            var w = 210, h = 297;
            if (size === 'A3') { w = 297; h = 420; } else if (size === 'Letter') { w = 216; h = 279; } else if (size === 'Custom') { w = 210; h = 297; }
            if (orientation === 'L') { var t = w; w = h; h = t; }
            currentLayout.pageWidth = w; currentLayout.pageHeight = h; currentLayout.orientation = orientation;
            this.pageCanvas.applyPageSize(w, h);
            this.render();
        }
        zoomIn() {
            scale = Math.min(3, +(scale).toFixed(2) + 0.1);
            this.zoomLevelSpan.textContent = Math.round(scale * 100) + '%';
            this.pageCanvas.setScale(scale);
            this.pageCanvas._userZoomed = true;
        }
        zoomOut() {
            scale = Math.max(1, +(scale).toFixed(2) - 0.1);
            this.zoomLevelSpan.textContent = Math.round(scale * 100) + '%';
            this.pageCanvas.setScale(scale);
            this.pageCanvas._userZoomed = true;
        }

        refreshObjectList() {
            objectListSel.innerHTML = '<option value="">(none)</option>';
            currentLayout.elements.forEach(function (el) {
                if (!el.id) el.id = nextObjectId++;
                var opt = document.createElement('option');
                opt.value = el.id; opt.textContent = 'ID=' + el.id + ' [' + el.type + ']';
                objectListSel.appendChild(opt);
            });
            objectListSel.value = '';
        }
        updateButtonStates() {
            var layoutVal = this.layoutSelect.value.trim();
            var isLayoutSelected = (layoutVal !== '');
            var objectCount = currentLayout.elements.length;
            var btnNewSave = document.getElementById('btn-new-save');
            var btnDeleteLayout = document.getElementById('btn-delete-layout');
            var btnSave = document.getElementById('btn-save');
            var btnGenerate = document.getElementById('btn-generate');
            if (!isLayoutSelected && objectCount === 0) {
                btnNewSave.disabled = true; btnDeleteLayout.disabled = true; btnSave.disabled = true; btnGenerate.disabled = true;
            } else if (!isLayoutSelected && objectCount > 0) {
                btnNewSave.disabled = true; btnDeleteLayout.disabled = true; btnSave.disabled = false; btnGenerate.disabled = false;
            } else {
                btnNewSave.disabled = false; btnDeleteLayout.disabled = false; btnSave.disabled = false; btnGenerate.disabled = false;
            }
        }

        _wireTopBar() {
            var self = this;
            this.layoutSelect.addEventListener('change', function () { self.loadLayout(self.layoutSelect.value); });
            this.pageSizeSelect.addEventListener('change', function () { self.updatePageSizeFromSelects(); });
            this.orientationSel.addEventListener('change', function () { self.updatePageSizeFromSelects(); });
            document.getElementById('zoom-in').addEventListener('click', function () { self.zoomIn(); });
            document.getElementById('zoom-out').addEventListener('click', function () { self.zoomOut(); });
            var zoomFit = document.getElementById('zoom-fit');
            if (zoomFit) zoomFit.addEventListener('click', function () {
                self.pageCanvas.fitToWidth();
                self.pageCanvas._userZoomed = false;
            });
            document.getElementById('btn-save').addEventListener('click', function () { self.save(); });
            document.getElementById('btn-new-save').addEventListener('click', function () { self.newSave(); });
            document.getElementById('btn-delete-layout').addEventListener('click', function () { self.deleteLayout(); });
            document.getElementById('btn-generate').addEventListener('click', function () { self.generate(); });
            document.getElementById('btn-image-management').addEventListener('click', function () { window.location.href = 'document_image_management.php'; });
            document.getElementById('btn-font-management').addEventListener('click', function () { window.location.href = 'font_manager.php'; });
            document.getElementById('prop-delete').addEventListener('click', function () { self.deleteSelected(); });

            this.objectListSel.addEventListener('change', function (e) {
                var val = e.target.value.trim();
                if (!val) { self.select(-1); return; }
                var idx = currentLayout.elements.findIndex(function (o) { return (o.id + '' === val); });
                if (idx >= 0) { self.select(idx); self.render(); }
                else self.select(-1);
            });

            var propToggle = document.getElementById('property-toggle');
            if (propToggle) propToggle.addEventListener('click', function () {
                if (!self._propMinimized) { self.propertyBox.style.width = '30px'; propToggle.textContent = '<'; self._propMinimized = true; }
                else { self.propertyBox.style.width = '220px'; propToggle.textContent = '>'; self._propMinimized = false; }
            });
        }

        _wireKeyboard() {
            var self = this;
            var doc = (typeof document !== 'undefined') ? document : null;
            if (!doc) return;
            doc.addEventListener('keydown', function (e) {
                var t = e.target;
                if (t && (t.tagName === 'INPUT' || t.tagName === 'SELECT' || t.tagName === 'TEXTAREA' || t.isContentEditable)) return;
                var ctrl = !!(e.ctrlKey || e.metaKey);
                if (ctrl && !e.shiftKey && (e.key === 'z' || e.key === 'Z')) { e.preventDefault(); self.undo(); return; }
                if (ctrl && ((e.key === 'y' || e.key === 'Y') || (e.shiftKey && (e.key === 'z' || e.key === 'Z')))) { e.preventDefault(); self.redo(); return; }
                if (!ctrl && (e.key === 'g' || e.key === 'G')) { e.preventDefault(); self.toggleSnap(); return; }
                if (!ctrl && e.key === 'PageDown') { e.preventDefault(); self.nextPage(); return; }
                if (!ctrl && e.key === 'PageUp') { e.preventDefault(); self.prevPage(); return; }
                if (ctrl && e.shiftKey && (e.key === 'n' || e.key === 'N')) { e.preventDefault(); self.addPage(); return; }
                if (ctrl && e.shiftKey && (e.key === 'd' || e.key === 'D')) { e.preventDefault(); self.removePage(); return; }
            });
        }
    }

    window.DocumentEditor = DocumentEditor;
})();