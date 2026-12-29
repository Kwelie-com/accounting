(function () {
    'use strict';

    if (!window.EditorObject) throw new Error('BoxObject requires window.EditorObject (load LayoutObject.js first)');

    const PPU = 3;

    class BoxObject extends window.EditorObject {
        static get type() { return 'Box'; }


        static hexToRgb(hex) {
            var h = String(hex || '').replace('#', '');
            if (h.length === 3) h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
            return /^[0-9a-fA-F]{6}$/.test(h)
                ? [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)]
                : null;
        }

        static rgbCss(hexArgs, el, tripletKeys, perDefault) {
            for (var i = 0; i < hexArgs.length; i++) {
                var c = BoxObject.hexToRgb(hexArgs[i]);
                if (c) return 'rgb(' + c[0] + ',' + c[1] + ',' + c[2] + ')';
            }
            return 'rgb(' + (+el[tripletKeys[0]] || perDefault) + ','
                + (+el[tripletKeys[1]] || perDefault) + ','
                + (+el[tripletKeys[2]] || perDefault) + ')';
        }


        box() {
            return {
                x: +this.data.x || 0,
                y: +this.data.y || 0,
                width: +this.data.width || 0,
                height: +this.data.height || 0
            };
        }

        pixelBox(ppu) {
            const u = (typeof ppu === 'number') ? ppu : PPU;
            const b = this.box();
            return { left: b.x * u, top: b.y * u, width: b.width * u, height: b.height * u };
        }

        move(dx, dy) {
            dx = +dx || 0; dy = +dy || 0;
            this.data.x = (+this.data.x || 0) + dx;
            this.data.y = (+this.data.y || 0) + dy;
        }

        resize(corner, newBox) {
            if (!newBox) return;
            if (newBox.x != null) this.data.x = newBox.x;
            if (newBox.y != null) this.data.y = newBox.y;
            if (newBox.width != null) this.data.width = newBox.width;
            if (newBox.height != null) this.data.height = newBox.height;
        }


        applyBoxStyle(div, idx, ppu) {
            const pb = this.pixelBox(ppu);
            div.style.left = pb.left + 'px';
            div.style.top = pb.top + 'px';
            div.style.width = pb.width + 'px';
            div.style.height = pb.height + 'px';
            if (idx != null) div.setAttribute('data-index', String(idx));
        }

        appendResizeHandle(div, ctx, idx) {
            const doc = (typeof document !== 'undefined') ? document : null;
            if (!doc) return;
            const handle = doc.createElement('div');
            handle.className = 'resize-br-handle';
            div.appendChild(handle);
            if (ctx && typeof ctx.onResize === 'function') {
                handle.addEventListener('pointerdown', function (e) {
                    if (e && typeof e.stopPropagation === 'function') e.stopPropagation();
                    if (e && typeof e.preventDefault === 'function') e.preventDefault();
                    ctx.onResize(idx, e, { corner: 'BR' });
                });
            }
            return handle;
        }

        wireDrag(div, ctx, idx) {
            if (ctx && typeof ctx.onSelect === 'function') {
                div.addEventListener('pointerdown', function (e) {
                    if (typeof e.preventDefault === 'function') e.preventDefault();
                    ctx.onSelect(idx, e, { source: 'body' });
                });
            }
        }

        render(ctx) { return null; }
    }

    window.BoxObject = BoxObject;
})();