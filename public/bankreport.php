<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'transactions.php');

if (isset($_GET['action']) && $_GET['action'] === 'list_bank_statement_layouts') {
    header('Content-Type: application/json; charset=utf-8');

    $layoutsDir = PUBLIC_PATH . 'documents';
    $bsLayouts = [];

    if (is_dir($layoutsDir)) {
        $files = scandir($layoutsDir);
        foreach ($files as $f) {
            if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'layout') {
                $fullPath = $layoutsDir . '/' . $f;
                $jsonData = @json_decode(file_get_contents($fullPath), true);
                if (is_array($jsonData) && isset($jsonData['type']) && $jsonData['type'] === 'bankstatment') {
                    $bsLayouts[] = $f;
                }
            }
        }
    }

    if (count($bsLayouts) === 0) {
        echo json_encode(['success' => false, 'message' => 'No layouts found for Bank Statements.']);
    } else {
        echo json_encode(['success' => true, 'layouts' => $bsLayouts]);
    }
    exit;
}


require_once('components/header.php');
require_once('components/form_component.php');
$bankModuleConfig   = require_once(MODULES_PATH . 'Bank/config.php');

$bankAccountParent  = $bankModuleConfig['bank_account_parent'] ?? 'B60';

$errors = [];
$bankTransactions = [];
$selectedFinancialPeriodId = '';
$selectedBankAccount = '';
$startDate = '';
$endDate   = '';

if (!checkRole(['bank_accounts_statement'])) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Bank Report</h1>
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

$bankAccounts = listAccounts($pdo, ['parent' => $bankAccountParent]);
$financialPeriods = listFinancialPeriods($pdo);

function fetchBankTransactions(PDO $pdo, string $bankCode, string $start, string $end): array
{
    $sql = "
        SELECT
            t.id, t.transaction_date, t.debit_account, t.credit_account, t.amount, t.description,
            d.name AS debit_name, c.name AS credit_name
        FROM transactions t
        LEFT JOIN accounts d ON t.debit_account = d.code
        LEFT JOIN accounts c ON t.credit_account = c.code
        WHERE t.is_deleted = 0
          AND (t.debit_account = :bank OR t.credit_account = :bank)
          AND t.transaction_date BETWEEN :start AND :end
        ORDER BY t.transaction_date ASC, t.id ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':bank'  => $bankCode, ':start' => $start, ':end'   => $end]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['bank_account']) || empty(trim($_POST['bank_account']))) {
        $errors[] = 'Please select a Bank Account.';
    } else {
        $selectedBankAccount = trim($_POST['bank_account']);
        $accountCheck = getAccount($pdo, $selectedBankAccount);
        if (!$accountCheck) {
            $errors[] = "Selected Bank Account [$selectedBankAccount] not found.";
        }
    }

    if (isset($_POST['financial_period_id']) && !empty($_POST['financial_period_id'])) {
        $selectedFinancialPeriodId = (int)$_POST['financial_period_id'];
        $periodData = getFinancialPeriod($pdo, $selectedFinancialPeriodId);
        if (!$periodData) {
            $errors[] = 'Selected financial period not found.';
        } else {
            $startDate = $periodData['start_date'];
            $endDate   = $periodData['end_date'];
        }
    } else {
        $startDate = trim($_POST['start_date'] ?? '');
        $endDate   = trim($_POST['end_date']   ?? '');
        if (empty($startDate) || empty($endDate)) {
            $errors[] = 'Please provide both start date and end date or choose a financial period.';
        } elseif ($startDate > $endDate) {
            $errors[] = 'Start date cannot be after end date.';
        }
    }

    if (empty($errors)) {
        $bankTransactions = fetchBankTransactions($pdo, $selectedBankAccount, $startDate, $endDate);
        if (empty($bankTransactions)) {
            $errors[] = 'No transactions found for the selected criteria.';
        }
    }
}

$totalDebit  = 0.0;
$totalCredit = 0.0;
foreach ($bankTransactions as $tx) {
    if ($tx['debit_account'] === $selectedBankAccount) {
        $totalDebit += (float)$tx['amount'];
    } else {
        $totalCredit += (float)$tx['amount'];
    }
}
$netBalanceChange = $totalDebit - $totalCredit;
?>
<h1>Bank Report</h1>

<div class="form-container">
    <form action="bankreport.php" method="POST">
        <h2>Select Bank Account and Period</h2>

        <label for="bank_account">Bank Account:</label>
        <select id="bank_account" name="bank_account" required>
            <option value="">-- Select Bank Account --</option>
            <?php foreach ($bankAccounts as $acct): ?>
                <option value="<?php echo htmlspecialchars($acct['code']); ?>" <?php echo ($selectedBankAccount === $acct['code']) ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($acct['name'] . ' (' . $acct['code'] . ')'); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="financial_period_id">Financial Period (optional):</label>
        <select id="financial_period_id" name="financial_period_id">
            <option value="">-- Custom Date Range --</option>
            <?php foreach ($financialPeriods as $period): ?>
                <option value="<?php echo htmlspecialchars($period['id']); ?>" <?php echo ($selectedFinancialPeriodId == $period['id']) ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($period['name'] . ' (' . $period['start_date'] . ' to ' . $period['end_date'] . ')'); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <p>Or enter a custom date range (ignored if a Financial Period is selected):</p>
        <label for="start_date">Start Date:</label>
        <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>">
        <label for="end_date">End Date:</label>
        <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>">

        <div class="button-group">
            <button type="submit">Generate Bank Report</button>
            <button type="button" id="generate_bs_pdf_button" class="button button-orange">
                Generate PDF
            </button>
        </div>
    </form>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!empty($bankTransactions) && empty($errors)): ?>
    <h2>Bank Transactions for <?php echo htmlspecialchars($selectedBankAccount); ?></h2>
    <p>Date Range: <?php echo htmlspecialchars($startDate . " to " . $endDate); ?></p>
    <div class="table-scroll">
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Debit Account</th>
                <th>Credit Account</th>
                <th>Amount</th>
                <th>Description</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($bankTransactions as $tx): ?>
                <tr>
                    <td><?php echo htmlspecialchars($tx['transaction_date']); ?></td>
                    <td><?php echo htmlspecialchars($tx['debit_name'] ?? $tx['debit_account']); ?></td>
                    <td><?php echo htmlspecialchars($tx['credit_name'] ?? $tx['credit_account']); ?></td>
                    <td><?php echo number_format((float)$tx['amount'], 2); ?></td>
                    <td><?php echo htmlspecialchars($tx['description']); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <h3>Totals for Selected Range</h3>
    <div class="table-scroll">
    <table style="max-width:400px;">
        <tbody>
            <tr>
                <td><strong>Total Debit (IN):</strong></td>
                <td><?php echo number_format($totalDebit, 2); ?></td>
            </tr>
            <tr>
                <td><strong>Total Credit (OUT):</strong></td>
                <td><?php echo number_format($totalCredit, 2); ?></td>
            </tr>
            <tr style="font-weight:bold;">
                <td>Net Change (IN - OUT):</td>
                <td><?php echo number_format($netBalanceChange, 2); ?></td>
            </tr>
        </tbody>
    </table>
    </div>
<?php endif; ?>

<div id="bs-no-layout-error" class="alert" style="display:none;">
    <p>No saved layout found for <strong>Bank Statements</strong>.
        <a href="document_editor.php">Create a layout here</a>.
    </p>
</div>

<div id="bs-modal-overlay" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.4); align-items: center; justify-content: center; z-index: 9999;">
    <div id="bs-modal-content" style="background: #fff; padding: 20px; border-radius: 4px; min-width: 300px;">
        <h2>Select a Bank Statement Layout</h2>
        <div id="bs-modal-error" style="color: red; font-weight: bold; display:none;"></div>
        <label for="bs-modal-select">Layouts:</label>
        <select id="bs-modal-select" style="width:100%; margin-bottom:15px;"></select>
        <div style="text-align:right;">
            <button id="bs-modal-cancel" style="margin-right:10px;">Cancel</button>
            <button id="bs-modal-ok" class="button button-orange">OK</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const pdfBtn = document.getElementById('generate_bs_pdf_button');
    if (pdfBtn) {
        pdfBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const bankAccountSelect = document.getElementById('bank_account');
            const periodSelect = document.getElementById('financial_period_id');
            const startDateInput = document.getElementById('start_date');
            const endDateInput = document.getElementById('end_date');

            if (!bankAccountSelect.value) {
                alert("Please select a Bank Account first.");
                return;
            }
            if (!periodSelect.value && (!startDateInput.value || !endDateInput.value)) {
                alert("Please select a financial period or enter a custom date range.");
                return;
            }

            fetch('bankreport.php?action=list_bank_statement_layouts')
                .then(r => r.json())
                .then(json => {
                    if (!json.success) {
                        document.getElementById('bs-no-layout-error').style.display = 'block';
                        return;
                    }
                    const layouts = json.layouts || [];
                    if (layouts.length === 0) {
                        document.getElementById('bs-no-layout-error').style.display = 'block';
                        return;
                    }
                    if (layouts.length === 1) {
                        openBankStatementPdf(layouts[0]);
                    } else {
                        showBankStatementModal(layouts);
                    }
                })
                .catch(err => {
                    console.error("Error fetching bank statement layouts:", err);
                    alert("Failed to list layouts. See console.");
                });
        });
    }

    function openBankStatementPdf(layoutName) {
        const bankAccountVal = document.getElementById('bank_account').value.trim();
        const periodVal = document.getElementById('financial_period_id').value.trim();
        const sdVal = document.getElementById('start_date').value.trim();
        const edVal = document.getElementById('end_date').value.trim();

        fetch('documents/' + layoutName + '?_=' + Date.now())
            .then(r => r.json())
            .then(fullLayout => {
                fullLayout.dialogData = {
                    bank_account: bankAccountVal,
                    financial_period_id: periodVal,
                    start_date: sdVal,
                    end_date: edVal
                };
                if (!fullLayout.orientation) {
                    fullLayout.orientation = 'P';
                }
                const f = document.createElement('form');
                f.method = 'POST';
                f.action = 'document_display_pdf.php';
                f.target = '_blank';
                const hiddenInp = document.createElement('input');
                hiddenInp.type = 'hidden';
                hiddenInp.name = 'layoutJSON';
                hiddenInp.value = JSON.stringify(fullLayout);
                f.appendChild(hiddenInp);
                document.body.appendChild(f);
                f.submit();
            })
            .catch(err => {
                console.error("Cannot load layout file:", err);
                alert("Error: Failed to load layout JSON for " + layoutName);
            });
    }

    function showBankStatementModal(listOfLayouts) {
        const overlay = document.getElementById('bs-modal-overlay');
        const modalSel = document.getElementById('bs-modal-select');
        const cancelBtn = document.getElementById('bs-modal-cancel');
        const okBtn = document.getElementById('bs-modal-ok');
        const errDiv = document.getElementById('bs-modal-error');

        modalSel.innerHTML = '';
        errDiv.textContent = '';
        errDiv.style.display = 'none';

        listOfLayouts.forEach(lay => {
            const opt = document.createElement('option');
            opt.value = lay;
            opt.textContent = lay;
            modalSel.appendChild(opt);
        });

        overlay.style.display = 'flex';
        cancelBtn.onclick = () => { overlay.style.display = 'none'; };
        okBtn.onclick = () => {
            const chosen = modalSel.value.trim();
            if (!chosen) {
                errDiv.textContent = "Please select a layout.";
                errDiv.style.display = 'block';
                return;
            }
            overlay.style.display = 'none';
            openBankStatementPdf(chosen);
        };
    }
});
</script>
<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>
