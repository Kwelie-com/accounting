window.typeObjectCreators = window.typeObjectCreators || {};
window.typeFunctions = window.typeFunctions || {};
window.typeFunctions['vatreport'] = window.typeFunctions['vatreport'] || {};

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

if (typeof window.typeObjectCreators['VRTable'] === 'undefined') {
    window.typeObjectCreators['VRTable'] = function(nextId) {
        return {
            id: nextId, type: 'VRTable',
            x: 10, y: 10, width: 190, height: 150,
            border: { show: true, color: '#000000', width: 0.2, top: true, right: true, bottom: true, left: true },
            headerStyle: { fontFam: 'Helvetica', fontSty: 'B', fontSize: 10, fontColor: '#000000', fill: true, fillColor: '#E0E0E0' },
            dataStyle: { fontFam: 'Helvetica', fontSty: '', fontSize: 9, fontColor: '#333333', fill: 'stripe', fillColor: '#FFFFFF', fillColor2: '#F7F7F7' },
            sections: [{ fontFam: 'Helvetica', fontSty: 'B', fontSize: 14, fontColor: '#000000', fill: false, fillColor: '#FFFFFF' }],
            columns: [],
            h1FontFam: 'Helvetica', h1FontSty: 'B', h1FontSize: 14, h1FontColor: '#000000', h1Fill: false, h1FillColor: '#FFFFFF',
            borderShow: true, borderColor: '#000000', borderWidth: 0.2,
            headerFontFam: 'Helvetica', headerFontSty: 'B', headerFontSize: 10, headerFontColor: '#000000',
            headerFill: true, headerFillColor: '#E0E0E0',
            dataFontFam: 'Helvetica', dataFontSty: '', dataFontSize: 9, dataFontColor: '#333333',
            dataFill: 'stripe', dataFillColor: '#FFFFFF', dataFillColor2: '#F7F7F7',
            summaryOnly: false,
            bind: 'none'
        };
    };
}

if (typeof window.vatReportOriginalRenderPreview === 'undefined') {
    if (window.typeObjectCreators && typeof window.typeObjectCreators['_renderElementPreview'] === 'function') {
        if (window.typeObjectCreators['_renderElementPreview'].name !== '_vatReportDispatchRender') {
            window.vatReportOriginalRenderPreview = window.typeObjectCreators['_renderElementPreview'];
        }
    } else {
        window.vatReportOriginalRenderPreview = null;
    }
}

function _renderActualVRTablePreview(el, idx) {
    if (el.type !== 'VRTable') return null;
    const div = document.createElement('div');
    div.className = 'element';
    div.setAttribute('data-index', idx);
    div.style.left = (el.x || 0) * 3 + 'px';
    div.style.top = (el.y || 0) * 3 + 'px';
    div.style.width = (el.width || 190) * 3 + 'px';
    div.style.height = (el.height || 150) * 3 + 'px';
    div.style.position = 'absolute';
    div.style.boxSizing = 'border-box';
    div.style.cursor = 'move';
    div.style.overflow = 'auto';
    div.style.border = `1px solid ${el.borderShow ? (el.borderColor || '#333') : 'transparent'}`;
    div.style.background = 'rgba(240, 240, 250, 0.5)';
    const currentScale = typeof scale !== 'undefined' ? scale : 1.0;
    if (!el.summaryOnly) {
        const heading1 = document.createElement('div');
        heading1.textContent = 'Transaction Listing by VAT Rate (Preview)';
        heading1.style.fontFamily = el.h1FontFam || 'Helvetica';
        heading1.style.fontSize = ((el.h1FontSize || 14) * currentScale * 0.7) + 'px';
        const h1Style = el.h1FontSty || 'B';
        heading1.style.fontWeight = h1Style.includes('B') ? 'bold' : 'normal';
        heading1.style.fontStyle = h1Style.includes('I') ? 'italic' : 'normal';
        heading1.style.textDecoration = h1Style.includes('U') ? 'underline' : 'none';
        const h1Color = hexToRgb(el.h1FontColor || '#000000');
        heading1.style.color = `rgb(${h1Color.r}, ${h1Color.g}, ${h1Color.b})`;
        if (el.h1Fill) {
            const h1Bg = hexToRgb(el.h1FillColor || '#FFFFFF');
            heading1.style.backgroundColor = `rgb(${h1Bg.r}, ${h1Bg.g}, ${h1Bg.b})`;
        }
        heading1.style.textAlign = 'center';
        heading1.style.padding = '1px';
        div.appendChild(heading1);
        const subHeading = document.createElement('div');
        subHeading.textContent = "Sample Rate (15.00%)";
        subHeading.style.fontFamily = el.h1FontFam || 'Helvetica';
        subHeading.style.fontSize = (( (el.h1FontSize || 14) - 2) * currentScale * 0.7) + 'px';
        subHeading.style.textAlign = 'center';
        subHeading.style.padding = '1px';
        div.appendChild(subHeading);
        const table1 = document.createElement('table');
        table1.style.width = '100%';
        table1.style.borderCollapse = 'collapse';
        table1.style.marginTop = '2px';
        table1.style.fontSize = ((el.dataFontSize || 9) * currentScale * 0.7) + 'px';
        table1.style.fontFamily = el.dataFontFam || 'Helvetica';
        const thead1 = document.createElement('thead');
        const headerTr1 = document.createElement('tr');
        headerTr1.style.fontFamily = el.headerFontFam || 'Helvetica';
        headerTr1.style.fontSize = ((el.headerFontSize || 10) * currentScale * 0.7) + 'px';
        const h1ListColor = hexToRgb(el.headerFontColor || '#000000');
        headerTr1.style.color = `rgb(${h1ListColor.r}, ${h1ListColor.g}, ${h1ListColor.b})`;
        if (el.headerFill) {
            const h1ListBgColor = hexToRgb(el.headerFillColor || '#E0E0E0');
            headerTr1.style.backgroundColor = `rgb(${h1ListBgColor.r}, ${h1ListBgColor.g}, ${h1ListBgColor.b})`;
        }
        const h1ListFStyle = el.headerFontSty || 'B';
        headerTr1.style.fontWeight = h1ListFStyle.includes('B') ? 'bold' : 'normal';
        const headers1 = ['Date', 'Debit Acc', 'Credit Acc', 'Amount', 'Desc'];
        headers1.forEach(text => {
            const th = document.createElement('th');
            th.textContent = text;
            if (el.borderShow) th.style.border = `1px solid ${el.borderColor || '#ccc'}`;
            th.style.padding = '1px'; th.style.textAlign = 'center';
            headerTr1.appendChild(th);
        });
        thead1.appendChild(headerTr1);
        table1.appendChild(thead1);
        const tbody1 = document.createElement('tbody');
        const tr1_sample = document.createElement('tr');
        const dListColor = hexToRgb(el.dataFontColor || '#333333');
        tr1_sample.style.color = `rgb(${dListColor.r}, ${dListColor.g}, ${dListColor.b})`;
        ['2024-01-15', 'Expense Acc', 'Bank', '115.00', 'Purchase with VAT'].forEach((text, i) => {
            const td = document.createElement('td');
            td.textContent = text;
            if (el.borderShow) td.style.border = `1px solid ${el.borderColor || '#ccc'}`;
            td.style.padding = '1px'; td.style.textAlign = i === 3 ? 'right' : 'left';
            tr1_sample.appendChild(td);
        });
        tbody1.appendChild(tr1_sample);
        table1.appendChild(tbody1);
        div.appendChild(table1);
    }
    const heading2 = document.createElement('div');
    heading2.textContent = 'VAT Report Results (Preview)';
    heading2.style.fontFamily = el.h1FontFam || 'Helvetica';
    heading2.style.fontSize = ((el.h1FontSize || 14) * currentScale * 0.7) + 'px';
    const h2Style = el.h1FontSty || 'B';
    heading2.style.fontWeight = h2Style.includes('B') ? 'bold' : 'normal';
    heading2.style.fontStyle = h2Style.includes('I') ? 'italic' : 'normal';
    heading2.style.textDecoration = h2Style.includes('U') ? 'underline' : 'none';
    const h2Color = hexToRgb(el.h1FontColor || '#000000');
    heading2.style.color = `rgb(${h2Color.r}, ${h2Color.g}, ${h2Color.b})`;
    if (el.h1Fill) {
        const h2Bg = hexToRgb(el.h1FillColor || '#FFFFFF');
        heading2.style.backgroundColor = `rgb(${h2Bg.r}, ${h2Bg.g}, ${h2Bg.b})`;
    }
    heading2.style.textAlign = 'center';
    heading2.style.padding = '1px';
    heading2.style.marginTop = el.summaryOnly ? '0px' : '5px';
    div.appendChild(heading2);
    const table2 = document.createElement('table');
    table2.style.width = '100%';
    table2.style.borderCollapse = 'collapse';
    table2.style.marginTop = '2px';
    table2.style.fontSize = ((el.dataFontSize || 9) * currentScale * 0.7) + 'px';
    table2.style.fontFamily = el.dataFontFam || 'Helvetica';
    const thead2 = document.createElement('thead');
    const headerTr2 = document.createElement('tr');
    headerTr2.style.fontFamily = el.headerFontFam || 'Helvetica';
    headerTr2.style.fontSize = ((el.headerFontSize || 10) * currentScale * 0.7) + 'px';
    const hSumColor = hexToRgb(el.headerFontColor || '#000000');
    headerTr2.style.color = `rgb(${hSumColor.r}, ${hSumColor.g}, ${hSumColor.b})`;
    if (el.headerFill) {
        const hSumBgColor = hexToRgb(el.headerFillColor || '#E0E0E0');
        headerTr2.style.backgroundColor = `rgb(${hSumBgColor.r}, ${hSumBgColor.g}, ${hSumBgColor.b})`;
    }
    const hSumFStyle = el.headerFontSty || 'B';
    headerTr2.style.fontWeight = hSumFStyle.includes('B') ? 'bold' : 'normal';
    const _fallbackColDefs2 = [
        { id: 'accountCode',  header: 'Acc Code',     field: 'account_code' },
        { id: 'accountName',  header: 'Account Name', field: 'account_name' },
        { id: 'accountType',  header: 'Type',         field: 'account_type' },
        { id: 'totalDebit',   header: 'Debit',        field: 'total_debit' },
        { id: 'totalCredit',  header: 'Credit',       field: 'total_credit' },
        { id: 'netChange',   header: 'Net Change',   field: 'net_change' }
    ];
    const colDefs2 = (Array.isArray(el.columns) && el.columns.length > 0)
        ? el.columns.map(function (c) { return { id: c.id, header: (c.label != null ? c.label : c.header), align: c.align, field: c.field }; })
        : _fallbackColDefs2;
    colDefs2.forEach(def => {
        const th = document.createElement('th');
        th.textContent = def.header;
        if (el.borderShow) th.style.border = `1px solid ${el.borderColor || '#ccc'}`;
        th.style.padding = '1px'; th.style.textAlign = 'center';
        headerTr2.appendChild(th);
    });
    thead2.appendChild(headerTr2);
    table2.appendChild(thead2);
    const tbody2 = document.createElement('tbody');
    const sampleSummaryRows = [
        ['2121', 'VAT Payable', 'Liability', '0.00', '150.00', '(150.00)'],
        ['2122', 'VAT Receivable', 'Asset', '50.00', '0.00', '50.00']
    ];
    const dSumColor = hexToRgb(el.dataFontColor || '#333333');
    const _vrFieldIndex = { account_code:0, account_name:1, account_type:2, total_debit:3, total_credit:4, net_change:5 };
    const _vrIdToField  = { accountCode:'account_code', accountName:'account_name', accountType:'account_type', totalDebit:'total_debit', totalCredit:'total_credit', netChange:'net_change' };
    const _vrNumeric    = { total_debit:true, total_credit:true, net_change:true };
    sampleSummaryRows.forEach(rowData => {
        const tr = document.createElement('tr');
        tr.style.color = `rgb(${dSumColor.r}, ${dSumColor.g}, ${dSumColor.b})`;
        colDefs2.forEach(def => {
            const fld = def.field || _vrIdToField[def.id] || 'account_code';
            const idx = (_vrFieldIndex[fld] != null) ? _vrFieldIndex[fld] : 0;
            const cellData = (rowData[idx] != null) ? rowData[idx] : '';
            const td = document.createElement('td');
            td.textContent = cellData;
            if (el.borderShow) td.style.border = `1px solid ${el.borderColor || '#ccc'}`;
            td.style.padding = '1px';
            let tdAlign = _vrNumeric[fld] ? 'right' : 'left';
            if (def.align === 'L') tdAlign = 'left';
            else if (def.align === 'R') tdAlign = 'right';
            else if (def.align === 'C') tdAlign = 'center';
            td.style.textAlign = tdAlign;
            tr.appendChild(td);
        });
        tbody2.appendChild(tr);
    });
    const totalTr = document.createElement('tr');
    totalTr.style.fontWeight = 'bold';
    const totalLabelTd = document.createElement('td');
    totalLabelTd.colSpan = colDefs2.length - 1;
    totalLabelTd.textContent = "Total Net Change (Payable)/Receivable:";
    totalLabelTd.style.textAlign = 'right';
    if (el.borderShow) totalLabelTd.style.border = `1px solid ${el.borderColor || '#ccc'}`;
    totalLabelTd.style.padding = '1px';
    totalTr.appendChild(totalLabelTd);
    const totalValueTd = document.createElement('td');
    totalValueTd.textContent = "(100.00)";
    totalValueTd.style.textAlign = 'right';
    if (el.borderShow) totalValueTd.style.border = `1px solid ${el.borderColor || '#ccc'}`;
    totalValueTd.style.padding = '1px';
    totalTr.appendChild(totalValueTd);
    tbody2.appendChild(totalTr);
    table2.appendChild(tbody2);
    div.appendChild(table2);
    const resizeHandle = document.createElement('div');
    resizeHandle.className = 'resize-br-handle';
    div.appendChild(resizeHandle);
    resizeHandle.addEventListener('mousedown', e => { e.stopPropagation(); e.preventDefault(); activeElementIndex = idx; resizingElementIndex = idx; resizingCorner = 'BR'; });
    div.addEventListener('mousedown', e => { activeElementDiv = div; isDragging = true; offsetX = e.offsetX; offsetY = e.offsetY; activeElementIndex = idx; loadProperties(idx); e.preventDefault(); if (el.id) objectListSel.value = el.id.toString(); else objectListSel.value = ''; });
    return div;
}

window.typeObjectCreators['_renderElementPreview'] = function _vatReportDispatchRender(el, idx) {
    if (typeof loadedType !== 'undefined' && loadedType === 'vatreport' && el.type === 'VRTable') {
        return _renderActualVRTablePreview(el, idx);
    }
    if (typeof window.vatReportOriginalRenderPreview === 'function') {
        return window.vatReportOriginalRenderPreview(el, idx);
    }
    const fallbackDiv = document.createElement('div');
    return fallbackDiv;
};

window.typeFunctions['vatreport'].updateProperty = function(el, propId, newValue) {
    if (!el || el.type !== 'VRTable') return;
    const propKey = propId.replace('vrtable-', '');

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
        case 'width': el.width = parseFloat(newValue) || 190; break;
        case 'height': el.height = parseFloat(newValue) || 150; break;
        case 'h1fontfam': el.h1FontFam = newValue; break;
        case 'h1fontsize': el.h1FontSize = parseFloat(newValue) || 14; break;
        case 'h1fontcolor': el.h1FontColor = newValue; break;
        case 'h1fill': el.h1Fill = (newValue === 'on'); break;
        case 'h1fillcolor': el.h1FillColor = newValue; break;
        case 'h1Bold': updateStyle('h1FontSty', 'B', newValue === 'on'); break;
        case 'h1Italic': updateStyle('h1FontSty', 'I', newValue === 'on'); break;
        case 'h1Underline': updateStyle('h1FontSty', 'U', newValue === 'on'); break;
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
        case 'summaryonly': el.summaryOnly = (newValue === 'on'); break;
        default:
            console.warn("Unhandled VRTable property in update:", propKey);
            break;
    }
};

window.typeFunctions['vatreport'].populateProperties = function(el) {
    if (!el || el.type !== 'VRTable') return;
    const getElHTML = (id) => document.getElementById(id);
    const setVal = (id, val, def) => { const i = getElHTML(id); if (i) i.value = typeof val !== 'undefined' ? val : def; };
    const setChecked = (id, val, def) => { const i = getElHTML(id); if (i) i.checked = typeof val !== 'undefined' ? !!val : !!def; };
    const prefix = 'vrtable-';

    setVal(`${prefix}h1fontsize`, el.h1FontSize, 14);
    setVal(`${prefix}h1fontcolor`, el.h1FontColor, '#000000');
    setChecked(`${prefix}h1fill`, el.h1Fill, false);
    setVal(`${prefix}h1fillcolor`, el.h1FillColor, '#FFFFFF');
    setChecked(`${prefix}h1Bold`, (el.h1FontSty || '').includes('B'));
    setChecked(`${prefix}h1Italic`, (el.h1FontSty || '').includes('I'));
    setChecked(`${prefix}h1Underline`, (el.h1FontSty || '').includes('U'));

    setChecked(`${prefix}bordershow`, el.borderShow, true);
    setVal(`${prefix}bordercolor`, el.borderColor, '#000000');
    setVal(`${prefix}borderwidth`, el.borderWidth, 0.2);

    setVal(`${prefix}headerfontsize`, el.headerFontSize, 10);
    setVal(`${prefix}headerfontcolor`, el.headerFontColor, '#000000');
    setChecked(`${prefix}headerfill`, el.headerFill, true);
    setVal(`${prefix}headerfillcolor`, el.headerFillColor, '#E0E0E0');
    setChecked(`${prefix}headerBold`, (el.headerFontSty || '').includes('B'));
    setChecked(`${prefix}headerItalic`, (el.headerFontSty || '').includes('I'));
    setChecked(`${prefix}headerUnderline`, (el.headerFontSty || '').includes('U'));

    setVal(`${prefix}datafontsize`, el.dataFontSize, 9);
    setVal(`${prefix}datafontcolor`, el.dataFontColor, '#333333');
    setVal(`${prefix}datafill`, el.dataFill, 'stripe');
    setVal(`${prefix}datafillcolor`, el.dataFillColor, '#FFFFFF');
    setVal(`${prefix}datafillcolor2`, el.dataFillColor2, '#F7F7F7');
    setChecked(`${prefix}dataBold`, (el.dataFontSty || '').includes('B'));
    setChecked(`${prefix}dataItalic`, (el.dataFontSty || '').includes('I'));
    setChecked(`${prefix}dataUnderline`, (el.dataFontSty || '').includes('U'));

    setChecked(`${prefix}summaryonly`, el.summaryOnly, false);

    const fontDropdowns = [
        document.getElementById('vrtable-h1fontfam'),
        document.getElementById('vrtable-headerfontfam'),
        document.getElementById('vrtable-datafontfam')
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

    setVal(`${prefix}h1fontfam`, el.h1FontFam, 'Helvetica');
    setVal(`${prefix}headerfontfam`, el.headerFontFam, 'Helvetica');
    setVal(`${prefix}datafontfam`, el.dataFontFam, 'Helvetica');
    var _colsContainer = document.getElementById('vrtable-columns-editor');
    if (_colsContainer && window.renderColumnsEditor) {
        window.renderColumnsEditor(el, _colsContainer, {
            columnIds: ['accountCode', 'accountName', 'accountType', 'totalDebit', 'totalCredit', 'netChange'],
            defaultLabels: { accountCode: 'Account Code', accountName: 'Account Name', accountType: 'Account Type', totalDebit: 'Total Debit', totalCredit: 'Total Credit', netChange: 'Net Change' },
            fieldMap: { accountCode: 'account_code', accountName: 'account_name', accountType: 'account_type', totalDebit: 'total_debit', totalCredit: 'total_credit', netChange: 'net_change' },
            getFallback: function (e) { return window.typeFunctions['vatreport'].getColumnsFallback(e); },
            onChange: function () { if (window.__editor) window.__editor.render(); }
        });
    }
};
window.typeFunctions['vatreport'].getColumnsFallback = function (el) {
    return [
        { id: 'accountCode', label: 'Account Code', width: 25, field: 'account_code' },
        { id: 'accountName', label: 'Account Name', width: 45, field: 'account_name' },
        { id: 'accountType', label: 'Account Type', width: 30, field: 'account_type' },
        { id: 'totalDebit', label: 'Total Debit', width: 25, field: 'total_debit' },
        { id: 'totalCredit', label: 'Total Credit', width: 25, field: 'total_credit' },
        { id: 'netChange', label: 'Net Change', width: 25, field: 'net_change' }
    ];
};

window.typeFunctions['vatreport'].showTypeDialog = function(dialogObj, dialogCss) {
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
                const url = `documents/type/vatreport/dialog.php?${field.optionsEndpoint}&_=`+Date.now();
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
                    .catch(err => console.error("Error loading select options for vatreport dialog:", err));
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
        fetch('documents/type/vatreport/dialog.php', {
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
window.typeStrategies['VRTable'] = {
    render:   _renderActualVRTablePreview,
    populate: window.typeFunctions['vatreport'].populateProperties,
    update:   window.typeFunctions['vatreport'].updateProperty,
    dialog:   window.typeFunctions['vatreport'].showTypeDialog,
    typeCode: 'vatreport'
};
