(function () {
    'use strict';

    function zKey(el, i) {
        if (el && typeof el.z === 'number') return el.z;
        return i;
    }

    function isVisible(el) {
        return !(el && el.visible === false);
    }

    function isLocked(el) {
        return !!(el && el.locked !== false);
    }

    function sortedIndices(elements) {
        if (!elements || !elements.length) return [];
        var idx = [];
        for (var i = 0; i < elements.length; i++) idx.push(i);
        idx.sort(function (a, b) {
            var za = zKey(elements[a], a), zb = zKey(elements[b], b);
            return (za - zb) || (a - b);
        });
        return idx;
    }

    function reorderIndices(count, from, to) {
        if (count <= 0) return [];
        if (from < 0 || from >= count || to < 0 || to >= count || from === to) {
            var identity = [];
            for (var k = 0; k < count; k++) identity.push(k);
            return identity;
        }
        var order = [];
        for (var j = 0; j < count; j++) {
            if (j === from) continue;
            order.push(j);
        }
        order.splice(to, 0, from);
        return order;
    }

    function zForOrder(elements, order) {
        var newZs = new Array(elements.length);
        for (var pos = 0; pos < order.length; pos++) {
            newZs[order[pos]] = pos;
        }
        return newZs;
    }

    function bringToFrontIndices(count, idx) { return reorderIndices(count, idx, count - 1); }
    function sendToBackIndices(count, idx)   { return reorderIndices(count, idx, 0); }

    window.LayerManager = {
        zKey: zKey,
        isVisible: isVisible,
        isLocked: isLocked,
        sortedIndices: sortedIndices,
        reorderIndices: reorderIndices,
        zForOrder: zForOrder,
        bringToFrontIndices: bringToFrontIndices,
        sendToBackIndices: sendToBackIndices
    };
})();