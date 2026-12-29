(function () {
    'use strict';

    function renderColumnsEditor(el, container, opts) {
        if (!container || !el) return;
        container.innerHTML = '';
        var cols = el.columns;
        var populated = Array.isArray(cols) && cols.length > 0;

        if (!populated) {
            var custBtn = document.createElement('button');
            custBtn.type = 'button';
            custBtn.textContent = 'Customize columns';
            custBtn.style.cssText = 'width:100%;margin-top:2px;';
            custBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                el.columns = opts.getFallback(el);
                opts.onChange();
                renderColumnsEditor(el, container, opts);
            });
            container.appendChild(custBtn);
            var hint = document.createElement('div');
            hint.style.cssText = 'font-size:11px;color:#666;margin-top:4px;';
            hint.textContent = 'Using default columns — click to customize.';
            container.appendChild(hint);
            return;
        }

        for (var i = 0; i < cols.length; i++) {
            container.appendChild(buildRow(el, container, opts, i));
        }

        var addBtn = document.createElement('button');
        addBtn.type = 'button';
        addBtn.textContent = '+ Add column';
        addBtn.style.cssText = 'width:100%;margin-top:6px;';
        addBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            var used = {};
            cols.forEach(function (c) { used[c.id] = true; });
            var newId = null;
            for (var k = 0; k < opts.columnIds.length; k++) {
                if (!used[opts.columnIds[k]]) { newId = opts.columnIds[k]; break; }
            }
            if (!newId) return;
            var col = { id: newId, label: opts.defaultLabels[newId] || '', width: null };
            if (opts.fieldMap && opts.fieldMap[newId]) col.field = opts.fieldMap[newId];
            cols.push(col);
            opts.onChange();
            renderColumnsEditor(el, container, opts);
        });
        container.appendChild(addBtn);

        var resetBtn = document.createElement('button');
        resetBtn.type = 'button';
        resetBtn.textContent = 'Reset to default';
        resetBtn.style.cssText = 'width:100%;margin-top:4px;';
        resetBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            el.columns = [];
            opts.onChange();
            renderColumnsEditor(el, container, opts);
        });
        container.appendChild(resetBtn);
    }

    function buildRow(el, container, opts, i) {
        var col = el.columns[i];
        var row = document.createElement('div');
        row.style.cssText = 'border:1px solid #ddd;padding:4px;margin-bottom:4px;';

        var idSpan = document.createElement('div');
        idSpan.style.cssText = 'font-size:11px;font-weight:bold;color:#444;';
        idSpan.textContent = col.id + (col.field ? '  (field: ' + col.field + ')' : '');
        row.appendChild(idSpan);

        var labelIn = document.createElement('input');
        labelIn.type = 'text';
        labelIn.id = 'col-label-' + i;
        labelIn.value = (col.label != null) ? col.label : ((col.header != null) ? col.header : '');
        labelIn.placeholder = 'Header label';
        labelIn.style.cssText = 'width:100%;margin-top:2px;box-sizing:border-box;';
        labelIn.addEventListener('input', function (e) {
            e.stopPropagation();
            col.label = e.target.value;
            opts.onChange();
        });
        row.appendChild(labelIn);

        var line = document.createElement('div');
        line.style.cssText = 'display:flex;gap:4px;margin-top:2px;';
        var widthIn = document.createElement('input');
        widthIn.type = 'number';
        widthIn.id = 'col-width-' + i;
        widthIn.step = '1';
        widthIn.value = (col.width == null || col.width === '') ? '' : col.width;
        widthIn.placeholder = 'auto';
        widthIn.style.cssText = 'flex:1;';
        widthIn.addEventListener('input', function (e) {
            e.stopPropagation();
            var v = e.target.value;
            col.width = (v === '') ? null : parseFloat(v);
            opts.onChange();
        });
        line.appendChild(widthIn);

        var alignSel = document.createElement('select');
        alignSel.id = 'col-align-' + i;
        alignSel.style.cssText = 'flex:1;';
        var alignVals = ['', 'L', 'R', 'C'];
        var alignTxt = { '': 'default', 'L': 'L', 'R': 'R', 'C': 'C' };
        for (var a = 0; a < alignVals.length; a++) {
            var o = document.createElement('option');
            o.value = alignVals[a];
            o.textContent = alignTxt[alignVals[a]];
            alignSel.appendChild(o);
        }
        alignSel.value = (col.align == null) ? '' : col.align;
        alignSel.addEventListener('input', function (e) {
            e.stopPropagation();
            col.align = (e.target.value === '') ? undefined : e.target.value;
            opts.onChange();
        });
        line.appendChild(alignSel);
        row.appendChild(line);

        var btnLine = document.createElement('div');
        btnLine.style.cssText = 'display:flex;gap:4px;margin-top:2px;';
        var upBtn = document.createElement('button');
        upBtn.type = 'button'; upBtn.textContent = '↑'; upBtn.style.cssText = 'flex:1;';
        upBtn.disabled = (i === 0);
        upBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (i > 0) {
                var tmp = el.columns[i - 1];
                el.columns[i - 1] = el.columns[i];
                el.columns[i] = tmp;
                opts.onChange();
                renderColumnsEditor(el, container, opts);
            }
        });
        var downBtn = document.createElement('button');
        downBtn.type = 'button'; downBtn.textContent = '↓'; downBtn.style.cssText = 'flex:1;';
        downBtn.disabled = (i === el.columns.length - 1);
        downBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (i < el.columns.length - 1) {
                var tmp = el.columns[i + 1];
                el.columns[i + 1] = el.columns[i];
                el.columns[i] = tmp;
                opts.onChange();
                renderColumnsEditor(el, container, opts);
            }
        });
        var rmBtn = document.createElement('button');
        rmBtn.type = 'button'; rmBtn.textContent = '✕ Remove'; rmBtn.style.cssText = 'flex:2;';
        rmBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            el.columns.splice(i, 1);
            opts.onChange();
            renderColumnsEditor(el, container, opts);
        });
        btnLine.appendChild(upBtn); btnLine.appendChild(downBtn); btnLine.appendChild(rmBtn);
        row.appendChild(btnLine);
        return row;
    }

    window.renderColumnsEditor = renderColumnsEditor;
})();