window.typeObjectCreators = window.typeObjectCreators || {};
window.typeFunctions = window.typeFunctions || {};
if (!window.typeFunctions['supplier_invoice']) {
    window.typeFunctions['supplier_invoice'] = {};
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

if (typeof window.supplierInvoiceObjectTypes === 'undefined') {
    window.supplierInvoiceObjectTypes = Object.freeze([
        'SupplierInvoice_SupplierCode', 'SupplierInvoice_SupplierName', 'SupplierInvoice_SupplierEmail',
        'SupplierInvoice_SupplierPhone', 'SupplierInvoice_SupplierInfo', 'SupplierInvoice_InvoiceNumber',
        'SupplierInvoice_PONumber', 'SupplierInvoice_SupplierInvoiceRef', 'SupplierInvoice_Date', 'SupplierInvoice_DueDate',
        'SupplierInvoice_AttentionName', 'SupplierInvoice_AttentionNumber', 'SupplierInvoice_Note',
        'SupplierInvoice_DocType', 'SupplierInvoice_ItemsTable', 'SupplierInvoice_TotalsTable'
    ]);
}

if (typeof window.defaultSITextObjectProps === 'undefined') {
    window.defaultSITextObjectProps = (objType) => {
        const placeholderValue = objType.replace('SupplierInvoice_', '').replace(/([A-Z])/g, ' $1').trim();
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

window.supplierInvoiceObjectTypes.forEach(objType => {
    if (typeof window.typeObjectCreators[objType] === 'undefined') {
        window.typeObjectCreators[objType] = function(nextId) {
            let newEl;
            if (objType === 'SupplierInvoice_ItemsTable') {
                newEl = {
                    id: nextId, type: objType, x: 10, y: 90, width: 190, height: 120,
                    headerFontFamily: 'Helvetica', headerFontSize: 10, headerFontStyle: 'B', headerFontColor: '#FFFFFF', headerFill: true, headerFillColor: '#4F81BD',
                    dataFontFamily: 'Helvetica', dataFontSize: 9, dataFontStyle: '', dataFontColor: '#000000',
                    dataFill: 'stripe', dataFillColor: '#FFFFFF', dataFillColor2: '#DCE6F1',
                    lineHeight: 7, showVATColumn: true, showBorders: true, borderColor: '#DDDDDD', borderWidth: 0.2,
                    labelDesc: "Description", labelQty: "Qty", labelPrice: "Unit Price", labelVAT: "VAT", labelLineTotal: "Total",
                    currencySymbol: "$", currencyDecimals: 2,
                    bind: 'none'
                };
            } else if (objType === 'SupplierInvoice_TotalsTable') {
                newEl = {
                    id: nextId, type: objType, x: 130, y: 215, width: 70, height: 21,
                    fontFamily: 'Helvetica', fontSize: 10, fontStyle: '', textColor: '#000000',
                    lineHeight: 7, showBorders: true, borderColor: '#DDDDDD', borderWidth: 0.2,
                    labelSubtotal: "Subtotal", labelVatTotal: "VAT", labelGrandTotal: "Total Due",
                    currencySymbol: "$", currencyDecimals: 2,
                    bind: 'footer'
                };
            } else if (objType === 'SupplierInvoice_SupplierInfo' || objType === 'SupplierInvoice_Note') {
                newEl = { ...window.defaultSITextObjectProps(objType), id: nextId };
                newEl.value = objType === 'SupplierInvoice_SupplierInfo' ? "Supplier Address\nAnd Details" : "Thank you for your business!";
                newEl.width = 80; newEl.height = 20; newEl.lineHeight = 5; newEl.fontSize = 9; newEl.align = 'L';
            } else if (objType === 'SupplierInvoice_DocType') {
                newEl = { ...window.defaultSITextObjectProps(objType), id: nextId };
                newEl.fontStyle = 'B'; newEl.fontSize = 14; newEl.value = "SUPPLIER INVOICE";
                newEl.labelInvoice = "SUPPLIER INVOICE"; newEl.labelCreditNote = "CREDIT NOTE";
            } else {
                newEl = { ...window.defaultSITextObjectProps(objType), id: nextId };
                if (objType === 'SupplierInvoice_InvoiceNumber') { newEl.fontStyle = 'B'; newEl.value = "BILL-00001"; }
                else if (objType === 'SupplierInvoice_PONumber') { newEl.value = "PO-00001"; }
                else if (objType === 'SupplierInvoice_SupplierInvoiceRef') { newEl.value = "SUP-INC-001"; }
                else if (objType === 'SupplierInvoice_Date' || objType === 'SupplierInvoice_DueDate') { newEl.value = new Date().toISOString().slice(0, 10); }
            }
            return newEl;
        }
    }
});

if (typeof window.supplierInvoiceGlobalOriginalRenderPreview === 'undefined') {
    if (window.typeObjectCreators && typeof window.typeObjectCreators['_renderElementPreview'] === 'function') {
        if (window.typeObjectCreators['_renderElementPreview'].name !== '_supplierInvoiceDispatchRender') {
            window.supplierInvoiceGlobalOriginalRenderPreview = window.typeObjectCreators['_renderElementPreview'];
        }
    } else {
        window.supplierInvoiceGlobalOriginalRenderPreview = null;
    }
}

function _renderActualSupplierInvoicePreview(el, idx) {
    const div = document.createElement('div');
    div.className = 'element';
    div.setAttribute('data-index', idx);
    div.style.left = (el.x || 0) * 3 + 'px';
    div.style.top = (el.y || 0) * 3 + 'px';
    div.style.width = (el.width || 50) * 3 + 'px';
    div.style.height = (el.height || 10) * 3 + 'px';
    div.style.position = 'absolute';
    div.style.boxSizing = 'border-box';
    div.style.cursor = 'move';
    div.style.overflow = 'hidden';
    div.style.padding = '1px';
    const currentScale = typeof scale !== 'undefined' ? scale : 1.0;
    if (el.type === 'SupplierInvoice_ItemsTable' || el.type === 'SupplierInvoice_TotalsTable') {
        div.style.border = `1px solid ${el.showBorders ? (el.borderColor || '#333') : 'transparent'}`;
        div.style.background = 'rgba(240, 240, 240, 0.7)';
        div.style.display = 'block';
        const table = document.createElement('table');
        table.style.width = '100%';
        table.style.height = '100%';
        table.style.borderCollapse = 'collapse';
        const baseDataFontSize = el.type === 'SupplierInvoice_TotalsTable' ? (el.fontSize || 9) : (el.dataFontSize || 8);
        table.style.fontSize = (baseDataFontSize * currentScale * 0.7) + 'px';
        table.style.fontFamily = el.dataFontFamily || el.fontFamily || 'Helvetica';
        const thead = document.createElement('thead');
        const headerTr = document.createElement('tr');
        headerTr.style.fontFamily = el.headerFontFamily || el.fontFamily || 'Helvetica';
        headerTr.style.fontSize = ((el.headerFontSize || 9) * currentScale * 0.7) + 'px';
        const hColor = hexToRgb(el.headerFontColor || el.textColor || '#000000');
        headerTr.style.color = `rgb(${hColor.r}, ${hColor.g}, ${hColor.b})`;
        const hBgColor = hexToRgb(el.headerFillColor || '#E0E0E0');
        if (el.headerFill !== false) {
            headerTr.style.backgroundColor = `rgb(${hBgColor.r}, ${hBgColor.g}, ${hBgColor.b})`;
        }
        const hFStyle = el.headerFontStyle || el.fontStyle || '';
        headerTr.style.fontWeight = hFStyle.includes('B') ? 'bold' : 'normal';
        headerTr.style.fontStyle = hFStyle.includes('I') ? 'italic' : 'normal';
        headerTr.style.textDecoration = hFStyle.includes('U') ? 'underline' : 'none';
        let headers = [];
        if (el.type === 'SupplierInvoice_ItemsTable') {
            headers = [el.labelDesc || "Desc", el.labelQty || "Qty", el.labelPrice || "Price"];
            if (el.showVATColumn) headers.push(el.labelVAT || "VAT");
            headers.push(el.labelLineTotal || "Total");
        } else {
            headers = [el.labelSubtotal || "Subtotal", el.labelVatTotal || "VAT Total", el.labelGrandTotal || "Grand Total"];
        }
        headers.forEach(text => {
            const th = document.createElement('th');
            th.textContent = text;
            if (el.showBorders) th.style.border = `1px solid ${el.borderColor || '#ccc'}`;
            th.style.padding = '1px 2px';
            th.style.textAlign = 'center';
            headerTr.appendChild(th);
        });
        thead.appendChild(headerTr);
        table.appendChild(thead);
        const tbody = document.createElement('tbody');
        let sampleDataRows = [];
        if (el.type === 'SupplierInvoice_ItemsTable') {
            sampleDataRows.push(["Sample Item 1", "1.00", "100.00", el.showVATColumn ? "15.00" : undefined, "115.00"].filter(c => c !== undefined));
        } else {
            sampleDataRows.push([el.labelSubtotal || "Subtotal:", "100.00"]);
            if (el.labelVatTotal || typeof el.labelVatTotal === 'string') sampleDataRows.push([el.labelVatTotal, "15.00"]);
            sampleDataRows.push([el.labelGrandTotal || "Total Due:", "115.00"]);
        }
        sampleDataRows.forEach(rowData => {
            const tr = document.createElement('tr');
            const dColor = hexToRgb(el.dataFontColor || el.textColor || '#333333');
            tr.style.color = `rgb(${dColor.r}, ${dColor.g}, ${dColor.b})`;
            const dFStyle = el.dataFontStyle || el.fontStyle || '';
            tr.style.fontWeight = dFStyle.includes('B') ? 'bold' : 'normal';
            tr.style.fontStyle = dFStyle.includes('I') ? 'italic' : 'normal';
            tr.style.textDecoration = dFStyle.includes('U') ? 'underline' : 'none';
            const fill1 = hexToRgb(el.dataFillColor || '#FFFFFF');
            const fill2 = hexToRgb(el.dataFillColor2 || '#F7F7F7');
            let rowCountForStripe = tbody.children.length;
            if (el.dataFill === 'stripe') {
                const bgColor = (rowCountForStripe % 2 === 0) ? fill1 : fill2;
                tr.style.backgroundColor = `rgb(${bgColor.r}, ${bgColor.g}, ${bgColor.b})`;
            } else if (el.dataFill === 'solid') {
                tr.style.backgroundColor = `rgb(${fill1.r}, ${fill1.g}, ${fill1.b})`;
            }
            rowData.forEach((cellData, cellIdx) => {
                const td = document.createElement('td');
                td.textContent = cellData;
                if (el.showBorders) td.style.border = `1px solid ${el.borderColor || '#ccc'}`;
                td.style.padding = '1px 2px';
                if ((el.type === 'SupplierInvoice_ItemsTable' && cellIdx > 0) || (el.type === 'SupplierInvoice_TotalsTable' && cellIdx === 1)) {
                    td.style.textAlign = 'right';
                } else {
                    td.style.textAlign = 'left';
                }
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        });
        table.appendChild(tbody);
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
        div.style.alignItems = (el.type === 'SupplierInvoice_SupplierInfo' || el.type === 'SupplierInvoice_Note') ? 'flex-start' : 'center';
        div.style.justifyContent = (el.align === 'C' ? 'center' : (el.align === 'R' ? 'flex-end' : 'flex-start'));
        div.style.padding = '1px 2px';
        div.style.whiteSpace = (el.type === 'SupplierInvoice_SupplierInfo' || el.type === 'SupplierInvoice_Note') ? 'pre-wrap' : 'nowrap';
        div.textContent = el.value || `[${el.type.replace('SupplierInvoice_','')}]`;
        div.style.fontFamily = el.fontFamily || 'Helvetica';
        div.style.fontSize = ((el.fontSize || 10) * currentScale) + 'px';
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

window.typeObjectCreators['_renderElementPreview'] = function _supplierInvoiceDispatchRender(el, idx) {
    if (typeof loadedType !== 'undefined' && loadedType === 'supplier_invoice' &&
        window.supplierInvoiceObjectTypes && window.supplierInvoiceObjectTypes.includes(el.type)) {
        return _renderActualSupplierInvoicePreview(el, idx);
    }
    if (typeof window.supplierInvoiceGlobalOriginalRenderPreview === 'function') {
        return window.supplierInvoiceGlobalOriginalRenderPreview(el, idx);
    }
    const fallbackDiv = document.createElement('div');
    return fallbackDiv;
};

window.typeFunctions['supplier_invoice'].updateProperty = function(el, propId, newValue) {
    if (!window.supplierInvoiceObjectTypes.includes(el.type)) return;
    const propKey = propId.replace(/^si-[a-z]+-/, '');

    const updateStyle = (styleKey, char, isChecked) => {
        el[styleKey] = el[styleKey] || '';
        if (isChecked) {
            if (!el[styleKey].includes(char)) el[styleKey] += char;
        } else {
            el[styleKey] = el[styleKey].replace(new RegExp(char, 'g'), '');
        }
    };

    const propMap = {
        'x': (v) => el.x = parseFloat(v) || 0,
        'y': (v) => el.y = parseFloat(v) || 0,
        'width': (v) => el.width = parseFloat(v) || 50,
        'height': (v) => el.height = parseFloat(v) || 7,
        'fontFamily': (v) => el.fontFamily = v,
        'fontSize': (v) => el.fontSize = parseFloat(v) || 10,
        'fontStyle': (v) => el.fontStyle = v,
        'textColor': (v) => el.textColor = v,
        'align': (v) => el.align = v,
        'fill': (v) => el.fill = (v === 'on'),
        'fillColor': (v) => el.fillColor = v,
        'borderL': (v) => el.borderL = (v === 'on'),
        'borderT': (v) => el.borderT = (v === 'on'),
        'borderR': (v) => el.borderR = (v === 'on'),
        'borderB': (v) => el.borderB = (v === 'on'),
        'drawColor': (v) => el.drawColor = v,
        'lineWidth': (v) => el.lineWidth = parseFloat(v) || 0.2,
        'bind': (v) => el.bind = v,
        'headerFontFamily': (v) => el.headerFontFamily = v,
        'headerFontSize': (v) => el.headerFontSize = parseFloat(v) || 10,
        'headerFontStyle': (v) => el.headerFontStyle = v,
        'headerFontColor': (v) => el.headerFontColor = v,
        'headerFill': (v) => el.headerFill = (v === 'on'),
        'headerFillColor': (v) => el.headerFillColor = v,
        'dataFontFamily': (v) => el.dataFontFamily = v,
        'dataFontSize': (v) => el.dataFontSize = parseFloat(v) || 9,
        'dataFontStyle': (v) => el.dataFontStyle = v,
        'dataFontColor': (v) => el.dataFontColor = v,
        'dataFill': (v) => el.dataFill = v,
        'dataFillColor': (v) => el.dataFillColor = v,
        'dataFillColor2': (v) => el.dataFillColor2 = v,
        'lineHeight': (v) => el.lineHeight = parseFloat(v) || 5,
        'showVATColumn': (v) => el.showVATColumn = (v === 'on'),
        'showBorders': (v) => el.showBorders = (v === 'on'),
        'borderColor': (v) => el.borderColor = v,
        'borderWidth': (v) => el.borderWidth = parseFloat(v) || 0.2,
        'labelDesc': (v) => el.labelDesc = v,
        'labelQty': (v) => el.labelQty = v,
        'labelPrice': (v) => el.labelPrice = v,
        'labelVAT': (v) => el.labelVAT = v,
        'labelLineTotal': (v) => el.labelLineTotal = v,
        'labelSubtotal': (v) => el.labelSubtotal = v,
        'labelVatTotal': (v) => el.labelVatTotal = v,
        'labelGrandTotal': (v) => el.labelGrandTotal = v,
        'currencySymbol': (v) => el.currencySymbol = v,
        'currencyDecimals': (v) => el.currencyDecimals = parseInt(v, 10),
        'labelInvoice': (v) => el.labelInvoice = v,
        'labelCreditNote': (v) => el.labelCreditNote = v
    };

    if (propMap[propKey]) {
        propMap[propKey](newValue);
    } else {
        console.warn(`Unhandled SupplierInvoice property update: ${propKey}`);
    }
};

window.typeFunctions['supplier_invoice'].populateProperties = function(el) {
    if (!window.supplierInvoiceObjectTypes.includes(el.type)) return;
    const getElHTML = (id) => document.getElementById(id);
    const setVal = (id, val, def) => { const i = getElHTML(id); if (i) i.value = typeof val !== 'undefined' ? val : def; };
    const setChecked = (id, val, def) => { const i = getElHTML(id); if (i) i.checked = typeof val !== 'undefined' ? !!val : !!def; };
    let prefix = 'si-' + el.type.replace('SupplierInvoice_', '').toLowerCase() + '-';

    const fontDropdowns = [];
    if (el.type === 'SupplierInvoice_ItemsTable') {
        fontDropdowns.push(document.getElementById(`${prefix}headerFontFamily`));
        fontDropdowns.push(document.getElementById(`${prefix}dataFontFamily`));
    } else {
        fontDropdowns.push(document.getElementById(`${prefix}fontFamily`));
    }
    fontDropdowns.forEach(select => {
        if (!select) return;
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

    if (el.type === 'SupplierInvoice_ItemsTable') {
        prefix = 'si-itemstable-';
        setVal(`${prefix}x`, el.x); setVal(`${prefix}y`, el.y); setVal(`${prefix}width`, el.width); setVal(`${prefix}height`, el.height);
        setChecked(`${prefix}showBorders`, el.showBorders); setVal(`${prefix}borderColor`, el.borderColor); setVal(`${prefix}borderWidth`, el.borderWidth);
        setVal(`${prefix}headerFontFamily`, el.headerFontFamily); setVal(`${prefix}headerFontSize`, el.headerFontSize); setVal(`${prefix}headerFontStyle`, el.headerFontStyle); setVal(`${prefix}headerFontColor`, el.headerFontColor);
        setChecked(`${prefix}headerFill`, el.headerFill); setVal(`${prefix}headerFillColor`, el.headerFillColor);
        setVal(`${prefix}dataFontFamily`, el.dataFontFamily); setVal(`${prefix}dataFontSize`, el.dataFontSize); setVal(`${prefix}dataFontStyle`, el.dataFontStyle); setVal(`${prefix}dataFontColor`, el.dataFontColor);
        setVal(`${prefix}dataFill`, el.dataFill); setVal(`${prefix}dataFillColor`, el.dataFillColor); setVal(`${prefix}dataFillColor2`, el.dataFillColor2);
        setVal(`${prefix}lineHeight`, el.lineHeight); setChecked(`${prefix}showVATColumn`, el.showVATColumn);
        setVal(`${prefix}labelDesc`, el.labelDesc); setVal(`${prefix}labelQty`, el.labelQty); setVal(`${prefix}labelPrice`, el.labelPrice); setVal(`${prefix}labelVAT`, el.labelVAT); setVal(`${prefix}labelLineTotal`, el.labelLineTotal);
        setVal(`${prefix}currencySymbol`, el.currencySymbol); setVal(`${prefix}currencyDecimals`, el.currencyDecimals);
    } else if (el.type === 'SupplierInvoice_TotalsTable') {
        prefix = 'si-totalstable-';
        setVal(`${prefix}x`, el.x); setVal(`${prefix}y`, el.y); setVal(`${prefix}width`, el.width); setVal(`${prefix}height`, el.height);
        setVal(`${prefix}fontFamily`, el.fontFamily); setVal(`${prefix}fontSize`, el.fontSize); setVal(`${prefix}fontStyle`, el.fontStyle); setVal(`${prefix}textColor`, el.textColor);
        setVal(`${prefix}lineHeight`, el.lineHeight); setChecked(`${prefix}showBorders`, el.showBorders); setVal(`${prefix}borderColor`, el.borderColor); setVal(`${prefix}borderWidth`, el.borderWidth);
        setVal(`${prefix}labelSubtotal`, el.labelSubtotal); setVal(`${prefix}labelVatTotal`, el.labelVatTotal); setVal(`${prefix}labelGrandTotal`, el.labelGrandTotal);
        setVal(`${prefix}currencySymbol`, el.currencySymbol); setVal(`${prefix}currencyDecimals`, el.currencyDecimals);
        setVal(`${prefix}bind`, el.bind);
    } else {
        setVal(`${prefix}x`, el.x); setVal(`${prefix}y`, el.y); setVal(`${prefix}width`, el.width); setVal(`${prefix}height`, el.height);
        setVal(`${prefix}fontFamily`, el.fontFamily); setVal(`${prefix}fontSize`, el.fontSize); setVal(`${prefix}fontStyle`, el.fontStyle);
        setVal(`${prefix}textColor`, el.textColor); setChecked(`${prefix}fill`, el.fill); setVal(`${prefix}fillColor`, el.fillColor);
        setVal(`${prefix}align`, el.align); setChecked(`${prefix}borderL`, el.borderL); setChecked(`${prefix}borderT`, el.borderT); setChecked(`${prefix}borderR`, el.borderR); setChecked(`${prefix}borderB`, el.borderB);
        setVal(`${prefix}drawColor`, el.drawColor); setVal(`${prefix}lineWidth`, el.lineWidth); setVal(`${prefix}bind`, el.bind);
        if(el.type === 'SupplierInvoice_DocType') {
            setVal(`${prefix}labelInvoice`, el.labelInvoice);
            setVal(`${prefix}labelCreditNote`, el.labelCreditNote);
        }
        if(el.type === 'SupplierInvoice_SupplierInfo' || el.type === 'SupplierInvoice_Note') {
            setVal(`${prefix}lineHeight`, el.lineHeight);
        }
    }
};

window.typeFunctions['supplier_invoice'].showTypeDialog = function(dialogObj, dialogCss) {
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
            inputEl.name = field.name;
            if (field.optionsEndpoint) {
                const url = `documents/type/supplier_invoice/dialog.php?${field.optionsEndpoint}&_=`+Date.now();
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
                    .catch(err => console.error("Error loading select options for supplier_invoice dialog:", err));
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
        fetch('documents/type/supplier_invoice/dialog.php', {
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
                    console.error('postLayoutToPdf global bridge is missing (expected from bootstrap.js).');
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

(function () {
    if (!window.EditorObject || !window.TableObject) return;
    if (!window.typeStrategies) window.typeStrategies = {};
    var TYPE_CODE = 'supplier_invoice';
    var fns = (window.typeFunctions && window.typeFunctions[TYPE_CODE]) || {};
    var renderFn = window.typeObjectCreators && window.typeObjectCreators['_renderElementPreview'];
    var types = window.supplierInvoiceObjectTypes || [];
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
