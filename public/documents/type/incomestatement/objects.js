window.typeObjectCreators = window.typeObjectCreators || {};
window.typeFunctions = window.typeFunctions || {};
window.typeFunctions['incomestatement'] = window.typeFunctions['incomestatement'] || {};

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

if (typeof window.typeObjectCreators['ISTable'] === 'undefined') {
    window.typeObjectCreators['ISTable'] = function(nextId) {
        return {
            id: nextId, type: 'ISTable',
            x: 10, y: 10, width: 190, height: 150,
            border: { show: true, color: '#000000', width: 0.2, top: true, right: true, bottom: true, left: true },
            headerStyle: { fontFam: 'Helvetica', fontSty: 'B', fontSize: 10, fontColor: '#000000', fill: true, fillColor: '#E0E0E0' },
            dataStyle: { fontFam: 'Helvetica', fontSty: '', fontSize: 9, fontColor: '#333333', fill: 'stripe', fillColor: '#FFFFFF', fillColor2: '#F7F7F7' },
            colors: { revenue: '#28a745', expense: '#dc3545', totals: '#000000' },
            columns: [],
            borderShow: true, borderColor: '#000000', borderWidth: 0.2,
            headerFontFam: 'Helvetica', headerFontSty: 'B', headerFontSize: 10, headerFontColor: '#000000',
            headerFill: true, headerFillColor: '#E0E0E0',
            dataFontFam: 'Helvetica', dataFontSty: '', dataFontSize: 9, dataFontColor: '#333333',
            dataFill: 'stripe', dataFillColor: '#FFFFFF', dataFillColor2: '#F7F7F7',
            dataHierarchy: true, dataMulticolor: true,
            colorRevenue: '#28a745', colorExpense: '#dc3545', colorTotals: '#000000',
            hideNoBalance: false,
            bind: 'none'
        };
    };
}

if (typeof window.incomeStatementOriginalRenderPreview === 'undefined') {
    if (window.typeObjectCreators && typeof window.typeObjectCreators['_renderElementPreview'] === 'function') {
        if (window.typeObjectCreators['_renderElementPreview'].name !== '_incomeStatementDispatchRender') {
            window.incomeStatementOriginalRenderPreview = window.typeObjectCreators['_renderElementPreview'];
        }
    } else {
        window.incomeStatementOriginalRenderPreview = null;
    }
}

function _renderActualISTablePreview(el, idx) {
    if (el.type !== 'ISTable') return null;
    const div = document.createElement('div');
    div.className = 'element';
    div.setAttribute('data-index', idx);
    div.style.left = (el.x || 0) * 3 + 'px';
    div.style.top = (el.y || 0) * 3 + 'px';
    div.style.width = (el.width || 180) * 3 + 'px';
    div.style.height = (el.height || 150) * 3 + 'px';
    div.style.position = 'absolute';
    div.style.boxSizing = 'border-box';
    div.style.cursor = 'move';
    div.style.overflow = 'hidden';
    div.style.border = `1px solid ${el.borderShow ? (el.borderColor || '#333') : 'transparent'}`;
    div.style.background = 'rgba(240, 245, 240, 0.5)';
    const currentScale = typeof scale !== 'undefined' ? scale : 1.0;
    const table = document.createElement('table');
    table.style.width = '100%';
    table.style.height = '100%';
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
    const _fallbackColDefs = [
        { id: 'name',   header: 'Account Name' },
        { id: 'amount', header: 'Amount' }
    ];
    const colDefs = (Array.isArray(el.columns) && el.columns.length > 0)
        ? el.columns.map(function (c) { return { id: c.id, header: (c.label != null ? c.label : c.header), align: c.align }; })
        : _fallbackColDefs;
    colDefs.forEach(def => {
        const th = document.createElement('th');
        th.textContent = def.header;
        if (el.borderShow) th.style.border = `1px solid ${el.borderColor || '#ccc'}`;
        th.style.padding = '1px 2px';
        let thAlign = def.id === 'amount' ? 'right' : 'left';
        if (def.align === 'L') thAlign = 'left';
        else if (def.align === 'R') thAlign = 'right';
        else if (def.align === 'C') thAlign = 'center';
        th.style.textAlign = thAlign;
        headerTr.appendChild(th);
    });
    thead.appendChild(headerTr);
    table.appendChild(thead);
    const tbody = document.createElement('tbody');
    const sampleDataRows = [
        { group: 'R', level: 0, name: 'Income', amount: '10,000.00' },
        { group: 'R', level: 1, name: '  Sales Revenue', amount: '9,500.00' },
        { group: 'R', level: 1, name: '  Interest Income', amount: '500.00' },
        { group: 'E', level: 0, name: 'Expenses', amount: '(6,000.00)' },
        { group: 'E', level: 1, name: '  Cost of Goods Sold', amount: '(4,000.00)' },
        { group: 'E', level: 1, name: '  Operating Expenses', amount: '(2,000.00)' },
        { group: 'T', level: 0, name: 'Total Revenue', amount: '10,000.00' },
        { group: 'T', level: 0, name: 'Total Expenses', amount: '(6,000.00)' },
        { group: 'T', level: 0, name: 'Net Income', amount: '4,000.00' }
    ];
    const dColor = hexToRgb(el.dataFontColor || '#333333');
    const dFStyle = el.dataFontSty || '';
    const dWeight = dFStyle.includes('B') ? 'bold' : 'normal';
    const dItalic = dFStyle.includes('I') ? 'italic' : 'normal';
    const dUnderl = dFStyle.includes('U') ? 'underline' : 'none';
    const fill1 = hexToRgb(el.dataFillColor || '#FFFFFF');
    const fill2 = hexToRgb(el.dataFillColor2 || '#F7F7F7');
    let rowCount = 0;
    sampleDataRows.forEach(rowData => {
        if (el.hideNoBalance && parseFloat(rowData.amount.replace(/[(,)]/g, '')) === 0 && rowData.group !== 'T') return;
        rowCount++;
        const tr = document.createElement('tr');
        let rowFontColor = dColor;
        if (el.dataMulticolor) {
            if (rowData.group === 'R') { const c = hexToRgb(el.colorRevenue || '#28a745'); rowFontColor = c; }
            else if (rowData.group === 'E') { const c = hexToRgb(el.colorExpense || '#dc3545'); rowFontColor = c; }
            else if (rowData.group === 'T') { const c = hexToRgb(el.colorTotals || '#000000'); rowFontColor = c; }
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
        let labelText = rowData.name;
        if (el.dataHierarchy) {
            labelText = '\u00A0\u00A0'.repeat(rowData.level) + labelText;
        }
        colDefs.forEach(def => {
            const td = document.createElement('td');
            let cellText = '';
            let tdAlign = 'left';
            if (def.id === 'name') {
                cellText = labelText;
            } else if (def.id === 'amount') {
                cellText = rowData.amount;
                tdAlign = 'right';
            }
            if (def.align === 'L') tdAlign = 'left';
            else if (def.align === 'R') tdAlign = 'right';
            else if (def.align === 'C') tdAlign = 'center';
            td.textContent = cellText;
            if (el.borderShow) td.style.border = `1px solid ${el.borderColor || '#ccc'}`;
            td.style.padding = '1px 2px';
            td.style.textAlign = tdAlign;
            tr.appendChild(td);
        });
        tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    div.appendChild(table);
    const resizeHandle = document.createElement('div');
    resizeHandle.className = 'resize-br-handle';
    div.appendChild(resizeHandle);
    resizeHandle.addEventListener('mousedown', e => {
        e.stopPropagation(); e.preventDefault();
        activeElementIndex = idx; resizingElementIndex = idx; resizingCorner = 'BR';
    });
    div.addEventListener('mousedown', e => {
        activeElementDiv = div;
        isDragging = true;
        offsetX = e.offsetX;
        offsetY = e.offsetY;
        activeElementIndex = idx;
        loadProperties(idx);
        e.preventDefault();
        if (el.id) objectListSel.value = el.id.toString(); else objectListSel.value = '';
    });
    return div;
}

window.typeObjectCreators['_renderElementPreview'] = function _incomeStatementDispatchRender(el, idx) {
    if (typeof loadedType !== 'undefined' && loadedType === 'incomestatement' && el.type === 'ISTable') {
        return _renderActualISTablePreview(el, idx);
    }
    if (typeof window.incomeStatementOriginalRenderPreview === 'function') {
        return window.incomeStatementOriginalRenderPreview(el, idx);
    }
    const fallbackDiv = document.createElement('div');
    fallbackDiv.className = 'element';
    fallbackDiv.textContent = `Preview N/A (IS Dispatch Fallback) for ${el.type}`;
    fallbackDiv.style.border = '1px solid red';
    fallbackDiv.style.position = 'absolute';
    fallbackDiv.style.left = (el.x || 0) * 3 + 'px';
    fallbackDiv.style.top = (el.y || 0) * 3 + 'px';
    return fallbackDiv;
};

window.typeFunctions['incomestatement'].updateProperty = function(el, propId, newValue) {
    if (!el || el.type !== 'ISTable') return;
    const propKey = propId.replace('istable-', '');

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
        case 'w': el.width = parseFloat(newValue) || 180; break;
        case 'h': el.height = parseFloat(newValue) || 150; break;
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
        case 'colorrevenue': el.colorRevenue = newValue; break;
        case 'colorexpense': el.colorExpense = newValue; break;
        case 'colortotals': el.colorTotals = newValue; break;
        case 'hidenobalance': el.hideNoBalance = (newValue === 'on'); break;
        default:
            console.warn("Unhandled ISTable property in update:", propKey);
    }
};

window.typeFunctions['incomestatement'].populateProperties = function(el) {
    if (!el || el.type !== 'ISTable') return;
    const getElHTML = (id) => document.getElementById(id);
    const setVal = (id, val, def) => { const i = getElHTML(id); if (i) i.value = typeof val !== 'undefined' ? val : def; };
    const setChecked = (id, val, def) => { const i = getElHTML(id); if (i) i.checked = typeof val !== 'undefined' ? !!val : !!def; };
    const prefix = 'istable-';

    setVal(`${prefix}x`, el.x, 10);
    setVal(`${prefix}y`, el.y, 10);
    setVal(`${prefix}w`, el.width, 180);
    setVal(`${prefix}h`, el.height, 150);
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
    setVal(`${prefix}colorrevenue`, el.colorRevenue, '#28a745');
    setVal(`${prefix}colorexpense`, el.colorExpense, '#dc3545');
    setVal(`${prefix}colortotals`, el.colorTotals, '#000000');
    setChecked(`${prefix}hidenobalance`, el.hideNoBalance, false);

    const fontDropdowns = [
        document.getElementById('istable-headerfontfam'),
        document.getElementById('istable-datafontfam')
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
        if (select.id === 'istable-headerfontfam') {
            setVal(select.id, el.headerFontFam, 'Helvetica');
        } else if (select.id === 'istable-datafontfam') {
            setVal(select.id, el.dataFontFam, 'Helvetica');
        }
    });
    var _colsContainer = document.getElementById('istable-columns-editor');
    if (_colsContainer && window.renderColumnsEditor) {
        window.renderColumnsEditor(el, _colsContainer, {
            columnIds: ['name', 'amount'],
            defaultLabels: { name: 'Account Name', amount: 'Amount' },
            fieldMap: null,
            getFallback: function (e) { return window.typeFunctions['incomestatement'].getColumnsFallback(e); },
            onChange: function () { if (window.__editor) window.__editor.render(); }
        });
    }
};
window.typeFunctions['incomestatement'].getColumnsFallback = function (el) {
    return [
        { id: 'name', label: 'Account Name', width: null },
        { id: 'amount', label: 'Amount', width: 40 }
    ];
};

window.typeFunctions['incomestatement'].showTypeDialog = function(dialogObj, dialogCss) {
    if (dialogCss) {
        const styleTag = document.getElementById('typeDialogDynamicCss') || document.createElement('style');
        styleTag.id = 'typeDialogDynamicCss';
        styleTag.innerHTML = dialogCss;
        document.head.appendChild(styleTag);
    }
    const dialogTitle = document.getElementById('type-dialog-title');
    const dialogBody  = document.getElementById('type-dialog-body');
    const modal       = document.getElementById('type-dialog-modal');
    const btnCancel   = document.getElementById('type-dialog-cancel');
    const btnOk       = document.getElementById('type-dialog-ok');
    dialogTitle.textContent = dialogObj.title || 'Parameters';
    dialogBody.innerHTML    = '';
    const fieldElements = {};
    dialogObj.fields.forEach(field => {
        const labelEl = document.createElement('label');
        labelEl.textContent = field.label || field.name;
        labelEl.style.display = 'block';
        dialogBody.appendChild(labelEl);
        let inputEl;
        if (field.type === 'select') {
            inputEl = document.createElement('select');
            if (field.optionsEndpoint) {
                const url = `documents/type/incomestatement/dialog.php?${field.optionsEndpoint}&_=`+Date.now();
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
                    .catch(err => console.error("Error loading select options for incomestatement dialog:", err));
            }
        } else {
            inputEl = document.createElement('input');
            inputEl.type = field.type || 'text';
        }
        inputEl.name = field.name;
        inputEl.style.width = '100%';
        dialogBody.appendChild(inputEl);
        fieldElements[field.name] = inputEl;
    });
    modal.style.display = 'flex';
    btnCancel.onclick = () => {
        modal.style.display = 'none';
    };
    btnOk.onclick = () => {
        const formData = new FormData();
        dialogObj.fields.forEach(field => {
            const val = fieldElements[field.name].value;
            formData.append(field.name, val);
        });
        fetch('documents/type/incomestatement/dialog.php', {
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
window.typeStrategies['ISTable'] = {
    render:   _renderActualISTablePreview,
    populate: window.typeFunctions['incomestatement'].populateProperties,
    update:   window.typeFunctions['incomestatement'].updateProperty,
    dialog:   window.typeFunctions['incomestatement'].showTypeDialog,
    typeCode: 'incomestatement'
};
