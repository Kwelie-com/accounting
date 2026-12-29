window.typeObjectCreators = window.typeObjectCreators || {};
window.typeFunctions = window.typeFunctions || {};
if (!window.typeFunctions['supplier_statement']) {
    window.typeFunctions['supplier_statement'] = {};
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

if (typeof window.supplierStatementObjectTypes === 'undefined') {
    window.supplierStatementObjectTypes = Object.freeze([
        'SupplierStatement_TransactionsTable', 'SupplierStatement_AgingTable',
        'SupplierStatement_SupplierName', 'SupplierStatement_SupplierCode', 'SupplierStatement_SupplierEmail',
        'SupplierStatement_SupplierPhone', 'SupplierStatement_SupplierInfo', 'SupplierStatement_StatementDate'
    ]);
}

if (typeof window.defaultSSTextObjectProps === 'undefined') {
    window.defaultSSTextObjectProps = (objType) => {
        const placeholderValue = objType.replace('SupplierStatement_', '').replace(/([A-Z])/g, ' $1').trim();
        return {
            type: objType, id: 0,
            x: 10, y: 10, width: 50, height: 7,
            value: placeholderValue,
            fontFamily: 'Helvetica', fontSize: 10, fontStyle: '',
            textColor: '#000000', bind: 'none',
            align: 'L', fill: false, fillColor: '#FFFFFF',
            borderL: false, borderT: false, borderR: false, borderB: false,
            drawColor: '#000000', lineWidth: 0.2
        };
    };
}

window.supplierStatementObjectTypes.forEach(objType => {
    if (typeof window.typeObjectCreators[objType] === 'undefined') {
        window.typeObjectCreators[objType] = function(nextId) {
            let newEl;
            if (objType === 'SupplierStatement_TransactionsTable') {
                newEl = {
                    id: nextId, type: objType, x: 10, y: 50, width: 190, height: 150,
                    headerFontFamily: 'Helvetica', headerFontSize: 9, headerFontStyle: 'B', headerFontColor: '#FFFFFF', headerFill: true, headerFillColor: '#444444',
                    dataFontFamily: 'Helvetica', dataFontSize: 8, dataFontStyle: '', dataFontColor: '#333333', dataFill: 'stripe', dataFillColor: '#FFFFFF', dataFillColor2: '#F0F0F0',
                    showBorders: true, borderColor: '#DDDDDD', borderWidth: 0.2, currencySymbol: '$', bind: 'none',
                    labelDate: "Date", labelRef: "Reference", labelDesc: "Description", labelDebit: "Debit", labelCredit: "Credit", labelBalance: "Balance"
                };
            } else if (objType === 'SupplierStatement_AgingTable') {
                newEl = {
                    id: nextId, type: objType, x: 10, y: 210, width: 190, height: 20,
                    fontFamily: 'Helvetica', fontSize: 9,
                    headerColor: '#000000', valueColor: '#000000',
                    showBorders: true, borderColor: '#DDDDDD', borderWidth: 0.2, currencySymbol: '$', bind: 'footer',
                    labelCurrent: "Current", label30: "30 Days", label60: "60 Days", label90: "90 Days", label120: "120+ Days", labelTotal: "Total Due"
                };
            } else if (objType === 'SupplierStatement_SupplierInfo') {
                newEl = { ...window.defaultSSTextObjectProps(objType), id: nextId };
                newEl.value = "Supplier Address Line 1\nSupplier Address Line 2\nCity, Postal Code";
                newEl.width = 80; newEl.height = 20; newEl.lineHeight = 5;
            } else {
                newEl = { ...window.defaultSSTextObjectProps(objType), id: nextId };
            }
            newEl.id = nextId;
            return newEl;
        }
    }
});


function _renderActualSupplierStatementPreview(el, idx) {
    const div = document.createElement('div');
    div.className = 'element';
    div.setAttribute('data-index', idx);
    div.style.left = (el.x || 0) * 3 + 'px';
    div.style.top = (el.y || 0) * 3 + 'px';
    div.style.width = (el.width || 190) * 3 + 'px';
    div.style.height = (el.height || 10) * 3 + 'px';
    div.style.position = 'absolute';
    div.style.boxSizing = 'border-box';
    div.style.cursor = 'move';
    div.style.overflow = 'hidden';
    div.style.padding = '1px';
    const currentScale = typeof scale !== 'undefined' ? scale : 1.0;

    if (el.type === 'SupplierStatement_TransactionsTable' || el.type === 'SupplierStatement_AgingTable') {
        div.style.border = `1px solid ${el.showBorders ? (el.borderColor || '#333') : 'transparent'}`;
        div.style.background = 'rgba(230, 245, 255, 0.6)';
        const table = document.createElement('table');
        table.style.width = '100%';
        table.style.borderCollapse = 'collapse';
        const baseDataFontSize = el.type === 'SupplierStatement_TotalsTable' ? (el.fontSize || 9) : (el.dataFontSize || 8);
        table.style.fontSize = (baseDataFontSize * currentScale * 0.7) + 'px';
        table.style.fontFamily = el.dataFontFamily || el.fontFamily || 'Helvetica';
        const thead = document.createElement('thead');
        const headerTr = document.createElement('tr');
        headerTr.style.fontFamily = el.headerFontFamily || el.fontFamily || 'Helvetica';
        headerTr.style.fontSize = ((el.headerFontSize || 9) * currentScale * 0.7) + 'px';
        const hColor = hexToRgb(el.headerFontColor || el.headerColor || '#000000');
        headerTr.style.color = `rgb(${hColor.r}, ${hColor.g}, ${hColor.b})`;
        if (el.headerFillColor) {
            const hBgColor = hexToRgb(el.headerFillColor);
            headerTr.style.backgroundColor = `rgb(${hBgColor.r}, ${hBgColor.g}, ${hBgColor.b})`;
        }
        const hFStyle = el.headerFontStyle || el.fontStyle || '';
        headerTr.style.fontWeight = hFStyle.includes('B') ? 'bold' : 'normal';
        headerTr.style.fontStyle = hFStyle.includes('I') ? 'italic' : 'normal';
        headerTr.style.textDecoration = hFStyle.includes('U') ? 'underline' : 'none';
        let headers = [];
        if (el.type === 'SupplierStatement_TransactionsTable') {
            headers = [el.labelDate || "Date", el.labelRef || "Reference", el.labelDesc || "Description", el.labelDebit || "Debit", el.labelCredit || "Credit", el.labelBalance || "Balance"];
        } else if (el.type === 'SupplierStatement_AgingTable') {
            headers = [el.labelCurrent || "Current", el.label30 || "30 Days", el.label60 || "60 Days", el.label90 || "90 Days", el.label120 || "120+ Days", el.labelTotal || "Total Due"];
        }
        headers.forEach(text => {
            const th = document.createElement('th');
            th.textContent = text;
            if (el.showBorders) th.style.border = '1px solid #ccc';
            th.style.padding = '2px';
            thead.appendChild(th);
        });
        table.appendChild(thead);
        div.appendChild(table);
    } else {
        const borderColorHex = el.drawColor || '#000000';
        const borderRGBGlobal = hexToRgb(borderColorHex);
        const lwScaled = (el.lineWidth || 0.2) * 3;
        div.style.borderLeft = el.borderL ? `${lwScaled}px solid rgb(${borderRGBGlobal.r},${borderRGBGlobal.g},${borderRGBGlobal.b})` : 'none';
        div.style.borderTop = el.borderT ? `${lwScaled}px solid rgb(${borderRGBGlobal.r},${borderRGBGlobal.g},${borderRGBGlobal.b})` : 'none';
        div.style.borderRight = el.borderR ? `${lwScaled}px solid rgb(${borderRGBGlobal.r},${borderRGBGlobal.g},${borderRGBGlobal.b})` : 'none';
        div.style.borderBottom = el.borderB ? `${lwScaled}px solid rgb(${borderRGBGlobal.r},${borderRGBGlobal.g},${borderRGBGlobal.b})` : 'none';
        if (!el.borderL && !el.borderT && !el.borderR && !el.borderB) {
            div.style.border = '1px dashed #ccc';
        }
        if (el.fill) {
            const fillRGBGlobal = hexToRgb(el.fillColor || '#FFFFFF');
            div.style.backgroundColor = `rgb(${fillRGBGlobal.r},${fillRGBGlobal.g},${fillRGBGlobal.b})`;
        } else {
            div.style.backgroundColor = 'rgba(255,255,255,0.0)';
        }
        div.style.display = 'flex';
        div.style.alignItems = (el.type === 'SupplierStatement_SupplierInfo') ? 'flex-start' : 'center';
        div.style.justifyContent = (el.align === 'C' ? 'center' : (el.align === 'R' ? 'flex-end' : 'flex-start'));
        div.style.padding = '1px 2px';
        div.style.whiteSpace = (el.type === 'SupplierStatement_SupplierInfo') ? 'pre-wrap' : 'nowrap';
        div.textContent = el.value || `[${el.type.replace('SupplierStatement_','')}]`;
        div.style.fontFamily = el.fontFamily || 'Helvetica';
        div.style.fontSize = `${(el.fontSize || 10) * currentScale}px`;
        const textColorHex = el.textColor || '#000000';
        const rgbText = hexToRgb(textColorHex);
        div.style.color = `rgb(${rgbText.r},${rgbText.g},${rgbText.b})`;
        div.style.fontWeight = (el.fontStyle || '').includes('B') ? 'bold' : 'normal';
        div.style.fontStyle = (el.fontStyle || '').includes('I') ? 'italic' : 'normal';
        div.style.textDecoration = (el.fontStyle || '').includes('U') ? 'underline' : 'none';
    }

    const resizeHandle = document.createElement('div');
    resizeHandle.className = 'resize-br-handle';
    div.appendChild(resizeHandle);
    resizeHandle.addEventListener('mousedown', e => { e.stopPropagation(); e.preventDefault(); activeElementIndex = idx; resizingElementIndex = idx; resizingCorner = 'BR'; });
    div.addEventListener('mousedown', e => { activeElementDiv = div; isDragging = true; offsetX = e.offsetX; offsetY = e.offsetY; activeElementIndex = idx; loadProperties(idx); e.preventDefault(); if (el.id) objectListSel.value = el.id.toString(); else objectListSel.value = ''; });
    return div;
}

if (typeof window.supplierStatementGlobalOriginalRenderPreview === 'undefined') {
    if (window.typeObjectCreators && typeof window.typeObjectCreators['_renderElementPreview'] === 'function') {
        if (window.typeObjectCreators['_renderElementPreview'].name !== '_supplierStatementDispatchRender') {
            window.supplierStatementGlobalOriginalRenderPreview = window.typeObjectCreators['_renderElementPreview'];
        }
    } else {
        window.supplierStatementGlobalOriginalRenderPreview = null;
    }
}

window.typeObjectCreators['_renderElementPreview'] = function _supplierStatementDispatchRender(el, idx) {
    if (typeof loadedType !== 'undefined' && loadedType === 'supplier_statement' && window.supplierStatementObjectTypes.includes(el.type)) {
        return _renderActualSupplierStatementPreview(el, idx);
    }
    if (typeof window.supplierStatementGlobalOriginalRenderPreview === 'function') {
        return window.supplierStatementGlobalOriginalRenderPreview(el, idx);
    }
    return document.createElement('div');
};

window.typeFunctions['supplier_statement'].updateProperty = function(el, propId, newValue) {
    const propKey = propId.replace(/^ss-(tr|ag)-/, '').replace(/^css-[a-z]+-/, '');
    if (['x', 'y', 'width', 'height', 'fontSize', 'headerFontSize', 'dataFontSize', 'lineWidth', 'lineHeight', 'borderWidth'].includes(propKey)) {
        el[propKey] = parseFloat(newValue) || 0;
    } else if (['fill', 'borderL', 'borderT', 'borderR', 'borderB', 'showBorders', 'headerFill'].includes(propKey)) {
        el[propKey] = (newValue === 'on');
    } else {
        el[propKey] = newValue;
    }
};

window.typeFunctions['supplier_statement'].populateProperties = function(el) {
    const getElHTML = (id) => document.getElementById(id);
    const setVal = (id, val, def) => { const i = getElHTML(id); if (i) i.value = typeof val !== 'undefined' ? val : def; };
    const setChecked = (id, val, def) => { const i = getElHTML(id); if (i) i.checked = typeof val !== 'undefined' ? !!val : !!def; };

    let prefix = '';
    if (el.type === 'SupplierStatement_TransactionsTable') prefix = 'ss-tr-';
    else if (el.type === 'SupplierStatement_AgingTable') prefix = 'ss-ag-';
    else prefix = 'css-' + el.type.replace('SupplierStatement_', '').toLowerCase() + '-';

    const fontDropdowns = [
        document.getElementById(`${prefix}headerFontFamily`),
        document.getElementById(`${prefix}dataFontFamily`),
        document.getElementById(`${prefix}fontFamily`)
    ].filter(Boolean);

    fontDropdowns.forEach(select => {
        select.querySelectorAll('option.custom-font, option.separator').forEach(opt => opt.remove());
        if (window.donnotec && window.donnotec.customFonts && window.donnotec.customFonts.length > 0) {
            if (!select.querySelector('option.separator')) {
                const separator = document.createElement('option');
                separator.disabled = true; separator.textContent = '--- Custom ---'; separator.className = 'separator';
                select.appendChild(separator);
            }
            window.donnotec.customFonts.forEach(font => {
                const option = document.createElement('option');
                option.value = font.family; option.textContent = font.name; option.className = 'custom-font';
                select.appendChild(option);
            });
        }
    });

    if (el.type === 'SupplierStatement_TransactionsTable') {
        setVal(`${prefix}x`, el.x); setVal(`${prefix}y`, el.y); setVal(`${prefix}width`, el.width); setVal(`${prefix}height`, el.height);
        setChecked(`${prefix}showBorders`, el.showBorders); setVal(`${prefix}borderColor`, el.borderColor); setVal(`${prefix}borderWidth`, el.borderWidth);
        setVal(`${prefix}headerFontFamily`, el.headerFontFamily); setVal(`${prefix}headerFontSize`, el.headerFontSize); setVal(`${prefix}headerFontStyle`, el.headerFontStyle);
        setVal(`${prefix}headerFontColor`, el.headerFontColor); setChecked(`${prefix}headerFill`, el.headerFill); setVal(`${prefix}headerFillColor`, el.headerFillColor);
        setVal(`${prefix}dataFontFamily`, el.dataFontFamily); setVal(`${prefix}dataFontSize`, el.dataFontSize); setVal(`${prefix}dataFontColor`, el.dataFontColor);
        setVal(`${prefix}dataFill`, el.dataFill); setVal(`${prefix}dataFillColor`, el.dataFillColor); setVal(`${prefix}dataFillColor2`, el.dataFillColor2);
        setVal(`${prefix}currencySymbol`, el.currencySymbol);
        setVal(`${prefix}labelDate`, el.labelDate, "Date"); setVal(`${prefix}labelRef`, el.labelRef, "Reference"); setVal(`${prefix}labelDesc`, el.labelDesc, "Description");
        setVal(`${prefix}labelDebit`, el.labelDebit, "Debit"); setVal(`${prefix}labelCredit`, el.labelCredit, "Credit"); setVal(`${prefix}labelBalance`, el.labelBalance, "Balance");
    } else if (el.type === 'SupplierStatement_AgingTable') {
        setVal(`${prefix}x`, el.x); setVal(`${prefix}y`, el.y); setVal(`${prefix}width`, el.width);
        setVal(`${prefix}fontFamily`, el.fontFamily); setVal(`${prefix}fontSize`, el.fontSize);
        setVal(`${prefix}headerColor`, el.headerColor); setVal(`${prefix}valueColor`, el.valueColor);
        setChecked(`${prefix}showBorders`, el.showBorders); setVal(`${prefix}borderColor`, el.borderColor); setVal(`${prefix}borderWidth`, el.borderWidth);
        setVal(`${prefix}currencySymbol`, el.currencySymbol);
        setVal(`${prefix}labelCurrent`, el.labelCurrent, "Current"); setVal(`${prefix}label30`, el.label30, "30 Days"); setVal(`${prefix}label60`, el.label60, "60 Days");
        setVal(`${prefix}label90`, el.label90, "90 Days"); setVal(`${prefix}label120`, el.label120, "120+ Days"); setVal(`${prefix}labelTotal`, el.labelTotal, "Total Due");
    } else {
        setVal(`${prefix}x`, el.x); setVal(`${prefix}y`, el.y); setVal(`${prefix}width`, el.width); setVal(`${prefix}height`, el.height);
        setVal(`${prefix}fontFamily`, el.fontFamily); setVal(`${prefix}fontSize`, el.fontSize); setVal(`${prefix}fontStyle`, el.fontStyle);
        setVal(`${prefix}textColor`, el.textColor); setChecked(`${prefix}fill`, el.fill); setVal(`${prefix}fillColor`, el.fillColor);
        setVal(`${prefix}align`, el.align); setChecked(`${prefix}borderL`, el.borderL); setChecked(`${prefix}borderT`, el.borderT); setChecked(`${prefix}borderR`, el.borderR); setChecked(`${prefix}borderB`, el.borderB);
        setVal(`${prefix}drawColor`, el.drawColor); setVal(`${prefix}lineWidth`, el.lineWidth); setVal(`${prefix}bind`, el.bind);
        if (el.type === 'SupplierStatement_SupplierInfo') {
            setVal(`${prefix}lineHeight`, el.lineHeight);
        }
    }
};

window.typeFunctions['supplier_statement'].showTypeDialog = function(dialogObj, dialogCss) {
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
                const url = `documents/type/supplier_statement/dialog.php?${field.optionsEndpoint}&_=` + Date.now();
                fetch(url).then(r => r.json()).then(opts => {
                    if (Array.isArray(opts)) {
                        const defaultOption = document.createElement('option');
                        defaultOption.value = ''; defaultOption.textContent = '-- Select --';
                        inputEl.appendChild(defaultOption);
                        opts.forEach(opt => {
                            const optionNode = document.createElement('option');
                            optionNode.value = opt.id; optionNode.textContent = opt.name || opt.id;
                            inputEl.appendChild(optionNode);
                        });
                    }
                }).catch(err => console.error("Error loading select options:", err));
            }
        } else {
            inputEl = document.createElement('input');
            inputEl.type = field.type || 'text';
            inputEl.name = field.name;
            if (field.type === 'date') {
                inputEl.value = new Date().toISOString().slice(0, 10);
            }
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
            formData.append(field.name, fieldElements[field.name].value);
        });
        fetch('documents/type/supplier_statement/dialog.php', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(resp => {
            if (!resp.success) {
                alert("Error: " + (resp.message || "Unknown error"));
                modal.style.display = 'none';
                return;
            }
            currentLayout.dialogData = resp.data || {};
            if (typeof postLayoutToPdf === 'function') {
                postLayoutToPdf();
            } else {
                alert('Error: PDF generation function is missing.');
            }
            modal.style.display = 'none';
        })
        .catch(err => {
            alert("Network error or invalid response from parameter processing.");
            modal.style.display = 'none';
        });
    };
};

(function () {
    if (!window.EditorObject || !window.TableObject) return;
    if (!window.typeStrategies) window.typeStrategies = {};
    var TYPE_CODE = 'supplier_statement';
    var fns = (window.typeFunctions && window.typeFunctions[TYPE_CODE]) || {};
    var renderFn = window.typeObjectCreators && window.typeObjectCreators['_renderElementPreview'];
    var types = window.supplierStatementObjectTypes || [];
    types.forEach(function (t) {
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
