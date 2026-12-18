-- =====================================================================
-- StockWise AI – Intelligent Warehouse and Inventory Management System
-- Complete SQL export: database, schema and "StockWise Demo Warehouse" demo data
-- Generated: 2026-12-18 16:21
-- Import in phpMyAdmin (Import tab) or: mysql -u root < stockwise_ai.sql
-- Compatible with MySQL 8.0+ and MariaDB 10.4+ (XAMPP)
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+01:00';

CREATE DATABASE IF NOT EXISTS stockwise_ai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE stockwise_ai;

-- =====================================================================
-- StockWise AI – database schema (MySQL 8 / MariaDB 10.4+)
-- All tables use InnoDB (transactions + foreign keys) and utf8mb4.
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS ai_messages, ai_conversations, notifications, stock_movements,
    stock_transfers, warehouse_stock, products, warehouses, suppliers, categories,
    login_attempts, users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Users and roles (admin | manager | staff)
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name      VARCHAR(100) NOT NULL,
    email          VARCHAR(150) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    role           ENUM('admin','manager','staff') NOT NULL DEFAULT 'staff',
    phone          VARCHAR(30)  NULL,
    job_title      VARCHAR(100) NULL,
    theme          ENUM('light','dark','system') NOT NULL DEFAULT 'system',
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at  DATETIME NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Brute-force protection for the login form
CREATE TABLE login_attempts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(150) NOT NULL,
    ip_address   VARCHAR(45)  NOT NULL,
    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_login_attempts_lookup (email, ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Master data
-- ---------------------------------------------------------------------
CREATE TABLE categories (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(80)  NOT NULL,
    description VARCHAR(255) NULL,
    color       CHAR(7)      NOT NULL DEFAULT '#047857',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE suppliers (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(120) NOT NULL,
    contact_person  VARCHAR(100) NULL,
    email           VARCHAR(150) NULL,
    phone           VARCHAR(30)  NULL,
    address         VARCHAR(200) NULL,
    city            VARCHAR(80)  NULL,
    country         VARCHAR(80)  NULL,
    payment_terms   VARCHAR(50)  NULL,
    lead_time_days  SMALLINT UNSIGNED NOT NULL DEFAULT 7,
    notes           TEXT NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_suppliers_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warehouses (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code           VARCHAR(20)  NOT NULL,
    name           VARCHAR(120) NOT NULL,
    address        VARCHAR(200) NULL,
    city           VARCHAR(80)  NULL,
    manager_name   VARCHAR(100) NULL,
    phone          VARCHAR(30)  NULL,
    capacity_units INT UNSIGNED NOT NULL DEFAULT 0,
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_warehouses_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sku          VARCHAR(40)  NOT NULL,
    name         VARCHAR(150) NOT NULL,
    category_id  INT UNSIGNED NOT NULL,
    supplier_id  INT UNSIGNED NULL,
    brand        VARCHAR(60)  NULL,
    description  TEXT NULL,
    unit         VARCHAR(20)  NOT NULL DEFAULT 'pcs',
    barcode      VARCHAR(40)  NULL,
    cost_price   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    sale_price   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    min_stock    INT UNSIGNED NOT NULL DEFAULT 0,  -- reorder point (low-stock threshold)
    reorder_qty  INT UNSIGNED NOT NULL DEFAULT 0,  -- suggested order quantity
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_products_sku (sku),
    KEY idx_products_name (name),
    KEY idx_products_category (category_id),
    KEY idx_products_supplier (supplier_id),
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_products_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Inventory
-- ---------------------------------------------------------------------
-- Current on-hand quantity of each product in each warehouse
CREATE TABLE warehouse_stock (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    warehouse_id  INT UNSIGNED NOT NULL,
    product_id    INT UNSIGNED NOT NULL,
    quantity      INT UNSIGNED NOT NULL DEFAULT 0,   -- UNSIGNED: can never go negative
    bin_location  VARCHAR(30) NULL,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_stock_wh_product (warehouse_id, product_id),
    KEY idx_stock_product (product_id),
    CONSTRAINT fk_stock_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_stock_product FOREIGN KEY (product_id) REFERENCES products(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Warehouse-to-warehouse transfer documents
CREATE TABLE stock_transfers (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transfer_no        VARCHAR(30) NOT NULL,
    product_id         INT UNSIGNED NOT NULL,
    from_warehouse_id  INT UNSIGNED NOT NULL,
    to_warehouse_id    INT UNSIGNED NOT NULL,
    quantity           INT UNSIGNED NOT NULL,
    status             ENUM('completed','cancelled') NOT NULL DEFAULT 'completed',
    notes              VARCHAR(255) NULL,
    user_id            INT UNSIGNED NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_transfers_no (transfer_no),
    KEY idx_transfers_product (product_id),
    KEY idx_transfers_date (created_at),
    CONSTRAINT fk_transfers_product FOREIGN KEY (product_id) REFERENCES products(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_transfers_from FOREIGN KEY (from_warehouse_id) REFERENCES warehouses(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_transfers_to FOREIGN KEY (to_warehouse_id) REFERENCES warehouses(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_transfers_user FOREIGN KEY (user_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    -- source <> destination is validated in InventoryService (MariaDB forbids CHECK on cascading FK columns)
    CONSTRAINT chk_transfer_qty CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Immutable ledger of every stock change (receipts, issues, transfers, adjustments).
-- quantity is signed: positive = stock in, negative = stock out.
CREATE TABLE stock_movements (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_no     VARCHAR(30) NOT NULL,
    movement_type   ENUM('RECEIPT','ISSUE','TRANSFER_IN','TRANSFER_OUT','ADJUSTMENT') NOT NULL,
    product_id      INT UNSIGNED NOT NULL,
    warehouse_id    INT UNSIGNED NOT NULL,
    quantity        INT NOT NULL,
    balance_after   INT UNSIGNED NOT NULL DEFAULT 0,
    unit_cost       DECIMAL(12,2) NULL,
    supplier_id     INT UNSIGNED NULL,     -- receipts
    issued_to       VARCHAR(120) NULL,     -- issues: department / customer
    reference_no    VARCHAR(60)  NULL,     -- PO number, invoice, requisition …
    transfer_id     INT UNSIGNED NULL,
    notes           VARCHAR(255) NULL,
    user_id         INT UNSIGNED NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mov_product_date (product_id, created_at),
    KEY idx_mov_warehouse_date (warehouse_id, created_at),
    KEY idx_mov_type_date (movement_type, created_at),
    KEY idx_mov_document (document_no),
    CONSTRAINT fk_mov_product FOREIGN KEY (product_id) REFERENCES products(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_mov_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_mov_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_mov_transfer FOREIGN KEY (transfer_id) REFERENCES stock_transfers(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_mov_user FOREIGN KEY (user_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_mov_qty CHECK (quantity <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Notifications (low-stock alerts, system messages) – one row per user
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    type        ENUM('low_stock','out_of_stock','restocked','system') NOT NULL DEFAULT 'system',
    title       VARCHAR(150) NOT NULL,
    message     VARCHAR(500) NOT NULL,
    product_id  INT UNSIGNED NULL,
    is_read     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notif_user_read (user_id, is_read, created_at),
    KEY idx_notif_product (product_id),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_notif_product FOREIGN KEY (product_id) REFERENCES products(id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Grok AI assistant history
-- ---------------------------------------------------------------------
CREATE TABLE ai_conversations (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    title       VARCHAR(150) NOT NULL DEFAULT 'New conversation',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_conv_user (user_id, updated_at),
    CONSTRAINT fk_conv_user FOREIGN KEY (user_id) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ai_messages (
    id                 BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id    INT UNSIGNED NOT NULL,
    role               ENUM('user','assistant') NOT NULL,
    content            MEDIUMTEXT NOT NULL,
    model              VARCHAR(60) NULL,
    prompt_tokens      INT UNSIGNED NULL,
    completion_tokens  INT UNSIGNED NULL,
    duration_ms        INT UNSIGNED NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_msg_conv (conversation_id, id),
    CONSTRAINT fk_msg_conv FOREIGN KEY (conversation_id) REFERENCES ai_conversations(id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================================
-- StockWise AI – "StockWise Demo Warehouse" demonstration data
-- Re-runnable: wipes inventory data and restores the original demo.
-- Dates are relative to today so the demo always looks current.
-- Demo accounts (password): admin@stockwise.local (Admin@123),
--   manager@stockwise.local (Manager@123), staff@stockwise.local (Staff@123)
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;
DELETE FROM notifications;
DELETE FROM stock_movements;
DELETE FROM stock_transfers;
DELETE FROM warehouse_stock;
DELETE FROM products;
DELETE FROM warehouses;
DELETE FROM suppliers;
DELETE FROM categories;
SET FOREIGN_KEY_CHECKS = 1;

-- Demo user accounts (restored to their original state; other users are kept)
INSERT INTO users (full_name, email, password_hash, role, phone, job_title, is_active) VALUES
('Alex Morina', 'admin@stockwise.local', '$2y$12$qmqn/fqZ/G6xEXtt6395Su/gUtdW7OWOpBzVCo2Occ71.Y2FAto1i', 'admin', '+355 69 100 2000', 'System Administrator', 1),
('Dea Kelmendi', 'manager@stockwise.local', '$2y$12$O0vF8ngry6q2LYFClSut7.V8p12j8JYqHyNycoKenTxMmhjDlkKE.', 'manager', '+355 69 100 2001', 'Inventory Manager', 1),
('Luan Hasani', 'staff@stockwise.local', '$2y$12$AStiEj7IVK70anmRqSnEc.yZb4ccABDMx1qWaX9iHV11I73oOd1yy', 'staff', '+355 69 100 2002', 'Warehouse Operator', 1)
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), password_hash = VALUES(password_hash), role = VALUES(role), phone = VALUES(phone), job_title = VALUES(job_title), is_active = 1;
SET @admin   = (SELECT id FROM users WHERE email = 'admin@stockwise.local');
SET @manager = (SELECT id FROM users WHERE email = 'manager@stockwise.local');
SET @staff   = (SELECT id FROM users WHERE email = 'staff@stockwise.local');

INSERT INTO categories (id, name, description, color) VALUES
(1, 'Laptops & Computers', 'Business laptops, ultrabooks and desktop PCs', '#047857'),
(2, 'Monitors & Displays', 'LCD/LED monitors for office and design work', '#0284C7'),
(3, 'Peripherals & Accessories', 'Keyboards, mice, headsets and docking stations', '#F59E0B'),
(4, 'Printers & Consumables', 'Laser and inkjet printers, toner and ink', '#475569'),
(5, 'Networking Equipment', 'Switches, routers, access points and cabling', '#65A30D'),
(6, 'Office Supplies', 'Paper, pens, staplers and notebooks', '#E11D48');

INSERT INTO suppliers (id, name, contact_person, email, phone, address, city, country, payment_terms, lead_time_days, notes) VALUES
(1, 'TechSource Distribution', 'Arben Krasniqi', 'orders@techsource-dist.example', '+383 44 120 450', 'Rr. Agim Ramadani 45', 'Prishtina', 'Kosovo', 'Net 30', 7, 'Authorised distributor for Dell and Lenovo business lines.'),
(2, 'Balkan IT Supply', 'Elira Hoxha', 'sales@balkanit.example', '+355 69 204 1180', 'Bulevardi Zogu I, Nr. 12', 'Tirana', 'Albania', 'Net 15', 5, 'Local stock, fast delivery within Albania.'),
(3, 'NorthPeak Electronics', 'Markus Weber', 'b2b@northpeak.example', '+49 30 5557 2190', 'Friedrichstraße 88', 'Berlin', 'Germany', 'Net 30', 12, 'EU importer for ASUS, LG, Samsung and Jabra.'),
(4, 'PrimeOffice Wholesale', 'Besa Gashi', 'office@primeoffice.example', '+355 68 330 7720', 'Rruga e Durrësit 101', 'Tirana', 'Albania', 'Cash on delivery', 3, 'Office consumables and stationery.'),
(5, 'NetCore Solutions', 'Dritan Leka', 'info@netcore.example', '+355 67 450 9911', 'Rruga Myslym Shyri 27', 'Tirana', 'Albania', 'Net 30', 10, 'Cisco, Ubiquiti and TP-Link partner; cabling.'),
(6, 'Digital Hub Trading', 'Sara Rossi', 'trade@digitalhub.example', '+39 02 5558 4410', 'Via Torino 61', 'Milan', 'Italy', 'Net 45', 14, 'HP, Apple and Microsoft products.'),
(7, 'PrintPro Supplies', 'Genti Berisha', 'service@printpro.example', '+383 49 778 300', 'Rr. Bill Clinton 9', 'Prishtina', 'Kosovo', 'Net 30', 6, 'Printers, toner cartridges and maintenance kits.'),
(8, 'Euro Components Ltd', 'Ana Petrović', 'sales@eurocomponents.example', '+381 11 555 0199', 'Bulevar Kralja Aleksandra 73', 'Belgrade', 'Serbia', 'Net 30', 9, 'Logitech and accessory volume supplier.');

INSERT INTO warehouses (id, code, name, address, city, manager_name, phone, capacity_units) VALUES
(1, 'WH-TIR', 'StockWise Demo Warehouse – Tirana (Main)', 'Autostrada Tiranë–Durrës, Km 7', 'Tirana', 'Erion Shehu', '+355 4 220 1100', 5000),
(2, 'WH-DUR', 'StockWise Demo Warehouse – Durrës Distribution', 'Rruga Industriale 14, Porto Romano', 'Durrës', 'Klea Dervishi', '+355 52 230 900', 2500);

INSERT INTO products (id, sku, name, category_id, supplier_id, brand, description, unit, barcode, cost_price, sale_price, min_stock, reorder_qty, created_at) VALUES
(1, 'LAP-DEL-5440', 'Dell Latitude 5440 14" (i5-1345U, 16GB, 512GB SSD)', 1, 1, 'Dell', '14-inch business laptop with Intel Core i5, 16 GB RAM and 512 GB NVMe SSD.', 'pcs', '5900001234537', 720.00, 899.00, 8, 15, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(2, 'LAP-HP-840G10', 'HP EliteBook 840 G10 (i7-1355U, 16GB, 512GB)', 1, 6, 'HP', 'Premium 14-inch business notebook with Wolf Security.', 'pcs', '5900001234574', 980.00, 1249.00, 6, 10, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(3, 'LAP-LEN-T14G4', 'Lenovo ThinkPad T14 Gen 4 (i5, 16GB, 512GB)', 1, 1, 'Lenovo', 'Durable ThinkPad with MIL-STD-810H certification.', 'pcs', '5900001234611', 850.00, 1079.00, 6, 10, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(4, 'LAP-APL-MBA13', 'Apple MacBook Air 13" M3 (8GB, 256GB)', 1, 6, 'Apple', 'Apple M3 chip, 13.6-inch Liquid Retina display.', 'pcs', '5900001234648', 980.00, 1199.00, 4, 6, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(5, 'LAP-ASU-VB15', 'ASUS Vivobook 15 (i5-1235U, 8GB, 512GB)', 1, 3, 'ASUS', 'Affordable 15.6-inch laptop for general office work.', 'pcs', '5900001234685', 430.00, 579.00, 10, 20, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(6, 'DSK-DEL-OP7010', 'Dell OptiPlex 7010 SFF (i5-13500, 16GB, 512GB)', 1, 1, 'Dell', 'Small-form-factor desktop PC for workstations.', 'pcs', '5900001234722', 610.00, 789.00, 5, 10, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(7, 'MON-DEL-P2423', 'Dell P2423 24" WUXGA IPS Monitor', 2, 1, 'Dell', '24-inch 1920x1200 IPS monitor with height-adjustable stand.', 'pcs', '5900001234759', 165.00, 229.00, 12, 20, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(8, 'MON-LG-27UL550', 'LG 27UL550 27" 4K UHD Monitor', 2, 3, 'LG', '27-inch 4K UHD HDR10 monitor.', 'pcs', '5900001234796', 245.00, 329.00, 6, 12, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(9, 'MON-SAM-S32C', 'Samsung 32" Curved Monitor S39C', 2, 3, 'Samsung', '32-inch 1000R curved FHD monitor.', 'pcs', '5900001234833', 210.00, 289.00, 5, 10, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(10, 'MON-HP-E24G5', 'HP E24 G5 24" FHD Monitor', 2, 6, 'HP', '24-inch FHD IPS monitor with USB hub.', 'pcs', '5900001234870', 150.00, 209.00, 10, 20, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(11, 'MON-AOC-22B2H', 'AOC 22B2H 21.5" FHD Monitor', 2, 8, 'AOC', 'Entry-level 21.5-inch VA monitor.', 'pcs', '5900001234907', 78.00, 115.00, 15, 30, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(12, 'KEY-LOG-MK270', 'Logitech MK270 Wireless Keyboard & Mouse Combo', 3, 8, 'Logitech', 'Wireless keyboard and mouse combo, 2.4 GHz receiver.', 'pcs', '5900001234944', 22.00, 34.90, 30, 60, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(13, 'KEY-LOG-MXKS', 'Logitech MX Keys S Wireless Keyboard', 3, 8, 'Logitech', 'Advanced illuminated wireless keyboard.', 'pcs', '5900001234981', 82.00, 119.00, 8, 15, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(14, 'MOU-LOG-M185', 'Logitech M185 Wireless Mouse', 3, 8, 'Logitech', 'Compact wireless mouse with 12-month battery life.', 'pcs', '5900001235018', 9.50, 16.90, 40, 80, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(15, 'MOU-LOG-MX3S', 'Logitech MX Master 3S Mouse', 3, 8, 'Logitech', 'Ergonomic performance mouse, 8K DPI.', 'pcs', '5900001235055', 72.00, 99.00, 8, 15, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(16, 'KEY-MS-WK600', 'Microsoft Wired Keyboard 600', 3, 6, 'Microsoft', 'Full-size USB keyboard with media keys.', 'pcs', '5900001235092', 14.00, 22.50, 20, 40, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(17, 'HDS-JAB-EV240', 'Jabra Evolve2 40 USB Headset', 3, 3, 'Jabra', 'Professional UC headset with noise-cancelling mic.', 'pcs', '5900001235129', 68.00, 95.00, 10, 20, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(18, 'DOC-DEL-WD19S', 'Dell WD19S USB-C Docking Station', 3, 1, 'Dell', '130 W USB-C dock with dual display support.', 'pcs', '5900001235166', 155.00, 209.00, 6, 10, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(19, 'PRN-HP-M404DN', 'HP LaserJet Pro M404dn Printer', 4, 7, 'HP', 'Monochrome laser printer, duplex and network.', 'pcs', '5900001235203', 245.00, 319.00, 4, 6, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(20, 'PRN-CAN-MF455', 'Canon i-SENSYS MF455dw Multifunction', 4, 7, 'Canon', 'Mono laser MFP: print, copy, scan, fax.', 'pcs', '5900001235240', 390.00, 499.00, 3, 5, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(21, 'PRN-EPS-L3250', 'Epson EcoTank L3250 Ink Tank Printer', 4, 7, 'Epson', 'Wi-Fi colour ink tank multifunction printer.', 'pcs', '5900001235277', 165.00, 219.00, 5, 10, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(22, 'TON-HP-59A', 'HP 59A Black LaserJet Toner (CF259A)', 4, 7, 'HP', 'Original toner, approx. 3,000 pages.', 'pcs', '5900001235314', 88.00, 119.00, 15, 30, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(23, 'NET-CIS-C1000', 'Cisco Catalyst 1000 24-Port Gigabit Switch', 5, 5, 'Cisco', 'Managed 24x GbE switch with 4x SFP uplinks.', 'pcs', '5900001235351', 520.00, 689.00, 3, 5, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(24, 'NET-TPL-AX55', 'TP-Link Archer AX55 Wi-Fi 6 Router', 5, 5, 'TP-Link', 'Dual-band AX3000 Wi-Fi 6 router.', 'pcs', '5900001235388', 62.00, 89.00, 10, 20, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(25, 'NET-UBQ-U6L', 'Ubiquiti UniFi U6 Lite Access Point', 5, 5, 'Ubiquiti', 'Ceiling-mount Wi-Fi 6 access point, PoE.', 'pcs', '5900001235425', 95.00, 129.00, 8, 15, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(26, 'NET-CAT6-305', 'Cat6 UTP Network Cable 305m Box', 5, 5, 'Generic', '23 AWG solid copper Cat6 cable, 305 m pull box.', 'box', '5900001235462', 85.00, 119.00, 6, 12, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(27, 'OFF-A4-80G', 'A4 Copy Paper 80 g/m² (500 sheets)', 6, 4, 'Navigator', 'Premium white A4 paper, 500 sheets per ream.', 'ream', '5900001235499', 3.40, 5.20, 200, 400, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(28, 'OFF-PEN-BIC50', 'BIC Cristal Ballpoint Pens (box of 50)', 6, 4, 'BIC', 'Blue medium-point ballpoint pens.', 'box', '5900001235536', 6.80, 11.50, 30, 60, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(29, 'OFF-STP-HD', 'Heavy Duty Stapler (100 sheets)', 6, 4, 'Rapid', 'Metal heavy-duty stapler for up to 100 sheets.', 'pcs', '5900001235573', 11.00, 18.90, 15, 30, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00')),
(30, 'OFF-NTB-A5', 'A5 Ruled Notebook (pack of 5)', 6, 4, 'Oxford', 'A5 hardcover ruled notebooks, 96 sheets each.', 'pack', '5900001235610', 7.50, 12.90, 40, 80, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 90 DAY), '08:00:00'));

INSERT INTO stock_transfers (id, transfer_no, product_id, from_warehouse_id, to_warehouse_id, quantity, status, notes, user_id, created_at) VALUES
(1, 'TRF-000001', 5, 1, 2, 6, 'completed', 'Rebalance laptop stock for Durrës branch', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 45 DAY), '12:00:00')),
(2, 'TRF-000002', 12, 1, 2, 20, 'completed', 'Keyboard combos for Durrës office refresh', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 33 DAY), '10:10:00')),
(3, 'TRF-000003', 22, 2, 1, 4, 'completed', 'Toner urgently needed at main print room', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 20 DAY), '16:30:00')),
(4, 'TRF-000004', 11, 1, 2, 8, 'completed', 'Monitors for Durrës hot-desk area', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 10 DAY), '13:45:00'));

-- Opening stock count (inventory go-live)
INSERT INTO stock_movements (document_no, movement_type, product_id, warehouse_id, quantity, unit_cost, supplier_id, issued_to, reference_no, transfer_id, notes, user_id, created_at) VALUES
('OPN-000001', 'ADJUSTMENT', 1, 1, 14, 720.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:01:00')),
('OPN-000002', 'ADJUSTMENT', 1, 2, 6, 720.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:02:00')),
('OPN-000003', 'ADJUSTMENT', 2, 1, 9, 980.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:03:00')),
('OPN-000004', 'ADJUSTMENT', 2, 2, 3, 980.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:04:00')),
('OPN-000005', 'ADJUSTMENT', 3, 1, 10, 850.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:05:00')),
('OPN-000006', 'ADJUSTMENT', 3, 2, 4, 850.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:06:00')),
('OPN-000007', 'ADJUSTMENT', 4, 1, 5, 980.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:07:00')),
('OPN-000008', 'ADJUSTMENT', 4, 2, 2, 980.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:08:00')),
('OPN-000009', 'ADJUSTMENT', 5, 1, 18, 430.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:09:00')),
('OPN-000010', 'ADJUSTMENT', 5, 2, 10, 430.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:10:00')),
('OPN-000011', 'ADJUSTMENT', 6, 1, 8, 610.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:11:00')),
('OPN-000012', 'ADJUSTMENT', 6, 2, 3, 610.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:12:00')),
('OPN-000013', 'ADJUSTMENT', 7, 1, 25, 165.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:13:00')),
('OPN-000014', 'ADJUSTMENT', 7, 2, 12, 165.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:14:00')),
('OPN-000015', 'ADJUSTMENT', 8, 1, 9, 245.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:15:00')),
('OPN-000016', 'ADJUSTMENT', 8, 2, 4, 245.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:16:00')),
('OPN-000017', 'ADJUSTMENT', 9, 1, 7, 210.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:17:00')),
('OPN-000018', 'ADJUSTMENT', 9, 2, 3, 210.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:18:00')),
('OPN-000019', 'ADJUSTMENT', 10, 1, 16, 150.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:19:00')),
('OPN-000020', 'ADJUSTMENT', 10, 2, 8, 150.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:20:00')),
('OPN-000021', 'ADJUSTMENT', 11, 1, 30, 78.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:21:00')),
('OPN-000022', 'ADJUSTMENT', 11, 2, 14, 78.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:22:00')),
('OPN-000023', 'ADJUSTMENT', 12, 1, 60, 22.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:23:00')),
('OPN-000024', 'ADJUSTMENT', 12, 2, 35, 22.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:24:00')),
('OPN-000025', 'ADJUSTMENT', 13, 1, 9, 82.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:25:00')),
('OPN-000026', 'ADJUSTMENT', 13, 2, 3, 82.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:26:00')),
('OPN-000027', 'ADJUSTMENT', 14, 1, 90, 9.50, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:27:00')),
('OPN-000028', 'ADJUSTMENT', 14, 2, 50, 9.50, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:28:00')),
('OPN-000029', 'ADJUSTMENT', 15, 1, 12, 72.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:29:00')),
('OPN-000030', 'ADJUSTMENT', 15, 2, 5, 72.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:30:00')),
('OPN-000031', 'ADJUSTMENT', 16, 1, 35, 14.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:31:00')),
('OPN-000032', 'ADJUSTMENT', 16, 2, 20, 14.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:32:00')),
('OPN-000033', 'ADJUSTMENT', 17, 1, 15, 68.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:33:00')),
('OPN-000034', 'ADJUSTMENT', 17, 2, 6, 68.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:34:00')),
('OPN-000035', 'ADJUSTMENT', 18, 1, 7, 155.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:35:00')),
('OPN-000036', 'ADJUSTMENT', 18, 2, 2, 155.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:36:00')),
('OPN-000037', 'ADJUSTMENT', 19, 1, 6, 245.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:37:00')),
('OPN-000038', 'ADJUSTMENT', 19, 2, 2, 245.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:38:00')),
('OPN-000039', 'ADJUSTMENT', 20, 1, 4, 390.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:39:00')),
('OPN-000040', 'ADJUSTMENT', 20, 2, 1, 390.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:40:00')),
('OPN-000041', 'ADJUSTMENT', 21, 1, 8, 165.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:41:00')),
('OPN-000042', 'ADJUSTMENT', 21, 2, 4, 165.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:42:00')),
('OPN-000043', 'ADJUSTMENT', 22, 1, 24, 88.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:43:00')),
('OPN-000044', 'ADJUSTMENT', 22, 2, 10, 88.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:44:00')),
('OPN-000045', 'ADJUSTMENT', 23, 1, 4, 520.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:45:00')),
('OPN-000046', 'ADJUSTMENT', 23, 2, 1, 520.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:46:00')),
('OPN-000047', 'ADJUSTMENT', 24, 1, 18, 62.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:47:00')),
('OPN-000048', 'ADJUSTMENT', 24, 2, 9, 62.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:48:00')),
('OPN-000049', 'ADJUSTMENT', 25, 1, 12, 95.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:49:00')),
('OPN-000050', 'ADJUSTMENT', 25, 2, 6, 95.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:50:00')),
('OPN-000051', 'ADJUSTMENT', 26, 1, 9, 85.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:51:00')),
('OPN-000052', 'ADJUSTMENT', 26, 2, 4, 85.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:52:00')),
('OPN-000053', 'ADJUSTMENT', 27, 1, 380, 3.40, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:53:00')),
('OPN-000054', 'ADJUSTMENT', 27, 2, 160, 3.40, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:54:00')),
('OPN-000055', 'ADJUSTMENT', 28, 1, 45, 6.80, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:55:00')),
('OPN-000056', 'ADJUSTMENT', 28, 2, 25, 6.80, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:56:00')),
('OPN-000057', 'ADJUSTMENT', 29, 1, 22, 11.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:57:00')),
('OPN-000058', 'ADJUSTMENT', 29, 2, 10, 11.00, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:58:00')),
('OPN-000059', 'ADJUSTMENT', 30, 1, 70, 7.50, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:59:00')),
('OPN-000060', 'ADJUSTMENT', 30, 2, 35, 7.50, NULL, NULL, 'OPENING-COUNT', NULL, 'Opening stock count – demo warehouse go-live', @admin, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 75 DAY), '08:00:00'));

-- Stock receiving (goods received notes)
INSERT INTO stock_movements (document_no, movement_type, product_id, warehouse_id, quantity, unit_cost, supplier_id, issued_to, reference_no, transfer_id, notes, user_id, created_at) VALUES
('GRN-000001', 'RECEIPT', 1, 1, 10, 720.00, 1, NULL, 'PO-2026-0101', NULL, 'Quarterly laptop replenishment', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 60 DAY), '10:20:00')),
('GRN-000002', 'RECEIPT', 7, 1, 15, 165.00, 1, NULL, 'PO-2026-0102', NULL, NULL, @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 57 DAY), '11:05:00')),
('GRN-000003', 'RECEIPT', 12, 1, 40, 22.00, 8, NULL, 'PO-2026-0103', NULL, NULL, @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 54 DAY), '09:40:00')),
('GRN-000004', 'RECEIPT', 27, 1, 300, 3.40, 4, NULL, 'PO-2026-0104', NULL, 'Paper bulk order (pallet)', @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 50 DAY), '14:10:00')),
('GRN-000005', 'RECEIPT', 24, 2, 12, 62.00, 5, NULL, 'PO-2026-0105', NULL, NULL, @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 46 DAY), '10:55:00')),
('GRN-000006', 'RECEIPT', 5, 1, 15, 430.00, 3, NULL, 'PO-2026-0106', NULL, 'Delivered with invoice NP-88412', @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 42 DAY), '13:30:00')),
('GRN-000007', 'RECEIPT', 14, 2, 60, 9.50, 8, NULL, 'PO-2026-0107', NULL, NULL, @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 38 DAY), '09:15:00')),
('GRN-000008', 'RECEIPT', 19, 1, 4, 245.00, 7, NULL, 'PO-2026-0108', NULL, NULL, @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 34 DAY), '15:45:00')),
('GRN-000009', 'RECEIPT', 25, 1, 10, 95.00, 5, NULL, 'PO-2026-0109', NULL, 'Wi-Fi upgrade project stock', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 30 DAY), '11:25:00')),
('GRN-000010', 'RECEIPT', 2, 1, 6, 980.00, 6, NULL, 'PO-2026-0110', NULL, NULL, @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 26 DAY), '10:00:00')),
('GRN-000011', 'RECEIPT', 10, 2, 10, 150.00, 6, NULL, 'PO-2026-0111', NULL, NULL, @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 21 DAY), '12:40:00')),
('GRN-000012', 'RECEIPT', 28, 1, 40, 6.80, 4, NULL, 'PO-2026-0112', NULL, NULL, @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 17 DAY), '09:50:00')),
('GRN-000013', 'RECEIPT', 16, 2, 20, 14.00, 6, NULL, 'PO-2026-0113', NULL, NULL, @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 12 DAY), '14:35:00')),
('GRN-000014', 'RECEIPT', 3, 1, 8, 850.00, 1, NULL, 'PO-2026-0114', NULL, 'Partial delivery, 2 units back-ordered', @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 7 DAY), '10:15:00')),
('GRN-000015', 'RECEIPT', 30, 1, 50, 7.50, 4, NULL, 'PO-2026-0115', NULL, NULL, @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 3 DAY), '11:45:00'));

-- Stock issuing (goods issue notes)
INSERT INTO stock_movements (document_no, movement_type, product_id, warehouse_id, quantity, unit_cost, supplier_id, issued_to, reference_no, transfer_id, notes, user_id, created_at) VALUES
('GIN-000001', 'ISSUE', 1, 1, -12, 720.00, NULL, 'IT Department – New hire onboarding', 'REQ-2026-0201', NULL, NULL, @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 55 DAY), '15:20:00')),
('GIN-000002', 'ISSUE', 27, 1, -520, 3.40, NULL, 'Administration Office', 'REQ-2026-0202', NULL, 'Monthly paper distribution, all floors', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 48 DAY), '10:30:00')),
('GIN-000003', 'ISSUE', 18, 1, -7, 155.00, NULL, 'Finance Department', 'REQ-2026-0203', NULL, NULL, @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 44 DAY), '13:15:00')),
('GIN-000004', 'ISSUE', 22, 1, -20, 88.00, NULL, 'Print Room', 'REQ-2026-0204', NULL, NULL, @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 40 DAY), '11:00:00')),
('GIN-000005', 'ISSUE', 13, 1, -7, 82.00, NULL, 'Marketing Team', 'REQ-2026-0205', NULL, NULL, @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 36 DAY), '16:05:00')),
('GIN-000006', 'ISSUE', 7, 1, -22, 165.00, NULL, 'Client: Adriatic Logistics sh.p.k.', 'SO-2026-0311', NULL, 'Office fit-out order', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 31 DAY), '09:35:00')),
('GIN-000007', 'ISSUE', 23, 1, -3, 520.00, NULL, 'Client: Vala Consulting', 'SO-2026-0312', NULL, 'Network installation project', @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 27 DAY), '14:50:00')),
('GIN-000008', 'ISSUE', 20, 1, -3, 390.00, NULL, 'Legal Department', 'REQ-2026-0206', NULL, NULL, @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 22 DAY), '10:40:00')),
('GIN-000009', 'ISSUE', 14, 1, -55, 9.50, NULL, 'Call Center Expansion', 'REQ-2026-0207', NULL, NULL, @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 18 DAY), '15:10:00')),
('GIN-000010', 'ISSUE', 4, 1, -4, 980.00, NULL, 'Design Studio', 'REQ-2026-0208', NULL, NULL, @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 13 DAY), '11:20:00')),
('GIN-000011', 'ISSUE', 27, 2, -130, 3.40, NULL, 'Durrës Branch Office', 'REQ-2026-0209', NULL, NULL, @staff, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 9 DAY), '09:55:00')),
('GIN-000012', 'ISSUE', 18, 2, -2, 155.00, NULL, 'Executive Office', 'REQ-2026-0210', NULL, 'Urgent – replacement docks', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 5 DAY), '14:25:00'));

-- Warehouse transfers (one OUT + one IN movement per transfer)
INSERT INTO stock_movements (document_no, movement_type, product_id, warehouse_id, quantity, unit_cost, supplier_id, issued_to, reference_no, transfer_id, notes, user_id, created_at) VALUES
('TRF-000001', 'TRANSFER_OUT', 5, 1, -6, 430.00, NULL, NULL, NULL, 1, 'Rebalance laptop stock for Durrës branch', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 45 DAY), '12:00:00')),
('TRF-000001', 'TRANSFER_IN', 5, 2, 6, 430.00, NULL, NULL, NULL, 1, 'Rebalance laptop stock for Durrës branch', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 45 DAY), '12:00:00')),
('TRF-000002', 'TRANSFER_OUT', 12, 1, -20, 22.00, NULL, NULL, NULL, 2, 'Keyboard combos for Durrës office refresh', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 33 DAY), '10:10:00')),
('TRF-000002', 'TRANSFER_IN', 12, 2, 20, 22.00, NULL, NULL, NULL, 2, 'Keyboard combos for Durrës office refresh', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 33 DAY), '10:10:00')),
('TRF-000003', 'TRANSFER_OUT', 22, 2, -4, 88.00, NULL, NULL, NULL, 3, 'Toner urgently needed at main print room', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 20 DAY), '16:30:00')),
('TRF-000003', 'TRANSFER_IN', 22, 1, 4, 88.00, NULL, NULL, NULL, 3, 'Toner urgently needed at main print room', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 20 DAY), '16:30:00')),
('TRF-000004', 'TRANSFER_OUT', 11, 1, -8, 78.00, NULL, NULL, NULL, 4, 'Monitors for Durrës hot-desk area', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 10 DAY), '13:45:00')),
('TRF-000004', 'TRANSFER_IN', 11, 2, 8, 78.00, NULL, NULL, NULL, 4, 'Monitors for Durrës hot-desk area', @manager, TIMESTAMP(DATE_SUB(CURDATE(), INTERVAL 10 DAY), '13:45:00'));

-- Running balance per product/warehouse (ledger order)
UPDATE stock_movements m JOIN (SELECT id, SUM(quantity) OVER (PARTITION BY product_id, warehouse_id ORDER BY created_at, id) AS bal FROM stock_movements) x ON x.id = m.id SET m.balance_after = x.bal;

-- Current stock = sum of the ledger (guarantees consistency with the history)
INSERT INTO warehouse_stock (warehouse_id, product_id, quantity, bin_location)
SELECT m.warehouse_id, m.product_id, SUM(m.quantity),
       CONCAT(CHAR(64 + p.category_id), '-', LPAD(m.warehouse_id, 2, '0'), '-', LPAD(m.product_id, 3, '0'))
FROM stock_movements m JOIN products p ON p.id = m.product_id
GROUP BY m.warehouse_id, m.product_id, p.category_id;

-- Low-stock / out-of-stock notifications for admins and managers
INSERT INTO notifications (user_id, type, title, message, product_id, is_read, created_at)
SELECT u.id,
       IF(t.qty = 0, 'out_of_stock', 'low_stock'),
       IF(t.qty = 0, CONCAT('Out of stock: ', t.name), CONCAT('Low stock: ', t.name)),
       CONCAT(t.sku, ' has ', t.qty, ' units left (minimum ', t.min_stock, '). Suggested reorder: ', t.reorder_qty, ' units.'),
       t.id, 0, NOW() - INTERVAL (t.id * 7) MINUTE
FROM (SELECT p.id, p.sku, p.name, p.min_stock, p.reorder_qty, COALESCE(SUM(ws.quantity), 0) AS qty
      FROM products p LEFT JOIN warehouse_stock ws ON ws.product_id = p.id
      GROUP BY p.id, p.sku, p.name, p.min_stock, p.reorder_qty) t
JOIN users u ON u.role IN ('admin', 'manager') AND u.is_active = 1
WHERE t.qty <= t.min_stock;

INSERT INTO notifications (user_id, type, title, message, is_read, created_at)
SELECT id, 'system', 'Welcome to StockWise Demo Warehouse', 'Demo data loaded: 30 products, 6 categories, 8 suppliers and 2 warehouses.', 1, NOW() - INTERVAL 1 DAY FROM users WHERE is_active = 1;
