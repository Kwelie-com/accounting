<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_clients.php');

if (!checkRole(['clients_view'])) {
    if (isset($_GET['action'])) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Access denied.']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    require_once('components/header.php');
    ?>
    <h1>Client Statement</h1>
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

if (isset($_GET['action']) && $_GET['action'] === 'list_layouts') {
    header('Content-Type: application/json; charset=utf-8');
    $layoutsDir = PUBLIC_PATH . 'documents';
    $statementLayouts = [];
    if (is_dir($layoutsDir)) {
        $files = scandir($layoutsDir);
        foreach ($files as $f) {
            if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'layout') {
                $fullPath = $layoutsDir . '/' . $f;
                $jsonData = @json_decode(file_get_contents($fullPath), true);
                if (is_array($jsonData) && isset($jsonData['type']) && $jsonData['type'] === 'client_statement') {
                    $statementLayouts[] = $f;
                }
            }
        }
    }
    if (count($statementLayouts) === 0) {
        echo json_encode(['success' => false, 'message' => 'No layouts found for Client Statements.']);
    } else {
        echo json_encode(['success' => true, 'layouts' => $statementLayouts]);
    }
    exit;
}

require_once('components/header.php');
require_once('components/form_component.php');

$clients = listClients($pdo, [], 1, 10000)['data'];
$clientOptions = [];
foreach ($clients as $c) {
    $clientOptions[$c['id']] = $c['client_name'] . ' (' . $c['client_account_code'] . ')';
}

$selectedClientId = $_GET['client_id'] ?? '';
?>

<h1>Client Statement</h1>

<div class="form-container">
    <form id="statement-form">
        <?php renderSelect('client_id', 'Client', $clientOptions, $selectedClientId, true); ?>
        <?php renderInput('date', 'as_of_date', 'Statement as of Date', date('Y-m-d'), true); ?>
        <div class="button-group">
            <button type="button" id="generate-statement-btn" class="button">Generate Statement PDF</button>
        </div>
    </form>
</div>

<div id="statement-layout-modal" class="transaction-modal" style="display: none;">
    <div class="transaction-modal-content">
        <span class="transaction-close-modal">×</span>
        <h2>Select a Statement Layout</h2>
        <div id="statement-modal-error" style="color: red; font-weight: bold; display:none;"></div>
        <select id="statement-layout-select" style="width:100%; margin-bottom:15px;"></select>
        <div class="button-group" style="justify-content: flex-end;">
            <button type="button" id="statement-modal-cancel" class="button">Cancel</button>
            <button type="button" id="statement-modal-ok" class="button button-orange">OK</button>
        </div>
    </div>
</div>

<style>
.transaction-modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.4); align-items: flex-start; justify-content: center; padding-top: 5%; }
.transaction-modal-content { background-color: #fefefe; margin: 0; padding: 20px; border: 1px solid #888; width: 50%; border-radius: 4px; position: relative; max-width: 500px; }
.transaction-close-modal { color: #aaa; float: right; font-size: 28px; font-weight: bold; position: absolute; right: 15px; top: 10px; cursor: pointer; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const generateBtn = document.getElementById('generate-statement-btn');
    const modal = document.getElementById('statement-layout-modal');
    const layoutSelect = document.getElementById('statement-layout-select');
    const okBtn = document.getElementById('statement-modal-ok');
    const cancelBtn = document.getElementById('statement-modal-cancel');
    const closeSpan = modal.querySelector('.transaction-close-modal');

    generateBtn.addEventListener('click', function() {
        const clientId = document.getElementById('client_id').value;
        const asOfDate = document.getElementById('as_of_date').value;
        if (!clientId || !asOfDate) {
            alert('Please select a client and a date.');
            return;
        }

        fetch('client_statement.php?action=list_layouts')
            .then(r => r.json())
            .then(data => {
                if (!data.success || !data.layouts || data.layouts.length === 0) {
                    alert('No statement layouts found. Please create one in the Document Editor.');
                    return;
                }
                if (data.layouts.length === 1) {
                    openPdf(data.layouts[0]);
                } else {
                    layoutSelect.innerHTML = '';
                    data.layouts.forEach(layout => {
                        const option = document.createElement('option');
                        option.value = layout;
                        option.textContent = layout;
                        layoutSelect.appendChild(option);
                    });
                    modal.style.display = 'flex';
                }
            }).catch(err => alert('Error fetching layouts: ' + err));
    });

    function openPdf(layoutName) {
        const clientId = document.getElementById('client_id').value;
        const asOfDate = document.getElementById('as_of_date').value;

        fetch('documents/' + layoutName + '?_=' + Date.now())
            .then(r => r.json())
            .then(layoutData => {
                layoutData.dialogData = { client_id: clientId, as_of_date: asOfDate };
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = 'document_display_pdf.php';
                form.target = '_blank';
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'layoutJSON';
                hiddenInput.value = JSON.stringify(layoutData);
                form.appendChild(hiddenInput);
                document.body.appendChild(form);
                form.submit();
                document.body.removeChild(form);
            }).catch(err => alert('Error loading layout file: ' + err));
    }

    okBtn.addEventListener('click', () => {
        openPdf(layoutSelect.value);
        modal.style.display = 'none';
    });

    cancelBtn.addEventListener('click', () => { modal.style.display = 'none'; });
    closeSpan.addEventListener('click', () => { modal.style.display = 'none'; });
});
</script>

<?php require_once('components/footer.php'); ?>
