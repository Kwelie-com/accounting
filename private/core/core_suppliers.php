<?php
require_once(CORE_PATH . 'audit_logs.php');
require_once(CORE_PATH . 'error_handling.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'transactions.php');
require_once(CORE_PATH . 'journal_entries.php');
require_once(CORE_PATH . 'vat_rates.php');
require_once(CORE_PATH . 'financial_periods.php');

function getSupplierModuleId(PDO $pdo): int {
    $stmt = $pdo->prepare("SELECT id FROM modules WHERE path = 'Supplier'");
    $stmt->execute();
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : 0;
}

function createSupplier(PDO $pdo, array $data, int $userId): array {
    $supplierConfig = require(CONFIG_PATH . 'supplier/config.php');
    $apParentCode = $supplierConfig['accounts_payable_parent_code'];
    $requiredFields = ['supplier_name', 'supplier_account_code'];
    foreach ($requiredFields as $field) {
        if (empty(trim($data[$field]))) {
            return ['success' => false, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' is required.'];
        }
    }
    if (!preg_match('/^[a-zA-Z0-9_-]+$/', $data['supplier_account_code'])) {
        return ['success' => false, 'message' => 'Supplier Account Code can only contain letters, numbers, underscores, and hyphens.'];
    }
    if (strlen($data['supplier_account_code']) > 20) {
        return ['success' => false, 'message' => 'Supplier Account Code max 20 chars.'];
    }
    try {
        $pdo->beginTransaction();
        $stmtCheck = $pdo->prepare("SELECT id FROM suppliers WHERE (supplier_account_code = :acc_code OR supplier_name = :name) AND is_deleted = 0");
        $stmtCheck->execute([':acc_code' => $data['supplier_account_code'], ':name' => $data['supplier_name']]);
        if ($stmtCheck->fetch()) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'A supplier with this Account Code or Name already exists.'];
        }
        $apParent = getAccount($pdo, $apParentCode);
        if (empty($apParent)) {
            $pdo->rollBack();
            return ['success' => false, 'message' => "Accounts Payable parent account ($apParentCode) not found."];
        }
        $supplierApAccountCode = $data['supplier_account_code'];
        $supplierApAccountName = trim($data['supplier_name']);
        $supplierApAccountDescription = "Accounts payable for supplier: " . trim($data['supplier_name']);
        $existingApAccount = getAccount($pdo, $supplierApAccountCode);
        if (!$existingApAccount) {
            $accountCreated = createAccount(
                $pdo,
                $supplierApAccountCode,
                $supplierApAccountName,
                'Liability',
                $userId,
                $supplierApAccountDescription,
                $apParentCode,
                false
            );
            if (!$accountCreated) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Failed to create supplier-specific AP account.'];
            }
        } else {
            if (($existingApAccount['name'] !== $supplierApAccountName) || ($existingApAccount['description'] !== $supplierApAccountDescription)) {
                $updateSuccess = updateAccount($pdo, $supplierApAccountCode, $supplierApAccountName, $supplierApAccountDescription, $userId);
                if (!$updateSuccess) {
                    logError($pdo, "Warning: Failed to update existing AP account {$supplierApAccountCode} name/description during supplier creation.", '', 'warning');
                }
            }
            logError($pdo, "Notice: AP account {$supplierApAccountCode} already existed but was potentially updated during supplier creation for " . $data['supplier_name'], '', 'warning');
        }
        $supplierModuleId = getSupplierModuleId($pdo);
        if ($supplierModuleId > 0) {
            $stmtUpdateModule = $pdo->prepare("UPDATE accounts SET module_id = ? WHERE code = ?");
            $stmtUpdateModule->execute([$supplierModuleId, $supplierApAccountCode]);
        }
        $sql = "INSERT INTO suppliers (supplier_account_code, supplier_name, contact_person, phone, email, supplier_information, created_by, created_at, updated_at)
        VALUES (:acc_code, :name, :contact_person, :phone, :email, :info, :user_id, datetime('now'), datetime('now'))";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':acc_code' => $supplierApAccountCode,
            ':name' => trim($data['supplier_name']),
            ':contact_person' => trim($data['contact_person'] ?? ''),
            ':phone' => trim($data['phone'] ?? ''),
            ':email' => trim($data['email'] ?? ''),
            ':info' => trim($data['supplier_information'] ?? ''),
            ':user_id' => $userId,
        ]);
        $supplierId = $pdo->lastInsertId();
        createAuditLog($pdo, $userId, 'create', 'suppliers', $supplierId, "Created supplier: " . $data['supplier_name']);
        $pdo->commit();
        return ['success' => true, 'message' => 'Supplier created successfully.', 'id' => $supplierId];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Supplier DB Error: " . $e->getMessage());
        if ($e->getCode() === '23000') {
            return ['success' => false, 'message' => 'A supplier with this name or account code already exists. Please use a different name or code.'];
        }
        return ['success' => false, 'message' => 'Database error creating supplier. Please try again.'];
    }
}

function getSupplier(PDO $pdo, int $supplierId): ?array {
    try {
        $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$supplierId]);
        $supplier = $stmt->fetch(PDO::FETCH_ASSOC);
        return $supplier ?: null;
    } catch (PDOException $e) {
        logError($pdo, "Get Supplier Error: Supplier ID $supplierId - " . $e->getMessage());
        return null;
    }
}

function updateSupplier(PDO $pdo, int $supplierId, array $data, int $userId): array {
    $requiredFields = ['supplier_name'];
    foreach ($requiredFields as $field) {
        if (empty(trim($data[$field]))) {
            return ['success' => false, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' is required.'];
        }
    }
    try {
        $pdo->beginTransaction();
        $supplier = getSupplier($pdo, $supplierId);
        if (!$supplier) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Supplier not found.'];
        }
        $stmt = $pdo->prepare("SELECT id FROM suppliers WHERE supplier_name = ? AND id != ? AND is_deleted = 0");
        $stmt->execute([trim($data['supplier_name']), $supplierId]);
        if ($stmt->fetch()) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Another supplier with this name already exists.'];
        }
        $sql = "UPDATE suppliers SET
        supplier_name = :name, contact_person = :contact_person, phone = :phone, email = :email,
        supplier_information = :info, updated_at = datetime('now')
        WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':name' => trim($data['supplier_name']),
            ':contact_person' => trim($data['contact_person'] ?? ''),
            ':phone' => trim($data['phone'] ?? ''),
            ':email' => trim($data['email'] ?? ''),
            ':info' => trim($data['supplier_information'] ?? ''),
            ':id' => $supplierId,
        ]);
        if ($supplier['supplier_name'] !== trim($data['supplier_name'])) {
            $newApAccountName = trim($data['supplier_name']);
            $newApAccountDescription = "Accounts payable for supplier: " . trim($data['supplier_name']);
            $updateAccountSuccess = updateAccount($pdo, $supplier['supplier_account_code'], $newApAccountName, $newApAccountDescription, $userId);
            if (!$updateAccountSuccess) {
                logError($pdo, "Warning: Failed to sync AP account name for supplier ID {$supplierId}, AP code {$supplier['supplier_account_code']}", "", "warning");
            }
        }
        createAuditLog($pdo, $userId, 'update', 'suppliers', $supplierId, "Updated supplier: " . $data['supplier_name']);
        $pdo->commit();
        return ['success' => true, 'message' => 'Supplier updated successfully.'];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Update Supplier DB Error: " . $e->getMessage());
        if ($e->getCode() === '23000') {
            return ['success' => false, 'message' => 'Another supplier with this name already exists. Please use a different name.'];
        }
        return ['success' => false, 'message' => 'Database error updating supplier.'];
    }
}

function deleteSupplier(PDO $pdo, int $supplierId, int $userId): array {
    try {
        $supplier = getSupplier($pdo, $supplierId);
        if (!$supplier) {
            return ['success' => false, 'message' => 'Supplier not found.'];
        }
        $supplierConfig = require(MODULES_PATH . 'Supplier/config.php');
        if ($supplier['supplier_account_code'] === $supplierConfig['accounts_payable_parent_code']) {
            return ['success' => false, 'message' => 'Cannot delete the main Accounts Payable supplier record. This is a system configuration issue.'];
        }
        $apBalance = getSupplierBalance($pdo, $supplierId);
        if (abs($apBalance) > 0.004) {
            return ['success' => false, 'message' => 'Cannot delete supplier. Their AP account has an outstanding balance of R' . number_format($apBalance, 2) . '. Settle the balance to R0.00 before deleting.'];
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("UPDATE suppliers SET is_deleted = 1, updated_at = datetime('now') WHERE id = ?");
        $stmt->execute([$supplierId]);
        $stmtAP = $pdo->prepare("UPDATE accounts SET module_id = 0 WHERE code = ?");
        $stmtAP->execute([$supplier['supplier_account_code']]);
        createAuditLog($pdo, $userId, 'delete', 'suppliers', $supplierId, "Deleted supplier: " . $supplier['supplier_name']);
        $pdo->commit();
        return ['success' => true, 'message' => 'Supplier deleted successfully.'];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Delete Supplier Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error deleting supplier.'];
    }
}

function createSupplierOpeningBalance(PDO $pdo, int $supplierId, float $amount, string $date, int $userId): array {
    $supplier = getSupplier($pdo, $supplierId);
    if (!$supplier) {
        return ['success' => false, 'message' => 'Supplier not found.'];
    }
    if (abs($amount) < 0.005) {
        return ['success' => false, 'message' => 'Opening balance amount cannot be zero.'];
    }
    $financialPeriodId = getFinancialPeriodIdByDate($pdo, $date);
    if (!$financialPeriodId) {
        return ['success' => false, 'message' => 'No financial period found for the given date.'];
    }
    $apAccountCode = $supplier['supplier_account_code'];
    $module_id = getSupplierModuleId($pdo);
    $absAmount = abs($amount);
    $pdo->beginTransaction();
    try {
        $jeDescription = "Opening Balance for " . $supplier['supplier_name'];
        $journalEntryId = createJournalEntry($pdo, $jeDescription, $date, $financialPeriodId, $userId);
        if (!$journalEntryId) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Could not create the opening-balance journal entry (the financial period for that date may be closed).'];
        }
        if ($module_id > 0) {
            $pdo->prepare("UPDATE journal_entries SET module_id = ? WHERE id = ?")->execute([$module_id, $journalEntryId]);
        }
        if ($amount > 0) {
            $txId = createTransaction($pdo, $journalEntryId, UNALLOCATED_ACC_CODE, $apAccountCode, $absAmount, "Opening Balance", $date, $financialPeriodId, $userId, $module_id, 0, '', true);
        } else {
            $txId = createTransaction($pdo, $journalEntryId, $apAccountCode, UNALLOCATED_ACC_CODE, $absAmount, "Opening Balance", $date, $financialPeriodId, $userId, $module_id, 0, '', true);
        }
        if (!$txId) {
            $pdo->rollBack();
            $detail = $_SESSION['transaction_error'] ?? '';
            return ['success' => false, 'message' => 'Could not post the opening-balance line.' . ($detail ? ' ' . $detail : '')];
        }
        createAuditLog($pdo, $userId, 'create', 'suppliers', $supplierId, "Added opening balance R" . number_format($amount, 2) . " for supplier: " . $supplier['supplier_name']);
        $pdo->commit();
        return ['success' => true, 'message' => 'Opening balance of R' . number_format($amount, 2) . ' recorded for ' . $supplier['supplier_name'] . '.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Supplier Opening Balance Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to record the opening balance. Please try again.'];
    }
}

function listSuppliers(PDO $pdo, array $filters = [], int $page = 1, int $pageSize = 20): array {
    $offset = ($page - 1) * $pageSize;
    $sqlParams = [];
    $whereClauses = ["s.is_deleted = 0"];
    if (!empty($filters['supplier_account_code'])) {
        $whereClauses[] = "s.supplier_account_code LIKE :supplier_account_code";
        $sqlParams[':supplier_account_code'] = '%' . $filters['supplier_account_code'] . '%';
    }
    if (!empty($filters['supplier_name'])) {
        $whereClauses[] = "s.supplier_name LIKE :supplier_name";
        $sqlParams[':supplier_name'] = '%' . $filters['supplier_name'] . '%';
    }
    if (!empty($filters['email'])) {
        $whereClauses[] = "s.email LIKE :email";
        $sqlParams[':email'] = '%' . $filters['email'] . '%';
    }
    if (!empty($filters['phone'])) {
        $whereClauses[] = "s.phone LIKE :phone";
        $sqlParams[':phone'] = '%' . $filters['phone'] . '%';
    }
    if (!empty($filters['supplier_information'])) {
        $whereClauses[] = "s.supplier_information LIKE :supplier_information";
        $sqlParams[':supplier_information'] = '%' . $filters['supplier_information'] . '%';
    }
    $whereSql = count($whereClauses) > 0 ? "WHERE " . implode(" AND ", $whereClauses) : "";
    $countSql = "SELECT COUNT(*) FROM suppliers s $whereSql";
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($sqlParams);
    $totalRecords = (int)$stmtCount->fetchColumn();
    $orderBy = "s.supplier_name";
    $orderDir = "ASC";
    if (!empty($filters['sort_by'])) {
        $allowedSorts = ['supplier_account_code', 'supplier_name', 'contact_person', 'email', 'phone', 'supplier_information', 'created_at'];
        if (in_array($filters['sort_by'], $allowedSorts)) {
            $orderBy = "s." . $filters['sort_by'];
        }
    }
    if (!empty($filters['sort_order']) && in_array(strtoupper($filters['sort_order']), ['ASC', 'DESC'])) {
        $orderDir = strtoupper($filters['sort_order']);
    }
    $dataSql = "SELECT s.* FROM suppliers s $whereSql ORDER BY $orderBy $orderDir LIMIT :limit OFFSET :offset";
    $stmtData = $pdo->prepare($dataSql);
    foreach ($sqlParams as $key => $value) {
        $stmtData->bindValue($key, $value);
    }
    $stmtData->bindValue(':limit', $pageSize, PDO::PARAM_INT);
    $stmtData->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmtData->execute();
    $suppliers = $stmtData->fetchAll(PDO::FETCH_ASSOC);
    return [
        'data' => $suppliers,
        'total_records' => $totalRecords,
        'current_page' => $page,
        'page_size' => $pageSize,
        'total_pages' => ceil($totalRecords / $pageSize)
    ];
}

function getSupplierDocumentNumber(PDO $pdo, string $docTypeKey): string {
    $supplierConfig = require(CONFIG_PATH . 'supplier/config.php');
    $prefixKeyMap = ['supplier_payment' => 'payment_prefix'];
    $prefixKey = $prefixKeyMap[$docTypeKey] ?? ($docTypeKey . '_prefix');
    $prefix = $supplierConfig[$prefixKey] ?? strtoupper(substr($docTypeKey, 0, 2));
    $padding = $supplierConfig['document_number_padding'] ?? 5;
    $startNumKeyMap = [
        'rfq' => 'purchase_request_start_number',
        'supplier_quote' => 'purchase_request_start_number',
        'purchase_order' => 'purchase_request_start_number',
        'goods_receipt' => 'goods_receipt_start_number',
        'supplier_delivery_note' => 'goods_receipt_start_number',
        'supplier_invoice' => 'supplier_invoice_start_number',
        'debit_note' => 'debit_note_start_number',
        'supplier_payment' => 'payment_start_number',
    ];
    $actualStartNumKey = $startNumKeyMap[$docTypeKey] ?? 'purchase_request_start_number';
    $startNum = $supplierConfig[$actualStartNumKey] ?? 1;
    try {
        $stmt = $pdo->prepare("SELECT next_number FROM document_sequences WHERE doc_type = ?");
        $stmt->execute([$docTypeKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $nextNum = (int)$row['next_number'];
            $updateStmt = $pdo->prepare("UPDATE document_sequences SET next_number = ? WHERE doc_type = ?");
            $updateStmt->execute([$nextNum + 1, $docTypeKey]);
        } else {
            $nextNum = $startNum;
            $insertStmt = $pdo->prepare("INSERT INTO document_sequences (doc_type, next_number) VALUES (?, ?)");
            $insertStmt->execute([$docTypeKey, $nextNum + 1]);
        }
        return $prefix . str_pad($nextNum, $padding, '0', STR_PAD_LEFT);
    } catch (PDOException $e) {
        logError($pdo, "GetNextDocumentNumber Error for $docTypeKey: " . $e->getMessage());
        return $prefix . str_pad(mt_rand(1, 99999), $padding, '0', STR_PAD_LEFT) . "_ERR";
    }
}


function createPurchaseRequest(PDO $pdo, array $data, int $userId): array {
    $requiredFields = ['supplier_id', 'document_type', 'date', 'items'];
    foreach ($requiredFields as $field) {
        if (empty($data[$field])) {
            return ['success' => false, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' is required.'];
        }
    }
    if (!in_array($data['document_type'], ['rfq', 'supplier_quote', 'purchase_order'])) {
        return ['success' => false, 'message' => 'Invalid document type.'];
    }
    if (empty($data['items']) || !is_array($data['items'])) {
        return ['success' => false, 'message' => 'At least one item is required.'];
    }
    $docTypeKey = $data['document_type'];
    try {
        $pdo->beginTransaction();
        $supplier = getSupplier($pdo, (int)$data['supplier_id']);
        if (!$supplier) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Selected supplier not found.'];
        }
        $requestNumber = getSupplierDocumentNumber($pdo, $docTypeKey);
        $totalAmount = 0; $vatTotal = 0;
        foreach ($data['items'] as $item) {
            $itemQuantity = floatval($item['quantity'] ?? 0);
            $itemUnitPrice = floatval($item['unit_price'] ?? 0);
            $itemVatRateId = intval($item['vat_rate_id'] ?? 0);
            $lineSubTotal = $itemQuantity * $itemUnitPrice;
            $lineVatAmount = 0;
            if ($itemVatRateId > 0) {
                $vatRateInfo = getVATRate($pdo, $itemVatRateId);
                if ($vatRateInfo) { $lineVatAmount = $lineSubTotal * (floatval($vatRateInfo['rate_value']) / 100); }
            }
            $totalAmount += $lineSubTotal;
            $vatTotal += $lineVatAmount;
        }
        $grandTotal = $totalAmount + $vatTotal;
        $sql = "INSERT INTO purchase_requests (request_number, supplier_id, document_type, attention_name, attention_number, phone, email, supplier_information, date, valid_date, due_date, notes, total_amount, vat_total, grand_total, status, revision_number, original_request_id, created_by, created_at, updated_at)
        VALUES (:req_num, :supplier_id, :doc_type, :att_name, :att_num, :phone, :email, :sup_info, :date, :valid_date, :due_date, :notes, :total, :vat_total, :grand_total, 'draft', 0, :orig_id, :user_id, datetime('now'), datetime('now'))";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':req_num' => $requestNumber,
            ':supplier_id' => $data['supplier_id'],
            ':doc_type' => $data['document_type'],
            ':att_name' => trim($data['attention_name'] ?? ''),
            ':att_num' => trim($data['attention_number'] ?? ''),
            ':phone' => $supplier['phone'],
            ':email' => $supplier['email'],
            ':sup_info' => $supplier['supplier_information'],
            ':date' => $data['date'],
            ':valid_date' => !empty($data['valid_date']) ? $data['valid_date'] : null,
            ':due_date' => !empty($data['due_date']) ? $data['due_date'] : null,
            ':notes' => trim($data['notes'] ?? ''),
            ':total' => $totalAmount,
            ':vat_total' => $vatTotal,
            ':grand_total' => $grandTotal,
            ':orig_id' => !empty($data['original_request_id']) ? (int)$data['original_request_id'] : null,
            ':user_id' => $userId,
        ]);
        $requestId = $pdo->lastInsertId();
        $itemSql = "INSERT INTO purchase_request_items (request_id, description, quantity, unit_price, vat_rate_id, vat_amount, line_total, order_num)
        VALUES (:req_id, :desc, :qty, :price, :vat_id, :vat_amt, :line_total, :order_num)";
        $itemStmt = $pdo->prepare($itemSql);
        $orderNum = 0;
        foreach ($data['items'] as $item) {
            $orderNum++;
            $itemQuantity = floatval($item['quantity'] ?? 1);
            $itemUnitPrice = floatval($item['unit_price'] ?? 0);
            $itemVatRateId = intval($item['vat_rate_id'] ?? 0);
            $lineSubTotal = $itemQuantity * $itemUnitPrice;
            $lineVatAmount = 0;
            if ($itemVatRateId > 0) {
                $vatRateInfo = getVATRate($pdo, $itemVatRateId);
                if ($vatRateInfo) { $lineVatAmount = $lineSubTotal * (floatval($vatRateInfo['rate_value']) / 100); }
            }
            $lineTotalWithVat = $lineSubTotal + $lineVatAmount;
            $itemStmt->execute([
                ':req_id' => $requestId,
                ':desc' => trim($item['description']),
                ':qty' => $itemQuantity,
                ':price' => $itemUnitPrice,
                ':vat_id' => ($itemVatRateId > 0 ? $itemVatRateId : null),
                ':vat_amt' => $lineVatAmount,
                ':line_total' => $lineTotalWithVat,
                ':order_num' => $orderNum,
            ]);
        }
        createAuditLog($pdo, $userId, 'create', 'purchase_requests', $requestId, "Created {$data['document_type']}: $requestNumber");
        $pdo->commit();
        return ['success' => true, 'message' => ucfirst(str_replace('_',' ',$data['document_type'])) . " created: $requestNumber", 'id' => $requestId, 'number' => $requestNumber];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Purchase Request DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error creating request. ' . $e->getMessage()];
    }
}

function getPurchaseRequest(PDO $pdo, int $requestId): ?array {
    try {
        $stmt = $pdo->prepare("SELECT pr.*, s.supplier_name, s.supplier_account_code
        FROM purchase_requests pr
        JOIN suppliers s ON pr.supplier_id = s.id
        WHERE pr.id = ? AND pr.is_deleted = 0");
        $stmt->execute([$requestId]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($request) {
            $itemStmt = $pdo->prepare("SELECT pri.*, vr.rate_name as vat_rate_name, vr.rate_value as vat_rate_value
            FROM purchase_request_items pri
            LEFT JOIN vat_rates vr ON pri.vat_rate_id = vr.id
            WHERE pri.request_id = ? ORDER BY pri.order_num ASC");
            $itemStmt->execute([$requestId]);
            $request['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return $request ?: null;
    } catch (PDOException $e) {
        logError($pdo, "Get Purchase Request Error: " . $e->getMessage());
        return null;
    }
}

function updatePurchaseRequest(PDO $pdo, int $requestId, array $data, int $userId): array {
    try {
        $pdo->beginTransaction();
        $existingRequest = getPurchaseRequest($pdo, $requestId);
        if (!$existingRequest) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Original request not found for update.'];
        }
        $supplierDetails = getSupplier($pdo, (int)$existingRequest['supplier_id']);
        if (!$supplierDetails) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Associated supplier could not be found.'];
        }
        $docTypeForAudit = $existingRequest['document_type'] ?? 'request';
        $revisionNumber = intval($data['revision_number'] ?? 0);
        $totalAmount = 0; $vatTotal = 0;
        if (isset($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as $item) {
                $itemQuantity = floatval($item['quantity'] ?? 0);
                $itemUnitPrice = floatval($item['unit_price'] ?? 0);
                $itemVatRateId = intval($item['vat_rate_id'] ?? 0);
                $lineSubTotal = $itemQuantity * $itemUnitPrice;
                $lineVatAmount = 0;
                if ($itemVatRateId > 0) {
                    $vatRateInfo = getVATRate($pdo, $itemVatRateId);
                    if ($vatRateInfo) { $lineVatAmount = $lineSubTotal * (floatval($vatRateInfo['rate_value']) / 100); }
                }
                $totalAmount += $lineSubTotal;
                $vatTotal += $lineVatAmount;
            }
        }
        $grandTotal = $totalAmount + $vatTotal;
        $sql = "UPDATE purchase_requests SET
        attention_name = :att_name,
        attention_number = :att_num,
        phone = :phone,
        email = :email,
        supplier_information = :sup_info,
        date = :date,
        valid_date = :valid_date,
        notes = :notes,
        total_amount = :total,
        vat_total = :vat_total,
        grand_total = :grand_total,
        revision_number = :revision_number,
        updated_at = datetime('now')
        WHERE id = :id AND status = 'draft'";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':att_name' => $data['attention_name'] ?? '',
            ':att_num' => $data['attention_number'] ?? '',
            ':phone' => $supplierDetails['phone'],
            ':email' => $supplierDetails['email'],
            ':sup_info' => $supplierDetails['supplier_information'],
            ':date' => $data['date'] ?? $existingRequest['date'],
            ':valid_date' => !empty($data['valid_date']) ? $data['valid_date'] : null,
            ':notes' => $data['notes'] ?? '',
            ':total' => $totalAmount,
            ':vat_total' => $vatTotal,
            ':grand_total' => $grandTotal,
            ':revision_number' => $revisionNumber,
            ':id' => $requestId,
        ]);
        if ($stmt->rowCount() === 0) {
            $pdo->rollBack();
            $currentStatusCheck = $pdo->prepare("SELECT status FROM purchase_requests WHERE id = ?");
            $currentStatusCheck->execute([$requestId]);
            $status = $currentStatusCheck->fetchColumn();
            if ($status && $status !== 'draft') {
                return ['success' => false, 'message' => 'Request could not be updated. Status is not "draft".'];
            }
        }
        $deleteItemStmt = $pdo->prepare("DELETE FROM purchase_request_items WHERE request_id = ?");
        $deleteItemStmt->execute([$requestId]);
        $itemSql = "INSERT INTO purchase_request_items (request_id, description, quantity, unit_price, vat_rate_id, vat_amount, line_total, order_num)
        VALUES (:req_id, :desc, :qty, :price, :vat_id, :vat_amt, :line_total, :order_num)";
        $itemStmt = $pdo->prepare($itemSql);
        $orderNum = 0;
        if (isset($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as $item) {
                $orderNum++;
                $itemQuantity = floatval($item['quantity'] ?? 1);
                $itemUnitPrice = floatval($item['unit_price'] ?? 0);
                $itemVatRateId = intval($item['vat_rate_id'] ?? 0);
                $lineSubTotal = $itemQuantity * $itemUnitPrice;
                $lineVatAmount = 0;
                if ($itemVatRateId > 0) {
                    $vatRateInfo = getVATRate($pdo, $itemVatRateId);
                    if ($vatRateInfo) { $lineVatAmount = $lineSubTotal * (floatval($vatRateInfo['rate_value']) / 100); }
                }
                $lineTotalWithVat = $lineSubTotal + $lineVatAmount;
                $itemStmt->execute([
                    ':req_id' => $requestId,
                    ':desc' => trim($item['description']),
                    ':qty' => $itemQuantity,
                    ':price' => $itemUnitPrice,
                    ':vat_id' => ($itemVatRateId > 0 ? $itemVatRateId : null),
                    ':vat_amt' => $lineVatAmount,
                    ':line_total' => $lineTotalWithVat,
                    ':order_num' => $orderNum,
                ]);
            }
        }
        $requestDoc = getPurchaseRequest($pdo, $requestId);
        $displayNumber = $requestDoc['request_number'] . ($revisionNumber > 0 ? '_rev' . $revisionNumber : '');
        createAuditLog($pdo, $userId, 'update', 'purchase_requests', $requestId, "Updated " . ucfirst(str_replace('_',' ',$docTypeForAudit)) . ": {$displayNumber}");
        $pdo->commit();
        return ['success' => true, 'message' => ucfirst(str_replace('_',' ',$docTypeForAudit)) . " {$displayNumber} updated successfully."];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Update Purchase Request DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error updating request. ' . $e->getMessage()];
    }
}

function deletePurchaseRequest(PDO $pdo, int $requestId, int $userId): array {
    try {
        $request = getPurchaseRequest($pdo, $requestId);
        if (!$request) {
            return ['success' => false, 'message' => 'Request not found.'];
        }
        if ($request['status'] !== 'draft') {
            return ['success' => false, 'message' => 'Only requests in "draft" status can be deleted.'];
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("UPDATE purchase_requests SET is_deleted = 1, updated_at = datetime('now') WHERE id = ?");
        $stmt->execute([$requestId]);
        createAuditLog($pdo, $userId, 'delete', 'purchase_requests', $requestId, "Deleted Request: " . $request['request_number']);
        $pdo->commit();
        return ['success' => true, 'message' => 'Request deleted successfully.'];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Delete Purchase Request Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Error deleting request: ' . $e->getMessage()];
    }
}

function listPurchaseRequests(PDO $pdo, array $filters = [], int $page = 1, int $pageSize = 20): array {
    $offset = ($page - 1) * $pageSize;
    $sqlParams = [];
    $whereClauses = ["pr.is_deleted = 0"];
    if (!empty($filters['request_number'])) {
        $whereClauses[] = "pr.request_number LIKE :request_number";
        $sqlParams[':request_number'] = '%' . $filters['request_number'] . '%';
    }
    if (!empty($filters['supplier_id'])) {
        $whereClauses[] = "pr.supplier_id = :supplier_id";
        $sqlParams[':supplier_id'] = $filters['supplier_id'];
    }
    if (!empty($filters['supplier_account_code'])) {
        $whereClauses[] = "s.supplier_account_code LIKE :supplier_account_code";
        $sqlParams[':supplier_account_code'] = '%' . $filters['supplier_account_code'] . '%';
    }
    if (!empty($filters['document_type'])) {
        $whereClauses[] = "pr.document_type = :document_type";
        $sqlParams[':document_type'] = $filters['document_type'];
    }
    if (!empty($filters['date_from'])) {
        $whereClauses[] = "pr.date >= :date_from";
        $sqlParams[':date_from'] = $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $whereClauses[] = "pr.date <= :date_to";
        $sqlParams[':date_to'] = $filters['date_to'];
    }
    if (!empty($filters['status'])) {
        $whereClauses[] = "pr.status = :status";
        $sqlParams[':status'] = $filters['status'];
    }
    $whereSql = count($whereClauses) > 0 ? "WHERE " . implode(" AND ", $whereClauses) : "";
    $countSql = "SELECT COUNT(pr.id) FROM purchase_requests pr JOIN suppliers s ON pr.supplier_id = s.id $whereSql";
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($sqlParams);
    $totalRecords = (int)$stmtCount->fetchColumn();
    $orderBy = "pr.date";
    $orderDir = "ASC";
    if (!empty($filters['sort_by'])) {
        $allowedSorts = ['request_number', 'supplier_name', 'document_type', 'date', 'grand_total', 'status'];
        $sortKeyFromFilter = $filters['sort_by'];
        $columnToOrderBy = '';
        if ($sortKeyFromFilter == 'supplier_name') {
            $columnToOrderBy = 's.supplier_name';
        } elseif (in_array($sortKeyFromFilter, $allowedSorts)) {
            $columnToOrderBy = 'pr.' . $sortKeyFromFilter;
        }
        if (!empty($columnToOrderBy)) { $orderBy = $columnToOrderBy; }
    }
    if (!empty($filters['sort_order']) && in_array(strtoupper($filters['sort_order']), ['ASC', 'DESC'])) {
        $orderDir = strtoupper($filters['sort_order']);
    }
    $dataSql = "SELECT pr.*, s.supplier_name, s.supplier_account_code
    FROM purchase_requests pr
    JOIN suppliers s ON pr.supplier_id = s.id
    $whereSql ORDER BY $orderBy $orderDir LIMIT :limit OFFSET :offset";
    $stmtData = $pdo->prepare($dataSql);
    foreach ($sqlParams as $key => $value) {
        $stmtData->bindValue($key, $value);
    }
    $stmtData->bindValue(':limit', $pageSize, PDO::PARAM_INT);
    $stmtData->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmtData->execute();
    $requests = $stmtData->fetchAll(PDO::FETCH_ASSOC);
    return [
        'data' => $requests,
        'total_records' => $totalRecords,
        'current_page' => $page,
        'page_size' => $pageSize,
        'total_pages' => ceil($totalRecords / $pageSize)
    ];
}

function createGoodsReceipt(PDO $pdo, array $data, int $userId): array {
    $requiredFields = ['supplier_id', 'document_type', 'date'];
    foreach ($requiredFields as $field) {
        if (empty($data[$field])) {
            return ['success' => false, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' is required.'];
        }
    }
    if (!in_array($data['document_type'], ['goods_receipt', 'supplier_delivery_note', 'both'])) {
        return ['success' => false, 'message' => 'Invalid goods-receipt document type.'];
    }
    try {
        $pdo->beginTransaction();
        $sourceDoc = null;
        if (!empty($data['purchase_request_id'])) {
            $sourceDoc = getPurchaseRequest($pdo, (int)$data['purchase_request_id']);
        } else {
            $sourceDoc = getSupplier($pdo, (int)$data['supplier_id']);
        }
        if (!$sourceDoc) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Source document or supplier not found.'];
        }
        $docTypesToCreate = ($data['document_type'] === 'both') ? ['goods_receipt', 'supplier_delivery_note'] : [$data['document_type']];
        $createdGrId = null;
        $createdGrNumber = '';
        foreach ($docTypesToCreate as $docType) {
            $grNumber = getSupplierDocumentNumber($pdo, $docType);
            $sql = "INSERT INTO goods_receipts (gr_number, purchase_request_id, supplier_id, document_type, attention_name, attention_number, phone, email, supplier_information, date, received_by, notes, created_by, created_at, updated_at)
            VALUES (:gr_num, :req_id, :supplier_id, :doc_type, :att_name, :att_num, :phone, :email, :sup_info, :date, :received_by, :notes, :user_id, datetime('now'), datetime('now'))";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':gr_num' => $grNumber,
                ':req_id' => $data['purchase_request_id'] ?: null,
                ':supplier_id' => $data['supplier_id'],
                ':doc_type' => $docType,
                ':att_name' => trim($data['attention_name'] ?? $sourceDoc['attention_name'] ?? $sourceDoc['supplier_name']),
                ':att_num' => trim($data['attention_number'] ?? $sourceDoc['attention_number'] ?? $sourceDoc['phone']),
                ':phone' => $sourceDoc['phone'],
                ':email' => $sourceDoc['email'],
                ':sup_info' => $sourceDoc['supplier_information'],
                ':date' => $data['date'],
                ':received_by' => trim($data['received_by'] ?? ''),
                ':notes' => trim($data['notes'] ?? ''),
                ':user_id' => $userId,
            ]);
            $grId = $pdo->lastInsertId();
            if (!$createdGrId) { $createdGrId = $grId; }
            if ($createdGrNumber) $createdGrNumber .= ', ';
            $createdGrNumber .= $grNumber;
            if (!empty($data['purchase_request_id']) && !empty($sourceDoc['items'])) {
                $itemLinkSql = "INSERT INTO goods_receipt_items (gr_id, request_item_id, received_quantity) VALUES (?, ?, ?)";
                $itemLinkStmt = $pdo->prepare($itemLinkSql);
                foreach ($sourceDoc['items'] as $item) {
                    $itemLinkStmt->execute([$grId, $item['id'], floatval($item['quantity'] ?? 0)]);
                }
            }
            createAuditLog($pdo, $userId, 'create', 'goods_receipts', $grId, "Created {$docType}: $grNumber from request ID " . ($data['purchase_request_id'] ?? 'none'));
        }
        if (!empty($data['purchase_request_id'])) {
            updatePurchaseRequestStatus($pdo, $data['purchase_request_id'], 'converted_to_gr', $userId, $createdGrId, 'gr');
        }
        $pdo->commit();
        $docTypeLabel = ($data['document_type'] === 'both') ? 'Goods-receipt documents' : ucfirst(str_replace('_', ' ', $data['document_type']));
        return ['success' => true, 'message' => "$docTypeLabel created: $createdGrNumber", 'id' => $createdGrId, 'number' => $createdGrNumber];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Goods Receipt DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error creating goods-receipt document. ' . $e->getMessage()];
    }
}

function getGoodsReceipt(PDO $pdo, int $grId): ?array {
    try {
        $stmt = $pdo->prepare("SELECT gr.*, s.supplier_name, s.supplier_account_code, pr.request_number
        FROM goods_receipts gr
        JOIN suppliers s ON gr.supplier_id = s.id
        LEFT JOIN purchase_requests pr ON gr.purchase_request_id = pr.id
        WHERE gr.id = ? AND gr.is_deleted = 0");
        $stmt->execute([$grId]);
        $gr = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($gr) {
            $itemStmt = $pdo->prepare("SELECT pri.*, gri.received_quantity, vr.rate_name as vat_rate_name, vr.rate_value as vat_rate_value
            FROM purchase_request_items pri
            JOIN goods_receipt_items gri ON pri.id = gri.request_item_id
            LEFT JOIN vat_rates vr ON pri.vat_rate_id = vr.id
            WHERE gri.gr_id = ? ORDER BY pri.order_num ASC");
            $itemStmt->execute([$grId]);
            $gr['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return $gr ?: null;
    } catch (PDOException $e) {
        logError($pdo, "Get Goods Receipt Error: " . $e->getMessage());
        return null;
    }
}

function deleteGoodsReceipt(PDO $pdo, int $grId, int $userId): array {
    try {
        $gr = getGoodsReceipt($pdo, $grId);
        if (!$gr) {
            return ['success' => false, 'message' => 'Goods-receipt document not found.'];
        }
        if ($gr['status'] === 'converted_to_invoice' || $gr['status'] === 'completed') {
            return ['success' => false, 'message' => 'Cannot delete a goods receipt that has already been converted or completed.'];
        }
        $pdo->beginTransaction();
        if (!empty($gr['purchase_request_id'])) {
            updatePurchaseRequestStatus($pdo, (int)$gr['purchase_request_id'], 'draft', $userId, null, null, true);
        }
        $stmt = $pdo->prepare("UPDATE goods_receipts SET is_deleted = 1, updated_at = datetime('now') WHERE id = ?");
        $stmt->execute([$grId]);
        createAuditLog($pdo, $userId, 'delete', 'goods_receipts', $grId, "Deleted Goods Receipt: " . $gr['gr_number']);
        $pdo->commit();
        return ['success' => true, 'message' => 'Goods-receipt document deleted successfully.'];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Delete Goods Receipt Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Error deleting goods-receipt document: ' . $e->getMessage()];
    }
}

function listGoodsReceipts(PDO $pdo, array $filters = [], int $page = 1, int $pageSize = 20): array {
    $offset = ($page - 1) * $pageSize;
    $sqlParams = [];
    $whereClauses = ["gr.is_deleted = 0"];
    if (!empty($filters['gr_number'])) {
        $whereClauses[] = "gr.gr_number LIKE :gr_number";
        $sqlParams[':gr_number'] = '%' . $filters['gr_number'] . '%';
    }
    if (!empty($filters['supplier_id'])) {
        $whereClauses[] = "gr.supplier_id = :supplier_id";
        $sqlParams[':supplier_id'] = $filters['supplier_id'];
    }
    if (!empty($filters['document_type'])) {
        $whereClauses[] = "gr.document_type = :document_type";
        $sqlParams[':document_type'] = $filters['document_type'];
    }
    if (!empty($filters['status'])) {
        $whereClauses[] = "gr.status = :status";
        $sqlParams[':status'] = $filters['status'];
    }
    $whereSql = count($whereClauses) > 0 ? "WHERE " . implode(" AND ", $whereClauses) : "";
    $countSql = "SELECT COUNT(gr.id) FROM goods_receipts gr JOIN suppliers s ON gr.supplier_id = s.id $whereSql";
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($sqlParams);
    $totalRecords = (int)$stmtCount->fetchColumn();
    $orderBy = "gr.date DESC";
    $dataSql = "SELECT gr.*, s.supplier_name, s.supplier_account_code, pr.request_number
    FROM goods_receipts gr
    JOIN suppliers s ON gr.supplier_id = s.id
    LEFT JOIN purchase_requests pr ON gr.purchase_request_id = pr.id
    $whereSql ORDER BY $orderBy LIMIT :limit OFFSET :offset";
    $stmtData = $pdo->prepare($dataSql);
    foreach ($sqlParams as $key => $value) {
        $stmtData->bindValue($key, $value);
    }
    $stmtData->bindValue(':limit', $pageSize, PDO::PARAM_INT);
    $stmtData->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmtData->execute();
    $receipts = $stmtData->fetchAll(PDO::FETCH_ASSOC);
    return [
        'data' => $receipts,
        'total_records' => $totalRecords,
        'current_page' => $page,
        'page_size' => $pageSize,
        'total_pages' => ceil($totalRecords / $pageSize)
    ];
}

function updatePurchaseRequestStatus(PDO $pdo, int $requestId, string $newStatus, int $userId, ?int $convertedToId = null, ?string $convertedToType = null, bool $clearLinks = false): bool {
    try {
        $allowedStatuses = ['draft', 'sent', 'converted_to_po', 'converted_to_gr', 'converted_to_invoice', 'cancelled', 'revised'];
        if (!in_array($newStatus, $allowedStatuses)) {
            throw new InvalidArgumentException("Invalid status: $newStatus");
        }
        $sql = "UPDATE purchase_requests SET status = :status, updated_at = datetime('now')";
        $params = [':status' => $newStatus, ':id' => $requestId];
        if ($clearLinks) {
            $sql .= ", converted_to_po_id = NULL, converted_to_gr_id = NULL, converted_to_invoice_id = NULL";
        } elseif ($convertedToId && $convertedToType) {
            if ($convertedToType === 'po') {
                $sql .= ", converted_to_po_id = :converted_id";
            } elseif ($convertedToType === 'gr') {
                $sql .= ", converted_to_gr_id = :converted_id";
            } elseif ($convertedToType === 'invoice') {
                $sql .= ", converted_to_invoice_id = :converted_id";
            }
            $params[':converted_id'] = $convertedToId;
        }
        $sql .= " WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        createAuditLog($pdo, $userId, 'status_change', 'purchase_requests', $requestId, "Status changed to $newStatus" . ($convertedToId ? " (Converted to $convertedToType ID: $convertedToId)" : ""));
        return true;
    } catch (Exception $e) {
        logError($pdo, "Update Purchase Request Status Error: " . $e->getMessage());
        return false;
    }
}

function updateGoodsReceiptStatus(PDO $pdo, int $grId, string $newStatus, int $userId, ?int $convertedToInvoiceId = null): bool {
    try {
        $allowedStatuses = ['draft', 'active', 'converted_to_invoice', 'completed', 'cancelled'];
        if (!in_array($newStatus, $allowedStatuses)) {
            throw new InvalidArgumentException("Invalid goods-receipt status: $newStatus");
        }
        $sql = "UPDATE goods_receipts SET status = :status, updated_at = datetime('now')";
        $params = [':status' => $newStatus, ':id' => $grId];
        if ($convertedToInvoiceId) {
            $sql .= ", converted_to_invoice_id = :invoice_id";
            $params[':invoice_id'] = $convertedToInvoiceId;
        }
        $sql .= " WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        createAuditLog($pdo, $userId, 'status_change', 'goods_receipts', $grId, "Status changed to $newStatus" . ($convertedToInvoiceId ? " (Converted to Invoice ID: $convertedToInvoiceId)" : ""));
        return true;
    } catch (Exception $e) {
        logError($pdo, "Update Goods Receipt Status Error: " . $e->getMessage());
        return false;
    }
}


function listSupplierPredefinedItems(PDO $pdo): array {
    try {
        $stmt = $pdo->query("SELECT id, description, unit_price, default_expense_account_code FROM supplier_predefined_items ORDER BY description ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        logError($pdo, "List Supplier Predefined Items Error: " . $e->getMessage());
        return [];
    }
}

function createSupplierPredefinedItem(PDO $pdo, string $description, float $unitPrice, ?string $defaultExpenseAccountCode, int $userId): array {
    if (empty(trim($description))) {
        return ['success' => false, 'message' => 'Description cannot be empty.'];
    }
    if ($unitPrice < 0) {
        return ['success' => false, 'message' => 'Unit price cannot be negative.'];
    }
    try {
        $stmt = $pdo->prepare("SELECT id FROM supplier_predefined_items WHERE description = ?");
        $stmt->execute([trim($description)]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => 'A predefined item with this description already exists.'];
        }
        $stmt = $pdo->prepare("INSERT INTO supplier_predefined_items (description, unit_price, default_expense_account_code, created_by) VALUES (?, ?, ?, ?)");
        $stmt->execute([trim($description), $unitPrice, ($defaultExpenseAccountCode !== '' ? $defaultExpenseAccountCode : null), $userId]);
        $itemId = $pdo->lastInsertId();
        createAuditLog($pdo, $userId, 'create', 'supplier_predefined_items', $itemId, "Created supplier predefined item: " . trim($description));
        return ['success' => true, 'message' => 'Predefined item saved.', 'id' => $itemId];
    } catch (PDOException $e) {
        logError($pdo, "Create Supplier Predefined Item DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error saving predefined item.'];
    }
}

function deleteSupplierPredefinedItem(PDO $pdo, int $itemId, int $userId): array {
    try {
        $stmt = $pdo->prepare("DELETE FROM supplier_predefined_items WHERE id = ?");
        $stmt->execute([$itemId]);
        if ($stmt->rowCount() > 0) {
            createAuditLog($pdo, $userId, 'delete', 'supplier_predefined_items', $itemId, "Deleted supplier predefined item ID: $itemId");
            return ['success' => true, 'message' => 'Predefined item deleted.'];
        }
        return ['success' => false, 'message' => 'Predefined item not found or already deleted.'];
    } catch (PDOException $e) {
        logError($pdo, "Delete Supplier Predefined Item DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error deleting predefined item.'];
    }
}


function createSupplierInvoice(PDO $pdo, array $data, int $userId): array {
    if (empty($data['supplier_id']) || empty($data['date']) || empty($data['items'])) {
        return ['success' => false, 'message' => 'Supplier, Date, and Items are required for a supplier invoice.'];
    }
    foreach ($data['items'] as $item) {
        if (empty($item['expense_account_code'])) {
            return ['success' => false, 'message' => 'Every invoice line requires an Expense/Asset account.'];
        }
    }
    try {
        $pdo->beginTransaction();
        $billNumber = getSupplierDocumentNumber($pdo, 'supplier_invoice');
        $subTotal = 0; $vatTotal = 0;
        foreach ($data['items'] as $item) {
            $qty = floatval($item['quantity'] ?? 0);
            $price = floatval($item['unit_price'] ?? 0);
            $lineSub = $qty * $price;
            $subTotal += $lineSub;
            $vatRateId = intval($item['vat_rate_id'] ?? 0);
            if ($vatRateId > 0) {
                $vatRateInfo = getVATRate($pdo, $vatRateId);
                if ($vatRateInfo) { $vatTotal += $lineSub * (floatval($vatRateInfo['rate_value']) / 100); }
            }
        }
        $grandTotal = $subTotal + $vatTotal;

        $supplier = getSupplier($pdo, (int)$data['supplier_id']);
        if (!$supplier) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Supplier not found.'];
        }
        $apAccount = $supplier['supplier_account_code'];
        $jeDescription = "Supplier Invoice #{$billNumber} for " . $supplier['supplier_name'];
        $periodId = getFinancialPeriodIdByDate($pdo, $data['date']);
        if (!$periodId) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'No financial period found for invoice date.'];
        }
        $journalEntryId = createJournalEntry($pdo, $jeDescription, $data['date'], $periodId, $userId);
        if (!$journalEntryId) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Failed to create journal entry for supplier invoice.'];
        }

        $supplierModuleId = getSupplierModuleId($pdo);
        $stmtUpdateJE = $pdo->prepare("UPDATE journal_entries SET module_id = ? WHERE id = ?");
        $stmtUpdateJE->execute([$supplierModuleId, $journalEntryId]);

        $perAccountNets = [];
        foreach ($data['items'] as $item) {
            $expCode = $item['expense_account_code'];
            $perAccountNets[$expCode] = ($perAccountNets[$expCode] ?? 0) + (floatval($item['quantity'] ?? 0) * floatval($item['unit_price'] ?? 0));
        }
        foreach ($perAccountNets as $expCode => $netSum) {
            if ($netSum > 0.009) {
                createTransaction($pdo, $journalEntryId, $expCode, $apAccount, $netSum, "Supplier Invoice #{$billNumber} - Expense {$expCode}", $data['date'], $periodId, $userId, $supplierModuleId);
            }
        }
        if ($vatTotal > 0.009) {
            createTransaction($pdo, $journalEntryId, VAT_RECEIVABLE_ACC_CODE, $apAccount, $vatTotal, "Supplier Invoice #{$billNumber} - VAT Receivable", $data['date'], $periodId, $userId, $supplierModuleId);
        }

        $sqlInv = "INSERT INTO supplier_invoices (bill_number, supplier_invoice_ref, supplier_id, purchase_request_id, goods_receipt_id, attention_name, attention_number, phone, email, supplier_information, date, due_date, po_number, notes, sub_total, vat_total, grand_total, amount_paid, journal_entry_id, status, created_by, created_at, updated_at)
        VALUES (:bill_num, :inv_ref, :supplier_id, :req_id, :gr_id, :att_name, :att_num, :phone, :email, :sup_info, :date, :due_date, :po_number, :notes, :sub_total, :vat_total, :grand_total, 0, :je_id, 'invoiced', :user_id, datetime('now'), datetime('now'))";
        $stmtInv = $pdo->prepare($sqlInv);
        $stmtInv->execute([
            ':bill_num' => $billNumber,
            ':inv_ref' => trim($data['supplier_invoice_ref'] ?? ''),
            ':supplier_id' => $data['supplier_id'],
            ':req_id' => !empty($data['purchase_request_id']) ? (int)$data['purchase_request_id'] : null,
            ':gr_id' => !empty($data['goods_receipt_id']) ? (int)$data['goods_receipt_id'] : null,
            ':att_name' => trim($data['attention_name'] ?? ''),
            ':att_num' => trim($data['attention_number'] ?? ''),
            ':phone' => $supplier['phone'],
            ':email' => $supplier['email'],
            ':sup_info' => $supplier['supplier_information'],
            ':date' => $data['date'],
            ':due_date' => !empty($data['due_date']) ? trim($data['due_date']) : null,
            ':po_number' => trim($data['po_number'] ?? ''),
            ':notes' => trim($data['notes'] ?? ''),
            ':sub_total' => $subTotal,
            ':vat_total' => $vatTotal,
            ':grand_total' => $grandTotal,
            ':je_id' => $journalEntryId,
            ':user_id' => $userId,
        ]);
        $invoiceId = $pdo->lastInsertId();

        $itemSql = "INSERT INTO supplier_invoice_items (invoice_id, description, quantity, unit_price, vat_rate_id, vat_amount, line_total, order_num, expense_account_code, original_request_item_id)
        VALUES (:inv_id, :desc, :qty, :price, :vat_id, :vat_amt, :line_total, :order_num, :exp_code, :orig_item_id)";
        $itemStmt = $pdo->prepare($itemSql);
        $orderNum = 0;
        foreach ($data['items'] as $item) {
            $orderNum++;
            $itemQuantity = floatval($item['quantity'] ?? 1);
            $itemUnitPrice = floatval($item['unit_price'] ?? 0);
            $itemVatRateId = intval($item['vat_rate_id'] ?? 0);
            $lineSubTotal = $itemQuantity * $itemUnitPrice;
            $lineVatAmount = 0;
            if ($itemVatRateId > 0) {
                $vatRateInfo = getVATRate($pdo, $itemVatRateId);
                if ($vatRateInfo) { $lineVatAmount = $lineSubTotal * (floatval($vatRateInfo['rate_value']) / 100); }
            }
            $lineTotalWithVat = $lineSubTotal + $lineVatAmount;
            $itemStmt->execute([
                ':inv_id' => $invoiceId,
                ':desc' => trim($item['description']),
                ':qty' => $itemQuantity,
                ':price' => $itemUnitPrice,
                ':vat_id' => ($itemVatRateId > 0 ? $itemVatRateId : null),
                ':vat_amt' => $lineVatAmount,
                ':line_total' => $lineTotalWithVat,
                ':order_num' => $orderNum,
                ':exp_code' => $item['expense_account_code'],
                ':orig_item_id' => !empty($item['original_request_item_id']) ? (int)$item['original_request_item_id'] : null,
            ]);
        }

        if (!empty($data['goods_receipt_id'])) {
            updateGoodsReceiptStatus($pdo, (int)$data['goods_receipt_id'], 'converted_to_invoice', $userId, $invoiceId);
        }
        if (!empty($data['purchase_request_id'])) {
            updatePurchaseRequestStatus($pdo, (int)$data['purchase_request_id'], 'converted_to_invoice', $userId, $invoiceId, 'invoice');
        }
        createAuditLog($pdo, $userId, 'create', 'supplier_invoices', $invoiceId, "Created Supplier Invoice: $billNumber");
        $pdo->commit();
        return ['success' => true, 'message' => "Supplier Invoice $billNumber created.", 'id' => $invoiceId, 'number' => $billNumber];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Supplier Invoice DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error creating supplier invoice. ' . $e->getMessage()];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Supplier Invoice General Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Error during supplier invoice creation: ' . $e->getMessage()];
    }
}

function getSupplierInvoice(PDO $pdo, int $invoiceId): ?array {
    try {
        $stmt = $pdo->prepare("SELECT si.*, s.supplier_name, s.supplier_account_code
        FROM supplier_invoices si
        JOIN suppliers s ON si.supplier_id = s.id
        WHERE si.id = ? AND si.is_deleted = 0");
        $stmt->execute([$invoiceId]);
        $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($invoice) {
            $itemStmt = $pdo->prepare("SELECT sii.*, vr.rate_name as vat_rate_name, vr.rate_value as vat_rate_value, a.name as expense_account_name
            FROM supplier_invoice_items sii
            LEFT JOIN vat_rates vr ON sii.vat_rate_id = vr.id
            LEFT JOIN accounts a ON sii.expense_account_code = a.code
            WHERE sii.invoice_id = ? ORDER BY sii.order_num ASC");
            $itemStmt->execute([$invoiceId]);
            $invoice['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return $invoice ?: null;
    } catch (PDOException $e) {
        logError($pdo, "Get Supplier Invoice Error: " . $e->getMessage());
        return null;
    }
}

function listSupplierInvoices(PDO $pdo, array $filters = [], int $page = 1, int $pageSize = 20): array {
    $offset = ($page - 1) * $pageSize;
    $sqlParams = [];
    $whereClauses = ["si.is_deleted = 0"];
    if (!empty($filters['bill_number'])) {
        $whereClauses[] = "si.bill_number LIKE :bill_number";
        $sqlParams[':bill_number'] = '%' . $filters['bill_number'] . '%';
    }
    if (!empty($filters['supplier_account_code'])) {
        $whereClauses[] = "s.supplier_account_code LIKE :supplier_account_code";
        $sqlParams[':supplier_account_code'] = '%' . $filters['supplier_account_code'] . '%';
    }
    if (!empty($filters['supplier_id'])) {
        $whereClauses[] = "si.supplier_id = :supplier_id";
        $sqlParams[':supplier_id'] = $filters['supplier_id'];
    }
    if (!empty($filters['date_from'])) {
        $whereClauses[] = "si.date >= :date_from";
        $sqlParams[':date_from'] = $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $whereClauses[] = "si.date <= :date_to";
        $sqlParams[':date_to'] = $filters['date_to'];
    }
    if (!empty($filters['status'])) {
        $whereClauses[] = "si.status = :status";
        $sqlParams[':status'] = $filters['status'];
    }
    $whereSql = count($whereClauses) > 0 ? "WHERE " . implode(" AND ", $whereClauses) : "";
    $countSql = "SELECT COUNT(si.id) FROM supplier_invoices si JOIN suppliers s ON si.supplier_id = s.id $whereSql";
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($sqlParams);
    $totalRecords = (int)$stmtCount->fetchColumn();

    $orderBy = "si.date";
    $orderDir = "DESC";
    if (!empty($filters['sort_by'])) {
        $allowedSorts = ['bill_number', 'supplier_name', 'date', 'grand_total', 'status'];
        $sortKey = $filters['sort_by'];
        if ($sortKey === 'supplier_name') {
            $orderBy = 's.supplier_name';
        } elseif (in_array($sortKey, $allowedSorts)) {
            $orderBy = 'si.' . $sortKey;
        }
    }
    if (!empty($filters['sort_order']) && in_array(strtoupper($filters['sort_order']), ['ASC', 'DESC'])) {
        $orderDir = strtoupper($filters['sort_order']);
    }
    $dataSql = "SELECT si.*, s.supplier_name, s.supplier_account_code
    FROM supplier_invoices si
    JOIN suppliers s ON si.supplier_id = s.id
    $whereSql ORDER BY $orderBy $orderDir LIMIT :limit OFFSET :offset";
    $stmtData = $pdo->prepare($dataSql);
    foreach ($sqlParams as $key => $value) {
        $stmtData->bindValue($key, $value);
    }
    $stmtData->bindValue(':limit', $pageSize, PDO::PARAM_INT);
    $stmtData->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmtData->execute();
    $invoices = $stmtData->fetchAll(PDO::FETCH_ASSOC);
    return [
        'data' => $invoices,
        'total_records' => $totalRecords,
        'current_page' => $page,
        'page_size' => $pageSize,
        'total_pages' => $totalRecords > 0 ? (int)ceil($totalRecords / $pageSize) : 0
    ];
}

function updateSupplierInvoiceStatus(PDO $pdo, int $invoiceId, string $newStatus, int $userId): bool {
    try {
        $allowedStatuses = ['draft', 'invoiced', 'paid', 'partially_paid', 'overdue', 'debited', 'cancelled'];
        if (!in_array($newStatus, $allowedStatuses)) {
            throw new InvalidArgumentException("Invalid supplier invoice status: $newStatus");
        }
        $sql = "UPDATE supplier_invoices SET status = :status, updated_at = datetime('now') WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':status' => $newStatus, ':id' => $invoiceId]);
        createAuditLog($pdo, $userId, 'status_change', 'supplier_invoices', $invoiceId, "Status changed to $newStatus");
        return true;
    } catch (Exception $e) {
        logError($pdo, "Update Supplier Invoice Status Error: " . $e->getMessage());
        return false;
    }
}

function createDebitNoteFromInvoice(PDO $pdo, int $invoiceId, string $reason, int $userId): array {
    try {
        $pdo->beginTransaction();
        $invoice = getSupplierInvoice($pdo, $invoiceId);
        if (!$invoice) {
            throw new Exception('Original supplier invoice not found.');
        }
        if (in_array($invoice['status'], ['draft', 'cancelled', 'debited'])) {
            throw new Exception('Cannot create a debit note for an invoice that is a draft, already cancelled, or already debited.');
        }
        $debitNoteNumber = getSupplierDocumentNumber($pdo, 'debit_note');
        $today = date('Y-m-d');
        $jeDescription = "Debit Note #{$debitNoteNumber} for Supplier Invoice #" . $invoice['bill_number'];
        $periodId = getFinancialPeriodIdByDate($pdo, $today);
        if (!$periodId) {
            throw new Exception("No open financial period for today's date.");
        }
        $journalEntryId = createJournalEntry($pdo, $jeDescription, $today, $periodId, $userId);
        if (!$journalEntryId) {
            throw new Exception('Failed to create journal entry for debit note.');
        }

        $supplierModuleId = getSupplierModuleId($pdo);
        if ($supplierModuleId) {
            $stmtUpdateJE = $pdo->prepare("UPDATE journal_entries SET module_id = ? WHERE id = ?");
            $stmtUpdateJE->execute([$supplierModuleId, $journalEntryId]);
        }

        $apAccount = $invoice['supplier_account_code'];
        $perAccountNets = [];
        foreach ($invoice['items'] as $item) {
            $expCode = $item['expense_account_code'];
            $net = floatval($item['quantity']) * floatval($item['unit_price']);
            $perAccountNets[$expCode] = ($perAccountNets[$expCode] ?? 0) + $net;
        }
        foreach ($perAccountNets as $expCode => $netSum) {
            if ($netSum > 0.009) {
                createTransaction($pdo, $journalEntryId, $apAccount, $expCode, $netSum, "Debit Note #{$debitNoteNumber} - Expense {$expCode} Reversal", $today, $periodId, $userId, $supplierModuleId);
            }
        }
        if (floatval($invoice['vat_total']) > 0.009) {
            createTransaction($pdo, $journalEntryId, $apAccount, VAT_RECEIVABLE_ACC_CODE, floatval($invoice['vat_total']), "Debit Note #{$debitNoteNumber} - VAT Reversal", $today, $periodId, $userId, $supplierModuleId);
        }

        $sql = "INSERT INTO supplier_debit_notes (debit_note_number, invoice_id, supplier_id, date, reason, sub_total, vat_total, grand_total, journal_entry_id, created_by)
        VALUES (:dbn_num, :inv_id, :supplier_id, :date, :reason, :sub_total, :vat_total, :grand_total, :je_id, :user_id)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':dbn_num' => $debitNoteNumber,
            ':inv_id' => $invoiceId,
            ':supplier_id' => $invoice['supplier_id'],
            ':date' => $today,
            ':reason' => $reason,
            ':sub_total' => $invoice['sub_total'],
            ':vat_total' => $invoice['vat_total'],
            ':grand_total' => $invoice['grand_total'],
            ':je_id' => $journalEntryId,
            ':user_id' => $userId,
        ]);
        $debitNoteId = $pdo->lastInsertId();

        $itemSql = "INSERT INTO supplier_debit_note_items (debit_note_id, description, quantity, unit_price, vat_rate_id, vat_amount, line_total, order_num, expense_account_code, original_invoice_item_id)
        VALUES (:dbn_id, :desc, :qty, :price, :vat_id, :vat_amt, :line_total, :order_num, :exp_code, :orig_item_id)";
        $itemStmt = $pdo->prepare($itemSql);
        $orderNum = 0;
        foreach ($invoice['items'] as $item) {
            $orderNum++;
            $itemStmt->execute([
                ':dbn_id' => $debitNoteId,
                ':desc' => $item['description'],
                ':qty' => floatval($item['quantity']),
                ':price' => floatval($item['unit_price']),
                ':vat_id' => !empty($item['vat_rate_id']) ? (int)$item['vat_rate_id'] : null,
                ':vat_amt' => floatval($item['vat_amount'] ?? 0),
                ':line_total' => floatval($item['line_total']),
                ':order_num' => $orderNum,
                ':exp_code' => $item['expense_account_code'],
                ':orig_item_id' => (int)$item['id'],
            ]);
        }

        updateSupplierInvoiceStatus($pdo, $invoiceId, 'debited', $userId);
        createAuditLog($pdo, $userId, 'create', 'supplier_debit_notes', $debitNoteId, "Created Debit Note: $debitNoteNumber for Invoice ID $invoiceId");
        $pdo->commit();
        return ['success' => true, 'message' => "Debit Note $debitNoteNumber created successfully.", 'id' => $debitNoteId];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Debit Note Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Error creating debit note: ' . $e->getMessage()];
    }
}

function getSupplierDebitNote(PDO $pdo, int $debitNoteId): ?array {
    try {
        $stmt = $pdo->prepare("SELECT dn.*, s.supplier_name, s.supplier_account_code
        FROM supplier_debit_notes dn
        JOIN suppliers s ON dn.supplier_id = s.id
        WHERE dn.id = ? AND dn.is_deleted = 0");
        $stmt->execute([$debitNoteId]);
        $dn = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($dn) {
            $itemStmt = $pdo->prepare("SELECT dni.*, a.name as expense_account_name
            FROM supplier_debit_note_items dni
            LEFT JOIN accounts a ON dni.expense_account_code = a.code
            WHERE dni.debit_note_id = ? ORDER BY dni.order_num ASC");
            $itemStmt->execute([$debitNoteId]);
            $dn['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return $dn ?: null;
    } catch (PDOException $e) {
        logError($pdo, "Get Supplier Debit Note Error: " . $e->getMessage());
        return null;
    }
}

function getDebitNoteByInvoiceId(PDO $pdo, int $invoiceId): ?array {
    try {
        $stmt = $pdo->prepare("SELECT * FROM supplier_debit_notes WHERE invoice_id = ? AND is_deleted = 0 LIMIT 1");
        $stmt->execute([$invoiceId]);
        $dn = $stmt->fetch(PDO::FETCH_ASSOC);
        return $dn ?: null;
    } catch (PDOException $e) {
        logError($pdo, "Get Debit Note by Invoice ID Error: " . $e->getMessage());
        return null;
    }
}


function recordSupplierPayment(PDO $pdo, array $data, int $userId): array {
    if (empty($data['invoice_id']) || empty($data['payment_date'])) {
        return ['success' => false, 'message' => 'Invoice and Payment Date are required to record a supplier payment.'];
    }
    $amount = floatval($data['amount'] ?? 0);
    if ($amount <= 0) {
        return ['success' => false, 'message' => 'Payment amount must be greater than zero.'];
    }
    try {
        $pdo->beginTransaction();
        $invoiceId = (int)$data['invoice_id'];
        $invoice = getSupplierInvoice($pdo, $invoiceId);
        if (!$invoice) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Supplier invoice not found.'];
        }
        if (in_array($invoice['status'], ['draft', 'cancelled', 'debited'])) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Cannot record a payment against an invoice that is a draft, cancelled, or debited.'];
        }
        $grandTotal = floatval($invoice['grand_total']);
        $amountPaid = floatval($invoice['amount_paid']);
        $balanceDue = $grandTotal - $amountPaid;
        if ($amount > $balanceDue + 0.009) {
            $pdo->rollBack();
            return ['success' => false, 'message' => "Payment amount exceeds the balance due (" . number_format($balanceDue, 2) . ")."];
        }

        $supplierId = (int)$invoice['supplier_id'];
        $apAccount = $invoice['supplier_account_code'];
        $paymentAccount = !empty($data['payment_account_code']) ? trim($data['payment_account_code']) : CASH_BANK_ACC_CODE;

        $acctStmt = $pdo->prepare("SELECT code FROM accounts WHERE code = ?");
        $acctStmt->execute([$paymentAccount]);
        if (!$acctStmt->fetchColumn()) {
            $pdo->rollBack();
            return ['success' => false, 'message' => "Payment account '{$paymentAccount}' does not exist in the chart of accounts."];
        }

        $paymentNumber = getSupplierDocumentNumber($pdo, 'supplier_payment');
        $periodId = getFinancialPeriodIdByDate($pdo, $data['payment_date']);
        if (!$periodId) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'No open financial period for the payment date.'];
        }
        $jeDescription = "Supplier Payment #{$paymentNumber} for Invoice " . $invoice['bill_number'];
        $journalEntryId = createJournalEntry($pdo, $jeDescription, $data['payment_date'], $periodId, $userId);
        if (!$journalEntryId) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Failed to create journal entry for supplier payment.'];
        }

        $supplierModuleId = getSupplierModuleId($pdo);
        $stmtUpdateJE = $pdo->prepare("UPDATE journal_entries SET module_id = ? WHERE id = ?");
        $stmtUpdateJE->execute([$supplierModuleId, $journalEntryId]);

        createTransaction($pdo, $journalEntryId, $apAccount, $paymentAccount, $amount, "Supplier Payment #{$paymentNumber} - Settle Invoice " . $invoice['bill_number'], $data['payment_date'], $periodId, $userId, $supplierModuleId);

        $paymentSql = "INSERT INTO supplier_payments (payment_number, supplier_id, invoice_id, amount, payment_date, payment_account_code, journal_entry_id, notes, created_by)
        VALUES (:pay_num, :supplier_id, :invoice_id, :amount, :pay_date, :pay_acct, :je_id, :notes, :user_id)";
        $stmtPay = $pdo->prepare($paymentSql);
        $stmtPay->execute([
            ':pay_num' => $paymentNumber,
            ':supplier_id' => $supplierId,
            ':invoice_id' => $invoiceId,
            ':amount' => $amount,
            ':pay_date' => $data['payment_date'],
            ':pay_acct' => $paymentAccount,
            ':je_id' => $journalEntryId,
            ':notes' => trim($data['notes'] ?? ''),
            ':user_id' => $userId,
        ]);
        $paymentId = $pdo->lastInsertId();

        $newAmountPaid = $amountPaid + $amount;
        $newStatus = ($newAmountPaid >= $grandTotal - 0.009) ? 'paid' : 'partially_paid';
        if (in_array($invoice['status'], ['invoiced', 'partially_paid', 'overdue'])) {
            $updInv = $pdo->prepare("UPDATE supplier_invoices SET amount_paid = ?, status = ?, updated_at = datetime('now') WHERE id = ?");
            $updInv->execute([$newAmountPaid, $newStatus, $invoiceId]);
        }

        createAuditLog($pdo, $userId, 'create', 'supplier_payments', $paymentId, "Recorded Supplier Payment: $paymentNumber for Invoice " . $invoice['bill_number']);
        $pdo->commit();
        return ['success' => true, 'message' => "Supplier Payment $paymentNumber recorded.", 'id' => $paymentId, 'number' => $paymentNumber, 'new_status' => $newStatus];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Record Supplier Payment DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error recording supplier payment. ' . $e->getMessage()];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Record Supplier Payment General Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Error recording supplier payment: ' . $e->getMessage()];
    }
}

function getSupplierPayment(PDO $pdo, int $paymentId): ?array {
    try {
        $stmt = $pdo->prepare("SELECT sp.*, s.supplier_name, s.supplier_account_code, si.bill_number, a.name AS payment_account_name
        FROM supplier_payments sp
        LEFT JOIN suppliers s ON sp.supplier_id = s.id
        LEFT JOIN supplier_invoices si ON sp.invoice_id = si.id
        LEFT JOIN accounts a ON sp.payment_account_code = a.code
        WHERE sp.id = ? AND sp.is_deleted = 0");
        $stmt->execute([$paymentId]);
        $p = $stmt->fetch(PDO::FETCH_ASSOC);
        return $p ?: null;
    } catch (PDOException $e) {
        logError($pdo, "Get Supplier Payment Error: " . $e->getMessage());
        return null;
    }
}

function listSupplierPayments(PDO $pdo, array $filters = [], int $page = 1, int $pageSize = 20): array {
    $offset = ($page - 1) * $pageSize;
    $sqlParams = [];
    $whereClauses = ["sp.is_deleted = 0"];
    if (!empty($filters['payment_number'])) {
        $whereClauses[] = "sp.payment_number LIKE :payment_number";
        $sqlParams[':payment_number'] = '%' . $filters['payment_number'] . '%';
    }
    if (!empty($filters['supplier_account_code'])) {
        $whereClauses[] = "s.supplier_account_code LIKE :supplier_account_code";
        $sqlParams[':supplier_account_code'] = '%' . $filters['supplier_account_code'] . '%';
    }
    if (!empty($filters['supplier_id'])) {
        $whereClauses[] = "sp.supplier_id = :supplier_id";
        $sqlParams[':supplier_id'] = $filters['supplier_id'];
    }
    if (!empty($filters['invoice_id'])) {
        $whereClauses[] = "sp.invoice_id = :invoice_id";
        $sqlParams[':invoice_id'] = $filters['invoice_id'];
    }
    if (!empty($filters['date_from'])) {
        $whereClauses[] = "sp.payment_date >= :date_from";
        $sqlParams[':date_from'] = $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $whereClauses[] = "sp.payment_date <= :date_to";
        $sqlParams[':date_to'] = $filters['date_to'];
    }
    $whereSql = count($whereClauses) > 0 ? "WHERE " . implode(" AND ", $whereClauses) : "";

    $countSql = "SELECT COUNT(sp.id) FROM supplier_payments sp LEFT JOIN suppliers s ON sp.supplier_id = s.id $whereSql";
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($sqlParams);
    $totalRecords = (int)$stmtCount->fetchColumn();

    $orderBy = "sp.payment_date";
    $orderDir = "DESC";
    if (!empty($filters['sort_by'])) {
        $allowedSorts = ['payment_number', 'supplier_name', 'payment_date', 'amount'];
        $sortKey = $filters['sort_by'];
        if ($sortKey === 'supplier_name') {
            $orderBy = 's.supplier_name';
        } elseif ($sortKey === 'amount') {
            $orderBy = 'sp.amount';
        } elseif (in_array($sortKey, $allowedSorts)) {
            $orderBy = 'sp.' . $sortKey;
        }
    }
    if (!empty($filters['sort_order']) && in_array(strtoupper($filters['sort_order']), ['ASC', 'DESC'])) {
        $orderDir = strtoupper($filters['sort_order']);
    }
    $dataSql = "SELECT sp.*, s.supplier_name, s.supplier_account_code, si.bill_number, a.name AS payment_account_name
    FROM supplier_payments sp
    LEFT JOIN suppliers s ON sp.supplier_id = s.id
    LEFT JOIN supplier_invoices si ON sp.invoice_id = si.id
    LEFT JOIN accounts a ON sp.payment_account_code = a.code
    $whereSql ORDER BY $orderBy $orderDir LIMIT :limit OFFSET :offset";
    $stmtData = $pdo->prepare($dataSql);
    foreach ($sqlParams as $key => $value) {
        $stmtData->bindValue($key, $value);
    }
    $stmtData->bindValue(':limit', $pageSize, PDO::PARAM_INT);
    $stmtData->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmtData->execute();
    $payments = $stmtData->fetchAll(PDO::FETCH_ASSOC);
    return [
        'data' => $payments,
        'total_records' => $totalRecords,
        'current_page' => $page,
        'page_size' => $pageSize,
        'total_pages' => $totalRecords > 0 ? (int)ceil($totalRecords / $pageSize) : 0
    ];
}


function getSupplierHistory(PDO $pdo, int $supplierId): array {
    try {
        $sql = "
            SELECT al.created_at, u.username, al.action, al.entity, al.entity_id, al.additional_info
            FROM audit_logs al
            LEFT JOIN users u ON al.user_id = u.id
            WHERE
                (al.entity = 'suppliers' AND al.entity_id = :sid1) OR
                (al.entity = 'purchase_requests' AND al.entity_id IN (SELECT id FROM purchase_requests WHERE supplier_id = :sid2)) OR
                (al.entity = 'goods_receipts' AND al.entity_id IN (SELECT id FROM goods_receipts WHERE supplier_id = :sid3)) OR
                (al.entity = 'supplier_invoices' AND al.entity_id IN (SELECT id FROM supplier_invoices WHERE supplier_id = :sid4)) OR
                (al.entity = 'supplier_debit_notes' AND al.entity_id IN (SELECT id FROM supplier_debit_notes WHERE supplier_id = :sid5)) OR
                (al.entity = 'supplier_payments' AND al.entity_id IN (SELECT id FROM supplier_payments WHERE supplier_id = :sid6))
            ORDER BY al.created_at DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':sid1' => $supplierId, ':sid2' => $supplierId, ':sid3' => $supplierId,
            ':sid4' => $supplierId, ':sid5' => $supplierId, ':sid6' => $supplierId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        logError($pdo, "Get Supplier History Error for Supplier ID $supplierId: " . $e->getMessage());
        return [];
    }
}

function getSupplierStatementData(PDO $pdo, int $supplierId, string $asOfDate): array {
    $supplier = getSupplier($pdo, $supplierId);
    if (!$supplier) {
        return ['transactions' => [], 'aging' => []];
    }
    $apAccountCode = $supplier['supplier_account_code'];

    $stmt = $pdo->prepare("
        SELECT transaction_date, description,
               (CASE WHEN debit_account = :ap_code THEN amount ELSE 0 END) as debit,
               (CASE WHEN credit_account = :ap_code THEN amount ELSE 0 END) as credit
        FROM transactions
        WHERE (debit_account = :ap_code OR credit_account = :ap_code)
          AND transaction_date <= :as_of_date
          AND is_deleted = 0
        ORDER BY transaction_date, id
    ");
    $stmt->execute([':ap_code' => $apAccountCode, ':as_of_date' => $asOfDate]);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $balance = 0.0;
    $statementTransactions = [];
    foreach ($transactions as $tx) {
        $balance += (float)$tx['credit'] - (float)$tx['debit'];
        $statementTransactions[] = [
            'date' => $tx['transaction_date'],
            'reference' => '',
            'description' => $tx['description'],
            'debit' => (float)$tx['debit'],
            'credit' => (float)$tx['credit'],
            'balance' => $balance
        ];
    }

    $agingStmt = $pdo->prepare("
        SELECT date, grand_total, amount_paid
        FROM supplier_invoices
        WHERE supplier_id = :supplier_id AND status NOT IN ('paid', 'debited', 'cancelled') AND date <= :as_of_date
          AND is_deleted = 0
    ");
    $agingStmt->execute([':supplier_id' => $supplierId, ':as_of_date' => $asOfDate]);
    $unpaidInvoices = $agingStmt->fetchAll(PDO::FETCH_ASSOC);

    $aging = [
        'current' => 0.0, '30_days' => 0.0, '60_days' => 0.0,
        '90_days' => 0.0, '120_plus_days' => 0.0, 'total_due' => 0.0
    ];
    $asOfDateTime = new DateTime($asOfDate);
    foreach ($unpaidInvoices as $invoice) {
        $outstanding = (float)$invoice['grand_total'] - (float)$invoice['amount_paid'];
        if ($outstanding <= 0.009) {
            continue;
        }
        $invoiceDate = new DateTime($invoice['date']);
        $daysSinceInvoice = $asOfDateTime->diff($invoiceDate)->days;
        if ($daysSinceInvoice <= 30) $aging['current'] += $outstanding;
        elseif ($daysSinceInvoice <= 60) $aging['30_days'] += $outstanding;
        elseif ($daysSinceInvoice <= 90) $aging['60_days'] += $outstanding;
        elseif ($daysSinceInvoice <= 120) $aging['90_days'] += $outstanding;
        else $aging['120_plus_days'] += $outstanding;
        $aging['total_due'] += $outstanding;
    }

    return [
        'transactions' => $statementTransactions,
        'aging' => $aging
    ];
}

function getAllSupplierBalances(PDO $pdo, string $asOfDate): array {
    try {
        $stmt = $pdo->prepare("
            SELECT
                s.id as supplier_id,
                s.supplier_name,
                s.supplier_account_code,
                (
                    SELECT COALESCE(SUM(t.amount), 0)
                    FROM transactions t
                    WHERE t.credit_account = s.supplier_account_code
                      AND t.transaction_date <= :as_of_date1
                      AND t.is_deleted = 0
                ) - (
                    SELECT COALESCE(SUM(t.amount), 0)
                    FROM transactions t
                    WHERE t.debit_account = s.supplier_account_code
                      AND t.transaction_date <= :as_of_date2
                      AND t.is_deleted = 0
                ) as balance
            FROM suppliers s
            WHERE s.is_deleted = 0
            ORDER BY s.supplier_name ASC
        ");
        $stmt->execute([
            ':as_of_date1' => $asOfDate,
            ':as_of_date2' => $asOfDate
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        logError($pdo, "Get All Supplier Balances Error: " . $e->getMessage());
        return [];
    }
}

function getSupplierBalance(PDO $pdo, int $supplierId, string $asOfDate = '2999-12-31'): float {
    $supplier = getSupplier($pdo, $supplierId);
    if (!$supplier) {
        return 0.0;
    }
    $apCode = $supplier['supplier_account_code'];
    $stmt = $pdo->prepare("
        SELECT
            (SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE credit_account = ? AND transaction_date <= ? AND is_deleted = 0)
            - (SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE debit_account = ? AND transaction_date <= ? AND is_deleted = 0)
    ");
    $stmt->execute([$apCode, $asOfDate, $apCode, $asOfDate]);
    return (float)$stmt->fetchColumn();
}

function supplier_ledger_ensure_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS supplier_ledger (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        supplier_id INTEGER NOT NULL,
        transaction_id INTEGER NOT NULL,
        journal_entry_id INTEGER NOT NULL,
        date DATE NOT NULL,
        description TEXT,
        debit REAL NOT NULL DEFAULT 0,
        credit REAL NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        is_deleted INTEGER NOT NULL DEFAULT 0,
        UNIQUE (supplier_id, transaction_id),
        FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
    );");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_supplier_ledger_supplier ON supplier_ledger(supplier_id, is_deleted, date);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_supplier_ledger_je ON supplier_ledger(journal_entry_id);");
}

function supplier_ledger_resolve_description(PDO $pdo, int $jeId, string $txDesc, ?string $jeDescPre = null): string {
    if ($jeId > 0) {
        if ($jeDescPre === null) {
            $stmt = $pdo->prepare("SELECT description FROM journal_entries WHERE id = ?");
            $stmt->execute([$jeId]);
            $fetched = $stmt->fetchColumn();
            $jeDescPre = ($fetched === false) ? null : (string)$fetched;
        }
        if ($jeDescPre !== null && $jeDescPre !== '') {
            return $jeDescPre;
        }
    }
    return $txDesc;
}

function getSupplierLedger(PDO $pdo, int $supplierId): array {
    try {
        supplier_ledger_ensure_schema($pdo);
        $stmt = $pdo->prepare("
            SELECT date, description, debit, credit
            FROM supplier_ledger
            WHERE supplier_id = ? AND is_deleted = 0
            ORDER BY date, id
        ");
        $stmt->execute([$supplierId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $balance = 0.0;
        $ledger = [];
        foreach ($rows as $row) {
            $balance += (float)$row['credit'] - (float)$row['debit'];
            $ledger[] = [
                'date' => $row['date'],
                'description' => $row['description'],
                'debit' => (float)$row['debit'],
                'credit' => (float)$row['credit'],
                'balance' => $balance,
            ];
        }
        return $ledger;
    } catch (PDOException $e) {
        logError($pdo, "Get Supplier Ledger Error: " . $e->getMessage());
        return [];
    }
}

function backfillSupplierLedger(PDO $pdo): int {
    try {
        supplier_ledger_ensure_schema($pdo);
        $suppliers = $pdo->query("SELECT id, supplier_account_code FROM suppliers WHERE is_deleted = 0")->fetchAll(PDO::FETCH_ASSOC);
        $stmtUp = $pdo->prepare("
            INSERT INTO supplier_ledger (supplier_id, transaction_id, journal_entry_id, date, description, debit, credit)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT (supplier_id, transaction_id) DO NOTHING
        ");
        $stmtTx = $pdo->prepare("
            SELECT t.id, t.journal_entry_id, t.transaction_date, t.description,
                   (CASE WHEN t.debit_account = ? THEN t.amount ELSE 0 END) AS debit,
                   (CASE WHEN t.credit_account = ? THEN t.amount ELSE 0 END) AS credit,
                   je.description AS je_description
            FROM transactions t
            LEFT JOIN journal_entries je ON je.id = t.journal_entry_id
            WHERE (t.debit_account = ? OR t.credit_account = ?)
              AND t.is_deleted = 0
            ORDER BY t.transaction_date, t.id
        ");
        $inserted = 0;
        foreach ($suppliers as $supplier) {
            $apCode = $supplier['supplier_account_code'];
            $stmtTx->execute([$apCode, $apCode, $apCode, $apCode]);
            $txs = $stmtTx->fetchAll(PDO::FETCH_ASSOC);
            foreach ($txs as $tx) {
                $desc = supplier_ledger_resolve_description($pdo, (int)$tx['journal_entry_id'], (string)$tx['description'], $tx['je_description']);
                $stmtUp->execute([
                    $supplier['id'],
                    $tx['id'],
                    $tx['journal_entry_id'],
                    $tx['transaction_date'],
                    $desc,
                    $tx['debit'],
                    $tx['credit'],
                ]);
                $inserted += $stmtUp->rowCount();
            }
        }
        return $inserted;
    } catch (PDOException $e) {
        logError($pdo, "Backfill Supplier Ledger Error: " . $e->getMessage());
        return 0;
    }
}

function supplier_ledger_handle_event(?PDO $pdo, array $context): void {
    if (!$pdo) return;
    try {
        supplier_ledger_ensure_schema($pdo);
        if (isset($context['debit'], $context['credit'])) {
            supplier_ledger_on_transaction_created($pdo, $context);
        } elseif (isset($context['data'], $context['transaction'])) {
            supplier_ledger_on_transaction_updated($pdo, $context);
        } elseif (isset($context['transaction'])) {
            supplier_ledger_on_transaction_deleted($pdo, $context);
        } elseif (isset($context['financial_period_id'])) {
        } elseif (isset($context['old'])) {
            supplier_ledger_on_journal_entry_updated($pdo, $context);
        } elseif (isset($context['entry'])) {
            supplier_ledger_on_journal_entry_deleted($pdo, $context);
        }
    } catch (Throwable $e) {
        error_log('supplier_ledger_handle_event: ' . $e->getMessage());
    }
}

function supplier_ledger_on_transaction_created(PDO $pdo, array $context): void {
    $txId = (int)$context['id'];
    $jeId = (int)$context['journal_entry_id'];
    $amount = (float)$context['amount'];
    $date = (string)$context['transaction_date'];
    $txDesc = (string)$context['description'];
    supplier_ledger_sync_line($pdo, (string)$context['debit'], $txId, $jeId, $date, $txDesc, $amount, 0.0);
    supplier_ledger_sync_line($pdo, (string)$context['credit'], $txId, $jeId, $date, $txDesc, 0.0, $amount);
}

function supplier_ledger_on_transaction_updated(PDO $pdo, array $context): void {
    $txId = (int)$context['id'];
    $data = $context['data'];
    $tx = $context['transaction'];
    $jeId = (int)($tx['journal_entry_id'] ?? 0);
    $amount = isset($data['amount']) ? (float)$data['amount'] : (float)($tx['amount'] ?? 0);
    $date = isset($data['transaction_date']) ? (string)$data['transaction_date'] : (string)($tx['transaction_date'] ?? '');
    $txDesc = isset($data['description']) ? (string)$data['description'] : (string)($tx['description'] ?? '');
    supplier_ledger_sync_line($pdo, (string)($tx['debit_account'] ?? ''), $txId, $jeId, $date, $txDesc, $amount, 0.0);
    supplier_ledger_sync_line($pdo, (string)($tx['credit_account'] ?? ''), $txId, $jeId, $date, $txDesc, 0.0, $amount);
}

function supplier_ledger_on_transaction_deleted(PDO $pdo, array $context): void {
    $txId = (int)$context['id'];
    $tx = $context['transaction'];
    supplier_ledger_delete_line($pdo, (string)($tx['debit_account'] ?? ''), $txId);
    supplier_ledger_delete_line($pdo, (string)($tx['credit_account'] ?? ''), $txId);
}

function supplier_ledger_on_journal_entry_updated(PDO $pdo, array $context): void {
    $jeId = (int)$context['id'];
    if ($jeId <= 0) return;
    $up = $pdo->prepare("UPDATE supplier_ledger SET description = ? WHERE journal_entry_id = ? AND is_deleted = 0");
    $up->execute([(string)$context['description'], $jeId]);
}

function supplier_ledger_on_journal_entry_deleted(PDO $pdo, array $context): void {
    $jeId = (int)$context['id'];
    $del = $pdo->prepare("UPDATE supplier_ledger SET is_deleted = 1 WHERE journal_entry_id = ? AND is_deleted = 0");
    $del->execute([$jeId]);
}

function supplier_ledger_sync_line(PDO $pdo, string $accountCode, int $txId, int $jeId, string $date, string $txDesc, float $debit, float $credit): void {
    if ($accountCode === '') return;
    $stmt = $pdo->prepare("SELECT id FROM suppliers WHERE supplier_account_code = ? AND is_deleted = 0");
    $stmt->execute([$accountCode]);
    $supplierId = $stmt->fetchColumn();
    if ($supplierId === false) return;
    $supplierId = (int)$supplierId;

    $desc = supplier_ledger_resolve_description($pdo, $jeId, $txDesc);
    $up = $pdo->prepare("
        INSERT INTO supplier_ledger (supplier_id, transaction_id, journal_entry_id, date, description, debit, credit)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT (supplier_id, transaction_id) DO UPDATE SET
            journal_entry_id = excluded.journal_entry_id,
            date = excluded.date,
            description = excluded.description,
            debit = excluded.debit,
            credit = excluded.credit,
            is_deleted = 0
    ");
    $up->execute([$supplierId, $txId, $jeId, $date, $desc, $debit, $credit]);
}

function supplier_ledger_delete_line(PDO $pdo, string $accountCode, int $txId): void {
    if ($accountCode === '') return;
    $stmt = $pdo->prepare("SELECT id FROM suppliers WHERE supplier_account_code = ? AND is_deleted = 0");
    $stmt->execute([$accountCode]);
    $supplierId = $stmt->fetchColumn();
    if ($supplierId === false) return;
    $supplierId = (int)$supplierId;

    $del = $pdo->prepare("UPDATE supplier_ledger SET is_deleted = 1 WHERE supplier_id = ? AND transaction_id = ?");
    $del->execute([$supplierId, $txId]);
}