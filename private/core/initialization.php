<?php

function initializeDatabase($adminUsername, $adminPassword, $adminEmail): bool
{
    try {
        $pdo = new PDO('sqlite:' . DB_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $pdo->exec("CREATE TABLE IF NOT EXISTS account_types (
            type TEXT PRIMARY KEY COLLATE NOCASE
        );");

        $pdo->exec("INSERT OR IGNORE INTO account_types (type) VALUES
            ('Asset'),
            ('Liability'),
            ('Equity'),
            ('Revenue'),
            ('Expense');");

        $pdo->exec("CREATE TABLE IF NOT EXISTS accounts (
            code TEXT PRIMARY KEY,
            name TEXT NOT NULL,
            description TEXT,
            account_type TEXT NOT NULL COLLATE NOCASE,
            parent TEXT,
            is_system INTEGER DEFAULT 0,
            module_id INTEGER NOT NULL DEFAULT 0,
            FOREIGN KEY (account_type) REFERENCES account_types(type),
            FOREIGN KEY (parent) REFERENCES accounts(code) ON DELETE SET NULL
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS journal_entries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            description TEXT NOT NULL,
            date DATE NOT NULL,
            financial_period_id INTEGER NOT NULL,
            created_by INTEGER NOT NULL,
            is_deleted TINYINT(1) NOT NULL DEFAULT 0,
            module_id INTEGER NOT NULL DEFAULT 0,
            is_closing TINYINT(1) NOT NULL DEFAULT 0,
            is_opening TINYINT(1) NOT NULL DEFAULT 0,
            FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id),
            FOREIGN KEY (created_by) REFERENCES users(id)
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS transactions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            journal_entry_id INTEGER NOT NULL,
            debit_account TEXT NOT NULL,
            credit_account TEXT NOT NULL,
            amount REAL NOT NULL,
            description TEXT,
            transaction_date DATE NOT NULL,
            period_id INTEGER NOT NULL,
            created_by INTEGER NOT NULL,
            is_deleted INTEGER NOT NULL DEFAULT 0,
            module_id INTEGER NOT NULL DEFAULT 0,
            vat_rates_id INTEGER DEFAULT 0,
            meta TEXT,
            FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id),
            FOREIGN KEY (debit_account) REFERENCES accounts(code),
            FOREIGN KEY (credit_account) REFERENCES accounts(code),
            FOREIGN KEY (period_id) REFERENCES financial_periods(id),
            FOREIGN KEY (created_by) REFERENCES users(id)
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS documents (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            file_name TEXT NOT NULL,
            original_name TEXT NOT NULL,
            mime_type TEXT NOT NULL,
            file_size INTEGER NOT NULL DEFAULT 0,
            entity_type TEXT,
            entity_id TEXT,
            notes TEXT,
            uploaded_by INTEGER,
            is_deleted INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (uploaded_by) REFERENCES users(id)
        );");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_documents_entity ON documents(entity_type, entity_id);");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_documents_unassigned ON documents(is_deleted, entity_type);");

        $pdo->exec("CREATE TABLE IF NOT EXISTS budgets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_code TEXT NOT NULL,
            period_id INTEGER NOT NULL,
            amount REAL NOT NULL DEFAULT 0,
            created_by INTEGER NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            is_deleted INTEGER NOT NULL DEFAULT 0,
            FOREIGN KEY (account_code) REFERENCES accounts(code),
            FOREIGN KEY (period_id) REFERENCES financial_periods(id),
            FOREIGN KEY (created_by) REFERENCES users(id)
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS financial_periods (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            is_closed BOOLEAN DEFAULT 0,
            is_deleted BOOLEAN DEFAULT 0,
            closed_at DATETIME,
            closed_by INTEGER,
            FOREIGN KEY (closed_by) REFERENCES users(id)
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS vat_periods (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            status TEXT NOT NULL DEFAULT 'open',
            is_deleted INTEGER NOT NULL DEFAULT 0
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS vat_rates (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            rate_name TEXT NOT NULL UNIQUE,
            rate_value REAL NOT NULL,
            is_default INTEGER NOT NULL DEFAULT 0,
            is_deleted INTEGER NOT NULL DEFAULT 0
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            is_auth INTEGER NOT NULL DEFAULT 0,
            is_deleted BOOLEAN DEFAULT 0,
            is_system INTEGER DEFAULT 0,
            is_reset INTEGER DEFAULT 0,
            has_seen_quickstart INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS roles (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            is_system INTEGER DEFAULT 0,
            module_id INTEGER NOT NULL DEFAULT 0
        );");

        $pdo->exec("INSERT OR IGNORE INTO roles (id, name, is_system) VALUES
            (1, 'admin', 1),
            (2, 'accounts', 1),
            (3, 'accounts_add', 1),
            (4, 'accounts_edit', 1),
            (5, 'accounts_delete', 1),
            (6, 'accounts_import', 1),
            (7, 'accounts_export', 1),
            (8, 'users', 1),
            (9, 'users_add', 1),
            (10, 'users_edit', 1),
            (11, 'users_delete', 1),
            (12, 'users_reset', 1),
            (13, 'roles', 1),
            (14, 'roles_add', 1),
            (15, 'roles_delete', 1),
            (16, 'financial_period', 1),
            (17, 'financial_period_add', 1),
            (18, 'financial_period_update', 1),
            (19, 'financial_period_delete', 1),
            (20, 'financial_period_close', 1),
            (21, 'financial_period_reopen', 1),
            (22, 'vat_period', 1),
            (23, 'vat_period_add', 1),
            (24, 'vat_period_update', 1),
            (25, 'vat_period_delete', 1),
            (26, 'vat_period_close', 1),
            (27, 'vat_period_reopen', 1),
            (28, 'vat_rates', 1),
            (29, 'vat_rates_add', 1),
            (30, 'vat_rates_update', 1),
            (31, 'vat_rates_delete', 1),
            (32, 'vat_rates_default', 1),
            (33, 'audit_logs', 1),
            (34, 'audit_logs_add', 1),
            (35, 'audit_logs_delete', 1),
            (36, 'error_handling', 1),
            (37, 'error_handling_log', 1),
            (38, 'error_handling_delete', 1),
            (39, 'error_handling_handle', 1),
            (40, 'journal_entries', 1),
            (41, 'journal_entries_add', 1),
            (42, 'journal_entries_update', 1),
            (43, 'journal_entries_delete', 1),
            (44, 'transactions', 1),
            (45, 'balance_sheet', 1),
            (46, 'trial_balance', 1),
            (47, 'cash_flow_statement', 1),
            (48, 'income_statement', 1),
            (49, 'vat_report', 1),
            (50, 'header_menu_edit', 1),
            (51, 'document_editor', 1),
            (52, 'module_manager', 1),
            (53, 'module_install', 1),
            (54, 'module_activate', 1),
            (55, 'module_deactivate', 1),
            (56, 'module_delete', 1),
            (57, 'backup_restore', 1),
            -- Phase 14 (#budgets): budgeting + the two forecast reports. is_system=1 (core-owned).
            -- Self-healed by NAME in budgets_ensure_schema() (INSERT OR IGNORE INTO roles ... WHERE
            -- the name doesn't already exist), so an existing install gets the roles even if its
            -- auto-increment ids differ from 58-63. KEEP in sync with budgets_ensure_schema.
(58, 'budgets', 1),
             (59, 'budgets_add', 1),
             (60, 'budgets_edit', 1),
             (61, 'budgets_delete', 1),
             (62, 'budget_vs_actual', 1),
             (63, 'cash_flow_forecast', 1),
-- Roles that gate the transactions.php page (and the journal-entry view link inside it).
              -- They were referenced by page gates but never seeded, so on pre-fix installs a
              -- non-admin granted the menu's 'transactions' role was denied at transactions.php.
              -- Self-healed by NAME in transactions_ensure_roles() (header.php) so an existing
              -- install gets the roles even if its auto-increment ids differ from 64-67.
              -- KEEP in sync with transactions_ensure_roles.
              (64, 'transactions_view', 1),
              (65, 'transactions_add', 1),
              (66, 'transactions_delete', 1),
              (67, 'journal_entry_view', 1),
              -- Core document-attachment feature: view the Documents page + download, upload/assign,
              -- delete. is_system=1 (core-owned). Self-healed by NAME in documents_ensure_schema()
              -- (header.php) so an existing install gets the roles even if its auto-increment ids
              -- differ from 68-70. KEEP in sync with documents_ensure_schema.
              (68, 'documents_view', 1),
              (69, 'documents_add', 1),
              (70, 'documents_delete', 1)
        ");

        $pdo->exec("CREATE TABLE IF NOT EXISTS user_roles (
            user_id INTEGER,
            role_id INTEGER,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
            PRIMARY KEY (user_id, role_id)
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            action TEXT NOT NULL,
            entity TEXT NOT NULL,
            entity_id INTEGER NOT NULL,
            additional_info TEXT,
            is_system INTEGER DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id)
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS errors (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            message TEXT NOT NULL,
            context TEXT,
            error_level TEXT NOT NULL DEFAULT 'error',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS menu_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            url TEXT,
            parent_id INTEGER,
            order_num INTEGER DEFAULT 0,
            is_dropdown INTEGER DEFAULT 0,
            is_visible INTEGER DEFAULT 1,
            is_system INTEGER DEFAULT 0,
            required_role TEXT,
            FOREIGN KEY (parent_id) REFERENCES menu_items(id)
        );");

        $pdo->exec("INSERT OR IGNORE INTO menu_items (id, name, url, parent_id, order_num, is_dropdown, is_visible, is_system, required_role) VALUES
            (1, 'Dashboard', 'index.php', NULL, 1, 0, 1,1, NULL),
            (2, 'Accounting', NULL, NULL, 2, 1, 1,0, NULL),
            (3, 'Accounts', 'accounts.php', 2, 1, 0, 1,1, 'accounts'),
            (4, 'Journal Entries', 'journal_entries.php', 2, 2, 0, 1,1, 'journal_entries'),
            (5, 'Transactions', 'transactions.php', 2, 3, 0, 1,1, 'transactions'),
            (6, 'Financial Periods', 'financial_periods.php', 2, 4, 0, 1,1, 'financial_period'),
            (7, 'VAT', NULL, NULL, 3, 1, 1,0, NULL),
            (8, 'VAT Rates', 'vat_rates.php', 7, 1, 0, 1,1, 'vat_rates'),
            (9, 'VAT Periods', 'vat_periods.php', 7, 2, 0, 1,1, 'vat_period'),
            (10, 'Reports', NULL, NULL, 4, 1, 1,0, NULL),
            (11, 'Balance Sheet', 'balancesheet.php', 10, 1, 0, 1,1, 'balance_sheet'),
            (12, 'Trial Balance', 'trialbalance.php', 10, 2, 0, 1,1, 'trial_balance'),
            (13, 'Income Statement', 'incomestatement.php', 10, 3, 0, 1,1, 'income_statement'),
            (14, 'Cash Flow Statement', 'cashflowstatement.php', 10, 4, 0, 1,1, 'cash_flow_statement'),
            (15, 'VAT Report', 'vatreport.php', 10, 5, 0, 1,1, 'vat_report'),
            (16, 'Administrator', NULL, NULL, 5, 1, 1,0, NULL),
            (17, 'Users', 'users.php', 16, 1, 0, 1,1, 'users'),
            (18, 'Menu Builder', 'menu_builder.php', 16, 2, 0, 1,1, 'users'),
            (19, 'Audit Logs', 'audit_logs.php', 16, 3, 0, 1,1, 'audit_logs'),
            (20, 'Errors', 'error_handling.php', 16, 4, 0, 1,1, 'error_handling'),
            (21, 'Document Editor', 'document_editor.php', 16, 5, 0, 1,1, 'document_editor'),
            (22, 'Profile', NULL, NULL, 999, 1, 1,0, NULL),
            (23, 'Logout', 'logout.php', 22, 3, 0, 1,1, NULL),
            (24, 'Module Manager', 'module_manager.php', 16, 6, 0, 1,1, 'module_install'),
            (25, 'Backup / Restore', 'backup.php', 16, 7, 0, 1,1, 'backup_restore'),
            -- Update Manager sits directly BELOW Settings (order 11) so the two system-level
            -- items group together at the bottom of the Administrator dropdown.
            (26, 'Update Manager', 'update_manager.php', 16, 11, 0, 1, 1, 'admin'),
            (27, 'Help', NULL, NULL, 998, 1, 1, 1, NULL),
            (28, 'Quick Guide', '#', 27, 1, 0, 1, 1, NULL),
            (29, 'User Manual', '#', 27, 2, 0, 1, 1, NULL),
            (30, 'Developer Manual', '#', 27, 3, 0, 1, 1, NULL),
            (31, 'Theme', 'theme.php', 16, 9, 0, 1, 1, 'admin'),
            -- #theming CRUD: the per-user Theme picker under Profile (above Logout, order 2 < 3).
            -- Render-gated on the users_can_change_theme setting in header.php (hidden when off),
            -- required_role NULL so any logged-in user may pick their own theme. id 32 is the
            -- next free core id (modules AUTOINCREMENT beyond this); INSERT OR IGNORE no-ops if a
            -- module already holds 32 (acceptable edge — the gate is matched by name + parent 22).
            (32, 'Theme', 'my_theme.php', 22, 2, 0, 1, 1, NULL),
            -- Phase 20 (#api): the 'Settings' admin hub at the BOTTOM of Administrator (parent 16,
            -- order 10 — after Theme id 31 at order 9). Hosts the REST API enable/disable + key/webhook
            -- management (api tab) and the update-strategy toggles (updates tab). required_role 'admin'.
            -- id 33 is the next free core id on a fresh install; existing installs self-heal this row by
            -- url+parent (NOT fixed id) in core_settings_ensure_schema(), so a module that already
            -- auto-incremented into 33 there doesn't block it. KEEP in sync with core_settings_ensure_schema.
            (33, 'Settings', 'settings.php', 16, 10, 0, 1, 1, 'admin'),
            -- Phase 14 (#budgets): Budgeting + the two forecast reports. Budgets under Accounting
            -- parent 2 (order 5 — after Financial Periods id 6 order 4); the two reports under Reports
            -- parent 10 (Budget vs Actual order 6, Cash Flow Forecast order 7 — after VAT Report id 15
            -- order 5). required_role = the matching Phase-14 role. ids 34/35/36 are the next free
            -- core ids on a fresh install; existing installs self-heal by url+parent (NOT fixed id)
            -- in budgets_ensure_schema(), so a module auto-incremented into 34-36 there doesn't block
            -- them. KEEP in sync with budgets_ensure_schema.
            (34, 'Budgets', 'manage_budgets.php', 2, 5, 0, 1, 1, 'budgets'),
            (35, 'Budget vs Actual', 'budgetvsactual.php', 10, 6, 0, 1, 1, 'budget_vs_actual'),
            (36, 'Cash Flow Forecast', 'cashflowforecast.php', 10, 7, 0, 1, 1, 'cash_flow_forecast'),
            -- Core document-attachment feature: the Document Inbox (unassigned docs + assign) and,
            -- via ?entity_type=…&entity_id=…, the per-entity document lists. Under Accounting
            -- (parent 2, order 6 — after Budgets). required_role 'documents_view'. id 37 is the next
            -- free core id on a fresh install; existing installs self-heal by url+parent (NOT fixed
            -- id) in documents_ensure_schema(). KEEP in sync with documents_ensure_schema.
            (37, 'Documents', 'documents.php', 2, 6, 0, 1, 1, 'documents_view'),
            -- v1.0.4: per-user Account Categories picker under Profile (parent 22), order 2 (tied
            -- with Theme id 32; the id tie-break renders Theme first, then this, then Logout order 3).
            -- required_role NULL so any logged-in user may open it. Render-gated on the
            -- users_can_customize_categories setting in nav_render.php (hidden when off). id 38 is
            -- the next free core id on a fresh install; existing installs self-heal this row by
            -- url+parent (NOT fixed id) in account_categories_ensure_schema(). KEEP in sync.
            (38, 'Account Categories', 'my_categories.php', 22, 2, 0, 1, 1, NULL);
        ");

$pdo->exec("CREATE TABLE IF NOT EXISTS user_widget_layouts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    widget_file TEXT NOT NULL,
    widget_size TEXT NOT NULL DEFAULT 'medium', -- 'small', 'medium', 'large'
    display_order INTEGER NOT NULL DEFAULT 0,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE(user_id, widget_file)
);");

        $pdo->exec("CREATE TABLE IF NOT EXISTS modules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            path TEXT NOT NULL UNIQUE,
            is_active INTEGER NOT NULL DEFAULT 0
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS system_settings (
            setting_key TEXT PRIMARY KEY,
            setting_value TEXT
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS themes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            theme_key TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            token_set TEXT NOT NULL DEFAULT '{}',
            is_protected INTEGER NOT NULL DEFAULT 0,
            created_by INTEGER DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS user_settings (
            user_id INTEGER NOT NULL,
            setting_key TEXT NOT NULL,
            setting_value TEXT,
            PRIMARY KEY (user_id, setting_key),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );");

        $pdo->exec("CREATE TABLE IF NOT EXISTS account_categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT NOT NULL,
            label TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            rules_json TEXT NOT NULL DEFAULT '[]',
            user_id INTEGER,
            is_system INTEGER NOT NULL DEFAULT 0
        );");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_account_categories_scope
            ON account_categories (user_id, slug)");

        $pdo->exec("CREATE TABLE IF NOT EXISTS api_keys (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            key_prefix TEXT NOT NULL,
            key_hash TEXT NOT NULL UNIQUE,
            user_id INTEGER NOT NULL,
            scopes TEXT,
            is_active INTEGER DEFAULT 1,
            is_deleted INTEGER DEFAULT 0,
            rate_limit_per_min INTEGER DEFAULT 60,
            last_used_at DATETIME,
            expires_at DATETIME,
            revoked_at DATETIME,
            created_by INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id)
        );");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_api_keys_prefix ON api_keys(key_prefix);");
        $pdo->exec("CREATE TABLE IF NOT EXISTS webhooks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            url TEXT NOT NULL,
            event_types TEXT,
            secret TEXT,
            is_active INTEGER DEFAULT 1,
            is_deleted INTEGER DEFAULT 0,
            created_by INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (created_by) REFERENCES users(id)
        );");
        $pdo->exec("CREATE TABLE IF NOT EXISTS webhook_deliveries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            webhook_id INTEGER NOT NULL,
            event_type TEXT,
            payload TEXT,
            response_code INTEGER,
            response_body TEXT,
            attempt INTEGER DEFAULT 0,
            status TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (webhook_id) REFERENCES webhooks(id) ON DELETE CASCADE
        );");
        $pdo->exec("CREATE TABLE IF NOT EXISTS api_key_usage (
            api_key_id INTEGER NOT NULL,
            bucket_minute TEXT NOT NULL,
            count INTEGER DEFAULT 0,
            PRIMARY KEY (api_key_id, bucket_minute),
            FOREIGN KEY (api_key_id) REFERENCES api_keys(id) ON DELETE CASCADE
        );");

        migrateSchemaIfNeeded($pdo);

        $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES
            ('retained_earnings_account_code', '3200')
        ;");

        $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES
            ('active_theme', 'default')
        ;");

        $seedThemes = [
            ['key' => 'default',  'name' => 'Default',       'protected' => 1, 'tokens' => []],
            ['key' => 'dark',     'name' => 'Dark',          'protected' => 0, 'tokens' => [
                '--color-bg' => '#1e242c', '--color-text' => '#e6e6e6', '--color-surface' => '#2a313a',
                '--color-border' => '#3a4150', '--color-table-border' => '#3a4150', '--color-muted' => '#b0b8c1',
                '--color-primary' => '#4dabf7', '--color-primary-hover' => '#3a9be8',
                '--color-primary-dark' => '#34495e', '--color-primary-darker' => '#4d6275',
                '--color-footer-bg' => '#232a31', '--color-footer-text' => '#ecf0f1',
                '--color-success' => '#51cf66', '--color-success-hover' => '#37b24d',
                '--color-success-bg' => '#1b3a24', '--color-success-text' => '#51cf66',
                '--color-danger' => '#ff6b6b', '--color-danger-hover' => '#e03131',
                '--color-alert-bg' => '#3a2222', '--color-alert-text' => '#ff9c9c',
                '--color-warning' => '#ffd43b',
                '--color-accent' => '#ffa94d', '--color-error' => '#ff6b6b',
                '--color-status-closed' => '#ff6b6b', '--color-status-open' => '#51cf66',
                '--color-info' => '#4dabf7', '--color-grey' => '#b0b8c1',
                '--color-row-hover' => '#2f3742', '--color-th-tint' => '#232a31',
                '--color-form-tint' => '#232a31', '--color-filter-chip' => '#3a4150',
                '--color-account-asset' => '#4dabf7', '--color-account-liability' => '#ff7a59',
                '--color-account-equity' => '#69db7c', '--color-account-revenue' => '#ffd43b',
                '--color-account-expense' => '#ff8787',
            ]],
            ['key' => 'contrast', 'name' => 'High contrast', 'protected' => 0, 'tokens' => [
                '--color-text' => '#000000', '--color-border' => '#000000', '--color-table-border' => '#000000',
                '--color-muted' => '#222222',
                '--color-primary' => '#003a70', '--color-primary-hover' => '#001f3f',
                '--color-primary-dark' => '#333333', '--color-primary-darker' => '#555555',
                '--color-footer-bg' => '#000000', '--color-footer-text' => '#ffffff',
                '--color-accent' => '#cc8400', '--color-error' => '#cc0000',
                '--color-status-closed' => '#aa0000', '--color-status-open' => '#006600',
                '--color-info' => '#0000aa', '--color-grey' => '#222222',
                '--color-account-asset' => '#0000aa', '--color-account-liability' => '#aa0000',
                '--color-account-equity' => '#006600', '--color-account-revenue' => '#996600',
                '--color-account-expense' => '#aa4400',
            ]],
            ['key' => 'sepia',    'name' => 'Sepia',         'protected' => 0, 'tokens' => [
                '--color-bg' => '#f4ecd8', '--color-text' => '#5b4636', '--color-surface' => '#faf3e0',
                '--color-border' => '#d9c9a8', '--color-table-border' => '#d9c9a8', '--color-muted' => '#8a7350',
                '--color-primary' => '#a0522d', '--color-primary-hover' => '#8b4513',
                '--color-primary-dark' => '#6b4423', '--color-primary-darker' => '#8a6a45',
                '--color-footer-bg' => '#5b4636', '--color-footer-text' => '#f4ecd8',
                '--color-accent' => '#b87333', '--color-error' => '#b22222',
                '--color-status-closed' => '#a0392b', '--color-status-open' => '#4a7c2f',
                '--color-info' => '#1e5f8b', '--color-grey' => '#8a7350',
                '--color-row-hover' => '#ede2c8', '--color-th-tint' => '#f0e8d2',
                '--color-form-tint' => '#f7f0dc', '--color-filter-chip' => '#e8dcbe',
                '--color-account-asset' => '#1e5f8b', '--color-account-liability' => '#b34700',
                '--color-account-equity' => '#4a7c2f', '--color-account-revenue' => '#b8860b',
                '--color-account-expense' => '#a0392b',
            ]],
            ['key' => 'ocean',    'name' => 'Ocean',         'protected' => 0, 'tokens' => [
                '--color-bg' => '#0f1e2e', '--color-text' => '#d6e8f0', '--color-surface' => '#16293d',
                '--color-border' => '#2a4a66', '--color-table-border' => '#2a4a66', '--color-muted' => '#8aa6bd',
                '--color-primary' => '#2db4c4', '--color-primary-hover' => '#1f9caf',
                '--color-primary-dark' => '#1a3a4a', '--color-primary-darker' => '#2a5570',
                '--color-footer-bg' => '#0a1726', '--color-footer-text' => '#d6e8f0',
                '--color-success' => '#4dd07a', '--color-success-hover' => '#38b866',
                '--color-success-bg' => '#143a24', '--color-success-text' => '#4dd07a',
                '--color-danger' => '#ff6b6b', '--color-danger-hover' => '#e04a4a',
                '--color-alert-bg' => '#3a2230', '--color-alert-text' => '#ff9c9c',
                '--color-warning' => '#ffd54f',
                '--color-accent' => '#ff9f1c', '--color-error' => '#ff6b6b',
                '--color-status-closed' => '#ff6b6b', '--color-status-open' => '#4dd07a',
                '--color-info' => '#4dd0e1', '--color-grey' => '#8aa6bd',
                '--color-row-hover' => '#1d3247', '--color-th-tint' => '#14283c',
                '--color-form-tint' => '#14283c', '--color-filter-chip' => '#2a4a66',
                '--color-account-asset' => '#4dd0e1', '--color-account-liability' => '#ff8a65',
                '--color-account-equity' => '#66bb6a', '--color-account-revenue' => '#ffd54f',
                '--color-account-expense' => '#ef5a5a',
            ]],
        ];
        $seedThemeStmt = $pdo->prepare("INSERT OR IGNORE INTO themes (theme_key, name, token_set, is_protected, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
        foreach ($seedThemes as $st) {
            $json = empty($st['tokens']) ? '{}' : json_encode($st['tokens'], JSON_UNESCAPED_SLASHES);
            $seedThemeStmt->execute([$st['key'], $st['name'], $json, (int)$st['protected']]);
        }

        $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES
            ('users_can_change_theme', '0')
        ;");

        $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES
            ('api_enabled', '0'),
            ('auto_update_check', '1'),
            ('update_channel', 'stable'),
            ('auto_apply_updates', '0')
        ;");

        $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES
            ('max_document_upload_mb', '10')
        ;");

        $defaultAccounts = [
            ['code' => '1000', 'name' => 'Assets', 'description' => 'Assets Account', 'account_type' => 'Asset', 'parent' => null],
            ['code' => '1100', 'name' => 'Current Assets', 'description' => 'Current Assets Category', 'account_type' => 'Asset', 'parent' => '1000'],
            ['code' => '1110', 'name' => 'Inventory', 'description' => 'Goods and materials held for resale.', 'account_type' => 'Asset', 'parent' => '1100'],
            ['code' => '1120', 'name' => 'Accounts Receivable', 'description' => 'Money owed to the business by its clients.', 'account_type' => 'Asset', 'parent' => '1100'],
            ['code' => '1130', 'name' => 'Cash/Bank Account', 'description' => 'Records of all cash and bank accounts.', 'account_type' => 'Asset', 'parent' => '1100'],
            ['code' => '1200', 'name' => 'Non-current Assets', 'description' => 'Non-current Assets Category', 'account_type' => 'Asset', 'parent' => '1000'],
            ['code' => '1210', 'name' => 'Fixed Assets', 'description' => 'Fixed Assets', 'account_type' => 'Asset', 'parent' => '1200'],
            ['code' => '1220', 'name' => 'Investments', 'description' => 'Investments', 'account_type' => 'Asset', 'parent' => '1200'],
            ['code' => '1230', 'name' => 'Other Fixed Assets', 'description' => 'Other Fixed Assets', 'account_type' => 'Asset', 'parent' => '1200'],
            ['code' => '1300', 'name' => 'Unallocated Account/Temporary Account', 'description' => 'Unallocated or Temporary Account', 'account_type' => 'Asset', 'parent' => '1000'],

            ['code' => '2000', 'name' => 'Liabilities', 'description' => 'Liabilities Account', 'account_type' => 'Liability', 'parent' => null],
            ['code' => '2100', 'name' => 'Current Liabilities', 'description' => 'Current Liabilities Category', 'account_type' => 'Liability', 'parent' => '2000'],
            ['code' => '2110', 'name' => 'Accounts Payable', 'description' => 'Money owed by the business to its suppliers.', 'account_type' => 'Liability', 'parent' => '2100'],
            ['code' => '2120', 'name' => 'VAT Control Account', 'description' => 'A liability account that records the net VAT position...', 'account_type' => 'Liability', 'parent' => '2100'],
            ['code' => '2121', 'name' => 'VAT Payable CLIENT', 'description' => 'VAT collected from customers', 'account_type' => 'Liability', 'parent' => '2120'],
            ['code' => '2122', 'name' => 'VAT Receivable SUP', 'description' => 'VAT refundable from tax authorities', 'account_type' => 'Liability', 'parent' => '2120'],
            ['code' => '2200', 'name' => 'Non-current Liabilities', 'description' => 'Non-Current Liabilities Category', 'account_type' => 'Liability', 'parent' => '2000'],
            ['code' => '2210', 'name' => 'Long Term Borrowings', 'description' => 'Long Term Borrowings', 'account_type' => 'Liability', 'parent' => '2200'],
            ['code' => '2220', 'name' => 'Other Long Term Liabilities', 'description' => 'Other Long Term Liabilities', 'account_type' => 'Liability', 'parent' => '2200'],

            ['code' => '3000', 'name' => 'Equity', 'description' => 'Equity Account', 'account_type' => 'Equity', 'parent' => null],
            ['code' => '3100', 'name' => 'Capital Contribution', 'description' => 'Capital Contribution Account', 'account_type' => 'Equity', 'parent' => '3000'],
            ['code' => '3200', 'name' => 'Retained Earnings', 'description' => 'Retained Earnings Account', 'account_type' => 'Equity', 'parent' => '3000'],
            ['code' => '3250', 'name' => 'Net Income', 'description' => 'Net Income Account', 'account_type' => 'Equity', 'parent' => '3200'],
            ['code' => '3300', 'name' => 'Shareholders Loans', 'description' => 'Shareholders Loans Account', 'account_type' => 'Equity', 'parent' => '3000'],
            ['code' => '3400', 'name' => 'Withdraw', 'description' => 'Withdraw Account', 'account_type' => 'Equity', 'parent' => '3000'],

            ['code' => '4000', 'name' => 'Income', 'description' => 'Income Account', 'account_type' => 'Revenue', 'parent' => null],
            ['code' => '4100', 'name' => 'Sales', 'description' => 'Sales', 'account_type' => 'Revenue', 'parent' => '4000'],
            ['code' => '4200', 'name' => 'Other Income', 'description' => 'Other Income', 'account_type' => 'Revenue', 'parent' => '4000'],

            ['code' => '5000', 'name' => 'Expenses', 'description' => 'Expenses Parent Account', 'account_type' => 'Expense', 'parent' => null],
            ['code' => '5100', 'name' => 'Cost of Sales', 'description' => 'Cost of Sales accounts', 'account_type' => 'Expense', 'parent' => '5000'],
            ['code' => '5200', 'name' => 'General Expenses', 'description' => 'General Expenses accounts.', 'account_type' => 'Expense', 'parent' => '5000']
        ];

        $stmtAcc = $pdo->prepare("INSERT OR IGNORE INTO accounts (code, name, description, account_type, parent, is_system) VALUES (?, ?, ?, ?, ?, 1);");
        foreach ($defaultAccounts as $acc) {
            $stmtAcc->execute([$acc['code'], $acc['name'], $acc['description'], $acc['account_type'], $acc['parent']]);
        }

        if (!is_dir(PRIVATE_PATH . '/fonts')) {
            mkdir(PRIVATE_PATH . '/fonts', 0777, true);
        }
        if (!file_exists(PRIVATE_PATH . '/fonts/font_manifest.json')) {
            file_put_contents(PRIVATE_PATH . '/fonts/font_manifest.json', '[]');
        }

        $srcVersion = PRIVATE_PATH . '/data/version.txt';
        $dstVersion = DATA_PATH . 'version.txt';
        if (is_file($srcVersion) && !is_file($dstVersion)) {
            @copy($srcVersion, $dstVersion);
        }

        $checkUser = $pdo->prepare("SELECT id FROM users WHERE username = :u");
        $checkUser->execute([':u' => $adminUsername]);
        $userRow = $checkUser->fetch(PDO::FETCH_ASSOC);
        $hashedPass = password_hash($adminPassword, PASSWORD_BCRYPT);
        if ($userRow) {
            $stmtUR = $pdo->prepare("INSERT OR IGNORE INTO user_roles (user_id, role_id) VALUES (?,1)");
            $stmtUR->execute([$userRow['id']]);
        } else {
            $stmtIns = $pdo->prepare("INSERT INTO users (username, password_hash, email, is_auth, is_deleted, is_system) VALUES (?, ?, ?, 1, 0, 1)");
            $stmtIns->execute([$adminUsername, $hashedPass, $adminEmail]);
            $newId = (int)$pdo->lastInsertId();
            $stmtUR = $pdo->prepare("INSERT OR IGNORE INTO user_roles (user_id, role_id) VALUES (?,1)");
            $stmtUR->execute([$newId]);
        }

        return true;
    } catch (PDOException $e) {
        echo 'Database Initialization Error: ' . $e->getMessage();
        return false;
    }
}

function migrateSchemaIfNeeded(PDO $pdo): void
{
    $jeCols = [];
    foreach ($pdo->query("PRAGMA table_info(journal_entries)") as $row) {
        $jeCols[$row['name']] = true;
    }
    if (!isset($jeCols['is_closing'])) {
        $pdo->exec("ALTER TABLE journal_entries ADD COLUMN is_closing TINYINT(1) NOT NULL DEFAULT 0");
    }
    if (!isset($jeCols['is_opening'])) {
        $pdo->exec("ALTER TABLE journal_entries ADD COLUMN is_opening TINYINT(1) NOT NULL DEFAULT 0");
    }

    $fpCols = [];
    foreach ($pdo->query("PRAGMA table_info(financial_periods)") as $row) {
        $fpCols[$row['name']] = true;
    }
    if (!isset($fpCols['closed_at'])) {
        $pdo->exec("ALTER TABLE financial_periods ADD COLUMN closed_at DATETIME");
    }
    if (!isset($fpCols['closed_by'])) {
        $pdo->exec("ALTER TABLE financial_periods ADD COLUMN closed_by INTEGER");
    }
}
