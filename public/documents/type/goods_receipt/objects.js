window.typeObjectCreators = window.typeObjectCreators || {};
window.typeFunctions = window.typeFunctions || {};
if (!window.typeFunctions['goods_receipt']) {
    window.typeFunctions['goods_receipt'] = {};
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

if (typeof window.goodsReceiptObjectTypes === 'undefined') {
    window.goodsReceiptObjectTypes = Object.freeze([
        'GoodsReceipt_SupplierCode', 'GoodsReceipt_SupplierName', 'GoodsReceipt_SupplierEmail',
        'GoodsReceipt_SupplierPhone', 'GoodsReceipt_SupplierInfo', 'GoodsReceipt_GRNumber',
        'GoodsReceipt_PONumber', 'GoodsReceipt_AttentionName',
        'GoodsReceipt_AttentionNumber', 'GoodsReceipt_Date', 'GoodsReceipt_ReceivedBy',
        'GoodsReceipt_DocType', 'GoodsReceipt_ItemsTable', 'GoodsReceipt_TotalsTable', 'GoodsReceipt_Note'
    ]);
}

if (typeof window.defaultGRTextObjectProps === 'undefined') {
    window.defaultGRTextObjectProps = (objType) => {
        const placeholderValue = objType.replace('GoodsReceipt_', '').replace(/([A-Z])/g, ' $1').trim();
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

window.goodsReceiptObjectTypes.forEach(objType => {
    if (typeof window.typeObjectCreators[objType] === 'undefined') {
        window.typeObjectCreators[objType] = function(nextId) {
            let newEl;
            if (objType === 'GoodsReceipt_ItemsTable') {
                newEl = {
                    id: nextId, type: objType, x: 10, y: 90, width: 190, height: 120,
                    headerFontFamily: 'Helvetica', headerFontSize: 10, headerFontStyle: 'B', headerFontColor: '#FFFFFF', headerFill: true, headerFillColor: '#4F81BD',
                    dataFontFamily: 'Helvetica', dataFontSize: 9, dataFontStyle: '', dataFontColor: '#000000',
                    dataFill: 'stripe', dataFillColor: '#FFFFFF', dataFillColor2: '#DCE6F1',
                    lineHeight: 7, showBorders: true, borderColor: '#DDDDDD', borderWidth: 0.2,
                    labelDesc: "Description", labelQty: "Qty", labelReceived: "Received", labelPrice: "Unit Price", labelLineTotal: "Total",
                    currencySymbol: "R", currencyDecimals: 2,
                    bind: 'none'
                };
            } else if (objType === 'GoodsReceipt_TotalsTable') {
                newEl = {
                    id: nextId, type: objType, x: 130, y: 215, width: 70, height: 14,
                    fontFamily: 'Helvetica', fontSize: 10, fontStyle: '', textColor: '#000000',
                    lineHeight: 7, showBorders: true, borderColor: '#DDDDDD', borderWidth: 0.2,
                    labelTotal: "Total",
                    currencySymbol: "R", currencyDecimals: 2,
                    bind: 'footer'
                };
            } else if (objType === 'GoodsReceipt_DocType') {
                newEl = { ...window.defaultGRTextObjectProps(objType), id: nextId };
                newEl.fontStyle = 'B'; newEl.fontSize = 14; newEl.value = "GOODS RECEIPT";
                newEl.labelGoodsReceipt = "GOODS RECEIPT";
            } else if (objType === 'GoodsReceipt_SupplierInfo' || objType === 'GoodsReceipt_Note') {
                 newEl = { ...window.defaultGRTextObjectProps(objType), id: nextId };
                newEl.value = objType === 'GoodsReceipt_SupplierInfo' ? "Supplier Address\nAnd Details" : "Notes...";
                newEl.width = 80; newEl.height = 20; newEl.lineHeight = 5;
            } else {
                newEl = { ...window.defaultGRTextObjectProps(objType), id: nextId };
            }
            return newEl;
        }
    }
});

if (typeof window.goodsReceiptGlobalOriginalRenderPreview === 'undefined') {
    if (window.typeObjectCreators && typeof window.typeObjectCreators['_renderElementPreview'] === 'function') {
        if (window.typeObjectCreators['_renderElementPreview'].name !== '_goodsReceiptDispatchRender') {
            window.goodsReceiptGlobalOriginalRenderPreview = window.typeObjectCreators['_renderElementPreview'];
        }
    } else {
        window.goodsReceiptGlobalOriginalRenderPreview = null;
    }
}

function _renderActualGoodsReceiptPreview(el, idx) {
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
    if (el.type === 'GoodsReceipt_ItemsTable' || el.type === 'GoodsReceipt_TotalsTable') {
        div.style.border = `1px solid ${el.showBorders ? (el.borderColor || '#333') : 'transparent'}`;
        div.style.background = 'rgba(240, 240, 240, 0.7)';
        div.style.display = 'block';
        const table = document.createElement('table');
        table.style.width = '100%';
        table.style.height = '100%';
        table.style.borderCollapse = 'collapse';
        const baseDataFontSize = el.type === 'GoodsReceipt_TotalsTable' ? (el.fontSize || 9) : (el.dataFontSize || 8);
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
        if (el.type === 'GoodsReceipt_ItemsTable') {
            headers = [el.labelDesc || "Desc", el.labelQty || "Qty", el.labelReceived || "Received", el.labelPrice || "Price", el.labelLineTotal || "Total"];
        } else {
            headers = [el.labelTotal || "Total"];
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
        if (el.type === 'GoodsReceipt_ItemsTable') {
            sampleDataRows.push(["Sample Item 1", "1.00", "1.00", "100.00", "100.00"]);
        } else {
            sampleDataRows.push([el.labelTotal || "Total:", "R100.00"]);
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
                if ((el.type === 'GoodsReceipt_ItemsTable' && cellIdx > 0) || (el.type === 'GoodsReceipt_TotalsTable' && cellIdx === 1)) {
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
        div.style.alignItems = (el.type === 'GoodsReceipt_SupplierInfo' || el.type === 'GoodsReceipt_Note') ? 'flex-start' : 'center';
        div.style.justifyContent = (el.align === 'C' ? 'center' : (el.align === 'R' ? 'flex-end' : 'flex-start'));
        div.style.padding = '1px 2px';
        div.style.whiteSpace = (el.type === 'GoodsReceipt_SupplierInfo' || el.type === 'GoodsReceipt_Note') ? 'pre-wrap' : 'nowrap';
        div.textContent = el.value || `[${el.type.replace('GoodsReceipt_','')}]`;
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

window.typeObjectCreators['_renderElementPreview'] = function _goodsReceiptDispatchRender(el, idx) {
    if (typeof loadedType !== 'undefined' && loadedType === 'goods_receipt' &&
        window.goodsReceiptObjectTypes && window.goodsReceiptObjectTypes.includes(el.type)) {
        return _renderActualGoodsReceiptPreview(el, idx);
    }
    if (typeof window.goodsReceiptGlobalOriginalRenderPreview === 'function') {
        return window.goodsReceiptGlobalOriginalRenderPreview(el, idx);
    }
    const fallbackDiv = document.createElement('div');
    return fallbackDiv;
};

window.typeFunctions['goods_receipt'].updateProperty = function(el, propId, newValue) {
    if (!window.goodsReceiptObjectTypes.includes(el.type)) return;
    const propKey = propId.replace('gr-' + el.type.replace('GoodsReceipt_','').toLowerCase() + '-', '');

    if (['x', 'y', 'width', 'height', 'fontSize', 'lineWidth', 'lineHeight',
         'headerFontSize', 'dataFontSize', 'borderWidth', 'currencyDecimals'].includes(propKey)) {
        el[propKey] = parseFloat(newValue) || 0;
    } else if (['fill', 'borderL', 'borderT', 'borderR', 'borderB',
                'headerFill', 'showBorders'].includes(propKey)) {
        el[propKey] = (newValue === 'on');
    } else {
        el[propKey] = newValue;
    }
};

window.typeFunctions['goods_receipt'].populateProperties = function(el) {
    if (!window.goodsReceiptObjectTypes.includes(el.type)) return;
    const getElHTML = (id) => document.getElementById(id);
    const setVal = (id, val, def) => { const i = getElHTML(id); if (i) i.value = typeof val !== 'undefined' ? val : def; };
    const setChecked = (id, val, def) => { const i = getElHTML(id); if (i) i.checked = typeof val !== 'undefined' ? !!val : !!def; };
    let prefix = 'gr-' + el.type.replace('GoodsReceipt_', '').toLowerCase() + '-';

    const fontDropdowns = [];
    if (el.type === 'GoodsReceipt_ItemsTable') {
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

    if (el.type === 'GoodsReceipt_ItemsTable') {
        prefix = 'gr-itemstable-';
        setVal(`${prefix}x`, el.x); setVal(`${prefix}y`, el.y); setVal(`${prefix}width`, el.width); setVal(`${prefix}height`, el.height);
        setChecked(`${prefix}showBorders`, el.showBorders); setVal(`${prefix}borderColor`, el.borderColor); setVal(`${prefix}borderWidth`, el.borderWidth);
        setVal(`${prefix}headerFontFamily`, el.headerFontFamily); setVal(`${prefix}headerFontSize`, el.headerFontSize); setVal(`${prefix}headerFontStyle`, el.headerFontStyle); setVal(`${prefix}headerFontColor`, el.headerFontColor);
        setChecked(`${prefix}headerFill`, el.headerFill); setVal(`${prefix}headerFillColor`, el.headerFillColor);
        setVal(`${prefix}dataFontFamily`, el.dataFontFamily); setVal(`${prefix}dataFontSize`, el.dataFontSize); setVal(`${prefix}dataFontStyle`, el.dataFontStyle); setVal(`${prefix}dataFontColor`, el.dataFontColor);
        setVal(`${prefix}dataFill`, el.dataFill); setVal(`${prefix}dataFillColor`, el.dataFillColor); setVal(`${prefix}dataFillColor2`, el.dataFillColor2);
        setVal(`${prefix}lineHeight`, el.lineHeight);
        setVal(`${prefix}labelDesc`, el.labelDesc); setVal(`${prefix}labelQty`, el.labelQty); setVal(`${prefix}labelReceived`, el.labelReceived); setVal(`${prefix}labelPrice`, el.labelPrice); setVal(`${prefix}labelLineTotal`, el.labelLineTotal);
        setVal(`${prefix}currencySymbol`, el.currencySymbol); setVal(`${prefix}currencyDecimals`, el.currencyDecimals);
    } else if (el.type === 'GoodsReceipt_TotalsTable') {
        prefix = 'gr-totalstable-';
        setVal(`${prefix}x`, el.x); setVal(`${prefix}y`, el.y); setVal(`${prefix}width`, el.width); setVal(`${prefix}height`, el.height);
        setVal(`${prefix}fontFamily`, el.fontFamily); setVal(`${prefix}fontSize`, el.fontSize); setVal(`${prefix}fontStyle`, el.fontStyle); setVal(`${prefix}textColor`, el.textColor);
        setVal(`${prefix}lineHeight`, el.lineHeight); setChecked(`${prefix}showBorders`, el.showBorders); setVal(`${prefix}borderColor`, el.borderColor); setVal(`${prefix}borderWidth`, el.borderWidth);
        setVal(`${prefix}labelTotal`, el.labelTotal);
        setVal(`${prefix}currencySymbol`, el.currencySymbol); setVal(`${prefix}currencyDecimals`, el.currencyDecimals);
        setVal(`${prefix}bind`, el.bind);
    } else {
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

        if (el.type === 'GoodsReceipt_SupplierInfo' || el.type === 'GoodsReceipt_Note') {
            setVal(`${prefix}lineHeight`, el.lineHeight, 5);
        }
        if (el.type === 'GoodsReceipt_DocType') {
            setVal(`${prefix}labelGoodsReceipt`, el.labelGoodsReceipt, "GOODS RECEIPT");
        }
    }
};

window.typeFunctions['goods_receipt'].showTypeDialog = function(dialogObj, dialogCss) {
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
                const url = `documents/type/goods_receipt/dialog.php?${field.optionsEndpoint}&_=`+Date.now();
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
                    .catch(err => console.error("Error loading select options for goods_receipt dialog:", err));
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
        fetch('documents/type/goods_receipt/dialog.php', {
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
    var TYPE_CODE = 'goods_receipt';
    var fns = (window.typeFunctions && window.typeFunctions[TYPE_CODE]) || {};
    var renderFn = window.typeObjectCreators && window.typeObjectCreators['_renderElementPreview'];
    var types = window.goodsReceiptObjectTypes || [];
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