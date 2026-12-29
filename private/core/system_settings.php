<?php

if (!function_exists('setting_get')) {
    function setting_get(PDO $pdo, string $key, string $default = ''): string {
        try {
            $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
            $stmt->execute([$key]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && array_key_exists('setting_value', $row) && $row['setting_value'] !== null) {
                return (string)$row['setting_value'];
            }
        } catch (Throwable $e) {
        }
        return $default;
    }
}

if (!function_exists('setting_set')) {
    function setting_set(PDO $pdo, string $key, string $value): bool {
        try {
            $stmt = $pdo->prepare("INSERT OR REPLACE INTO system_settings (setting_key, setting_value) VALUES (?, ?)");
            return $stmt->execute([$key, $value]);
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('core_settings_ensure_schema')) {
    function core_settings_ensure_schema(PDO $pdo): void {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        try {
            $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES ('api_enabled', '0');");
            $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES ('auto_update_check', '1');");
            $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES ('update_channel', 'stable');");
            $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES ('auto_apply_updates', '0');");
            $pdo->exec("INSERT INTO menu_items (name, url, parent_id, order_num, is_dropdown, is_visible, is_system, required_role)
                SELECT 'Settings', 'settings.php', 16, 10, 0, 1, 1, 'admin'
                WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE url = 'settings.php' AND parent_id = 16);");

            $pdo->exec("DELETE FROM menu_items WHERE url IN ('ai_settings.php', 'ocr_settings.php')");
            $pdo->exec("DELETE FROM menu_items
                WHERE name = 'AI Chat' AND parent_id IS NULL AND (url IS NULL OR url = '')
                  AND NOT EXISTS (SELECT 1 FROM menu_items c WHERE c.parent_id = menu_items.id)");
        } catch (Throwable $e) {
        }
    }
}