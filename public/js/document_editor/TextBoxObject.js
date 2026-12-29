(function () {
    'use strict';

    if (!window.BoxObject) throw new Error('TextBoxObject requires window.BoxObject (load BoxObject.js first)');

    const PPU = 3;

    class TextBoxObject extends window.BoxObject {
        static get type() { return 'Text'; }


        textColor() {
            return window.BoxObject.rgbCss([this.data.textColor], this.data, ['textR', 'textG', 'textB'], 0);
        }
        borderColor() {
            return window.BoxObject.rgbCss(
                [this.data.border && this.data.border.color, this.data.color],
                this.data, ['r', 'g', 'b'], 0);
        }
        fillColor() {
            return window.BoxObject.rgbCss(
                [this.data.fill && this.data.fill.color, this.data.fillColor],
                this.data, ['fillR', 'fillG', 'fillB'], 255);
        }
        fillEnabled() {
            var f = this.data.fill;
            if (f && typeof f === 'object') return !!f.enabled;
            return !!f;
        }
        sideBorder(side, bw) {
            var sn = side.replace('border', '').toLowerCase();
            var nest = this.data.border && this.data.border[sn];
            var on = (nest !== undefined && nest !== null) ? !!nest : !!this.data[side];
            return on ? (bw + 'px solid ' + this.borderColor()) : 'none';
        }
        alignText() {
            const a = this.data.align;
            if (a === 'C') return 'center';
            if (a === 'R') return 'right';
            return 'left';
        }
        fontCss(ppu) {
            return {
                fontFamily: this.data.fontFamily || 'Helvetica',
                fontSize: (+this.data.fontSize || 12) + 'px'
            };
        }

        render(ctx) {
            const doc = (typeof document !== 'undefined') ? document : null;
            if (!doc) return null;
            const idx = (ctx && typeof ctx.idx === 'number') ? ctx.idx : null;
            const type = this.type;
            const div = doc.createElement('div');
            div.className = 'element';

            if (type === 'Text') {
                div.innerHTML = this.data.value || 'Text';
                const b = this.box();
                const u = (ctx && typeof ctx.ppu === 'number') ? ctx.ppu : PPU;
                div.style.left = (b.x * u) + 'px';
                div.style.top = (b.y * u) + 'px';
                div.style.width = 'auto';
                div.style.height = 'auto';
                if (idx != null) div.setAttribute('data-index', String(idx));
                const f = this.fontCss(ctx && ctx.ppu);
                div.style.fontFamily = f.fontFamily;
                div.style.fontSize = f.fontSize;
                div.style.color = window.BoxObject.rgbCss([this.data.color], this.data, ['r', 'g', 'b'], 0);
                this.wireDrag(div, ctx, idx);
                return div;
            }

            div.innerHTML = this.data.value || '??';
            this.applyBoxStyle(div, idx, ctx && ctx.ppu);
            const f = this.fontCss(ctx && ctx.ppu);
            div.style.color = this.textColor();
            div.style.fontFamily = f.fontFamily;
            div.style.fontSize = f.fontSize;
            const lwRaw = (this.data.border && this.data.border.width != null)
                ? this.data.border.width : (+this.data.lineWidth || 0.2);
            const bw = lwRaw * ((ctx && typeof ctx.ppu === 'number') ? ctx.ppu : PPU);
            div.style.borderLeft = this.sideBorder('borderLeft', bw);
            div.style.borderTop = this.sideBorder('borderTop', bw);
            div.style.borderRight = this.sideBorder('borderRight', bw);
            div.style.borderBottom = this.sideBorder('borderBottom', bw);
            div.style.background = this.fillEnabled() ? this.fillColor() : 'transparent';
            div.style.textAlign = this.alignText();
            this.appendResizeHandle(div, ctx, idx);
            this.wireDrag(div, ctx, idx);
            return div;
        }
    }

    window.EditorObject.register('Text', TextBoxObject);
    window.EditorObject.register('Cell', TextBoxObject);
    window.EditorObject.register('MultiCell', TextBoxObject);
    window.TextBoxObject = TextBoxObject;
})();