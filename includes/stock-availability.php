<?php
declare(strict_types=1);

/**
 * Stok fisik berkurang saat lunas. Stok terpasang dan karantina tidak boleh dijual.
 */
final class StockAvailability
{
    public static function view(PDO $db): void
    {
        // Pemeriksaan salinan lama juga harus bisa dilakukan sebelum migrasi.
        $hasState = in_array('stock_state', array_column($db->query('PRAGMA table_info(service_details)')->fetchAll(PDO::FETCH_ASSOC), 'name'), true);
        $installed = $hasState ? "d.stock_state='terpasang'" : '0';
        $quarantine = $hasState ? "SELECT inventory_id, SUM(quantity) AS held FROM stock_events
            WHERE kind='karantina' GROUP BY inventory_id" : "SELECT NULL AS inventory_id, 0 AS held WHERE 0";
        $db->exec("CREATE TEMP VIEW IF NOT EXISTS servisku_free_stock AS
            WITH workshop AS (
                SELECT d.inventory_id, SUM(CASE WHEN $installed THEN 0 ELSE d.quantity END) AS held,
                    SUM(CASE WHEN $installed THEN d.quantity ELSE 0 END) AS installed
                FROM service_details d JOIN services s ON s.id = d.service_id
                WHERE s.deleted_at IS NULL AND s.status <> 'batal'
                  AND COALESCE(s.payment_status,'') <> 'lunas'
                GROUP BY d.inventory_id
            ), retail AS (
                SELECT d.inventory_id, SUM(d.quantity) AS held
                FROM sales_items d JOIN sales_transactions s ON s.id = d.sale_id
                WHERE s.payment_status = 'dp'
                GROUP BY d.inventory_id
            ), quarantine AS ($quarantine)
            SELECT i.id, i.stock AS physical, COALESCE(w.held,0) AS workshop,
                   COALESCE(r.held,0) AS retail,
                   COALESCE(w.installed,0) AS installed, COALESCE(q.held,0) AS quarantine,
                   i.stock - COALESCE(w.held,0) - COALESCE(r.held,0)
                       - COALESCE(w.installed,0) - COALESCE(q.held,0) AS available
            FROM inventory i
            LEFT JOIN workshop w ON w.inventory_id=i.id
            LEFT JOIN retail r ON r.inventory_id=i.id
            LEFT JOIN quarantine q ON q.inventory_id=i.id");
    }

    public static function balances(PDO $db): array
    {
        self::view($db);
        return $db->query('SELECT * FROM servisku_free_stock ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function giftAvailable(PDO $db, int $item, int $service, int $sale): bool
    {
        self::view($db);
        // Saat hitung ulang, hadiah di nota yang sama akan diganti, bukan ditambah.
        $q = $db->prepare("SELECT available + (
            SELECT COALESCE(SUM(d.quantity),0) FROM service_details d JOIN services s ON d.service_id=s.id
            WHERE d.service_id=? AND d.inventory_id=f.id AND d.is_promo_item=1
              AND s.deleted_at IS NULL AND s.status <> 'batal' AND COALESCE(s.payment_status,'') <> 'lunas'
        ) - (
            SELECT COALESCE(SUM(d.quantity),0) FROM sales_items d JOIN sales_transactions t ON t.id=d.sale_id
            WHERE d.sale_id=? AND d.inventory_id=f.id AND COALESCE(d.is_promo_item,0)=0 AND t.payment_status <> 'dp'
        ) FROM servisku_free_stock f WHERE f.id=?");
        $q->execute([$service, $sale, $item]);
        return (int)$q->fetchColumn() > 0;
    }

    public static function checkSale(PDO $db, int $saleId): void
    {
        if (!$db->inTransaction()) throw new LogicException('Pemeriksaan stok retail harus di dalam transaksi.');
        self::view($db);
        // Gabungkan semua baris SKU termasuk bonus. DP sendiri sudah ada di reservasi.
        $q = $db->prepare("SELECT d.inventory_id FROM sales_items d
            JOIN sales_transactions t ON t.id=d.sale_id
            LEFT JOIN servisku_free_stock f ON f.id=d.inventory_id
            WHERE d.sale_id=? AND d.inventory_id IS NOT NULL
            GROUP BY d.inventory_id, t.payment_status, f.available
            HAVING f.available IS NULL OR MIN(d.quantity) <= 0 OR
                f.available < CASE WHEN t.payment_status='dp' THEN 0 ELSE SUM(d.quantity) END
            LIMIT 1");
        $q->execute([$saleId]);
        if ($q->fetchColumn() !== false) {
            throw new DomainException('Stok bebas tidak cukup. Periksa jumlah, reservasi servis, dan bonus sebelum membayar.');
        }
    }

    public static function checkService(PDO $db, int $id): void
    {
        if (!$db->inTransaction()) throw new LogicException('Pemeriksaan stok servis harus di dalam transaksi.');
        self::view($db);
        $q = $db->prepare("SELECT d.inventory_id FROM service_details d
            LEFT JOIN servisku_free_stock f ON f.id=d.inventory_id
            WHERE d.service_id=? AND d.inventory_id IS NOT NULL
              AND (d.quantity <= 0 OR f.available IS NULL OR f.available < 0) LIMIT 1");
        $q->execute([$id]);
        if ($q->fetchColumn() !== false) throw new DomainException('Stok tidak cukup untuk semua reservasi servis dan retail.');
    }

    // Pemicu bersifat lokal untuk koneksi permintaan perubahan part, stok, atau status.
    // Kasir menguji seluruh isi nota dalam transaksi sebelum mengurangi stok fisik.
    public static function serialTables(PDO $db): array
    {
        // Nama tabel dan kolom SQL hanya dari daftar ini.
        $known = [];
        foreach (['inventory_serials', 'inventory_serial_numbers', 'serial_numbers', 'item_serials'] as $table) {
            $fields = array_column($db->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name');
            if (!in_array('inventory_id', $fields, true)) continue;
            $serial = array_values(array_intersect(['serial_number', 'serial', 'sn'], $fields))[0] ?? null;
            if ($serial) $known[$table] = $serial;
        }
        return $known;
    }

    public static function guardSerials(PDO $db): void
    {
        foreach (self::serialTables($db) as $table => $serial) {
            foreach (['insert' => 'INSERT', 'edit' => "UPDATE OF inventory_id, $serial"] as $key => $op) {
                $db->exec("CREATE TEMP TRIGGER IF NOT EXISTS guard_serial_{$table}_{$key}
                    AFTER $op ON main.$table
                    WHEN NEW.inventory_id IS NULL OR TRIM(COALESCE(NEW.$serial,''))=''
                        OR (SELECT COUNT(*) FROM $table WHERE inventory_id=NEW.inventory_id
                          AND LOWER(TRIM($serial))=LOWER(TRIM(NEW.$serial))) > 1
                    BEGIN SELECT RAISE(ABORT,'Nomor seri kosong atau sudah digunakan pada barang ini.'); END");
            }
        }
    }

    public static function guardEdits(PDO $db): void
    {
        self::view($db);
        self::guardSerials($db);
        $canInstall = in_array('stock_state', array_column($db->query('PRAGMA table_info(service_details)')->fetchAll(PDO::FETCH_ASSOC), 'name'), true);
        foreach (['INSERT','UPDATE','DELETE'] as $op) {
            $sides = $op === 'UPDATE' ? ['OLD','NEW'] : [$op === 'INSERT' ? 'NEW' : 'OLD'];
            // Setelah DP hanya metadata pemasangan part yang sudah dipesan boleh berubah.
            $guard = $op === 'UPDATE' && $canInstall ? "AND NOT (payment_status='dp'
                AND OLD.stock_state IS 'dipesan' AND NEW.stock_state IS 'terpasang'
                AND OLD.is_promo_item IS 0 AND NEW.is_promo_item IS 0
                AND NEW.id IS OLD.id AND NEW.service_id IS OLD.service_id AND NEW.inventory_id IS OLD.inventory_id
                AND NEW.quantity IS OLD.quantity AND NEW.used_sn IS OLD.used_sn AND NEW.notes IS OLD.notes
                AND NEW.sell_price IS OLD.sell_price AND NEW.buy_price IS OLD.buy_price AND NEW.cost_price IS OLD.cost_price)" : '';
            foreach ($sides as $side) {
                $db->exec("CREATE TEMP TRIGGER IF NOT EXISTS guard_part_{$op}_{$side}
                    BEFORE $op ON main.service_details
                    WHEN EXISTS (SELECT 1 FROM services WHERE id=$side.service_id
                        AND payment_status IN ('dp','lunas') $guard)
                    BEGIN SELECT RAISE(ABORT,'Rincian nota DP atau lunas sudah terkunci.'); END");
            }
            if ($op === 'DELETE') continue;
            $db->exec("CREATE TEMP TRIGGER IF NOT EXISTS guard_free_{$op}
                AFTER $op ON main.service_details
                WHEN NEW.inventory_id IS NOT NULL AND (
                    NEW.quantity IS NULL OR NEW.quantity <= 0 OR
                    NOT EXISTS (SELECT 1 FROM servisku_free_stock WHERE id=NEW.inventory_id AND available >= 0)
                )
                BEGIN SELECT RAISE(ABORT,'Stok bebas tidak cukup untuk reservasi ini.'); END");
        }
        $db->exec("CREATE TEMP TRIGGER IF NOT EXISTS guard_adjustment
            BEFORE UPDATE OF stock ON main.inventory
            WHEN NEW.stock < OLD.stock AND (NEW.stock < 0 OR EXISTS (
                SELECT 1 FROM servisku_free_stock WHERE id=OLD.id AND OLD.stock - NEW.stock > available
            ))
            BEGIN SELECT RAISE(ABORT,'Penyesuaian memakai stok yang sudah dipesan.'); END");
        $db->exec("CREATE TEMP TRIGGER IF NOT EXISTS guard_cancel_paid
            BEFORE UPDATE OF status, deleted_at ON main.services
            WHEN ((NEW.status='batal' AND OLD.status <> 'batal')
                OR (NEW.deleted_at IS NOT NULL AND OLD.deleted_at IS NULL))
                AND OLD.payment_status IN ('dp','lunas')
            BEGIN SELECT RAISE(ABORT,'Selesaikan koreksi pembayaran sebelum membatalkan nota.'); END");
        $db->exec("CREATE TEMP TRIGGER IF NOT EXISTS guard_reopen
            AFTER UPDATE OF status, deleted_at ON main.services
            WHEN (OLD.status='batal' OR OLD.deleted_at IS NOT NULL)
                AND NEW.status <> 'batal' AND NEW.deleted_at IS NULL
                AND EXISTS (SELECT 1 FROM service_details d JOIN servisku_free_stock f ON f.id=d.inventory_id
                            WHERE d.service_id=NEW.id AND f.available < 0)
            BEGIN SELECT RAISE(ABORT,'Stok reservasi sudah dipakai nota lain.'); END");
    }
}
