<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');
$supplierConfig = require_once(CONFIG_PATH . 'supplier/config.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['success_message'], $_SESSION['error_message'], $_SESSION['error_message_supplier']);
}
$errors = [];

if (!checkRole(['suppliers_edit'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied to edit suppliers.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $_SESSION['error_message_supplier'] = $_SESSION['error_message'] ?? 'Access denied to edit suppliers.';
    unset($_SESSION['error_message']);
    header('Location: manage_suppliers.php');
    exit;
}

$supplierId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$supplierId) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Invalid supplier ID.</p></div>';
        exit;
    }
    $_SESSION['error_message_supplier'] = 'Invalid supplier ID.';
    header('Location: manage_suppliers.php');
    exit;
}

$supplier = getSupplier($pdo, $supplierId);
if (!$supplier) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Supplier not found.</p></div>';
        exit;
    }
    $_SESSION['error_message_supplier'] = 'Supplier not found.';
    header('Location: manage_suppliers.php');
    exit;
}

$supplier_account_code = $supplier['supplier_account_code'] ?? '';
$supplier_name = $supplier['supplier_name'] ?? '';
$contact_person = $supplier['contact_person'] ?? '';
$phone = $supplier['phone'] ?? '';
$email = $supplier['email'] ?? '';
$supplier_information = $supplier['supplier_information'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('manage_suppliers.php');
    $supplier_name = trim($_POST['supplier_name']);
    $contact_person = trim($_POST['contact_person']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $supplier_information = trim($_POST['supplier_information']);

    $data = [
        'supplier_name' => $supplier_name,
        'contact_person' => $contact_person,
        'phone' => $phone,
        'email' => $email,
        'supplier_information' => $supplier_information,
    ];

    $result = updateSupplier($pdo, $supplierId, $data, $_SESSION['user_id']);

    if ($result['success']) {
        if ($isHtmx) {
            $_SESSION['highlight_id'] = $supplierId;
            header('HX-Trigger: ' . json_encode([
                'refreshSuppliers' => '1',
                'closeModal'        => 'Supplier updated.',
            ]));
            header('Content-Type: text/html; charset=utf-8');
            echo '<div class="success"><p>' . htmlspecialchars($result['message']) . '</p></div>';
            exit;
        }
        $_SESSION['success_message'] = $result['message'];
        header('Location: manage_suppliers.php?highlight_id=' . urlencode((string)$supplierId));
        exit;
    } else {
        $errors[] = $result['message'];
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');
?>
<?php if (!$isHtmx): ?>
<h1>Edit Supplier: <?php echo htmlspecialchars($supplier_name); ?> (<?php echo htmlspecialchars($supplier_account_code); ?>)</h1>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>

<div class="form-container">
    <form action="edit_supplier.php?id=<?php echo urlencode((string)$supplierId); ?>" method="POST" <?php echo $isHtmx ? 'hx-post="edit_supplier.php?id=' . urlencode((string)$supplierId) . '" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <label for="supplier_account_code_display">Supplier Account Code</label>
        <input type="text" id="supplier_account_code_display" value="<?php echo htmlspecialchars($supplier_account_code); ?>" disabled>
        <small>The Liability sub-account code cannot be changed after creation.</small>

        <?php renderInput('text', 'supplier_name', 'Supplier Name', htmlspecialchars($supplier_name), true); ?>
        <?php renderInput('text', 'contact_person', 'Contact Person', htmlspecialchars($contact_person)); ?>
        <?php renderInput('tel', 'phone', 'Phone Number', htmlspecialchars($phone)); ?>
        <?php renderInput('email', 'email', 'Email Address', htmlspecialchars($email)); ?>

        <?php renderTextarea('supplier_information', 'Supplier Information (Address, Notes, etc.)', htmlspecialchars($supplier_information)); ?>

        <div class="button-group">
            <button type="submit" class="button">Save Changes</button>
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