<?php
// =============================================================================
// ServisKu - Database Connection & Schema (SQLite 3 via PDO)
// =============================================================================

require_once __DIR__ . '/config.php';

// Nomor lokal Indonesia disimpan dalam bentuk internasional tanpa tanda tambah.
function customerPhone(string $value, bool $partial=false): string {
    if (!preg_match('/^[+0-9 ().-]+$/D',trim($value))) return '';
    $digits=preg_replace('/[^0-9]/','',$value);
    if ($digits==='') return '';
    if (str_starts_with($digits,'00')) $digits=substr($digits,2);
    elseif (str_starts_with($digits,'0')) $digits=WA_COUNTRY_CODE.substr($digits,1);
    elseif (!str_starts_with($digits,WA_COUNTRY_CODE) && !str_starts_with(trim($value),'+')) $digits=WA_COUNTRY_CODE.$digits;
    return $partial || preg_match('/^[1-9][0-9]{8,14}$/D',$digits) ? $digits : '';
}

/**
 * Singleton PDO connection ke SQLite
 */
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO('sqlite:' . DB_PATH);
            $pdo->setAttribute(PDO::ATTR_ERRMODE,            PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA synchronous  = NORMAL');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            // Hanya instalasi kosong menerima migrasi versi baru secara otomatis.
            // Basis lama memakai tools/servisku/migrate.php setelah uji pemulihan.
            $fresh = !$pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' LIMIT 1")->fetchColumn();
            db_init($pdo);
            db_migrate($pdo);
            $pdo->sqliteCreateFunction('normalized_phone',static fn($value)=>customerPhone((string)$value),1);
            $pdo->exec("CREATE TEMP VIEW customer_directory AS SELECT c.id,c.name,c.phone,c.email,c.address,c.notes,
                c.created_at,c.updated_at,normalized_phone(c.phone) AS phone_key,
                (SELECT COUNT(*) FROM services s WHERE s.customer_id=c.id AND s.deleted_at IS NULL) AS total_services
                FROM customers c");
            if ($fresh) {
                require_once __DIR__ . '/schema-migrations.php';
                ServisKuSchema::apply($pdo);
            }
        } catch (PDOException $e) {
            if (APP_DEBUG) {
                die('<pre style="color:red">DB Error: ' . $e->getMessage() . '</pre>');
            }
            die('Koneksi database gagal. Hubungi administrator.');
        }
    }
    return $pdo;
}

// ── Helper Functions ──────────────────────────────────────────────────────────

/** Jalankan query dan kembalikan semua baris */
function db_query(string $sql, array $params = []): array {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Jalankan query dan kembalikan satu baris */
function db_one(string $sql, array $params = []): ?array {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Insert dan kembalikan ID terakhir */
function db_insert(string $table, array $data): int {
    $cols   = implode(', ', array_keys($data));
    $places = implode(', ', array_fill(0, count($data), '?'));
    $stmt   = db()->prepare("INSERT INTO {$table} ({$cols}) VALUES ({$places})");
    $stmt->execute(array_values($data));
    return (int) db()->lastInsertId();
}

/** Update baris berdasarkan kondisi */
function db_update(string $table, array $data, string $where, array $whereParams = []): int {
    // Tabel yang memiliki kolom updated_at
    static $tablesWithUpdatedAt = [
        'users', 'customers', 'inventory', 'services', 'settings',
        'sales_transactions', 'sales_items', 'sales_payments', 'serial_numbers',
        'wa_templates', 'suppliers', 'purchase_orders',
    ];

    $sets = implode(', ', array_map(fn($k) => "{$k} = ?", array_keys($data)));
    if (in_array($table, $tablesWithUpdatedAt, true)) {
        $sets .= ", updated_at = datetime('now','localtime')";
    }
    $stmt = db()->prepare("UPDATE {$table} SET {$sets} WHERE {$where}");
    $stmt->execute([...array_values($data), ...$whereParams]);
    return $stmt->rowCount();
}

/** Delete baris */
function db_delete(string $table, string $where, array $params = []): int {
    $stmt = db()->prepare("DELETE FROM {$table} WHERE {$where}");
    $stmt->execute($params);
    return $stmt->rowCount();
}

/** Jalankan query tanpa return value */
function db_exec(string $sql, array $params = []): int {
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

/** Ambil nilai setting dari tabel settings */
function get_setting(string $key, string $default = ''): string {
    $row = db_one("SELECT value FROM settings WHERE key = ?", [$key]);
    return $row ? $row['value'] : $default;
}

/** Update / simpan nilai setting */
function set_setting(string $key, string $value): void {
    $stmt = db()->prepare(
        "INSERT INTO settings (key, value, updated_at) VALUES (?, ?, datetime('now','localtime'))
         ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at"
    );
    $stmt->execute([$key, $value]);
}

// ── Schema Initialization ─────────────────────────────────────────────────────

function db_init(PDO $pdo): void {
    // Cek apakah sudah diinisialisasi
    $res = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")->fetch();
    if ($res) return; // Schema sudah ada

    $pdo->exec("BEGIN TRANSACTION");

    // ── Tabel users ──────────────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        username    TEXT NOT NULL UNIQUE,
        password    TEXT NOT NULL,
        full_name   TEXT NOT NULL,
        role        TEXT NOT NULL DEFAULT 'teknisi',
        phone       TEXT,
        is_active   INTEGER NOT NULL DEFAULT 1,
        created_at  TEXT DEFAULT (datetime('now','localtime')),
        updated_at  TEXT DEFAULT (datetime('now','localtime'))
    )");

    // ── Tabel customers ──────────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS customers (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        name            TEXT NOT NULL,
        phone           TEXT NOT NULL,
        email           TEXT,
        address         TEXT,
        notes           TEXT,
        total_services  INTEGER DEFAULT 0,
        created_at      TEXT DEFAULT (datetime('now','localtime')),
        updated_at      TEXT DEFAULT (datetime('now','localtime'))
    )");

    // ── Tabel inventory ──────────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS inventory (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        sku         TEXT UNIQUE,
        name        TEXT NOT NULL,
        category    TEXT,
        brand       TEXT,
        cost_price  REAL NOT NULL DEFAULT 0,
        sell_price  REAL NOT NULL DEFAULT 0,
        stock       INTEGER NOT NULL DEFAULT 0,
        min_stock   INTEGER NOT NULL DEFAULT 2,
        location    TEXT,
        notes       TEXT,
        is_active   INTEGER NOT NULL DEFAULT 1,
        created_at  TEXT DEFAULT (datetime('now','localtime')),
        updated_at  TEXT DEFAULT (datetime('now','localtime'))
    )");

    // ── Tabel inventory_logs ─────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS inventory_logs (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        inventory_id    INTEGER NOT NULL,
        type            TEXT NOT NULL,
        quantity        INTEGER NOT NULL,
        cost_price      REAL,
        reference       TEXT,
        notes           TEXT,
        user_id         INTEGER NOT NULL,
        created_at      TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (inventory_id) REFERENCES inventory(id),
        FOREIGN KEY (user_id) REFERENCES users(id)
    )");

    // ── Tabel services ───────────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS services (
        id                  INTEGER PRIMARY KEY AUTOINCREMENT,
        service_number      TEXT NOT NULL UNIQUE,
        customer_id         INTEGER NOT NULL,
        device_type         TEXT NOT NULL,
        device_brand        TEXT,
        device_model        TEXT,
        serial_number       TEXT,
        device_password     TEXT,
        complaint           TEXT NOT NULL,
        initial_diagnosis   TEXT,
        checklist_condition TEXT,
        photos              TEXT,
        signature           TEXT,
        tc_agreed           INTEGER DEFAULT 0,
        tc_agreed_at        TEXT,
        status              TEXT NOT NULL DEFAULT 'antrian',
        priority            TEXT DEFAULT 'normal',
        technician_id       INTEGER,
        estimated_cost      REAL DEFAULT 0,
        service_fee         REAL DEFAULT 0,
        total_parts_cost    REAL DEFAULT 0,
        total_parts_modal   REAL DEFAULT 0,
        discount            REAL DEFAULT 0,
        total_bill          REAL DEFAULT 0,
        payment_status      TEXT DEFAULT 'belum_bayar',
        payment_method      TEXT,
        payment_receipt_photo TEXT,
        payment_receipt_method TEXT,
        dp_amount           REAL DEFAULT 0,
        paid_amount         REAL DEFAULT 0,
        paid_at             TEXT,
        warranty_days       INTEGER DEFAULT 30,
        warranty_until      TEXT,
        warranty_notes      TEXT,
        qr_code_path        TEXT,
        received_by         INTEGER,
        completed_at        TEXT,
        picked_up_at        TEXT,
        created_at          TEXT DEFAULT (datetime('now','localtime')),
        updated_at          TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (customer_id)   REFERENCES customers(id),
        FOREIGN KEY (technician_id) REFERENCES users(id),
        FOREIGN KEY (received_by)   REFERENCES users(id)
    )");

    // ── Tabel service_details ────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS service_details (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        service_id      INTEGER NOT NULL,
        inventory_id    INTEGER NOT NULL,
        quantity        INTEGER NOT NULL DEFAULT 1,
        used_sn         TEXT,
        cost_price      REAL NOT NULL,
        sell_price      REAL NOT NULL,
        notes           TEXT,
        installed_by    INTEGER,
        installed_at    TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (service_id)    REFERENCES services(id),
        FOREIGN KEY (inventory_id)  REFERENCES inventory(id),
        FOREIGN KEY (installed_by)  REFERENCES users(id)
    )");

    // ── Tabel service_logs ───────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS service_logs (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        service_id  INTEGER NOT NULL,
        type        TEXT NOT NULL,
        old_value   TEXT,
        new_value   TEXT,
        message     TEXT,
        user_id     INTEGER NOT NULL,
        created_at  TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (service_id) REFERENCES services(id),
        FOREIGN KEY (user_id)    REFERENCES users(id)
    )");

    // ── Tabel finance_logs ───────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS finance_logs (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        type            TEXT NOT NULL,
        description     TEXT NOT NULL,
        amount          REAL NOT NULL,
        period          TEXT,
        receipt_photo   TEXT,
        user_id         INTEGER NOT NULL,
        created_at      TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (user_id) REFERENCES users(id)
    )");

    // ── Tabel wa_templates ───────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS wa_templates (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        trigger_event   TEXT NOT NULL UNIQUE,
        template        TEXT NOT NULL,
        is_active       INTEGER DEFAULT 1,
        updated_at      TEXT DEFAULT (datetime('now','localtime'))
    )");

    // ── Tabel audit_logs ─────────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS audit_logs (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id     INTEGER NOT NULL,
        action      TEXT NOT NULL,
        table_name  TEXT,
        record_id   INTEGER,
        old_data    TEXT,
        new_data    TEXT,
        ip_address  TEXT,
        user_agent  TEXT,
        created_at  TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (user_id) REFERENCES users(id)
    )");

    // ── Tabel settings ───────────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        key         TEXT PRIMARY KEY,
        value       TEXT,
        description TEXT,
        updated_at  TEXT DEFAULT (datetime('now','localtime'))
    )");

    // ── Tabel checklist_templates ────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS checklist_templates (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        device_type TEXT NOT NULL,
        item_name   TEXT NOT NULL,
        sort_order  INTEGER DEFAULT 0,
        is_active   INTEGER DEFAULT 1
    )");

    $pdo->exec("COMMIT");

    // ── Seed Data Default ─────────────────────────────────────────────────────
    db_seed($pdo);
}

/**
 * Migrasi schema — tambahkan kolom/tabel baru ke database yang sudah ada.
 * Aman dijalankan berulang kali (menggunakan ALTER TABLE yang di-catch jika gagal).
 */
function db_migrate(PDO $pdo): void {
    // Helper: coba ALTER TABLE, abaikan jika kolom sudah ada
    $addCol = function(string $table, string $col, string $def) use ($pdo) {
        try { $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$col} {$def}"); } catch (PDOException $e) {}
    };

    // ── inventory: kolom baru ─────────────────────────────────────────────────
    $addCol('inventory', 'unit',       "TEXT NOT NULL DEFAULT 'pcs'");
    $addCol('inventory', 'buy_price',  "REAL NOT NULL DEFAULT 0");
    $addCol('inventory', 'has_serial', "INTEGER NOT NULL DEFAULT 0");
    // Rename cost_price → buy_price sudah ditangani via buy_price alias

    // ── service_details: kolom baru ───────────────────────────────────────────
    $addCol('service_details', 'buy_price', "REAL NOT NULL DEFAULT 0");

    // ── services: bukti pembayaran lintas device ──────────────────────────────
    $addCol('services', 'payment_receipt_photo', "TEXT");
    $addCol('services', 'payment_receipt_method', "TEXT");

    // ── services: soft delete ─────────────────────────────────────────────────
    $addCol('services', 'deleted_at', "TEXT");
    $addCol('services', 'deleted_by', "INTEGER");

    // ── users: force password change ──────────────────────────────────────────
    $addCol('users', 'must_change_password', "INTEGER NOT NULL DEFAULT 0");

    // ── services: optimistic locking ──────────────────────────────────────────
    $addCol('services', 'version', "INTEGER NOT NULL DEFAULT 1");

    // ── Tabel notifications (notifikasi internal) ─────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id     INTEGER NOT NULL,
        type        TEXT NOT NULL,
        title       TEXT NOT NULL,
        message     TEXT,
        link        TEXT,
        is_read     INTEGER NOT NULL DEFAULT 0,
        created_at  TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (user_id) REFERENCES users(id)
    )");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_notifications_user_read ON notifications(user_id, is_read)");

    // ── Tabel suppliers (manajemen supplier) ──────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS suppliers (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        name        TEXT NOT NULL,
        contact_person TEXT,
        phone       TEXT,
        email       TEXT,
        address     TEXT,
        notes       TEXT,
        is_active   INTEGER NOT NULL DEFAULT 1,
        created_at  TEXT DEFAULT (datetime('now','localtime')),
        updated_at  TEXT DEFAULT (datetime('now','localtime'))
    )");

    // ── Tabel purchase_orders (PO ke supplier) ────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS purchase_orders (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        po_number       TEXT NOT NULL UNIQUE,
        supplier_id     INTEGER NOT NULL,
        status          TEXT NOT NULL DEFAULT 'draft',
        order_date      TEXT DEFAULT (datetime('now','localtime')),
        expected_date   TEXT,
        received_date   TEXT,
        subtotal        REAL NOT NULL DEFAULT 0,
        shipping_cost   REAL NOT NULL DEFAULT 0,
        total           REAL NOT NULL DEFAULT 0,
        notes           TEXT,
        created_by      INTEGER NOT NULL,
        created_at      TEXT DEFAULT (datetime('now','localtime')),
        updated_at      TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
        FOREIGN KEY (created_by) REFERENCES users(id)
    )");

    // ── Tabel purchase_order_items (detail item PO) ───────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS purchase_order_items (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        po_id           INTEGER NOT NULL,
        inventory_id    INTEGER,
        item_name       TEXT NOT NULL,
        quantity        INTEGER NOT NULL DEFAULT 1,
        unit_price      REAL NOT NULL DEFAULT 0,
        received_qty    INTEGER NOT NULL DEFAULT 0,
        line_total      REAL NOT NULL DEFAULT 0,
        notes           TEXT,
        created_at      TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
        FOREIGN KEY (inventory_id) REFERENCES inventory(id)
    )");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_po_items_po_id ON purchase_order_items(po_id)");

    // ── Tabel communication_logs (riwayat komunikasi pelanggan) ───────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS communication_logs (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        customer_id     INTEGER NOT NULL,
        service_id      INTEGER,
        channel         TEXT NOT NULL DEFAULT 'whatsapp',
        direction       TEXT NOT NULL DEFAULT 'outgoing',
        type            TEXT NOT NULL,
        message         TEXT,
        status          TEXT DEFAULT 'sent',
        user_id         INTEGER NOT NULL,
        created_at      TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (customer_id) REFERENCES customers(id),
        FOREIGN KEY (service_id) REFERENCES services(id),
        FOREIGN KEY (user_id) REFERENCES users(id)
    )");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_comm_logs_customer ON communication_logs(customer_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_comm_logs_service ON communication_logs(service_id)");

    // ── Tabel stock_transactions (baru) ───────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS stock_transactions (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        inventory_id    INTEGER NOT NULL,
        type            TEXT NOT NULL,
        quantity        INTEGER NOT NULL,
        stock_before    INTEGER NOT NULL DEFAULT 0,
        stock_after     INTEGER NOT NULL DEFAULT 0,
        reference_type  TEXT,
        reference_id    INTEGER,
        unit_price      REAL DEFAULT 0,
        notes           TEXT,
        user_id         INTEGER NOT NULL,
        created_at      TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (inventory_id) REFERENCES inventory(id),
        FOREIGN KEY (user_id) REFERENCES users(id)
    )");

    // ── Tabel serial_numbers (baru) ───────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS serial_numbers (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        inventory_id    INTEGER NOT NULL,
        serial_number   TEXT NOT NULL,
        status          TEXT NOT NULL DEFAULT 'tersedia',
        sold_service_id INTEGER,
        sold_at         TEXT,
        notes           TEXT,
        created_at      TEXT DEFAULT (datetime('now','localtime')),
        updated_at      TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (inventory_id) REFERENCES inventory(id)
    )");

    // ── Tabel sales_transactions (POS retail + servis) ───────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS sales_transactions (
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
    )");

    // ── Tabel sales_items (detail item penjualan) ────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS sales_items (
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
    )");

    // ── Tabel sales_payments (riwayat pembayaran per transaksi) ─────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS sales_payments (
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
    )");

    // ── Indexes untuk performa POS ───────────────────────────────────────────
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sales_transactions_created_at ON sales_transactions(created_at)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sales_transactions_customer_id ON sales_transactions(customer_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sales_transactions_service_id ON sales_transactions(service_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sales_items_sale_id ON sales_items(sale_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sales_items_inventory_id ON sales_items(inventory_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sales_payments_sale_id ON sales_payments(sale_id)");

    // ── Indexes untuk performa query umum (BUG 22 fix) ───────────────────────
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_services_status ON services(status)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_services_payment_status ON services(payment_status)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_services_customer_id ON services(customer_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_services_deleted_at ON services(deleted_at)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_services_paid_at ON services(paid_at)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_service_details_service_id ON service_details(service_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_service_details_inventory_id ON service_details(inventory_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_stock_transactions_ref ON stock_transactions(reference_type, reference_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_stock_transactions_inventory ON stock_transactions(inventory_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_inventory_is_active ON inventory(is_active)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_service_logs_service_id ON service_logs(service_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_finance_logs_period ON finance_logs(created_at)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_comm_logs_customer ON communication_logs(customer_id)");

    // ── Tabel wa_sessions (WhatsApp Web Client session tracking) ─────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS wa_sessions (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        account_phone   TEXT,
        account_name    TEXT,
        profile_pic_url TEXT,
        state           TEXT NOT NULL DEFAULT 'disconnected',
        state_changed_at TEXT DEFAULT (datetime('now','localtime')),
        started_by      INTEGER NOT NULL,
        started_at      TEXT DEFAULT (datetime('now','localtime')),
        disconnected_at TEXT,
        FOREIGN KEY (started_by) REFERENCES users(id)
    )");

    // ── Tabel wa_risk_acknowledgments (disclaimer acceptance) ─────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS wa_risk_acknowledgments (
        id              INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id         INTEGER NOT NULL,
        disclaimer_version TEXT NOT NULL DEFAULT '1.0',
        accepted_at     TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (user_id) REFERENCES users(id)
    )");

    // ── Tabel wa_message_queue (outbound message queue) ───────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS wa_message_queue (
        id                  INTEGER PRIMARY KEY AUTOINCREMENT,
        client_message_id   TEXT NOT NULL UNIQUE,
        phone               TEXT NOT NULL,
        message_type        TEXT NOT NULL DEFAULT 'text',
        body                TEXT,
        media_path          TEXT,
        mime_type           TEXT,
        caption             TEXT,
        status              TEXT NOT NULL DEFAULT 'pending',
        wa_message_id       TEXT,
        failure_reason      TEXT,
        retry_count         INTEGER NOT NULL DEFAULT 0,
        max_retries         INTEGER NOT NULL DEFAULT 3,
        trigger_event       TEXT,
        customer_id         INTEGER,
        service_id          INTEGER,
        created_by          INTEGER,
        created_at          TEXT DEFAULT (datetime('now','localtime')),
        sent_at             TEXT,
        updated_at          TEXT DEFAULT (datetime('now','localtime')),
        FOREIGN KEY (customer_id) REFERENCES customers(id),
        FOREIGN KEY (service_id) REFERENCES services(id),
        FOREIGN KEY (created_by) REFERENCES users(id)
    )");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_wa_mq_status ON wa_message_queue(status)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_wa_mq_client_id ON wa_message_queue(client_message_id)");

    // ── communication_logs: kolom baru untuk WA integration ───────────────────
    $addCol('communication_logs', 'wa_message_id',  "TEXT");
    $addCol('communication_logs', 'chat_id',        "TEXT");
    $addCol('communication_logs', 'from_phone',     "TEXT");
    $addCol('communication_logs', 'media_path',     "TEXT");
    $addCol('communication_logs', 'failure_reason', "TEXT");
    $addCol('communication_logs', 'received_at',    "TEXT");

    // ── WA Gateway settings (untuk database yang sudah ada) ───────────────────
    $waSettings = [
        ['wa_gateway_enabled',  '0',                     'Aktifkan mode WhatsApp Gateway aktif (1=aktif, 0=fallback wa.me)'],
        ['wa_gateway_url',      'http://127.0.0.1:3001', 'Base URL WA Gateway service'],
        ['wa_gateway_token',    '',                      'Token autentikasi untuk WA Gateway API'],
        ['wa_auto_send',        '0',                     'Kirim pesan WA otomatis saat trigger event (1=ya, 0=tidak)'],
        ['wa_rate_limit_ms',    '3000',                  'Jeda minimum antar pesan WA (milidetik)'],
        ['wa_queue_max_size',   '1000',                  'Maksimum antrian pesan WA'],
    ];
    $stmtWaSettings = $pdo->prepare("INSERT OR IGNORE INTO settings (key, value, description) VALUES (?, ?, ?)");
    foreach ($waSettings as $s) $stmtWaSettings->execute($s);
}


function db_seed(PDO $pdo): void {
    $pdo->exec("BEGIN TRANSACTION");

    // Admin user default
    $pdo->exec("INSERT OR IGNORE INTO users (username, password, full_name, role) VALUES
        ('admin', '" . password_hash('admin123', PASSWORD_DEFAULT) . "', 'Administrator', 'admin')
    ");

    // Settings default
    $settings = [
        ['shop_name',                  'ServisKu',                    'Nama bengkel/toko'],
        ['shop_address',               'Jl. Servis No. 1, Kota Anda', 'Alamat toko'],
        ['shop_phone',                 '08123456789',                  'Nomor telepon toko'],
        ['default_warranty_days',      '30',                           'Masa garansi default (hari)'],
        ['abandoned_days',             '90',                           'Hari sebelum barang dianggap ditinggalkan'],
        ['maintenance_reminder_days',  '180',                          'Hari sebelum kirim reminder maintenance'],
        ['tc_text',
         "1. Toko TIDAK bertanggung jawab atas kehilangan data yang tersimpan di perangkat.\n2. Ada risiko kerusakan lebih lanjut jika kondisi komponen sudah rapuh sebelum servis.\n3. Perangkat yang tidak diambil dalam 90 hari akan menjadi milik toko atau dibuang.\n4. Garansi berlaku sesuai yang tertera di nota.",
         'Teks Syarat & Ketentuan'],
        // WA Gateway settings
        ['wa_gateway_enabled',         '0',                            'Aktifkan mode WhatsApp Gateway aktif (1=aktif, 0=fallback wa.me)'],
        ['wa_gateway_url',             'http://127.0.0.1:3001',        'Base URL WA Gateway service'],
        ['wa_gateway_token',           '',                             'Token autentikasi untuk WA Gateway API'],
        ['wa_auto_send',               '0',                            'Kirim pesan WA otomatis saat trigger event (1=ya, 0=tidak)'],
        ['wa_rate_limit_ms',           '3000',                         'Jeda minimum antar pesan WA (milidetik)'],
        ['wa_queue_max_size',          '1000',                         'Maksimum antrian pesan WA'],
    ];
    $stmtS = $pdo->prepare("INSERT OR IGNORE INTO settings (key, value, description) VALUES (?, ?, ?)");
    foreach ($settings as $s) $stmtS->execute($s);

    // WA Template defaults
    $templates = [
        ['status_antrian',        "Halo *{nama}* 👋\n\nKami konfirmasi perangkat *{unit}* Anda sudah kami terima.\n📋 No. Servis: *{no_servis}*\n📌 Status: *Dalam Antrian*\n\nKami akan segera memprosesnya. Terima kasih telah mempercayakan servis ke *{toko}* 🙏"],
        ['status_dicek',          "Halo *{nama}* 👋\n\n✅ Perangkat *{unit}* Anda sedang dalam proses pengecekan.\n📋 No. Servis: *{no_servis}*\n\nKami akan segera menginformasikan hasil diagnosa. Salam, *{toko}*"],
        ['status_menunggu_part',  "Halo *{nama}* 👋\n\n⏳ Pengerjaan *{unit}* Anda (No: *{no_servis}*) sedang menunggu ketersediaan spare part.\n\nKami akan segera menginformasikan jika part sudah tersedia. Terima kasih atas kesabarannya 🙏\n\nSalam, *{toko}*"],
        ['status_dikerjakan',     "Halo *{nama}* 👋\n\n🔧 Perangkat *{unit}* Anda (No: *{no_servis}*) sedang dalam proses pengerjaan oleh teknisi kami.\n\nSalam, *{toko}*"],
        ['status_selesai',        "Halo *{nama}* 👋\n\n✅ Perangkat *{unit}* Anda (No: *{no_servis}*) sudah *SELESAI* dikerjakan!\n\nSilakan datang ke toko kami untuk pengambilan.\n\nSalam, *{toko}*"],
        ['status_siap_diambil',   "Halo *{nama}* 👋\n\n✅ Perangkat *{unit}* Anda (No: *{no_servis}*) sudah *SIAP DIAMBIL*!\n\nSilakan datang ke toko kami. Terima kasih 😊\n\nSalam, *{toko}*"],
        ['reminder_maintenance',  "Halo *{nama}* 👋\n\nSudah 6 bulan lalu sejak servis terakhir *{unit}* Anda di *{toko}*.\n\nWaktunya perawatan rutin! 🛠️ Bersihkan kipas, cek kondisi baterai, dan ganti pasta thermal agar performa tetap optimal.\n\nHubungi kami untuk jadwal servis 😊"],
        ['warranty_claim',        "Halo *{nama}* 👋\n\nKami terima klaim garansi untuk perangkat *{unit}* (No. Servis Awal: *{no_servis}*).\n\nTim kami akan segera memproses klaim Anda.\n\nSalam, *{toko}*"],
    ];
    $stmtT = $pdo->prepare("INSERT OR IGNORE INTO wa_templates (trigger_event, template) VALUES (?, ?)");
    foreach ($templates as $t) $stmtT->execute($t);

    // Checklist items laptop
    $laptopItems = ['Layar / LCD','Keyboard','Touchpad','Speaker','Webcam','Wi-Fi','Bluetooth',
                    'Port USB','Port Charging','Baterai','Engsel / Hinge','Baut Lengkap','Kondisi Bodi (Lecet/Penyok)'];
    $hpItems     = ['Layar / LCD','Touchscreen','Speaker','Mikrofon','Kamera Depan','Kamera Belakang',
                    'Wi-Fi','Bluetooth','Port Charging','Baterai','Tombol Volume','Tombol Power','Kondisi Bodi (Lecet/Retak)'];

    $stmtC = $pdo->prepare("INSERT OR IGNORE INTO checklist_templates (device_type, item_name, sort_order) VALUES (?, ?, ?)");
    foreach ($laptopItems as $i => $item) $stmtC->execute(['laptop', $item, $i + 1]);
    foreach ($hpItems     as $i => $item) $stmtC->execute(['hp',     $item, $i + 1]);

    $pdo->exec("COMMIT");
}
