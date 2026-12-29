(function () {
    'use strict';

    if (!window.BoxObject) throw new Error('RectObject requires window.BoxObject (load BoxObject.js first)');

    const PPU = 3;

    class RectObject extends window.BoxObject {
        static get type() { return 'Rect'; }

        rectStyle(ppu) {
            const u = (typeof ppu === 'number') ? ppu : PPU;
            const drawColor = window.BoxObject.rgbCss(
                [this.data.border && this.data.border.color, this.data.color],
                this.data, ['r', 'g', 'b'], 0);
            const fillColor = window.BoxObject.rgbCss(
                [this.data.fill && this.data.fill.color, this.data.fillColor],
                this.data, ['fillR', 'fillG', 'fillB'], 255);
            const lwRaw = (this.data.border && this.data.border.width != null)
                ? this.data.border.width : (+this.data.lineWidth || 0.2);
            const lw = lwRaw * u;
            const style = this.data.style || 'D';
            let background, border;
            if (style === 'D') { background = 'transparent'; border = lw + 'px solid ' + drawColor; }
            else if (style === 'F') { background = fillColor; border = '1px dashed #aaa'; }
            else { background = fillColor; border = lw + 'px solid ' + drawColor; }
            return { background: background, border: border, drawColor: drawColor, fillColor: fillColor, lineWidthPx: lw };
        }

        render(ctx) {
            const doc = (typeof document !== 'undefined') ? document : null;
            if (!doc) return null;
            const idx = (ctx && typeof ctx.idx === 'number') ? ctx.idx : null;
            const div = doc.createElement('div');
            div.className = 'element';
            div.textContent = 'Rect';
            this.applyBoxStyle(div, idx, ctx && ctx.ppu);
            const s = this.rectStyle(ctx && ctx.ppu);
            div.style.background = s.background;
            div.style.border = s.border;
            this.appendResizeHandle(div, ctx, idx);
            this.wireDrag(div, ctx, idx);
            return div;
        }
    }

    window.EditorObject.register('Rect', RectObject);
    window.RectObject = RectObject;
})();