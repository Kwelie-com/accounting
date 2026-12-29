<?php
/**
 * Widget Name: Recent Journal Entries
 * Description: Lists the 5 most recent journal entries with their totals.
 * Required Role: journal_entries
 */

if (!defined('CORE_PATH')) {
    require_once(__DIR__ . '/../components/auth.php');
}

$recentJournals = [];
try {
    $stmt = $pdo->prepare(
        "SELECT je.id, je.date, je.description, COALESCE(SUM(t.amount), 0) AS total
         FROM journal_entries je
         LEFT JOIN transactions t ON t.journal_entry_id = je.id AND t.is_deleted = 0
         WHERE je.is_deleted = 0
         GROUP BY je.id
         ORDER BY je.date DESC, je.id DESC
         LIMIT 5"
    );
    $stmt->execute();
    $recentJournals = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $recentJournals = [];
}
?>
<?php if (empty($recentJournals)): ?>
    <div class="w-empty">No journal entries yet.</div>
<?php else: ?>
    <table class="w-list">
        <thead>
            <tr><th>Date</th><th>Description</th><th class="num">Total</th></tr>
        </thead>
        <tbody>
            <?php foreach ($recentJournals as $entry): ?>
                <tr>
                    <td style="white-space:nowrap;"><?php echo htmlspecialchars($entry['date']); ?></td>
                    <td>
                        <a href="edit_journal_entry.php?id=<?php echo (int)$entry['id']; ?>" title="View Journal Entry">
                            <?php echo htmlspecialchars($entry['description']); ?>
                        </a>
                    </td>
                    <td class="num"><?php echo number_format((float)$entry['total'], 2); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="dash-widget-footer">
        <a href="journal_entries.php" class="button button-sm">All Journal Entries</a>
    </div>
<?php endif; ?>