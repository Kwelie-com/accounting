(function () {
    'use strict';

    if (!window.EditorObject) throw new Error('LineObject requires window.EditorObject (load LayoutObject.js first)');

    const PPU = 3;

    class LineObject extends window.EditorObject {
        static get type() { return 'Line'; }


        bbox() {
            const x1 = +this.data.x1 || 0, x2 = +this.data.x2 || 0;
            const y1 = +this.data.y1 || 0, y2 = +this.data.y2 || 0;
            const minX = Math.min(x1, x2), maxX = Math.max(x1, x2);
            const minY = Math.min(y1, y2), maxY = Math.max(y1, y2);
            return { minX: minX, maxX: maxX, minY: minY, maxY: maxY, width: maxX - minX, height: maxY - minY };
        }

        lineMetrics(bbox, ppu) {
            const u = (typeof ppu === 'number') ? ppu : PPU;
            const b = bbox || this.bbox();
            const x1 = +this.data.x1 || 0, x2 = +this.data.x2 || 0;
            const y1 = +this.data.y1 || 0, y2 = +this.data.y2 || 0;
            const xA = (x1 - b.minX) * u, yA = (y1 - b.minY) * u;
            const xB = (x2 - b.minX) * u, yB = (y2 - b.minY) * u;
            const dx = xB - xA, dy = yB - yA;
            const lengthPx = Math.sqrt(dx * dx + dy * dy);
            const angleDeg = Math.atan2(dy, dx) * 180 / Math.PI;
            return { xA: xA, yA: yA, xB: xB, yB: yB, lengthPx: lengthPx, angleDeg: angleDeg };
        }

        handleAt(end, metrics) {
            const x = (end === 'A') ? metrics.xA : metrics.xB;
            const y = (end === 'A') ? metrics.yA : metrics.yB;
            return { left: x - 4, top: y - 4 };
        }

        move(dx, dy) {
            dx = +dx || 0; dy = +dy || 0;
            this.data.x1 = (+this.data.x1 || 0) + dx;
            this.data.y1 = (+this.data.y1 || 0) + dy;
            this.data.x2 = (+this.data.x2 || 0) + dx;
            this.data.y2 = (+this.data.y2 || 0) + dy;
        }

        resize(corner, pt) {
            if (corner === 'A') { this.data.x1 = pt.x; this.data.y1 = pt.y; }
            else if (corner === 'B') { this.data.x2 = pt.x; this.data.y2 = pt.y; }
        }

        render(ctx) {
            const doc = (typeof document !== 'undefined') ? document : null;
            if (!doc) return null;
            const u = (ctx && typeof ctx.ppu === 'number') ? ctx.ppu : PPU;
            const b = this.bbox();
            const m = this.lineMetrics(b, u);
            const lw = (+this.data.lineWidth || 1);
            const idx = (ctx && typeof ctx.idx === 'number') ? ctx.idx : null;

            const container = doc.createElement('div');
            container.className = 'element line-container';
            container.style.border = 'none';
            container.style.background = 'transparent';
            if (idx != null) container.setAttribute('data-index', String(idx));
            container.style.left = (b.minX * u) + 'px';
            container.style.top = (b.minY * u) + 'px';
            container.style.width = (b.width * u) + 'px';
            container.style.height = (b.height * u) + 'px';

            const lineDiv = doc.createElement('div');
            lineDiv.style.position = 'absolute';
            lineDiv.style.border = 'none';
            lineDiv.style.background = 'transparent';
            lineDiv.style.left = m.xA + 'px';
            lineDiv.style.top = (m.yA - (lw * u) / 2) + 'px';
            lineDiv.style.width = m.lengthPx + 'px';
            lineDiv.style.height = (lw * u) + 'px';
            lineDiv.style.transformOrigin = '0 50%';
            lineDiv.style.transform = 'rotate(' + m.angleDeg + 'deg)';
            lineDiv.style.background = window.BoxObject.rgbCss([this.data.color], this.data, ['r', 'g', 'b'], 0);
            container.appendChild(lineDiv);

            const ptA = doc.createElement('div');
            ptA.className = 'line-handle';
            const ha = this.handleAt('A', m);
            ptA.style.left = ha.left + 'px';
            ptA.style.top = ha.top + 'px';
            const ptB = doc.createElement('div');
            ptB.className = 'line-handle';
            const hb = this.handleAt('B', m);
            ptB.style.left = hb.left + 'px';
            ptB.style.top = hb.top + 'px';
            container.appendChild(ptA);
            container.appendChild(ptB);

            if (ctx && typeof ctx.onSelect === 'function') {
                container.addEventListener('pointerdown', function (e) {
                    if (typeof e.preventDefault === 'function') e.preventDefault();
                    ctx.onSelect(idx, e, { source: 'body' });
                });
                ptA.addEventListener('pointerdown', function (e) {
                    if (e && typeof e.stopPropagation === 'function') e.stopPropagation();
                    if (e && typeof e.preventDefault === 'function') e.preventDefault();
                    ctx.onSelect(idx, e, { source: 'endpoint', end: 'A' });
                });
                ptB.addEventListener('pointerdown', function (e) {
                    if (e && typeof e.stopPropagation === 'function') e.stopPropagation();
                    if (e && typeof e.preventDefault === 'function') e.preventDefault();
                    ctx.onSelect(idx, e, { source: 'endpoint', end: 'B' });
                });
            }
            return container;
        }
    }

    window.EditorObject.register('Line', LineObject);
    window.LineObject = LineObject;
})();