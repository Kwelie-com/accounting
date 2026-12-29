<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');

if (!checkRole(['supplier_bulk_statement_view'])) {
    $_SESSION['error_message'] = $_SESSION['error_message'] ?? 'Access denied to view bulk supplier statements.';
    header('Location: index.php');
    exit;
}

$asOfDate = date('Y-m-d');
$includeZeroBalance = false;
$suppliersWithBalances = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_list'])) {
    $asOfDate = $_POST['as_of_date'] ?? date('Y-m-d');
    $includeZeroBalance = isset($_POST['include_zero_balance']);

    $allSuppliers = getAllSupplierBalances($pdo, $asOfDate);

    if ($includeZeroBalance) {
        $suppliersWithBalances = $allSuppliers;
    } else {
        $suppliersWithBalances = array_filter($allSuppliers, function($supplier) {
            return abs((float)$supplier['balance']) > 0.001;
        });
    }
}
require_once('components/header.php');
require_once('components/form_component.php');
?>
<h1>Bulk Supplier Statements</h1>

<div class="form-container">
    <form action="supplier_bulk_statements.php" method="POST">
        <?php renderInput('date', 'as_of_date', 'Statements as of Date', $asOfDate, true); ?>
        <?php renderCheckbox('include_zero_balance', 'Include suppliers with a zero balance', $includeZeroBalance); ?>
        <div class="button-group">
            <button type="submit" name="generate_list" class="button">Generate Supplier List</button>
        </div>
    </form>
</div>

<?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
    <?php if (!empty($suppliersWithBalances)): ?>
        <h2>Supplier List as of <?php echo htmlspecialchars($asOfDate); ?></h2>
        <p class="applied-filters">Balance = credit − debit over the supplier-AP account (what you owe; a positive balance is an amount payable).</p>
        <div class="table-scroll">
        <table>
            <thead>
                <tr>
                    <th>Supplier Name</th>
                    <th>Account Code</th>
                    <th style="text-align: right;">Balance Owed</th>
                    <th style="text-align: center;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($suppliersWithBalances as $supplier): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($supplier['supplier_name']); ?></td>
                        <td><?php echo htmlspecialchars($supplier['supplier_account_code']); ?></td>
                        <td style="text-align: right;"><?php echo number_format($supplier['balance'], 2); ?></td>
                        <td style="text-align: center;">
                            <a href="supplier_statement.php?supplier_id=<?php echo $supplier['supplier_id']; ?>&as_of_date=<?php echo htmlspecialchars($asOfDate); ?>" class="button">View</a>
                            <button type="button" class="button print-statement-btn"
                                    data-supplier-id="<?php echo $supplier['supplier_id']; ?>"
                                    data-as-of-date="<?php echo $asOfDate; ?>">
                                Print Statement
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php else: ?>
        <p>No suppliers found matching the criteria.</p>
    <?php endif; ?>
<?php endif; ?>

<div id="statement-layout-modal" class="transaction-modal" style="display: none;">
    <div class="transaction-modal-content">
        <span class="transaction-close-modal">×</span>
        <h2>Select a Statement Layout</h2>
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
    const modal = document.getElementById('statement-layout-modal');
    const layoutSelect = document.getElementById('statement-layout-select');
    const okBtn = document.getElementById('statement-modal-ok');
    const cancelBtn = document.getElementById('statement-modal-cancel');
    const closeSpan = modal.querySelector('.transaction-close-modal');
    let currentSupplierId = null;
    let currentAsOfDate = null;

    document.querySelectorAll('.print-statement-btn').forEach(button => {
        button.addEventListener('click', function() {
            currentSupplierId = this.dataset.supplierId;
            currentAsOfDate = this.dataset.asOfDate;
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
    });

    function openPdf(layoutName) {
        if (!currentSupplierId || !currentAsOfDate) return;
        fetch('documents/' + layoutName + '?_=' + Date.now())
            .then(r => r.json())
            .then(layoutData => {
                layoutData.dialogData = { supplier_id: currentSupplierId, as_of_date: currentAsOfDate };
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