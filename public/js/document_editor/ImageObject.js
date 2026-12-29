(function () {
    'use strict';

    if (!window.BoxObject) throw new Error('ImageObject requires window.BoxObject (load BoxObject.js first)');

    class ImageObject extends window.BoxObject {
        static get type() { return 'Image'; }

        backgroundCss(imagePathBase) {
            const base = imagePathBase || 'documents/images/';
            if (this.data.image) {
                return "url('" + base + this.data.image + "') center center / cover no-repeat";
            }
            return '#eee';
        }

        render(ctx) {
            const doc = (typeof document !== 'undefined') ? document : null;
            if (!doc) return null;
            const idx = (ctx && typeof ctx.idx === 'number') ? ctx.idx : null;
            const div = doc.createElement('div');
            div.className = 'element';
            this.applyBoxStyle(div, idx, ctx && ctx.ppu);
            const bg = this.backgroundCss(ctx && ctx.imagePathBase);
            if (this.data.image) {
                div.style.background = bg;
            } else {
                div.textContent = '(Image?)';
                div.style.background = bg;
            }
            this.appendResizeHandle(div, ctx, idx);
            this.wireDrag(div, ctx, idx);
            return div;
        }
    }

    window.EditorObject.register('Image', ImageObject);
    window.ImageObject = ImageObject;
})();