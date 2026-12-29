(function () {
    'use strict';

    function hasOwn(obj, key) {
        return Object.prototype.hasOwnProperty.call(obj, key);
    }

    var BaseFields = {
        z:       { type: "number",  default: 0 },
        visible: { type: "boolean", default: true },
        locked:  { type: "boolean", default: true }
    };
    var TableMixin = {
        border:      { type: "object", default: { show: true, color: "#000000", width: 0.2, top: true, right: true, bottom: true, left: true } },
        headerStyle: { type: "object", default: { fontFam: "Helvetica", fontSty: "B", fontSize: 10, fontColor: "#000000", fill: true, fillColor: "#E0E0E0" } },
        dataStyle:   { type: "object", default: { fontFam: "Helvetica", fontSty: "", fontSize: 9, fontColor: "#333333", fill: "stripe", fillColor: "#FFFFFF", fillColor2: "#F7F7F7" } }
    };
    var OBJECT_SCHEMA = {
        CFTable: {
            type: 'CFTable',
            required: ['id', 'type'],
            fields: Object.assign({}, BaseFields, TableMixin, {
                id:              { type: 'number' },
                type:            { type: 'string',  default: 'CFTable' },
                x:               { type: 'number',  default: 10 },
                y:               { type: 'number',  default: 10 },
                width:           { type: 'number',  default: 190 },
                height:          { type: 'number',  default: 80 },
                columns:         { type: 'object',  default: [] },
                bind:            { type: 'string',  default: 'none' }
            }),
            legacyAliases: {
                bordershow:      'borderShow',
                bordercolor:     'borderColor',
                borderwidth:     'borderWidth',
                headerfontfam:   'headerFontFam',
                headerfontsize:  'headerFontSize',
                headerfontcolor: 'headerFontColor',
                headerfill:       'headerFill',
                headerfillcolor:  'headerFillColor',
                datafontfam:      'dataFontFam',
                datafontsize:     'dataFontSize',
                datafontcolor:    'dataFontColor',
                datafill:         'dataFill',
                datafillcolor:    'dataFillColor',
                datafillcolor2:   'dataFillColor2'
            },
            nestedAliases: {
                borderShow:      'border.show',
                borderColor:     'border.color',
                borderWidth:     'border.width',
                headerFontFam:   'headerStyle.fontFam',
                headerFontSty:   'headerStyle.fontSty',
                headerFontSize:  'headerStyle.fontSize',
                headerFontColor: 'headerStyle.fontColor',
                headerFill:      'headerStyle.fill',
                headerFillColor: 'headerStyle.fillColor',
                dataFontFam:     'dataStyle.fontFam',
                dataFontSty:     'dataStyle.fontSty',
                dataFontSize:    'dataStyle.fontSize',
                dataFontColor:   'dataStyle.fontColor',
                dataFill:        'dataStyle.fill',
                dataFillColor:   'dataStyle.fillColor',
                dataFillColor2:  'dataStyle.fillColor2'
            }
        },
        Image: {
            type: "Image",
            required: ["id", "type"],
            fields: Object.assign({}, BaseFields, {
                id: { type: "number" },
                type: { type: "string", default: "Image" },
                image: { type: "string" },
                imgType: { type: "string" },
                x: { type: "number" },
                y: { type: "number" },
                width: { type: "number" },
                height: { type: "number" },
                bind: { type: "string" }
            })
        },
        Cell: {
            type: "Cell",
            required: ["id", "type"],
            fields: Object.assign({}, BaseFields, {
                id: { type: "number" },
                type: { type: "string", default: "Cell" },
                x: { type: "number" },
                y: { type: "number" },
                width: { type: "number" },
                height: { type: "number" },
                value: { type: "string" },
                fontFamily: { type: "string" },
                fontStyle: { type: "string" },
                fontSize: { type: "number" },
                align: { type: "string" },
                color: { type: "string" },
                textColor: { type: "string" },
                border: { type: "object" },
                fill: { type: "object" },
                bind: { type: "string" }
            })
        },
        Line: {
            type: "Line",
            required: ["id", "type"],
            fields: Object.assign({}, BaseFields, {
                id: { type: "number" },
                type: { type: "string", default: "Line" },
                x1: { type: "number" },
                y1: { type: "number" },
                x2: { type: "number" },
                y2: { type: "number" },
                color: { type: "string", default: "#000000" },
                lineWidth: { type: "number", default: 1 },
                bind: { type: "string" }
            })
        },
        Text: {
            type: "Text",
            required: ["id", "type"],
            fields: Object.assign({}, BaseFields, {
                id: { type: "number" },
                type: { type: "string", default: "Text" },
                x: { type: "number" },
                y: { type: "number" },
                value: { type: "string" },
                fontFamily: { type: "string" },
                fontStyle: { type: "string" },
                fontSize: { type: "number" },
                color: { type: "string", default: "#000000" },
                bind: { type: "string" }
            })
        },
        TBTable: {
            type: "TBTable",
            required: ["id", "type"],
            fields: Object.assign({}, BaseFields, TableMixin, {
                id: { type: "number" },
                type: { type: "string", default: "TBTable" },
                x: { type: "number", default: 10 },
                y: { type: "number", default: 10 },
                width: { type: "number", default: 190 },
                height: { type: "number", default: 200 },
                colors: { type: "object", default: { asset: "#28a745", liab: "#007bff", equity: "#6f42c1", revenue: "#17a2b8", expense: "#dc3545", totals: "#000000" } },
                columns: { type: "object", default: [] },
                dataHierarchy: { type: "boolean", default: true },
                dataMulticolor: { type: "boolean", default: true },
                hideAcctType: { type: "boolean", default: false },
                hideCode: { type: "boolean", default: false },
                hideNoBalance: { type: "boolean", default: true },
                rollupARAP: { type: "boolean", default: true },
                showParents: { type: "boolean", default: true },
                bind: { type: "string", default: "none" }
            })
        },
        ISTable: {
            type: "ISTable",
            required: ["id", "type"],
            fields: Object.assign({}, BaseFields, TableMixin, {
                id: { type: "number" },
                type: { type: "string", default: "ISTable" },
                x: { type: "number", default: 10 },
                y: { type: "number", default: 10 },
                width: { type: "number", default: 190 },
                height: { type: "number", default: 150 },
                colors: { type: "object", default: { revenue: "#28a745", expense: "#dc3545", totals: "#000000" } },
                columns: { type: "object", default: [] },
                dataHierarchy: { type: "boolean", default: true },
                dataMulticolor: { type: "boolean", default: true },
                hideNoBalance: { type: "boolean", default: false },
                bind: { type: "string", default: "none" }
            })
        },
        BSTable: {
            type: "BSTable",
            required: ["id", "type"],
            fields: Object.assign({}, BaseFields, TableMixin, {
                id: { type: "number" },
                type: { type: "string", default: "BSTable" },
                x: { type: "number", default: 10 },
                y: { type: "number", default: 10 },
                width: { type: "number", default: 190 },
                height: { type: "number", default: 200 },
                colors: { type: "object", default: { asset: "#26A269", liab: "#1A5FB4", equity: "#DC8ADD", totals: "#000000" } },
                columns: { type: "object", default: [] },
                dataHierarchy: { type: "boolean", default: true },
                dataMulticolor: { type: "boolean", default: true },
                hideAcctType: { type: "boolean", default: false },
                hideCode: { type: "boolean", default: false },
                hideNoBalance: { type: "boolean", default: false }
            })
        },
        VRTable: {
            type: "VRTable",
            required: ["id", "type"],
            fields: Object.assign({}, BaseFields, TableMixin, {
                id: { type: "number" },
                type: { type: "string", default: "VRTable" },
                x: { type: "number", default: 10 },
                y: { type: "number", default: 10 },
                width: { type: "number", default: 190 },
                height: { type: "number", default: 150 },
                sections: { type: "object", default: [{ fontFam: "Helvetica", fontSty: "B", fontSize: 14, fontColor: "#000000", fill: false, fillColor: "#FFFFFF" }] },
                columns: { type: "object", default: [] },
                summaryOnly: { type: "boolean", default: false },
                bind: { type: "string", default: "none" }
            })
        }
    };


    function getObjectSchemaDefaults(schema) {
        var out = {};
        if (!schema || !schema.fields) return out;
        for (var name in schema.fields) {
            if (!hasOwn(schema.fields, name)) continue;
            var f = schema.fields[name];
            if (f && hasOwn(f, 'default')) {
                out[name] = f.default;
            }
        }
        return out;
    }

    function getObjectDefaults(type) {
        return getObjectSchemaDefaults(LayoutObject.schemaFor(type));
    }

    function validateLayoutObject(el) {
        if (!el || typeof el !== 'object') {
            return { valid: false, errors: ['element is not an object'] };
        }
        var type = el.type;
        if (!type) {
            return { valid: false, errors: ['missing type'] };
        }
        var schema = LayoutObject.schemaFor(type);
        if (!schema) {
            return { valid: true, errors: [] };
        }
        var errors = [];

        if (schema.type && el.type !== schema.type) {
            errors.push('type mismatch: expected ' + schema.type + ', got ' + el.type);
        }

        if (schema.required) {
            for (var i = 0; i < schema.required.length; i++) {
                var r = schema.required[i];
                if (!hasOwn(el, r) || el[r] === null || el[r] === '') {
                    errors.push('missing required field: ' + r);
                }
            }
        }

        for (var name in schema.fields) {
            if (!hasOwn(schema.fields, name)) continue;
            if (!hasOwn(el, name)) continue;
            var v = el[name];
            if (v === null || v === undefined) continue;
            var t = schema.fields[name].type;
            if (t === 'boolean' && typeof v !== 'boolean') errors.push(name + ' should be boolean');
            else if (t === 'number' && typeof v !== 'number') errors.push(name + ' should be number');
            else if (t === 'string' && typeof v !== 'string') errors.push(name + ' should be string');
            else if (t === 'object' && typeof v !== 'object' && typeof v !== 'boolean') errors.push(name + ' should be object');
        }

        return { valid: errors.length === 0, errors: errors };
    }

    class LayoutObject {
        constructor(data) {
            this.data = (data && typeof data === 'object') ? data : {};
        }

        get type() { return this.data.type || ''; }

        static schemaFor(type) {
            return (typeof OBJECT_SCHEMA !== 'undefined' && OBJECT_SCHEMA) ? (OBJECT_SCHEMA[type] || null) : null;
        }

        getSchema() { return LayoutObject.schemaFor(this.type); }

        getDefaults() { return getObjectSchemaDefaults(this.getSchema()); }

        applyDefaults() {
            var defs = this.getDefaults();
            for (var k in defs) {
                if (!hasOwn(defs, k)) continue;
                if (!hasOwn(this.data, k)) {
                    this.data[k] = (defs[k] && typeof defs[k] === 'object')
                        ? JSON.parse(JSON.stringify(defs[k])) : defs[k];
                }
            }
            return this;
        }

        validate() { return validateLayoutObject(this.data); }

        serialize() { return JSON.parse(JSON.stringify(this.data)); }

        static fromJSON(data) {
            if (typeof window !== 'undefined' && typeof window.normalizeElement === 'function') {
                window.normalizeElement(data);
            }
            return new LayoutObject(data);
        }
    }

    window.OBJECT_SCHEMA = OBJECT_SCHEMA;
    window.LayoutObject = LayoutObject;
    window.getObjectSchemaDefaults = getObjectSchemaDefaults;
    window.getObjectDefaults = getObjectDefaults;
    window.validateLayoutObject = validateLayoutObject;
})();