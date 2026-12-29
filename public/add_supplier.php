<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');
$supplierConfig = require_once(CONFIG_PATH . 'supplier/config.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['success_message'], $_SESSION['error_message'], $_SESSION['error_message_supplier']);
}
$errors = [];

if (!checkRole(['suppliers_add'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied to add suppliers.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $_SESSION['error_message_supplier'] = $_SESSION['error_message'] ?? 'Access denied to add suppliers.';
    unset($_SESSION['error_message']);
    header('Location: manage_suppliers.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('manage_suppliers.php');
    $supplier_account_code = trim($_POST['supplier_account_code']);
    $supplier_name = trim($_POST['supplier_name']);
    $contact_person = trim($_POST['contact_person']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $supplier_information = trim($_POST['supplier_information']);

    $data = [
        'supplier_account_code' => $supplier_account_code,
        'supplier_name' => $supplier_name,
        'contact_person' => $contact_person,
        'phone' => $phone,
        'email' => $email,
        'supplier_information' => $supplier_information,
    ];

    $result = createSupplier($pdo, $data, $_SESSION['user_id']);

    if ($result['success']) {
        if ($isHtmx) {
            $_SESSION['highlight_id'] = $result['id'];
            header('HX-Trigger: ' . json_encode([
                'refreshSuppliers' => '1',
                'closeModal'       => 'Supplier added.',
            ]));
            header('Content-Type: text/html; charset=utf-8');
            echo '<div class="success"><p>' . htmlspecialchars($result['message']) . '</p></div>';
            exit;
        }
        $_SESSION['success_message'] = $result['message'];
        header('Location: manage_suppliers.php?highlight_id=' . urlencode((string)$result['id']));
        exit;
    } else {
        $errors[] = $result['message'];
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');

$supplier_account_code = isset($_POST['supplier_account_code']) ? $_POST['supplier_account_code'] : '';
$supplier_name = isset($_POST['supplier_name']) ? $_POST['supplier_name'] : '';
$contact_person = isset($_POST['contact_person']) ? $_POST['contact_person'] : '';
$phone = isset($_POST['phone']) ? $_POST['phone'] : '';
$email = isset($_POST['email']) ? $_POST['email'] : '';
$supplier_information = isset($_POST['supplier_information']) ? $_POST['supplier_information'] : '';
?>
<?php if (!$isHtmx): ?>
<h1>Add New Supplier</h1>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!$isHtmx && isset($_SESSION['success_message'])): ?>
<div class="success">
    <p><?php echo htmlspecialchars($_SESSION['success_message']); ?></p>
</div>
<?php unset($_SESSION['success_message']); ?>
<?php endif; ?>

<div class="form-container">
    <form action="add_supplier.php" method="POST" <?php echo $isHtmx ? 'hx-post="add_supplier.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <?php renderInput('text', 'supplier_account_code', 'Supplier Account Code', htmlspecialchars($supplier_account_code), true, ['maxlength' => 20, 'pattern' => '^[a-zA-Z0-9_\-]+$', 'title' => 'Letters, numbers, underscore, hyphen only.']); ?>
        <small>This becomes the per-supplier Liability sub-account code under the Accounts Payable parent (<?php echo htmlspecialchars($supplierConfig['accounts_payable_parent_code'] ?? '2110'); ?>).</small>
        <?php renderInput('text', 'supplier_name', 'Supplier Name', htmlspecialchars($supplier_name), true); ?>
        <?php renderInput('text', 'contact_person', 'Contact Person', htmlspecialchars($contact_person)); ?>
        <?php renderInput('tel', 'phone', 'Phone Number', htmlspecialchars($phone)); ?>
        <?php renderInput('email', 'email', 'Email Address', htmlspecialchars($email)); ?>
        <?php renderTextarea('supplier_information', 'Supplier Information (Address, Notes, etc.)', htmlspecialchars($supplier_information)); ?>

        <div class="button-group">
            <button type="submit" class="button">Add Supplier</button>
            <?php if (!$isHtmx): ?>
            <a href="manage_suppliers.php" class="button">Cancel</a>
            <?php endif; ?>
        </div>
    </form>
</div>
<style>
    #supplier_information {
        height: 150px;
    }
</style>
<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>