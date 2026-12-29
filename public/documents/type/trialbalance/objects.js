window.typeObjectCreators = window.typeObjectCreators || {};
window.typeFunctions = window.typeFunctions || {};
window.typeFunctions['trialbalance'] = window.typeFunctions['trialbalance'] || {};

if (typeof hexToRgb !== 'function') {
    function hexToRgb(hex) {
        let c = (hex || '#000000').replace('#', '');
        if (c.length === 3) c = c[0] + c[0] + c[1] + c[1] + c[2] + c[2];
        if (c.length !== 6) return { r: 0, g: 0, b: 0 };
        let num = parseInt(c, 16);
        return { r: (num >> 16) & 255, g: (num >> 8) & 255, b: num & 255 };
    }
}
if (typeof rgbToHex !== 'function') {
    function rgbToHex(r, g, b) {
        function c(n) { const s = (n || 0).toString(16); return s.length === 1 ? '0' + s : s; }
        return '#' + c(r) + c(g) + c(b);
    }
}
function capitalize(str) {
    if (!str) return '';
    return str.charAt(0).toUpperCase() + str.slice(1);
}

if (typeof window.typeObjectCreators['TBTable'] === 'undefined') {
    window.typeObjectCreators['TBTable'] = function(nextId) {
        return {
            id: nextId, type: 'TBTable',
            x: 10, y: 10, width: 190, height: 200,
            border: { show: true, color: '#000000', width: 0.2, top: true, right: true, bottom: true, left: true },
            headerStyle: { fontFam: 'Helvetica', fontSty: 'B', fontSize: 10, fontColor: '#000000', fill: true, fillColor: '#E0E0E0' },
            dataStyle: { fontFam: 'Helvetica', fontSty: '', fontSize: 9, fontColor: '#333333', fill: 'stripe', fillColor: '#FFFFFF', fillColor2: '#F7F7F7' },
            colors: { asset: '#28a745', liab: '#007bff', equity: '#6f42c1', revenue: '#17a2b8', expense: '#dc3545', totals: '#000000' },
            columns: [],
            borderShow: true, borderColor: '#000000', borderWidth: 0.2,
            headerFontFam: 'Helvetica', headerFontSty: 'B', headerFontSize: 10, headerFontColor: '#000000',
            headerFill: true, headerFillColor: '#E0E0E0',
            dataFontFam: 'Helvetica', dataFontSty: '', dataFontSize: 9, dataFontColor: '#333333',
            dataFill: 'stripe', dataFillColor: '#FFFFFF', dataFillColor2: '#F7F7F7',
            dataHierarchy: true, dataMulticolor: true,
            colorAsset: '#28a745', colorLiab: '#007bff', colorEquity: '#6f42c1',
            colorTotals: '#000000', colorRevenue: '#17a2b8', colorExpense: '#dc3545',
            hideCode: false, hideAcctType: false, hideNoBalance: true, rollupARAP: true, showParents: true,
            bind: 'none'
        };
    };
}

function _renderActualTBTablePreview(el, idx) {
    if (el.type !== 'TBTable') return null;
    const div = document.createElement('div');
    div.className = 'element';
    div.setAttribute('data-index', idx);
    div.style.left = (el.x || 0) * 3 + 'px';
    div.style.top = (el.y || 0) * 3 + 'px';
    div.style.width = (el.width || 190) * 3 + 'px';
    div.style.height = (el.height || 200) * 3 + 'px';
    div.style.position = 'absolute';
    div.style.boxSizing = 'border-box';
    div.style.cursor = 'move';
    div.style.overflow = 'auto';
    div.style.border = `1px solid ${el.borderShow ? (el.borderColor || '#333') : 'transparent'}`;
    div.style.background = 'rgba(240, 240, 240, 0.7)';
    const currentScale = typeof scale !== 'undefined' ? scale : 1.0;
    const table = document.createElement('table');
    table.style.width = '100%';
    table.style.borderCollapse = 'collapse';
    table.style.fontSize = ((el.dataFontSize || 9) * currentScale * 0.7) + 'px';
    table.style.fontFamily = el.dataFontFam || 'Helvetica';
    const thead = document.createElement('thead');
    const headerTr = document.createElement('tr');
    headerTr.style.fontFamily = el.headerFontFam || 'Helvetica';
    headerTr.style.fontSize = ((el.headerFontSize || 10) * currentScale * 0.7) + 'px';
    const hColor = hexToRgb(el.headerFontColor || '#000000');
    headerTr.style.color = `rgb(${hColor.r}, ${hColor.g}, ${hColor.b})`;
    const hBgColor = hexToRgb(el.headerFillColor || '#E0E0E0');
    if (el.headerFill) {
        headerTr.style.backgroundColor = `rgb(${hBgColor.r}, ${hBgColor.g}, ${hBgColor.b})`;
    }
    const hFStyle = el.headerFontSty || '';
    headerTr.style.fontWeight = hFStyle.includes('B') ? 'bold' : 'normal';
    headerTr.style.fontStyle = hFStyle.includes('I') ? 'italic' : 'normal';
    headerTr.style.textDecoration = hFStyle.includes('U') ? 'underline' : 'none';
    const _fallbackColDefs = [];
    if (!el.hideAcctType) _fallbackColDefs.push({ id: 'acctType', header: 'Type' });
    if (!el.hideCode) _fallbackColDefs.push({ id: 'code', header: 'Code' });
    _fallbackColDefs.push({ id: 'name', header: 'Name' });
    _fallbackColDefs.push({ id: 'debit', header: 'Debit' });
    _fallbackColDefs.push({ id: 'credit', header: 'Credit' });
    let colDefs = (Array.isArray(el.columns) && el.columns.length > 0)
        ? el.columns.map(c => ({ id: c.id, header: (c.label != null ? c.label : c.header), align: c.align }))
        : _fallbackColDefs;
    colDefs.forEach(def => {
        const th = document.createElement('th');
        th.textContent = def.header;
        if (el.borderShow) th.style.border = `1px solid ${el.borderColor || '#ccc'}`;
        th.style.padding = '1px 2px';
        th.style.textAlign = (def.id === 'debit' || def.id === 'credit') ? 'right' : 'left';
        headerTr.appendChild(th);
    });
    thead.appendChild(headerTr);
    table.appendChild(thead);
    const tbody = document.createElement('tbody');
    const sampleRows = [
        { type: 'asset', code: '1000', depth: 0, name: 'Assets', debit: '1500.00', credit: '0.00' },
        { type: 'asset', code: '1130', depth: 1, name: 'Cash/Bank', debit: '1500.00', credit: '0.00' },
        { type: 'liability', code: '2000', depth: 0, name: 'Liabilities', debit: '0.00', credit: '200.00' },
        { type: 'liability', code: '2110', depth: 1, name: 'Accounts Payable', debit: '0.00', credit: '200.00' },
        { type: 'equity', code: '3000', depth: 0, name: 'Equity', debit: '0.00', credit: '1000.00' },
        { type: 'revenue', code: '4000', depth: 0, name: 'Revenue', debit: '0.00', credit: '500.00' },
        { type: 'expense', code: '5000', depth: 0, name: 'Expenses', debit: '200.00', credit: '0.00' },
        { type: 'total', code: '', depth: 0, name: 'Totals', debit: '1700.00', credit: '1700.00' }
    ];
    const dColor = hexToRgb(el.dataFontColor || '#333333');
    const dFStyle = el.dataFontSty || '';
    const dWeight = dFStyle.includes('B') ? 'bold' : 'normal';
    const dItalic = dFStyle.includes('I') ? 'italic' : 'normal';
    const dUnderl = dFStyle.includes('U') ? 'underline' : 'none';
    const fill1 = hexToRgb(el.dataFillColor || '#FFFFFF');
    const fill2 = hexToRgb(el.dataFillColor2 || '#F7F7F7');
    let rowCount = 0;
    sampleRows.forEach(r => {
        if (el.hideNoBalance && parseFloat(r.debit) === 0 && parseFloat(r.credit) === 0 && r.type !== 'total') return;
        rowCount++;
        const tr = document.createElement('tr');
        let rowFontColor = dColor;
        if (el.dataMulticolor) {
            const t = r.type.toLowerCase();
            if (t === 'asset') { const c = hexToRgb(el.colorAsset); rowFontColor = c; } else if (t === 'liability') { const c = hexToRgb(el.colorLiab); rowFontColor = c; } else if (t === 'equity') { const c = hexToRgb(el.colorEquity); rowFontColor = c; } else if (t === 'revenue') { const c = hexToRgb(el.colorRevenue); rowFontColor = c; } else if (t === 'expense') { const c = hexToRgb(el.colorExpense); rowFontColor = c; } else if (t === 'total') { const c = hexToRgb(el.colorTotals); rowFontColor = c; }
        }
        tr.style.color = `rgb(${rowFontColor.r}, ${rowFontColor.g}, ${rowFontColor.b})`;
        tr.style.fontWeight = dWeight;
        tr.style.fontStyle = dItalic;
        tr.style.textDecoration = dUnderl;
        if (el.dataFill === 'stripe') {
            const bgColor = (rowCount % 2 === 1) ? fill1 : fill2;
            tr.style.backgroundColor = `rgb(${bgColor.r}, ${bgColor.g}, ${bgColor.b})`;
        } else if (el.dataFill === 'solid') {
            tr.style.backgroundColor = `rgb(${fill1.r}, ${fill1.g}, ${fill1.b})`;
        }
        colDefs.forEach(def => {
            const td = document.createElement('td');
            if (el.borderShow) td.style.border = `1px solid ${el.borderColor || '#ccc'}`;
            td.style.padding = '1px 2px';
            let cellText = '';
            let align = 'left';
            switch (def.id) {
                case 'acctType': cellText = (r.type === 'total' ? '' : capitalize(r.type)); break;
                case 'code': cellText = r.code; break;
                case 'name': cellText = (el.dataHierarchy ? '\u00A0\u00A0'.repeat(r.depth || 0) : '') + r.name; break;
                case 'debit': cellText = r.debit; align = 'right'; break;
                case 'credit': cellText = r.credit; align = 'right'; break;
            }
            if (def.align === 'L') align = 'left';
            else if (def.align === 'R') align = 'right';
            else if (def.align === 'C') align = 'center';
            td.textContent = cellText;
            td.style.textAlign = align;
            tr.appendChild(td);
        });
        tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    div.appendChild(table);
    const resizeHandle = document.createElement('div');
    resizeHandle.className = 'resize-br-handle';
    div.appendChild(resizeHandle);
    resizeHandle.addEventListener('mousedown', e => { e.stopPropagation(); e.preventDefault(); activeElementIndex = idx; resizingElementIndex = idx; resizingCorner = 'BR'; });
    div.addEventListener('mousedown', e => { activeElementDiv = div; isDragging = true; offsetX = e.offsetX; offsetY = e.offsetY; activeElementIndex = idx; loadProperties(idx); e.preventDefault(); if (el.id) objectListSel.value = el.id.toString(); else objectListSel.value = ''; });
    return div;
}

if (typeof window.trialBalanceOriginalRenderPreview === 'undefined') {
    if (window.typeObjectCreators && typeof window.typeObjectCreators['_renderElementPreview'] === 'function') {
        if (window.typeObjectCreators['_renderElementPreview'].name !== '_trialBalanceDispatchRender') {
            window.trialBalanceOriginalRenderPreview = window.typeObjectCreators['_renderElementPreview'];
        }
    } else {
        window.trialBalanceOriginalRenderPreview = null;
    }
}
window.typeObjectCreators['_renderElementPreview'] = function _trialBalanceDispatchRender(el, idx) {
    if (typeof loadedType !== 'undefined' && loadedType === 'trialbalance' && el.type === 'TBTable') {
        return _renderActualTBTablePreview(el, idx);
    }
    if (typeof window.trialBalanceOriginalRenderPreview === 'function') {
        return window.trialBalanceOriginalRenderPreview(el, idx);
    }
    const fallbackDiv = document.createElement('div');
    return fallbackDiv;
};

window.typeFunctions['trialbalance'].updateProperty = function(el, propId, newValue) {
    if (!el || el.type !== 'TBTable') return;
    const propKey = propId.replace('tbtable-', '');

    const updateStyle = (styleKey, char, isChecked) => {
        el[styleKey] = el[styleKey] || '';
        if (isChecked) {
            if (!el[styleKey].includes(char)) el[styleKey] += char;
        } else {
            el[styleKey] = el[styleKey].replace(new RegExp(char, 'g'), '');
        }
    };

    switch (propKey) {
        case 'x': el.x = parseFloat(newValue) || 0; break;
        case 'y': el.y = parseFloat(newValue) || 0; break;
        case 'w': el.width = parseFloat(newValue) || 190; break;
        case 'h': el.height = parseFloat(newValue) || 200; break;
        case 'bordershow': el.borderShow = (newValue === 'on'); break;
        case 'bordercolor': el.borderColor = newValue; break;
        case 'borderwidth': el.borderWidth = parseFloat(newValue) || 0.2; break;

        case 'headerfontfam': el.headerFontFam = newValue; break;
        case 'headerfontsize': el.headerFontSize = parseFloat(newValue) || 10; break;
        case 'headerfontcolor': el.headerFontColor = newValue; break;
        case 'headerfill': el.headerFill = (newValue === 'on'); break;
        case 'headerfillcolor': el.headerFillColor = newValue; break;
        case 'headerBold': updateStyle('headerFontSty', 'B', newValue === 'on'); break;
        case 'headerItalic': updateStyle('headerFontSty', 'I', newValue === 'on'); break;
        case 'headerUnderline': updateStyle('headerFontSty', 'U', newValue === 'on'); break;

        case 'datafontfam': el.dataFontFam = newValue; break;
        case 'datafontsize': el.dataFontSize = parseFloat(newValue) || 9; break;
        case 'datafontcolor': el.dataFontColor = newValue; break;
        case 'datafill': el.dataFill = newValue; break;
        case 'datafillcolor': el.dataFillColor = newValue; break;
        case 'datafillcolor2': el.dataFillColor2 = newValue; break;
        case 'dataBold': updateStyle('dataFontSty', 'B', newValue === 'on'); break;
        case 'dataItalic': updateStyle('dataFontSty', 'I', newValue === 'on'); break;
        case 'dataUnderline': updateStyle('dataFontSty', 'U', newValue === 'on'); break;

        case 'datahierarchy': el.dataHierarchy = (newValue === 'on'); break;
        case 'datamulticolor': el.dataMulticolor = (newValue === 'on'); break;
        case 'colorasset': el.colorAsset = newValue; break;
        case 'colorliab': el.colorLiab = newValue; break;
        case 'colorequity': el.colorEquity = newValue; break;
        case 'colortotals': el.colorTotals = newValue; break;
        case 'colorrevenue': el.colorRevenue = newValue; break;
        case 'colorexpense': el.colorExpense = newValue; break;
        case 'hidecode': el.hideCode = (newValue === 'on'); break;
        case 'hideaccttype': el.hideAcctType = (newValue === 'on'); break;
        case 'hidenobalance': el.hideNoBalance = (newValue === 'on'); break;
        case 'rolluparap': el.rollupARAP = (newValue === 'on'); break;
        case 'showparents': el.showParents = (newValue === 'on'); break;
        default:
            console.warn("Unhandled TBTable property in update:", propKey);
    }
};

window.typeFunctions['trialbalance'].populateProperties = function(el) {
    if (!el || el.type !== 'TBTable') return;
    const getElHTML = (id) => document.getElementById(id);
    const setVal = (id, val, def) => { const i = getElHTML(id); if (i) i.value = typeof val !== 'undefined' ? val : def; };
    const setChecked = (id, val, def) => { const i = getElHTML(id); if (i) i.checked = typeof val !== 'undefined' ? !!val : !!def; };
    const prefix = 'tbtable-';

    setVal(`${prefix}x`, el.x, 10);
    setVal(`${prefix}y`, el.y, 10);
    setVal(`${prefix}w`, el.width, 190);
    setVal(`${prefix}h`, el.height, 200);
    setChecked(`${prefix}bordershow`, el.borderShow, true);
    setVal(`${prefix}bordercolor`, el.borderColor, '#000000');
    setVal(`${prefix}borderwidth`, el.borderWidth, 0.2);

    setVal(`${prefix}headerfontfam`, el.headerFontFam, 'Helvetica');
    setVal(`${prefix}headerfontsize`, el.headerFontSize, 10);
    setVal(`${prefix}headerfontcolor`, el.headerFontColor, '#000000');
    setChecked(`${prefix}headerfill`, el.headerFill, true);
    setVal(`${prefix}headerfillcolor`, el.headerFillColor, '#E0E0E0');
    setChecked(`${prefix}headerBold`, (el.headerFontSty || '').includes('B'));
    setChecked(`${prefix}headerItalic`, (el.headerFontSty || '').includes('I'));
    setChecked(`${prefix}headerUnderline`, (el.headerFontSty || '').includes('U'));

    setVal(`${prefix}datafontfam`, el.dataFontFam, 'Helvetica');
    setVal(`${prefix}datafontsize`, el.dataFontSize, 9);
    setVal(`${prefix}datafontcolor`, el.dataFontColor, '#333333');
    setVal(`${prefix}datafill`, el.dataFill, 'stripe');
    setVal(`${prefix}datafillcolor`, el.dataFillColor, '#FFFFFF');
    setVal(`${prefix}datafillcolor2`, el.dataFillColor2, '#F7F7F7');
    setChecked(`${prefix}dataBold`, (el.dataFontSty || '').includes('B'));
    setChecked(`${prefix}dataItalic`, (el.dataFontSty || '').includes('I'));
    setChecked(`${prefix}dataUnderline`, (el.dataFontSty || '').includes('U'));

    setChecked(`${prefix}datahierarchy`, el.dataHierarchy, true);
    setChecked(`${prefix}datamulticolor`, el.dataMulticolor, true);
    setVal(`${prefix}colorasset`, el.colorAsset, '#28a745');
    setVal(`${prefix}colorliab`, el.colorLiab, '#007bff');
    setVal(`${prefix}colorequity`, el.colorEquity, '#6f42c1');
    setVal(`${prefix}colorrevenue`, el.colorRevenue, '#17a2b8');
    setVal(`${prefix}colorexpense`, el.colorExpense, '#dc3545');
    setVal(`${prefix}colortotals`, el.colorTotals, '#000000');

    setChecked(`${prefix}hidecode`, el.hideCode, false);
    setChecked(`${prefix}hideaccttype`, el.hideAcctType, false);
    setChecked(`${prefix}hidenobalance`, el.hideNoBalance, false);
    setChecked(`${prefix}rolluparap`, el.rollupARAP, true);
    setChecked(`${prefix}showparents`, el.showParents, true);

    const fontDropdowns = [
        document.getElementById('tbtable-headerfontfam'),
        document.getElementById('tbtable-datafontfam')
    ];
    fontDropdowns.forEach(select => {
        if (!select) return;
        select.querySelectorAll('option.custom-font, option.separator').forEach(opt => opt.remove());
        if (window.donnotec && window.donnotec.customFonts && window.donnotec.customFonts.length > 0) {
            if (!select.querySelector('option.separator')) {
                const separator = document.createElement('option');
                separator.disabled = true;
                separator.textContent = '--- Custom ---';
                separator.className = 'separator';
                select.appendChild(separator);
            }
            window.donnotec.customFonts.forEach(font => {
                const option = document.createElement('option');
                option.value = font.family;
                option.textContent = font.name;
                option.className = 'custom-font';
                select.appendChild(option);
            });
        }
    });
    var _colsContainer = document.getElementById('tbtable-columns-editor');
    if (_colsContainer && window.renderColumnsEditor) {
        window.renderColumnsEditor(el, _colsContainer, {
            columnIds: ['acctType', 'code', 'name', 'debit', 'credit'],
            defaultLabels: { acctType: 'Type', code: 'Code', name: 'Name', debit: 'Debit', credit: 'Credit' },
            fieldMap: null,
            getFallback: function (e) { return window.typeFunctions['trialbalance'].getColumnsFallback(e); },
            onChange: function () { if (window.__editor) window.__editor.render(); }
        });
    }
};
window.typeFunctions['trialbalance'].getColumnsFallback = function (el) {
    var cols = [];
    if (!el.hideAcctType) cols.push({ id: 'acctType', label: 'Type', width: 25 });
    if (!el.hideCode) cols.push({ id: 'code', label: 'Code', width: 20 });
    cols.push({ id: 'name', label: 'Name', width: null });
    cols.push({ id: 'debit', label: 'Debit', width: 30 });
    cols.push({ id: 'credit', label: 'Credit', width: 30 });
    return cols;
};

window.typeFunctions['trialbalance'].showTypeDialog = function(dialogObj, dialogCss) {
    if (dialogCss) {
        const styleTag = document.getElementById('typeDialogDynamicCss') || document.createElement('style');
        styleTag.id = 'typeDialogDynamicCss';
        styleTag.innerHTML = dialogCss;
        document.head.appendChild(styleTag);
    }
    const dialogTitle = document.getElementById('type-dialog-title');
    const dialogBody = document.getElementById('type-dialog-body');
    const modal = document.getElementById('type-dialog-modal');
    const btnCancel = document.getElementById('type-dialog-cancel');
    const btnOk = document.getElementById('type-dialog-ok');
    dialogTitle.textContent = dialogObj.title || 'Parameters';
    dialogBody.innerHTML = '';
    const fieldElements = {};
    dialogObj.fields.forEach(field => {
        const labelEl = document.createElement('label');
        labelEl.textContent = field.label || field.name;
        labelEl.style.display = 'block';
        dialogBody.appendChild(labelEl);
        let inputEl;
        if (field.type === 'select') {
            inputEl = document.createElement('select');
            inputEl.name = field.name;
            if (field.optionsEndpoint) {
                const url = `documents/type/trialbalance/dialog.php?${field.optionsEndpoint}&_=` + Date.now();
                fetch(url)
                    .then(r => r.json())
                    .then(opts => {
                        if (Array.isArray(opts)) {
                            const defaultOption = document.createElement('option');
                            defaultOption.value = '';
                            defaultOption.textContent = '-- Select --';
                            inputEl.appendChild(defaultOption);
                            opts.forEach(opt => {
                                const optionNode = document.createElement('option');
                                optionNode.value = opt.id;
                                optionNode.textContent = opt.name || opt.id;
                                inputEl.appendChild(optionNode);
                            });
                        }
                    })
                    .catch(err => console.error("Error loading select options for trialbalance dialog:", err));
            }
        } else {
            inputEl = document.createElement('input');
            inputEl.type = field.type || 'text';
            inputEl.name = field.name;
        }
        inputEl.style.width = '100%';
        dialogBody.appendChild(inputEl);
        fieldElements[field.name] = inputEl;
    });
    modal.style.display = 'flex';
    btnCancel.onclick = () => { modal.style.display = 'none'; };
    btnOk.onclick = () => {
        const formData = new FormData();
        dialogObj.fields.forEach(field => {
            const val = fieldElements[field.name].value;
            formData.append(field.name, val);
        });
        fetch('documents/type/trialbalance/dialog.php', {
            method: 'POST',
            body: formData
        })
            .then(r => r.json())
            .then(resp => {
                if (!resp.success) {
                    console.error("Dialog submission failed:", resp.message);
                    alert("Error processing parameters: " + (resp.message || "Unknown error"));
                    modal.style.display = 'none';
                    return;
                }
                currentLayout.dialogData = resp.data || {};
                if (typeof postLayoutToPdf === 'function') {
                    postLayoutToPdf();
                } else {
                    console.error('postLayoutToPdf function is not defined globally in document_editor.js.');
                    alert('Error: PDF generation function is missing.');
                }
                modal.style.display = 'none';
            })
            .catch(err => {
                console.error("Error in dialog submission:", err);
                alert("Network error or invalid response from parameter processing.");
                modal.style.display = 'none';
            });
    };
};

window.typeStrategies = window.typeStrategies || {};
window.typeStrategies['TBTable'] = {
    render:   _renderActualTBTablePreview,
    populate: window.typeFunctions['trialbalance'].populateProperties,
    update:   window.typeFunctions['trialbalance'].updateProperty,
    dialog:   window.typeFunctions['trialbalance'].showTypeDialog,
    typeCode: 'trialbalance'
};
