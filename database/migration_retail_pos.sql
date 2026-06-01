-- =============================================================================
-- ServisKu - Migration: POS Retail Tables
-- Date: 2026-04-10
-- =============================================================================

CREATE TABLE IF NOT EXISTS sales_transactions (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    sale_number     TEXT NOT NULL UNIQUE,
    sale_type       TEXT NOT NULL DEFAULT 'retail',
    customer_id     INTEGER,
    service_id      INTEGER,
    status          TEXT NOT NULL DEFAULT 'draft',
    subtotal        REAL NOT NULL DEFAULT 0,
    discount        REAL NOT NULL DEFAULT 0,
    tax             REAL NOT NULL DEFAULT 0,
    grand_total     REAL NOT NULL DEFAULT 0,
    paid_total      REAL NOT NULL DEFAULT 0,
    change_amount   REAL NOT NULL DEFAULT 0,
    payment_status  TEXT NOT NULL DEFAULT 'belum_bayar',
    payment_method  TEXT,
    notes           TEXT,
    cashier_id      INTEGER NOT NULL,
    paid_at         TEXT,
    voided_at       TEXT,
    created_at      TEXT DEFAULT (datetime('now','localtime')),
    updated_at      TEXT DEFAULT (datetime('now','localtime')),
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    FOREIGN KEY (service_id) REFERENCES services(id),
    FOREIGN KEY (cashier_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS sales_items (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    sale_id             INTEGER NOT NULL,
    inventory_id        INTEGER,
    item_type           TEXT NOT NULL DEFAULT 'inventory',
    item_name           TEXT NOT NULL,
    sku_snapshot        TEXT,
    category_snapshot   TEXT,
    unit                TEXT NOT NULL DEFAULT 'pcs',
    quantity            INTEGER NOT NULL DEFAULT 1,
    buy_price           REAL NOT NULL DEFAULT 0,
    sell_price          REAL NOT NULL DEFAULT 0,
    discount            REAL NOT NULL DEFAULT 0,
    line_total          REAL NOT NULL DEFAULT 0,
    serial_number       TEXT,
    is_service_fee      INTEGER NOT NULL DEFAULT 0,
    notes               TEXT,
    created_at          TEXT DEFAULT (datetime('now','localtime')),
    updated_at          TEXT DEFAULT (datetime('now','localtime')),
    FOREIGN KEY (sale_id) REFERENCES sales_transactions(id) ON DELETE CASCADE,
    FOREIGN KEY (inventory_id) REFERENCES inventory(id)
);

CREATE TABLE IF NOT EXISTS sales_payments (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    sale_id         INTEGER NOT NULL,
    method          TEXT NOT NULL,
    amount          REAL NOT NULL,
    reference_no    TEXT,
    notes           TEXT,
    received_by     INTEGER NOT NULL,
    paid_at         TEXT DEFAULT (datetime('now','localtime')),
    created_at      TEXT DEFAULT (datetime('now','localtime')),
    updated_at      TEXT DEFAULT (datetime('now','localtime')),
    FOREIGN KEY (sale_id) REFERENCES sales_transactions(id) ON DELETE CASCADE,
    FOREIGN KEY (received_by) REFERENCES users(id)
);

CREATE INDEX IF NOT EXISTS idx_sales_transactions_created_at ON sales_transactions(created_at);
CREATE INDEX IF NOT EXISTS idx_sales_transactions_customer_id ON sales_transactions(customer_id);
CREATE INDEX IF NOT EXISTS idx_sales_transactions_service_id ON sales_transactions(service_id);
CREATE INDEX IF NOT EXISTS idx_sales_items_sale_id ON sales_items(sale_id);
CREATE INDEX IF NOT EXISTS idx_sales_items_inventory_id ON sales_items(inventory_id);
CREATE INDEX IF NOT EXISTS idx_sales_payments_sale_id ON sales_payments(sale_id);
