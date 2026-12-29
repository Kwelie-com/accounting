(function () {
    'use strict';

    var Base = (typeof window !== 'undefined') ? window.LayoutObject : null;
    if (typeof Base !== 'function') {
        throw new Error('document_editor/LayoutObject.js: window.LayoutObject missing — load object_schema.js first');
    }

    var registry = {};

    class EditorObject extends Base {
        move(dx, dy) {
            if (!isFinite(dx) || !isFinite(dy)) return this;
            this.data.x = (this.data.x || 0) + dx;
            this.data.y = (this.data.y || 0) + dy;
            return this;
        }

        resize(corner, box) {
            if (!box) return this;
            this.data.x = box.x;
            this.data.y = box.y;
            this.data.width = box.width;
            this.data.height = box.height;
            return this;
        }

        get z()       { return (typeof this.data.z === 'number')      ? this.data.z      : 0; }
        get visible() { return (typeof this.data.visible === 'boolean') ? this.data.visible : true; }
        get locked()  { return (typeof this.data.locked === 'boolean')  ? this.data.locked  : true; }

        render(ctx) { }

        static register(type, klass) {
            if (!type || typeof klass !== 'function') {
                throw new Error('EditorObject.register: type + constructor required');
            }
            registry[type] = klass;
        }

        static classFor(type) { return registry[type] || EditorObject; }

        static get types() { return Object.keys(registry); }

        static fromData(data) {
            var d = (data && typeof data === 'object') ? data : {};
            if (typeof window !== 'undefined' && typeof window.normalizeElement === 'function') {
                window.normalizeElement(d);
            }
            var Klass = EditorObject.classFor(d.type);
            return new Klass(d);
        }
    }

    window.EditorObject = EditorObject;
})();