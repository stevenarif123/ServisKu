<?php
declare(strict_types=1);

require_once __DIR__ . '/payment-journal.php';

// Tidak memuat konfigurasi aplikasi, sesi, atau koneksi database produksi.
final class ServisKuSchema
{
    public const VERSION = 7;
    private const OPERATIONS = 'handoff_purchase_shift_messaging';
    public const OPERATIONS_FIELDS = [
        'service_handoffs'=>'service_id actor_id receiver proxy authorization evidence accessories serial warranty_days warranty_until terms picked_at reminder',
        'warranty_claims'=>'id service_id original_serial presented_serial replacement_serial reason review cost submitted_by created_at decision decided_by decided_at note',
        'po_approvals'=>'po_id approved_by approved_at total',
        'po_receipts'=>'id po_id received_by received_at evidence lines damaged freight amount finance_log_id',
        'cash_shifts'=>'id opening opened_by opened_at journal_start finance_start closed_by closed_at totals expected counted variance reason reviewed_by reviewed_at review',
        'wa_inbox'=>'id phone customer_id actor_id direction provider_id queue_id body media_state created_at read_at',
        'reminder_preferences'=>'customer_id actor_id enabled updated_at',
        'reminder_events'=>'service_id queue_id period created_at',
    ];
    private const WORKSHOP = 'service_workflow';
    private const WORKSHOP_FIELDS = [
        'service_intakes'=>['service_id','draft_id','fingerprint','terms','terms_version','photos','received_at'],
        'service_estimates'=>['id','service_id','revision','diagnosis','fee','parts','total','schedule','created_by',
            'created_at','decision','decided_at','decided_by','channel','evidence'],
        'service_checks'=>['id','service_id','estimate_id','outcome','notes','accessories','checked_by','checked_at','ready_at'],
        'customer_merges'=>['source_id','target_id','source_record','merged_by','merged_at'],
    ];
    private const FINANCE_NAME = 'finance_events';
    private const CHECKOUT_NAME = 'checkout_and_corrections';
    private const CHECKOUT_FIELDS = [
        'checkout_requests' => ['request_id','operation','actor_id','fingerprint','response','created_at'],
        'payment_corrections' => ['id','service_id','sale_id','kind','line_id','quantity','amount','method',
            'disposition','reason','evidence','requested_by','created_at','status','decided_by','decided_at',
            'decision_note','finance_log_id','request_id'],
    ];
    private const STOCK_NAME = 'stock_events';
    private const JOURNAL_NAME = 'payment_journal';
    private const NAME = 'promotions_and_bonus_lines';

    private const REQUIRED = [
        'users' => ['id', 'role'],
        'services' => ['id', 'service_number', 'total_bill'],
        'service_details' => ['id', 'service_id', 'inventory_id', 'quantity', 'sell_price'],
        'sales_transactions' => ['id', 'sale_number', 'grand_total'],
        'sales_items' => ['id', 'sale_id', 'quantity', 'sell_price'],
        'inventory' => ['id', 'name', 'stock'],
        'serial_numbers' => ['id', 'inventory_id', 'serial_number', 'status', 'sold_service_id', 'sold_at', 'updated_at'],
    ];

    private const FIELDS = [
        'services' => ['promo_id', 'INTEGER DEFAULT NULL'],
        'sales_transactions' => ['promo_id', 'INTEGER DEFAULT NULL'],
        'service_details' => ['is_promo_item', 'INTEGER NOT NULL DEFAULT 0'],
        'sales_items' => ['is_promo_item', 'INTEGER NOT NULL DEFAULT 0'],
    ];

    private const PROMO_FIELDS = [
        'id', 'name', 'type', 'min_spend', 'reward_item_id', 'reward_value',
        'start_date', 'end_date', 'is_active',
    ];

    private static function columns(PDO $db, string $table): array
    {
        // $table selalu berasal dari konstanta internal.
        $rows = $db->query("PRAGMA table_info(\"{$table}\")")->fetchAll(PDO::FETCH_ASSOC);
        return array_column($rows, null, 'name');
    }

    private static function checkBase(PDO $db): void
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite'
            || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Koneksi SQLite harus menggunakan ERRMODE_EXCEPTION.');
        }
        foreach (self::REQUIRED as $table => $names) {
            $missing = array_diff($names, array_keys(self::columns($db, $table)));
            if ($missing) {
                throw new RuntimeException("Skema dasar belum lengkap pada {$table}. Gunakan salinan ServisKu yang sudah diinisialisasi.");
            }
        }
    }

    private static function version(PDO $db): int
    {
        if (!self::columns($db, 'schema_migrations')) {
            return 0;
        }
        $known = [1 => self::NAME, 2 => self::JOURNAL_NAME, 3 => self::STOCK_NAME, 4 => self::CHECKOUT_NAME, 5 => self::FINANCE_NAME, 6 => self::WORKSHOP, 7 => self::OPERATIONS];
        $version = 0;
        foreach ($db->query('SELECT version, name FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $version++;
            if ((int)$row['version'] !== $version || ($known[$version] ?? null) !== $row['name']) {
                throw new RuntimeException('Riwayat migrasi tidak lengkap atau tidak dikenali.');
            }
        }
        return $version;
    }

    private static function missing(PDO $db): array
    {
        $missing = [];
        $promo = self::columns($db, 'promotions');
        if (!$promo) {
            $missing[] = 'promotions';
        } else {
            foreach (array_diff(self::PROMO_FIELDS, array_keys($promo)) as $column) {
                $missing[] = 'promotions.' . $column;
            }
        }
        foreach (self::FIELDS as $table => [$column]) {
            $cols = self::columns($db, $table);
            if (!isset($cols[$column])) {
                $missing[] = $table . '.' . $column;
            }
        }
        return $missing;
    }

    public static function inspect(PDO $db): array
    {
        self::checkBase($db);
        $version = self::version($db);
        $missing = self::missing($db);
        $broken = $version >= 1 && count($missing) > 0;
        $fields = self::columns($db, 'payment_journal');
        if (!$fields) $missing[] = 'payment_journal';
        else foreach (array_diff(PaymentJournal::FIELDS, array_keys($fields)) as $column) {
            $missing[] = 'payment_journal.' . $column;
        }
        if ($version >= 2 && $missing) $broken = true;
        if ($version < 2 && $fields) $broken = true;
        $events = self::columns($db, 'stock_events');
        $hasState = isset(self::columns($db, 'service_details')['stock_state']);
        if (!$hasState) $missing[] = 'service_details.stock_state';
        if (!$events) $missing[] = 'stock_events';
        else foreach (array_diff(['id','inventory_id','serial_id','kind','quantity','reference_type','reference_id','detail_id','user_id','created_at'], array_keys($events)) as $column) {
            $missing[] = 'stock_events.' . $column;
        }
        if (($version >= 3 && $missing) || ($version < 3 && ($events || $hasState))) $broken = true;
        foreach (self::CHECKOUT_FIELDS as $table => $required) {
            $columns = self::columns($db, $table);
            if ($version < 4 && $columns) $broken = true;
            if (!$columns) $missing[] = $table;
            else foreach (array_diff($required, array_keys($columns)) as $column) {
                $missing[] = $table . '.' . $column;
            }
        }
        if ($version >= 4 && $missing) $broken = true;
        foreach ([
            'finance_events' => ['finance_log_id','po_id','method','request_id','recorded_at'],
            'finance_stock_movements' => ['movement_id','finance_log_id'],
        ] as $table => $required) {
            $columns = self::columns($db, $table);
            if ($version < 5 && $columns) $broken = true;
            if (!$columns) $missing[] = $table;
            else foreach (array_diff($required, array_keys($columns)) as $column) {
                $missing[] = $table . '.' . $column;
            }
        }
        if ($version >= 5 && $missing) $broken = true;
        foreach (self::WORKSHOP_FIELDS as $table => $required) {
            $columns = self::columns($db,$table);
            if ($version < 6 && $columns) $broken = true;
            if (!$columns) $missing[] = $table;
            else foreach (array_diff($required,array_keys($columns)) as $field) $missing[] = "$table.$field";
        }
        if ($version >= 6 && $missing) $broken = true;
        foreach (self::OPERATIONS_FIELDS as $table=>$fields) {
            $columns=self::columns($db,$table);
            if ($version<7 && $columns) $broken=true;
            if (!$columns) $missing[]=$table;
            else foreach (array_diff(explode(' ',$fields),array_keys($columns)) as $name) $missing[]="$table.$name";
        }
        if ($version>=7 && $missing) $broken=true;
        return [
            'version' => $version,
            'target' => self::VERSION,
            'missing' => $missing,
            'status' => $broken ? 'inconsistent' : ($version < self::VERSION ? 'pending' : 'current'),
        ];
    }

    public static function apply(PDO $db): array
    {
        if ($db->inTransaction()) {
            throw new RuntimeException('Selesaikan transaksi lain sebelum menjalankan migrasi.');
        }
        $before = self::inspect($db);
        if ($before['status'] === 'current') return $before;
        if ($before['status'] === 'inconsistent') {
            throw new RuntimeException('Skema berbeda dari riwayat migrasi. Periksa salinan sebelum melanjutkan.');
        }

        $db->beginTransaction();
        try {
            $db->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
                version INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
            // Periksa ulang versi di dalam transaksi yang sama.
            if (self::version($db) === 0) {
                $db->exec("CREATE TABLE IF NOT EXISTS promotions (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name TEXT NOT NULL,
                    type TEXT NOT NULL,
                    min_spend REAL NOT NULL DEFAULT 0,
                    reward_item_id INTEGER,
                    reward_value REAL,
                    start_date TEXT,
                    end_date TEXT,
                    is_active INTEGER DEFAULT 1
                )");
                foreach (self::FIELDS as $table => [$column, $definition]) {
                    $cols = self::columns($db, $table);
                    if (!isset($cols[$column])) {
                        $db->exec("ALTER TABLE \"{$table}\" ADD COLUMN \"{$column}\" {$definition}");
                    }
                }
                $missing = self::missing($db);
                if ($missing) {
                    throw new RuntimeException('Struktur promo belum lengkap: ' . implode(', ', $missing));
                }
                $db->prepare('INSERT INTO schema_migrations (version, name) VALUES (?, ?)')
                    ->execute([1, self::NAME]);
            }
            if (self::version($db) === 1) {
                PaymentJournal::install($db);
                $db->prepare('INSERT INTO schema_migrations (version, name) VALUES (?, ?)')
                    ->execute([2, self::JOURNAL_NAME]);
            }
            if (self::version($db) === 2) {
                // installed_at lama diisi otomatis saat reservasi. Biarkan status lama tidak diketahui.
                $db->exec("ALTER TABLE service_details ADD COLUMN stock_state TEXT
                    CHECK (stock_state IN ('dipesan','terpasang'));
                    CREATE TABLE stock_events (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        inventory_id INTEGER NOT NULL REFERENCES inventory(id),
                        serial_id INTEGER REFERENCES serial_numbers(id),
                        kind TEXT NOT NULL CHECK(kind IN ('masuk','keluar','dipesan','terpasang','dilepas','karantina','terjual')),
                        quantity INTEGER NOT NULL CHECK(quantity > 0 AND (serial_id IS NULL OR quantity = 1)),
                        reference_type TEXT NOT NULL,
                        reference_id INTEGER NOT NULL,
                        detail_id INTEGER,
                        user_id INTEGER NOT NULL REFERENCES users(id),
                        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                    );
                    CREATE INDEX serial_numbers_lookup ON serial_numbers(inventory_id,LOWER(TRIM(serial_number)));
                    CREATE INDEX stock_events_serial ON stock_events(serial_id,id);
                    CREATE INDEX stock_events_item ON stock_events(inventory_id,kind);");
                $db->prepare('INSERT INTO schema_migrations (version, name) VALUES (?, ?)')
                    ->execute([3, self::STOCK_NAME]);
            }
            if (self::version($db) === 3) {
                $db->exec("CREATE TABLE checkout_requests (
                    request_id TEXT PRIMARY KEY NOT NULL,
                    operation TEXT NOT NULL,
                    actor_id INTEGER NOT NULL REFERENCES users(id),
                    fingerprint TEXT NOT NULL,
                    response TEXT,
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                );
                CREATE TABLE payment_corrections (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    service_id INTEGER REFERENCES services(id),
                    sale_id INTEGER REFERENCES sales_transactions(id),
                    kind TEXT NOT NULL CHECK(kind IN ('refund_dp','return')),
                    line_id INTEGER,
                    quantity INTEGER NOT NULL CHECK(quantity >= 0),
                    amount INTEGER NOT NULL CHECK(amount >= 0),
                    method TEXT NOT NULL,
                    disposition TEXT NOT NULL CHECK(disposition IN ('tersedia','karantina','lepas_reservasi')),
                    reason TEXT NOT NULL,
                    evidence TEXT NOT NULL,
                    requested_by INTEGER NOT NULL REFERENCES users(id),
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','approved','rejected')),
                    decided_by INTEGER REFERENCES users(id),
                    decided_at TEXT,
                    decision_note TEXT,
                    finance_log_id INTEGER UNIQUE REFERENCES finance_logs(id),
                    request_id TEXT NOT NULL UNIQUE REFERENCES checkout_requests(request_id),
                    CHECK((service_id IS NULL) <> (sale_id IS NULL)),
                    CHECK(decided_by IS NULL OR requested_by <> decided_by),
                    CHECK((kind='refund_dp' AND line_id IS NULL AND quantity=0 AND amount>0 AND disposition IN ('lepas_reservasi','karantina'))
                       OR (kind='return' AND line_id IS NOT NULL AND quantity>0 AND disposition<>'lepas_reservasi'))
                );
                CREATE INDEX corrections_service ON payment_corrections(service_id,status);
                CREATE INDEX corrections_sale ON payment_corrections(sale_id,status);");
                $db->prepare('INSERT INTO schema_migrations (version, name) VALUES (?, ?)')
                    ->execute([4, self::CHECKOUT_NAME]);
            }
            if (self::version($db) === 4) {
                // Atribusi UTC hanya untuk kejadian baru. Waktu lokal lama tidak diubah.
                $db->exec("CREATE TABLE finance_events (
                    finance_log_id INTEGER PRIMARY KEY REFERENCES finance_logs(id) ON DELETE CASCADE,
                    po_id INTEGER REFERENCES purchase_orders(id),
                    method TEXT,
                    request_id TEXT UNIQUE REFERENCES checkout_requests(request_id),
                    recorded_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                );
                CREATE TABLE finance_stock_movements (
                    movement_id INTEGER PRIMARY KEY REFERENCES stock_transactions(id),
                    finance_log_id INTEGER NOT NULL REFERENCES finance_events(finance_log_id)
                );
                CREATE INDEX finance_movement_log ON finance_stock_movements(finance_log_id);
                CREATE INDEX finance_event_po ON finance_events(po_id);
                CREATE INDEX finance_event_time ON finance_events(recorded_at);
                CREATE INDEX journal_time ON payment_journal(created_at);
                CREATE INDEX corrections_time ON payment_corrections(status,decided_at);");
                $db->prepare('INSERT INTO schema_migrations (version, name) VALUES (?, ?)')
                    ->execute([5, self::FINANCE_NAME]);
            }
            if (self::version($db) === 5) {
                // Jangan mengarang syarat, persetujuan atau tanggal siap untuk tiket lama.
                $db->exec("CREATE TABLE service_intakes (
                    service_id INTEGER PRIMARY KEY REFERENCES services(id), draft_id TEXT NOT NULL UNIQUE,
                    fingerprint TEXT NOT NULL, terms TEXT NOT NULL, terms_version TEXT NOT NULL, photos TEXT NOT NULL,
                    received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                );
                CREATE TABLE service_estimates (
                    id INTEGER PRIMARY KEY, service_id INTEGER NOT NULL REFERENCES services(id),
                    revision INTEGER NOT NULL, diagnosis TEXT NOT NULL, fee INTEGER NOT NULL CHECK(fee>=0),
                    parts TEXT NOT NULL, total INTEGER NOT NULL CHECK(total>=fee), schedule TEXT NOT NULL,
                    created_by INTEGER NOT NULL REFERENCES users(id), created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    decision TEXT NOT NULL DEFAULT 'pending' CHECK(decision IN ('pending','approved','rejected','revised')),
                    decided_at TEXT, decided_by INTEGER REFERENCES users(id), channel TEXT, evidence TEXT,
                    UNIQUE(service_id,revision)
                );
                CREATE TABLE service_checks (
                    id INTEGER PRIMARY KEY, service_id INTEGER NOT NULL REFERENCES services(id),
                    estimate_id INTEGER NOT NULL REFERENCES service_estimates(id),
                    outcome TEXT NOT NULL CHECK(outcome IN ('pass','fail')), notes TEXT NOT NULL, accessories TEXT NOT NULL,
                    checked_by INTEGER NOT NULL REFERENCES users(id), checked_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    ready_at TEXT
                );
                CREATE INDEX check_history ON service_checks(service_id,id);
                CREATE TABLE customer_merges (
                    source_id INTEGER PRIMARY KEY, target_id INTEGER NOT NULL, source_record TEXT NOT NULL,
                    merged_by INTEGER NOT NULL REFERENCES users(id), merged_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                );");
                $db->prepare('INSERT INTO schema_migrations(version,name) VALUES(?,?)')->execute([6,self::WORKSHOP]);
            }
            if (self::version($db) === 6) {
                $db->exec("CREATE TABLE service_handoffs (
                    service_id INTEGER PRIMARY KEY REFERENCES services(id), actor_id INTEGER NOT NULL REFERENCES users(id),
                    receiver TEXT NOT NULL, proxy INTEGER NOT NULL, authorization TEXT, evidence TEXT NOT NULL,
                    accessories TEXT NOT NULL, serial TEXT, warranty_days INTEGER NOT NULL, warranty_until TEXT,
                    terms TEXT, picked_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, reminder INTEGER NOT NULL DEFAULT 0
                );
                CREATE TABLE warranty_claims (
                    id INTEGER PRIMARY KEY, service_id INTEGER NOT NULL REFERENCES services(id),
                    original_serial TEXT, presented_serial TEXT NOT NULL, replacement_serial TEXT,
                    reason TEXT NOT NULL, review TEXT NOT NULL, cost INTEGER NOT NULL DEFAULT 0,
                    submitted_by INTEGER NOT NULL REFERENCES users(id), created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    decision TEXT NOT NULL DEFAULT 'pending', decided_by INTEGER REFERENCES users(id), decided_at TEXT, note TEXT
                );
                CREATE INDEX claim_history ON warranty_claims(service_id,id);
                CREATE TABLE po_approvals (
                    po_id INTEGER PRIMARY KEY REFERENCES purchase_orders(id), approved_by INTEGER NOT NULL REFERENCES users(id),
                    approved_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, total INTEGER NOT NULL
                );
                CREATE TABLE po_receipts (
                    id INTEGER PRIMARY KEY, po_id INTEGER NOT NULL REFERENCES purchase_orders(id),
                    received_by INTEGER NOT NULL REFERENCES users(id), received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    evidence TEXT NOT NULL COLLATE NOCASE, lines TEXT NOT NULL, damaged TEXT, freight INTEGER NOT NULL,
                    amount INTEGER NOT NULL, finance_log_id INTEGER UNIQUE REFERENCES finance_events(finance_log_id),
                    UNIQUE(po_id,evidence)
                );
                CREATE TABLE cash_shifts (
                    id INTEGER PRIMARY KEY, opening INTEGER NOT NULL, opened_by INTEGER NOT NULL REFERENCES users(id),
                    opened_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, journal_start INTEGER NOT NULL, finance_start INTEGER NOT NULL,
                    closed_by INTEGER REFERENCES users(id), closed_at TEXT, totals TEXT, expected INTEGER, counted INTEGER,
                    variance INTEGER, reason TEXT, reviewed_by INTEGER REFERENCES users(id), reviewed_at TEXT, review TEXT
                );
                CREATE UNIQUE INDEX one_open_shift ON cash_shifts((1)) WHERE closed_at IS NULL;
                CREATE TABLE wa_inbox (
                    id INTEGER PRIMARY KEY, phone TEXT NOT NULL, customer_id INTEGER REFERENCES customers(id),
                    actor_id INTEGER REFERENCES users(id), direction TEXT NOT NULL CHECK(direction IN ('in','out')),
                    provider_id TEXT, queue_id INTEGER UNIQUE REFERENCES wa_message_queue(id), body TEXT NOT NULL,
                    media_state TEXT, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, read_at TEXT,
                    UNIQUE(phone,provider_id)
                );
                CREATE INDEX inbox_history ON wa_inbox(phone,created_at,id);
                CREATE TABLE reminder_preferences (
                    customer_id INTEGER PRIMARY KEY REFERENCES customers(id), actor_id INTEGER NOT NULL REFERENCES users(id),
                    enabled INTEGER NOT NULL, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                );
                CREATE TABLE reminder_events (
                    service_id INTEGER NOT NULL REFERENCES services(id), queue_id INTEGER NOT NULL UNIQUE REFERENCES wa_message_queue(id),
                    period TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(service_id,period)
                );");
                $db->prepare('INSERT INTO schema_migrations(version,name) VALUES(?,?)')->execute([7,self::OPERATIONS]);
            }
            $result = self::inspect($db);
            if ($result['status'] !== 'current') {
                throw new RuntimeException('Verifikasi struktur setelah migrasi gagal.');
            }
            $db->commit();
            return $result;
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }
}
