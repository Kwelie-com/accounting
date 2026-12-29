window.typeObjectCreators = window.typeObjectCreators || {};
window.typeFunctions = window.typeFunctions || {};
if (!window.typeFunctions['bankstatment']) {
    window.typeFunctions['bankstatment'] = {};
}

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

if (typeof window.typeObjectCreators['BSRTable'] === 'undefined') {
    window.typeObjectCreators['BSRTable'] = function(nextId) {
        return {
            id: nextId, type: 'BSRTable',
            x: 10, y: 10, width: 190, height: 200,
            borderShow: true, borderColor: '#000000', borderWidth: 0.2,
            headerFontFam: 'Helvetica', headerFontSty: 'B', headerFontSize: 10, headerFontColor: '#000000',
            headerFill: true, headerFillColor: '#E0E0E0',
            dataFontFam: 'Helvetica', dataFontSty: '', dataFontSize: 9, dataFontColor: '#333333',
            dataFill: 'stripe', dataFillColor: '#FFFFFF', dataFillColor2: '#F7F7F7',
            bind: 'none'
        };
    };
}

if (typeof window.bankStatmentOriginalRenderPreview === 'undefined') {
    if (window.typeObjectCreators && typeof window.typeObjectCreators['_renderElementPreview'] === 'function') {
        if (window.typeObjectCreators['_renderElementPreview'].name !== '_bankStatmentDispatchRender') {
            window.bankStatmentOriginalRenderPreview = window.typeObjectCreators['_renderElementPreview'];
        }
    } else {
        window.bankStatmentOriginalRenderPreview = null;
    }
}

function _renderActualBSRTablePreview(el, idx) {
    if (el.type !== 'BSRTable') return null;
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
    div.style.background = 'rgba(230, 240, 255, 0.5)';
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
    const headers = ["Date", "Debit Acc", "Credit Acc", "Amount", "Description"];
    headers.forEach(text => {
        const th = document.createElement('th');
        th.textContent = text;
        if (el.borderShow) th.style.border = `1px solid ${el.borderColor || '#ccc'}`;
        th.style.padding = '1px 2px';
        th.style.textAlign = 'center';
        headerTr.appendChild(th);
    });
    thead.appendChild(headerTr);
    table.appendChild(thead);
    const tbody = document.createElement('tbody');
    const sampleDataRows = [
        ['2024-01-15', 'BANK-001', 'EXP-RENT', '1000.00', 'Office Rent'],
        ['2024-01-16', 'SALES-INC', 'BANK-001', '500.00', 'Client Payment'],
    ];
    let rowCount = 0;
    sampleDataRows.forEach(rowData => {
        rowCount++;
        const tr = document.createElement('tr');
        const dColor = hexToRgb(el.dataFontColor || '#333333');
        tr.style.color = `rgb(${dColor.r}, ${dColor.g}, ${dColor.b})`;
        const fill1 = hexToRgb(el.dataFillColor || '#FFFFFF');
        const fill2 = hexToRgb(el.dataFillColor2 || '#F7F7F7');
        if (el.dataFill === 'stripe') {
            tr.style.backgroundColor = (rowCount % 2 === 1) ? `rgb(${fill1.r}, ${fill1.g}, ${fill1.b})` : `rgb(${fill2.r}, ${fill2.g}, ${fill2.b})`;
        } else if (el.dataFill === 'solid') {
            tr.style.backgroundColor = `rgb(${fill1.r}, ${fill1.g}, ${fill1.b})`;
        }
        rowData.forEach((cellData, cellIdx) => {
            const td = document.createElement('td');
            td.textContent = cellData;
            if (el.borderShow) td.style.border = `1px solid ${el.borderColor || '#ccc'}`;
            td.style.padding = '1px 2px';
            td.style.textAlign = cellIdx === 3 ? 'right' : 'left';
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

window.typeObjectCreators['_renderElementPreview'] = function _bankStatmentDispatchRender(el, idx) {
    if (typeof loadedType !== 'undefined' && loadedType === 'bankstatment' && el.type === 'BSRTable') {
        return _renderActualBSRTablePreview(el, idx);
    }
    if (typeof window.bankStatmentOriginalRenderPreview === 'function') {
        return window.bankStatmentOriginalRenderPreview(el, idx);
    }
    const fallbackDiv = document.createElement('div');
    return fallbackDiv;
};

window.typeFunctions['bankstatment'].updateProperty = function(el, propId, newValue) {
    if (!el || el.type !== 'BSRTable') return;
    const propKey = propId.replace('bsrtable-', '');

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
        case 'headerfontsize': el.headerFontSize = parseFloat(newValue) || 12; break;
        case 'headerfontcolor': el.headerFontColor = newValue; break;
        case 'headerfill': el.headerFill = (newValue === 'on'); break;
        case 'headerfillcolor': el.headerFillColor = newValue; break;
        case 'headerBold': updateStyle('headerFontSty', 'B', newValue === 'on'); break;
        case 'headerItalic': updateStyle('headerFontSty', 'I', newValue === 'on'); break;
        case 'headerUnderline': updateStyle('headerFontSty', 'U', newValue === 'on'); break;

        case 'datafontfam': el.dataFontFam = newValue; break;
        case 'datafontsize': el.dataFontSize = parseFloat(newValue) || 12; break;
        case 'datafontcolor': el.dataFontColor = newValue; break;
        case 'datafill': el.dataFill = newValue; break;
        case 'datafillcolor': el.dataFillColor = newValue; break;
        case 'datafillcolor2': el.dataFillColor2 = newValue; break;
        case 'dataBold': updateStyle('dataFontSty', 'B', newValue === 'on'); break;
        case 'dataItalic': updateStyle('dataFontSty', 'I', newValue === 'on'); break;
        case 'dataUnderline': updateStyle('dataFontSty', 'U', newValue === 'on'); break;
        default:
            console.warn("Unhandled BSRTable property update:", propKey);
    }
};

window.typeFunctions['bankstatment'].populateProperties = function(el) {
    if (!el || el.type !== 'BSRTable') return;
    const getElHTML = (id) => document.getElementById(id);
    const setVal = (id, val, def) => { const i = getElHTML(id); if (i) i.value = typeof val !== 'undefined' ? val : def; };
    const setChecked = (id, val, def) => { const i = getElHTML(id); if (i) i.checked = typeof val !== 'undefined' ? !!val : !!def; };
    const prefix = 'bsrtable-';

    setVal(`${prefix}x`, el.x, 10);
    setVal(`${prefix}y`, el.y, 10);
    setVal(`${prefix}w`, el.width, 190);
    setVal(`${prefix}h`, el.height, 200);
    setChecked(`${prefix}bordershow`, el.borderShow, true);
    setVal(`${prefix}bordercolor`, el.borderColor, '#000000');
    setVal(`${prefix}borderwidth`, el.borderWidth, 0.2);

    setVal(`${prefix}headerfontfam`, el.headerFontFam, 'Helvetica');
    setVal(`${prefix}headerfontsize`, el.headerFontSize, 12);
    setVal(`${prefix}headerfontcolor`, el.headerFontColor, '#000000');
    setChecked(`${prefix}headerfill`, el.headerFill, true);
    setVal(`${prefix}headerfillcolor`, el.headerFillColor, '#cccccc');
    setChecked(`${prefix}headerBold`, (el.headerFontSty || '').includes('B'));
    setChecked(`${prefix}headerItalic`, (el.headerFontSty || '').includes('I'));
    setChecked(`${prefix}headerUnderline`, (el.headerFontSty || '').includes('U'));

    setVal(`${prefix}datafontfam`, el.dataFontFam, 'Helvetica');
    setVal(`${prefix}datafontsize`, el.dataFontSize, 12);
    setVal(`${prefix}datafontcolor`, el.dataFontColor, '#000000');
    setVal(`${prefix}datafill`, el.dataFill, 'stripe');
    setVal(`${prefix}datafillcolor`, el.dataFillColor, '#ffffff');
    setVal(`${prefix}datafillcolor2`, el.dataFillColor2, '#f3f3f3');
    setChecked(`${prefix}dataBold`, (el.dataFontSty || '').includes('B'));
    setChecked(`${prefix}dataItalic`, (el.dataFontSty || '').includes('I'));
    setChecked(`${prefix}dataUnderline`, (el.dataFontSty || '').includes('U'));

    const fontDropdowns = [
        document.getElementById(`${prefix}headerfontfam`),
        document.getElementById(`${prefix}datafontfam`)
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
};

window.typeFunctions['bankstatment'].showTypeDialog = function(dialogObj, dialogCss) {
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
                const url = `documents/type/bankstatment/dialog.php?${field.optionsEndpoint}&_=`+Date.now();
                fetch(url)
                    .then(r => r.json())
                    .then(opts => {
                        if (Array.isArray(opts)) {
                            const blankOption = document.createElement('option');
                            blankOption.value = '';
                            blankOption.textContent = '-- Select --';
                            inputEl.appendChild(blankOption);
                            opts.forEach(opt => {
                                const optionNode = document.createElement('option');
                                optionNode.value = opt.id;
                                optionNode.textContent = opt.name || opt.id;
                                inputEl.appendChild(optionNode);
                            });
                        }
                    })
                    .catch(err => console.error("Error loading select options:", err));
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
        fetch('documents/type/bankstatment/dialog.php', {
            method: 'POST',
            body: formData
        })
            .then(r => r.json())
            .then(resp => {
                if (!resp.success) {
                    console.error("Dialog submission failed:", resp.message);
                    modal.style.display = 'none';
                    return;
                }
                currentLayout.dialogData = resp.data || {};
                modal.style.display = 'none';
                postLayoutToPdf();
            })
            .catch(err => {
                console.error("Error in dialog submission:", err);
                modal.style.display = 'none';
            });
    };
};

(function () {
    if (!window.EditorObject || !window.TableObject) return;
    if (!window.typeStrategies) window.typeStrategies = {};
    var TYPE_CODE = 'bankstatment';
    var fns = (window.typeFunctions && window.typeFunctions[TYPE_CODE]) || {};
    var renderFn = window.typeObjectCreators && window.typeObjectCreators['_renderElementPreview'];
    ['BSRTable'].forEach(function (t) {
        window.typeStrategies[t] = {
            render: renderFn,
            populate: fns.populateProperties,
            update: fns.updateProperty,
            dialog: fns.showTypeDialog,
            typeCode: TYPE_CODE
        };
        try { window.EditorObject.register(t, window.TableObject); } catch (e) {}
    });
})();
