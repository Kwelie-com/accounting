<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'financial_reports.php');
require_once(CORE_PATH . 'financial_periods.php');

if (isset($_GET['action']) && $_GET['action'] === 'list_tb_layouts') {
    header('Content-Type: application/json; charset=utf-8');

    $layoutsDir = __DIR__ . '/documents';
    $tbLayouts = findTrialBalanceLayouts($layoutsDir);

    if (count($tbLayouts) === 0) {
        echo json_encode(['success' => false, 'message' => 'No TB layouts']);
        exit;
    }
    echo json_encode(['success' => true, 'layouts' => $tbLayouts]);
    exit;
}

$errors = [];

$isHtmx = is_htmx_request();
if ($isHtmx) { unset($_SESSION['flash_message'], $_SESSION['error_message']); }
if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');

if (!checkRole(['trial_balance'])) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    ?>
    <?php if (!$isHtmx): ?>
    <h1>Trial Balance</h1>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
        <div class="alert">
            <?php foreach ($errors as $error): ?>
                <p><?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (!$isHtmx) require_once('components/footer.php'); ?>
    <?php
    exit;
}

function buildAccountTree(array $accounts): array
{
    $tree = [];
    $references = [];

    foreach ($accounts as &$account) {
        $account['children'] = [];
        $references[$account['code']] = &$account;
    }
    unset($account);

    foreach ($accounts as &$account) {
        if ($account['parent'] && isset($references[$account['parent']])) {
            $references[$account['parent']]['children'][] = &$account;
        } else {
            $tree[] = &$account;
        }
    }
    unset($account);

    return $tree;
}


function tb_has_value_descendant(array $account): bool {
    foreach ($account['children'] ?? [] as $child) {
        $childIsZero = (abs((float)($child['balance_debit'] ?? 0)) < 0.00001)
            && (abs((float)($child['balance_credit'] ?? 0)) < 0.00001);
        if (!$childIsZero) return true;
        if (tb_has_value_descendant($child)) return true;
    }
    return false;
}

function renderAccountRows(array $tree, $depth = 0, $view = 'advanced', $showParents = true){
    foreach ($tree as $account) {
        $rowClass = '';
        switch (strtoupper($account['account_type'])) {
            case 'ASSET':
                $rowClass = 'account-asset';
                break;
            case 'LIABILITY':
                $rowClass = 'account-liability';
                break;
            case 'EQUITY':
                $rowClass = 'account-equity';
                break;
            case 'REVENUE':
            case 'INCOME':
                $rowClass = 'account-revenue';
                break;
            case 'EXPENSE':
                $rowClass = 'account-expense';
                break;
            default:
                $rowClass = '';
        }

        $isZero = (abs((float)($account['balance_debit'] ?? 0)) < 0.00001)
            && (abs((float)($account['balance_credit'] ?? 0)) < 0.00001);
        if ($isZero) {
            $keepAsParent = $showParents && tb_has_value_descendant($account);
            if (!$keepAsParent) {
                $rowClass .= ($rowClass !== '' ? ' ' : '') . 'tb-zero-row';
            }
        }

        echo '<tr class="' . htmlspecialchars($rowClass) . '">';
        echo '<td>' . htmlspecialchars(ucfirst(strtolower($account['account_type']))) . '</td>';
        echo '<td>' . htmlspecialchars($account['code']) . '</td>';
        $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $depth);
        echo '<td>' . $indent . htmlspecialchars($account['name']) . '</td>';
        if ($view === 'simple') {
            echo '<td>' . number_format((float)($account['balance_debit'] ?? 0), 2) . '</td>';
            echo '<td>' . number_format((float)($account['balance_credit'] ?? 0), 2) . '</td>';
        } else {
            echo '<td>' . number_format((float)($account['bf_debit'] ?? 0), 2) . '</td>';
            echo '<td>' . number_format((float)($account['bf_credit'] ?? 0), 2) . '</td>';
            echo '<td>' . number_format($account['total_debit'], 2) . '</td>';
            echo '<td>' . number_format($account['total_credit'], 2) . '</td>';
            echo '<td>' . number_format((float)($account['closing_debit'] ?? 0), 2) . '</td>';
            echo '<td>' . number_format((float)($account['closing_credit'] ?? 0), 2) . '</td>';
        }
        echo '</tr>';

        if (!empty($account['children'])) {
            renderAccountRows($account['children'], $depth + 1, $view, $showParents);
        }
    }
}

function findTrialBalanceLayouts($dir) {
    $results = [];
    if (!is_dir($dir)) {
        return $results;
    }
    $files = scandir($dir);
    foreach ($files as $f) {
        if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'layout') {
            $fullPath = $dir . '/' . $f;
            $json = @json_decode(file_get_contents($fullPath), true);
            if (is_array($json) && isset($json['type']) && $json['type'] === 'trialbalance') {
                $results[] = $f;
            }
        }
    }
    return $results;
}

$financialPeriods = listFinancialPeriods($pdo);
$selectedPeriodId = '';
$startDate = '';
$endDate = '';
$trialBalance = [];
$rollup = 1;
$showParents = 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_GET['action'])) {
    if (isset($_POST['financial_period_id']) && !empty($_POST['financial_period_id'])) {
        $selectedPeriodId = (int)$_POST['financial_period_id'];
        $period = getFinancialPeriod($pdo, $selectedPeriodId);
        if ($period) {
            $startDate = $period['start_date'];
            $endDate = $period['end_date'];
        } else {
            $errors[] = 'Selected financial period not found.';
        }
    } else {
        $startDate = trim($_POST['start_date']);
        $endDate = trim($_POST['end_date']);
        if (empty($startDate) || empty($endDate)) {
            $errors[] = 'Please provide both start date and end date.';
        } elseif ($startDate > $endDate) {
            $errors[] = 'Start date cannot be after end date.';
        }
    }

    if (empty($errors)) {
        $rollup = (isset($_POST['rollup']) && $_POST['rollup'] === '0') ? 0 : 1;
        $showParents = (isset($_POST['show_parents']) && $_POST['show_parents'] === '0') ? 0 : 1;
        $trialBalance = calculateTrialBalanceForDateRange($pdo, $startDate, $endDate);
        if ($rollup) {
            $trialBalance = tb_rollup_control_accounts($trialBalance);
        }
        if (empty($trialBalance)) {
            $errors[] = 'No transactions found for the selected period.';
        }
    }
}

?>
<?php if (!$isHtmx): ?>
<!DOCTYPE html>
<html>
<head>
    <title>Trial Balance</title>
    <link rel="stylesheet" href="css/layout.css?v=<?php echo filemtime(__DIR__ . '/css/layout.css'); ?>">
    <link rel="stylesheet" href="css/theme.css?v=<?php echo filemtime(__DIR__ . '/css/theme.css'); ?>">
    <style>
        .tb-zero-row { display: none; }
        .tb-show-zeros .tb-zero-row { display: table-row; }
    </style>
</head>
<body>
<h1>Trial Balance</h1>

<div id="tb-no-layouts-error" class="alert" style="display:none;">
  <p>No saved layout data found for trialbalance.
     <a href="document_editor.php">Create layout here</a>.
  </p>
</div>

<div class="form-container">
    <form action="trialbalance.php" method="POST"
          hx-post="trialbalance.php" hx-target="#report-output" hx-swap="innerHTML" hx-select="#report-output">
        <h2>Select Financial Period or Date Range</h2>
        <label for="financial_period_id">Financial Period:</label>
        <select id="financial_period_id" name="financial_period_id">
            <option value="">-- Custom Date Range --</option>
            <?php foreach ($financialPeriods as $period): ?>
                <option value="<?php echo htmlspecialchars($period['id']); ?>" <?php echo ($selectedPeriodId == $period['id']) ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($period['name'] . ' (' . $period['start_date'] . ' to ' . $period['end_date'] . ')'); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <p>Or enter a custom date range:</p>
        <label for="start_date">Start Date:</label>
        <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>">

        <label for="end_date">End Date:</label>
        <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>">

        <input type="hidden" id="tb-rollup-field" name="rollup" value="<?php echo (int)$rollup; ?>">
        <input type="hidden" id="tb-showparents-field" name="show_parents" value="<?php echo (int)$showParents; ?>">

        <div class="button-group" style="margin-top:10px;">
            <button type="submit">Generate Trial Balance</button>

            <button type="button"
                    name="generate_pdf"
                    id="generate_pdf_button"
                    class="button-pdf">
                Generate Trial Balance PDF
            </button>
        </div>
    </form>
</div>
<?php endif; ?>

<div id="report-output">
<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!empty($trialBalance)): ?>
    <h2>Trial Balance Report from <?php echo htmlspecialchars($startDate); ?> to <?php echo htmlspecialchars($endDate); ?></h2>
    <?php
    $accountTree = buildAccountTree($trialBalance);
    $totalBfDebit = 0; $totalBfCredit = 0;
    $totalDebit = 0; $totalCredit = 0;
    $totalClosingDebit = 0; $totalClosingCredit = 0;
    $totalBalanceDebit = 0; $totalBalanceCredit = 0;
    foreach ($trialBalance as $acc) {
        $totalBfDebit      += (float)($acc['bf_debit'] ?? 0);
        $totalBfCredit     += (float)($acc['bf_credit'] ?? 0);
        $totalDebit        += $acc['total_debit'];
        $totalCredit       += $acc['total_credit'];
        $totalClosingDebit += (float)($acc['closing_debit'] ?? 0);
        $totalClosingCredit+= (float)($acc['closing_credit'] ?? 0);
        $totalBalanceDebit  += (float)($acc['balance_debit'] ?? 0);
        $totalBalanceCredit += (float)($acc['balance_credit'] ?? 0);
    }
    ?>
    <div class="tb-view-controls">
        <button type="button" id="tb-view-toggle" class="button-sm">Show Advanced View</button>
        <button type="button" id="tb-zero-toggle" class="button-sm">Show zero balances</button>
        <button type="button" id="tb-rollup-toggle" class="button-sm"><?php echo $rollup ? 'Show client/supplier detail' : 'Compile to AR/AP'; ?></button>
        <button type="button" id="tb-parents-toggle" class="button-sm"><?php echo $showParents ? 'Hide parent accounts' : 'Show parent accounts'; ?></button>
    </div>
    <div class="table-scroll" id="tb-simple-view">
    <table>
        <thead>
            <tr>
                <th>Account Type</th>
                <th>Code</th>
                <th>Name</th>
                <th>Debit</th>
                <th>Credit</th>
            </tr>
        </thead>
        <tbody>
            <?php renderAccountRows($accountTree, 0, 'simple', (bool)$showParents); ?>
        </tbody>
        <tfoot>
            <tr class="subtotal">
                <td colspan="3">Total</td>
                <td><?php echo number_format($totalBalanceDebit, 2); ?></td>
                <td><?php echo number_format($totalBalanceCredit, 2); ?></td>
            </tr>
        </tfoot>
    </table>
    </div>
    <div class="table-scroll" id="tb-advanced-view" style="display:none;">
    <table>
        <thead>
            <tr>
                <th>Account Type</th>
                <th>Code</th>
                <th>Name</th>
                <th>B/F Debit</th>
                <th>B/F Credit</th>
                <th>Total Debit</th>
                <th>Total Credit</th>
                <th>Closing Debit</th>
                <th>Closing Credit</th>
            </tr>
        </thead>
        <tbody>
            <?php renderAccountRows($accountTree, 0, 'advanced', (bool)$showParents); ?>
        </tbody>
        <tfoot>
            <tr class="subtotal">
                <td colspan="3">Total</td>
                <td><?php echo number_format($totalBfDebit, 2); ?></td>
                <td><?php echo number_format($totalBfCredit, 2); ?></td>
                <td><?php echo number_format($totalDebit, 2); ?></td>
                <td><?php echo number_format($totalCredit, 2); ?></td>
                <td><?php echo number_format($totalClosingDebit, 2); ?></td>
                <td><?php echo number_format($totalClosingCredit, 2); ?></td>
            </tr>
        </tfoot>
    </table>
    </div>
<?php endif; ?>
</div>

<?php if (!$isHtmx): ?>
<div id="tb-modal-overlay" style="
    position: fixed;
    top:0; left:0;
    width:100%; height:100%;
    background: rgba(0,0,0,0.5);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 9999;">
  <div id="tb-modal-content" style="
      background: #fff;
      padding: 20px;
      border-radius: 4px;
      min-width: 300px;">
    <h2>Select a Trial Balance Layout</h2>
    <div id="tb-modal-error" class="modal-error" style="display:none;"></div>
    <label for="tb-modal-select">Layouts:</label>
    <select id="tb-modal-select" style="width:100%; margin-bottom:15px;"></select>
    <div style="text-align:right;">
      <button id="tb-modal-cancel" style="margin-right:10px;">Cancel</button>
      <button id="tb-modal-ok" class="button-pdf ok">OK</button>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function(){

  document.addEventListener('click', function(e){
    if (e.target.id !== 'tb-view-toggle') return;
    var simple = document.getElementById('tb-simple-view');
    var advanced = document.getElementById('tb-advanced-view');
    if (!simple || !advanced) return;
    if (simple.style.display === 'none') {
      simple.style.display = '';
      advanced.style.display = 'none';
      e.target.textContent = 'Show Advanced View';
    } else {
      simple.style.display = 'none';
      advanced.style.display = '';
      e.target.textContent = 'Show Simple View';
    }
  });

  document.addEventListener('click', function(e){
    if (e.target.id !== 'tb-zero-toggle') return;
    var out = document.getElementById('report-output');
    if (!out) return;
    if (out.classList.contains('tb-show-zeros')) {
      out.classList.remove('tb-show-zeros');
      e.target.textContent = 'Show zero balances';
    } else {
      out.classList.add('tb-show-zeros');
      e.target.textContent = 'Hide zero balances';
    }
  });

  document.addEventListener('click', function(e){
    if (e.target.id !== 'tb-rollup-toggle') return;
    var field = document.getElementById('tb-rollup-field');
    if (!field) return;
    var form = field.closest('form');
    if (!form) return;
    field.value = (field.value === '1') ? '0' : '1';
    form.requestSubmit();
  });

  document.addEventListener('click', function(e){
    if (e.target.id !== 'tb-parents-toggle') return;
    var field = document.getElementById('tb-showparents-field');
    if (!field) return;
    var form = field.closest('form');
    if (!form) return;
    field.value = (field.value === '1') ? '0' : '1';
    form.requestSubmit();
  });

  const pdfBtn = document.getElementById('generate_pdf_button');
  if(pdfBtn){
    pdfBtn.addEventListener('click', function(e){
      e.preventDefault();

      const periodSel = document.getElementById('financial_period_id');
      const sd = document.getElementById('start_date').value.trim();
      const ed = document.getElementById('end_date').value.trim();
      if(!periodSel.value && (!sd || !ed)){
        alert("Please provide both start date and end date, or select a financial period.");
        return;
      }
      if(sd && ed && sd > ed){
        alert("Start date cannot be after end date.");
        return;
      }

      fetch('trialbalance.php?action=list_tb_layouts')
        .then(r=>r.json())
        .then(resp=>{
          if(!resp.success){
            const noLayoutDiv = document.getElementById('tb-no-layouts-error');
            if(noLayoutDiv){
              noLayoutDiv.style.display = 'block';
            }
            return;
          }
          const layouts = resp.layouts || [];
          if(layouts.length===0){
            const noLayoutDiv = document.getElementById('tb-no-layouts-error');
            if(noLayoutDiv){
              noLayoutDiv.style.display = 'block';
            }
            return;
          }
          if(layouts.length===1){
            openPdfInNewTab(layouts[0]);
          } else {
            showLayoutModal(layouts);
          }
        })
        .catch(err=>{
          console.error("Error listing TB layouts:", err);
          alert("Failed to list TB layouts. See console for details.");
        });
    });
  }

  function openPdfInNewTab(layoutName){
    const pSel = document.getElementById('financial_period_id').value.trim();
    const sd = document.getElementById('start_date').value.trim();
    const ed = document.getElementById('end_date').value.trim();

    fetch('documents/' + layoutName + '?_=' + Date.now())
      .then(r => r.json())
      .then(fullLayout => {
        fullLayout.dialogData = {
          financial_period_id: pSel,
          start_date: sd,
          end_date: ed
        };

        const f = document.createElement('form');
        f.method = 'POST';
        f.action = 'document_display_pdf.php';
        f.target = '_blank';

        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = 'layoutJSON';
        inp.value = JSON.stringify(fullLayout);
        f.appendChild(inp);

        document.body.appendChild(f);
        f.submit();

      })
      .catch(err => {
        console.error("Cannot load layout file:", err);
        alert("Error: Failed to load layout JSON for " + layoutName);
      });
  }

  function showLayoutModal(listOfLayouts){
    const overlay = document.getElementById('tb-modal-overlay');
    const select = document.getElementById('tb-modal-select');
    const cancelBtn = document.getElementById('tb-modal-cancel');
    const okBtn = document.getElementById('tb-modal-ok');
    const errDiv = document.getElementById('tb-modal-error');

    select.innerHTML = '';
    errDiv.style.display='none';
    errDiv.textContent='';

    listOfLayouts.forEach(lay=>{
      const opt=document.createElement('option');
      opt.value=lay;
      opt.textContent=lay;
      select.appendChild(opt);
    });

    overlay.style.display='flex';

    cancelBtn.onclick=function(){
      overlay.style.display='none';
    };
    okBtn.onclick=function(){
      const chosen = select.value;
      if(!chosen){
        errDiv.style.display='block';
        errDiv.textContent="Please select a layout.";
        return;
      }
      overlay.style.display='none';
      openPdfInNewTab(chosen);
    };
  }
});
</script>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>
<?php endif; ?>
