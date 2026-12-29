<?php
require_once(__DIR__ . '/components/auth.php');

header('Content-Type: application/json');

$entities = ['accounts', 'vat_rates', 'vat_periods', 'financial_periods', 'users', 'roles', 'journal_entries', 'transactions', 'themes'];
$ph = implode(',', array_fill(0, count($entities), '?'));

if (isset($_GET['baseline'])) {
    $stmt = $pdo->prepare("SELECT MAX(id) FROM audit_logs WHERE entity IN ($ph)");
    $stmt->execute($entities);
    $max = (int)($stmt->fetchColumn() ?: 0);
    echo json_encode(['events' => [], 'since' => $max]);
    exit;
}

$since = (int)($_GET['since'] ?? 0);

$stmt = $pdo->prepare("SELECT id, entity FROM audit_logs WHERE id > ? AND entity IN ($ph) ORDER BY id LIMIT 200");
$stmt->execute(array_merge([$since], $entities));
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$last = $since;
foreach ($rows as $r) {
    if ((int)$r['id'] > $last) $last = (int)$r['id'];
}

echo json_encode(['events' => $rows, 'since' => $last]);
exit;