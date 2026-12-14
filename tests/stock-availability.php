<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../includes/stock-availability.php';

function checkStock(bool $ok, string $name): void
{
    if (!$ok) throw new RuntimeException("Gagal $name");
    echo "OK $name\n";
}

function expectStockFailure(callable $action, string $expected): void
{
    try {
        $action();
    } catch (DomainException | PDOException $e) {
        if (!str_contains($e->getMessage(), $expected)) throw $e;
        echo "OK ditolak ($expected)\n";
        return;
    }
    throw new RuntimeException("Tidak terjadi penolakan $expected");
}

function stockConnection(string $path): PDO
{
    $db = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA busy_timeout=0');
    return $db;
}

$path = tempnam(sys_get_temp_dir(), 'sku_stock_');
if ($path === false) throw new RuntimeException('Tidak bisa membuat database uji.');
try {
    $tech = stockConnection($path);
    checkStock($tech->query('PRAGMA journal_mode=WAL')->fetchColumn() === 'wal', 'SQLite WAL untuk dua koneksi');
    $tech->exec("CREATE TABLE inventory(id INTEGER PRIMARY KEY, stock INTEGER);
        CREATE TABLE services(id INTEGER PRIMARY KEY, payment_status TEXT, status TEXT, deleted_at TEXT);
        CREATE TABLE service_details(service_id INTEGER, inventory_id INTEGER, quantity INTEGER, is_promo_item INTEGER DEFAULT 0);
        CREATE TABLE sales_transactions(id INTEGER PRIMARY KEY, payment_status TEXT);
        CREATE TABLE sales_items(sale_id INTEGER, inventory_id INTEGER, quantity INTEGER, is_promo_item INTEGER DEFAULT 0);
        INSERT INTO inventory VALUES (1,1),(2,3);
        INSERT INTO services VALUES (10,'belum_bayar','proses',NULL),(11,'belum_bayar','proses',NULL);
        INSERT INTO sales_transactions VALUES (20,'belum_bayar'),(21,'dp');
        INSERT INTO sales_items VALUES (20,1,1,0),(21,2,1,0)");
    $tech->exec("CREATE TABLE inventory_serials(inventory_id INTEGER, serial_number TEXT, status TEXT);
        INSERT INTO inventory_serials VALUES(1,'SKU-001','ready'),(1,'sku-001','ready')");
    StockAvailability::guardEdits($tech);
    checkStock((int)$tech->query('SELECT COUNT(*) FROM inventory_serials')->fetchColumn() === 2, 'Anomali lama tidak diubah');
    $tech->exec("INSERT INTO inventory_serials VALUES(2,'SKU-001','ready'),(2,'SKU-002','ready')");
    expectStockFailure(fn() => $tech->exec("INSERT INTO inventory_serials VALUES(2,' sku-001 ','ready')"), 'Nomor seri');
    expectStockFailure(fn() => $tech->exec("INSERT INTO inventory_serials VALUES(2,NULL,'ready')"), 'Nomor seri');
    expectStockFailure(fn() => $tech->exec("UPDATE inventory_serials SET serial_number='SKU-001' WHERE serial_number='SKU-002'"), 'Nomor seri');
    $tech->exec("UPDATE inventory_serials SET status='reserved' WHERE serial_number='SKU-002'");
    $register = stockConnection($path);
    checkStock((int)StockAvailability::balances($tech)[1]['available'] === 2, 'DP retail mengikat satu unit');
    $register->beginTransaction();
    StockAvailability::checkSale($register, 20);
    // Kasir masih memegang snapshot lama ketika teknisi memesan unit terakhir.
    $tech->beginTransaction();
    $tech->exec('INSERT INTO service_details VALUES(10,1,1,0)');
    StockAvailability::checkService($tech, 10);
    $tech->commit();
    expectStockFailure(fn() => $register->exec('UPDATE inventory SET stock=stock-1 WHERE id=1'), 'locked');
    $register->rollBack();
    $register->beginTransaction();
    expectStockFailure(fn() => StockAvailability::checkSale($register, 20), 'Stok bebas');
    $register->rollBack();
    expectStockFailure(fn() => $tech->exec('INSERT INTO service_details VALUES(11,1,1,0)'), 'Stok bebas');
    expectStockFailure(fn() => $tech->exec('UPDATE inventory SET stock=0 WHERE id=1'), 'Penyesuaian');
    checkStock(!StockAvailability::giftAvailable($tech, 1, 11, 0), 'Bonus tidak mengambil reservasi');
    checkStock((int)$tech->query('SELECT stock FROM inventory WHERE id=1')->fetchColumn() === 1, 'Stok fisik setelah konflik');
    $tech->exec("UPDATE services SET status='batal' WHERE id=10");
    checkStock((int)StockAvailability::balances($tech)[0]['available'] === 1, 'Pembatalan melepaskan unit');
    $register->beginTransaction();
    $register->exec('INSERT INTO sales_items VALUES (20,1,1,1)');
    expectStockFailure(fn() => StockAvailability::checkSale($register, 20), 'Stok bebas');
    $register->rollBack();
    $register->beginTransaction();
    StockAvailability::checkSale($register, 20);
    $register->exec("UPDATE inventory SET stock=stock-1 WHERE id=1;
        UPDATE sales_transactions SET payment_status='lunas' WHERE id=20");
    $register->commit();
    expectStockFailure(fn() => $tech->exec("UPDATE services SET status='proses' WHERE id=10"), 'Stok reservasi');
    checkStock((int)StockAvailability::balances($tech)[0]['physical'] === 0, 'Satu penjualan setelah pelepasan');
    $tech->exec("INSERT INTO service_details VALUES(11,2,2,0);
        UPDATE services SET payment_status='dp' WHERE id=11");
    expectStockFailure(fn() => $tech->exec('DELETE FROM service_details WHERE service_id=11'), 'terkunci');
    expectStockFailure(fn() => $tech->exec("UPDATE services SET status='batal' WHERE id=11"), 'koreksi pembayaran');
    $register->beginTransaction();
    StockAvailability::checkSale($register, 21);
    $register->rollBack();
    checkStock((int)StockAvailability::balances($tech)[1]['available'] === 0, 'Pelunasan tidak menghitung DP sendiri dua kali');
    $tech->exec("UPDATE services SET payment_status='lunas' WHERE id=11");
    expectStockFailure(fn() => $tech->exec('UPDATE service_details SET quantity=1 WHERE service_id=11'), 'terkunci');
} finally {
    foreach ([$register ?? null, $tech ?? null] as $handle) {
        if ($handle && $handle->inTransaction()) $handle->rollBack();
    }
    unset($handle, $register, $tech);
    foreach (['-wal','-shm',''] as $suffix) {
        if (is_file($path . $suffix)) unlink($path . $suffix);
    }
}
