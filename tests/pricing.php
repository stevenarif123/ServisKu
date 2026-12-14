<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/promo-pricing.php';
require_once __DIR__ . '/../includes/payment-journal.php';

function samePrice(mixed $actual, mixed $expected, string $name): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($name . ' gagal. Nilai aktual ' . var_export($actual, true));
    }
    echo "OK $name\n";
}

function priceError(string $type, callable $test, string $name): void
{
    try {
        $test();
    } catch (Throwable $e) {
        if (!$e instanceof $type) throw $e;
        echo "OK $name\n";
        return;
    }
    throw new RuntimeException($name . ' seharusnya ditolak.');
}

samePrice(PromoPricing::calculate(75005, 30, 500, ['type'=>'discount_percent', 'reward_value'=>10]),
    ['base'=>75005, 'discount'=>7501, 'tax'=>500, 'total'=>68004], 'Persen dibulatkan sekali, pajak setelah diskon');
samePrice(PromoPricing::calculate(7000, 0, 0, ['type'=>'discount_nominal', 'reward_value'=>9000])['total'], 0, 'Diskon maksimal sebesar tagihan');
samePrice(PromoPricing::calculate(80000, 1000, 0, ['type'=>'free_item'])['total'], 79000, 'Bonus mempertahankan potongan manual');
samePrice(PromoPricing::payment(80000, 30000), ['received'=>30000, 'change'=>0], 'DP');
samePrice(PromoPricing::payment(50000, 70000), ['received'=>50000, 'change'=>20000], 'Pelunasan dengan kembalian');
priceError(InvalidArgumentException::class, fn() => PromoPricing::rupiah(-1), 'Nominal negatif');
foreach (['transfer', 'qris', 'kartu'] as $method) {
    priceError(DomainException::class, fn() => PromoPricing::payment(80000, 100000, $method), "Kelebihan pembayaran $method");
    samePrice(PromoPricing::payment(80000, 80000, $method), ['received'=>80000, 'change'=>0], "Pembayaran pas $method");
}
priceError(InvalidArgumentException::class, fn() => PromoPricing::calculate(5, 0, 0, ['type'=>'discount_percent', 'reward_value'=>101]), 'Persentase lebih dari 100');

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("PRAGMA foreign_keys = ON;
    CREATE TABLE users (id INTEGER PRIMARY KEY);
    CREATE TABLE services (id INTEGER PRIMARY KEY, payment_status TEXT, status TEXT, deleted_at TEXT, service_fee INTEGER, discount INTEGER, total_bill INTEGER, promo_id INTEGER);
    CREATE TABLE service_details (service_id INTEGER, inventory_id INTEGER, quantity INTEGER, sell_price INTEGER, buy_price INTEGER, is_promo_item INTEGER);
    CREATE TABLE sales_transactions (id INTEGER PRIMARY KEY, payment_status TEXT DEFAULT 'belum_bayar');
    CREATE TABLE sales_payments (id INTEGER PRIMARY KEY);
    CREATE TABLE sales_items (sale_id INTEGER, inventory_id INTEGER, quantity INTEGER, is_promo_item INTEGER);
    CREATE TABLE finance_logs (id INTEGER PRIMARY KEY);
    CREATE TABLE inventory (id INTEGER PRIMARY KEY, name TEXT, stock INTEGER, buy_price INTEGER, cost_price INTEGER, sell_price INTEGER, has_serial INTEGER, is_active INTEGER);
    CREATE TABLE promotions (id INTEGER PRIMARY KEY, name TEXT, type TEXT, min_spend INTEGER, reward_item_id INTEGER, reward_value REAL, is_active INTEGER, start_date TEXT, end_date TEXT);
    CREATE TABLE schema_migrations (version INTEGER PRIMARY KEY, name TEXT);
    INSERT INTO users VALUES (1);
    INSERT INTO services VALUES (1,'belum_bayar','selesai',NULL,60000,0,80000,NULL);
    INSERT INTO service_details VALUES (1,2,1,20000,15000,0);
    INSERT INTO sales_transactions (id) VALUES (1);
    INSERT INTO sales_payments VALUES (1);
    INSERT INTO finance_logs VALUES (1),(2),(3);
    INSERT INTO inventory VALUES (1,'Kabel',1,0,12000,25000,0,1);
    INSERT INTO promotions VALUES (1,'Hemat','discount_nominal',50000,NULL,5000,1,NULL,NULL),
        (2,'Bonus','free_item',80000,1,NULL,1,NULL,NULL),
        (3,'Seri','discount_percent',80000,NULL,10,1,NULL,NULL),
        (4,'Berlalu','discount_percent',80001,NULL,50,1,NULL,'2000-01-01'),
        (5,'Nanti','discount_percent',80001,NULL,50,1,'2999-01-01',NULL);");
$today = date('Y-m-d');
$db->prepare('UPDATE promotions SET start_date=?, end_date=? WHERE id=2')->execute([$today,$today]);
samePrice(PromoPricing::quote($db, 49999)['promo'], null, 'Di bawah ambang');
samePrice(PromoPricing::quote($db, 79999)['total'], 74999, 'Promo nominal sebelum ambang berikutnya');
samePrice((int)PromoPricing::quote($db, 90000)['promo']['id'], 2, 'Periode inklusif dan urutan ID saat ambang sama');
$bill = PromoPricing::service($db, 1, 60000, 0);
samePrice([$bill['total'], $bill['cost']], [80000, 27000], 'Nilai bonus nol dan HPP tetap tercatat');
$db->exec('INSERT INTO sales_items VALUES (1,1,1,0)');
priceError(DomainException::class, fn() => PromoPricing::quote($db, 80000, 0, 0, 0, 1), 'Stok barang yang dibeli tidak dapat dipakai lagi untuk bonus');
$db->exec('UPDATE inventory SET has_serial=1');
priceError(DomainException::class, fn() => PromoPricing::quote($db, 80000), 'Bonus berserial');
$db->exec("UPDATE inventory SET has_serial=0;
    INSERT INTO service_details VALUES (1,1,1,0,12000,1);
    UPDATE services SET payment_status='dp', promo_id=2");
priceError(DomainException::class, fn() => PromoPricing::quote($db, 80000), 'Reservasi bonus pada nota DP');
$db->exec('UPDATE promotions SET is_active=0 WHERE id=2');
$frozen = PromoPricing::service($db, 1, 60000, 5000);
samePrice([$frozen['locked'], $frozen['total'], $frozen['cost']], [true,80000,27000], 'Promo berubah setelah DP');
priceError(DomainException::class, fn() => PromoPricing::service($db, 1, 70000, 0), 'Perubahan harga setelah DP');

PaymentJournal::install($db);
$db->exec("INSERT INTO schema_migrations VALUES (2,'payment_journal')");
$dp = ['service_id'=>1, 'finance_log_id'=>1, 'tendered'=>30000, 'received'=>30000, 'change_amount'=>0,
    'method'=>'tunai', 'payment_status'=>'dp', 'received_by'=>1, 'request_id'=>'nota-001-dp'];
priceError(LogicException::class, fn() => PaymentJournal::record($db, $dp), 'Jurnal wajib dalam transaksi');
$db->beginTransaction();
PaymentJournal::record($db, $dp);
$final = array_replace($dp, ['finance_log_id'=>2, 'tendered'=>70000, 'received'=>50000,
    'change_amount'=>20000, 'request_id'=>'nota-001-lunas', 'payment_status'=>'lunas']);
PaymentJournal::record($db, $final);
$db->commit();
samePrice((int)$db->query('SELECT SUM(received) FROM payment_journal WHERE service_id=1')->fetchColumn(), 80000, 'Jumlah jurnal DP dan pelunasan');
$db->beginTransaction();
$retail = array_replace($final, ['service_id'=>null,'sale_id'=>1,'sales_payment_id'=>1,'finance_log_id'=>3]);
priceError(PDOException::class, fn() => PaymentJournal::record($db, $retail), 'ID permintaan ganda');
$retail['request_id'] = 'retail-001-lunas';
priceError(PDOException::class, fn() => PaymentJournal::record($db, ['service_id'=>1] + $retail), 'Dua sumber pembayaran');
priceError(PDOException::class, fn() => PaymentJournal::record($db, ['change_amount'=>1] + $retail), 'Selisih nilai pembayaran');
PaymentJournal::record($db, $retail);
$db->rollBack();
samePrice((int)$db->query('SELECT COUNT(*) FROM payment_journal')->fetchColumn(), 2, 'Rollback jurnal bersama pembayaran');

// Laporan pada data sintetis yang sama. Tidak ada koneksi ke database aplikasi.
require_once __DIR__ . '/../tools/servisku/inspect-copy.php';
$db->exec('ALTER TABLE sales_transactions ADD COLUMN grand_total INTEGER DEFAULT 80000;
    ALTER TABLE sales_items ADD COLUMN line_total INTEGER DEFAULT 0;
    ALTER TABLE sales_payments ADD COLUMN amount INTEGER DEFAULT 100000;
    ALTER TABLE sales_payments ADD COLUMN sale_id INTEGER DEFAULT 1;
    ALTER TABLE finance_logs ADD COLUMN amount INTEGER DEFAULT 0;
    UPDATE finance_logs SET amount=30000 WHERE id=1;
    UPDATE finance_logs SET amount=50000 WHERE id=2');
$db->exec("CREATE TABLE inventory_serials(inventory_id INTEGER, serial_number TEXT);
    INSERT INTO inventory_serials VALUES(1,'TEST-ABC'), (1,' test-abc '), (2,'TEST-ABC'), (3,NULL)");
$copy = inspectCopy($db);
$affected = array_column($copy['serial_conflicts'], 'affected', 'inventory_id');
samePrice((int)$affected[1], 2, 'Dua SN ganda pada SKU yang sama');
samePrice(isset($affected[2]), false, 'SN boleh sama pada SKU berbeda');
samePrice((int)$affected[3], 1, 'SN kosong perlu pemeriksaan');
samePrice(str_contains(json_encode($copy, JSON_THROW_ON_ERROR), 'TEST-ABC'), false, 'SN tidak masuk keluaran');
samePrice((int)$copy['retail_overpayments'][0]['excess'], 20000, 'Rekonsiliasi kelebihan retail');
samePrice((int)$copy['journal'][0]['finance_amount'], 30000, 'Jurnal ditautkan ke finance_logs');
samePrice(count($copy['journal']), 2, 'Jurnal tidak berubah selama pemeriksaan');
samePrice($copy['service_gifts_charged'], [], 'Bonus nol tidak dianggap tertagih');
