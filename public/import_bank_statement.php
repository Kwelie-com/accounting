<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'transactions.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once('components/header.php');
$bankModuleConfig = require_once(MODULES_PATH . 'Bank/config.php');


$bankAccountParent       = $bankModuleConfig['bank_account_parent']       ?? 'B60';
$unallocatedAccountCode  = $bankModuleConfig['unallocated_account_code']  ?? 'M13';

$errors = [];
$success = '';
$skippedDetails = [];

if (!checkRole(['bank_accounts_import'])) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to import bank statements.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Import Bank Statement (OFX)</h1>
    <?php if (!empty($errors)): ?>
        <div class="alert">
            <?php foreach ($errors as $error): ?>
                <p><?php echo nl2br(htmlspecialchars($error)); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php require_once('components/footer.php'); ?>
    <?php
    exit;
}

function parseOFX($filePath) {
    $content = file_get_contents($filePath);
    if ($content === false) {
        return ['error' => 'Failed to read OFX file.'];
    }

    $content = str_replace(["\r\n", "\r"], "\n", $content);
    $transactions = [];

    preg_match_all('/<STMTTRN>(.*?)<\/STMTTRN>/is', $content, $matches, PREG_SET_ORDER);
    if (empty($matches)) {
        return ['error' => 'No transactions found in OFX file.'];
    }

    foreach ($matches as $match) {
        $trnBlock = $match[1];
        $datePosted = '';
        $amount = '';
        $name = '';
        $memo = '';

        if (preg_match('/<DTPOSTED>([^<]+)/i', $trnBlock, $m)) {
            $rawDate = trim($m[1]);
            $datePosted = substr($rawDate, 0, 8);
            $datePosted = substr($datePosted, 0, 4) . '-' . substr($datePosted, 4, 2) . '-' . substr($datePosted, 6, 2);
        }

        if (preg_match('/<TRNAMT>([^<]+)/i', $trnBlock, $m)) {
            $amount = floatval(trim($m[1]));
        }

        if (preg_match('/<NAME>([^<]+)/i', $trnBlock, $m)) {
            $name = trim($m[1]);
        }

        if (preg_match('/<MEMO>([^<]+)/i', $trnBlock, $m)) {
            $memo = trim($m[1]);
        }

        $description = $memo ?: $name;
        if (!$description) {
            $description = 'Bank Transaction';
        }

        if ($datePosted && $amount !== '') {
            $transactions[] = [
                'Date'        => $datePosted,
                'Amount'      => $amount,
                'Description' => $description,
                'Balance'     => 0
            ];
        }
    }

    if (empty($transactions)) {
        return ['error' => 'No valid transactions found in OFX.'];
    }

    return $transactions;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_FILES['bank_statement']) && $_FILES['bank_statement']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath   = $_FILES['bank_statement']['tmp_name'];
        $fileName      = $_FILES['bank_statement']['name'];
        $fileNameCmps  = explode(".", $fileName);
        $fileExtension = strtolower(end($fileNameCmps));

        if ($fileExtension !== 'ofx') {
            $errors[] = "Invalid file type. Please upload an OFX file.";
        } else {
            $result = parseOFX($fileTmpPath);
            if (isset($result['error'])) {
                $errors[] = $result['error'];
            } else {
                $dataRows  = $result;
                $imported  = 0;
                $skipped   = 0;

                $bankAccountCode = trim($_POST['bank_account']);
                $bankAccount     = getAccount($pdo, $bankAccountCode);
                if (!$bankAccount) {
                    $errors[] = "Invalid bank account selected.";
                } else {
                    $unallocatedAccount = getAccount($pdo, $unallocatedAccountCode);
                    if (!$unallocatedAccount) {
                        $errors[] = "Unallocated Account [{$unallocatedAccountCode}] not found.";
                    } else {
$stmt = $pdo->prepare("SELECT id FROM modules WHERE path = 'Bank'");
$stmt->execute();
$bankModule = $stmt->fetch(PDO::FETCH_ASSOC);
$bankModuleId = $bankModule['id'] ?? 0;

                        if (empty($errors)) {
                            $useDateRange = isset($_POST['use_date_range']);
                            $startDate    = $_POST['start_date'] ?? '';
                            $endDate      = $_POST['end_date']   ?? '';

                            if ($useDateRange) {
                                if (empty($startDate) || empty($endDate)) {
                                    $errors[] = "Please provide both start and end dates if 'Select Date Range' is checked.";
                                } elseif ($startDate > $endDate) {
                                    $errors[] = "Start date cannot be after end date.";
                                }
                            }

                            if (empty($errors)) {
                                foreach ($dataRows as $row) {
                                    $transactionDate = $row['Date'];
                                    $amountValue     = (float)$row['Amount'];
                                    $description     = $row['Description'];

                                    if ($useDateRange) {
                                        if ($transactionDate < $startDate || $transactionDate > $endDate) {
                                            $skipped++;
                                            $skippedDetails[] = [
                                                'Date'        => $row['Date'],
                                                'Amount'      => $row['Amount'],
                                                'Description' => $description,
                                                'Reason'      => "Transaction date not in [{$startDate} - {$endDate}]"
                                            ];
                                            continue;
                                        }
                                    }

                                    $isDebit     = ($amountValue < 0);
                                    $amountValue = abs($amountValue);

                                    $financialPeriodId = getFinancialPeriodIdByDate($pdo, $transactionDate);
                                    if (!$financialPeriodId) {
                                        $skipped++;
                                        $skippedDetails[] = [
                                            'Date'        => $row['Date'],
                                            'Amount'      => $row['Amount'],
                                            'Description' => $description,
                                            'Reason'      => "No financial period found for date $transactionDate."
                                        ];
                                        continue;
                                    }

                                    $journalEntryId = 0;

                                    if (!canPostToPeriod($pdo, $financialPeriodId)) {
                                        $skipped++;
                                        $skippedDetails[] = [
                                            'Date'        => $row['Date'],
                                            'Amount'      => $row['Amount'],
                                            'Description' => $description,
                                            'Reason'      => "Financial period for $transactionDate is closed."
                                        ];
                                        continue;
                                    }

                                    $debitAccount  = $isDebit ? $unallocatedAccountCode : $bankAccountCode;
                                    $creditAccount = $isDebit ? $bankAccountCode : $unallocatedAccountCode;

                                    $transactionId = createTransaction(
                                        $pdo,
                                        $journalEntryId,
                                        $debitAccount,
                                        $creditAccount,
                                        $amountValue,
                                        $description,
                                        $transactionDate,
                                        $financialPeriodId,
                                        $_SESSION['user_id']
                                    );

                                    if ($transactionId) {
                                        $stmt = $pdo->prepare("UPDATE transactions SET module_id = :module_id WHERE id = :id");
                                        $stmt->execute([
                                            ':module_id' => $bankModuleId,
                                            ':id'        => $transactionId
                                        ]);
                                        $imported++;
                                    } else {
                                        $realReason = $_SESSION['transaction_error'] ?? 'Failed to create transaction.';
                                        unset($_SESSION['transaction_error']);
                                        $skipped++;
                                        $skippedDetails[] = [
                                            'Date'        => $row['Date'],
                                            'Amount'      => $row['Amount'],
                                            'Description' => $description,
                                            'Reason'      => $realReason
                                        ];
                                    }
                                }

                                $success = "Import completed. $imported transactions were imported.\n$skipped transactions were skipped.";
                            }
                        }
                    }
                }
            }
        }
    } else {
        $errors[] = "No file uploaded or there was an upload error.";
    }
}

$bankAccounts = listAccounts($pdo, ['parent' => $bankAccountParent]);
?>
<h1>Import Bank Statement (OFX)</h1>
<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?>
        <p><?php echo nl2br(htmlspecialchars($error)); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="success">
    <p><?php echo nl2br(htmlspecialchars($success)); ?></p>
    <a href="import_bank_statement.php" class="button">Import Another Statement</a>
    <a href="manage_bank_accounts.php" class="button">Back to Manage Bank Accounts</a>
    <a href="reconcile_transactions.php" class="button">Reconcile Transactions</a>
</div>

<?php if (!empty($skippedDetails)): ?>
    <div class="alert" style="color: #000;">
        <h2>Skipped Transactions Details</h2>
        <div class="table-scroll">
        <table style="color: #000;">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Amount</th>
                    <th>Description</th>
                    <th>Reason</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($skippedDetails as $detail): ?>
                <tr>
                    <td><?php echo htmlspecialchars($detail['Date']); ?></td>
                    <td><?php echo htmlspecialchars($detail['Amount']); ?></td>
                    <td><?php echo htmlspecialchars($detail['Description']); ?></td>
                    <td><?php echo htmlspecialchars($detail['Reason']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
<?php endif; ?>

<?php else: ?>
<div class="form-container">
    <form action="import_bank_statement.php" method="POST" enctype="multipart/form-data">
        <label for="bank_account">Select Bank Account:</label>
        <select id="bank_account" name="bank_account" required>
            <option value="">Select Bank Account</option>
            <?php foreach ($bankAccounts as $account): ?>
                <option value="<?php echo htmlspecialchars($account['code']); ?>">
                    <?php echo htmlspecialchars($account['name']); ?> (<?php echo htmlspecialchars($account['code']); ?>)
                </option>
            <?php endforeach; ?>
        </select>

        <label for="bank_statement">Select OFX File:</label>
        <input type="file" id="bank_statement" name="bank_statement" accept=".ofx" required>

        <div style="margin-top: 10px;">
            <label>
                <input type="checkbox" name="use_date_range" id="use_date_range" value="1">
                Select Date Range
            </label>
        </div>
        <div style="margin-left: 20px;">
            <label for="start_date">Start Date:</label>
            <input type="date" name="start_date" id="start_date">

            <label for="end_date">End Date:</label>
            <input type="date" name="end_date" id="end_date">
        </div>

        <div class="button-group" style="margin-top: 15px;">
            <button type="submit">Import Bank Statement</button>
            <a href="manage_bank_accounts.php" class="button">Back</a>
        </div>
    </form>
</div>
<?php endif; ?>

<?php require_once('components/footer.php'); ?>
