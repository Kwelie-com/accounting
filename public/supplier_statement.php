<?php
if (isset($_GET['action']) && $_GET['action'] === 'list_layouts') {
    header('Content-Type: application/json; charset=utf-8');
    require_once(__DIR__ . '/components/auth.php');
    $layoutsDir = __DIR__ . '/documents';
    $statementLayouts = [];
    if (is_dir($layoutsDir)) {
        foreach (scandir($layoutsDir) as $f) {
            if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'layout') {
                $jsonData = @json_decode(file_get_contents($layoutsDir . '/' . $f), true);
                if (is_array($jsonData) && isset($jsonData['type']) && $jsonData['type'] === 'supplier_statement') {
                    $statementLayouts[] = $f;
                }
            }
        }
    }
    echo json_encode(count($statementLayouts) === 0
        ? ['success' => false, 'message' => 'No layouts found for Supplier Statements.']
        : ['success' => true, 'layouts' => $statementLayouts]);
    exit;
}

require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');
require_once('components/header.php');
require_once('components/form_component.php');

if (!checkRole(['supplier_statement_view'])) {
    $_SESSION['error_message'] = $_SESSION['error_message'] ?? 'Access denied to view supplier statements.';
    header('Location: index.php');
    exit;
}

$suppliers = listSuppliers($pdo, [], 1, 10000)['data'];
$supplierOptions = [];
foreach ($suppliers as $s) {
    $supplierOptions[$s['id']] = $s['supplier_name'] . ' (' . $s['supplier_account_code'] . ')';
}

$selectedSupplierId = $_GET['supplier_id'] ?? '';
$asOfDate = $_GET['as_of_date'] ?? date('Y-m-d');

$statementData = null;
$selectedSupplier = null;
if ($selectedSupplierId && $asOfDate) {
    $selectedSupplier = getSupplier($pdo, (int)$selectedSupplierId);
    if ($selectedSupplier) {
        $statementData = getSupplierStatementData($pdo, (int)$selectedSupplierId, $asOfDate);
    }
}
?>
<h1>Supplier Statement</h1>

<div class="form-container">
    <form id="statement-form" method="GET" action="supplier_statement.php">
        <?php renderSelect('supplier_id', 'Supplier', $supplierOptions, $selectedSupplierId, true); ?>
        <?php renderInput('date', 'as_of_date', 'Statement as of Date', $asOfDate, true); ?>
        <div class="button-group">
            <button type="submit" class="button">Generate Statement</button>
            <?php if ($selectedSupplierId && $asOfDate): ?>
            <button type="button" id="generate-statement-pdf-btn" class="button button-orange">Generate Statement PDF</button>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if ($statementData && $selectedSupplier): ?>
<h2>Statement for <?php echo htmlspecialchars($selectedSupplier['supplier_name']); ?> as of <?php echo htmlspecialchars($asOfDate); ?></h2>

<h3>Transactions</h3>
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <th>Date</th>
            <th>Description</th>
            <th style="text-align: right;">Debit (Payable ↓)</th>
            <th style="text-align: right;">Credit (Payable ↑)</th>
            <th style="text-align: right;">Balance</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($statementData['transactions'])): ?>
            <?php foreach ($statementData['transactions'] as $tx): ?>
                <tr>
                    <td><?php echo htmlspecialchars($tx['date']); ?></td>
                    <td><?php echo htmlspecialchars($tx['description']); ?></td>
                    <td style="text-align: right;"><?php echo number_format($tx['debit'], 2); ?></td>
                    <td style="text-align: right;"><?php echo number_format($tx['credit'], 2); ?></td>
                    <td style="text-align: right;"><?php echo number_format($tx['balance'], 2); ?></td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="5">No transactions up to this date.</td></tr>
        <?php endif; ?>
    </tbody>
</table>
</div>

<h3>Aging (Outstanding Balance)</h3>
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <th style="text-align: right;">Current</th>
            <th style="text-align: right;">30 Days</th>
            <th style="text-align: right;">60 Days</th>
            <th style="text-align: right;">90 Days</th>
            <th style="text-align: right;">120+ Days</th>
            <th style="text-align: right;">Total Due</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td style="text-align: right;"><?php echo number_format($statementData['aging']['current'], 2); ?></td>
            <td style="text-align: right;"><?php echo number_format($statementData['aging']['30_days'], 2); ?></td>
            <td style="text-align: right;"><?php echo number_format($statementData['aging']['60_days'], 2); ?></td>
            <td style="text-align: right;"><?php echo number_format($statementData['aging']['90_days'], 2); ?></td>
            <td style="text-align: right;"><?php echo number_format($statementData['aging']['120_plus_days'], 2); ?></td>
            <td style="text-align: right;"><strong><?php echo number_format($statementData['aging']['total_due'], 2); ?></strong></td>
        </tr>
    </tbody>
</table>
</div>
<p class="applied-filters">A supplier-AP is a liability: invoices (credit) increase what you owe; payments and debit notes (debit) decrease it. Balance = credit − debit. Aging uses the outstanding amount (grand total − amount paid) per unpaid invoice.</p>
<?php elseif ($selectedSupplierId): ?>
<p>No statement data available for this supplier as of the selected date.</p>
<?php endif; ?>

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
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/model.css">

<script>
document.addEventListener('DOMContentLoaded', function() {
    const pdfBtn = document.getElementById('generate-statement-pdf-btn');
    if (!pdfBtn) return;
    const modal = document.getElementById('statement-layout-modal');
    const layoutSelect = document.getElementById('statement-layout-select');
    const okBtn = document.getElementById('statement-modal-ok');
    const cancelBtn = document.getElementById('statement-modal-cancel');
    const closeSpan = modal.querySelector('.transaction-close-modal');

    pdfBtn.addEventListener('click', function() {
        const supplierId = document.getElementById('supplier_id').value;
        const asOfDate = document.getElementById('as_of_date').value;
        if (!supplierId || !asOfDate) { alert('Please select a supplier and a date.'); return; }
        fetch('supplier_statement.php?action=list_layouts')
            .then(r => r.json())
            .then(data => {
                if (!data.success || !data.layouts || data.layouts.length === 0) {
                    alert(data.message || 'No statement layouts found. Please create one in the Document Editor.');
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
        const supplierId = document.getElementById('supplier_id').value;
        const asOfDate = document.getElementById('as_of_date').value;
        fetch('documents/' + layoutName + '?_=' + Date.now())
            .then(r => r.json())
            .then(layoutData => {
                layoutData.dialogData = { supplier_id: supplierId, as_of_date: asOfDate };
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

    okBtn.addEventListener('click', () => { openPdf(layoutSelect.value); modal.style.display = 'none'; });
    cancelBtn.addEventListener('click', () => { modal.style.display = 'none'; });
    closeSpan.addEventListener('click', () => { modal.style.display = 'none'; });
});
</script>

<?php require_once('components/footer.php'); ?>