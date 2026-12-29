<?php
require_once(__DIR__ . '/../../../components/auth.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'accounts.php');

function getDescendantAccounts(PDO $pdo, string $parentCode): array
{
    $stmt = $pdo->prepare("SELECT * FROM accounts WHERE parent = :p");
    $stmt->execute([':p' => $parentCode]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $all = [];
    foreach ($rows as $r) {
        $all[] = $r;
        $childs = getDescendantAccounts($pdo, $r['code']);
        $all = array_merge($all, $childs);
    }
    return $all;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    if ($_GET['ajax'] === 'bankaccounts') {
        $bankModuleConfig = require_once(MODULES_PATH . 'Bank/config.php');
        $bankParent = $bankModuleConfig['bank_account_parent'] ?? '1130';
        $accounts = getDescendantAccounts($pdo, $bankParent);
        $output = [];
        foreach ($accounts as $acct) {
            $output[] = [
                'id'   => $acct['code'],
                'name' => $acct['name'] . ' (' . $acct['code'] . ')'
            ];
        }
        echo json_encode($output);
        exit;
    }
    elseif ($_GET['ajax'] === 'periods') {
        $financialPeriods = listFinancialPeriods($pdo);
        $output = [];
        foreach ($financialPeriods as $fp) {
            $output[] = [
                'id'         => (string)$fp['id'],
                'name'       => $fp['name'] . ' (' . $fp['start_date'] . ' to ' . $fp['end_date'] . ')',
                'start_date' => $fp['start_date'],
                'end_date'   => $fp['end_date']
            ];
        }
        echo json_encode($output);
        exit;
    }
    echo json_encode(['success' => false, 'message' => 'Unknown AJAX action.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bankAcct   = $_POST['bank_account'] ?? '';
    $fpId       = $_POST['financial_period_id'] ?? '';
    $startDate  = $_POST['start_date']   ?? '';
    $endDate    = $_POST['end_date']     ?? '';
    echo json_encode([
        'success' => true,
        'data' => [
            'bank_account'         => $bankAcct,
            'financial_period_id'  => $fpId,
            'start_date'           => $startDate,
            'end_date'             => $endDate
        ]
    ]);
    exit;
}

echo json_encode(['success'=>false,'message'=>'Invalid request']);
