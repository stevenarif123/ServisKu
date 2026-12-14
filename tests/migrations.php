<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/includes/schema-migrations.php';

// Hanya SQLite dalam memori. Jangan memuat bootstrap atau database aplikasi.
function fixture(): PDO
{
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec("
        CREATE TABLE users(id INTEGER PRIMARY KEY, role TEXT);
        CREATE TABLE inventory(id INTEGER PRIMARY KEY, name TEXT, stock INTEGER);
        CREATE TABLE serial_numbers(id INTEGER PRIMARY KEY, inventory_id INTEGER, serial_number TEXT, status TEXT,
            sold_service_id INTEGER, sold_at TEXT, updated_at TEXT);
        CREATE TABLE services(id INTEGER PRIMARY KEY, service_number TEXT, total_bill REAL);
        CREATE TABLE service_details(id INTEGER PRIMARY KEY, service_id INTEGER, inventory_id INTEGER, quantity INTEGER, sell_price REAL);
        CREATE TABLE sales_transactions(id INTEGER PRIMARY KEY, sale_number TEXT, grand_total REAL);
        CREATE TABLE sales_items(id INTEGER PRIMARY KEY, sale_id INTEGER, quantity INTEGER, sell_price REAL);
        INSERT INTO inventory VALUES(1, 'Barang contoh', 3);
        INSERT INTO services VALUES(1, 'SRV-01', 80000);
        INSERT INTO service_details VALUES(1, 1, 1, 1, 80000);
        INSERT INTO sales_transactions VALUES(1, 'POS-01', 95000);
        INSERT INTO sales_items VALUES(1, 1, 1, 95000);
    ");
    return $db;
}

function expectValue(mixed $actual, mixed $expected, string $label): void
{
    if ($actual !== $expected) throw new RuntimeException('Pemeriksaan gagal: ' . $label);
}

function mustReject(callable $call): void
{
    try {
        $call();
    } catch (RuntimeException $expected) {
        return;
    }
    throw new RuntimeException('Operasi seharusnya ditolak.');
}

function schemaState(PDO $db): array
{
    return $db->query("SELECT name, sql FROM sqlite_master ORDER BY name")->fetchAll(PDO::FETCH_NUM);
}

function removeOperations(PDO $db): void
{
    foreach (array_reverse(array_keys(ServisKuSchema::OPERATIONS_FIELDS)) as $table) $db->exec("DROP TABLE $table");
    $db->exec('DELETE FROM schema_migrations WHERE version=7');
}

$cases = [
    'Peningkatan v6 ke v7 tanpa persetujuan, giliran atau pesan rekaan' => function () {
        $db=fixture();
        ServisKuSchema::apply($db);
        removeOperations($db);
        expectValue(ServisKuSchema::inspect($db)['version'],6,'asal v6');
        expectValue(ServisKuSchema::apply($db)['version'],7,'target v7');
        foreach (array_keys(ServisKuSchema::OPERATIONS_FIELDS) as $table) {
            expectValue($db->query("SELECT COUNT(*) FROM $table")->fetchColumn(),0,'tabel baru kosong');
        }
        $db->exec('ALTER TABLE service_handoffs DROP COLUMN evidence');
        mustReject(fn()=>ServisKuSchema::apply($db));
    },
    'Skema awal dan nilai bawaan untuk baris lama' => function () {
        $db = fixture();
        $initial = schemaState($db);
        expectValue(ServisKuSchema::inspect($db)['status'], 'pending', 'belum dimigrasi');
        expectValue(schemaState($db), $initial, 'pemeriksaan hanya baca');
        $result = ServisKuSchema::apply($db);
        expectValue($result['status'], 'current', 'versi aktif');
        expectValue($result['missing'], [], 'tidak ada kolom hilang');
        foreach (['service_details', 'sales_items'] as $table) {
            expectValue($db->query("SELECT is_promo_item FROM {$table}")->fetchColumn(), 0, $table);
        }
        expectValue((int)$db->query('SELECT total_bill FROM services')->fetchColumn(), 80000, 'nilai servis');
        expectValue((int)$db->query('SELECT grand_total FROM sales_transactions')->fetchColumn(), 95000, 'nilai retail');
        expectValue((int)$db->query('SELECT stock FROM inventory')->fetchColumn(), 3, 'stok');
    },
    'Skema sebagian dan data promo lama dipertahankan' => function () {
        $db = fixture();
        $db->exec("ALTER TABLE services ADD COLUMN promo_id INTEGER;
            ALTER TABLE sales_items ADD COLUMN is_promo_item INTEGER DEFAULT 0;
            UPDATE services SET promo_id=7;
            UPDATE sales_items SET is_promo_item=1;");
        ServisKuSchema::apply($db);
        expectValue($db->query('SELECT promo_id FROM services')->fetchColumn(), 7, 'promo lama');
        expectValue($db->query('SELECT is_promo_item FROM sales_items')->fetchColumn(), 1, 'hadiah lama');
        expectValue($db->query('SELECT is_promo_item FROM service_details')->fetchColumn(), 0, 'part biasa');
    },
    'Dua kali eksekusi tidak menulis ulang riwayat' => function () {
        $db = fixture();
        ServisKuSchema::apply($db);
        $db->exec("INSERT INTO promotions(name,type) VALUES('Contoh','free_item')");
        $before = schemaState($db);
        $changes = $db->query('SELECT total_changes()')->fetchColumn();
        ServisKuSchema::apply($db);
        expectValue(schemaState($db), $before, 'skema tetap');
        expectValue($db->query('SELECT total_changes()')->fetchColumn(), $changes, 'tanpa penulisan ulang');
        expectValue($db->query('SELECT count(*) FROM schema_migrations')->fetchColumn(), 7, 'tujuh versi tanpa duplikasi');
        expectValue($db->query('SELECT name FROM promotions')->fetchColumn(), 'Contoh', 'nama promo');
    },
    'Peningkatan v1 ke v7 menambahkan jurnal, riwayat unit dan koreksi' => function () {
        $db = fixture();
        ServisKuSchema::apply($db);
        removeOperations($db);
        $db->exec('DROP TABLE service_checks; DROP TABLE service_estimates; DROP TABLE service_intakes; DROP TABLE customer_merges; DROP TABLE finance_stock_movements; DROP TABLE finance_events; DROP INDEX journal_time; DROP INDEX corrections_time; DROP TABLE payment_corrections; DROP TABLE checkout_requests;
            DROP TABLE stock_events; DROP INDEX serial_numbers_lookup; ALTER TABLE service_details DROP COLUMN stock_state;
            DROP TABLE payment_journal; DELETE FROM schema_migrations WHERE version >= 2');
        expectValue(ServisKuSchema::inspect($db)['missing'], ['payment_journal','service_details.stock_state','stock_events','checkout_requests','payment_corrections','finance_events','finance_stock_movements','service_intakes','service_estimates','service_checks','customer_merges',...array_keys(ServisKuSchema::OPERATIONS_FIELDS)], 'skema v1');
        expectValue(ServisKuSchema::apply($db)['version'], 7, 'peningkatan versi');
        expectValue(ServisKuSchema::inspect($db)['missing'], [], 'skema v7');
    },
    'Peningkatan v2 tidak menebak status part dan SN lama' => function () {
        $db = fixture();
        ServisKuSchema::apply($db);
        removeOperations($db);
        $db->exec("DROP TABLE service_checks; DROP TABLE service_estimates; DROP TABLE service_intakes; DROP TABLE customer_merges; DROP TABLE finance_stock_movements; DROP TABLE finance_events; DROP INDEX journal_time; DROP INDEX corrections_time; DROP TABLE payment_corrections; DROP TABLE checkout_requests;
            DROP TABLE stock_events; DROP INDEX serial_numbers_lookup; ALTER TABLE service_details DROP COLUMN stock_state;
            DELETE FROM schema_migrations WHERE version >= 3;
            INSERT INTO serial_numbers(id,inventory_id,serial_number,status) VALUES(1,1,'ABC','terjual'),(2,1,'abc','tersedia')");
        expectValue(ServisKuSchema::inspect($db)['status'], 'pending', 'skema v2');
        expectValue(ServisKuSchema::apply($db)['version'], 7, 'peningkatan versi');
        expectValue($db->query('SELECT stock_state FROM service_details')->fetchColumn(), null, 'status lama');
        expectValue($db->query('SELECT status FROM serial_numbers ORDER BY id')->fetchAll(PDO::FETCH_COLUMN),
            ['terjual','tersedia'], 'unit lama');
        expectValue($db->query('SELECT count(*) FROM stock_events')->fetchColumn(), 0, 'tanpa mutasi rekaan');
        $db->exec('DROP TABLE stock_events');
        expectValue(ServisKuSchema::inspect($db)['status'], 'inconsistent', 'skema unit rusak');
        mustReject(fn() => ServisKuSchema::apply($db));
    },
    'Peningkatan v3, pengulangan dan penolakan skema koreksi rusak' => function () {
        $db = fixture();
        ServisKuSchema::apply($db);
        removeOperations($db);
        $db->exec('DROP TABLE service_checks; DROP TABLE service_estimates; DROP TABLE service_intakes; DROP TABLE customer_merges; DROP TABLE finance_stock_movements; DROP TABLE finance_events; DROP INDEX journal_time; DROP INDEX corrections_time; DROP TABLE payment_corrections; DROP TABLE checkout_requests; DELETE FROM schema_migrations WHERE version>=4');
        expectValue(ServisKuSchema::inspect($db)['version'], 3, 'awal v3');
        expectValue(ServisKuSchema::apply($db)['version'], 7, 'target v7');
        expectValue(ServisKuSchema::apply($db)['status'], 'current', 'pengulangan');
        $db->exec('ALTER TABLE payment_corrections DROP COLUMN evidence');
        expectValue(ServisKuSchema::inspect($db)['status'], 'inconsistent', 'kolom bukti hilang');
        mustReject(fn() => ServisKuSchema::apply($db));
    },
    'Peningkatan v4 tidak memberi waktu UTC rekaan pada pengeluaran lama' => function () {
        $db = fixture();
        ServisKuSchema::apply($db);
        removeOperations($db);
        $db->exec("DROP TABLE service_checks; DROP TABLE service_estimates; DROP TABLE service_intakes; DROP TABLE customer_merges; DROP TABLE finance_stock_movements; DROP TABLE finance_events; DROP INDEX journal_time; DROP INDEX corrections_time;
            DELETE FROM schema_migrations WHERE version>=5;
            CREATE TABLE finance_logs(id INTEGER PRIMARY KEY,created_at TEXT);
            INSERT INTO finance_logs VALUES(1,'2026-11-30 23:59:59')");
        expectValue(ServisKuSchema::inspect($db)['status'],'pending','awal v4');
        expectValue(ServisKuSchema::apply($db)['version'],7,'target v7');
        expectValue($db->query('SELECT COUNT(*) FROM finance_events')->fetchColumn(),0,'tanpa pergeseran');
        expectValue($db->query('SELECT created_at FROM finance_logs')->fetchColumn(),'2026-11-30 23:59:59','tanggal asli');
        $db->exec('DROP TABLE finance_stock_movements');
        mustReject(fn() => ServisKuSchema::apply($db));
    },
    'Peningkatan v5 tidak membuat bukti atau persetujuan rekaan' => function () {
        $db = fixture();
        ServisKuSchema::apply($db);
        removeOperations($db);
        $db->exec('DROP TABLE service_checks; DROP TABLE service_estimates; DROP TABLE service_intakes;
            DROP TABLE customer_merges; DELETE FROM schema_migrations WHERE version>=6');
        expectValue(ServisKuSchema::inspect($db)['version'],5,'asal v5');
        expectValue(ServisKuSchema::apply($db)['version'],7,'target v7');
        foreach (['service_checks','service_estimates','service_intakes','customer_merges'] as $table) {
            expectValue($db->query("SELECT COUNT(*) FROM $table")->fetchColumn(),0,'tanpa bukti rekaan');
        }
        $db->exec('ALTER TABLE service_estimates DROP COLUMN evidence');
        mustReject(fn() => ServisKuSchema::apply($db));
    },
    'Kegagalan setelah ALTER memulihkan seluruh perubahan' => function () {
        $db = fixture();
        $db->exec('CREATE TABLE promotions(id INTEGER PRIMARY KEY, name TEXT)');
        $before = schemaState($db);
        mustReject(fn() => ServisKuSchema::apply($db));
        expectValue($db->inTransaction(), false, 'transaksi ditutup');
        expectValue(schemaState($db), $before, 'kolom dan tabel versi dipulihkan');
        expectValue(ServisKuSchema::inspect($db)['version'], 0, 'versi tidak maju');
    },
    'Skema bertanda lengkap yang tidak konsisten ditolak' => function () {
        $db = fixture();
        ServisKuSchema::apply($db);
        $db->exec('DROP TABLE promotions');
        expectValue(ServisKuSchema::inspect($db)['status'], 'inconsistent', 'ketidaksesuaian');
        mustReject(fn() => ServisKuSchema::apply($db));
    },
    'Database asing dan versi lebih baru ditolak' => function () {
        $empty = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        mustReject(fn() => ServisKuSchema::apply($empty));
        expectValue(schemaState($empty), [], 'database asing tetap kosong');
        $db = fixture();
        ServisKuSchema::apply($db);
        $db->exec('UPDATE schema_migrations SET version=99 WHERE version=2');
        mustReject(fn() => ServisKuSchema::apply($db));
        expectValue($db->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn(), 99, 'versi tidak diturunkan');
    },
];

$failed = 0;
foreach ($cases as $label => $run) {
    try {
        $run();
        echo "LULUS  {$label}\n";
    } catch (Throwable $error) {
        $failed++;
        fwrite(STDERR, "GAGAL  {$label} | " . $error->getMessage() . PHP_EOL);
    }
}
echo (count($cases) - $failed) . '/' . count($cases) . " uji migrasi lulus.\n";
exit($failed ? 1 : 0);
