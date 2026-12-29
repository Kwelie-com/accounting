window.typeObjectCreators = window.typeObjectCreators || {};
window.typeObjectCreators['BSTable'] = function(nextId) {
return {
id: nextId,
type: 'BSTable',
x: 10,
y: 10,
width: 190,
height: 200,
border: { show: true, color: '#000000', width: 0.2, top: true, right: true, bottom: true, left: true },
headerStyle: { fontFam: 'Helvetica', fontSty: 'B', fontSize: 10, fontColor: '#000000', fill: true, fillColor: '#E0E0E0' },
dataStyle: { fontFam: 'Helvetica', fontSty: '', fontSize: 9, fontColor: '#333333', fill: 'stripe', fillColor: '#FFFFFF', fillColor2: '#F7F7F7' },
colors: { asset: '#26A269', liab: '#1A5FB4', equity: '#DC8ADD', totals: '#000000' },
columns: [],
borderShow: true,
borderColor: '#000000',
borderWidth: 0.2,
headerFontFam: 'Helvetica',
headerFontSty: 'B',
headerFontSize: 10,
headerFontColor: '#000000',
headerFill: true,
headerFillColor: '#E0E0E0',
dataFontFam: 'Helvetica',
dataFontSty: '',
dataFontSize: 9,
dataFontColor: '#333333',
dataFill: 'stripe',
dataFillColor: '#FFFFFF',
dataFillColor2: '#F7F7F7',
dataHierarchy: true,
dataMulticolor: true,
colorAsset:  '#26A269',
colorLiab:   '#1A5FB4',
colorEquity: '#DC8ADD',
colorTotals: '#000000',
hideCode: false,
hideAcctType: false,
hideNoBalance: false
};
};
window.typeObjectCreators['updateBSTablePositionSize'] = function(elementObject, div) {
const leftPx   = (elementObject.x || 0)   * 3;
const topPx    = (elementObject.y || 0)   * 3;
const widthPx  = (elementObject.width  || 60) * 3;
const heightPx = (elementObject.height || 50) * 3;
div.style.left   = leftPx + 'px';
div.style.top    = topPx  + 'px';
div.style.width  = widthPx + 'px';
div.style.height = heightPx + 'px';
};
window.typeObjectCreators['_renderElementPreview'] = function(el, idx) {
if (el.type !== 'BSTable') {
return null;
}
const div = document.createElement('div');
div.className = 'element';
div.setAttribute('data-index', idx);
div.style.border  = '1px dashed #aaa';
div.style.margin  = '0';
div.style.padding = '0';
window.typeObjectCreators['updateBSTablePositionSize'](el, div);
const table = document.createElement('table');
table.style.margin = '0';
table.style.padding = '0';
table.style.borderCollapse = 'collapse';
table.style.width  = '100%';
table.style.height = '100%';
table.style.boxSizing = 'border-box';
const pxWidth = Math.max(1, Math.round((el.borderWidth || 0.2) * 5));
const color   = el.borderColor || '#000000';
if (el.borderShow) {
table.style.border = pxWidth + 'px solid ' + color;
} else {
table.style.border = 'none';
}
div.style.display = 'flex';
div.style.flexDirection = 'column';
div.style.overflow = 'hidden';
const _fallbackColDefs = [];
if (!el.hideCode) {
_fallbackColDefs.push({ id:'code', header:'Code' });
}
if (!el.hideAcctType) {
_fallbackColDefs.push({ id:'type', header:'Type' });
}
_fallbackColDefs.push({ id:'name', header:'Name' });
_fallbackColDefs.push({ id:'balance', header:'Balance' });
const colDefs = (Array.isArray(el.columns) && el.columns.length > 0)
? el.columns.map(function (c) { return { id: c.id, header: (c.label != null ? c.label : c.header), align: c.align }; })
: _fallbackColDefs;
const thBg    = el.headerFill       ? (el.headerFillColor || '#cccccc') : 'transparent';
const thColor = el.headerFontColor  || '#000000';
const thFam   = el.headerFontFam    || 'Courier';
const thSize  = (el.headerFontSize  || 12) + 'px';
const hStyle  = el.headerFontSty || '';
const thWeight= hStyle.includes('B') ? 'bold'   : 'normal';
const thItalic= hStyle.includes('I') ? 'italic' : 'normal';
const thUline = hStyle.includes('U') ? 'underline' : 'none';
const thead = document.createElement('thead');
const thRow = document.createElement('tr');
colDefs.forEach(def => {
const th = document.createElement('th');
th.textContent = def.header;
th.style.width = (100 / colDefs.length) + '%';
if (el.borderShow) {
th.style.border = pxWidth + 'px solid ' + color;
} else {
th.style.border = 'none';
}
th.style.background     = thBg;
th.style.color          = thColor;
th.style.fontFamily     = thFam;
th.style.fontSize       = thSize;
th.style.fontWeight     = thWeight;
th.style.fontStyle      = thItalic;
th.style.textDecoration = thUline;
th.style.textAlign      = 'center';
thRow.appendChild(th);
});
thead.appendChild(thRow);
table.appendChild(thead);
const fillMode       = el.dataFill        || 'stripe';
const fillColor1     = el.dataFillColor   || '#ffffff';
const fillColor2     = el.dataFillColor2  || '#f3f3f3';
const dataFontColor  = el.dataFontColor   || '#000000';
const dataFontFam    = el.dataFontFam     || 'Courier';
const dataFontSize   = (el.dataFontSize   || 12) + 'px';
const dataStyle      = el.dataFontSty     || '';
const dfWeight       = dataStyle.includes('B') ? 'bold'   : 'normal';
const dfItalic       = dataStyle.includes('I') ? 'italic' : 'normal';
const dfUline        = dataStyle.includes('U') ? 'underline' : 'none';
const dataMulticolor = (typeof el.dataMulticolor==='undefined') ? true : el.dataMulticolor;
const dataHierarchy  = (typeof el.dataHierarchy==='undefined') ? true : el.dataHierarchy;
const colA = el.colorAsset  || '#26A269';
const colL = el.colorLiab   || '#1A5FB4';
const colE = el.colorEquity || '#DC8ADD';
const colT = el.colorTotals || '#000000';
const tbody = document.createElement('tbody');
const sampleRows = [
{ code:'1000', type:'a', level:0, name:'Assets',              balance:'0.00' },
{ code:'1100', type:'a', level:1, name:'Current Assets',      balance:'0.00' },
{ code:'1110', type:'a', level:2, name:'Inventory',           balance:'0.00' },
{ code:'1120', type:'a', level:2, name:'Accounts Receivable', balance:'0.00' },
{ code:'',     type:'t', level:0, name:'Total Assets',        balance:'0.00' },
{ code:'2000', type:'l', level:0, name:'Liabilities',         balance:'0.00' },
{ code:'2100', type:'l', level:1, name:'Current Liabilities', balance:'0.00' },
{ code:'2110', type:'l', level:2, name:'Accounts Payable',    balance:'0.00' },
{ code:'3120', type:'l', level:2, name:'VAT Control Account', balance:'0.00' },
{ code:'',     type:'t', level:0, name:'Total Liability',     balance:'0.00' },
{ code:'3000', type:'e', level:0, name:'Equity',              balance:'0.00' },
{ code:'3100', type:'e', level:1, name:'Capital Contribution',balance:'0.00' },
{ code:'3200', type:'e', level:1, name:'Retained Earnings',   balance:'0.00' },
{ code:'3250', type:'e', level:2, name:'Net Income',          balance:'0.00' },
{ code:'',     type:'t', level:0, name:'Total Equity',        balance:'0.00' }
];
let rowCount = 0;
sampleRows.forEach(r => {
rowCount++;
const tr = document.createElement('tr');
tr.setAttribute('data-type', r.type);
tr.setAttribute('data-level', r.level);
let rowBg = 'transparent';
if (fillMode === 'solid') {
rowBg = fillColor1;
} else if (fillMode === 'stripe') {
rowBg = (rowCount % 2 === 1) ? fillColor1 : fillColor2;
}
tr.style.background = rowBg;
let rowColor = dataFontColor;
if (dataMulticolor) {
if (r.type==='a') rowColor = colA;
else if (r.type==='l') rowColor = colL;
else if (r.type==='e') rowColor = colE;
else if (r.type==='t') rowColor = colT;
}
tr.style.color          = rowColor;
tr.style.fontFamily     = dataFontFam;
tr.style.fontSize       = dataFontSize;
tr.style.fontWeight     = dfWeight;
tr.style.fontStyle      = dfItalic;
tr.style.textDecoration = dfUline;
const colCount = colDefs.length;
colDefs.forEach(def => {
let cellText = '';
let tdAlign  = 'left';
if (def.id === 'code') {
cellText = r.code || '';
} else if (def.id === 'type' || def.id === 'acctType') {
if (r.type === 't') {
cellText = 'SubTotal';
} else if (r.type==='a') cellText = 'ASSET';
else if (r.type==='l') cellText = 'LIABILITY';
else if (r.type==='e') cellText = 'EQUITY';
} else if (def.id === 'name') {
let cellTxt = r.name || '';
if (dataHierarchy) {
const level = parseInt(r.level,10) || 0;
cellTxt = '\u00A0'.repeat(level*3) + cellTxt;
}
cellText = cellTxt;
} else if (def.id === 'balance') {
cellText = r.balance || '0.00';
tdAlign = 'right';
}
if (def.align === 'L') tdAlign = 'left';
else if (def.align === 'R') tdAlign = 'right';
else if (def.align === 'C') tdAlign = 'center';
const td = document.createElement('td');
if (el.borderShow) {
td.style.border = pxWidth + 'px solid ' + color;
} else {
td.style.border = 'none';
}
td.style.width = (100 / colCount) + '%';
td.style.textAlign = tdAlign;
td.style.whiteSpace = 'pre';
td.textContent = cellText;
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
e.stopPropagation();
e.preventDefault();
activeElementIndex = idx;
resizingElementIndex = idx;
resizingCorner = 'BR';
offsetX = e.offsetX;
offsetY = e.offsetY;
});
div.addEventListener('mousedown', e => {
activeElementDiv = div;
isDragging = true;
offsetX = e.offsetX;
offsetY = e.offsetY;
activeElementIndex = idx;
loadProperties(idx);
e.preventDefault();
objectListSel.value = (el.id || '') + '';
});
return div;
};
window.typeFunctions = window.typeFunctions || {};
window.typeFunctions['balancesheet'] = window.typeFunctions['balancesheet'] || {};
window.typeFunctions['balancesheet'].updateProperty = function(el, propId, newValue) {
if (!el || el.type !== 'BSTable') return;
switch (propId) {
case 'bstable-x': el.x = parseFloat(newValue) || 0; break;
case 'bstable-y': el.y = parseFloat(newValue) || 0; break;
case 'bstable-w': el.width = parseFloat(newValue)||60; break;
case 'bstable-h': el.height= parseFloat(newValue)||50; break;
case 'bstable-bordershow': el.borderShow = (newValue === 'on'); break;
case 'bstable-bordercolor': el.borderColor = newValue; break;
case 'bstable-borderwidth': el.borderWidth = parseFloat(newValue)||0.2; break;
case 'bstable-headerfontfam': el.headerFontFam = newValue; break;
case 'bstable-headerBold':
el.headerFontSty = el.headerFontSty || '';
if (newValue === 'on') { if (!el.headerFontSty.includes('B')) el.headerFontSty += 'B'; }
else { el.headerFontSty = el.headerFontSty.replace(/B/g, ''); }
break;
case 'bstable-headerItalic':
el.headerFontSty = el.headerFontSty || '';
if (newValue === 'on') { if (!el.headerFontSty.includes('I')) el.headerFontSty += 'I'; }
else { el.headerFontSty = el.headerFontSty.replace(/I/g, ''); }
break;
case 'bstable-headerUnderline':
el.headerFontSty = el.headerFontSty || '';
if (newValue === 'on') { if (!el.headerFontSty.includes('U')) el.headerFontSty += 'U'; }
else { el.headerFontSty = el.headerFontSty.replace(/U/g, ''); }
break;
case 'bstable-headerfontsize': el.headerFontSize = parseFloat(newValue)||12; break;
case 'bstable-headerfontcolor': el.headerFontColor = newValue; break;
case 'bstable-headerfill': el.headerFill = (newValue === 'on'); break;
case 'bstable-headerfillcolor': el.headerFillColor = newValue; break;
case 'bstable-datafontfam': el.dataFontFam = newValue; break;
case 'bstable-dataBold':
el.dataFontSty = el.dataFontSty || '';
if (newValue === 'on') { if (!el.dataFontSty.includes('B')) el.dataFontSty += 'B'; }
else { el.dataFontSty = el.dataFontSty.replace(/B/g, ''); }
break;
case 'bstable-dataItalic':
el.dataFontSty = el.dataFontSty || '';
if (newValue === 'on') { if (!el.dataFontSty.includes('I')) el.dataFontSty += 'I'; }
else { el.dataFontSty = el.dataFontSty.replace(/I/g, ''); }
break;
case 'bstable-dataUnderline':
el.dataFontSty = el.dataFontSty || '';
if (newValue === 'on') { if (!el.dataFontSty.includes('U')) el.dataFontSty += 'U'; }
else { el.dataFontSty = el.dataFontSty.replace(/U/g, ''); }
break;
case 'bstable-datafontsize': el.dataFontSize = parseFloat(newValue)||12; break;
case 'bstable-datafontcolor': el.dataFontColor = newValue; break;
case 'bstable-datafill': el.dataFill = newValue; break;
case 'bstable-datafillcolor': el.dataFillColor = newValue; break;
case 'bstable-datafillcolor2': el.dataFillColor2 = newValue; break;
case 'bstable-datahierarchy': el.dataHierarchy = (newValue === 'on'); break;
case 'bstable-datamulticolor': el.dataMulticolor = (newValue === 'on'); break;
case 'bstable-colorasset': el.colorAsset = newValue; break;
case 'bstable-colorliab': el.colorLiab = newValue; break;
case 'bstable-colorequity': el.colorEquity = newValue; break;
case 'bstable-colortotals': el.colorTotals = newValue; break;
case 'bstable-hidecode': el.hideCode = (newValue === 'on'); break;
case 'bstable-hideaccttype': el.hideAcctType = (newValue === 'on'); break;
case 'bstable-hidenobalance': el.hideNoBalance = (newValue === 'on'); break;
default:
console.warn("Unhandled BSTable property:", propId, "value:", newValue);
}
};
window.typeFunctions['balancesheet'].populateProperties = function(el) {
if (!el || el.type !== 'BSTable') return;
const getElHTML = (id) => document.getElementById(id);
const setVal = (id, val, def) => { const i = getElHTML(id); if (i) i.value = typeof val !== 'undefined' ? val : def; };
const setChecked = (id, val, def) => { const i = getElHTML(id); if (i) i.checked = typeof val !== 'undefined' ? !!val : !!def; };
const prefix = 'bstable-';
setVal(`${prefix}x`, el.x, 10);
setVal(`${prefix}y`, el.y, 10);
setVal(`${prefix}w`, el.width, 190);
setVal(`${prefix}h`, el.height, 200);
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
setChecked(`${prefix}datahierarchy`, el.dataHierarchy, true);
setChecked(`${prefix}datamulticolor`, el.dataMulticolor, true);
setVal(`${prefix}colorasset`, el.colorAsset, '#28a745');
setVal(`${prefix}colorliab`, el.colorLiab, '#007bff');
setVal(`${prefix}colorequity`, el.colorEquity, '#6f42c1');
setVal(`${prefix}colortotals`, el.colorTotals, '#000000');
setChecked(`${prefix}hidecode`, el.hideCode, false);
setChecked(`${prefix}hideaccttype`, el.hideAcctType, false);
setChecked(`${prefix}hidenobalance`, el.hideNoBalance, false);
const fontDropdowns = [
document.getElementById('bstable-headerfontfam'),
document.getElementById('bstable-datafontfam')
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
setVal(`${prefix}headerfontfam`, el.headerFontFam, 'Helvetica');
setVal(`${prefix}datafontfam`, el.dataFontFam, 'Helvetica');
var _colsContainer = document.getElementById('bstable-columns-editor');
if (_colsContainer && window.renderColumnsEditor) {
window.renderColumnsEditor(el, _colsContainer, {
columnIds: ['code', 'acctType', 'name', 'balance'],
defaultLabels: { code: 'Code', acctType: 'Type', name: 'Name', balance: 'Balance' },
fieldMap: null,
getFallback: function (e) { return window.typeFunctions['balancesheet'].getColumnsFallback(e); },
onChange: function () { if (window.__editor) window.__editor.render(); }
});
}
};
window.typeFunctions['balancesheet'].getColumnsFallback = function (el) {
var cols = [];
if (!el.hideCode) cols.push({ id: 'code', label: 'Code', width: 20 });
if (!el.hideAcctType) cols.push({ id: 'acctType', label: 'Type', width: 25 });
cols.push({ id: 'name', label: 'Name', width: null });
cols.push({ id: 'balance', label: 'Balance', width: 25 });
return cols;
};
window.typeFunctions['balancesheet'].showTypeDialog = function(dialogObj, dialogCss) {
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
const url = `documents/type/balancesheet/dialog.php?${field.optionsEndpoint}`;
fetch(url)
.then(r => r.json())
.then(opts => {
if (Array.isArray(opts)) {
const defaultOption = document.createElement('option');
defaultOption.value = '';
defaultOption.textContent = '-- Custom Date Range --';
inputEl.appendChild(defaultOption);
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
fetch('documents/type/balancesheet/dialog.php', {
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

window.typeStrategies = window.typeStrategies || {};
window.typeStrategies['BSTable'] = {
    render:   window.typeObjectCreators['_renderElementPreview'],
    populate: window.typeFunctions['balancesheet'].populateProperties,
    update:   window.typeFunctions['balancesheet'].updateProperty,
    dialog:   window.typeFunctions['balancesheet'].showTypeDialog,
    typeCode: 'balancesheet'
};
