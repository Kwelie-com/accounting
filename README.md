<div align="center">
<img src="https://raw.githubusercontent.com/Kwelie-com/accounting/main/public/css/kwelie_logo.png" alt="KWELIE" width="200"/>

# KWELIE Double Entry Accounting System

**A modular, self-hosted double-entry accounting system built with PHP and SQLite.**

[![PHP](https://img.shields.io/badge/PHP-8.3%2B-blue.svg)](https://www.php.net/)
[![Database](https://img.shields.io/badge/Database-SQLite-blue.svg)](https://www.sqlite.org/)
[![License](https://img.shields.io/badge/License-AGPL--3.0-blue.svg)](./LICENSE)
[![Version](https://img.shields.io/badge/version-1.0.9-blue.svg)](https://github.com/Kwelie-com/accounting/tags)

</div>

> Complete double-entry accounting for individuals, non-profits, and small
> businesses — self-hosted on your own server, with your financial records
> never leaving your infrastructure.

## Contents

- [Introduction](#introduction)
- [Quick Start](#quick-start)
- [Key Features](#key-features)
- [Technology Stack](#technology-stack)
- [Requirements](#requirements)
- [Installation](#installation)
- [Directory Structure](#directory-structure)
- [Configuration](#configuration)
- [Module System](#module-system)
- [Dashboard Widgets](#dashboard-widgets)
- [Document Editor & PDF Layouts](#document-editor--pdf-layouts)
- [Security Notes](#security-notes)
- [KWELIE Cloud vs Self-Hosted](#kwelie-cloud-vs-self-hosted)
- [Bundled Libraries](#bundled-libraries)
- [Support](#support)
- [License](#license)

---

## Introduction

KWELIE is a complete double-entry accounting system designed for individuals,
non-profits, and small businesses. It provides a solid foundation of core
accounting principles — chart of accounts, journal entries, transactions,
financial periods, and VAT — while offering powerful extensibility through a
simple but effective module and hook system.

All data lives in a single SQLite database file on your own server. There is
no external database service to administer, and your financial records never
leave your infrastructure.

## Quick Start

The fastest way to see KWELIE running — PHP's built-in server, no web server
required (run from the `public/` directory):

```bash
git clone https://github.com/Kwelie-com/accounting
cd accounting/public
php -S localhost:8000 router.php
```

Open <http://localhost:8000> and the setup wizard walks you through creating
the administrator account and seeding the database. For production deployment,
continue to [Installation](#installation).

## Key Features

- **Core accounting** — chart of accounts with a hierarchical tree, journal
  entries, and double-entry transactions with full period and VAT validation.
- **Financial reporting** — trial balance, income statement, balance sheet,
  cash-flow statement, and VAT reports, each exportable to PDF.
- **VAT management** — configurable VAT rates, VAT periods, and VAT reporting.
- **Financial periods** — open/close periods with closing and opening journal
  support; closed periods are protected from edits.
- **Users & roles** — role-based access control gating every page and action.
- **Modular architecture** — extend the core with modules; official modules
  (AI Chat, Bank, Client, Supplier) live in separate repositories.
- **Document editor** — design custom PDF layouts (invoices, statements,
  reports) in the browser with placeholders for account balances and company
  info; rendered with FPDF.
- **Document attachments** — attach PDF/JPEG/PNG files (receipts, SBD forms,
  proofs of payment) to transactions, journal entries, and accounts.
- **Dashboard** — a draggable widget grid with core and module widgets.
- **Audit trail** — system audit logging of user and system actions.
- **Backups** — one-click ZIP backups of the database and data directories.

## Technology Stack

| Layer      | Technology |
|------------|------------|
| Language   | PHP 8.3+ (no framework) |
| Database   | SQLite via PDO |
| Frontend   | Vanilla JS, [HTMX](https://htmx.org) 1.9.12, [Chart.js](https://www.chartjs.org) 4.4.3, [SortableJS](https://sortablejs.github.io/Sortable/) 1.15.2, DOMPurify 3.4.11 — all self-hosted under `public/js/` |
| PDF engine | [FPDF](http://www.fpdf.org) 1.86 (bundled in `private/lib/fpdf186/`) |
| Compression| PclZip (bundled in `private/lib/pclzip/`) |

## Requirements

- A web server (Nginx or Apache) — or PHP's built-in server for development.
- PHP **8.3** or newer with the extensions:
  - `pdo_sqlite` / `sqlite3` (database)
  - `fileinfo` (document upload MIME detection)
  - `mbstring` (string handling)
  - `curl` (update checks, webhooks)
  - `zip` (backup/export archives)
  - `xml`
- Write access to `private/data/`, `private/backups/`, `private/logs/`, and
  `private/modules/` for the web-server user.

On Debian/Ubuntu:

```bash
sudo apt-get update
sudo apt-get install php php-sqlite3 php-zip php-curl php-xml php-mbstring
```

## Installation

1. **Copy the files** to your server, e.g. `/var/www/kwelie`.

2. **Set permissions** so the web-server user (commonly `www-data`) can write
   to the data directories:

   ```bash
   sudo chown -R www-data:www-data private/data private/backups private/logs private/modules
   sudo chmod -R 775 private/data private/backups private/logs private/modules
   ```

3. **Point the document root at `public/`.** This is critical for security —
   `private/` (database, config, core logic) must never be web-reachable.

   **Nginx example:**

   ```nginx
   server {
       listen 80;
       server_name your-domain.com;
       root /var/www/kwelie/public;   # <-- the public directory

       index index.php;

       location / {
           try_files $uri $uri/ /router.php?$query_string;
       }

       location ~ \.php$ {
           include snippets/fastcgi-php.conf;
           fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
       }

       location ~ /\.ht {
           deny all;
       }
   }
   ```

   **Apache example (virtual host):**

   ```apache
   <VirtualHost *:80>
       ServerName your-domain.com
       DocumentRoot /var/www/kwelie/public

       <Directory /var/www/kwelie/public>
           AllowOverride All
           Require all granted
           FallbackResource /router.php
       </Directory>
   </VirtualHost>
   ```

4. **Run the installer.** Browse to your domain; you will be redirected to
   `install.php`, which walks you through creating the administrator account
   and seeding the database.

> For local development without a web server, see [Quick Start](#quick-start).

## Directory Structure

```
.
├── public/                  # Web root (document root points here)
│   ├── components/          # Shared UI + bootstrap (auth, config, header/footer)
│   ├── css/  js/            # Styles and self-hosted scripts
│   ├── dashboard/           # Dashboard widget fragments
│   ├── documents/           # Default FPDF layout files (*.layout)
│   ├── help/                # Bundled user manual
│   ├── templates/           # Transaction display templates
│   └── *.php                # Page controllers
│
├── private/                 # Outside the web root — core logic & data
│   ├── config/              # Main configuration (paths, constants)
│   ├── core/                # Business-logic library (accounts, journals, ...)
│   ├── modules/             # Installed modules (runtime) + bootstrap loader
│   ├── lib/                 # Bundled libraries (FPDF, PclZip)
│   ├── fonts/               # TTF fonts for the document editor
│   ├── data/                # SQLite database + uploads
│   └── backups/             # Generated backup archives
│
└── tools/                   # Maintenance scripts
```

## Configuration

Configuration lives in `private/config/config.php`, bootstrapped by
`public/components/config.php`. It defines path constants (`CORE_PATH`,
`DATA_PATH`, `MODULES_PATH`, `UPLOADS_PATH`, `DB_FILE`, …), runtime settings
(`DEBUG_MODE`, `SESSION_LIFETIME`, `APP_NAME`, timezone), and the
chart-of-accounts anchor codes used by the core (retained earnings, VAT
control, accounts receivable/payable, income/expense anchors, …).

Several paths can be relocated **without editing code** via environment
variables — useful for containers or split storage:

| Environment variable       | Relocates |
|----------------------------|-----------|
| `DONNOTEC_DATA_PATH`       | The data directory (database) |
| `DONNOTEC_UPLOADS_DIR`     | Document-attachment upload storage |
| `DONNOTEC_LOGS_PATH`       | The log directory |
| `DONNOTEC_IMAGES_DIR`      | Document-image storage |
| `DONNOTEC_UPDATE_WORKER`   | Path to the update worker script |
| `KWELIE_AGENT_UPDATE_SCRIPT` | Path to the managed-update script |

## Module System

Modules extend the core through a hook system. A module is a folder containing
a `module.json` manifest:

```json
{
  "name": "My Module",
  "version": "1.0.0",
  "hooks": [
    {"hook_point": "ACCOUNTS_ACTIONS_COLUMN", "file": "hooks/add_button.php", "priority": 20}
  ]
}
```

Hooks are dispatched by the core (`HookService`); callbacks run until one
returns a value (`dispatch`) or all results are aggregated (`dispatch_gather`).
Common hook points include `RENDER_IN_HEAD`, `DASHBOARD_TOP`, and
`ACCOUNTS_ACTIONS_COLUMN`. Modules are installed and managed from
**Administrator → Module Manager**.

**Boundary rule:** if a module creates accounts, it sets their `module_id` so
the core UI stops recursing under module-owned accounts.

Official modules live in separate repositories under the
[Kwelie-com](https://github.com/Kwelie-com) organization — copy a
module into `private/modules/<M>/` and activate it in the Module
Manager to install it:

| Module   | Repository | Purpose |
|----------|------------|---------|
| AIChat   | [Kwelie-com/AIChat](https://github.com/Kwelie-com/AIChat) | AI-assisted chat assistant |
| Bank     | [Kwelie-com/Bank](https://github.com/Kwelie-com/Bank) | Bank accounts, statement import, reconciliation |
| Client   | [Kwelie-com/Client](https://github.com/Kwelie-com/Client) | Clients, invoices, credit notes, requests, statements |
| Supplier | [Kwelie-com/Supplier](https://github.com/Kwelie-com/Supplier) | Suppliers, bills, purchase requests, goods receipts |

## Dashboard Widgets

Dashboard widgets are PHP fragments in `public/dashboard/` (core) or
a module's `widgets/` folder. A core widget is registered by adding a
PHPDoc header:

```php
/**
 * Widget Name: My Widget
 * Description: Shows something useful.
 * Required Role: admin
 */
```

It then appears automatically in the **Add Widget** dialog. Widgets render as
body-only fragments and follow a data-chart contract for Chart.js widgets.
Module widgets are registered through the `REGISTER_DASHBOARD_WIDGETS` hook.

## Document Editor & PDF Layouts

The built-in document editor (`public/document_editor.php`) lets administrators
design PDF layouts with placeholders for account balances, totals, and company
info. Layouts are stored as `*.layout` files in `public/documents/` and
rendered with FPDF. Fonts are loaded from `private/fonts/` via a manifest.

## Security Notes

- **Document root must be `public/`.** Never expose `private/` — it holds the
  database, configuration, and core logic.
- **Session hardening** — HttpOnly + SameSite=Lax cookies, an idle timeout, and
  a CSRF token bootstrapped at session start.
- **Prepared statements** everywhere; all output is escaped with
  `htmlspecialchars()`.
- **Role-based access control** gates every controller (`checkRole([...])`).
- **Document attachments** are stored outside the web root and served only
  through an auth-gated proxy (`document_view.php`), never as direct URLs.
- **Financial invariants** are enforced in core: no edits in closed periods,
  no self-posting transactions, module-account boundaries respected.

## KWELIE Cloud vs Self-Hosted

KWELIE is free and open-source under AGPL-3.0 — clone this repository, run it on
your own server, and your financial data never leaves your infrastructure.
**[KWELIE Cloud](https://kwelie.com)** is the same software delivered as a fully
managed hosted service:

|                  | Self-hosted (this repository) | KWELIE Cloud                          |
|------------------|-------------------------------|---------------------------------------|
| **Cost**         | Free — you provide the server | Subscription                          |
| **Setup**        | You install and configure     | Sign up and start                     |
| **Updates**      | You apply them                | Handled for you                       |
| **Backups**      | You manage them               | Managed, with restore                 |
| **Data**         | Stays on your server          | Hosted in your private tenant         |
| **Support**      | Community                     | From the KWELIE team                  |
| **Terms**        | AGPL-3.0                      | [Terms of Service](https://kwelie.com/terms.html) |

The AGPL's network clause (§13) requires anyone offering a *modified* KWELIE as
a network service to publish its source, and the KWELIE name and logo remain
trademarks of Kwelie-com — so the hosted service and the open-source project
stay clearly distinct.

## Bundled Libraries

| Library    | Version | License |
|------------|---------|---------|
| FPDF       | 1.86    | Free-use license (© Olivier Betaille) — see `private/lib/fpdf186/` |
| PclZip     | —       | LGPL 2.1 — see `private/lib/pclzip/` |
| HTMX       | 1.9.12  | 0BSD |
| Chart.js   | 4.4.3   | MIT |
| SortableJS | 1.15.2  | MIT |
| DOMPurify  | 3.4.11  | MPL-2.0 / Apache-2.0 |
| marked     | —       | MIT |
| Exo font   | —       | SIL OFL 1.1 — see `private/fonts/Exo/OFL.txt` |
| Ubuntu font| —       | Ubuntu Font Licence 1.0 — see `private/fonts/Ubuntu/LICENCE.txt` |

## Support

For questions, bug reports, and feature requests, open an
[issue](https://github.com/Kwelie-com/accounting/issues) or visit
<https://kwelie.com>.

## License

KWELIE is free and open-source software licensed under the **GNU Affero
General Public License v3.0 (AGPL-3.0)** — see the `LICENSE` file for the full
text. The AGPL's network clause (Section 13) requires that anyone offering a
**modified** version of KWELIE as a network service make the complete
corresponding source code available to users of that service.

The name **"KWELIE"** and the KWELIE logo are trademarks and may not be used to
brand a competing product or service. **KWELIE Cloud** (the hosted service) is
a separate offering governed by the Terms of Service at
<https://kwelie.com/terms.html>.