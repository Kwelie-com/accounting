(function () {
    'use strict';

    if (!window.EditorObject) throw new Error('TableObject requires window.EditorObject (load LayoutObject.js first)');

    class TableObject extends window.EditorObject {
        static get type() { return 'Table'; }

        strategy() {
            return (window.typeStrategies && window.typeStrategies[this.type]) || null;
        }

        render(ctx) {
            const doc = (typeof document !== 'undefined') ? document : null;
            if (!doc) return null;
            const idx = (ctx && typeof ctx.idx === 'number') ? ctx.idx : null;
            const strat = this.strategy();
            if (strat && typeof strat.render === 'function') {
                try { return strat.render(this.data, idx); }
                catch (e) {
                    const div = doc.createElement('div');
                    div.className = 'element';
                    if (idx != null) div.setAttribute('data-index', String(idx));
                    div.textContent = '(' + this.type + ' unavailable)';
                    div.style.border = '1px dashed #aaa';
                    div.style.position = 'absolute';
                    const b = (this.data.x != null) ? this.data : (this.data || {});
                    div.style.left = ((+b.x || 0) * 3) + 'px';
                    div.style.top = ((+b.y || 0) * 3) + 'px';
                    div.style.width = ((+b.width || 60) * 3) + 'px';
                    div.style.height = ((+b.height || 40) * 3) + 'px';
                    return div;
                }
            }
            const div = doc.createElement('div');
            div.className = 'element';
            if (idx != null) div.setAttribute('data-index', String(idx));
            div.textContent = '(' + this.type + ')';
            div.style.border = '1px dashed #aaa';
            div.style.position = 'absolute';
            const b2 = (this.data.x != null) ? this.data : (this.data || {});
            div.style.left = ((+b2.x || 0) * 3) + 'px';
            div.style.top = ((+b2.y || 0) * 3) + 'px';
            div.style.width = ((+b2.width || 60) * 3) + 'px';
            div.style.height = ((+b2.height || 40) * 3) + 'px';
            return div;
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
    }

    window.EditorObject.register('CFTable', TableObject);
    window.EditorObject.register('TBTable', TableObject);
    window.EditorObject.register('ISTable', TableObject);
    window.EditorObject.register('BSTable', TableObject);
    window.EditorObject.register('VRTable', TableObject);
    window.TableObject = TableObject;
})();