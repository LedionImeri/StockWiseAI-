# StockWise AI – Intelligent Warehouse and Inventory Management System

StockWise AI is a web-based warehouse and inventory management system built with **native PHP 8, MySQL/MariaDB, HTML5, CSS3 and vanilla JavaScript**, with an inventory analyst powered by the **xAI Grok API**.

It ships with a fully functional demonstration environment, the **StockWise Demo Warehouse**: 30 products, 6 categories, 8 suppliers, 2 warehouses, 15 receipts, 12 issues, 4 transfers and a realistic low-stock situation, all stored in the real database.

> University project · Software Engineering · 8-week development plan (see `docs/`).

---

## Features

| Module | What it does |
|---|---|
| **Dashboard** | Live KPIs (inventory value, units, alerts, 30-day movements), movement chart, value-by-category donut, replenishment table, warehouse capacity, top issued products, recent ledger entries |
| **Products** | Full CRUD, search (name/SKU/brand/barcode), filters (category, supplier, warehouse, stock status), sorting, pagination, CSV export, detail page with per-warehouse stock, 60-day stock trend and movement history |
| **Categories / Suppliers / Warehouses** | CRUD with integrity rules (no delete of records still in use; records with history are deactivated) |
| **Stock receiving** | Goods received notes (GRN) – increases stock, records supplier, PO and unit cost |
| **Stock issuing** | Goods issue notes (GIN) – decreases stock; **issuing more than available is blocked** on the server |
| **Transfers** | Moves stock between warehouses atomically (TRANSFER_OUT + TRANSFER_IN) |
| **Movement history** | Immutable ledger with running balance, filters (type, warehouse, product, user, dates, text), CSV export |
| **Low-stock alerts** | Recomputed after every operation; notifications to admins/managers; suggested purchase quantities; draft POs per supplier |
| **Reports & analytics** | Valuation by category/warehouse, weekly trend, movement summary, top issued, consumption by recipient, slow movers, supplier performance, turnover; print + CSV |
| **Users & roles** | Admin / Inventory Manager / Warehouse Staff with role-based authorization |
| **Profile & settings** | Personal data, password change, light / dark / system theme |
| **Grok AI assistant** | Real xAI API calls with the live inventory as context: analysis, replenishment, purchase quantities, movement analysis, summaries, Q&A; saved conversations |
| **Demo reset** | Restores the original demo data in one transaction (admin only, typed confirmation) |

## Technology

PHP 8+ (native, no framework) · MySQL 8 / MariaDB 10.4+ · PDO · HTML5 · CSS3 (custom design system, dark/light) · vanilla JavaScript (fetch API, custom SVG charts) · xAI Grok API via PHP cURL · Apache (XAMPP) · Git/GitHub.

No Laravel, React, Vue, Angular, Node.js, OpenAI or Gemini. No external JS/CSS libraries in the application.

---

## Installation (XAMPP on Windows)

1. **Copy the project** to `C:\xampp\htdocs\StockWiseAI` (the folder name must be `StockWiseAI`; otherwise change `app.base_url` in `app/config/config.php`).
2. **Start Apache and MySQL** in the XAMPP Control Panel.
3. **Create the database**: open <http://localhost/phpmyadmin> → *Import* → choose `database/stockwise_ai.sql` → *Import*.
   This creates the database `stockwise_ai` with all tables and the demo data.
   (CLI alternative: `C:\xampp\mysql\bin\mysql.exe -u root < database\stockwise_ai.sql`)
4. **Configure the Grok API key** (required for the AI assistant):
   ```
   copy app\config\config.local.example.php app\config\config.local.php
   ```
   Edit `config.local.php` and set `'api_key' => 'xai-…'` (create a key at <https://console.x.ai>).
   Alternatively set the environment variable `XAI_API_KEY`. The key is read only by PHP on the server; it never appears in HTML or JavaScript. `config.local.php` is in `.gitignore`.
5. Open **<http://localhost/StockWiseAI/>**.
6. As admin, open **System Settings → Test connection** to verify the Grok API.

Requirements: PHP extensions `pdo_mysql`, `curl`, `mbstring` (enabled by default in XAMPP). If your MySQL `root` user has a password, set it in `config.local.php` (`'db' => ['password' => '…']`).

## Demo accounts

| Role | Email | Password |
|---|---|---|
| Administrator | admin@stockwise.local | Admin@123 |
| Inventory Manager | manager@stockwise.local | Manager@123 |
| Warehouse Staff | staff@stockwise.local | Staff@123 |

The login page has buttons that fill these in. **Change or remove them before any real deployment.**

## Roles and permissions

| Permission | Admin | Manager | Staff |
|---|:-:|:-:|:-:|
| View dashboard, products, suppliers, warehouses, movements, alerts | ✔ | ✔ | ✔ |
| Receive / issue / transfer stock | ✔ | ✔ | ✔ |
| Create / edit / delete products | ✔ | ✔ | |
| Manage categories, suppliers, warehouses | ✔ | ✔ | |
| Reports & analytics | ✔ | ✔ | |
| Grok AI assistant | ✔ | ✔ | ✔ |
| Users & roles, system settings, demo reset | ✔ | | |

## Grok AI integration

- Endpoint: `POST https://api.grok.com/v1/responses` (xAI Responses API per docs.grok.com; base URL configurable, `https://api.x.ai/v1` also works). Falls back to `/chat/completions` if the Responses endpoint is unavailable.
- Model: `grok-4.7` (current flagship per docs.grok.com/docs/models, checked December 2026), with fallbacks `grok-4.6`, `grok-4.5`, `grok-4.3` if a model is not enabled for the key.
- Each question is sent with a fresh snapshot of the database: KPIs, warehouses, suppliers with lead times, the full product table with per-warehouse quantities and 30/90-day consumption, the low-stock list with the system's purchase suggestion, the last 45 days of movements and value by category (`app/services/AiService.php`).
- The system prompt forbids inventing data. Answers, model, token usage and duration are stored in `ai_messages`.
- No simulated answers: without a key the assistant shows a configuration message and stays disabled.
- Per-user rate limit (60 questions/hour, configurable).

## Running the tests

```
C:\xampp\php\php.exe tests\run.php
```
31 automated tests (demo data integrity, stock operations, over-issue protection, transfers, ledger consistency, alerts, security, AI context, demo reset). They run on a temporary database `stockwise_ai_test` and never touch the demo database or the real API.

## Project structure

```
StockWiseAI/
├── index.php, login.php, logout.php          entry points
├── dashboard.php                             dashboard
├── products.php, product.php, product_form.php
├── categories.php, suppliers.php, warehouses.php
├── receiving.php, issuing.php, transfers.php, movements.php
├── alerts.php, reports.php, export.php       insights + CSV
├── assistant.php                             Grok AI assistant
├── users.php, profile.php, settings.php      administration
├── api/                                      JSON endpoints (ai, notifications, stock, profile)
├── app/
│   ├── bootstrap.php                         config, autoload, session, security headers
│   ├── config/                               config.php (+ config.local.php, git-ignored)
│   ├── core/                                 Database (PDO), Auth, Session, Csrf, Validator, Api, helpers
│   ├── services/                             InventoryService, NotificationService, StatsService,
│   │                                         AiService, GrokClient, DemoService, MovementQuery
│   └── views/                                layout + partials
├── assets/                                   css/app.css, js/*.js, img/
├── database/                                 schema.sql, demo_data.sql, stockwise_ai.sql, build_export.php
├── docs/                                     week 1–8 documents, diagrams, presentation, demo script
├── storage/logs/                             application logs (git-ignored)
└── tests/run.php                             automated test suite
```

## Security

- `password_hash()` / `password_verify()` (bcrypt), automatic rehash, timing-safe login, lockout after 5 failed attempts in 15 minutes.
- PDO prepared statements for **every** query (native prepares, `ATTR_EMULATE_PREPARES = false`); LIKE wildcards escaped.
- CSRF synchronizer token on every POST form and `X-CSRF-Token` header for `fetch` calls; logout only via POST.
- XSS: all output through `e()` (`htmlspecialchars`), AI Markdown rendered from escaped text, strict Content-Security-Policy (`script-src 'self'`).
- Sessions: HttpOnly + SameSite cookies, strict mode, id regeneration on login and every 30 min, idle timeout, user-agent binding.
- Role-based authorization on every page and API endpoint.
- Server-side validation of all input; business rules enforced in `InventoryService`.
- Stock operations in database transactions with `SELECT … FOR UPDATE` row locks; `UNSIGNED` stock column as a last line of defence against negative stock.
- API key only on the server (config.local.php / env), never in the browser or Git.
- `.htaccess` denies web access to `app/`, `database/`, `storage/`, `tests/` and `.sql/.md/.log` files.
- CSV export protected against formula injection.

## Rebuilding the SQL export

After changing `database/schema.sql` or `database/demo_data.sql`:
```
C:\xampp\php\php.exe database\build_export.php
```

## License

Educational project.
