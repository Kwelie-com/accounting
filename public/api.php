<?php

require_once __DIR__ . '/../private/core/api_auth.php';

require_once CORE_PATH . 'accounts.php';
require_once CORE_PATH . 'financial_reports.php';
require_once CORE_PATH . 'journal_entries.php';
require_once CORE_PATH . 'transactions.php';
require_once CORE_PATH . 'financial_periods.php';
require_once CORE_PATH . 'vat_periods.php';
require_once CORE_PATH . 'vat_rates.php';
require_once CORE_PATH . 'webhooks.php';


function api_method(): string {
    return strtoupper(trim((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')));
}

function api_path(): string {
    $path = '';
    if (isset($_GET['path'])) {
        $path = (string)$_GET['path'];
    } elseif (isset($_SERVER['PATH_INFO'])) {
        $path = (string)$_SERVER['PATH_INFO'];
    }
    return trim($path, '/');
}

function api_parse_body(): array {
    if (isset($GLOBALS['api_test_input'])) {
        $raw = (string)$GLOBALS['api_test_input'];
    } else {
        $raw = (string)@file_get_contents('php://input');
    }
    if ($raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

$API_ROUTES = [
    ['GET',    '#^accounts$#',                 'accounts:read',  'accounts',      'api_accounts_list'],
    ['POST',   '#^accounts$#',                 'accounts:write', 'accounts',      'api_accounts_create'],
    ['GET',    '#^accounts/([^/]+)/balance$#', 'accounts:read',  'accounts',      'api_accounts_balance'],
    ['GET',    '#^accounts/([^/]+)$#',         'accounts:read',  'accounts',      'api_accounts_get'],
    ['PUT',    '#^accounts/([^/]+)$#',         'accounts:write', 'accounts',      'api_accounts_update'],
    ['DELETE', '#^accounts/([^/]+)$#',         'accounts:write', 'accounts',      'api_accounts_delete'],
    ['GET',    '#^reports/trial-balance$#',         'reports:read', 'trial_balance',      'api_reports_trial_balance'],
    ['GET',    '#^reports/trial-balance-range$#',  'reports:read', 'trial_balance',      'api_reports_trial_balance_range'],
    ['GET',    '#^reports/income-statement$#',      'reports:read', 'income_statement',  'api_reports_income_statement'],
    ['GET',    '#^reports/balance-sheet$#',         'reports:read', 'balance_sheet',     'api_reports_balance_sheet'],
    ['GET',    '#^reports/cash-flow$#',             'reports:read', 'cash_flow_statement','api_reports_cash_flow'],
    ['GET',    '#^reports/vat$#',                   'reports:read', 'vat_report',         'api_reports_vat'],
    ['GET',    '#^journal-entries$#',               'journal:read',     'journal_entries', 'api_journal_list'],
    ['POST',   '#^journal-entries$#',               'journal:write',    'journal_entries', 'api_journal_create'],
    ['GET',    '#^journal-entries/(\d+)$#',         'journal:read',     'journal_entries', 'api_journal_get'],
    ['PUT',    '#^journal-entries/(\d+)$#',         'journal:write',    'journal_entries', 'api_journal_update'],
    ['DELETE', '#^journal-entries/(\d+)$#',         'journal:write',    'journal_entries', 'api_journal_delete'],
    ['GET',    '#^transactions$#',                  'transactions:read',  'transactions', 'api_transactions_list'],
    ['POST',   '#^transactions$#',                  'transactions:write', 'transactions', 'api_transactions_create'],
    ['GET',    '#^transactions/(\d+)$#',             'transactions:read',  'transactions', 'api_transactions_get'],
    ['PUT',    '#^transactions/(\d+)$#',             'transactions:write', 'transactions', 'api_transactions_update'],
    ['DELETE', '#^transactions/(\d+)$#',             'transactions:write', 'transactions', 'api_transactions_delete'],
    ['GET',    '#^financial-periods$#',             'periods:read',  'financial_period', 'api_periods_list'],
    ['POST',   '#^financial-periods$#',             'periods:write', 'financial_period', 'api_periods_create'],
    ['GET',    '#^financial-periods/(\d+)$#',       'periods:read',  'financial_period', 'api_periods_get'],
    ['PUT',    '#^financial-periods/(\d+)$#',       'periods:write', 'financial_period', 'api_periods_update'],
    ['POST',   '#^financial-periods/(\d+)/close$#', 'periods:write', 'financial_period', 'api_periods_close'],
    ['POST',   '#^financial-periods/(\d+)/reopen$#','periods:write', 'financial_period', 'api_periods_reopen'],
    ['GET',    '#^vat-periods$#',               'vat:read',  'vat_period', 'api_vat_periods_list'],
    ['POST',   '#^vat-periods$#',               'vat:write', 'vat_period', 'api_vat_periods_create'],
    ['GET',    '#^vat-periods/(\d+)$#',         'vat:read',  'vat_period', 'api_vat_periods_get'],
    ['PUT',    '#^vat-periods/(\d+)$#',         'vat:write', 'vat_period', 'api_vat_periods_update'],
    ['POST',   '#^vat-periods/(\d+)/close$#',   'vat:write', 'vat_period', 'api_vat_periods_close'],
    ['POST',   '#^vat-periods/(\d+)/reopen$#',  'vat:write', 'vat_period', 'api_vat_periods_reopen'],
    ['GET',    '#^vat-rates$#',               'vat:read',  'vat_rates', 'api_vat_rates_list'],
    ['POST',   '#^vat-rates$#',               'vat:write', 'vat_rates', 'api_vat_rates_create'],
    ['GET',    '#^vat-rates/(\d+)$#',         'vat:read',  'vat_rates', 'api_vat_rates_get'],
    ['PUT',    '#^vat-rates/(\d+)$#',         'vat:write', 'vat_rates', 'api_vat_rates_update'],
    ['DELETE', '#^vat-rates/(\d+)$#',         'vat:write', 'vat_rates', 'api_vat_rates_delete'],
    ['POST',   '#^vat-rates/(\d+)/default$#',  'vat:write', 'vat_rates', 'api_vat_rates_default'],
    ['GET',  '#^modules/actions$#',           'modules:read', '', 'api_modules_list_actions'],
    ['POST', '#^modules/actions/([^/]+)$#',   '',             '', 'api_modules_call_action'],
];


function api_accounts_list($pdo, array $m, $body, int $userId): void {
    $filters = [];
    if (isset($_GET['account_type']) && $_GET['account_type'] !== '') {
        $filters['account_type'] = (string)$_GET['account_type'];
    }
    if (isset($_GET['parent']) && $_GET['parent'] !== '') {
        $filters['parent'] = (string)$_GET['parent'];
    }
    if (isset($_GET['is_system']) && $_GET['is_system'] !== '') {
        $filters['is_system'] = $_GET['is_system'];
    }
    $rows = listAccounts($pdo, $filters);
    api_send(200, ['success' => true, 'message' => 'Accounts retrieved.', 'data' => $rows]);
}

function api_accounts_create($pdo, array $m, $body, int $userId): void {
    $code = trim((string)($body['code'] ?? ''));
    $name = trim((string)($body['name'] ?? ''));
    $type = trim((string)($body['type'] ?? $body['account_type'] ?? ''));
    if ($code === '' || $name === '' || $type === '') {
        api_send(400, ['success' => false, 'message' => 'code, name, and type are required.', 'data' => null]);
        return;
    }
    $description = (string)($body['description'] ?? '');
    $parent = (isset($body['parent']) && $body['parent'] !== '') ? (string)$body['parent'] : null;
    $ok = createAccount($pdo, $code, $name, $type, $userId, $description, $parent, false);
    if ($ok) {
        api_send(201, ['success' => true, 'message' => 'Account created.', 'data' => ['code' => $code]]);
    } else {
        api_send(400, ['success' => false, 'message' => 'Failed to create account (code may already exist or type is invalid).', 'data' => null]);
    }
}

function api_accounts_get($pdo, array $m, $body, int $userId): void {
    $code = (string)$m[1];
    $account = getAccount($pdo, $code);
    if (empty($account)) {
        api_send(404, ['success' => false, 'message' => 'Account not found.', 'data' => null]);
        return;
    }
    api_send(200, ['success' => true, 'message' => 'Account retrieved.', 'data' => $account]);
}

function api_accounts_update($pdo, array $m, $body, int $userId): void {
    $code = (string)$m[1];
    if (empty(getAccount($pdo, $code))) {
        api_send(404, ['success' => false, 'message' => 'Account not found.', 'data' => null]);
        return;
    }
    $name = trim((string)($body['name'] ?? ''));
    if ($name === '') {
        api_send(400, ['success' => false, 'message' => 'name is required.', 'data' => null]);
        return;
    }
    $description = (string)($body['description'] ?? '');
    $ok = updateAccount($pdo, $code, $name, $description, $userId);
    if ($ok) {
        api_send(200, ['success' => true, 'message' => 'Account updated.', 'data' => ['code' => $code]]);
    } else {
        api_send(400, ['success' => false, 'message' => 'Failed to update account.', 'data' => null]);
    }
}

function api_accounts_delete($pdo, array $m, $body, int $userId): void {
    $code = (string)$m[1];
    if (empty(getAccount($pdo, $code))) {
        api_send(404, ['success' => false, 'message' => 'Account not found.', 'data' => null]);
        return;
    }
    $ok = deleteAccount($pdo, $code, $userId);
    if ($ok) {
        api_send(200, ['success' => true, 'message' => 'Account deleted.', 'data' => ['code' => $code]]);
    } else {
        api_send(409, ['success' => false, 'message' => 'Cannot delete account: non-zero balance or blocked by a module.', 'data' => null]);
    }
}

function api_accounts_balance($pdo, array $m, $body, int $userId): void {
    $code = (string)$m[1];
    if (empty(getAccount($pdo, $code))) {
        api_send(404, ['success' => false, 'message' => 'Account not found.', 'data' => null]);
        return;
    }
    $balance = calculateAccountBalance($pdo, $code);
    api_send(200, ['success' => true, 'message' => 'Account balance.', 'data' => ['code' => $code, 'balance' => (float)$balance]]);
}


function api_reports_trial_balance($pdo, array $m, $body, int $userId): void {
    $rows = calculateTrialBalance($pdo);
    api_send(200, ['success' => true, 'message' => 'Trial balance generated.', 'data' => $rows]);
}


function api_emit_array_result(array $r, int $okStatus = 200, int $failStatus = 400): void {
    $ok = !empty($r['success']);
    api_send(
        $ok ? $okStatus : $failStatus,
        ['success' => $ok, 'message' => (string)($r['message'] ?? ($ok ? 'OK' : 'Operation failed.')), 'data' => $ok ? $r : null]
    );
}

function api_emit_bool(bool $ok, string $okMsg, string $failMsg, int $failStatus = 400): void {
    api_send($ok ? 200 : $failStatus, ['success' => $ok, 'message' => $ok ? $okMsg : $failMsg, 'data' => null]);
}


function api_reports_trial_balance_range($pdo, array $m, $body, int $userId): void {
    $start = (string)($_GET['start'] ?? '');
    $end = (string)($_GET['end'] ?? '');
    if ($start === '' || $end === '') {
        api_send(400, ['success' => false, 'message' => 'start and end query parameters are required (YYYY-MM-DD).', 'data' => null]);
        return;
    }
    $rows = calculateTrialBalanceForDateRange($pdo, $start, $end);
    api_send(200, ['success' => true, 'message' => 'Trial balance (range) generated.', 'data' => $rows]);
}

function api_reports_income_statement($pdo, array $m, $body, int $userId): void {
    $start = (string)($_GET['start'] ?? '');
    $end = (string)($_GET['end'] ?? '');
    if ($start === '' || $end === '') {
        api_send(400, ['success' => false, 'message' => 'start and end query parameters are required (YYYY-MM-DD).', 'data' => null]);
        return;
    }
    $rows = generateIncomeStatement($pdo, $start, $end);
    api_send(200, ['success' => true, 'message' => 'Income statement generated.', 'data' => $rows]);
}

function api_reports_balance_sheet($pdo, array $m, $body, int $userId): void {
    $asOf = (string)($_GET['as_of'] ?? '');
    if ($asOf === '') {
        api_send(400, ['success' => false, 'message' => 'as_of query parameter is required (YYYY-MM-DD).', 'data' => null]);
        return;
    }
    $rows = generateBalanceSheet($pdo, $asOf);
    api_send(200, ['success' => true, 'message' => 'Balance sheet generated.', 'data' => $rows]);
}

function api_reports_cash_flow($pdo, array $m, $body, int $userId): void {
    $start = (string)($_GET['start'] ?? '');
    $end = (string)($_GET['end'] ?? '');
    if ($start === '' || $end === '') {
        api_send(400, ['success' => false, 'message' => 'start and end query parameters are required (YYYY-MM-DD).', 'data' => null]);
        return;
    }
    $rows = generateCashFlowStatement($pdo, $start, $end);
    api_send(200, ['success' => true, 'message' => 'Cash flow statement generated.', 'data' => $rows]);
}

function api_reports_vat($pdo, array $m, $body, int $userId): void {
    $periodId = isset($_GET['period_id']) && $_GET['period_id'] !== '' ? (int)$_GET['period_id'] : null;
    $start = isset($_GET['start']) && $_GET['start'] !== '' ? (string)$_GET['start'] : null;
    $end = isset($_GET['end']) && $_GET['end'] !== '' ? (string)$_GET['end'] : null;
    if ($periodId === null && ($start === null || $end === null)) {
        api_send(400, ['success' => false, 'message' => 'Either period_id OR both start and end query parameters are required.', 'data' => null]);
        return;
    }
    $rows = generateVATReport($pdo, $periodId, $start, $end);
    api_send(200, ['success' => true, 'message' => 'VAT report generated.', 'data' => $rows]);
}


function api_journal_list($pdo, array $m, $body, int $userId): void {
    $filters = [];
    foreach (['financial_period_id', 'date_from', 'date_to'] as $k) {
        if (isset($_GET[$k]) && $_GET[$k] !== '') { $filters[$k] = (string)$_GET[$k]; }
    }
    $rows = listJournalEntries($pdo, $filters);
    api_send(200, ['success' => true, 'message' => 'Journal entries retrieved.', 'data' => $rows]);
}

function api_journal_create($pdo, array $m, $body, int $userId): void {
    $description = trim((string)($body['description'] ?? ''));
    $date = (string)($body['date'] ?? '');
    $periodId = isset($body['financial_period_id']) ? (int)$body['financial_period_id'] : 0;
    if ($description === '' || $date === '' || $periodId <= 0) {
        api_send(400, ['success' => false, 'message' => 'description, date, and financial_period_id are required.', 'data' => null]);
        return;
    }
    $id = createJournalEntry($pdo, $description, $date, $periodId, $userId);
    if ($id > 0) {
        api_send(201, ['success' => true, 'message' => 'Journal entry created.', 'data' => ['id' => $id]]);
    } else {
        api_send(409, ['success' => false, 'message' => 'Failed to create journal entry (period may be closed or invalid).', 'data' => null]);
    }
}

function api_journal_get($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    $row = getJournalEntry($pdo, $id);
    if (empty($row)) {
        api_send(404, ['success' => false, 'message' => 'Journal entry not found.', 'data' => null]);
        return;
    }
    api_send(200, ['success' => true, 'message' => 'Journal entry retrieved.', 'data' => $row]);
}

function api_journal_update($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getJournalEntry($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'Journal entry not found.', 'data' => null]);
        return;
    }
    $description = trim((string)($body['description'] ?? ''));
    $date = (string)($body['date'] ?? '');
    if ($description === '' || $date === '') {
        api_send(400, ['success' => false, 'message' => 'description and date are required.', 'data' => null]);
        return;
    }
    $ok = updateJournalEntry($pdo, $id, $description, $date, $userId);
    api_emit_bool($ok, 'Journal entry updated.', 'Failed to update journal entry (period may be closed).', $ok ? 200 : 409);
}

function api_journal_delete($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getJournalEntry($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'Journal entry not found.', 'data' => null]);
        return;
    }
    $ok = deleteJournalEntry($pdo, $id, $userId);
    api_emit_bool($ok, 'Journal entry deleted.', 'Failed to delete journal entry (period may be closed).', $ok ? 200 : 409);
}


function api_transactions_list($pdo, array $m, $body, int $userId): void {
    $filters = [];
    foreach (['journal_entry_id', 'debit_account', 'credit_account', 'transaction_date', 'start_date', 'end_date', 'description'] as $k) {
        if (isset($_GET[$k]) && $_GET[$k] !== '') { $filters[$k] = (string)$_GET[$k]; }
    }
    foreach (['amount_min', 'amount_max'] as $k) {
        if (isset($_GET[$k]) && $_GET[$k] !== '') { $filters[$k] = (float)$_GET[$k]; }
    }
    $page = max(1, (int)($_GET['page'] ?? 1));
    $pageSize = (int)($_GET['page_size'] ?? 20);
    if ($pageSize < 1) { $pageSize = 1; }
    if ($pageSize > 200) { $pageSize = 200; }
    $result = listTransactions($pdo, $filters, $page, $pageSize);
    api_send(200, ['success' => true, 'message' => 'Transactions retrieved.', 'data' => $result]);
}

function api_transactions_create($pdo, array $m, $body, int $userId): void {
    $jeId = isset($body['journal_entry_id']) ? (int)$body['journal_entry_id'] : 0;
    $debit = (string)($body['debit_account'] ?? '');
    $credit = (string)($body['credit_account'] ?? '');
    $amount = (float)($body['amount'] ?? 0);
    $date = (string)($body['transaction_date'] ?? '');
    $periodId = isset($body['period_id']) ? (int)$body['period_id'] : 0;
    if ($jeId <= 0 || $debit === '' || $credit === '' || $amount <= 0 || $date === '' || $periodId <= 0) {
        api_send(400, ['success' => false, 'message' => 'journal_entry_id, debit_account, credit_account, amount (>0), transaction_date, and period_id are required.', 'data' => null]);
        return;
    }
    $description = (string)($body['description'] ?? '');
    $moduleId = (int)($body['module_id'] ?? 0);
    $vatRatesId = isset($body['vat_rates_id']) ? (int)$body['vat_rates_id'] : 0;
    $meta = (string)($body['meta'] ?? '');
    $id = createTransaction($pdo, $jeId, $debit, $credit, $amount, $description, $date, $periodId, $userId, $moduleId, $vatRatesId, $meta, false);
    if ($id > 0) {
        api_send(201, ['success' => true, 'message' => 'Transaction created.', 'data' => ['id' => $id]]);
    } else {
        api_send(400, ['success' => false, 'message' => 'Failed to create transaction (debit != credit required; period may be closed; accounts may be invalid).', 'data' => null]);
    }
}

function api_transactions_get($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    $row = getTransaction($pdo, $id);
    if (empty($row)) {
        api_send(404, ['success' => false, 'message' => 'Transaction not found.', 'data' => null]);
        return;
    }
    api_send(200, ['success' => true, 'message' => 'Transaction retrieved.', 'data' => $row]);
}

function api_transactions_update($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getTransaction($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'Transaction not found.', 'data' => null]);
        return;
    }
    $ok = updateTransaction($pdo, $id, is_array($body) ? $body : [], $userId);
    api_emit_bool($ok, 'Transaction updated.', 'Failed to update transaction (period may be closed or inputs invalid).', $ok ? 200 : 409);
}

function api_transactions_delete($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getTransaction($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'Transaction not found.', 'data' => null]);
        return;
    }
    $ok = deleteTransaction($pdo, $id, $userId);
    api_emit_bool($ok, 'Transaction deleted.', 'Failed to delete transaction (period may be closed).', $ok ? 200 : 409);
}


function api_periods_list($pdo, array $m, $body, int $userId): void {
    $rows = listFinancialPeriods($pdo, []);
    api_send(200, ['success' => true, 'message' => 'Financial periods retrieved.', 'data' => $rows]);
}

function api_periods_create($pdo, array $m, $body, int $userId): void {
    $name = trim((string)($body['name'] ?? ''));
    $start = (string)($body['start_date'] ?? '');
    $end = (string)($body['end_date'] ?? '');
    if ($name === '' || $start === '' || $end === '') {
        api_send(400, ['success' => false, 'message' => 'name, start_date, and end_date are required.', 'data' => null]);
        return;
    }
    $r = createFinancialPeriod($pdo, $name, $start, $end, $userId);
    api_emit_array_result($r, 201, 400);
}

function api_periods_get($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    $row = getFinancialPeriod($pdo, $id);
    if (empty($row)) {
        api_send(404, ['success' => false, 'message' => 'Financial period not found.', 'data' => null]);
        return;
    }
    api_send(200, ['success' => true, 'message' => 'Financial period retrieved.', 'data' => $row]);
}

function api_periods_update($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getFinancialPeriod($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'Financial period not found.', 'data' => null]);
        return;
    }
    $name = trim((string)($body['name'] ?? ''));
    $start = (string)($body['start_date'] ?? '');
    $end = (string)($body['end_date'] ?? '');
    if ($name === '' || $start === '' || $end === '') {
        api_send(400, ['success' => false, 'message' => 'name, start_date, and end_date are required.', 'data' => null]);
        return;
    }
    $r = updateFinancialPeriod($pdo, $id, $name, $start, $end, $userId);
    api_emit_array_result($r, 200, 400);
}

function api_periods_close($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getFinancialPeriod($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'Financial period not found.', 'data' => null]);
        return;
    }
    $r = closeFinancialPeriod($pdo, $id, $userId);
    api_emit_array_result($r, 200, 409);
}

function api_periods_reopen($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getFinancialPeriod($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'Financial period not found.', 'data' => null]);
        return;
    }
    $r = reopenFinancialPeriod($pdo, $id, $userId);
    api_emit_array_result($r, 200, 409);
}


function api_vat_periods_list($pdo, array $m, $body, int $userId): void {
    $rows = listVATPeriods($pdo, []);
    api_send(200, ['success' => true, 'message' => 'VAT periods retrieved.', 'data' => $rows]);
}

function api_vat_periods_create($pdo, array $m, $body, int $userId): void {
    $name = trim((string)($body['name'] ?? ''));
    $start = (string)($body['start_date'] ?? '');
    $end = (string)($body['end_date'] ?? '');
    if ($name === '' || $start === '' || $end === '') {
        api_send(400, ['success' => false, 'message' => 'name, start_date, and end_date are required.', 'data' => null]);
        return;
    }
    $id = createVATPeriod($pdo, $name, $start, $end, $userId);
    if ($id > 0) {
        api_send(201, ['success' => true, 'message' => 'VAT period created.', 'data' => ['id' => $id]]);
    } else {
        api_send(400, ['success' => false, 'message' => 'Failed to create VAT period (invalid dates or overlap).', 'data' => null]);
    }
}

function api_vat_periods_get($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    $row = getVATPeriod($pdo, $id);
    if (empty($row)) {
        api_send(404, ['success' => false, 'message' => 'VAT period not found.', 'data' => null]);
        return;
    }
    api_send(200, ['success' => true, 'message' => 'VAT period retrieved.', 'data' => $row]);
}

function api_vat_periods_update($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getVATPeriod($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'VAT period not found.', 'data' => null]);
        return;
    }
    $name = trim((string)($body['name'] ?? ''));
    $start = (string)($body['start_date'] ?? '');
    $end = (string)($body['end_date'] ?? '');
    if ($name === '' || $start === '' || $end === '') {
        api_send(400, ['success' => false, 'message' => 'name, start_date, and end_date are required.', 'data' => null]);
        return;
    }
    $ok = updateVATPeriod($pdo, $id, $name, $start, $end, $userId);
    api_emit_bool($ok, 'VAT period updated.', 'Failed to update VAT period (invalid dates or overlap).');
}

function api_vat_periods_close($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getVATPeriod($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'VAT period not found.', 'data' => null]);
        return;
    }
    $r = closeVATPeriod($pdo, $id, $userId);
    api_emit_array_result($r, 200, 409);
}

function api_vat_periods_reopen($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getVATPeriod($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'VAT period not found.', 'data' => null]);
        return;
    }
    $r = reopenVATPeriod($pdo, $id, $userId);
    api_emit_array_result($r, 200, 409);
}


function api_vat_rates_list($pdo, array $m, $body, int $userId): void {
    $rows = listVATRates($pdo, []);
    api_send(200, ['success' => true, 'message' => 'VAT rates retrieved.', 'data' => $rows]);
}

function api_vat_rates_create($pdo, array $m, $body, int $userId): void {
    $name = trim((string)($body['rate_name'] ?? $body['name'] ?? ''));
    $value = $body['rate_value'] ?? null;
    $isDefault = !empty($body['is_default']);
    if ($name === '' || !is_numeric($value)) {
        api_send(400, ['success' => false, 'message' => 'rate_name and a numeric rate_value are required.', 'data' => null]);
        return;
    }
    $id = createVATRate($pdo, $name, (float)$value, $userId, $isDefault ? 1 : 0);
    if ($id !== false && $id > 0) {
        api_send(201, ['success' => true, 'message' => 'VAT rate created.', 'data' => ['id' => (int)$id]]);
    } else {
        api_send(400, ['success' => false, 'message' => 'Failed to create VAT rate (name may already exist).', 'data' => null]);
    }
}

function api_vat_rates_get($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    $row = getVATRate($pdo, $id);
    if (empty($row)) {
        api_send(404, ['success' => false, 'message' => 'VAT rate not found.', 'data' => null]);
        return;
    }
    api_send(200, ['success' => true, 'message' => 'VAT rate retrieved.', 'data' => $row]);
}

function api_vat_rates_update($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getVATRate($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'VAT rate not found.', 'data' => null]);
        return;
    }
    $name = trim((string)($body['rate_name'] ?? $body['name'] ?? ''));
    $value = $body['rate_value'] ?? null;
    if ($name === '' || !is_numeric($value)) {
        api_send(400, ['success' => false, 'message' => 'rate_name and a numeric rate_value are required.', 'data' => null]);
        return;
    }
    $ok = updateVATRate($pdo, $id, $name, (float)$value, $userId);
    api_emit_bool($ok, 'VAT rate updated.', 'Failed to update VAT rate.');
}

function api_vat_rates_delete($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getVATRate($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'VAT rate not found.', 'data' => null]);
        return;
    }
    $ok = deleteVATRate($pdo, $id, $userId);
    api_emit_bool($ok, 'VAT rate deleted.', 'Failed to delete VAT rate.');
}

function api_vat_rates_default($pdo, array $m, $body, int $userId): void {
    $id = (int)$m[1];
    if (empty(getVATRate($pdo, $id))) {
        api_send(404, ['success' => false, 'message' => 'VAT rate not found.', 'data' => null]);
        return;
    }
    $ok = setDefaultVATRate($pdo, $id, $userId);
    api_emit_bool($ok, 'Default VAT rate set.', 'Failed to set default VAT rate.');
}


function api_modules_list_actions($pdo, array $m, $body, int $userId): void {
    $actions = api_gather_actions($pdo);
    $out = [];
    foreach ($actions as $def) {
        $out[] = [
            'name'         => $def['name'] ?? '',
            'label'        => $def['label'] ?? '',
            'description'  => $def['description'] ?? '',
            'inputSchema'  => $def['inputSchema'] ?? null,
            'requiredRole' => $def['requiredRole'] ?? [],
            'category'     => $def['category'] ?? 'read',
            'destructive'  => !empty($def['destructive']),
        ];
    }
    api_send(200, ['success' => true, 'message' => 'Module actions retrieved.', 'data' => $out]);
}

function api_modules_call_action($pdo, array $m, $body, int $userId): void {
    global $apiScopes;
    $name = (string)$m[1];
    $actions = api_gather_actions($pdo);
    if (!isset($actions[$name])) {
        api_send(404, ['success' => false, 'message' => 'Module action not found: ' . $name, 'data' => null]);
        return;
    }
    $def = $actions[$name];

    $needScope = (($def['category'] ?? 'read') === 'write') ? 'modules:write' : 'modules:read';
    if (!api_has_scope($apiScopes, $needScope)) {
        api_send(403, ['success' => false, 'message' => 'Insufficient scope (required: ' . $needScope . ').', 'data' => null]);
        return;
    }

    $schema = $def['inputSchema'] ?? ['type' => 'object', 'properties' => [], 'required' => [], 'additionalProperties' => false];
    $v = api_json_schema_validate(is_array($body) ? $body : [], $schema);
    if (!$v['ok']) {
        api_send(400, ['success' => false, 'message' => 'Invalid input: ' . implode('; ', $v['errors']), 'data' => null]);
        return;
    }

    $roles = (array)($def['requiredRole'] ?? []);
    if (!empty($roles) && !api_has_any_role($roles)) {
        api_send(403, ['success' => false, 'message' => 'Insufficient role (required one of: ' . implode(', ', $roles) . ').', 'data' => null]);
        return;
    }

    $handler = $def['handler'] ?? null;
    if (empty($handler['file']) || empty($handler['function']) || !is_string($handler['file']) || !is_string($handler['function'])) {
        api_send(500, ['success' => false, 'message' => 'Module action handler is misconfigured.', 'data' => null]);
        return;
    }
    try {
        require_once $handler['file'];
        $fn = $handler['function'];
        if (!function_exists($fn)) {
            api_send(500, ['success' => false, 'message' => 'Module action handler function not found.', 'data' => null]);
            return;
        }
        $r = call_user_func($fn, $pdo, is_array($body) ? $body : [], $userId);
    } catch (Throwable $e) {
        api_send(500, ['success' => false, 'message' => 'Module action threw an error.', 'data' => null]);
        return;
    }
    if (!is_array($r)) {
        $r = ['ok' => false, 'message' => 'Handler returned a non-array result.'];
    }
    $ok = !empty($r['ok']);
    api_send($ok ? 200 : 400, [
        'success' => $ok,
        'message'  => (string)($r['message'] ?? ($ok ? 'OK' : 'Action failed.')),
        'data'     => $ok ? ($r['result'] ?? null) : null,
    ]);
}


function api_dispatch(string $method, string $path, $body, int $userId, array $scopes): void {
    global $API_ROUTES, $pdo;
    foreach ($API_ROUTES as [$rMethod, $regex, $scope, $requiredRole, $handler]) {
        if ($rMethod !== $method) {
            continue;
        }
        if (!preg_match($regex, $path, $m)) {
            continue;
        }
        if ($scope !== '' && $scope !== null && !api_has_scope($scopes, $scope)) {
            api_send(403, ['success' => false, 'message' => 'Insufficient scope (required: ' . $scope . ').', 'data' => null]);
            return;
        }
        if ($requiredRole !== '' && $requiredRole !== null && !api_has_role($requiredRole)) {
            api_send(403, ['success' => false, 'message' => 'Insufficient role (required: ' . $requiredRole . ').', 'data' => null]);
            return;
        }
        try {
            $handler($pdo, $m, $body, $userId);
        } catch (Throwable $e) {
            api_send(500, ['success' => false, 'message' => 'Internal server error.', 'data' => null]);
        }
        $code = $GLOBALS['api_response_code'] ?? 0;
        if ($code >= 200 && $code < 300) {
            $event = api_webhook_event_for_handler($handler);
            if ($event !== null) {
                $payload = $GLOBALS['api_response_body']['data'] ?? null;
                if ($event === 'module.action') {
                    $payload = ['action' => (string)($m[1] ?? ''), 'result' => $payload];
                }
                api_emit_webhook($pdo, $event, $payload, $userId);
            }
        }
        return;
    }
    api_send(404, ['success' => false, 'message' => 'Not found.', 'data' => null]);
}


function api_handle_request(): void {
    global $pdo, $apiUser, $apiKeyId, $apiScopes;

    $GLOBALS['api_response_code'] = null;
    $GLOBALS['api_response_body'] = null;
    $_SESSION = [];

    if ((string)setting_get($pdo, 'api_enabled', '0') !== '1') {
        api_send(403, ['success' => false, 'message' => 'API is disabled.', 'data' => null]);
        return;
    }

    $tok = api_resolve_token($pdo);
    if (empty($tok['ok'])) {
        api_send(401, ['success' => false, 'message' => $tok['message'] ?? 'Unauthorized.', 'data' => null]);
        return;
    }
    $apiUser   = $tok['user'];
    $apiKeyId  = (int)$tok['key_id'];
    $apiScopes = $tok['scopes'];
    $userId    = (int)$apiUser['id'];

    $_SESSION = [
        'user_id'  => $userId,
        'username' => (string)($apiUser['username'] ?? ''),
        'roles'    => $tok['roles'],
    ];

    $rl = api_check_rate_limit($pdo, $apiKeyId, (int)$tok['rate_limit_per_min']);
    if (empty($rl['ok'])) {
        createAuditLog(
            $pdo, $userId, 'api_rate_limited', 'api_keys', $apiKeyId,
            api_truncate(api_method() . ' ' . api_path() . ' from ' . api_client_ip()), 0
        );
        api_send(429, ['success' => false, 'message' => 'Rate limit exceeded. Try again in a minute.', 'data' => null]);
        return;
    }

    $method = api_method();
    $path   = api_path();
    $body   = api_parse_body();

    createAuditLog(
        $pdo, $userId, 'api_call', 'api_keys', $apiKeyId,
        api_truncate($method . ' ' . $path . ' from ' . api_client_ip()), 0
    );

    api_dispatch($method, $path, $body, $userId, $apiScopes);
}

if (!defined('API_TEST_MODE')) {
    api_handle_request();
}