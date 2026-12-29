(function () {
    'use strict';

    function round2(n) { return Math.round(n * 100) / 100; }

    class PageCanvas {
        constructor(pageEl, editor) {
            this.pageEl = pageEl;
            this.editor = editor;
            this.pixelsPerUnit = 3;
            this.scale = 1.0;
            this._bound = false;
            this._pointers = (typeof Map !== 'undefined') ? new Map() : null;
            this._pinching = false;
            this._pinchStartDist = 0;
            this._pinchStartScale = 1;
            this._autoFit = true;
            this._userZoomed = false;
            this.gridSize = 5;
            this.snapEnabled = false;
            this._cmdStart = null;
            this._cmdKind = null;
            this._cmdCorner = null;
            this._pendingClick = null;
            this._lastClick = null;
        }

        _ctx(idx) {
            const self = this;
            return {
                ppu: this.pixelsPerUnit,
                idx: idx,
                imagePathBase: 'documents/images/',
                onSelect: function (i, e, info) { self._onSelect(i, e, info); },
                onResize: function (i, e, info) { self._onResize(i, e, info); }
            };
        }

        _onSelect(idx, e, info) {
            info = info || {};
            activeElementIndex = idx;
            const div = (e && e.currentTarget) ? e.currentTarget : null;
            activeElementDiv = div;
            if (info.source === 'endpoint') {
                draggingLineEnd = info.end || null;
                isDragging = false;
                offsetX = 0; offsetY = 0;
            } else {
                isDragging = true;
                draggingLineEnd = null;
                offsetX = (e && typeof e.offsetX === 'number') ? e.offsetX : 0;
                offsetY = (e && typeof e.offsetY === 'number') ? e.offsetY : 0;
            }
            resizingElementIndex = -1; resizingCorner = '';
            this.editor.select(idx);
        }

        _onResize(idx, e, info) {
            activeElementIndex = idx;
            resizingElementIndex = idx;
            resizingCorner = (info && info.corner) || 'BR';
            offsetX = (e && typeof e.offsetX === 'number') ? e.offsetX : 0;
            offsetY = (e && typeof e.offsetY === 'number') ? e.offsetY : 0;
            isDragging = false; draggingLineEnd = null;
            this.editor.select(idx);
        }

        render() {
            const doc = (typeof document !== 'undefined') ? document : null;
            if (!doc) return;
            this.pageEl.innerHTML = '';
            const els = this.editor.elements;
            if (els && els.length) {
                const idxOrder = window.LayerManager.sortedIndices(els.map(function (e) { return e.data; }));
                for (let k = 0; k < idxOrder.length; k++) {
                    const idx = idxOrder[k];
                    const obj = els[idx];
                    if (!obj) continue;
                    if (window.LayerManager.isVisible(obj.data) === false) continue;
                    const node = obj.render(this._ctx(idx));
                    if (node) {
                        if (idx != null) node.setAttribute('data-index', String(idx));
                        this.pageEl.appendChild(node);
                        this._appendLockHandle(node, idx);
                    }
                }
            }
            this._stampSelection();
        }

        _stampSelection() {
            const page = this.pageEl; if (!page) return;
            const selIdx = this.editor.selectedIdx;
            const els = this.editor.elements;
            const nodes = page.querySelectorAll('.element');
            for (let i = 0; i < nodes.length; i++) {
                const n = nodes[i];
                const idxAttr = n.getAttribute('data-index');
                const idx = (idxAttr != null) ? parseInt(idxAttr, 10) : -1;
                const sel = selIdx >= 0 && idx === selIdx;
                n.classList.toggle('is-selected', sel);
                const obj = els && els[idx];
                const data = obj && obj.data;
                n.classList.toggle('is-locked', !!(data && window.LayerManager && window.LayerManager.isLocked(data)));
                const type = data && data.type;
                let chromeOutline = false;
                if (type === 'Rect') {
                    chromeOutline = (data.style === 'F');
                } else if (type === 'BSTable' || type === 'TBTable' || type === 'ISTable' ||
                           type === 'VRTable' || type === 'CFTable') {
                    chromeOutline = true;
                }
                if (chromeOutline) {
                    n.style.borderColor = 'transparent';
                }
            }
        }

        _appendLockHandle(node, idx) {
            const doc = (typeof document !== 'undefined') ? document : null;
            if (!doc || !node || idx == null) return;
            const h = doc.createElement('div');
            h.className = 'lock-handle';
            h.setAttribute('data-index', String(idx));
            h.innerHTML = '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" ' +
                'stroke-linecap="round" stroke-linejoin="round">' +
                '<rect x="3" y="7.5" width="10" height="7" rx="1.2"/>' +
                '<path class="shackle-closed" d="M5 7.5 V5.5 a3 3 0 0 1 6 0 V7.5"/>' +
                '<path class="shackle-open" d="M5 7.5 V5.5 a3 3 0 0 1 5.4 -1.4"/>' +
                '</svg>';
            const self = this;
            h.addEventListener('pointerdown', function (e) {
                if (typeof e.stopPropagation === 'function') e.stopPropagation();
                if (typeof e.preventDefault === 'function') e.preventDefault();
                self.editor.toggleLock(idx);
            });
            h.addEventListener('mousedown', function (e) {
                if (typeof e.stopPropagation === 'function') e.stopPropagation();
                if (typeof e.preventDefault === 'function') e.preventDefault();
            });
            node.appendChild(h);
        }

        _hitStackAt(clientX, clientY) {
            const page = this.pageEl; if (!page) return [];
            const nodes = page.querySelectorAll('.element');
            const stack = [];
            for (let i = nodes.length - 1; i >= 0; i--) {
                const n = nodes[i];
                const r = n.getBoundingClientRect();
                if (clientX >= r.left && clientX <= r.right && clientY >= r.top && clientY <= r.bottom) {
                    const idxAttr = n.getAttribute('data-index');
                    const idx = (idxAttr != null) ? parseInt(idxAttr, 10) : -1;
                    if (idx >= 0) stack.push(idx);
                }
            }
            return stack;
        }

        applyPageSize(w, h) {
            if (!this.pageEl) return;
            this.pageEl.style.width = (w * this.pixelsPerUnit) + 'px';
            this.pageEl.style.height = (h * this.pixelsPerUnit) + 'px';
            this._userZoomed = false;
            if (this._autoFit) this.fitToWidth();
        }

        setScale(s) {
            this.scale = s;
            scale = s;
            if (this.pageEl) this.pageEl.style.transform = 'scale(' + s + ')';
        }

        fitToWidth() {
            if (!this.pageEl || !this.pageEl.parentElement) return;
            const pageW = parseFloat(this.pageEl.style.width) || 0;
            if (!pageW) return;
            const cont = this.pageEl.parentElement;
            const cs = (typeof getComputedStyle === 'function') ? getComputedStyle(cont) : null;
            const pad = cs ? ((parseFloat(cs.paddingLeft) || 0) + (parseFloat(cs.paddingRight) || 0)) : 0;
            const ms = (typeof getComputedStyle === 'function') ? getComputedStyle(this.pageEl) : null;
            const ml = ms ? (parseFloat(ms.marginLeft) || 0) : 0;
            const mr = ms ? (parseFloat(ms.marginRight) || 0) : 0;
            const avail = (cont.clientWidth || cont.offsetWidth || 0) - pad - ml - mr;
            if (avail <= 0) return;
            const s = this.clampScale(avail / pageW);
            this.setScale(s);
            if (this.editor && this.editor.zoomLevelSpan) this.editor.zoomLevelSpan.textContent = Math.round(s * 100) + '%';
            return s;
        }

        _dist(a, b) {
            const dx = a.x - b.x, dy = a.y - b.y;
            return Math.sqrt(dx * dx + dy * dy);
        }

        snapValue(v) {
            if (!this.snapEnabled || !this.gridSize) return v;
            return Math.round(v / this.gridSize) * this.gridSize;
        }
        toggleSnap() { this.snapEnabled = !this.snapEnabled; return this.snapEnabled; }
        setGrid(units) { this.gridSize = +units || this.gridSize; }

        clampScale(s) {
            if (!(s > 0)) s = 1;
            if (s < 0.2) s = 0.2;
            if (s > 4) s = 4;
            return s;
        }
        zoomBy(factor) {
            const s = this.clampScale((this.scale || 1) * (factor || 1));
            this.setScale(s);
            this._userZoomed = true;
            if (this.editor && this.editor.zoomLevelSpan) this.editor.zoomLevelSpan.textContent = Math.round(s * 100) + '%';
            return s;
        }

        _commitGestureCommand() {
            const start = this._cmdStart, kind = this._cmdKind, corner = this._cmdCorner;
            this._cmdStart = null; this._cmdKind = null; this._cmdCorner = null;
            if (!start || !kind || activeElementIndex < 0) return;
            const el = this.editor.elementDataAt(activeElementIndex);
            if (!el) return;
            const stack = this.editor.commandStack;
            if (!stack || typeof stack.commit !== 'function') return;
            if (kind === 'move') {
                const dx = (+el.x || 0) - (+start.x || 0);
                const dy = (+el.y || 0) - (+start.y || 0);
                if (Math.abs(dx) < 0.001 && Math.abs(dy) < 0.001) return;
                stack.commit(new window.MoveCommand(el, dx, dy, 'Move'));
            } else if (kind === 'resize') {
                const oldBox = { x: +start.x || 0, y: +start.y || 0, width: +start.width || 0, height: +start.height || 0 };
                const newBox = { x: +el.x || 0, y: +el.y || 0, width: +el.width || 0, height: +el.height || 0 };
                if (Math.abs(newBox.x - oldBox.x) < 0.001 && Math.abs(newBox.y - oldBox.y) < 0.001 &&
                    Math.abs(newBox.width - oldBox.width) < 0.001 && Math.abs(newBox.height - oldBox.height) < 0.001) return;
                stack.commit(new window.ResizeCommand(el, corner || 'BR', oldBox, newBox, 'Resize'));
            } else if (kind === 'lineEnd') {
                const end = corner;
                const oldPt = (end === 'A') ? { x: +start.x1 || 0, y: +start.y1 || 0 } : { x: +start.x2 || 0, y: +start.y2 || 0 };
                const newPt = (end === 'A') ? { x: +el.x1 || 0, y: +el.y1 || 0 } : { x: +el.x2 || 0, y: +el.y2 || 0 };
                if (Math.abs(newPt.x - oldPt.x) < 0.001 && Math.abs(newPt.y - oldPt.y) < 0.001) return;
                stack.commit(new window.LineEndpointCommand(el, end, oldPt, newPt, 'Move endpoint'));
            }
        }

        _beginInlineEdit(node, el, idx) {
            const self = this;
            const doc = (typeof document !== 'undefined') ? document : null;
            if (!doc || !node) return;
            const oldVal = (el.value != null) ? String(el.value) : '';
            node.setAttribute('contenteditable', 'true');
            node.focus();
            try {
                const r = doc.createRange(); r.selectNodeContents(node);
                const s = (typeof window !== 'undefined' && window.getSelection) ? window.getSelection() : null;
                if (s) { s.removeAllRanges(); s.addRange(r); }
            } catch (e) {}
            let committed = false;
            const onBlur = function () { finish(true); };
            const onKey = function (e) {
                if (e.key === 'Enter' && !e.shiftKey) { if (typeof e.preventDefault === 'function') e.preventDefault(); finish(true); }
                else if (e.key === 'Escape') { if (typeof e.preventDefault === 'function') e.preventDefault(); node.textContent = oldVal; finish(false); }
            };
            const coarse = (typeof window !== 'undefined' && typeof window.matchMedia === 'function'
                            && window.matchMedia('(pointer: coarse)').matches);
            const vv = (coarse && typeof window !== 'undefined' && window.visualViewport) ? window.visualViewport : null;
            const onVv = function () {
                if (node && typeof node.scrollIntoView === 'function') {
                    node.scrollIntoView({ block: 'center' });
                }
            };
            if (vv) { vv.addEventListener('resize', onVv); }
            function finish(commit) {
                if (committed) return; committed = true;
                node.removeAttribute('contenteditable');
                node.removeEventListener('blur', onBlur);
                node.removeEventListener('keydown', onKey);
                if (vv) { vv.removeEventListener('resize', onVv); }
                const newVal = (node.textContent != null) ? node.textContent : '';
                if (commit && newVal !== oldVal) {
                    const stack = self.editor.commandStack;
                    if (stack && window.PropertyChangeCommand) {
                        stack.run(new window.PropertyChangeCommand(el, 'value', oldVal, newVal, 'Edit text'));
                    } else { el.value = newVal; }
                }
                self.editor.select(idx);
                self.render();
                self.editor.refreshProperties(idx);
            }
            node.addEventListener('blur', onBlur);
            node.addEventListener('keydown', onKey);
        }

        bind() {
            if (this._bound) return;
            const self = this;
            const doc = (typeof document !== 'undefined') ? document : null;
            const win = (typeof window !== 'undefined') ? window : null;
            if (!doc) return;

            function recordPointer(e) {
                if (!self._pointers || !e || e.pointerId == null) return;
                if (self.pageEl && e.target && typeof self.pageEl.contains === 'function'
                    && !self.pageEl.contains(e.target)) return;
                self._pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
                if (self._pointers.size === 2) {
                    const pts = Array.from(self._pointers.values());
                    self._pinchStartDist = self._dist(pts[0], pts[1]) || 1;
                    self._pinchStartScale = self.scale || 1;
                    self._pinching = true;
                    isDragging = false; draggingLineEnd = null;
                    resizingElementIndex = -1; resizingCorner = '';
                    self._pendingClick = null; self._lastClick = null;
                }
            }
            function removePointer(e) {
                if (!self._pointers || !e || e.pointerId == null) return;
                self._pointers.delete(e.pointerId);
                if (self._pointers.size < 2) self._pinching = false;
            }

            doc.addEventListener('pointerdown', function (e) {
                recordPointer(e);
                if (self._pinching) { self._cmdStart = null; self._cmdKind = null; self._cmdCorner = null; return; }
                if (activeElementIndex >= 0 && (isDragging || resizingElementIndex >= 0 || draggingLineEnd)) {
                    const el = self.editor.elementDataAt(activeElementIndex);
                    if (el) {
                        if (el.type === 'Line' && draggingLineEnd) {
                            self._cmdKind = 'lineEnd'; self._cmdCorner = draggingLineEnd;
                            self._cmdStart = { x1: el.x1, y1: el.y1, x2: el.x2, y2: el.y2 };
                        } else if (resizingElementIndex >= 0) {
                            self._cmdKind = 'resize'; self._cmdCorner = resizingCorner || 'BR';
                            self._cmdStart = { x: el.x, y: el.y, width: el.width, height: el.height };
                        } else if (isDragging && el.type !== 'Line') {
                            self._cmdKind = 'move'; self._cmdStart = { x: el.x, y: el.y };
                        } else {
                            self._cmdKind = null; self._cmdStart = null;
                        }
                    }
                }
                self._pendingClick = { x: e.clientX, y: e.clientY, moved: false,
                                       hitStack: self._hitStackAt(e.clientX, e.clientY) };
            });
            doc.addEventListener('pointercancel', removePointer);

            doc.addEventListener('pointermove', function (e) {
                if (self._pinching && self._pointers && self._pointers.size >= 2) {
                    self._pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
                    const pts = Array.from(self._pointers.values());
                    const dist = self._dist(pts[0], pts[1]);
                    let s = (self._pinchStartScale || 1) * (dist / (self._pinchStartDist || 1));
                    if (s < 0.2) s = 0.2;
                    if (s > 4) s = 4;
                    self.setScale(s);
                    self._userZoomed = true;
                    return;
                }
                if (self._pendingClick) {
                    const dx = e.clientX - self._pendingClick.x, dy = e.clientY - self._pendingClick.y;
                    if (dx * dx + dy * dy > 9) self._pendingClick.moved = true;
                }
                if (!isDragging && !draggingLineEnd && resizingElementIndex < 0) return;
                if (activeElementIndex < 0) return;
                const el = self.editor.elementDataAt(activeElementIndex);
                if (!el) return;
                if (window.LayerManager && window.LayerManager.isLocked(el)) return;
                const rect = self.pageEl.getBoundingClientRect();
                const mouseX = (e.clientX - rect.left) / self.scale;
                const mouseY = (e.clientY - rect.top) / self.scale;
                if (draggingLineEnd && el.type === 'Line') {
                    if (draggingLineEnd === 'A') { el.x1 = self.snapValue(round2(mouseX / 3)); el.y1 = self.snapValue(round2(mouseY / 3)); }
                    else { el.x2 = self.snapValue(round2(mouseX / 3)); el.y2 = self.snapValue(round2(mouseY / 3)); }
                    self.render(); self.editor.refreshProperties(activeElementIndex);
                    return;
                }
                if (resizingElementIndex >= 0 && resizingCorner === 'BR') {
                    let newW = (mouseX / 3) - (el.x || 0);
                    let newH = (mouseY / 3) - (el.y || 0);
                    if (newW < 1) newW = 1;
                    if (newH < 1) newH = 1;
                    el.width = self.snapValue(round2(newW)); el.height = self.snapValue(round2(newH));
                    self.render(); self.editor.refreshProperties(resizingElementIndex);
                    return;
                }
                if (isDragging && el.type !== 'Line') {
                    const newLeft = (mouseX - offsetX);
                    const newTop = (mouseY - offsetY);
                    el.x = self.snapValue(round2(newLeft / 3)); el.y = self.snapValue(round2(newTop / 3));
                    self.render(); self.editor.refreshProperties(activeElementIndex);
                }
            });

            doc.addEventListener('pointerup', function (e) {
                const wasPinching = self._pinching;
                removePointer(e);
                if (!wasPinching) {
                    if ((e.pointerType === 'touch' || e.pointerType === 'pen') && self._pendingClick
                        && self._pendingClick.moved && self._pendingClick.hitStack
                        && self._pendingClick.hitStack.length === 0
                        && !isDragging && resizingElementIndex < 0 && !draggingLineEnd) {
                        const sdx = e.clientX - self._pendingClick.x;
                        const sdy = e.clientY - self._pendingClick.y;
                        if (Math.abs(sdx) > 50 && Math.abs(sdy) < 30) {
                            self._pendingClick = null;
                            if (sdx < 0) self.editor.nextPage(); else self.editor.prevPage();
                            return;
                        }
                    }
                    self._commitGestureCommand();
                    isDragging = false;
                    draggingLineEnd = null;
                    resizingElementIndex = -1;
                    resizingCorner = '';
                    if (self._pendingClick && !self._pendingClick.moved) {
                        const pc = self._pendingClick;
                        const stack = pc.hitStack;
                        if (stack && stack.length > 1 &&
                            self._lastClick &&
                            Math.abs(pc.x - self._lastClick.x) <= 3 && Math.abs(pc.y - self._lastClick.y) <= 3) {
                            const prev = self._lastClick.selIdx;
                            let pos = stack.indexOf(prev);
                            if (pos < 0) pos = 0;
                            const next = stack[(pos + 1) % stack.length];
                            self.editor.select(next);
                            self._lastClick = { x: pc.x, y: pc.y, selIdx: next };
                        } else if (stack && stack.length > 1) {
                            self._lastClick = { x: pc.x, y: pc.y, selIdx: self.editor.selectedIdx };
                        } else {
                            self._lastClick = null;
                        }
                    } else {
                        self._lastClick = null;
                    }
                    self._pendingClick = null;
                }
            });

            doc.addEventListener('wheel', function (e) {
                if (!e.ctrlKey) return;
                if (typeof e.preventDefault === 'function') e.preventDefault();
                const factor = (e.deltaY < 0) ? 1.1 : (1 / 1.1);
                self.zoomBy(factor);
            }, { passive: false });

            this.pageEl.addEventListener('dblclick', function (e) {
                const node = (e.target && typeof e.target.closest === 'function') ? e.target.closest('.element') : null;
                if (!node) return;
                const idxAttr = node.getAttribute('data-index');
                if (idxAttr == null) return;
                const idx = parseInt(idxAttr, 10);
                const el = self.editor.elementDataAt(idx);
                if (!el) return;
                if (el.type !== 'Cell' && el.type !== 'MultiCell' && el.type !== 'Text') return;
                self._beginInlineEdit(node, el, idx);
            });

            this.pageEl.addEventListener('pointerdown', function (e) {
                if (e.target === self.pageEl) self.editor.select(-1);
            });

            if (win) {
                win.addEventListener('resize', function () {
                    if (self._autoFit && !self._userZoomed) self.fitToWidth();
                });
            }
            this._bound = true;
        }
    }

    window.PageCanvas = PageCanvas;
})();