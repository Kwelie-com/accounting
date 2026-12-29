<?php

if (isset($_GET['action']) && $_GET['action'] === 'get_client_details' && isset($_GET['client_id'])) {
    require_once(__DIR__ . '/components/auth.php');
    require_once(CORE_PATH . 'core_clients.php');
    header('Content-Type: application/json');

if (isset($_GET['action']) && $_GET['action'] === 'get_client_details' && isset($_GET['client_id'])) {
    header('Content-Type: application/json');
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $clientId = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT);
    if ($clientId) {
        require_once('../config/config.php');
        $client = getClient($pdo, $clientId);
        if ($client) {
            echo json_encode(['success' => true, 'data' => $client]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Client not found.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid Client ID.']);
    }
    exit;
}

}


require_once('components/auth.php');
require_once(CORE_PATH . 'core_clients.php');

$errors = [];
$success = '';

$docType = $_GET['type'] ?? 'job_card';
if (!in_array($docType, ['job_card', 'delivery_note'])) {
    $docType = 'job_card';
}
$docTypeLabel = ucfirst(str_replace('_', ' ', $docType));

if (!checkRole(['client_processes_add'])) {
    $_SESSION['error_message_process'] = $_SESSION['error_message'] ?? "Access denied to add a new $docTypeLabel.";
    header('Location: client_processes.php');
    exit;
}

$formData = $_SESSION['add_process_form_data'] ?? [];
unset($_SESSION['add_process_form_data']);

$clientId = $formData['client_id'] ?? '';
$attentionName = $formData['attention_name'] ?? '';
$attentionNumber = $formData['attention_number'] ?? '';
$date = $formData['date'] ?? date('Y-m-d');
$orderNumber = $formData['order_number'] ?? '';
$supplierNumber = $formData['supplier_number'] ?? '';
$notes = $formData['notes'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientId = trim($_POST['client_id']);
    $attentionName = trim($_POST['attention_name']);
    $attentionNumber = trim($_POST['attention_number']);
    $date = trim($_POST['date']);
    $orderNumber = trim($_POST['order_number']);
    $supplierNumber = trim($_POST['supplier_number']);
    $notes = trim($_POST['notes']);

    if (empty($clientId) || empty($date)) {
        $errors[] = "Client and Date are required fields.";
    }

    $data = [
        'client_id' => $clientId,
        'client_request_id' => null,
        'document_type' => $docType,
        'attention_name' => $attentionName,
        'attention_number' => $attentionNumber,
        'date' => $date,
        'order_number' => $orderNumber,
        'supplier_number' => $supplierNumber,
        'notes' => $notes
    ];

    if (empty($errors)) {
        $result = createClientProcess($pdo, $data, $_SESSION['user_id']);
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
            header('Location: client_processes.php?highlight_id=' . $result['id']);
            exit;
        } else {
            $errors[] = $result['message'];
            $_SESSION['add_process_form_data'] = $_POST;
        }
    } else {
        $_SESSION['add_process_form_data'] = $_POST;
    }
}

require_once('components/header.php');
require_once('components/form_component.php');

$clients = listClients($pdo, [], 1, 10000)['data'];
$clientOptions = [];
foreach ($clients as $c) {
    $clientOptions[$c['id']] = $c['client_name'] . ' (' . $c['client_account_code'] . ')';
}
?>
<style>
.form-container {
    max-width: 100% !important;
    width: 100%;
}
.top-info-flex {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 15px;
}
.top-info-flex > div {
    flex: 1;
    min-width: 200px;
}
.top-info-flex label {
    display: block;
    margin-bottom: 5px;
}
.top-info-flex input, .top-info-flex select {
    width: 100%;
    box-sizing: border-box;
}
</style>
<h1>Add New <?php echo $docTypeLabel; ?></h1>
<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>
<div class="form-container">
    <form action="add_process_document.php?type=<?php echo $docType; ?>" method="POST" id="process-form">
        <div class="top-info-flex">
            <div><?php renderSelect('client_id', 'Client', $clientOptions, htmlspecialchars($clientId), true); ?></div>
            <div><?php renderInput('text', 'attention_name', 'Attention (Name)', htmlspecialchars($attentionName)); ?></div>
            <div><?php renderInput('text', 'attention_number', 'Attention (Number)', htmlspecialchars($attentionNumber)); ?></div>
            <div><?php renderInput('date', 'date', 'Date', htmlspecialchars($date), true); ?></div>
        </div>
        <div class="top-info-flex">
            <div><?php renderInput('text', 'order_number', 'Order Number', htmlspecialchars($orderNumber)); ?></div>
            <div><?php renderInput('text', 'supplier_number', 'Supplier Number', htmlspecialchars($supplierNumber)); ?></div>
            <div style="flex-grow: 2;"></div>
        </div>
        <h3>Notes</h3>
        <?php renderTextarea('notes', 'Notes', htmlspecialchars($notes)); ?>
        <p style="margin-top: 20px;"><em>Note: Manually created process documents do not contain an item list. To include items, please convert a Quote, Estimate, or Pro Forma document instead.</em></p>
        <div class="button-group" style="margin-top: 20px;">
            <button type="submit" class="button">Create <?php echo $docTypeLabel; ?></button>
            <a href="client_processes.php" class="button">Cancel</a>
        </div>
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const clientSelect = document.getElementById('client_id');
    if (clientSelect) {
        clientSelect.addEventListener('change', function() {
            const clientId = this.value;
            if (!clientId) return;
            fetch(`add_process_document.php?action=get_client_details&client_id=${clientId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('attention_name').value = data.data.client_name || '';
                        document.getElementById('attention_number').value = data.data.phone || '';
                    }
                })
                .catch(error => console.error('Error fetching client details:', error));
        });
    }
});
</script>
<?php require_once('components/footer.php'); ?>
