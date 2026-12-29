<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'journal_entries.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'transactions.php');
$isHtmx = is_htmx_request();

$errors = [];
$success = [];

$userId = $_SESSION['user_id'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('journal_entries.php');
    if (!checkRole(['journal_entries_add'])) {
        $errors[] = 'Access denied. You do not have permission to add journal entries.';
    } else {
        $description = trim($_POST['description']);
        $date = trim($_POST['date']);
        $financialPeriodId = (int)$_POST['financial_period_id'];

        if (empty($description) || empty($date) || empty($financialPeriodId)) {
            $errors[] = 'All fields are required.';
        }

        if (empty($errors)) {
            $journalEntryId = createJournalEntry($pdo, $description, $date, $financialPeriodId, $userId);
            if ($journalEntryId) {
                if ($isHtmx) {
                    header('HX-Redirect: edit_journal_entry.php?id=' . $journalEntryId);
                    header('Content-Type: text/html; charset=utf-8');
                    echo '<div class="success"><p>Journal entry created successfully. Redirecting to add transactions...</p></div>';
                    exit;
                }
                $_SESSION['success_message'] = 'Journal entry created successfully. Please add transactions.';
                header('Location: edit_journal_entry.php?id=' . $journalEntryId);
                exit;
            } else {
                $errors[] = 'Failed to create journal entry. The selected financial period may be closed.';
            }
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');
$allowedDateRanges = getAllowedTransactionDateRanges($pdo);

if (!checkRole(['journal_entries_add'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Access denied. You do not have permission to add journal entries.</p></div>';
        exit;
    }
    $errors[] = 'Access denied. You do not have permission to add journal entries.';
    echo '<h1>Add Journal Entry</h1>';
    if (!empty($errors)) {
        echo '<div class="alert">';
        foreach ($errors as $error) {
            echo '<p>' . htmlspecialchars($error) . '</p>';
        }
        echo '</div>';
    }
    require_once('components/footer.php');
    exit;
}

$isPostError = ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($errors));
$currentDescription = $isPostError ? $description : '';
$currentDate = $isPostError ? $date : date('Y-m-d');
$currentPeriodId = $isPostError ? $financialPeriodId : '';

$financialPeriods = listFinancialPeriods($pdo);
?>
<?php if (!$isHtmx): ?><h1>Add Journal Entry</h1><?php endif; ?>
<?php
if (!empty($errors)) {
    echo '<div class="alert">';
    foreach ($errors as $error) {
        echo '<p>' . htmlspecialchars($error) . '</p>';
    }
    echo '</div>';
}
?>
<div class="form-container">
    <form action="add_journal_entry.php" method="POST" <?php echo $isHtmx ? 'hx-post="add_journal_entry.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <?php
        renderInput('text', 'description', 'Description', $currentDescription, true);
        renderInput('date', 'date', 'Date', $currentDate, true);

        $financialPeriodOptions = [];
        foreach ($financialPeriods as $period) {
            $financialPeriodOptions[$period['id']] = $period['name'] . ' (' . $period['start_date'] . ' - ' . $period['end_date'] . ')';
        }
        renderSelect('financial_period_id', 'Financial Period', $financialPeriodOptions, $currentPeriodId, true);
        ?>
        <div class="button-group">
            <button type="submit">Create Journal Entry</button>
            <?php if (!$isHtmx): ?><a href="journal_entries.php" class="button">Back to Journal Entries</a><?php endif; ?>
        </div>
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var allowedRanges = <?php echo json_encode($allowedDateRanges); ?>;
    function isDateAllowed(dateStr) {
        var test = new Date(dateStr + 'T00:00:00');
        for(var i=0; i<allowedRanges.length; i++){
            var rStart = new Date(allowedRanges[i].start + 'T00:00:00');
            var rEnd   = new Date(allowedRanges[i].end   + 'T00:00:00');
            if(test >= rStart && test <= rEnd){
                return true;
            }
        }
        return false;
    }
    var dateInputs = [
        document.getElementById('date'),
    ].filter(Boolean);

    dateInputs.forEach(function(inp){
        inp.addEventListener('change', function(){
            var val = inp.value;
            if(val && !isDateAllowed(val)){
                alert('That date is not allowed because the financial period or VAT period is closed.');
                inp.value = '';
            }
        });
    });

});
</script>
<?php if (!$isHtmx): ?><?php require_once('components/footer.php'); ?><?php endif; ?>
