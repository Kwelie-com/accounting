(function () {
    'use strict';

    function hasOwn(o, k) { return Object.prototype.hasOwnProperty.call(o, k); }
    function isObj(v) { return v && typeof v === 'object' && !Array.isArray(v); }

    function deserialize(input) {
        var layout = input;
        if (typeof input === 'string') {
            try { layout = JSON.parse(input); }
            catch (e) { return null; }
        }
        if (typeof window !== 'undefined' && typeof window.normalizeLayout === 'function') {
            window.normalizeLayout(layout);
        }
        return layout;
    }

    function serialize(layout) {
        if (!isObj(layout)) return layout;
        var out = JSON.parse(JSON.stringify(layout));
        if (!hasOwn(out, 'schemaVersion') || !out.schemaVersion) {
            out.schemaVersion = 3;
        }
        return out;
    }

    function validate(layout) {
        var result = { valid: true, total: 0, byType: {}, errors: [] };
        if (!isObj(layout) || !Array.isArray(layout.elements)) return result;
        var validator = (typeof window !== 'undefined' && typeof window.validateLayoutObject === 'function')
            ? window.validateLayoutObject : null;
        for (var i = 0; i < layout.elements.length; i++) {
            var el = layout.elements[i];
            var t = (isObj(el) && el.type) ? el.type : '(none)';
            result.total++;
            result.byType[t] = (result.byType[t] || 0) + 1;
            if (!validator) continue;
            var v = validator(el);
            if (!v.valid) {
                result.valid = false;
                result.errors.push({ index: i, type: t, errors: v.errors });
            }
        }
        return result;
    }

    function load(input) {
        var layout = deserialize(input);
        if (layout === null) {
            return { layout: null, valid: false, total: 0, byType: {}, errors: [{ index: -1, type: '', errors: ['invalid JSON'] }] };
        }
        var v = validate(layout);
        return { layout: layout, valid: v.valid, total: v.total, byType: v.byType, errors: v.errors };
    }

    window.LayoutSerializer = {
        deserialize: deserialize,
        serialize: serialize,
        validate: validate,
        load: load
    };
})();