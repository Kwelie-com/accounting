window.typeObjectCreators = window.typeObjectCreators || {};
window.typeFunctions = window.typeFunctions || {};
if (!window.typeFunctions['client_process']) {
    window.typeFunctions['client_process'] = {};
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

if (typeof window.clientProcessObjectTypes === 'undefined') {
    window.clientProcessObjectTypes = Object.freeze([
        'ClientProcess_ClientCode', 'ClientProcess_ClientName', 'ClientProcess_ClientEmail',
        'ClientProcess_ClientPhone', 'ClientProcess_ClientInfo', 'ClientProcess_ProcessNumber',
        'ClientProcess_OrderNumber', 'ClientProcess_SupplierNumber', 'ClientProcess_AttentionName',
        'ClientProcess_AttentionNumber', 'ClientProcess_Date', 'ClientProcess_DocType', 'ClientProcess_Note'
    ]);
}

if (typeof window.defaultCPTextObjectProps === 'undefined') {
    window.defaultCPTextObjectProps = (objType) => {
        const placeholderValue = objType.replace('ClientProcess_', '').replace(/([A-Z])/g, ' $1').trim();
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

window.clientProcessObjectTypes.forEach(objType => {
    if (typeof window.typeObjectCreators[objType] === 'undefined') {
        window.typeObjectCreators[objType] = function(nextId) {
            let newEl;
            if (objType === 'ClientProcess_DocType') {
                newEl = { ...window.defaultCPTextObjectProps(objType), id: nextId };
                newEl.fontStyle = 'B'; newEl.fontSize = 14; newEl.value = "JOB CARD";
                newEl.labelJobCard = "JOB CARD"; newEl.labelDeliveryNote = "DELIVERY NOTE";
            } else if (objType === 'ClientProcess_ClientInfo' || objType === 'ClientProcess_Note') {
                 newEl = { ...window.defaultCPTextObjectProps(objType), id: nextId };
                newEl.value = objType === 'ClientProcess_ClientInfo' ? "Client Address\nAnd Details" : "Notes...";
                newEl.width = 80; newEl.height = 20; newEl.lineHeight = 5;
            } else {
                newEl = { ...window.defaultCPTextObjectProps(objType), id: nextId };
            }
            return newEl;
        }
    }
});

if (typeof window.clientProcessGlobalOriginalRenderPreview === 'undefined') {
    if (window.typeObjectCreators && typeof window.typeObjectCreators['_renderElementPreview'] === 'function') {
        if (window.typeObjectCreators['_renderElementPreview'].name !== '_clientProcessDispatchRender') {
            window.clientProcessGlobalOriginalRenderPreview = window.typeObjectCreators['_renderElementPreview'];
        }
    } else {
        window.clientProcessGlobalOriginalRenderPreview = null;
    }
}

function _renderActualClientProcessPreview(el, idx) {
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
    div.style.alignItems = 'center';
    div.style.justifyContent = (el.align === 'C' ? 'center' : (el.align === 'R' ? 'flex-end' : 'flex-start'));
    div.style.padding = '1px 2px';
    div.style.whiteSpace = (el.type === 'ClientProcess_ClientInfo' || el.type === 'ClientProcess_Note') ? 'pre-wrap' : 'nowrap';
    div.textContent = el.value || `[${el.type.replace('ClientProcess_','')}]`;
    div.style.fontFamily = el.fontFamily || 'Helvetica';
    div.style.fontSize = ((el.fontSize || 10) * (typeof scale !== 'undefined' ? scale : 1.0)) + 'px';
    const textColorHex = el.textColor || '#000000';
    const rgbText = hexToRgb(textColorHex);
    div.style.color = `rgb(${rgbText.r},${rgbText.g},${rgbText.b})`;
    div.style.fontWeight = (el.fontStyle || '').includes('B') ? 'bold' : 'normal';
    div.style.fontStyle = (el.fontStyle || '').includes('I') ? 'italic' : 'normal';
    div.style.textDecoration = (el.fontStyle || '').includes('U') ? 'underline' : 'none';

    const resizeHandle = document.createElement('div');
    resizeHandle.className = 'resize-br-handle';
    div.appendChild(resizeHandle);
    resizeHandle.addEventListener('mousedown', e => { e.stopPropagation(); e.preventDefault(); activeElementIndex = idx; resizingElementIndex = idx; resizingCorner = 'BR'; });
    div.addEventListener('mousedown', e => { activeElementDiv = div; isDragging = true; offsetX = e.offsetX; offsetY = e.offsetY; activeElementIndex = idx; loadProperties(idx); e.preventDefault(); if (el.id) objectListSel.value = el.id.toString(); else objectListSel.value = ''; });
    return div;
}

window.typeObjectCreators['_renderElementPreview'] = function _clientProcessDispatchRender(el, idx) {
    if (typeof loadedType !== 'undefined' && loadedType === 'client_process' &&
        window.clientProcessObjectTypes && window.clientProcessObjectTypes.includes(el.type)) {
        return _renderActualClientProcessPreview(el, idx);
    }
    if (typeof window.clientProcessGlobalOriginalRenderPreview === 'function') {
        return window.clientProcessGlobalOriginalRenderPreview(el, idx);
    }
    const fallbackDiv = document.createElement('div');
    return fallbackDiv;
};

window.typeFunctions['client_process'].updateProperty = function(el, propId, newValue) {
    if (!window.clientProcessObjectTypes.includes(el.type)) return;
    const propKey = propId.replace('cp-' + el.type.replace('ClientProcess_','').toLowerCase() + '-', '');

    if (['x', 'y', 'width', 'height', 'fontSize', 'lineWidth', 'lineHeight'].includes(propKey)) {
        el[propKey] = parseFloat(newValue) || 0;
    } else if (['fill', 'borderL', 'borderT', 'borderR', 'borderB'].includes(propKey)) {
        el[propKey] = (newValue === 'on');
    } else {
        el[propKey] = newValue;
    }
};

window.typeFunctions['client_process'].populateProperties = function(el) {
    if (!window.clientProcessObjectTypes.includes(el.type)) return;
    const getElHTML = (id) => document.getElementById(id);
    const setVal = (id, val, def) => { const i = getElHTML(id); if (i) i.value = typeof val !== 'undefined' ? val : def; };
    const setChecked = (id, val, def) => { const i = getElHTML(id); if (i) i.checked = typeof val !== 'undefined' ? !!val : !!def; };
    const prefix = 'cp-' + el.type.replace('ClientProcess_', '').toLowerCase() + '-';

    const fontDropdown = document.getElementById(`${prefix}fontFamily`);
    if (fontDropdown) {
        fontDropdown.querySelectorAll('option.custom-font, option.separator').forEach(opt => opt.remove());
        if (window.donnotec && window.donnotec.customFonts && window.donnotec.customFonts.length > 0) {
            if (!fontDropdown.querySelector('option.separator')) {
                const separator = document.createElement('option');
                separator.disabled = true; separator.textContent = '--- Custom ---'; separator.className = 'separator';
                fontDropdown.appendChild(separator);
            }
            window.donnotec.customFonts.forEach(font => {
                const option = document.createElement('option');
                option.value = font.family; option.textContent = font.name; option.className = 'custom-font';
                fontDropdown.appendChild(option);
            });
        }
    }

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

    if (el.type === 'ClientProcess_ClientInfo' || el.type === 'ClientProcess_Note') {
        setVal(`${prefix}lineHeight`, el.lineHeight, 5);
    }
    if (el.type === 'ClientProcess_DocType') {
        setVal(`${prefix}labelJobCard`, el.labelJobCard, "JOB CARD");
        setVal(`${prefix}labelDeliveryNote`, el.labelDeliveryNote, "DELIVERY NOTE");
    }
};

window.typeFunctions['client_process'].showTypeDialog = function(dialogObj, dialogCss) {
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
                const url = `documents/type/client_process/dialog.php?${field.optionsEndpoint}&_=`+Date.now();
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
                    .catch(err => console.error("Error loading select options for client_process dialog:", err));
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
        fetch('documents/type/client_process/dialog.php', {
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
    var TYPE_CODE = 'client_process';
    var fns = (window.typeFunctions && window.typeFunctions[TYPE_CODE]) || {};
    var renderFn = window.typeObjectCreators && window.typeObjectCreators['_renderElementPreview'];
    var types = window.clientProcessObjectTypes || [];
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
