<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'csrf.php');

try {
    $pdo = new PDO('sqlite:' . DB_FILE);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("DB Error: " . $e->getMessage());
}

$layoutDir = __DIR__ . '/documents';

function listLayoutFiles($dir) {
    $out = [];
    if (is_dir($dir)) {
        $scan = scandir($dir);
        foreach ($scan as $f) {
            if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'layout') {
                $out[] = $f;
            }
        }
    }
    return $out;
}

if (!checkRole(['document_editor']) && isset($_GET['action'])) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Access denied. You do not have permission to perform this action.']);
    exit;
}

if (isset($_GET['action'])) {
    if ($_GET['action'] === 'saveLayout') {
        csrf_ajax_require();
        $raw = file_get_contents('php://input');
        $res = ['success' => false, 'message' => 'Unknown error', 'filename' => ''];
        if ($raw) {
            $json = json_decode($raw, true);
            if (!empty($json['filename']) && !empty($json['data'])) {
                if (empty($json['data']['type'])) {
                    $res['message'] = 'Cannot save: no type selected.';
                    header('Content-Type: application/json');
                    echo json_encode($res);
                    exit;
                }
                $filename = basename($json['filename']);
                if (strtolower(substr($filename, -7)) !== '.layout') {
                    $filename .= '.layout';
                }
                $savePath = $layoutDir . '/' . $filename;
                $encoded  = json_encode($json['data'], JSON_PRETTY_PRINT);
                if (@file_put_contents($savePath, $encoded) !== false) {
                    $res['success']  = true;
                    $res['message']  = 'Saved successfully.';
                    $res['filename'] = $filename;
                } else {
                    $res['message'] = 'Failed to write file.';
                }
            } else {
                $res['message'] = 'Bad JSON data.';
            }
        } else {
            $res['message'] = 'No input.';
        }
        header('Content-Type: application/json');
        echo json_encode($res);
        exit;
    }
    if ($_GET['action'] === 'listImages') {
        $imgDir = __DIR__ . '/documents/images';
        $files  = [];
        if (is_dir($imgDir)) {
            $scan = scandir($imgDir);
            foreach ($scan as $f) {
                if ($f[0] === '.') continue;
                $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg','jpeg','png','gif'])) {
                    $files[] = $f;
                }
            }
        }
        header('Content-Type: application/json');
        echo json_encode($files);
        exit;
    }
    if ($_GET['action'] === 'layout_mtime') {
        $res = ['ok' => false, 'name' => '', 'mtime' => null];
        $rawName = isset($_GET['name']) ? basename((string)$_GET['name']) : '';
        if ($rawName !== '') {
            $candidate = preg_replace('/\.layout$/i', '', $rawName) . '.layout';
            $mt = @filemtime($layoutDir . '/' . $candidate);
            if ($mt !== false) {
                $res = ['ok' => true, 'name' => $candidate, 'mtime' => (int)$mt];
            }
        }
        header('Content-Type: application/json');
        echo json_encode($res);
        exit;
    }
    if ($_GET['action'] === 'deleteLayout') {
        csrf_ajax_require();
        $res = ['success' => false, 'message' => 'Unknown', 'filename' => ''];
        $layoutName = isset($_GET['filename']) ? basename($_GET['filename']) : '';
        if (!$layoutName) {
            $res['message'] = 'No filename.';
        } else {
            $fullPath = $layoutDir . '/' . $layoutName;
            if (file_exists($fullPath)) {
                if (@unlink($fullPath)) {
                    $res['success']  = true;
                    $res['message']  = 'Deleted layout.';
                    $res['filename'] = $layoutName;
                } else {
                    $res['message'] = 'Failed to delete.';
                }
            } else {
                $res['message'] = 'Layout not found.';
            }
        }
        header('Content-Type: application/json');
        echo json_encode($res);
        exit;
    }
    if ($_GET['action'] === 'listTypes') {
        $baseDir = __DIR__ . '/documents/type';
        $types = [];
        if (is_dir($baseDir)) {
            $folders = scandir($baseDir);
            foreach ($folders as $fld) {
                if ($fld === '.' || $fld === '..') continue;
                $typeJson = $baseDir . '/' . $fld . '/type.json';
                if (is_dir($baseDir . '/' . $fld) && file_exists($typeJson)) {
                    $info = json_decode(file_get_contents($typeJson), true);
                    if (!empty($info['name'])) {
                        $types[] = [
                            'folderName' => $fld,
                            'name'       => $info['name']
                        ];
                    }
                }
            }
        }
        header('Content-Type: application/json');
        echo json_encode($types);
        exit;
    }
    if ($_GET['action'] === 'showTypeDialog') {
        $typeFolder = isset($_GET['typeFolder']) ? basename($_GET['typeFolder']) : '';
        if (!$typeFolder) {
            echo json_encode(['success'=>false,'message'=>'No type folder specified']);
            exit;
        }
        $dialogFile = __DIR__ . "/documents/type/$typeFolder/dialog.json";
        if (!file_exists($dialogFile)) {
            echo json_encode(['success'=>false,'message'=>'No dialog.json found']);
            exit;
        }
        $dialogData = json_decode(file_get_contents($dialogFile), true);
        if (!$dialogData) {
            echo json_encode(['success'=>false,'message'=>'dialog.json invalid']);
            exit;
        }
        $dialogCss = '';
        $cssFile = __DIR__ . "/documents/type/$typeFolder/dialog.css";
        if (file_exists($cssFile)) {
            $dialogCss = file_get_contents($cssFile);
        }
        echo json_encode(['success'=>true,'dialog'=>$dialogData, 'dialogCss'=>$dialogCss]);
        exit;
    }
}

if (!checkRole(['document_editor'])) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    require_once('components/header.php');
    ?>
    <h1>Document Editor</h1>
    <?php if (!empty($errors)): ?>
        <div class="alert">
            <?php foreach ($errors as $error): ?>
                <p><?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php require_once('components/footer.php'); ?>
    <?php
    exit;
}
$bodyClass = 'document-editor';
require_once('components/header.php');
$layoutFiles = listLayoutFiles($layoutDir);

?>
<div id="main-container">
  <div class="toolbar" id="toolbar">
    <button class="minimize-button" id="toolbar-toggle"><</button>
    <div id="toolbar-contents" style="padding:10px;">
      <button data-element-type="Line">Line</button>
      <button data-element-type="Rect">Rect</button>
      <button data-element-type="Cell">Cell</button>
      <button data-element-type="MultiCell">MultiCell</button>
      <button data-element-type="Image">Image</button>
      <button data-element-type="Text">Text</button>
      <hr style="margin-bottom:7px;">
    </div>
  </div>
  <div class="center-area">
    <div class="top-bar">
      <div class="top-bar-row">
        <label for="type-select">Type:</label>
        <select id="type-select">
          <option value="">(none)</option>
        </select>

        <label for="layout-select">Layout:</label>
        <select id="layout-select">
          <option value="">-- Select Layout --</option>
          <?php foreach($layoutFiles as $lf): ?>
            <option value="<?php echo htmlspecialchars($lf); ?>">
              <?php echo htmlspecialchars($lf); ?>
            </option>
          <?php endforeach; ?>
        </select>

        <label for="page-size-select">Size:</label>
        <select id="page-size-select">
          <option value="A4">A4</option>
          <option value="A3">A3</option>
          <option value="Letter">Letter</option>
          <option value="Custom">Custom (210x297)</option>
        </select>

        <label for="orientation-select">Orientation:</label>
        <select id="orientation-select">
          <option value="P">Portrait</option>
          <option value="L">Landscape</option>
        </select>

        <button id="zoom-out">-</button>
        <span id="zoom-level">100%</span>
        <button id="zoom-in">+</button>
        <button id="zoom-fit" title="Fit page to editor width">Fit</button>
      </div>
      <div class="top-bar-row">
        <button id="btn-new-save" disabled>New Save</button>
        <button id="btn-delete-layout" disabled>Delete Layout</button>
        <button id="btn-save" disabled>Save Layout</button>
        <button id="btn-generate" disabled>Generate PDF</button>
        <button id="btn-image-management">Image Management</button>
        <button id="btn-font-management">Font Manager</button>
      </div>
    </div>

    <div class="editor" id="editor">
      <div id="page"></div>
    </div>
  </div>

  <div class="property-box" id="property-box">
    <button class="minimize-button" id="property-toggle">></button>
    <h3>Properties</h3>
    <label for="object-list">Object List:</label>
    <select id="object-list">
      <option value="">(none)</option>
    </select>
    <div id="no-selection" style="display:block; font-style:italic;">( no object selected )</div>

    <div id="v2-dynamic-properties"></div>

    <div style="display: flex; gap: 10px;" id="prop-buttons">
      <button id="prop-delete">Delete</button>
    </div>
  </div>
</div>

<div id="type-dialog-modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; background-color:rgba(0,0,0,0.5); align-items:center; justify-content:center;">
  <div id="type-dialog-inner" style="background:#fff; padding:20px; border-radius:4px; min-width:300px;">
    <h2 id="type-dialog-title">Parameters</h2>
    <div id="type-dialog-body"></div>
    <div style="margin-top:15px; text-align:right;">
      <button id="type-dialog-cancel">Cancel</button>
      <button id="type-dialog-ok">Generate</button>
    </div>
  </div>
</div>


<?php
$_editor_js_files = [
    'js/object_schema.js', 'js/layout_normalizer.js', 'js/layout_serializer.js',
    'js/document_editor/LayoutObject.js', 'js/document_editor/Serializer.js',
    'js/document_editor/LayerManager.js', 'js/document_editor/Command.js',
    'js/document_editor/DocumentModel.js', 'js/document_editor/BoxObject.js',
    'js/document_editor/LineObject.js', 'js/document_editor/RectObject.js',
    'js/document_editor/TextBoxObject.js', 'js/document_editor/ImageObject.js',
    'js/document_editor/PlaceholderObject.js', 'js/document_editor/TableObject.js',
    'js/document_editor/PageCanvas.js', 'js/document_editor/Toolbar.js',
    'js/document_editor/PropertyPanel.js', 'documents/type/_shared/columns_editor.js',
    'js/document_editor/DocumentEditor.js', 'js/document_editor/bootstrap.js',
];
$_editor_v = 0;
foreach ($_editor_js_files as $_ejf) {
    $_ejm = @filemtime(__DIR__ . '/' . $_ejf);
    if ($_ejm && $_ejm > $_editor_v) $_editor_v = $_ejm;
}
?>
<script src="js/object_schema.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/layout_normalizer.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/layout_serializer.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/LayoutObject.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/Serializer.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/LayerManager.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/Command.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/DocumentModel.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/BoxObject.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/LineObject.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/RectObject.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/TextBoxObject.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/ImageObject.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/PlaceholderObject.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/TableObject.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/PageCanvas.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/Toolbar.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/PropertyPanel.js?v=<?php echo $_editor_v; ?>"></script>
<script src="documents/type/_shared/columns_editor.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/DocumentEditor.js?v=<?php echo $_editor_v; ?>"></script>
<script src="js/document_editor/bootstrap.js?v=<?php echo $_editor_v; ?>"></script>
<style>
html, body {
  min-height:700px;
  min-width:1200px;
  margin:0;
  padding:0;
  box-sizing:border-box;
}
#main-container {
  display:flex;
  flex-direction:row;
  width:100%;
  height:calc(100vh - 130px);
  overflow:hidden;
}
.toolbar {
  width:180px;
  min-width:30px;
  background:#f9f9f9;
  border-right:1px solid #ccc;
  overflow:hidden;
  display:flex;
  flex-direction:column;
  height:100%;
}
.toolbar button {
  margin-bottom:6px;
  width:100%;
  cursor:pointer;
}
.center-area {
  display:flex;
  flex-direction:column;
  flex:1;
}
.top-bar {
  width:100%;
  background:#f4f4f4;
  border-bottom:1px solid #ccc;
  display:flex;
  flex-direction:column;
  gap:8px;
  padding:10px;
}
.top-bar-row {
  display:flex;
  align-items:center;
  gap:8px;
  flex-wrap:wrap;
}
.editor {
  flex:1;
  position:relative;
  display:flex;
  background:#ddd;
  overflow:auto;
  padding:10px;
}
#page {
  background:#fff;
  border:1px solid #999;
  transform-origin:top left;
  position:relative;
  margin:40px;
}
#page.snap-grid {
  background-image:
    linear-gradient(to right, rgba(0,0,0,0.07) 1px, transparent 1px),
    linear-gradient(to bottom, rgba(0,0,0,0.07) 1px, transparent 1px);
  background-size: 15px 15px;
}
.property-box {
  width:220px;
  min-width:30px;
  background:#f9f9f9;
  border-left:1px solid #ccc;
  overflow:auto;
  display:flex;
  flex-direction:column;
  box-sizing:border-box;
  padding:10px;
  gap:8px;
  align-items:flex-start;
  height:100%;
}
.property-box label {
  text-align:right;
  padding-right:5px;
}
.property-box input,
.property-box select {
  width:100%;
}
.property-box button {
  width:100px;
  margin-top:10px;
  cursor:pointer;
}
button#btn-new-save:not(:disabled) {
  background: #66dd66;
}
button#btn-delete-layout:not(:disabled) {
  background: #ff6666;
}
button#btn-save:not(:disabled) {
  background: #66dd66;
}
button#btn-generate:not(:disabled) {
  background: orange;
}
button#btn-image-management:not(:disabled) {
  background: #1e90ff;
}
button:disabled {
  background: #ccc;
  color: #666;
  cursor: not-allowed;
}
.minimize-button {
  align-self:flex-end;
  background:#ddd;
  border:none;
  cursor:pointer;
  padding:2px 6px;
  margin:4px;
  font-size:12px;
}
.element {
  position:absolute;
  border:1px dashed transparent;
  cursor:move;
  padding:2px;
  font-size:12px;
  background:transparent;
}
.line-handle {
  position:absolute;
  width:8px;
  height:8px;
  background:#ff3333;
  border-radius:50%;
  cursor:pointer;
}
.line-body {
  pointer-events:none;
}
.resize-br-handle {
  position:absolute;
  width:10px;
  height:10px;
  right:-5px;
  bottom:-5px;
  background:#00f;
  border:1px solid #fff;
  cursor:nwse-resize;
  z-index:99;
}
.lock-handle {
  position:absolute;
  width:14px; height:14px;
  left:-7px; top:-7px;
  cursor:pointer;
  z-index:99;
  color:#888888;
}
.lock-handle svg { width:100%; height:100%; display:block; }
.element.is-locked > .lock-handle { color:#cc6600; }
.lock-handle .shackle-closed { display:none; }
.lock-handle .shackle-open   { display:inline; }
.element.is-locked > .lock-handle .shackle-closed { display:inline; }
.element.is-locked > .lock-handle .shackle-open   { display:none; }
.element.line-container > .lock-handle { top: -24px; }

.resize-br-handle,
.line-handle,
.lock-handle { display: none; }
.element.is-selected > .resize-br-handle,
.element.is-selected > .line-handle,
.element.is-selected > .lock-handle { display: block; }

.element.is-selected { outline: 1px dashed #aaa; outline-offset: 0; }

.element.is-locked,
.element.is-locked > .resize-br-handle,
.element.is-locked > .line-handle { cursor: not-allowed; }

#toolbar-contents {
  overflow-y: auto;
  overflow-x: hidden;
}




#property-box > div[id$="-properties"] > div,
#property-box > .dynamic-property {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    margin-bottom: 8px;
    width: 100%;
}

#property-box > div[id$="-properties"] > div > label,
#property-box > .dynamic-property > label {
    width: 100%;
    text-align: left;
    margin-bottom: 3px;
    padding-right: 0;
    font-size: 0.9em;
    font-weight: normal;
}

#property-box > div[id$="-properties"] > div > input,
#property-box > div[id$="-properties"] > div > select,
#property-box > .dynamic-property > input,
#property-box > .dynamic-property > select {
    width: 100%;
    box-sizing: border-box;
}

#property-box .dynamic-property:has(input[id$="-fontStyle-B"]),
#property-box .dynamic-property:has(input[id$="-borderL"]) {
}

#property-box .dynamic-property:has(input[id$="-fontStyle-I"]),
#property-box .dynamic-property:has(input[id$="-fontStyle-U"]),
#property-box .dynamic-property:has(input[id$="-borderT"]),
#property-box .dynamic-property:has(input[id$="-borderR"]),
#property-box .dynamic-property:has(input[id$="-borderB"]) {
}

#property-box .dynamic-property > label:empty {
    display: none;
}

#property-box .dynamic-property input[type="checkbox"] {
    width: auto;
    margin-right: 5px;
    vertical-align: middle;
}


#page, .element, .line-handle, .resize-br-handle, .lock-handle { touch-action: none; }

@media (max-width: 768px), (pointer: coarse) {
  .resize-br-handle {
    width: 44px; height: 44px; padding: 17px;
    background-clip: content-box;
    border: none;
    right: -22px; bottom: -22px;
  }
  .line-handle {
    width: 44px; height: 44px; padding: 18px;
    background-clip: content-box; border-radius: 0;
    margin: -18px;
  }
  .lock-handle {
    width: 44px; height: 44px; padding: 15px;
    left: -22px; top: -22px;
  }
}

@media (max-width: 768px) {
  html, body { min-width: 100%; min-height: 100%; }
  #main-container { flex-direction: column; height: auto; overflow: visible; }
  .toolbar {
    width: 100%; height: auto; min-width: 0;
    border-right: none; border-bottom: 1px solid #ccc;
    flex-direction: row; flex-wrap: nowrap; overflow-x: auto;
  }
  .toolbar button { width: auto; white-space: nowrap; margin: 0 4px; flex: 0 0 auto; }
  #toolbar-contents { display: flex; flex-direction: row; flex-wrap: nowrap; overflow-x: auto; padding: 6px; }
  .center-area { width: 100%; min-width: 0; }
  .top-bar { padding: 6px; }
  .editor { padding: 4px; min-height: 60vh; }
  #page { margin: 4px auto; transform-origin: top center; }
  .property-box {
    width: 100%; min-width: 0; height: auto; max-height: 40vh;
    border-left: none; border-top: 1px solid #ccc;
  }
}
</style>
<?php
$initialLayout = null;
if (!empty($_GET['layout'])) {
    $raw = basename((string)$_GET['layout']);
    $raw = preg_replace('/\.layout$/i', '', $raw);
    $candidate = $raw . '.layout';
    if (in_array($candidate, $layoutFiles, true)) {
        $initialLayout = $candidate;
    }
}
?>
<script>
(function () {
    'use strict';
    var dnteMtimes = {};
    var dnteJustSavedName = null, dnteJustSavedAt = 0;
    function dnteLoadByName(name) {
        try {
            if (!name) return;
            name = String(name).replace(/\.layout$/i, '') + '.layout';
            var sel = document.getElementById('layout-select');
            if (sel) {
                var found = false;
                for (var i = 0; i < sel.options.length; i++) {
                    if (sel.options[i].value === name) { found = true; break; }
                }
                if (!found) {
                    var opt = document.createElement('option');
                    opt.value = name; opt.textContent = name;
                    sel.appendChild(opt);
                }
                sel.value = name;
            }
            if (window.__editor && typeof window.__editor.loadLayout === 'function') {
                window.__editor.loadLayout(name);
            }
            fetch('document_editor.php?action=layout_mtime&name=' + encodeURIComponent(name) + '&_=' + Date.now())
                .then(function (r) { return r.json(); })
                .then(function (j) { if (j && j.ok) dnteMtimes[name] = j.mtime; })
                .catch(function () { });
        } catch (e) { }
    }
    window.__dnteLoadLayoutByName = dnteLoadByName;

    var initial = <?php echo json_encode($initialLayout); ?>;
    var tries = 0;
    function tryInitial() {
        if (!initial) return;
        if (window.__editor && typeof window.__editor.loadLayout === 'function') {
            dnteLoadByName(initial);
        } else if (tries++ < 40) {
            setTimeout(tryInitial, 50);
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', tryInitial);
    else tryInitial();

    function dnteCheck() {
        var sel = document.getElementById('layout-select');
        if (!sel) return;
        var name = sel.value;
        if (!name) return;
        fetch('document_editor.php?action=layout_mtime&name=' + encodeURIComponent(name) + '&_=' + Date.now())
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || !j.ok) return;
                var prev = dnteMtimes[name];
                if (prev === undefined) { dnteMtimes[name] = j.mtime; return; }
                if (prev === j.mtime) return;
                if (dnteJustSavedName === name && (Date.now() - dnteJustSavedAt) < 4000) {
                    dnteMtimes[name] = j.mtime;
                    return;
                }
                dnteMtimes[name] = j.mtime;
                dnteLoadByName(name);
            })
            .catch(function () { });
    }
    function dntePoke(layout) {
        try {
            var sel = document.getElementById('layout-select');
            var cur = sel ? sel.value : '';
            var n = String(layout || '').replace(/\.layout$/i, '') + '.layout';
            if (n === cur) dnteCheck();
        } catch (e) { }
    }
    document.addEventListener('dnte:layout-patched', function (e) { dntePoke(e && e.detail && e.detail.layout); });
    try {
        if (typeof BroadcastChannel !== 'undefined') {
            var bc = new BroadcastChannel('dnte-layout-patch');
            bc.onmessage = function (e) { dntePoke(e && e.data && e.data.layout); };
            window.addEventListener('beforeunload', function () { try { bc.close(); } catch (x) { } });
        }
    } catch (err) { }
    setInterval(dnteCheck, 2500);
    function dnteWrapSave() {
        var ed = window.__editor;
        if (!ed || typeof ed._postSave !== 'function' || ed.__dntePostSaveWrapped) return;
        ed.__dntePostSaveWrapped = true;
        var orig = ed._postSave.bind(ed);
        ed._postSave = function (filename) {
            dnteJustSavedName = String(filename || '').replace(/\.layout$/i, '') + '.layout';
            dnteJustSavedAt = Date.now();
            return orig(filename);
        };
    }
    if (window.__editor) dnteWrapSave();
    else { var dnteSaveTries = 0; (function waitEditor() { if (window.__editor || dnteSaveTries++ > 60) dnteWrapSave(); else setTimeout(waitEditor, 50); })(); }
})();
</script>
<?php require_once('components/footer.php'); ?>
