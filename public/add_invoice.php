<?php
if (isset($_GET['action'])) {
    require_once(__DIR__ . '/components/auth.php');
    require_once(CORE_PATH . 'core_clients.php');
    header('Content-Type: application/json');

    if ($_GET['action'] === 'get_client_details' && isset($_GET['client_id'])) {
        $clientId = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT);
        if ($clientId) {
            $client = getClient($pdo, $clientId);
            echo json_encode($client ? ['success' => true, 'data' => $client] : ['success' => false, 'message' => 'Client not found.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid Client ID.']);
        }
        exit;
    }

    if ($_GET['action'] === 'manage_predefined_items') {
        if (!isset($_SESSION['user_id'])) {
            echo json_encode(['success' => false, 'message' => 'Authentication required.']);
            exit;
        }
        $ajaxUserId = (int)$_SESSION['user_id'];
        $response = ['success' => false, 'message' => 'Invalid predefined item action.'];

        if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['sub_action']) && $_GET['sub_action'] === 'list') {
            $items = listPredefinedItems($pdo);
            $response = ['success' => true, 'items' => $items ?: []];
        } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sub_action'])) {
            if ($_POST['sub_action'] === 'add') {
                $desc = trim($_POST['description'] ?? '');
                $price = floatval($_POST['unit_price'] ?? 0);
                $result = createPredefinedItem($pdo, $desc, $price, $ajaxUserId);
                $response = $result;
                if($result['success']) {
                    $response['items'] = listPredefinedItems($pdo) ?: [];
                }
            } elseif ($_POST['sub_action'] === 'delete' && isset($_POST['item_id'])) {
                $itemId = intval($_POST['item_id']);
                $result = deletePredefinedItem($pdo, $itemId, $ajaxUserId);
                $response = $result;
                if($result['success']) {
                    $response['items'] = listPredefinedItems($pdo) ?: [];
                }
            }
        }
        echo json_encode($response);
        exit;
    }
}

require_once('components/auth.php');
require_once(CORE_PATH . 'core_clients.php');

$errors = [];
$success = '';

if (!checkRole(['client_invoices_add'])) {
    $_SESSION['error_message_invoice'] = $_SESSION['error_message'] ?? "Access denied to add invoices.";
    header('Location: client_invoices.php');
    exit;
}

$formData = $_SESSION['add_invoice_form_data'] ?? [];
unset($_SESSION['add_invoice_form_data']);

$items = [['description' => '', 'quantity' => 1, 'unit_price' => 0]];
$clientId = $formData['client_id'] ?? '';
$attentionName = $formData['attention_name'] ?? '';
$attentionNumber = $formData['attention_number'] ?? '';
$date = $formData['date'] ?? date('Y-m-d');
$dueDate = $formData['due_date'] ?? date('Y-m-d', strtotime('+30 days'));
$notes = $formData['notes'] ?? '';
$orderNumber = $formData['order_number'] ?? '';
$supplierNumber = $formData['supplier_number'] ?? '';
$processId = null;

$fromProcessId = filter_input(INPUT_GET, 'from_process_id', FILTER_VALIDATE_INT);
if ($fromProcessId && empty($_POST)) {
    $process = getClientProcess($pdo, $fromProcessId);
    if ($process) {
        $processId = $fromProcessId;
        $clientId = $process['client_id'];
        $attentionName = $process['attention_name'];
        $attentionNumber = $process['attention_number'];
        $orderNumber = $process['order_number'];
        $supplierNumber = $process['supplier_number'];
        $notes = $process['notes'];

        if (!empty($process['client_request_id'])) {
            $originalRequest = getClientRequest($pdo, $process['client_request_id']);
            if ($originalRequest && !empty($originalRequest['items'])) {
                $items = $originalRequest['items'];
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientId = trim($_POST['client_id']);
    $attentionName = trim($_POST['attention_name']);
    $attentionNumber = trim($_POST['attention_number']);
    $date = trim($_POST['date']);
    $dueDate = trim($_POST['due_date']);
    $notes = trim($_POST['notes']);
    $orderNumber = trim($_POST['order_number']);
    $supplierNumber = trim($_POST['supplier_number']);
    $processId = filter_input(INPUT_POST, 'process_id', FILTER_VALIDATE_INT);

    $postedItems = [];
    $hasVat = false;
    if (isset($_POST['item_description']) && is_array($_POST['item_description'])) {
        for ($i = 0; $i < count($_POST['item_description']); $i++) {
            if (!empty($_POST['item_description'][$i])) {
                $vatRateId = intval($_POST['item_vat_rate_id'][$i] ?? 0);
                if ($vatRateId > 0) {
                    $hasVat = true;
                }
                $postedItems[] = [
                    'description' => trim($_POST['item_description'][$i]),
                    'quantity' => floatval($_POST['item_quantity'][$i] ?? 1),
                    'unit_price' => floatval($_POST['item_unit_price'][$i] ?? 0),
                    'vat_rate_id' => $vatRateId,
                ];
            }
        }
    }
    if (empty($postedItems)){
        $errors[] = "At least one item is required.";
    }
    if (!getFinancialPeriodIdByDate($pdo, $date)) {
        $errors[] = "The selected invoice date does not fall within an open financial period.";
    }
    if ($hasVat && !isDateInOpenVATPeriod($pdo, $date)) {
        $errors[] = "The selected invoice date does not fall within an open VAT period, which is required for items with VAT.";
    }

    $data = [
        'client_id' => $clientId,
        'client_process_id' => $processId,
        'attention_name' => $attentionName,
        'attention_number' => $attentionNumber,
        'date' => $date,
        'due_date' => $dueDate,
        'notes' => $notes,
        'order_number' => $orderNumber,
        'supplier_number' => $supplierNumber,
        'items' => $postedItems
    ];

    if(empty($errors)) {
        $result = createClientInvoice($pdo, $data, $_SESSION['user_id']);
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
            header('Location: client_invoices.php?highlight_id=' . $result['id']);
            exit;
        } else {
            $errors[] = $result['message'];
            $_SESSION['add_invoice_form_data'] = $_POST;
            $items = $postedItems;
        }
    } else {
        $_SESSION['add_invoice_form_data'] = $_POST;
        $items = $postedItems;
    }
}

require_once('components/header.php');
require_once('components/form_component.php');
$clientConfig = require_once(CONFIG_PATH . 'client/config.php');

$vatRates = listVATRates($pdo);
$allowedDateRanges = getAllowedTransactionDateRanges($pdo);

$defaultVatRateId = 0;
foreach ($vatRates as $rate) {
    if (!empty($rate['is_default']) && $rate['is_default'] == 1) {
        $defaultVatRateId = (int)$rate['id'];
        break;
    }
}

$clients = listClients($pdo, [], 1, 10000)['data'];
$clientOptions = [];
foreach ($clients as $c) {
    $clientOptions[$c['id']] = $c['client_name'] . ' (' . $c['client_account_code'] . ')';
}
?>
<style>
.form-container { max-width: 100% !important; width: 100%; }
.top-info-flex { display: flex; flex-wrap: wrap; gap: 15px; margin-bottom: 15px; }
.top-info-flex > div { flex: 1; min-width: 200px; }
.top-info-flex label { display: block; margin-bottom: 5px; }
.top-info-flex input, .top-info-flex select { width: 100%; box-sizing: border-box; }
.item-description-cell-content { display: flex; align-items: flex-start; }
.item-reorder-controls { display: flex; flex-direction: column; align-items: center; justify-content: center; margin-right: 5px; padding-top: 5px; }
.item-reorder-controls button { padding: 0px 4px; font-size: 0.8em; line-height: 1; margin-bottom: 2px; background-color: #6c757d; min-width: auto; }
.item-reorder-controls button:hover { background-color: #5a6268; }
.item-reorder-controls button:disabled { background-color: #ced4da; cursor: not-allowed; opacity: 0.5; }
.item-description-container { position: relative; display: flex; align-items: flex-start; flex-grow: 1; }
.item-description-container textarea { flex-grow: 1; margin-right: 5px; }
.select-predefined-item-icon { font-size: 1.2em; cursor: pointer; padding: 5px; color: #0A58CA; user-select: none; }
.select-predefined-item-icon:hover { color: #0056b3; }
.predefined-modal { display: none; position: fixed; z-index: 2000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.5); }
.predefined-modal-content { background-color: #fefefe; margin: 10% auto; padding: 20px; border: 1px solid #888; width: 80%; max-width: 600px; border-radius: 5px; position: relative; }
.predefined-modal-close { color: #aaa; float: right; font-size: 28px; font-weight: bold; position: absolute; right: 15px; top: 10px; }
.predefined-modal-close:hover, .predefined-modal-close:focus { color: black; text-decoration: none; cursor: pointer; }
#predefined-items-list { max-height: 200px; overflow-y: auto; border: 1px solid #ddd; margin-bottom: 10px; }
#predefined-items-list div { padding: 8px; border-bottom: 1px solid #eee; cursor: pointer; display: flex; justify-content: space-between; align-items: center; }
#predefined-items-list div:hover { background-color: #f0f0f0; }
#predefined-items-list div .delete-predefined { color: red; font-weight: bold; cursor: pointer; padding: 0 5px; }
.item-actions button { padding: 3px 6px; font-size: 0.9em; margin: 0 2px; }
</style>
<h1>Add New Invoice</h1>
<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>
<div class="form-container">
    <form action="add_invoice.php" method="POST" id="invoice-form">
        <input type="hidden" name="process_id" value="<?php echo htmlspecialchars($processId ?? ''); ?>">
        <div class="top-info-flex">
            <div><?php renderSelect('client_id', 'Client', $clientOptions, htmlspecialchars($clientId), true); ?></div>
            <div><?php renderInput('text', 'attention_name', 'Attention (Name)', htmlspecialchars($attentionName)); ?></div>
            <div><?php renderInput('text', 'attention_number', 'Attention (Number)', htmlspecialchars($attentionNumber)); ?></div>
            <div><?php renderInput('date', 'date', 'Date', htmlspecialchars($date), true); ?></div>
        </div>
        <div class="top-info-flex">
            <div><?php renderInput('text', 'order_number', 'Order Number', htmlspecialchars($orderNumber)); ?></div>
            <div><?php renderInput('text', 'supplier_number', 'Supplier Number', htmlspecialchars($supplierNumber)); ?></div>
            <div><?php renderInput('date', 'due_date', 'Due Date', htmlspecialchars($dueDate)); ?></div>
            <div style="flex-grow: 1;"></div>
        </div>
        <h3>Items</h3>
        <div class="table-scroll">
        <table id="items-table" style="width:100%;">
            <thead>
                <tr>
                    <th>Description <button type="button" id="manage-predefined-global-btn" class="button button-sm" style="margin-left: 5px;">Manage Items</button></th>
                    <th style="width:80px;">Qty</th>
                    <th style="width:100px;">Unit Price</th>
                    <th style="width:120px;">VAT Rate</th>
                    <th style="width:100px;">Line Total</th>
                    <th style="width:80px;">Action</th>
                </tr>
            </thead>
            <tbody id="items-tbody">
                <?php foreach ($items as $index => $item): ?>
                <tr class="item-row" data-row-index="<?php echo $index; ?>">
                    <td>
                        <div class="item-description-cell-content">
                            <div class="item-reorder-controls">
                                <button type="button" class="button move-up-btn" title="Move Up">▲</button>
                                <button type="button" class="button move-down-btn" title="Move Down">▼</button>
                            </div>
                            <div class="item-description-container">
                                <textarea name="item_description[]" class="item-description" rows="3" required><?php echo htmlspecialchars($item['description'] ?? ''); ?></textarea>
                                <span class="select-predefined-item-icon" title="Select Predefined Item">🛒</span>
                            </div>
                        </div>
                    </td>
                    <td><input type="number" name="item_quantity[]" class="item-quantity" value="<?php echo htmlspecialchars($item['quantity'] ?? 1); ?>" min="0.01" step="0.01" required></td>
                    <td><input type="number" name="item_unit_price[]" class="item-unit-price" value="<?php echo htmlspecialchars($item['unit_price'] ?? 0); ?>" min="0" step="0.01" required></td>
                    <td>
                        <select name="item_vat_rate_id[]" class="item-vat-rate">
                            <option value="0" data-rate="0">No VAT</option>
                            <?php foreach ($vatRates as $rate): ?>
                            <option value="<?php echo $rate['id']; ?>" data-rate="<?php echo $rate['rate_value']; ?>" <?php echo (($item['vat_rate_id'] ?? $defaultVatRateId) == $rate['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($rate['rate_name']) . ' (' . $rate['rate_value'] . '%)'; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td><input type="text" class="item-line-total" readonly style="background-color: #e9ecef;"></td>
                    <td class="item-actions"><button type="button" class="button delete-button delete-item-btn">Delete</button></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <button type="button" id="add-item-btn" class="button" style="margin-top:10px;">Add Item</button>
        <div style="text-align: right; margin-top: 20px; font-weight: bold;">
            <p>Subtotal: <span id="subtotal-amount">0.00</span></p>
            <p>VAT Total: <span id="vat-total-amount">0.00</span></p>
            <p>Grand Total: <span id="grand-total-amount">0.00</span></p>
        </div>
        <?php renderTextarea('notes', 'Notes', htmlspecialchars($notes)); ?>
        <div class="button-group">
            <button type="submit" class="button">Create Invoice</button>
            <a href="client_invoices.php" class="button">Cancel</a>
        </div>
    </form>
</div>
<div id="predefined-items-modal" class="predefined-modal">
    <div class="predefined-modal-content">
        <span class="predefined-modal-close" id="close-predefined-modal-btn">×</span>
        <h2>Predefined Items</h2>
        <div id="predefined-items-list"></div>
        <hr>
        <h4>Add New Predefined Item</h4>
        <div>
            <label for="new-predefined-desc">Description:</label>
            <textarea id="new-predefined-desc" rows="2" style="width:98%;"></textarea>
        </div>
        <div>
            <label for="new-predefined-price">Unit Price:</label>
            <input type="number" id="new-predefined-price" step="0.01" min="0">
        </div>
        <button type="button" id="add-new-predefined-btn" class="button" style="margin-top:10px;">Add Item</button>
        <div id="predefined-item-message" style="margin-top:10px;"></div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const defaultVatRateIdJS = <?php echo json_encode($defaultVatRateId); ?>;
    const itemsTbody = document.getElementById('items-tbody');
    const addItemBtn = document.getElementById('add-item-btn');
    let currentRowForPredefined = null;
    const predefinedModal = document.getElementById('predefined-items-modal');
    const closePredefinedModalBtn = document.getElementById('close-predefined-modal-btn');
    const predefinedItemsListDiv = document.getElementById('predefined-items-list');
    const addNewPredefinedBtn = document.getElementById('add-new-predefined-btn');
    const newPredefinedDescInput = document.getElementById('new-predefined-desc');
    const newPredefinedPriceInput = document.getElementById('new-predefined-price');
    const predefinedItemMessage = document.getElementById('predefined-item-message');
    const managePredefinedGlobalBtn = document.getElementById('manage-predefined-global-btn');
    const allowedDateRanges = <?php echo json_encode($allowedDateRanges); ?>;

    function isDateAllowed(dateStr) {
        if (!dateStr) return false;
        const testDate = new Date(dateStr + 'T00:00:00');
        for (const range of allowedDateRanges) {
            const startDate = new Date(range.start + 'T00:00:00');
            const endDate = new Date(range.end + 'T00:00:00');
            if (testDate >= startDate && testDate <= endDate) {
                return true;
            }
        }
        return false;
    }

    document.getElementById('date').addEventListener('change', function() {
        if (!isDateAllowed(this.value)) {
            alert('The selected date is not within an open financial or VAT period.');
            this.value = '';
        }
    });

    function displayPredefinedItemMessage(message, isSuccess) {
        predefinedItemMessage.textContent = message;
        predefinedItemMessage.style.color = isSuccess ? 'green' : 'red';
        setTimeout(() => { predefinedItemMessage.textContent = ''; }, 3000);
    }

    function loadPredefinedItems() {
        fetch('add_invoice.php?action=manage_predefined_items&sub_action=list&_=' + Date.now())
            .then(response => response.json())
            .then(data => {
                predefinedItemsListDiv.innerHTML = '';
                if (data.success && data.items && Array.isArray(data.items) && data.items.length > 0) {
                    data.items.forEach(item => {
                        const itemDiv = document.createElement('div');
                        itemDiv.innerHTML = `<span>${item.description} (${parseFloat(item.unit_price).toFixed(2)})</span><span class="delete-predefined" data-id="${item.id}" title="Delete Item">×</span>`;
                        itemDiv.addEventListener('click', (e) => {
                            if (e.target.classList.contains('delete-predefined')) return;
                            if (currentRowForPredefined) {
                                currentRowForPredefined.querySelector('.item-description').value = item.description;
                                currentRowForPredefined.querySelector('.item-unit-price').value = parseFloat(item.unit_price).toFixed(2);
                                predefinedModal.style.display = 'none';
                                calculateTotals();
                            }
                        });
                        itemDiv.querySelector('.delete-predefined').addEventListener('click', (e) => {
                            e.stopPropagation();
                            if (confirm('Are you sure?')) deletePredefinedItem(item.id);
                        });
                        predefinedItemsListDiv.appendChild(itemDiv);
                    });
                } else {
                    predefinedItemsListDiv.innerHTML = `<p>${data.message || 'No items found.'}</p>`;
                }
            }).catch(error => console.error('Error loading predefined items:', error));
    }

    function addPredefinedItem() {
        const desc = newPredefinedDescInput.value.trim();
        const price = newPredefinedPriceInput.value.trim();
        if (!desc) { displayPredefinedItemMessage('Description is required.', false); return; }
        fetch('add_invoice.php?action=manage_predefined_items', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: `sub_action=add&description=${encodeURIComponent(desc)}&unit_price=${encodeURIComponent(price)}`
        }).then(response => response.json()).then(data => {
            displayPredefinedItemMessage(data.message, data.success);
            if (data.success) {
                newPredefinedDescInput.value = '';
                newPredefinedPriceInput.value = '';
                loadPredefinedItems();
            }
        }).catch(error => console.error('Error adding predefined item:', error));
    }

    function deletePredefinedItem(itemId) {
        fetch('add_invoice.php?action=manage_predefined_items', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: `sub_action=delete&item_id=${itemId}`
        }).then(response => response.json()).then(data => {
            displayPredefinedItemMessage(data.message, data.success);
            if (data.success) loadPredefinedItems();
        }).catch(error => console.error('Error deleting predefined item:', error));
    }

    if (managePredefinedGlobalBtn) managePredefinedGlobalBtn.addEventListener('click', () => {
        currentRowForPredefined = null;
        loadPredefinedItems();
        predefinedModal.style.display = 'block';
    });
    if (closePredefinedModalBtn) closePredefinedModalBtn.onclick = () => { predefinedModal.style.display = 'none'; };
    if (addNewPredefinedBtn) addNewPredefinedBtn.addEventListener('click', addPredefinedItem);

    function calculateTotals() {
        let subtotal = 0, vatTotal = 0;
        itemsTbody.querySelectorAll('.item-row').forEach(row => {
            const qty = parseFloat(row.querySelector('.item-quantity').value) || 0;
            const price = parseFloat(row.querySelector('.item-unit-price').value) || 0;
            const vatSelect = row.querySelector('.item-vat-rate');
            const vatRate = parseFloat(vatSelect.options[vatSelect.selectedIndex].dataset.rate) || 0;
            const lineSub = qty * price;
            const lineVat = lineSub * (vatRate / 100);
            row.querySelector('.item-line-total').value = (lineSub + lineVat).toFixed(2);
            subtotal += lineSub;
            vatTotal += lineVat;
        });
        document.getElementById('subtotal-amount').textContent = subtotal.toFixed(2);
        document.getElementById('vat-total-amount').textContent = vatTotal.toFixed(2);
        document.getElementById('grand-total-amount').textContent = (subtotal + vatTotal).toFixed(2);
    }

    function updateMoveButtonStates() {
        const rows = itemsTbody.querySelectorAll('.item-row');
        rows.forEach((row, index) => {
            const upButton = row.querySelector('.move-up-btn');
            const downButton = row.querySelector('.move-down-btn');
            if (upButton) upButton.disabled = (index === 0);
            if (downButton) downButton.disabled = (index === rows.length - 1);
        });
    }

    function addRowListeners(row) {
        row.querySelectorAll('.item-quantity, .item-unit-price, .item-vat-rate').forEach(input => {
            input.addEventListener('input', calculateTotals);
        });
        row.querySelector('.delete-item-btn').addEventListener('click', function() {
            if (itemsTbody.rows.length > 1) {
                this.closest('.item-row').remove();
                calculateTotals();
                updateMoveButtonStates();
            } else {
                alert("At least one item is required.");
            }
        });
        row.querySelector('.select-predefined-item-icon').addEventListener('click', function() {
            currentRowForPredefined = this.closest('.item-row');
            loadPredefinedItems();
            predefinedModal.style.display = 'block';
        });
        row.querySelector('.move-up-btn').addEventListener('click', function() {
            const currentRow = this.closest('.item-row');
            if (currentRow.previousElementSibling) {
                itemsTbody.insertBefore(currentRow, currentRow.previousElementSibling);
                updateMoveButtonStates();
            }
        });
        row.querySelector('.move-down-btn').addEventListener('click', function() {
            const currentRow = this.closest('.item-row');
            if (currentRow.nextElementSibling) {
                itemsTbody.insertBefore(currentRow.nextElementSibling, currentRow);
                updateMoveButtonStates();
            }
        });
    }

    if (addItemBtn) {
        addItemBtn.addEventListener('click', function() {
            const newRowHtml = `
                <tr class="item-row">
                    <td>
                        <div class="item-description-cell-content">
                            <div class="item-reorder-controls">
                                <button type="button" class="button move-up-btn" title="Move Up">▲</button>
                                <button type="button" class="button move-down-btn" title="Move Down">▼</button>
                            </div>
                            <div class="item-description-container">
                                <textarea name="item_description[]" class="item-description" rows="3" required></textarea>
                                <span class="select-predefined-item-icon" title="Select Predefined Item">🛒</span>
                            </div>
                        </div>
                    </td>
                    <td><input type="number" name="item_quantity[]" class="item-quantity" value="1" min="0.01" step="0.01" required></td>
                    <td><input type="number" name="item_unit_price[]" class="item-unit-price" value="0" min="0" step="0.01" required></td>
                    <td>
                        <select name="item_vat_rate_id[]" class="item-vat-rate">
                            <option value="0" data-rate="0">No VAT</option>
                            <?php foreach ($vatRates as $rate): ?>
                            <option value="<?php echo $rate['id']; ?>" data-rate="<?php echo $rate['rate_value']; ?>" ${defaultVatRateIdJS == <?php echo $rate['id']; ?> ? 'selected' : ''}>
                                <?php echo htmlspecialchars($rate['rate_name']) . ' (' . $rate['rate_value'] . '%)'; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td><input type="text" class="item-line-total" readonly style="background-color: #e9ecef;"></td>
                    <td class="item-actions"><button type="button" class="button delete-button delete-item-btn">Delete</button></td>
                </tr>`;
            itemsTbody.insertAdjacentHTML('beforeend', newRowHtml);
            addRowListeners(itemsTbody.lastElementChild);
            updateMoveButtonStates();
        });
    }

    itemsTbody.querySelectorAll('.item-row').forEach(addRowListeners);
    calculateTotals();
    updateMoveButtonStates();

    window.onclick = (event) => { if (event.target == predefinedModal) predefinedModal.style.display = "none"; };

    const clientSelect = document.getElementById('client_id');
    if (clientSelect) {
        clientSelect.addEventListener('change', function() {
            const clientId = this.value;
            if (!clientId) return;
            fetch(`add_invoice.php?action=get_client_details&client_id=${clientId}`)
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
<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>
