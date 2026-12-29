<?php
if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $fkViolations = (int)$pdo->query(
            "SELECT COUNT(*) FROM accounts a WHERE a.account_type NOT IN (SELECT type FROM account_types)"
        )->fetchColumn();
        if ($fkViolations === 0) {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    } catch (Throwable $e) {
    }
}

require_once CORE_PATH . 'csrf.php';

require_once CORE_PATH . 'theming.php';
$_sessionUserId = $_SESSION['user_id'] ?? null;
$dataTheme = ($pdo ?? null) instanceof PDO ? getEffectiveTheme($pdo, $_sessionUserId !== null ? (int)$_sessionUserId : null) : 'default';
$themeCss = ($pdo ?? null) instanceof PDO ? themeTokenCss($pdo, $dataTheme) : '';
$usersCanChangeTheme = ($pdo ?? null) instanceof PDO ? getUsersCanChangeTheme($pdo) : false;

if (($pdo ?? null) instanceof PDO) {
    require_once CORE_PATH . 'system_settings.php';
    core_settings_ensure_schema($pdo);

    require_once CORE_PATH . 'budgets.php';
    budgets_ensure_schema($pdo);

    require_once CORE_PATH . 'transactions.php';
    transactions_ensure_roles($pdo);

    require_once CORE_PATH . 'documents.php';
    documents_ensure_schema($pdo);

    require_once CORE_PATH . 'users.php';
    roles_ensure_schema($pdo);

    require_once CORE_PATH . 'account_categories.php';
    account_categories_ensure_schema($pdo);
}

if (!isset($_SESSION['username'])) : ?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($dataTheme, ENT_QUOTES); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Double Entry Accounting</title>
<link rel="icon" type="image/x-icon" href="/favicon.ico">
<link rel="stylesheet" href="css/tokens.css?v=<?php echo filemtime(__DIR__ . '/../css/tokens.css'); ?>">
<?php if ($themeCss !== ''):?>
<style id="active-theme"><?php echo $themeCss; ?></style>
<?php endif; ?>
<link rel="stylesheet" href="css/layout.css?v=<?php echo filemtime(__DIR__ . '/../css/layout.css'); ?>">
<link rel="stylesheet" href="css/theme.css?v=<?php echo filemtime(__DIR__ . '/../css/theme.css'); ?>">
<link rel="stylesheet" href="css/components.css?v=<?php echo filemtime(__DIR__ . '/../css/components.css'); ?>">
<?php
?>
<script src="js/session_guard.js?v=<?php echo filemtime(__DIR__ . '/../js/session_guard.js'); ?>"></script>
<script src="js/script.js" defer></script>
</head>
<body>
<main>
<?php else : ?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($dataTheme, ENT_QUOTES); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Double Entry Accounting</title>
<link rel="icon" type="image/x-icon" href="/favicon.ico">
<link rel="stylesheet" href="css/tokens.css?v=<?php echo filemtime(__DIR__ . '/../css/tokens.css'); ?>">
<?php if ($themeCss !== ''):?>
<style id="active-theme"><?php echo $themeCss; ?></style>
<?php endif; ?>
<link rel="stylesheet" href="css/layout.css?v=<?php echo filemtime(__DIR__ . '/../css/layout.css'); ?>">
<link rel="stylesheet" href="css/theme.css?v=<?php echo filemtime(__DIR__ . '/../css/theme.css'); ?>">
<link rel="stylesheet" href="css/components.css?v=<?php echo filemtime(__DIR__ . '/../css/components.css'); ?>">
<?php
?>
<script src="js/session_guard.js?v=<?php echo filemtime(__DIR__ . '/../js/session_guard.js'); ?>"></script>
<script src="js/script.js" defer></script>
<script src="js/font_loader.js" defer></script>
<?php
?>
<script src="js/htmx.min.js" defer></script>
<?php
?>
<script src="js/live_refresh.js?v=<?php echo filemtime(__DIR__ . '/../js/live_refresh.js'); ?>" defer></script>
<?php
$_csrfTok = csrf_token();
if ($_csrfTok !== ''): ?>
<meta name="csrf-token" content="<?php echo htmlspecialchars($_csrfTok, ENT_QUOTES); ?>">
<script>window.CSRF_TOKEN = <?php echo json_encode($_csrfTok); ?>;</script>
<?php endif; ?>
<?php do_action('RENDER_IN_HEAD'); ?>
</head>
<body class="<?php echo htmlspecialchars(trim(($bodyClass ?? '') . (saasReadOnly() ? ' saas-readonly' : '')), ENT_QUOTES); ?>">
<nav id="nav-fragment" hx-get="nav_fragment.php" hx-trigger="refresh" hx-target="this" hx-swap="innerHTML">
<?php
require_once __DIR__ . '/nav_render.php';
echo renderNavInner($pdo);
?>
</nav>
<main>
<?php if (saasReadOnly()):?>
<div class="saas-readonly-banner" role="alert">
  <strong>Your trial has expired.</strong> This workspace is now read-only — you can view your books and reports, but you can’t add or edit anything until you upgrade.
  <a href="https://kwelie.com/client/upgrade" target="_blank" rel="noopener">Upgrade now →</a>
</div>
<?php endif; ?>
<?php
$billingReminder = saasBillingReminder();
if ($billingReminder && hasRole('admin') && ($pdo ?? null) instanceof PDO) {
    require_once CORE_PATH . 'system_settings.php';
    if (setting_get($pdo, 'billing_reminder_dismissed', '') !== $billingReminder['date']) {
        $brDays = (int)$billingReminder['days'];
        $brDateLabel = date('j M Y', strtotime((string)$billingReminder['date']));
        $brCancelling = !empty($billingReminder['cancelling']);
        if ($brCancelling) {
            if (!empty($billingReminder['past_due'])) {
                $brMsg = 'Your workspace is being <strong>cancelled</strong> — it ends ' . htmlspecialchars($brDateLabel) . '. Pay to keep it running.';
            } elseif ($brDays <= 0) {
                $brMsg = 'Your workspace is <strong>cancelled today</strong> (' . htmlspecialchars($brDateLabel) . '). Pay to keep it running.';
            } elseif ($brDays === 1) {
                $brMsg = 'Your workspace is <strong>cancelled tomorrow</strong> (' . htmlspecialchars($brDateLabel) . '). Pay to keep it running.';
            } else {
                $brMsg = 'Your workspace will be <strong>cancelled on ' . htmlspecialchars($brDateLabel) . '</strong> (in ' . $brDays . ' days). Pay to keep it running.';
            }
        } elseif (!empty($billingReminder['past_due'])) {
            $brMsg = 'Your subscription is <strong>past due</strong> — renew it to keep your workspace in good standing.';
        } elseif ($brDays <= 0) {
            $brMsg = 'Your workspace renews <strong>today</strong> (' . htmlspecialchars($brDateLabel) . ').';
        } elseif ($brDays === 1) {
            $brMsg = 'Your workspace renews <strong>tomorrow</strong> (' . htmlspecialchars($brDateLabel) . ').';
        } else {
            $brMsg = 'Your workspace renews on <strong>' . htmlspecialchars($brDateLabel) . '</strong> (in ' . $brDays . ' days).';
        }
    ?>
<div class="saas-billing-banner<?php echo !empty($billingReminder['past_due']) ? ' saas-billing-banner--past-due' : ''; ?>" role="alert">
  <span><?php echo $brMsg; ?> <a href="https://kwelie.com/client/billing" target="_blank" rel="noopener">Manage billing →</a></span>
  <form method="post" action="dismiss_billing_reminder.php" class="saas-billing-dismiss-form">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="return_to" value="<?php echo htmlspecialchars($_SERVER['REQUEST_URI'] ?? 'index.php', ENT_QUOTES); ?>">
    <button type="submit" class="saas-billing-dismiss" aria-label="Dismiss reminder" title="Dismiss until the next renewal">&times;</button>
  </form>
</div>
    <?php
    }
}
?>
<?php
if (isset($_SESSION['flash_message'])) {
    echo '<div class="success" style="margin: 15px; cursor: pointer;" onclick="this.style.display=\'none\'">' . htmlspecialchars($_SESSION['flash_message']) . '</div>';
    unset($_SESSION['flash_message']);
}
?>
<?php endif; ?>
