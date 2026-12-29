<?php
require_once(CORE_PATH . 'audit_logs.php');
require_once(CORE_PATH . 'error_handling.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'transactions.php');
require_once(CORE_PATH . 'journal_entries.php');
require_once(CORE_PATH . 'vat_rates.php');
require_once(CORE_PATH . 'financial_periods.php');

function getClientBalance(PDO $pdo, string $arCode): float {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN debit_account = ? THEN amount ELSE 0 END), 0) - COALESCE(SUM(CASE WHEN credit_account = ? THEN amount ELSE 0 END), 0) FROM transactions WHERE (debit_account = ? OR credit_account = ?) AND is_deleted = 0");
    $stmt->execute([$arCode, $arCode, $arCode, $arCode]);
    return (float)$stmt->fetchColumn();
}

function createClient(PDO $pdo, array $data, int $userId): array {
    $clientConfig = require(CONFIG_PATH . 'client/config.php');
    $arParentCode = $clientConfig['accounts_receivable_parent_code'];
    $requiredFields = ['client_name', 'client_account_code'];
    foreach ($requiredFields as $field) {
        if (empty(trim($data[$field]))) {
            return ['success' => false, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' is required.'];
        }
    }
    if (!preg_match('/^[a-zA-Z0-9_-]+$/', $data['client_account_code'])) {
        return ['success' => false, 'message' => 'Client Account Code can only contain letters, numbers, underscores, and hyphens.'];
    }
    if (strlen($data['client_account_code']) > 20) {
        return ['success' => false, 'message' => 'Client Account Code max 20 chars.'];
    }
    try {
        $pdo->beginTransaction();
        $stmtCheck = $pdo->prepare("SELECT id FROM clients WHERE (client_account_code = :acc_code OR client_name = :name) AND is_deleted = 0");
        $stmtCheck->execute([':acc_code' => $data['client_account_code'], ':name' => $data['client_name']]);
        if ($stmtCheck->fetch()) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'A client with this Account Code or Name already exists.'];
        }
        $arParent = getAccount($pdo, $arParentCode);
        if (empty($arParent)) {
            $pdo->rollBack();
            return ['success' => false, 'message' => "Accounts Receivable parent account ($arParentCode) not found."];
        }
        $clientArAccountCode = $data['client_account_code'];
        $clientArAccountName = trim($data['client_name']);
        $clientArAccountDescription = "Accounts receivable for client: " . trim($data['client_name']);
        $existingArAccount = getAccount($pdo, $clientArAccountCode);
        if (!$existingArAccount) {
            $accountCreated = createAccount(
                $pdo,
                $clientArAccountCode,
                $clientArAccountName,
                'Asset',
                $userId,
                $clientArAccountDescription,
                $arParentCode,
                false
            );
            if (!$accountCreated) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Failed to create client-specific AR account.'];
            }
        } else {
            if (($existingArAccount['name'] !== $clientArAccountName) || ($existingArAccount['description'] !== $clientArAccountDescription) ) {
                $updateSuccess = updateAccount($pdo, $clientArAccountCode, $clientArAccountName, $clientArAccountDescription, $userId);
                if (!$updateSuccess) {
                    logError($pdo, "Warning: Failed to update existing AR account {$clientArAccountCode} name/description during client creation.", '', 'warning');
                }
            }
            logError($pdo, "Notice: AR account {$clientArAccountCode} already existed but was potentially updated during client creation for " . $data['client_name'], '', 'warning');
        }
        $stmtMod = $pdo->prepare("SELECT id FROM modules WHERE path = 'Client'");
        $stmtMod->execute();
        $clientModuleId = (int)$stmtMod->fetchColumn();
        if ($clientModuleId > 0) {
            $stmtUpdateModule = $pdo->prepare("UPDATE accounts SET module_id = ? WHERE code = ?");
            $stmtUpdateModule->execute([$clientModuleId, $clientArAccountCode]);
        }
        $sql = "INSERT INTO clients (client_account_code, client_name, phone, email, client_information, created_by, created_at, updated_at)
        VALUES (:acc_code, :name, :phone, :email, :info, :user_id, datetime('now'), datetime('now'))";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':acc_code' => $clientArAccountCode,
            ':name' => trim($data['client_name']),
            ':phone' => trim($data['phone'] ?? ''),
            ':email' => trim($data['email'] ?? ''),
            ':info' => trim($data['client_information'] ?? ''),
            ':user_id' => $userId,
        ]);
        $clientId = $pdo->lastInsertId();
        createAuditLog($pdo, $userId, 'create', 'clients', $clientId, "Created client: " . $data['client_name']);
        $pdo->commit();
        return ['success' => true, 'message' => 'Client created successfully.', 'id' => $clientId];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Client DB Error: " . $e->getMessage());
        if ($e->getCode() === '23000') {
            return ['success' => false, 'message' => 'A client with this name or account code already exists. Please use a different name or code.'];
        }
        return ['success' => false, 'message' => 'Database error creating client. Please try again.'];
    }
}

function getClient(PDO $pdo, int $clientId): ?array {
    try {
        $stmt = $pdo->prepare("SELECT * FROM clients WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$clientId]);
        $client = $stmt->fetch(PDO::FETCH_ASSOC);
        return $client ?: null;
    } catch (PDOException $e) {
        logError($pdo, "Get Client Error: Client ID $clientId - " . $e->getMessage());
        return null;
    }
}

function updateClient(PDO $pdo, int $clientId, array $data, int $userId): array {
    $requiredFields = ['client_name'];
    foreach ($requiredFields as $field) {
        if (empty(trim($data[$field]))) {
            return ['success' => false, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' is required.'];
        }
    }
    try {
        $pdo->beginTransaction();
        $client = getClient($pdo, $clientId);
        if(!$client) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Client not found.'];
        }
        $stmt = $pdo->prepare("SELECT id FROM clients WHERE client_name = ? AND id != ? AND is_deleted = 0");
        $stmt->execute([trim($data['client_name']), $clientId]);
        if ($stmt->fetch()) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Another client with this name already exists.'];
        }
        $sql = "UPDATE clients SET
        client_name = :name, phone = :phone, email = :email,
        client_information = :info, updated_at = datetime('now')
        WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':name' => trim($data['client_name']),
            ':phone' => trim($data['phone'] ?? ''),
            ':email' => trim($data['email'] ?? ''),
            ':info' => trim($data['client_information'] ?? ''),
            ':id' => $clientId,
        ]);
        if ($client['client_name'] !== trim($data['client_name'])) {
            $newArAccountName = trim($data['client_name']);
            $newArAccountDescription = "Accounts receivable for client: " . trim($data['client_name']);
            $updateAccountSuccess = updateAccount($pdo, $client['client_account_code'], $newArAccountName, $newArAccountDescription, $userId);
            if(!$updateAccountSuccess) {
                logError($pdo, "Warning: Failed to sync AR account name for client ID {$clientId}, AR code {$client['client_account_code']}", "", "warning");
            }
        }
        createAuditLog($pdo, $userId, 'update', 'clients', $clientId, "Updated client: " . $data['client_name']);
        $pdo->commit();
        return ['success' => true, 'message' => 'Client updated successfully.'];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Update Client DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error updating client.'];
    }
}

function deleteClient(PDO $pdo, int $clientId, int $userId): array {
    try {
        $client = getClient($pdo, $clientId);
        if (!$client) {
            return ['success' => false, 'message' => 'Client not found.'];
        }
        $clientConfig = require(MODULES_PATH . 'Client/config.php');
        if ($client['client_account_code'] === $clientConfig['accounts_receivable_parent_code']) {
            return ['success' => false, 'message' => 'Cannot delete the main Accounts Receivable client record. This is a system configuration issue.'];
        }
        $arBalance = getClientBalance($pdo, $client['client_account_code']);
        if (abs($arBalance) > 0.004) {
            return ['success' => false, 'message' => 'Cannot delete client. Their AR account has an outstanding balance of R' . number_format($arBalance, 2) . '. Settle the balance to R0.00 before deleting.'];
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("UPDATE clients SET is_deleted = 1, updated_at = datetime('now') WHERE id = ?");
        $stmt->execute([$clientId]);
        $stmtAR = $pdo->prepare("UPDATE accounts SET module_id = 0 WHERE code = ?");
        $stmtAR->execute([$client['client_account_code']]);
        createAuditLog($pdo, $userId, 'delete', 'clients', $clientId, "Deleted client: " . $client['client_name']);
        $pdo->commit();
        return ['success' => true, 'message' => 'Client deleted successfully.'];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Delete Client Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error deleting client.'];
    }
}

function createClientOpeningBalance(PDO $pdo, int $clientId, float $amount, string $date, int $userId): array {
    $client = getClient($pdo, $clientId);
    if (!$client) {
        return ['success' => false, 'message' => 'Client not found.'];
    }
    if (abs($amount) < 0.005) {
        return ['success' => false, 'message' => 'Opening balance amount cannot be zero.'];
    }
    $financialPeriodId = getFinancialPeriodIdByDate($pdo, $date);
    if (!$financialPeriodId) {
        return ['success' => false, 'message' => 'No financial period found for the given date.'];
    }
    $arAccountCode = $client['client_account_code'];
    $stmtMod = $pdo->prepare("SELECT id FROM modules WHERE path = 'Client'");
    $stmtMod->execute();
    $mid = $stmtMod->fetchColumn();
    $module_id = $mid ? (int)$mid : 0;
    $absAmount = abs($amount);
    $pdo->beginTransaction();
    try {
        $jeDescription = "Opening Balance for " . $client['client_name'];
        $journalEntryId = createJournalEntry($pdo, $jeDescription, $date, $financialPeriodId, $userId);
        if (!$journalEntryId) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Could not create the opening-balance journal entry (the financial period for that date may be closed).'];
        }
        if ($module_id > 0) {
            $pdo->prepare("UPDATE journal_entries SET module_id = ? WHERE id = ?")->execute([$module_id, $journalEntryId]);
        }
        if ($amount > 0) {
            $txId = createTransaction($pdo, $journalEntryId, $arAccountCode, UNALLOCATED_ACC_CODE, $absAmount, "Opening Balance", $date, $financialPeriodId, $userId, $module_id, 0, '', true);
        } else {
            $txId = createTransaction($pdo, $journalEntryId, UNALLOCATED_ACC_CODE, $arAccountCode, $absAmount, "Opening Balance", $date, $financialPeriodId, $userId, $module_id, 0, '', true);
        }
        if (!$txId) {
            $pdo->rollBack();
            $detail = $_SESSION['transaction_error'] ?? '';
            return ['success' => false, 'message' => 'Could not post the opening-balance line.' . ($detail ? ' ' . $detail : '')];
        }
        createAuditLog($pdo, $userId, 'create', 'clients', $clientId, "Added opening balance R" . number_format($amount, 2) . " for client: " . $client['client_name']);
        $pdo->commit();
        return ['success' => true, 'message' => 'Opening balance of R' . number_format($amount, 2) . ' recorded for ' . $client['client_name'] . '.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Client Opening Balance Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Failed to record the opening balance. Please try again.'];
    }
}

function listClients(PDO $pdo, array $filters = [], int $page = 1, int $pageSize = 20): array {
    $offset = ($page - 1) * $pageSize;
    $sqlParams = [];
    $whereClauses = ["c.is_deleted = 0"];
    if (!empty($filters['client_account_code'])) {
        $whereClauses[] = "c.client_account_code LIKE :client_account_code";
        $sqlParams[':client_account_code'] = '%' . $filters['client_account_code'] . '%';
    }
    if (!empty($filters['client_name'])) {
        $whereClauses[] = "c.client_name LIKE :client_name";
        $sqlParams[':client_name'] = '%' . $filters['client_name'] . '%';
    }
    if (!empty($filters['email'])) {
        $whereClauses[] = "c.email LIKE :email";
        $sqlParams[':email'] = '%' . $filters['email'] . '%';
    }
    if (!empty($filters['phone'])) {
        $whereClauses[] = "c.phone LIKE :phone";
        $sqlParams[':phone'] = '%' . $filters['phone'] . '%';
    }
    if (!empty($filters['client_information'])) {
        $whereClauses[] = "c.client_information LIKE :client_information";
        $sqlParams[':client_information'] = '%' . $filters['client_information'] . '%';
    }
    $whereSql = count($whereClauses) > 0 ? "WHERE " . implode(" AND ", $whereClauses) : "";
    $countSql = "SELECT COUNT(*) FROM clients c $whereSql";
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($sqlParams);
    $totalRecords = (int)$stmtCount->fetchColumn();
    $orderBy = "c.client_name";
    $orderDir = "ASC";
    if (!empty($filters['sort_by'])) {
        $allowedSorts = ['client_account_code', 'client_name', 'email', 'phone', 'client_information', 'created_at'];
        if (in_array($filters['sort_by'], $allowedSorts)) {
            $orderBy = "c." . $filters['sort_by'];
        }
    }
    if (!empty($filters['sort_order']) && in_array(strtoupper($filters['sort_order']), ['ASC', 'DESC'])) {
        $orderDir = strtoupper($filters['sort_order']);
    }
    $dataSql = "SELECT c.* FROM clients c $whereSql ORDER BY $orderBy $orderDir LIMIT :limit OFFSET :offset";
    $stmtData = $pdo->prepare($dataSql);
    foreach ($sqlParams as $key => $value) {
        $stmtData->bindValue($key, $value);
    }
    $stmtData->bindValue(':limit', $pageSize, PDO::PARAM_INT);
    $stmtData->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmtData->execute();
    $clients = $stmtData->fetchAll(PDO::FETCH_ASSOC);
    return [
        'data' => $clients,
        'total_records' => $totalRecords,
        'current_page' => $page,
        'page_size' => $pageSize,
        'total_pages' => ceil($totalRecords / $pageSize)
    ];
}

function listClientRequests(PDO $pdo, array $filters = [], int $page = 1, int $pageSize = 20): array {
    $offset = ($page - 1) * $pageSize;
    $sqlParams = [];
    $whereClauses = ["cr.is_deleted = 0"];
    if (!empty($filters['request_number'])) {
        $whereClauses[] = "cr.request_number LIKE :request_number";
        $sqlParams[':request_number'] = '%' . $filters['request_number'] . '%';
    }
    if (!empty($filters['client_id'])) {
        $whereClauses[] = "cr.client_id = :client_id";
        $sqlParams[':client_id'] = $filters['client_id'];
    }
    if (!empty($filters['client_account_code'])) {
        $whereClauses[] = "c.client_account_code LIKE :client_account_code";
        $sqlParams[':client_account_code'] = '%' . $filters['client_account_code'] . '%';
    }
    if (!empty($filters['document_type'])) {
        $whereClauses[] = "cr.document_type = :document_type";
        $sqlParams[':document_type'] = $filters['document_type'];
    }
    if (!empty($filters['date_from'])) {
        $whereClauses[] = "cr.date >= :date_from";
        $sqlParams[':date_from'] = $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $whereClauses[] = "cr.date <= :date_to";
        $sqlParams[':date_to'] = $filters['date_to'];
    }
    if (!empty($filters['status'])) {
        $whereClauses[] = "cr.status = :status";
        $sqlParams[':status'] = $filters['status'];
    }
    $whereSql = count($whereClauses) > 0 ? "WHERE " . implode(" AND ", $whereClauses) : "";
    $countSql = "SELECT COUNT(cr.id) FROM client_requests cr JOIN clients c ON cr.client_id = c.id $whereSql";
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($sqlParams);
    $totalRecords = (int)$stmtCount->fetchColumn();
    $orderBy = "cr.date";
    $orderDir = "ASC";
    if (!empty($filters['sort_by'])) {
        $allowedSorts = ['request_number', 'client_name', 'document_type', 'date', 'grand_total', 'status'];
        $sortKeyFromFilter = $filters['sort_by'];
        $columnToOrderBy = '';
        if ($sortKeyFromFilter == 'client_name') {
            $columnToOrderBy = 'c.client_name';
        } elseif (in_array($sortKeyFromFilter, $allowedSorts)) {
            $columnToOrderBy = 'cr.' . $sortKeyFromFilter;
        }
        if (!empty($columnToOrderBy)) {
            $orderBy = $columnToOrderBy;
        }
    }
    if (!empty($filters['sort_order']) && in_array(strtoupper($filters['sort_order']), ['ASC', 'DESC'])) {
        $orderDir = strtoupper($filters['sort_order']);
    }
    $dataSql = "SELECT cr.*, c.client_name, c.client_account_code
    FROM client_requests cr
    JOIN clients c ON cr.client_id = c.id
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

function getNextDocumentNumber(PDO $pdo, string $docTypeKey): string {
    $clientConfig = require(CONFIG_PATH . 'client/config.php');
    $prefix = $clientConfig[$docTypeKey . '_prefix'] ?? strtoupper(substr($docTypeKey,0,2));
    $padding = $clientConfig['document_number_padding'] ?? 5;
    $startNumKeyMap = [
        'quote' => 'request_start_number',
        'estimate' => 'request_start_number',
        'pro_forma' => 'request_start_number',
        'job_card' => 'process_start_number',
        'delivery_note' => 'process_start_number',
        'invoice' => 'invoice_start_number',
        'credit_note' => 'credit_note_start_number'
    ];
    $actualStartNumKey = $startNumKeyMap[$docTypeKey] ?? 'request_start_number';
    $startNum = $clientConfig[$actualStartNumKey] ?? 1;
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

function createClientRequest(PDO $pdo, array $data, int $userId): array {
    $requiredFields = ['client_id', 'document_type', 'date', 'items'];
    foreach ($requiredFields as $field) {
        if (empty($data[$field])) {
            return ['success' => false, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' is required.'];
        }
    }
    if (!in_array($data['document_type'], ['quote', 'estimate', 'pro_forma'])) {
        return ['success' => false, 'message' => 'Invalid document type.'];
    }
    if (empty($data['items']) || !is_array($data['items'])) {
        return ['success' => false, 'message' => 'At least one item is required.'];
    }
    $docTypeKey = $data['document_type'];
    if ($docTypeKey === 'pro_forma_invoice') $docTypeKey = 'pro_forma';
    try {
        $pdo->beginTransaction();
        $client = getClient($pdo, (int)$data['client_id']);
        if (!$client) {
            return ['success' => false, 'message' => 'Selected client not found.'];
        }
        $requestNumber = getNextDocumentNumber($pdo, $docTypeKey);
        $totalAmount = 0;
        $vatTotal = 0;
        $grandTotal = 0;
        foreach($data['items'] as $item) {
            $itemQuantity = floatval($item['quantity'] ?? 0);
            $itemUnitPrice = floatval($item['unit_price'] ?? 0);
            $itemVatRateId = intval($item['vat_rate_id'] ?? 0);
            $lineSubTotal = $itemQuantity * $itemUnitPrice;
            $lineVatAmount = 0;
            if ($itemVatRateId > 0) {
                $vatRateInfo = getVATRate($pdo, $itemVatRateId);
                if ($vatRateInfo) {
                    $lineVatAmount = $lineSubTotal * (floatval($vatRateInfo['rate_value']) / 100);
                }
            }
            $totalAmount += $lineSubTotal;
            $vatTotal += $lineVatAmount;
        }
        $grandTotal = $totalAmount + $vatTotal;
        $sql = "INSERT INTO client_requests (request_number, client_id, document_type, attention_name, attention_number, phone, email, client_information, date, valid_date, due_date, notes, total_amount, vat_total, grand_total, status, revision_number, created_by, created_at, updated_at)
        VALUES (:req_num, :client_id, :doc_type, :att_name, :att_num, :phone, :email, :client_info, :date, :valid_date, :due_date, :notes, :total, :vat_total, :grand_total, 'draft', 0, :user_id, datetime('now'), datetime('now'))";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':req_num' => $requestNumber,
            ':client_id' => $data['client_id'],
            ':doc_type' => $data['document_type'],
            ':att_name' => trim($data['attention_name'] ?? ''),
            ':att_num' => trim($data['attention_number'] ?? ''),
            ':phone' => $client['phone'],
            ':email' => $client['email'],
            ':client_info' => $client['client_information'],
            ':date' => $data['date'],
            ':valid_date' => !empty($data['valid_date']) ? $data['valid_date'] : null,
            ':due_date' => !empty($data['due_date']) ? $data['due_date'] : null,
            ':notes' => trim($data['notes'] ?? ''),
            ':total' => $totalAmount,
            ':vat_total' => $vatTotal,
            ':grand_total' => $grandTotal,
            ':user_id' => $userId
        ]);
        $requestId = $pdo->lastInsertId();
        $itemSql = "INSERT INTO client_request_items (request_id, description, quantity, unit_price, vat_rate_id, vat_amount, line_total, order_num)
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
                if ($vatRateInfo) {
                    $lineVatAmount = $lineSubTotal * (floatval($vatRateInfo['rate_value']) / 100);
                }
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
                ':order_num' => $orderNum
            ]);
        }
        createAuditLog($pdo, $userId, 'create', 'client_requests', $requestId, "Created {$data['document_type']}: $requestNumber");
        $pdo->commit();
        return ['success' => true, 'message' => ucfirst(str_replace('_',' ',$data['document_type'])) . " created: $requestNumber", 'id' => $requestId, 'number' => $requestNumber];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Client Request DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error creating request. ' . $e->getMessage()];
    }
}

function createClientProcess(PDO $pdo, array $data, int $userId): array {
    $requiredFields = ['client_id', 'document_type', 'date'];
    foreach ($requiredFields as $field) {
        if (empty($data[$field])) {
            return ['success' => false, 'message' => ucfirst(str_replace('_', ' ', $field)) . ' is required.'];
        }
    }
    if (!in_array($data['document_type'], ['job_card', 'delivery_note', 'both'])) {
        return ['success' => false, 'message' => 'Invalid process document type.'];
    }
    try {
        $pdo->beginTransaction();
        $sourceDoc = null;
        if (!empty($data['client_request_id'])) {
            $sourceDoc = getClientRequest($pdo, (int)$data['client_request_id']);
        } else {
            $sourceDoc = getClient($pdo, (int)$data['client_id']);
        }
        if (!$sourceDoc) {
            return ['success' => false, 'message' => 'Source document or client not found.'];
        }
        $processTypesToCreate = ($data['document_type'] === 'both') ? ['job_card', 'delivery_note'] : [$data['document_type']];
        $createdProcessId = null;
        $createdProcessNumber = '';
        foreach ($processTypesToCreate as $docType) {
            $processNumber = getNextDocumentNumber($pdo, $docType);
            $sql = "INSERT INTO client_processes (process_number, client_request_id, client_id, document_type, attention_name, attention_number, phone, email, client_information, date, order_number, supplier_number, notes, created_by, created_at, updated_at)
            VALUES (:proc_num, :req_id, :client_id, :doc_type, :att_name, :att_num, :phone, :email, :client_info, :date, :order_num, :supp_num, :notes, :user_id, datetime('now'), datetime('now'))";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':proc_num' => $processNumber,
                ':req_id' => $data['client_request_id'] ?: null,
                ':client_id' => $data['client_id'],
                ':doc_type' => $docType,
                ':att_name' => trim($data['attention_name'] ?? $sourceDoc['attention_name'] ?? $sourceDoc['client_name']),
                ':att_num' => trim($data['attention_number'] ?? $sourceDoc['attention_number'] ?? $sourceDoc['phone']),
                ':phone' => $sourceDoc['phone'],
                ':email' => $sourceDoc['email'],
                ':client_info' => $sourceDoc['client_information'],
                ':date' => $data['date'],
                ':order_num' => trim($data['order_number'] ?? ''),
                ':supp_num' => trim($data['supplier_number'] ?? ''),
                ':notes' => trim($data['notes'] ?? ''),
                ':user_id' => $userId
            ]);
            $processId = $pdo->lastInsertId();
            if (!$createdProcessId) {
                $createdProcessId = $processId;
            }
            if ($createdProcessNumber) $createdProcessNumber .= ', ';
            $createdProcessNumber .= $processNumber;
            if (!empty($data['client_request_id']) && !empty($sourceDoc['items'])) {
                $itemLinkSql = "INSERT INTO client_process_items (process_id, item_id) VALUES (?, ?)";
                $itemLinkStmt = $pdo->prepare($itemLinkSql);
                foreach ($sourceDoc['items'] as $item) {
                    $itemLinkStmt->execute([$processId, $item['id']]);
                }
            }
            createAuditLog($pdo, $userId, 'create', 'client_processes', $processId, "Created {$docType}: $processNumber from request ID " . $data['client_request_id']);
        }
        if (!empty($data['client_request_id'])) {
            updateClientRequestStatus($pdo, $data['client_request_id'], 'converted_to_process', $userId, $createdProcessId, 'process');
        }
        $pdo->commit();
        $docTypeLabel = ($data['document_type'] === 'both') ? 'Process documents' : ucfirst(str_replace('_', ' ', $data['document_type']));
        return ['success' => true, 'message' => "$docTypeLabel created: $createdProcessNumber", 'id' => $createdProcessId, 'number' => $createdProcessNumber];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Client Process DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error creating process document. ' . $e->getMessage()];
    }
}

function updateClientRequest(PDO $pdo, int $requestId, array $data, int $userId): array {
    try {
        $pdo->beginTransaction();
        $existingRequest = getClientRequest($pdo, $requestId);
        if (!$existingRequest) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Original request not found for update.'];
        }
        $clientDetails = getClient($pdo, (int)$existingRequest['client_id']);
        if (!$clientDetails) {
            return ['success' => false, 'message' => 'Associated client could not be found.'];
        }
        $docTypeForAudit = $existingRequest['document_type'] ?? 'request';
        $totalAmount = 0;
        $vatTotal = 0;
        if (isset($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as $item) {
                $itemQuantity = floatval($item['quantity'] ?? 0);
                $itemUnitPrice = floatval($item['unit_price'] ?? 0);
                $itemVatRateId = intval($item['vat_rate_id'] ?? 0);
                $lineSubTotal = $itemQuantity * $itemUnitPrice;
                $lineVatAmount = 0;
                if ($itemVatRateId > 0) {
                    $vatRateInfo = getVATRate($pdo, $itemVatRateId);
                    if ($vatRateInfo) {
                        $lineVatAmount = $lineSubTotal * (floatval($vatRateInfo['rate_value']) / 100);
                    }
                }
                $totalAmount += $lineSubTotal;
                $vatTotal += $lineVatAmount;
            }
        }
        $grandTotal = $totalAmount + $vatTotal;
        $sql = "UPDATE client_requests SET
        attention_name = :att_name,
        attention_number = :att_num,
        phone = :phone,
        email = :email,
        client_information = :client_info,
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
            ':att_name' => $data['attention_name'],
            ':att_num' => $data['attention_number'],
            ':phone' => $clientDetails['phone'],
            ':email' => $clientDetails['email'],
            ':client_info' => $clientDetails['client_information'],
            ':date' => $data['date'],
            ':valid_date' => !empty($data['valid_date']) ? $data['valid_date'] : null,
            ':notes' => $data['notes'],
            ':total' => $totalAmount,
            ':vat_total' => $vatTotal,
            ':grand_total' => $grandTotal,
            ':revision_number' => $data['revision_number'],
            ':id' => $requestId
        ]);
        if ($stmt->rowCount() === 0) {
            $pdo->rollBack();
            $currentStatusCheck = $pdo->prepare("SELECT status FROM client_requests WHERE id = ?");
            $currentStatusCheck->execute([$requestId]);
            $status = $currentStatusCheck->fetchColumn();
            if ($status && $status !== 'draft') {
                return ['success' => false, 'message' => 'Request could not be updated. Status is not "draft".'];
            }
        }
        $deleteItemStmt = $pdo->prepare("DELETE FROM client_request_items WHERE request_id = ?");
        $deleteItemStmt->execute([$requestId]);
        $itemSql = "INSERT INTO client_request_items (request_id, description, quantity, unit_price, vat_rate_id, vat_amount, line_total, order_num)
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
                    if ($vatRateInfo) {
                        $lineVatAmount = $lineSubTotal * (floatval($vatRateInfo['rate_value']) / 100);
                    }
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
                    ':order_num' => $orderNum
                ]);
            }
        }
        $requestDoc = getClientRequest($pdo, $requestId);
        $displayNumber = $requestDoc['request_number'] . ($data['revision_number'] > 0 ? '_rev'.$data['revision_number'] : '');
        createAuditLog($pdo, $userId, 'update', 'client_requests', $requestId, "Updated " . ucfirst(str_replace('_',' ',$docTypeForAudit)) . ": {$displayNumber}");
        $pdo->commit();
        return ['success' => true, 'message' => ucfirst(str_replace('_',' ',$docTypeForAudit)) . " {$displayNumber} updated successfully."];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Update Client Request DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error updating request. ' . $e->getMessage()];
    }
}

function deleteClientRequest(PDO $pdo, int $requestId, int $userId): array {
    try {
        $request = getClientRequest($pdo, $requestId);
        if (!$request) {
            return ['success' => false, 'message' => 'Request not found.'];
        }
        if ($request['status'] !== 'draft') {
            return ['success' => false, 'message' => 'Only requests in "draft" status can be deleted.'];
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("UPDATE client_requests SET is_deleted = 1, updated_at = datetime('now') WHERE id = ?");
        $stmt->execute([$requestId]);
        createAuditLog($pdo, $userId, 'delete', 'client_requests', $requestId, "Deleted Request: " . $request['request_number']);
        $pdo->commit();
        return ['success' => true, 'message' => 'Request deleted successfully.'];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Delete Client Request Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Error deleting request: ' . $e->getMessage()];
    }
}

function deleteClientProcess(PDO $pdo, int $processId, int $userId): array {
    try {
        $process = getClientProcess($pdo, $processId);
        if (!$process) {
            return ['success' => false, 'message' => 'Process document not found.'];
        }
        if ($process['status'] === 'converted_to_invoice' || $process['status'] === 'completed') {
            return ['success' => false, 'message' => 'Cannot delete a process that has already been converted or completed.'];
        }
        $pdo->beginTransaction();
        if (!empty($process['client_request_id'])) {
            updateClientRequestStatus($pdo, (int)$process['client_request_id'], 'draft', $userId, null, null, true);
        }
        $stmt = $pdo->prepare("UPDATE client_processes SET is_deleted = 1, updated_at = datetime('now') WHERE id = ?");
        $stmt->execute([$processId]);
        createAuditLog($pdo, $userId, 'delete', 'client_processes', $processId, "Deleted Process: " . $process['process_number']);
        $pdo->commit();
        return ['success' => true, 'message' => 'Process document deleted successfully.'];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['success' => false, 'message' => 'Error deleting process document: ' . $e->getMessage()];
    }
}

function getClientProcess(PDO $pdo, int $processId): ?array {
    try {
        $stmt = $pdo->prepare("SELECT cp.*, c.client_name, c.client_account_code, cr.request_number
        FROM client_processes cp
        JOIN clients c ON cp.client_id = c.id
        LEFT JOIN client_requests cr ON cp.client_request_id = cr.id
        WHERE cp.id = ? AND cp.is_deleted = 0");
        $stmt->execute([$processId]);
        $process = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($process) {
            $itemStmt = $pdo->prepare("SELECT cri.*, vr.rate_name as vat_rate_name, vr.rate_value as vat_rate_value
            FROM client_request_items cri
            JOIN client_process_items cpi ON cri.id = cpi.item_id
            LEFT JOIN vat_rates vr ON cri.vat_rate_id = vr.id
            WHERE cpi.process_id = ? ORDER BY cri.order_num ASC");
            $itemStmt->execute([$processId]);
            $process['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return $process ?: null;
    } catch (PDOException $e) {
        logError($pdo, "Get Client Process Error: " . $e->getMessage());
        return null;
    }
}

function listClientProcesses(PDO $pdo, array $filters = [], int $page = 1, int $pageSize = 20): array {
    $offset = ($page - 1) * $pageSize;
    $sqlParams = [];
    $whereClauses = ["cp.is_deleted = 0"];
    $whereSql = count($whereClauses) > 0 ? "WHERE " . implode(" AND ", $whereClauses) : "";
    $countSql = "SELECT COUNT(cp.id) FROM client_processes cp JOIN clients c ON cp.client_id = c.id $whereSql";
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($sqlParams);
    $totalRecords = (int)$stmtCount->fetchColumn();
    $orderBy = "cp.date DESC";
    $dataSql = "SELECT cp.*, c.client_name, c.client_account_code, cr.request_number
    FROM client_processes cp
    JOIN clients c ON cp.client_id = c.id
    LEFT JOIN client_requests cr ON cp.client_request_id = cr.id
    $whereSql ORDER BY $orderBy LIMIT :limit OFFSET :offset";
    $stmtData = $pdo->prepare($dataSql);
    foreach ($sqlParams as $key => $value) {
        $stmtData->bindValue($key, $value);
    }
    $stmtData->bindValue(':limit', $pageSize, PDO::PARAM_INT);
    $stmtData->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmtData->execute();
    $processes = $stmtData->fetchAll(PDO::FETCH_ASSOC);
    return [
        'data' => $processes,
        'total_records' => $totalRecords,
        'current_page' => $page,
        'page_size' => $pageSize,
        'total_pages' => ceil($totalRecords / $pageSize)
    ];
}

function getClientRequest(PDO $pdo, int $requestId): ?array {
    try {
        $stmt = $pdo->prepare("SELECT cr.*, c.client_name, c.client_account_code
        FROM client_requests cr
        JOIN clients c ON cr.client_id = c.id
        WHERE cr.id = ? AND cr.is_deleted = 0");
        $stmt->execute([$requestId]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($request) {
            $itemStmt = $pdo->prepare("SELECT cri.*, vr.rate_name as vat_rate_name, vr.rate_value as vat_rate_value
            FROM client_request_items cri
            LEFT JOIN vat_rates vr ON cri.vat_rate_id = vr.id
            WHERE cri.request_id = ? ORDER BY cri.order_num ASC");
            $itemStmt->execute([$requestId]);
            $request['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return $request ?: null;
    } catch (PDOException $e) {
        logError($pdo, "Get Client Request Error: " . $e->getMessage());
        return null;
    }
}

function listPredefinedItems(PDO $pdo): array {
    try {
        $stmt = $pdo->query("SELECT id, description, unit_price FROM predefined_items ORDER BY description ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        logError($pdo, "List Predefined Items Error: " . $e->getMessage());
        return [];
    }
}

function createPredefinedItem(PDO $pdo, string $description, float $unitPrice, int $userId): array {
    if (empty(trim($description))) {
        return ['success' => false, 'message' => 'Description cannot be empty.'];
    }
    if ($unitPrice < 0) {
        return ['success' => false, 'message' => 'Unit price cannot be negative.'];
    }
    try {
        $stmt = $pdo->prepare("SELECT id FROM predefined_items WHERE description = ?");
        $stmt->execute([trim($description)]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => 'A predefined item with this description already exists.'];
        }
        $stmt = $pdo->prepare("INSERT INTO predefined_items (description, unit_price, created_by) VALUES (?, ?, ?)");
        $stmt->execute([trim($description), $unitPrice, $userId]);
        $itemId = $pdo->lastInsertId();
        createAuditLog($pdo, $userId, 'create', 'predefined_items', $itemId, "Created predefined item: " . trim($description));
        return ['success' => true, 'message' => 'Predefined item saved.', 'id' => $itemId];
    } catch (PDOException $e) {
        logError($pdo, "Create Predefined Item DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error saving predefined item.'];
    }
}

function deletePredefinedItem(PDO $pdo, int $itemId, int $userId): array {
    try {
        $stmt = $pdo->prepare("DELETE FROM predefined_items WHERE id = ?");
        $stmt->execute([$itemId]);
        if ($stmt->rowCount() > 0) {
            createAuditLog($pdo, $userId, 'delete', 'predefined_items', $itemId, "Deleted predefined item ID: $itemId");
            return ['success' => true, 'message' => 'Predefined item deleted.'];
        }
        return ['success' => false, 'message' => 'Predefined item not found or already deleted.'];
    } catch (PDOException $e) {
        logError($pdo, "Delete Predefined Item DB Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error deleting predefined item.'];
    }
}

function updateClientRequestStatus(PDO $pdo, int $requestId, string $newStatus, int $userId, ?int $convertedToId = null, ?string $convertedToType = null, bool $clearLinks = false): bool {
    try {
        $allowedStatuses = ['draft', 'sent', 'converted_to_process', 'converted_to_invoice', 'cancelled', 'revised'];
        if (!in_array($newStatus, $allowedStatuses)) {
            throw new InvalidArgumentException("Invalid status: $newStatus");
        }
        $sql = "UPDATE client_requests SET status = :status, updated_at = datetime('now')";
        $params = [':status' => $newStatus, ':id' => $requestId];
        if ($clearLinks) {
            $sql .= ", converted_to_process_id = NULL, converted_to_invoice_id = NULL";
        }
        elseif ($convertedToId && $convertedToType) {
            if ($convertedToType === 'process') {
                $sql .= ", converted_to_process_id = :converted_id";
            } elseif ($convertedToType === 'invoice') {
                $sql .= ", converted_to_invoice_id = :converted_id";
            }
            $params[':converted_id'] = $convertedToId;
        }
        $sql .= " WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        createAuditLog($pdo, $userId, 'status_change', 'client_requests', $requestId, "Status changed to $newStatus" . ($convertedToId ? " (Converted to $convertedToType ID: $convertedToId)" : ""));
        return true;
    } catch (Exception $e) {
        logError($pdo, "Update Client Request Status Error: " . $e->getMessage());
        return false;
    }
}

function updateClientProcessStatus(PDO $pdo, int $processId, string $newStatus, int $userId, ?int $convertedToInvoiceId = null): bool {
    try {
        $allowedStatuses = ['draft', 'active', 'converted_to_invoice', 'completed', 'cancelled'];
        if (!in_array($newStatus, $allowedStatuses)) {
            throw new InvalidArgumentException("Invalid process status: $newStatus");
        }
        $sql = "UPDATE client_processes SET status = :status, updated_at = datetime('now')";
        $params = [':status' => $newStatus, ':id' => $processId];
        if ($convertedToInvoiceId) {
            $sql .= ", converted_to_invoice_id = :invoice_id";
            $params[':invoice_id'] = $convertedToInvoiceId;
        }
        $sql .= " WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        createAuditLog($pdo, $userId, 'status_change', 'client_processes', $processId, "Status changed to $newStatus" . ($convertedToInvoiceId ? " (Converted to Invoice ID: $convertedToInvoiceId)" : ""));
        return true;
    } catch (Exception $e) {
        logError($pdo, "Update Client Process Status Error: " . $e->getMessage());
        return false;
    }
}

function createClientInvoice(PDO $pdo, array $data, int $userId): array {
    if (empty($data['client_id']) || empty($data['date']) || empty($data['items'])) {
        return ['success' => false, 'message' => 'Client, Date, and Items are required for an invoice.'];
    }
    $clientConfig = require(CONFIG_PATH . 'client/config.php');
    $defaultSalesAccount = $clientConfig['default_sales_account_code'];
    try {
        $pdo->beginTransaction();
        $invoiceNumber = getNextDocumentNumber($pdo, 'invoice');
        $subTotal = 0;
        $vatTotal = 0;
        foreach($data['items'] as $item) {
            $qty = floatval($item['quantity'] ?? 0);
            $price = floatval($item['unit_price'] ?? 0);
            $lineSub = $qty * $price;
            $subTotal += $lineSub;
            $vatRateId = intval($item['vat_rate_id'] ?? 0);
            if ($vatRateId > 0) {
                $vatRateInfo = getVATRate($pdo, $vatRateId);
                if ($vatRateInfo) {
                    $vatTotal += $lineSub * (floatval($vatRateInfo['rate_value']) / 100);
                }
            }
        }
        $grandTotal = $subTotal + $vatTotal;
        $client = getClient($pdo, $data['client_id']);
        if (!$client) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Client not found.'];
        }
        if (!empty($data['client_request_id'])) {
            $stmtReq = $pdo->prepare("SELECT id FROM client_requests WHERE id = ?");
            $stmtReq->execute([(int)$data['client_request_id']]);
            if (!$stmtReq->fetch()) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'The selected client request no longer exists.'];
            }
        }
        if (!empty($data['client_process_id'])) {
            $stmtProc = $pdo->prepare("SELECT id FROM client_processes WHERE id = ?");
            $stmtProc->execute([(int)$data['client_process_id']]);
            if (!$stmtProc->fetch()) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'The selected client process no longer exists.'];
            }
        }
        $clientArAccount = $client['client_account_code'];
        $jeDescription = "Invoice #{$invoiceNumber} for " . $client['client_name'];
        $financialPeriodId = getFinancialPeriodIdByDate($pdo, $data['date']);
        if (!$financialPeriodId) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'No financial period found for invoice date.'];
        }
        $journalEntryId = createJournalEntry($pdo, $jeDescription, $data['date'], $financialPeriodId, $userId);
        if (!$journalEntryId) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Failed to create journal entry for invoice.'];
        }

        $stmtMod = $pdo->prepare("SELECT id FROM modules WHERE path = 'Client'");
        $stmtMod->execute();
        $clientModuleId = $stmtMod->fetchColumn();
        if (!$clientModuleId) {
            $clientModuleId = 0;
        }

        $stmtUpdateJE = $pdo->prepare("UPDATE journal_entries SET module_id = ? WHERE id = ?");
        $stmtUpdateJE->execute([$clientModuleId, $journalEntryId]);

        createTransaction(
            $pdo, $journalEntryId, $clientArAccount, $defaultSalesAccount,
            $subTotal, "Invoice #{$invoiceNumber} - Sales Net", $data['date'], $financialPeriodId, $userId,
            $clientModuleId
        );
        if ($vatTotal > 0.009) {
            createTransaction(
                $pdo, $journalEntryId, $clientArAccount, VAT_PAYABLE_ACC_CODE,
                $vatTotal, "Invoice #{$invoiceNumber} - VAT Payable", $data['date'], $financialPeriodId, $userId,
                $clientModuleId
            );
        }

        $sqlInv = "INSERT INTO client_invoices (invoice_number, client_id, client_request_id, client_process_id, date, due_date, order_number, supplier_number, notes, sub_total, vat_total, grand_total, journal_entry_id, status, created_by, created_at, updated_at)
        VALUES (:inv_num, :client_id, :req_id, :proc_id, :date, :due_date, :order_num, :supp_num, :notes, :sub_total, :vat_total, :grand_total, :je_id, 'invoiced', :user_id, datetime('now'), datetime('now'))";
        $stmtInv = $pdo->prepare($sqlInv);
        $stmtInv->execute([
            ':inv_num' => $invoiceNumber,
            ':client_id' => $data['client_id'],
            ':req_id' => (!empty($data['client_request_id']) ? (int)$data['client_request_id'] : null),
            ':proc_id' => (!empty($data['client_process_id']) ? (int)$data['client_process_id'] : null),
            ':date' => $data['date'],
            ':due_date' => !empty($data['due_date']) ? trim($data['due_date']) : null,
            ':order_num' => trim($data['order_number'] ?? ''),
            ':supp_num' => trim($data['supplier_number'] ?? ''),
            ':notes' => trim($data['notes'] ?? ''),
            ':sub_total' => $subTotal,
            ':vat_total' => $vatTotal,
            ':grand_total' => $grandTotal,
            ':je_id' => $journalEntryId,
            ':user_id' => $userId,
        ]);
        $invoiceId = $pdo->lastInsertId();

        $itemSql = "INSERT INTO client_invoice_items (invoice_id, description, quantity, unit_price, vat_rate_id, vat_amount, line_total, order_num)
        VALUES (:inv_id, :desc, :qty, :price, :vat_id, :vat_amt, :line_total, :order_num)";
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
                if ($vatRateInfo) {
                    $lineVatAmount = $lineSubTotal * (floatval($vatRateInfo['rate_value']) / 100);
                }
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
                ':order_num' => $orderNum
            ]);
        }
        if (!empty($data['client_process_id'])) {
            updateClientProcessStatus($pdo, (int)$data['client_process_id'], 'converted_to_invoice', $userId, $invoiceId);
        }
        if (!empty($data['client_request_id'])) {
            updateClientRequestStatus($pdo, $data['client_request_id'], 'converted_to_invoice', $userId, $invoiceId, 'invoice');
        }
        createAuditLog($pdo, $userId, 'create', 'client_invoices', $invoiceId, "Created Invoice: $invoiceNumber");
        $pdo->commit();
        return ['success' => true, 'message' => "Invoice $invoiceNumber created.", 'id' => $invoiceId, 'number' => $invoiceNumber];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Client Invoice DB Error: " . $e->getMessage() . "\nTrace: " . $e->getTraceAsString());
        return ['success' => false, 'message' => 'Database error creating invoice. ' . $e->getMessage()];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Client Invoice General Error: " . $e->getMessage() . "\nTrace: " . $e->getTraceAsString());
        return ['success' => false, 'message' => 'Error during invoice creation: ' . $e->getMessage()];
    }
}

function getClientInvoice(PDO $pdo, int $invoiceId): ?array {
    try {
        $stmt = $pdo->prepare("SELECT ci.*, c.client_name, c.client_account_code
        FROM client_invoices ci
        JOIN clients c ON ci.client_id = c.id
        WHERE ci.id = ? AND ci.is_deleted = 0");
        $stmt->execute([$invoiceId]);
        $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($invoice) {
            $itemStmt = $pdo->prepare("SELECT cii.*, vr.rate_name as vat_rate_name, vr.rate_value as vat_rate_value
            FROM client_invoice_items cii
            LEFT JOIN vat_rates vr ON cii.vat_rate_id = vr.id
            WHERE cii.invoice_id = ? ORDER BY cii.order_num ASC");
            $itemStmt->execute([$invoiceId]);
            $invoice['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return $invoice ?: null;
    } catch (PDOException $e) {
        logError($pdo, "Get Client Invoice Error: " . $e->getMessage());
        return null;
    }
}

function listClientInvoices(PDO $pdo, array $filters = [], int $page = 1, int $pageSize = 20): array {
    $offset = ($page - 1) * $pageSize;
    $sqlParams = [];
    $whereClauses = ["ci.is_deleted = 0"];
    if (!empty($filters['invoice_number'])) {
        $whereClauses[] = "ci.invoice_number LIKE :invoice_number";
        $sqlParams[':invoice_number'] = '%' . $filters['invoice_number'] . '%';
    }
    if (!empty($filters['client_account_code'])) {
        $whereClauses[] = "c.client_account_code LIKE :client_account_code";
        $sqlParams[':client_account_code'] = '%' . $filters['client_account_code'] . '%';
    }
    if (!empty($filters['date_from'])) {
        $whereClauses[] = "ci.date >= :date_from";
        $sqlParams[':date_from'] = $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $whereClauses[] = "ci.date <= :date_to";
        $sqlParams[':date_to'] = $filters['date_to'];
    }
    if (!empty($filters['status'])) {
        $whereClauses[] = "ci.status = :status";
        $sqlParams[':status'] = $filters['status'];
    }
    $whereSql = count($whereClauses) > 0 ? "WHERE " . implode(" AND ", $whereClauses) : "";
    $countSql = "SELECT COUNT(ci.id) FROM client_invoices ci JOIN clients c ON ci.client_id = c.id $whereSql";
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($sqlParams);
    $totalRecords = (int)$stmtCount->fetchColumn();
    $orderBy = "ci.date";
    $orderDir = "DESC";
    if (!empty($filters['sort_by'])) {
        $allowedSorts = ['invoice_number', 'client_name', 'date', 'grand_total', 'status'];
        if (in_array($filters['sort_by'], $allowedSorts)) {
            $orderBy = ($filters['sort_by'] === 'client_name' ? 'c.client_name' : 'ci.' . $filters['sort_by']);
        }
    }
    if (!empty($filters['sort_order']) && in_array(strtoupper($filters['sort_order']), ['ASC', 'DESC'])) {
        $orderDir = strtoupper($filters['sort_order']);
    }
    $dataSql = "SELECT ci.*, c.client_name, c.client_account_code
    FROM client_invoices ci
    JOIN clients c ON ci.client_id = c.id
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
        'total_pages' => ceil($totalRecords / $pageSize)
    ];
}

function updateClientInvoiceStatus(PDO $pdo, int $invoiceId, string $newStatus, int $userId): bool {
    try {
        $allowedStatuses = ['draft', 'invoiced', 'paid', 'partially_paid', 'overdue', 'credited', 'cancelled'];
        if (!in_array($newStatus, $allowedStatuses)) {
            throw new InvalidArgumentException("Invalid status: $newStatus");
        }
        $sql = "UPDATE client_invoices SET status = :status, updated_at = datetime('now') WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':status' => $newStatus, ':id' => $invoiceId]);
        createAuditLog($pdo, $userId, 'status_change', 'client_invoices', $invoiceId, "Status changed to $newStatus");
        return true;
    } catch (Exception $e) {
        logError($pdo, "Update Client Invoice Status Error: " . $e->getMessage());
        return false;
    }
}

function createCreditNoteFromInvoice(PDO $pdo, int $invoiceId, string $reason, int $userId): array {
    try {
        $pdo->beginTransaction();
        $invoice = getClientInvoice($pdo, $invoiceId);
        if (!$invoice) {
            throw new Exception('Original invoice not found.');
        }
        if (in_array($invoice['status'], ['draft', 'cancelled', 'credited'])) {
            throw new Exception('Cannot create a credit note for this invoice status.');
        }
        $creditNoteNumber = getNextDocumentNumber($pdo, 'credit_note');
        $jeDescription = "Credit Note #{$creditNoteNumber} for Invoice #" . $invoice['invoice_number'];
        $financialPeriodId = getFinancialPeriodIdByDate($pdo, date('Y-m-d'));
        if (!$financialPeriodId) {
            throw new Exception('No open financial period for today\'s date.');
        }
        $journalEntryId = createJournalEntry($pdo, $jeDescription, date('Y-m-d'), $financialPeriodId, $userId);
        if (!$journalEntryId) {
            throw new Exception('Failed to create journal entry for credit note.');
        }

        $stmtMod = $pdo->prepare("SELECT id FROM modules WHERE path = 'Client'");
        $stmtMod->execute();
        $clientModuleId = $stmtMod->fetchColumn();
        if ($clientModuleId) {
            $stmtUpdateJE = $pdo->prepare("UPDATE journal_entries SET module_id = ? WHERE id = ?");
            $stmtUpdateJE->execute([$clientModuleId, $journalEntryId]);
        }
        $clientConfig = require(MODULES_PATH . 'Client/config.php');
        $defaultSalesAccount = $clientConfig['default_sales_account_code'];
        createTransaction($pdo, $journalEntryId, $defaultSalesAccount, $invoice['client_account_code'], $invoice['sub_total'], "Credit Note #{$creditNoteNumber} - Sales Reversal", date('Y-m-d'), $financialPeriodId, $userId);
        if ($invoice['vat_total'] > 0) {
            createTransaction($pdo, $journalEntryId, VAT_PAYABLE_ACC_CODE, $invoice['client_account_code'], $invoice['vat_total'], "Credit Note #{$creditNoteNumber} - VAT Reversal", date('Y-m-d'), $financialPeriodId, $userId);
        }
        $sql = "INSERT INTO client_credit_notes (credit_note_number, invoice_id, client_id, date, reason, sub_total, vat_total, grand_total, journal_entry_id, created_by)
VALUES (:cn_num, :inv_id, :client_id, :date, :reason, :sub_total, :vat_total, :grand_total, :je_id, :user_id)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':cn_num' => $creditNoteNumber,
            ':inv_id' => $invoiceId,
            ':client_id' => $invoice['client_id'],
            ':date' => date('Y-m-d'),
            ':reason' => $reason,
            ':sub_total' => $invoice['sub_total'],
            ':vat_total' => $invoice['vat_total'],
            ':grand_total' => $invoice['grand_total'],
            ':je_id' => $journalEntryId,
            ':user_id' => $userId
        ]);
        $creditNoteId = $pdo->lastInsertId();
        updateClientInvoiceStatus($pdo, $invoiceId, 'credited', $userId);
        createAuditLog($pdo, $userId, 'create', 'client_credit_notes', $creditNoteId, "Created Credit Note: $creditNoteNumber for Invoice ID $invoiceId");
        $pdo->commit();
        return ['success' => true, 'message' => "Credit Note $creditNoteNumber created successfully.", 'id' => $creditNoteId];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        logError($pdo, "Create Credit Note Error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Error creating credit note: ' . $e->getMessage()];
    }
}

function getClientDocumentByNumber(PDO $pdo, string $documentNumber): ?array {
    $stmt = $pdo->prepare("SELECT *, 'request' as doc_table FROM client_requests WHERE request_number = :doc_num AND is_deleted = 0
    UNION ALL
    SELECT *, 'process' as doc_table FROM client_processes WHERE process_number = :doc_num AND is_deleted = 0
    UNION ALL
    SELECT *, 'invoice' as doc_table FROM client_invoices WHERE invoice_number = :doc_num AND is_deleted = 0
    UNION ALL
    SELECT *, 'credit_note' as doc_table FROM client_credit_notes WHERE credit_note_number = :doc_num AND is_deleted = 0
    LIMIT 1");
    $stmt->execute([':doc_num' => $documentNumber]);
    $doc = $stmt->fetch(PDO::FETCH_ASSOC);
    return $doc ?: null;
}

function getCreditNoteByInvoiceId(PDO $pdo, int $invoiceId): ?array {
    try {
        $stmt = $pdo->prepare("SELECT * FROM client_credit_notes WHERE invoice_id = ? AND is_deleted = 0 LIMIT 1");
        $stmt->execute([$invoiceId]);
        $creditNote = $stmt->fetch(PDO::FETCH_ASSOC);
        return $creditNote ?: null;
    } catch (PDOException $e) {
        logError($pdo, "Get Credit Note by Invoice ID Error: " . $e->getMessage());
        return null;
    }
}

function getClientHistory(PDO $pdo, int $clientId): array {
    try {
        $sql = "
            SELECT al.created_at, u.username, al.action, al.entity, al.entity_id, al.additional_info
            FROM audit_logs al
            LEFT JOIN users u ON al.user_id = u.id
            WHERE
                (al.entity = 'clients' AND al.entity_id = :clientId1) OR
                (al.entity = 'client_requests' AND al.entity_id IN (SELECT id FROM client_requests WHERE client_id = :clientId2)) OR
                (al.entity = 'client_processes' AND al.entity_id IN (SELECT id FROM client_processes WHERE client_id = :clientId3)) OR
                (al.entity = 'client_invoices' AND al.entity_id IN (SELECT id FROM client_invoices WHERE client_id = :clientId4)) OR
                (al.entity = 'client_credit_notes' AND al.entity_id IN (SELECT id FROM client_credit_notes WHERE client_id = :clientId5))
            ORDER BY al.created_at DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':clientId1' => $clientId,
            ':clientId2' => $clientId,
            ':clientId3' => $clientId,
            ':clientId4' => $clientId,
            ':clientId5' => $clientId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        logError($pdo, "Get Client History Error for Client ID $clientId: " . $e->getMessage());
        return [];
    }
}
function getClientStatementData(PDO $pdo, int $clientId, string $asOfDate): array {
    $client = getClient($pdo, $clientId);
    if (!$client) {
        return ['transactions' => [], 'aging' => []];
    }
    $arAccountCode = $client['client_account_code'];

    $stmt = $pdo->prepare("
        SELECT transaction_date, description,
               (CASE WHEN debit_account = :ar_code THEN amount ELSE 0 END) as debit,
               (CASE WHEN credit_account = :ar_code THEN amount ELSE 0 END) as credit
        FROM transactions
        WHERE (debit_account = :ar_code OR credit_account = :ar_code)
          AND transaction_date <= :as_of_date
          AND is_deleted = 0
        ORDER BY transaction_date, id
    ");
    $stmt->execute([':ar_code' => $arAccountCode, ':as_of_date' => $asOfDate]);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $balance = 0.0;
    $statementTransactions = [];
    foreach ($transactions as $tx) {
        $balance += (float)$tx['debit'] - (float)$tx['credit'];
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
        SELECT date, grand_total
        FROM client_invoices
        WHERE client_id = :client_id AND status NOT IN ('paid', 'credited', 'cancelled') AND date <= :as_of_date
    ");
    $agingStmt->execute([':client_id' => $clientId, ':as_of_date' => $asOfDate]);
    $unpaidInvoices = $agingStmt->fetchAll(PDO::FETCH_ASSOC);

    $aging = [
        'current' => 0.0, '30_days' => 0.0, '60_days' => 0.0,
        '90_days' => 0.0, '120_plus_days' => 0.0, 'total_due' => 0.0
    ];
    $asOfDateTime = new DateTime($asOfDate);

    foreach ($unpaidInvoices as $invoice) {
        $invoiceDate = new DateTime($invoice['date']);
        $daysOverdue = $asOfDateTime->diff($invoiceDate)->days;
        $amount = (float)$invoice['grand_total'];

        if ($daysOverdue <= 30) $aging['current'] += $amount;
        elseif ($daysOverdue <= 60) $aging['30_days'] += $amount;
        elseif ($daysOverdue <= 90) $aging['60_days'] += $amount;
        elseif ($daysOverdue <= 120) $aging['90_days'] += $amount;
        else $aging['120_plus_days'] += $amount;

        $aging['total_due'] += $amount;
    }

    return [
        'transactions' => $statementTransactions,
        'aging' => $aging
    ];
}
function getAllClientBalances(PDO $pdo, string $asOfDate): array {
    try {
        $stmt = $pdo->prepare("
            SELECT
                c.id as client_id,
                c.client_name,
                c.client_account_code,
                (
                    SELECT COALESCE(SUM(t.amount), 0)
                    FROM transactions t
                    WHERE t.debit_account = c.client_account_code
                      AND t.transaction_date <= :as_of_date1
                      AND t.is_deleted = 0
                ) - (
                    SELECT COALESCE(SUM(t.amount), 0)
                    FROM transactions t
                    WHERE t.credit_account = c.client_account_code
                      AND t.transaction_date <= :as_of_date2
                      AND t.is_deleted = 0
                ) as balance
            FROM clients c
            WHERE c.is_deleted = 0
            ORDER BY c.client_name ASC
        ");
        $stmt->execute([
            ':as_of_date1' => $asOfDate,
            ':as_of_date2' => $asOfDate
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        logError($pdo, "Get All Client Balances Error: " . $e->getMessage());
        return [];
    }
}


function client_ledger_ensure_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS client_ledger (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        client_id INTEGER NOT NULL,
        transaction_id INTEGER NOT NULL,
        journal_entry_id INTEGER NOT NULL,
        date DATE NOT NULL,
        description TEXT,
        debit REAL NOT NULL DEFAULT 0,
        credit REAL NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        is_deleted INTEGER NOT NULL DEFAULT 0,
        UNIQUE (client_id, transaction_id),
        FOREIGN KEY (client_id) REFERENCES clients(id)
    );");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_client_ledger_client ON client_ledger(client_id, is_deleted, date);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_client_ledger_je ON client_ledger(journal_entry_id);");
}

function client_ledger_resolve_description(PDO $pdo, int $jeId, string $txDesc, ?string $jeDescPre = null): string {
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

function getClientLedger(PDO $pdo, int $clientId): array {
    try {
        client_ledger_ensure_schema($pdo);
        $stmt = $pdo->prepare("
            SELECT date, description, debit, credit
            FROM client_ledger
            WHERE client_id = ? AND is_deleted = 0
            ORDER BY date, id
        ");
        $stmt->execute([$clientId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $balance = 0.0;
        $ledger = [];
        foreach ($rows as $row) {
            $balance += (float)$row['debit'] - (float)$row['credit'];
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
        logError($pdo, "Get Client Ledger Error: " . $e->getMessage());
        return [];
    }
}

function backfillClientLedger(PDO $pdo): int {
    try {
        client_ledger_ensure_schema($pdo);
        $clients = $pdo->query("SELECT id, client_account_code FROM clients WHERE is_deleted = 0")->fetchAll(PDO::FETCH_ASSOC);
        $stmtUp = $pdo->prepare("
            INSERT INTO client_ledger (client_id, transaction_id, journal_entry_id, date, description, debit, credit)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT (client_id, transaction_id) DO NOTHING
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
        foreach ($clients as $client) {
            $arCode = $client['client_account_code'];
            $stmtTx->execute([$arCode, $arCode, $arCode, $arCode]);
            $txs = $stmtTx->fetchAll(PDO::FETCH_ASSOC);
            foreach ($txs as $tx) {
                $desc = client_ledger_resolve_description($pdo, (int)$tx['journal_entry_id'], (string)$tx['description'], $tx['je_description']);
                $stmtUp->execute([
                    $client['id'],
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
        logError($pdo, "Backfill Client Ledger Error: " . $e->getMessage());
        return 0;
    }
}

function client_ledger_handle_event(?PDO $pdo, array $context): void {
    if (!$pdo) return;
    try {
        client_ledger_ensure_schema($pdo);
        if (isset($context['debit'], $context['credit'])) {
            client_ledger_on_transaction_created($pdo, $context);
        } elseif (isset($context['data'], $context['transaction'])) {
            client_ledger_on_transaction_updated($pdo, $context);
        } elseif (isset($context['transaction'])) {
            client_ledger_on_transaction_deleted($pdo, $context);
        } elseif (isset($context['financial_period_id'])) {
        } elseif (isset($context['old'])) {
            client_ledger_on_journal_entry_updated($pdo, $context);
        } elseif (isset($context['entry'])) {
            client_ledger_on_journal_entry_deleted($pdo, $context);
        }
    } catch (Throwable $e) {
        error_log('client_ledger_handle_event: ' . $e->getMessage());
    }
}

function client_ledger_on_transaction_created(PDO $pdo, array $context): void {
    $txId = (int)$context['id'];
    $jeId = (int)$context['journal_entry_id'];
    $amount = (float)$context['amount'];
    $date = (string)$context['transaction_date'];
    $txDesc = (string)$context['description'];
    client_ledger_sync_line($pdo, (string)$context['debit'], $txId, $jeId, $date, $txDesc, $amount, 0.0);
    client_ledger_sync_line($pdo, (string)$context['credit'], $txId, $jeId, $date, $txDesc, 0.0, $amount);
}

function client_ledger_on_transaction_updated(PDO $pdo, array $context): void {
    $txId = (int)$context['id'];
    $data = $context['data'];
    $tx = $context['transaction'];
    $jeId = (int)($tx['journal_entry_id'] ?? 0);
    $amount = isset($data['amount']) ? (float)$data['amount'] : (float)($tx['amount'] ?? 0);
    $date = isset($data['transaction_date']) ? (string)$data['transaction_date'] : (string)($tx['transaction_date'] ?? '');
    $txDesc = isset($data['description']) ? (string)$data['description'] : (string)($tx['description'] ?? '');
    client_ledger_sync_line($pdo, (string)($tx['debit_account'] ?? ''), $txId, $jeId, $date, $txDesc, $amount, 0.0);
    client_ledger_sync_line($pdo, (string)($tx['credit_account'] ?? ''), $txId, $jeId, $date, $txDesc, 0.0, $amount);
}

function client_ledger_on_transaction_deleted(PDO $pdo, array $context): void {
    $txId = (int)$context['id'];
    $tx = $context['transaction'];
    client_ledger_delete_line($pdo, (string)($tx['debit_account'] ?? ''), $txId);
    client_ledger_delete_line($pdo, (string)($tx['credit_account'] ?? ''), $txId);
}

function client_ledger_on_journal_entry_updated(PDO $pdo, array $context): void {
    $jeId = (int)$context['id'];
    if ($jeId <= 0) return;
    $up = $pdo->prepare("UPDATE client_ledger SET description = ? WHERE journal_entry_id = ? AND is_deleted = 0");
    $up->execute([(string)$context['description'], $jeId]);
}

function client_ledger_on_journal_entry_deleted(PDO $pdo, array $context): void {
    $jeId = (int)$context['id'];
    $del = $pdo->prepare("UPDATE client_ledger SET is_deleted = 1 WHERE journal_entry_id = ? AND is_deleted = 0");
    $del->execute([$jeId]);
}

function client_ledger_sync_line(PDO $pdo, string $accountCode, int $txId, int $jeId, string $date, string $txDesc, float $debit, float $credit): void {
    if ($accountCode === '') return;
    $stmt = $pdo->prepare("SELECT id FROM clients WHERE client_account_code = ? AND is_deleted = 0");
    $stmt->execute([$accountCode]);
    $clientId = $stmt->fetchColumn();
    if ($clientId === false) return;
    $clientId = (int)$clientId;

    $desc = client_ledger_resolve_description($pdo, $jeId, $txDesc);
    $up = $pdo->prepare("
        INSERT INTO client_ledger (client_id, transaction_id, journal_entry_id, date, description, debit, credit)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT (client_id, transaction_id) DO UPDATE SET
            journal_entry_id = excluded.journal_entry_id,
            date = excluded.date,
            description = excluded.description,
            debit = excluded.debit,
            credit = excluded.credit,
            is_deleted = 0
    ");
    $up->execute([$clientId, $txId, $jeId, $date, $desc, $debit, $credit]);
}

function client_ledger_delete_line(PDO $pdo, string $accountCode, int $txId): void {
    if ($accountCode === '') return;
    $stmt = $pdo->prepare("SELECT id FROM clients WHERE client_account_code = ? AND is_deleted = 0");
    $stmt->execute([$accountCode]);
    $clientId = $stmt->fetchColumn();
    if ($clientId === false) return;
    $clientId = (int)$clientId;

    $del = $pdo->prepare("UPDATE client_ledger SET is_deleted = 1 WHERE client_id = ? AND transaction_id = ?");
    $del->execute([$clientId, $txId]);
}
?>
