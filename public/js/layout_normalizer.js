(function () {
    'use strict';

    var CFTABLE_KEY_MAP = {
        bordershow:      'borderShow',
        bordercolor:     'borderColor',
        borderwidth:     'borderWidth',
        headerfontfam:   'headerFontFam',
        headerfontsize:  'headerFontSize',
        headerfontcolor: 'headerFontColor',
        headerfill:      'headerFill',
        headerfillcolor: 'headerFillColor',
        datafontfam:     'dataFontFam',
        datafontsize:    'dataFontSize',
        datafontcolor:   'dataFontColor',
        datafill:        'dataFill',
        datafillcolor:   'dataFillColor',
        datafillcolor2:  'dataFillColor2'
    };

    function hasOwn(obj, key) {
        return Object.prototype.hasOwnProperty.call(obj, key);
    }

    function rgbToHex(r, g, b) {
        function c(n) { var s = (n || 0).toString(16); return s.length === 1 ? '0' + s : s; }
        return '#' + c(r) + c(g) + c(b);
    }

    function addHexIfTriplet(el, keys, canonKey) {
        if (hasOwn(el, canonKey)) return;
        if (keys.every(function (k) { return hasOwn(el, k); })) {
            el[canonKey] = rgbToHex(el[keys[0]], el[keys[1]], el[keys[2]]);
        }
    }

    function normalizeElement(el) {
        if (!el || typeof el !== 'object') return el;

        if (el.type === 'CFTable') {
            for (var legacy in CFTABLE_KEY_MAP) {
                if (!hasOwn(CFTABLE_KEY_MAP, legacy)) continue;
                if (hasOwn(el, legacy)) {
                    var camel = CFTABLE_KEY_MAP[legacy];
                    if (!hasOwn(el, camel)) {
                        el[camel] = el[legacy];
                    }
                }
            }
        }

        addHexIfTriplet(el, ['r', 'g', 'b'], 'color');
        addHexIfTriplet(el, ['fillR', 'fillG', 'fillB'], 'fillColor');
        addHexIfTriplet(el, ['textR', 'textG', 'textB'], 'textColor');

        if (!hasOwn(el, 'border')) {
            if (hasOwn(el, 'borderShow') || hasOwn(el, 'borderColor') || hasOwn(el, 'borderWidth')) {
                var tShow = hasOwn(el, 'borderShow') ? !!el.borderShow : true;
                el.border = {
                    show: tShow,
                    color: hasOwn(el, 'borderColor') ? el.borderColor : '#000000',
                    width: hasOwn(el, 'borderWidth') ? el.borderWidth : 0.2,
                    top: tShow, right: tShow, bottom: tShow, left: tShow
                };
            } else if (hasOwn(el, 'borderLeft') || hasOwn(el, 'borderTop') ||
                       hasOwn(el, 'borderRight') || hasOwn(el, 'borderBottom')) {
                var bT = !!el.borderTop, bR = !!el.borderRight, bB = !!el.borderBottom, bL = !!el.borderLeft;
                el.border = {
                    top: bT, right: bR, bottom: bB, left: bL,
                    show: (bT || bR || bB || bL),
                    color: (hasOwn(el, 'r') && hasOwn(el, 'g') && hasOwn(el, 'b'))
                        ? rgbToHex(el.r, el.g, el.b) : '#000000',
                    width: hasOwn(el, 'lineWidth') ? el.lineWidth : 0.2
                };
            }
        }

        if (el.type === 'VRTable' && !hasOwn(el, 'sections')) {
            if (hasOwn(el, 'h1FontFam') || hasOwn(el, 'h1FontSize') || hasOwn(el, 'h1FontColor')) {
                el.sections = [{
                    fontFam:   hasOwn(el, 'h1FontFam')    ? el.h1FontFam    : 'Helvetica',
                    fontSty:   hasOwn(el, 'h1FontSty')    ? el.h1FontSty    : 'B',
                    fontSize:  hasOwn(el, 'h1FontSize')  ? el.h1FontSize   : 14,
                    fontColor: hasOwn(el, 'h1FontColor')  ? el.h1FontColor  : '#000000',
                    fill:      hasOwn(el, 'h1Fill')       ? !!el.h1Fill     : false,
                    fillColor: hasOwn(el, 'h1FillColor') ? el.h1FillColor  : '#FFFFFF'
                }];
            }
        }

        if (!hasOwn(el, 'fill') &&
            (el.type === 'Cell' || el.type === 'MultiCell' || el.type === 'Rect')) {
            var fillHex = hasOwn(el, 'fillColor') ? el.fillColor
                : (hasOwn(el, 'fillR') && hasOwn(el, 'fillG') && hasOwn(el, 'fillB'))
                    ? rgbToHex(el.fillR, el.fillG, el.fillB) : '#ffffff';
            if (el.type === 'Cell' || el.type === 'MultiCell') {
                el.fill = { enabled: false, color: fillHex };
            } else {
                el.fill = { color: fillHex };
            }
        }

        var isTable = el.type === 'CFTable' || el.type === 'TBTable' || el.type === 'ISTable' ||
            el.type === 'BSTable' || el.type === 'VRTable';
        if (isTable && !hasOwn(el, 'headerStyle')) {
            el.headerStyle = {};
            if (hasOwn(el, 'headerFontFam'))    el.headerStyle.fontFam    = el.headerFontFam;
            if (hasOwn(el, 'headerFontSty'))    el.headerStyle.fontSty    = el.headerFontSty;
            if (hasOwn(el, 'headerFontSize'))   el.headerStyle.fontSize   = el.headerFontSize;
            if (hasOwn(el, 'headerFontColor'))  el.headerStyle.fontColor  = el.headerFontColor;
            if (hasOwn(el, 'headerFill'))       el.headerStyle.fill       = !!el.headerFill;
            if (hasOwn(el, 'headerFillColor'))  el.headerStyle.fillColor  = el.headerFillColor;
        }
        if (isTable && !hasOwn(el, 'dataStyle')) {
            el.dataStyle = {};
            if (hasOwn(el, 'dataFontFam'))      el.dataStyle.fontFam     = el.dataFontFam;
            if (hasOwn(el, 'dataFontSty'))      el.dataStyle.fontSty     = el.dataFontSty;
            if (hasOwn(el, 'dataFontSize'))     el.dataStyle.fontSize    = el.dataFontSize;
            if (hasOwn(el, 'dataFontColor'))    el.dataStyle.fontColor   = el.dataFontColor;
            if (hasOwn(el, 'dataFill'))         el.dataStyle.fill        = el.dataFill;
            if (hasOwn(el, 'dataFillColor'))    el.dataStyle.fillColor   = el.dataFillColor;
            if (hasOwn(el, 'dataFillColor2'))   el.dataStyle.fillColor2  = el.dataFillColor2;
        }

        if ((el.type === 'BSTable' || el.type === 'ISTable' || el.type === 'TBTable') &&
            !hasOwn(el, 'colors')) {
            var colorFlatKeys = {
                BSTable: ['colorAsset', 'colorLiab', 'colorEquity', 'colorTotals'],
                ISTable: ['colorRevenue', 'colorExpense', 'colorTotals'],
                TBTable: ['colorAsset', 'colorLiab', 'colorEquity', 'colorRevenue', 'colorExpense', 'colorTotals']
            };
            var ckKeys = colorFlatKeys[el.type] || [];
            var colorsObj = {};
            for (var ci = 0; ci < ckKeys.length; ci++) {
                if (hasOwn(el, ckKeys[ci])) {
                    colorsObj[ckKeys[ci].replace(/^color/, '').toLowerCase()] = el[ckKeys[ci]];
                }
            }
            el.colors = colorsObj;
        }

        if (isTable && !hasOwn(el, 'columns')) {
            el.columns = [];
        }

        return el;
    }

    function normalizeLayout(layout) {
        if (!layout || typeof layout !== 'object') return layout;
        if (layout.schemaVersion && layout.schemaVersion >= 3) return layout;
        var els = layout.elements;
        if (Array.isArray(els)) {
            for (var i = 0; i < els.length; i++) els[i] = normalizeElement(els[i]);
        }
        layout.schemaVersion = 3;
        return layout;
    }

    window.normalizeLayout = normalizeLayout;
    window.normalizeElement = normalizeElement;
    window.__CFTABLE_KEY_MAP = CFTABLE_KEY_MAP;
})();