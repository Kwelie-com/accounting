window.typeObjectCreators = window.typeObjectCreators || {};
window.typeFunctions = window.typeFunctions || {};
if (!window.typeFunctions['client_request']) {
    window.typeFunctions['client_request'] = {};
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

if (typeof window.clientRequestObjectTypes === 'undefined') {
    window.clientRequestObjectTypes = Object.freeze([
        'ClientRequest_ClientCode', 'ClientRequest_ClientName', 'ClientRequest_ClientEmail',
        'ClientRequest_ClientPhone', 'ClientRequest_ClientInfo', 'ClientRequest_RequestNumber',
        'ClientRequest_AttentionName', 'ClientRequest_AttentionNumber', 'ClientRequest_Date', 'ClientRequest_Note',
        'ClientRequest_DocType', 'ClientRequest_ItemsTable', 'ClientRequest_TotalsTable'
    ]);
}

if (typeof window.defaultCRTextObjectProps === 'undefined') {
    window.defaultCRTextObjectProps = (objType) => {
        const placeholderValue = objType.replace('ClientRequest_', '').replace(/([A-Z])/g, ' $1').trim();
        const props = {
            type: objType, id: 0,
            x: 10, y: 10, width: 50, height: 7,
            value: placeholderValue,
            fontFamily: 'Helvetica', fontSize: 10, fontStyle: '',
            textColor: '#000000', bind: 'none',
            align: 'L', fill: false, fillColor: '#FFFFFF',
            borderL: false, borderT: false, borderR: false, borderB: false,
            drawColor: '#000000', lineWidth: 0.2
        };
        return props;
    };
}

window.clientRequestObjectTypes.forEach(objType => {
    if (typeof window.typeObjectCreators[objType] === 'undefined') {
        window.typeObjectCreators[objType] = function(nextId) {
            let newEl;
            if (objType === 'ClientRequest_ItemsTable') {
                newEl = {
                    id: nextId, type: objType, x: 15, y: 75, width: 180, height: 60,
                    headerFontFamily: 'Helvetica', headerFontSize: 9, headerFontStyle: 'B', headerFontColor: '#000000', headerFill: true, headerFillColor: '#E0E0E0',
                    dataFontFamily: 'Helvetica', dataFontSize: 8, dataFontStyle: '', dataFontColor: '#333333',
                    dataFill: 'stripe', dataFillColor: '#FFFFFF', dataFillColor2: '#F7F7F7',
                    lineHeight: 5, showVATColumn: true, showBorders: true, borderColor: '#000000', borderWidth: 0.2,
                    colWidthDesc: 75, colWidthQty: 15, colWidthPrice: 25, colWidthVAT: 25, colWidthTotal: 30,
                    labelDesc: "Description", labelQty: "Qty", labelPrice: "Unit Price", labelVAT: "VAT", labelLineTotal: "Line Total",
                    currencyLocale: "en_US", currencySymbol: "$", currencyDecimals: 2, qtyForceInteger: false,
                    bind: 'none'
                };
            } else if (objType === 'ClientRequest_TotalsTable') {
                newEl = {
                    id: nextId, type: objType, x: 125, y: 180, width: 70, height: 20,
                    fontFamily: 'Helvetica', fontSize: 9, fontStyle: 'B', textColor: '#000000',
                    lineHeight: 5, showBorders: false, borderColor: '#000000', borderWidth: 0.2,
                    labelSubtotal: "Subtotal:", labelVatTotal: "VAT Total:", labelGrandTotal: "GRAND TOTAL:",
                    currencyLocale: "en_US", currencySymbol: "$", currencyDecimals: 2,
                    bind: 'none'
                };
            } else if (objType === 'ClientRequest_ClientInfo' || objType === 'ClientRequest_Note') {
                newEl = { ...window.defaultCRTextObjectProps(objType), id: nextId };
                newEl.value = objType === 'ClientRequest_ClientInfo' ? "Client Address Line 1\nClient Address Line 2\nCity, Postal Code" : "Thank you for your inquiry.";
                newEl.width = 80; newEl.height = 20;
                newEl.lineHeight = 5; newEl.maxHeight = 30; newEl.fontSize = 9; newEl.align = 'L';
            } else if (objType === 'ClientRequest_DocType') {
                newEl = { ...window.defaultCRTextObjectProps(objType), id: nextId };
                newEl.fontStyle = 'B'; newEl.fontSize = 14; newEl.value = "QUOTE";
                newEl.labelQuote = "QUOTE"; newEl.labelEstimate = "ESTIMATE"; newEl.labelProForma = "PRO FORMA INVOICE";
            } else {
                newEl = { ...window.defaultCRTextObjectProps(objType), id: nextId };
                if (objType === 'ClientRequest_RequestNumber') { newEl.fontStyle = 'B'; newEl.value = "REQ-00001"; }
                else if (objType === 'ClientRequest_Date') { newEl.value = new Date().toISOString().slice(0, 10); }
            }
            return newEl;
        }
    }
});

if (typeof window.clientRequestGlobalOriginalRenderPreview === 'undefined') {
    if (window.typeObjectCreators && typeof window.typeObjectCreators['_renderElementPreview'] === 'function') {
        if (window.typeObjectCreators['_renderElementPreview'].name !== '_clientRequestDispatchRender') {
            window.clientRequestGlobalOriginalRenderPreview = window.typeObjectCreators['_renderElementPreview'];
        }
    } else {
        window.clientRequestGlobalOriginalRenderPreview = null;
    }
}

function _renderActualClientRequestPreview(el, idx) {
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
    if (el.type === 'ClientRequest_ItemsTable' || el.type === 'ClientRequest_TotalsTable') {
        div.style.border = `1px solid ${el.showBorders ? (el.borderColor || '#333') : 'transparent'}`;
        div.style.background = 'rgba(240, 240, 240, 0.7)';
        div.style.display = 'block';
        const table = document.createElement('table');
        table.style.width = '100%';
        table.style.height = '100%';
        table.style.borderCollapse = 'collapse';
        const baseDataFontSize = el.type === 'ClientRequest_TotalsTable' ? (el.fontSize || 9) : (el.dataFontSize || 8);
        table.style.fontSize = (baseDataFontSize * currentScale * 0.7) + 'px';
        table.style.fontFamily = el.dataFontFamily || el.fontFamily || 'Helvetica';
        const thead = document.createElement('thead');
        const headerTr = document.createElement('tr');
        headerTr.style.fontFamily = el.headerFontFamily || el.fontFamily || 'Helvetica';
        headerTr.style.fontSize = ((el.headerFontSize || (el.type === 'ClientRequest_TotalsTable' ? 9 : 9)) * currentScale * 0.7) + 'px';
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
        if (el.type === 'ClientRequest_ItemsTable') {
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
        if (el.type === 'ClientRequest_ItemsTable') {
            sampleDataRows.push(["Sample Item 1", "1.00", "10.00", el.showVATColumn ? "1.50" : undefined, "11.50"].filter(c => c !== undefined));
        } else {
            sampleDataRows.push([el.labelSubtotal || "Subtotal:", "100.00"]);
            if (el.labelVatTotal || typeof el.labelVatTotal === 'string') sampleDataRows.push([el.labelVatTotal, "15.00"]);
            sampleDataRows.push([el.labelGrandTotal || "GRAND TOTAL:", "115.00"]);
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
                if ((el.type === 'ClientRequest_ItemsTable' && cellIdx > 0) || (el.type === 'ClientRequest_TotalsTable' && cellIdx === 1)) {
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
        div.style.alignItems = (el.type === 'ClientRequest_ClientInfo' || el.type === 'ClientRequest_Note' || (el.align && el.align.toUpperCase() === 'J')) ? 'flex-start' : 'center';
        div.style.justifyContent = (el.align === 'C' ? 'center' : (el.align === 'R' ? 'flex-end' : 'flex-start'));
        div.style.padding = '1px 2px';
        div.style.whiteSpace = (el.type === 'ClientRequest_ClientInfo' || el.type === 'ClientRequest_Note') ? 'pre-wrap' : 'nowrap';
        div.textContent = el.value || `[${el.type.replace('ClientRequest_','')}]`;
        div.style.fontFamily = el.fontFamily || 'Helvetica';
        div.style.fontSize = ((el.fontSize || 10) * currentScale) + 'px';
        const textColorHex = el.textColor || rgbToHex(el.textR || 0, el.textG || 0, el.textB || 0);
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
window.typeObjectCreators['_renderElementPreview'] = function _clientRequestDispatchRender(el, idx) {
    if (typeof loadedType !== 'undefined' && loadedType === 'client_request' &&
        window.clientRequestObjectTypes && window.clientRequestObjectTypes.includes(el.type)) {
        return _renderActualClientRequestPreview(el, idx);
    }
    if (typeof window.clientRequestGlobalOriginalRenderPreview === 'function') {
        return window.clientRequestGlobalOriginalRenderPreview(el, idx);
    }
    const fallbackDiv = document.createElement('div');
    fallbackDiv.className = 'element'; fallbackDiv.textContent = `Preview N/A (CRD Fallback) for ${el.type}`;
    fallbackDiv.style.border = '1px solid orange'; fallbackDiv.style.position = 'absolute';
    fallbackDiv.style.left = (el.x || 0) * 3 + 'px'; fallbackDiv.style.top = (el.y || 0) * 3 + 'px';
    return fallbackDiv;
};

window.typeFunctions['client_request'].updateProperty = function(el, propId, newValue) {
    if (!window.clientRequestObjectTypes.includes(el.type)) return;
    let prefixPart = el.type.replace('ClientRequest_', '').toLowerCase();
    let expectedPrefix = `cr-${prefixPart}-`;
    if (el.type === 'ClientRequest_ItemsTable') expectedPrefix = 'cr-itemstable-';
    else if (el.type === 'ClientRequest_TotalsTable') expectedPrefix = 'cr-totalstable-';
    const propKey = propId.startsWith(expectedPrefix) ? propId.substring(expectedPrefix.length) : propId;

    const updateStyle = (styleKey, char, isChecked) => {
        el[styleKey] = el[styleKey] || '';
        if (isChecked) {
            if (!el[styleKey].includes(char)) el[styleKey] += char;
        } else {
            el[styleKey] = el[styleKey].replace(new RegExp(char, 'g'), '');
        }
    };

    if (['x', 'y', 'width', 'height', 'fontSize', 'lineWidth', 'lineHeight', 'maxHeight', 'currencyDecimals', 'colWidthDesc', 'colWidthQty', 'colWidthPrice', 'colWidthVAT', 'colWidthTotal'].includes(propKey)) {
        el[propKey] = parseFloat(newValue) || 0;
    } else if (['fill', 'borderL', 'borderT', 'borderR', 'borderB', 'showVATColumn', 'showBorders', 'qtyForceInteger'].includes(propKey)) {
        el[propKey] = (newValue === 'on');
    } else if (['headerBold', 'headerItalic', 'headerUnderline', 'dataBold', 'dataItalic', 'dataUnderline'].includes(propKey)) {
        let styleTarget = propKey.startsWith('header') ? 'headerFontStyle' : 'dataFontStyle';
        let char = propKey.includes('Bold') ? 'B' : (propKey.includes('Italic') ? 'I' : 'U');
        updateStyle(styleTarget, char, newValue === 'on');
    } else {
        el[propKey] = newValue;
    }
};

window.typeFunctions['client_request'].populateProperties = function(el) {
    if (!window.clientRequestObjectTypes.includes(el.type)) return;
    const getElHTML = (id) => document.getElementById(id);
    const setVal = (id, val, def) => { const i = getElHTML(id); if (i) i.value = typeof val !== 'undefined' ? val : def; };
    const setChecked = (id, val, def) => { const i = getElHTML(id); if (i) i.checked = typeof val !== 'undefined' ? !!val : !!def; };
    let prefix = 'cr-' + el.type.replace('ClientRequest_', '').toLowerCase() + '-';

    const populateFontDropdown = (selectId) => {
        const select = document.getElementById(selectId);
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
    };

    if (el.type === 'ClientRequest_ItemsTable') {
        prefix = 'cr-itemstable-';
        populateFontDropdown(`${prefix}headerFontFamily`);
        populateFontDropdown(`${prefix}dataFontFamily`);

        setVal(`${prefix}x`, el.x, 15); setVal(`${prefix}y`, el.y, 75);
        setVal(`${prefix}width`, el.width, 180); setVal(`${prefix}height`, el.height, 60);
        setVal(`${prefix}headerFontFamily`, el.headerFontFamily, 'Helvetica');
        setVal(`${prefix}headerFontSize`, el.headerFontSize, 9);
        setVal(`${prefix}headerFontStyle`, el.headerFontStyle, 'B');
        setVal(`${prefix}headerFontColor`, el.headerFontColor, '#000000');
        setChecked(`${prefix}headerFill`, el.headerFill, true);
        setVal(`${prefix}headerFillColor`, el.headerFillColor, '#E0E0E0');
        setVal(`${prefix}dataFontFamily`, el.dataFontFamily, 'Helvetica');
        setVal(`${prefix}dataFontSize`, el.dataFontSize, 8);
        setVal(`${prefix}dataFontStyle`, el.dataFontStyle, '');
        setVal(`${prefix}dataFontColor`, el.dataFontColor, '#333333');
        setVal(`${prefix}dataFill`, el.dataFill, 'stripe');
        setVal(`${prefix}dataFillColor`, el.dataFillColor, '#FFFFFF');
        setVal(`${prefix}dataFillColor2`, el.dataFillColor2, '#F7F7F7');
        setVal(`${prefix}lineHeight`, el.lineHeight, 5);
        setChecked(`${prefix}showVATColumn`, el.showVATColumn, true);
        setChecked(`${prefix}showBorders`, el.showBorders, true);
        setVal(`${prefix}borderColor`, el.borderColor, '#000000');
        setVal(`${prefix}borderWidth`, el.borderWidth, 0.2);
        setVal(`${prefix}labelDesc`, el.labelDesc, "Description");
        setVal(`${prefix}labelQty`, el.labelQty, "Qty");
        setVal(`${prefix}labelPrice`, el.labelPrice, "Unit Price");
        setVal(`${prefix}labelVAT`, el.labelVAT, "VAT");
        setVal(`${prefix}labelLineTotal`, el.labelLineTotal, "Line Total");
        setVal(`${prefix}colWidthDesc`, el.colWidthDesc, 75);
        setVal(`${prefix}colWidthQty`, el.colWidthQty, 15);
        setVal(`${prefix}colWidthPrice`, el.colWidthPrice, 25);
        setVal(`${prefix}colWidthVAT`, el.colWidthVAT, 25);
        setVal(`${prefix}colWidthTotal`, el.colWidthTotal, 30);
        setVal(`${prefix}currencyLocale`, el.currencyLocale, "en_US");
        setVal(`${prefix}currencySymbol`, el.currencySymbol, "$");
        setVal(`${prefix}currencyDecimals`, el.currencyDecimals, 2);
        setChecked(`${prefix}qtyForceInteger`, el.qtyForceInteger, false);
    } else if (el.type === 'ClientRequest_TotalsTable') {
        prefix = 'cr-totalstable-';
        populateFontDropdown(`${prefix}fontFamily`);

        setVal(`${prefix}x`, el.x, 125); setVal(`${prefix}y`, el.y, 180);
        setVal(`${prefix}width`, el.width, 70); setVal(`${prefix}height`, el.height, 20);
        setVal(`${prefix}fontFamily`, el.fontFamily, 'Helvetica');
        setVal(`${prefix}fontSize`, el.fontSize, 9);
        setVal(`${prefix}fontStyle`, el.fontStyle, 'B');
        setVal(`${prefix}textColor`, el.textColor, '#000000');
        setVal(`${prefix}lineHeight`, el.lineHeight, 5);
        setChecked(`${prefix}showBorders`, el.showBorders, false);
        setVal(`${prefix}borderColor`, el.borderColor, '#000000');
        setVal(`${prefix}borderWidth`, el.borderWidth, 0.2);
        setVal(`${prefix}labelSubtotal`, el.labelSubtotal, "Subtotal:");
        setVal(`${prefix}labelVatTotal`, el.labelVatTotal, "VAT Total:");
        setVal(`${prefix}labelGrandTotal`, el.labelGrandTotal, "GRAND TOTAL:");
        setVal(`${prefix}currencyLocale`, el.currencyLocale, "en_US");
        setVal(`${prefix}currencySymbol`, el.currencySymbol, "$");
        setVal(`${prefix}currencyDecimals`, el.currencyDecimals, 2);
        setVal(`${prefix}bind`, el.bind, 'none');
    } else {
        populateFontDropdown(`${prefix}fontFamily`);
        setVal(`${prefix}x`, el.x, 10);
        setVal(`${prefix}y`, el.y, 10);
        setVal(`${prefix}width`, el.width, 50);
        setVal(`${prefix}height`, el.height, 7);
        setVal(`${prefix}fontFamily`, el.fontFamily, 'Helvetica');
        setVal(`${prefix}fontSize`, el.fontSize, 10);
        setVal(`${prefix}textColor`, el.textColor, '#000000');
        setVal(`${prefix}fontStyle`, el.fontStyle, '');
        setVal(`${prefix}align`, el.align, 'L');
        setChecked(`${prefix}fill`, el.fill, false);
        setVal(`${prefix}fillColor`, el.fillColor, '#FFFFFF');
        setChecked(`${prefix}borderL`, el.borderL, false);
        setChecked(`${prefix}borderT`, el.borderT, false);
        setChecked(`${prefix}borderR`, el.borderR, false);
        setChecked(`${prefix}borderB`, el.borderB, false);
        setVal(`${prefix}drawColor`, el.drawColor, '#000000');
        setVal(`${prefix}lineWidth`, el.lineWidth, 0.2);
        setVal(`${prefix}bind`, el.bind, 'none');
        if (el.type === 'ClientRequest_ClientInfo' || el.type === 'ClientRequest_Note') {
            setVal(`${prefix}lineHeight`, el.lineHeight, 5);
        }
        if (el.type === 'ClientRequest_DocType') {
            setVal(`${prefix}labelQuote`, el.labelQuote, "QUOTE");
            setVal(`${prefix}labelEstimate`, el.labelEstimate, "ESTIMATE");
            setVal(`${prefix}labelProForma`, el.labelProForma, "PRO FORMA INVOICE");
        }
    }
};

window.typeFunctions['client_request'].showTypeDialog = function(dialogObj, dialogCss) {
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
                const url = `documents/type/client_request/dialog.php?${field.optionsEndpoint}&_=` + Date.now();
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
                    .catch(err => console.error("Error loading select options for client_request dialog:", err));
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
    btnCancel.onclick = () => {
        modal.style.display = 'none';
    };
    btnOk.onclick = () => {
        const formData = new FormData();
        dialogObj.fields.forEach(field => {
            const val = fieldElements[field.name].value;
            formData.append(field.name, val);
        });
        fetch('documents/type/client_request/dialog.php', {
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
    var TYPE_CODE = 'client_request';
    var fns = (window.typeFunctions && window.typeFunctions[TYPE_CODE]) || {};
    var renderFn = window.typeObjectCreators && window.typeObjectCreators['_renderElementPreview'];
    var types = window.clientRequestObjectTypes || [];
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
