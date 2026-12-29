<?php
require_once(__DIR__ . '/components/auth.php');
require_once(CORE_PATH . 'financial_reports.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'csrf.php');

if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    if ($_GET['action'] === 'list_widgets') {
        $allWidgets = [];
        $hookService = AppServices::get('hooks');
        if ($hookService) {
            $hookContext = $hookService->dispatch_gather('REGISTER_DASHBOARD_WIDGETS', ['widgets' => []]);
            if (!empty($hookContext['widgets'])) {
                $allWidgets = array_merge($allWidgets, $hookContext['widgets']);
            }
        }
        $coreWidgetDir = __DIR__ . '/dashboard';
        if (is_dir($coreWidgetDir)) {
            $coreFiles = scandir($coreWidgetDir);
            foreach ($coreFiles as $f) {
                if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) !== 'php') continue;
                $fullPath = $coreWidgetDir . '/' . $f;
                $fileContent = file_get_contents($fullPath);
                $widgetInfo = [
                    'name' => $f,
                    'description' => 'A core dashboard widget.',
                    'file' => 'public/dashboard/' . $f,
                    'required_role' => 'admin'
                ];
                if (preg_match('/\* Widget Name:\s*(.*?)\n/s', $fileContent, $matches)) $widgetInfo['name'] = trim($matches[1]);
                if (preg_match('/\* Description:\s*(.*?)\n/s', $fileContent, $matches)) $widgetInfo['description'] = trim($matches[1]);
                if (preg_match('/\* Required Role:\s*(.*?)\n/s', $fileContent, $matches)) $widgetInfo['required_role'] = trim($matches[1]);
                $allWidgets[] = $widgetInfo;
            }
        }
        $availableWidgets = [];
        foreach ($allWidgets as $widget) {
            if (hasRole($widget['required_role'])) {
                $availableWidgets[] = ['file' => $widget['file'], 'name' => $widget['name'], 'description' => $widget['description']];
            }
        }
        echo json_encode(['success' => true, 'widgets' => $availableWidgets]);
        exit;
    }
    if ($_GET['action'] === 'load_widget' && isset($_GET['file'])) {
        $widgetPath = $_GET['file'];
        if (strpos($widgetPath, '..') !== false || substr($widgetPath, 0, 1) === '/') {
            http_response_code(400); echo '<div class="alert"><p>Invalid widget path.</p></div>'; exit;
        }
        $fullPath = realpath(PRIVATE_PATH . '/../' . $widgetPath);
        if ($fullPath && is_file($fullPath) && strpos($fullPath, realpath(PRIVATE_PATH . '/..')) === 0) {
            $fileContent = file_get_contents($fullPath);
            $requiredRole = 'admin';
            if (preg_match('/\* Required Role:\s*(.*?)\n/s', $fileContent, $matches)) $requiredRole = trim($matches[1]);
            if (hasRole($requiredRole)) include($fullPath);
            else echo '<div class="alert"><p>Access Denied.</p></div>';
        } else {
            echo '<div class="alert"><p>Widget not found.</p></div>';
        }
        exit;
    }
    if ($_GET['action'] === 'get_layout') {
        $stmt = $pdo->prepare("SELECT * FROM user_widget_layouts WHERE user_id = ? ORDER BY display_order ASC");
        $stmt->execute([$_SESSION['user_id']]);
        $layout = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($layout)) {
            $defaultLayout = [
                ['file' => 'public/dashboard/cash_flow_widget.php',        'size' => 'large',  'role' => 'income_statement'],
                ['file' => 'public/dashboard/recent_journals_widget.php',   'size' => 'medium', 'role' => 'journal_entries'],
                ['file' => 'public/dashboard/income_statement_widget.php',  'size' => 'medium', 'role' => 'income_statement'],
                ['file' => 'public/dashboard/financial_period_widget.php',  'size' => 'small',  'role' => 'financial_period'],
                ['file' => 'public/dashboard/account_balance_widget.php',   'size' => 'small',  'role' => 'accounts'],
                ['file' => 'public/dashboard/system_status_widget.php',     'size' => 'small',  'role' => 'admin'],
                ['file' => 'public/dashboard/net_worth_widget.php',         'size' => 'large',  'role' => 'balance_sheet'],
            ];
            $finalLayout = [];
            $order = 0;
            $seedStmt = $pdo->prepare("INSERT OR IGNORE INTO user_widget_layouts (user_id, widget_file, widget_size, display_order) VALUES (?, ?, ?, ?)");
            foreach ($defaultLayout as $widget) {
                if (hasRole($widget['role'])) {
                    $seedStmt->execute([$_SESSION['user_id'], $widget['file'], $widget['size'], $order]);
                    $finalLayout[] = ['widget_file' => $widget['file'], 'widget_size' => $widget['size'], 'display_order' => $order];
                    $order++;
                }
            }
            $layout = $finalLayout;
        }
        echo json_encode(['success' => true, 'layout' => $layout]);
        exit;
    }
    if ($_GET['action'] === 'add_widget' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data || empty($data['widget_file'])) { echo json_encode(['success' => false, 'message' => 'Invalid data.']); exit; }
        $stmt = $pdo->prepare("INSERT INTO user_widget_layouts (user_id, widget_file, widget_size, display_order) VALUES (?, ?, ?, ?)");
        $stmt->execute([$_SESSION['user_id'], $data['widget_file'], $data['widget_size'] ?? 'medium', $data['display_order'] ?? 99]);
        echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        exit;
    }
    if ($_GET['action'] === 'save_order' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $layoutUpdates = json_decode(file_get_contents('php://input'), true);
        if (is_array($layoutUpdates)) {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE user_widget_layouts SET display_order = :order WHERE user_id = :user_id AND widget_file = :file");
            foreach ($layoutUpdates as $widget) $stmt->execute([':order' => $widget['display_order'], ':user_id' => $_SESSION['user_id'], ':file' => $widget['widget_file']]);
            $pdo->commit();
            echo json_encode(['success' => true]);
        } else { echo json_encode(['success' => false, 'message' => 'Invalid data.']); }
        exit;
    }
    if ($_GET['action'] === 'save_widget_size' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data || empty($data['widget_file']) || empty($data['widget_size'])) { echo json_encode(['success' => false, 'message' => 'Invalid data.']); exit; }
        $stmt = $pdo->prepare("UPDATE user_widget_layouts SET widget_size = ? WHERE user_id = ? AND widget_file = ?");
        $stmt->execute([$data['widget_size'], $_SESSION['user_id'], $data['widget_file']]);
        echo json_encode(['success' => true]);
        exit;
    }
    if ($_GET['action'] === 'delete_widget' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_ajax_require();
        $data = json_decode(file_get_contents('php://input'), true);
        $file = is_array($data) ? ($data['file'] ?? '') : '';
        if ($file === '') { echo json_encode(['success' => false, 'message' => 'Invalid data.']); exit; }
        $stmt = $pdo->prepare("DELETE FROM user_widget_layouts WHERE user_id = ? AND widget_file = ?");
        $stmt->execute([$_SESSION['user_id'], $file]);
        echo json_encode(['success' => true]);
        exit;
    }
    if ($_GET['action'] === 'reset_layout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_ajax_require();
        $stmt = $pdo->prepare("DELETE FROM user_widget_layouts WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        echo json_encode(['success' => true]);
        exit;
    }
}

function dashYtdTotals($pdo, string $start, string $end): array {
    $income = 0.0; $expense = 0.0;
    foreach (generateIncomeStatement($pdo, $start, $end) as $row) {
        $t = strtolower($row['account_type']);
        if ($t === 'revenue' || $t === 'income') $income += (float)$row['total_amount'];
        elseif ($t === 'expense') $expense += (float)$row['total_amount'];
    }
    return ['income' => $income, 'expense' => $expense];
}
function dashDeltaPct(float $current, float $previous): ?float {
    if ($previous == 0.0) return null;
    return ($current - $previous) / abs($previous) * 100.0;
}

$today = date('Y-m-d');
$ytdStart = date('Y') . '-01-01';
$lyStart = (date('Y') - 1) . '-01-01';
$lyEnd = (date('Y') - 1) . '-' . date('m-d');

$kpis = [];
$kpis['cash'] = calculateAccountBalance($pdo, CASH_BANK_ACC_CODE);
$cur = dashYtdTotals($pdo, $ytdStart, $today);
$prev = dashYtdTotals($pdo, $lyStart, $lyEnd);
$kpis['income'] = $cur['income'];
$kpis['expense'] = $cur['expense'];
$kpis['net'] = $cur['income'] - $cur['expense'];
$kpis['income_delta'] = dashDeltaPct($cur['income'], $prev['income']);
$kpis['expense_delta'] = dashDeltaPct($cur['expense'], $prev['expense']);

$currentPeriod = function_exists('getCurrentFinancialPeriod') ? getCurrentFinancialPeriod($pdo) : null;

$quickActions = [];
if (hasRole('journal_entries_add')) $quickActions[] = ['href' => 'add_journal_entry.php', 'label' => 'New Journal Entry', 'icon' => 'file-plus'];
if (hasRole('client_invoices_add')) $quickActions[] = ['href' => 'add_invoice.php', 'label' => 'New Invoice', 'icon' => 'file-text'];
if (hasRole('supplier_invoices_add')) $quickActions[] = ['href' => 'add_supplier_invoice.php', 'label' => 'New Supplier Invoice', 'icon' => 'file-text'];
if (hasRole('bank_accounts_reconcile')) $quickActions[] = ['href' => 'reconcile_transactions.php', 'label' => 'Reconcile', 'icon' => 'refresh'];

function dashIcon(string $name): string {
    $paths = [
        'cash'      => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/>',
        'income'    => '<polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/>',
        'expense'   => '<polyline points="23 18 13.5 8.5 8.5 13.5 1 6"/><polyline points="17 18 23 18 23 12"/>',
        'net'       => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
        'file-plus' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/>',
        'file-text' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'refresh'   => '<polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>',
        'calendar'  => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'gear'      => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'plus'      => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'edit'      => '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>',
        'reset'     => '<polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>',
        'bolt'      => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
    ];
    $inner = $paths[$name] ?? $paths['net'];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
}
function dashMoney(float $v): string {
    return number_format($v, 2);
}
function dashDeltaHtml(?float $pct, bool $upIsGood = true): string {
    if ($pct === null) return '<span class="kpi-delta flat">—</span>';
    $up = $pct >= 0;
    $good = $up === $upIsGood;
    $cls = $pct == 0.0 ? 'flat' : ($good ? 'up' : 'down');
    $arrow = $pct == 0.0 ? '' : ($up ? '&#9650;' : '&#9660;');
    return '<span class="kpi-delta ' . $cls . '">' . $arrow . ' ' . number_format(abs($pct), 1) . '%</span>';
}

require_once('components/header.php');
?>
<link rel="stylesheet" href="css/dashboard.css?v=<?php echo filemtime(__DIR__ . '/css/dashboard.css'); ?>">
<div class="dash-shell">
    <div class="dash-header">
        <?php if ($currentPeriod && !empty($currentPeriod['name'])): ?>
            <div class="dash-period">
                <span class="dash-period-icon"><?php echo dashIcon('calendar'); ?></span>
                <div class="dash-period-text">
                    <span class="dash-period-name"><?php echo htmlspecialchars($currentPeriod['name']); ?></span>
                    <span class="dash-period-dates"><?php echo htmlspecialchars($currentPeriod['start_date']); ?> &rarr; <?php echo htmlspecialchars($currentPeriod['end_date']); ?></span>
                </div>
                <span class="dash-period-status open">Open</span>
            </div>
        <?php endif; ?>
        <div class="dash-gear-wrap" id="dashGearWrap">
            <button id="dashGearBtn" class="dash-gear-btn" type="button" aria-label="Dashboard options" aria-haspopup="true" aria-expanded="false"><?php echo dashIcon('gear'); ?></button>
            <div id="dashGearMenu" class="dash-gear-menu" role="menu">
                <button id="addWidgetBtn" class="dash-gear-item" type="button"><?php echo dashIcon('plus'); ?> Add Widget</button>
                <button id="editLayoutBtn" class="dash-gear-item" type="button"><?php echo dashIcon('edit'); ?><span>Edit Layout</span></button>
                <button id="resetLayoutBtn" class="dash-gear-item danger" type="button"><?php echo dashIcon('reset'); ?> Reset Layout</button>
            </div>
        </div>
    </div>

    <?php if (!empty($quickActions)): ?>
    <div class="dash-shortcuts">
        <span class="dash-shortcuts-label"><?php echo dashIcon('bolt'); ?> Shortcuts</span>
        <div class="dash-shortcuts-actions">
            <?php foreach ($quickActions as $qa): ?>
                <a class="qa-btn" href="<?php echo htmlspecialchars($qa['href']); ?>"><?php echo dashIcon($qa['icon']); ?><?php echo htmlspecialchars($qa['label']); ?></a>
            <?php endforeach; ?>
            <?php do_action('DASHBOARD_TOP'); ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="kpi-strip">
        <div class="kpi-card">
            <div class="kpi-icon cash"><?php echo dashIcon('cash'); ?></div>
            <div class="kpi-body">
                <div class="kpi-label">Cash Position</div>
                <div class="kpi-value <?php echo $kpis['cash'] < 0 ? 'negative' : ''; ?>"><?php echo dashMoney($kpis['cash']); ?></div>
                <div class="kpi-sub">bank &amp; cash accounts</div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon income"><?php echo dashIcon('income'); ?></div>
            <div class="kpi-body">
                <div class="kpi-label">Income (YTD)</div>
                <div class="kpi-value"><?php echo dashMoney($kpis['income']); ?></div>
                <div class="kpi-sub"><?php echo dashDeltaHtml($kpis['income_delta'], true); ?> vs last year</div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon expense"><?php echo dashIcon('expense'); ?></div>
            <div class="kpi-body">
                <div class="kpi-label">Expenses (YTD)</div>
                <div class="kpi-value"><?php echo dashMoney($kpis['expense']); ?></div>
                <div class="kpi-sub"><?php echo dashDeltaHtml($kpis['expense_delta'], false); ?> vs last year</div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon net"><?php echo dashIcon('net'); ?></div>
            <div class="kpi-body">
                <div class="kpi-label">Net Income (YTD)</div>
                <div class="kpi-value <?php echo $kpis['net'] >= 0 ? 'positive' : 'negative'; ?>"><?php echo dashMoney($kpis['net']); ?></div>
                <div class="kpi-sub"><?php echo $kpis['net'] >= 0 ? 'profitable year-to-date' : 'loss year-to-date'; ?></div>
            </div>
        </div>
    </div>

    <div id="widgetsContainer" class="widget-grid"></div>
</div>

<div id="widgetModalOverlay" class="dash-modal-overlay">
    <div class="dash-modal" role="dialog" aria-modal="true" aria-label="Add a widget">
        <div class="dash-modal-header">
            <h2>Add a Widget</h2>
            <button id="widgetModalClose" class="dash-modal-close" type="button" aria-label="Close">&times;</button>
        </div>
        <div id="widgetModalBody" class="dash-modal-body"></div>
        <div class="dash-modal-footer">
            <button id="widgetCancelBtn" class="button" type="button">Cancel</button>
        </div>
    </div>
</div>
<div id="widgetSizeMenu" class="dash-size-menu">
    <div data-size="small">Small</div>
    <div data-size="medium">Medium</div>
    <div data-size="large">Large</div>
</div>

<script src="js/chart.umd.min.js?v=<?php echo filemtime(__DIR__ . '/js/chart.umd.min.js'); ?>"></script>
<script src="js/sortable.min.js?v=<?php echo filemtime(__DIR__ . '/js/sortable.min.js'); ?>"></script>
<script src="js/dashboard.js?v=<?php echo filemtime(__DIR__ . '/js/dashboard.js'); ?>"></script>
<?php require_once('components/footer.php'); ?>