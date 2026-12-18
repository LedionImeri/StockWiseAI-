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
