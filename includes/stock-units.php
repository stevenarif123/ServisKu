<?php
declare(strict_types=1);

// Semua perubahan unit harus mengikuti transaksi nota atau mutasi yang sama.
final class StockUnits
{
    public static function requireSchema(): void
    {
        if (!db_one("SELECT 1 FROM sqlite_master WHERE type='table' AND name='stock_events'")
            || !db_one("SELECT 1 FROM schema_migrations WHERE version=3 AND name='stock_events'")) {
            throw new DomainException('Skema stok v3 belum tersedia. Hubungi admin sebelum mengubah stok.');
        }
    }

    private static function record(int $item, ?int $serial, string $kind, int $qty,
        string $source, int $id, ?int $detail): void
    {
        db_insert('stock_events', [
            'inventory_id' => $item, 'serial_id' => $serial, 'kind' => $kind,
            'quantity' => $qty, 'reference_type' => $source, 'reference_id' => $id,
            'detail_id' => $detail, 'user_id' => currentUser()['id'],
        ]);
    }

    private static function find(int $item, string $sn): ?array
    {
        $matches = db_query("SELECT id, serial_number, status, sold_service_id, sold_at FROM serial_numbers
            WHERE inventory_id=? AND LOWER(TRIM(serial_number))=LOWER(TRIM(?)) LIMIT 2", [$item, $sn]);
        if (count($matches) > 1) throw new DomainException('Nomor seri ganda pada data lama. Periksa persediaan.');
        return $matches[0] ?? null;
    }

    // Setiap baris berserial mewakili tepat satu unit. Gunakan ejaan SN dari persediaan.
    public static function line(array $item, int $qty, mixed $input, string $expected = 'tersedia'): ?array
    {
        if (!is_string($input) && $input !== null) throw new DomainException('Format nomor seri tidak valid.');
        $sn = trim((string)$input);
        if (!$item['has_serial']) {
            if ($sn !== '') throw new DomainException('Barang ini tidak menggunakan nomor seri.');
            return null;
        }
        if ($qty !== 1 || $sn === '' || preg_match('/[[:cntrl:]]/', $sn)) {
            throw new DomainException('Masukkan satu nomor seri per unit dan per baris.');
        }
        $unit = self::find((int)$item['id'], $sn);
        if (!$unit || $unit['status'] !== $expected || $unit['sold_service_id'] !== null || $unit['sold_at'] !== null) {
            throw new DomainException('Nomor seri tidak tersedia atau statusnya berubah.');
        }
        return $unit;
    }

    // Stok awal, penyesuaian, pengeluaran manual dan penerimaan PO.
    public static function adjust(array $item, int $delta, mixed $input, int $movementId): void
    {
        if (!db()->inTransaction()) throw new LogicException('Mutasi unit harus dalam transaksi.');
        self::requireSchema();
        if (is_string($input)) $input = trim($input) === '' ? [] : preg_split('/\R/', trim($input));
        if (!is_array($input) || count($input) !== ($item['has_serial'] ? abs($delta) : 0)) {
            throw new DomainException('Jumlah nomor seri harus sesuai dengan perubahan stok berserial.');
        }
        $id = (int)$item['id'];
        foreach ($input as $value) {
            if (!is_string($value) || trim($value) === '' || preg_match('/[[:cntrl:]]/', trim($value))) {
                throw new DomainException('Nomor seri kosong atau tidak valid.');
            }
            $sn = trim($value);
            if ($delta > 0) {
                if (self::find($id, $sn)) throw new DomainException('Nomor seri sudah tercatat pada barang ini.');
                $serial = db_insert('serial_numbers', ['inventory_id'=>$id, 'serial_number'=>$sn, 'status'=>'tersedia']);
                self::record($id, $serial, 'masuk', 1, 'stock', $movementId, null);
            } else {
                $unit = self::line($item, 1, $sn);
                self::move($id, $unit, 1, 'keluar', 'stock', $movementId, null);
            }
        }
    }

    private static function move(int $item, ?array $unit, int $qty, ?string $next,
        string $source, int $id, ?int $detail, ?int $correction = null): void
    {
        if (!db()->inTransaction()) throw new LogicException('Perubahan unit harus dalam transaksi.');
        $serial = $unit['id'] ?? null;
        if ($unit && $unit['status'] !== 'tersedia') {
            $last = db_one('SELECT * FROM stock_events WHERE serial_id=? ORDER BY id DESC LIMIT 1', [$serial]);
            if (!$last || $last['kind'] !== $unit['status'] || $last['reference_type'] !== $source
                || (int)$last['reference_id'] !== $id || (int)$last['detail_id'] !== $detail) {
                throw new DomainException('Nomor seri terikat ke rincian lain. Periksa riwayat unit.');
            }
        }
        // DP lanjutan hanya memeriksa pemilik reservasi.
        if ($next === null) return;
        if ($unit) {
            $sold = $next === 'terjual';
            $changed = db_update('serial_numbers', [
                'status' => $next === 'dilepas' ? 'tersedia' : $next,
                'sold_service_id' => $sold && $source === 'service' ? $id : null,
                'sold_at' => $sold ? date('Y-m-d H:i:s') : null,
            ], 'id=? AND inventory_id=? AND status=?', [$serial, $item, $unit['status']]);
            if ($changed !== 1) throw new DomainException('Status nomor seri telah berubah.');
        }
        self::record($item, $serial, $next, $qty, $correction ? 'correction' : $source, $correction ?? $id, $detail);
    }

    public static function reservePart(array $item, ?array $unit, int $qty, int $service, int $detail): void
    {
        self::move((int)$item['id'], $unit, $qty, 'dipesan', 'service', $service, $detail);
    }

    public static function service(int $service, string $action, ?int $detail = null): void
    {
        self::requireSchema();
        $rows = db_query('SELECT d.*, i.has_serial FROM service_details d
            JOIN inventory i ON i.id=d.inventory_id WHERE d.service_id=?' .
            ($detail === null ? '' : ' AND d.id=?'), $detail === null ? [$service] : [$service, $detail]);
        if ($detail !== null && !$rows) throw new DomainException('Rincian part tidak ditemukan.');
        foreach ($rows as $row) {
            $state = $row['stock_state'];
            if (!$state && ($row['has_serial'] || $row['used_sn'] !== null || in_array($action, ['release','install'], true))) {
                throw new DomainException('Status pemasangan lama belum diketahui. Periksa riwayat part dahulu.');
            }
            if ($action === 'install' && $state !== 'dipesan') throw new DomainException('Part sudah dipasang.');
            $item = (int)$row['inventory_id'];
            $qty = (int)$row['quantity'];
            $unit = self::line(['id'=>$item, 'has_serial'=>$row['has_serial']], $qty, $row['used_sn'], $state ?? 'dipesan');
            $next = match ($action) {
                'install' => 'terpasang',
                'release' => $state === 'terpasang' ? 'karantina' : 'dilepas',
                'settle' => 'terjual',
                'check' => null,
            };
            self::move($item, $unit, $qty, $next, 'service', $service, (int)$row['id']);
        }
    }

    public static function returnLine(string $source, int $id, array $line, array $correction): void
    {
        self::requireSchema();
        $item = (int)$line['inventory_id'];
        $detail = (int)$line['id'];
        $qty = (int)$correction['quantity'];
        $stock = db_one('SELECT stock,has_serial FROM inventory WHERE id=?', [$item]);
        $sn = trim((string)$line['sn']);
        $unit = $sn === '' ? null : self::find($item, $sn);
        $sold = db_one("SELECT serial_id,quantity FROM stock_events WHERE kind='terjual'
            AND inventory_id=? AND reference_type=? AND reference_id=? AND detail_id=?", [$item,$source,$id,$detail]);
        if (!$stock || !$sold || (int)$sold['quantity'] !== (int)$line['quantity']
            || (bool)$stock['has_serial'] !== ($sn !== '')
            || ($sn !== '' && (!$unit || $unit['status'] !== 'terjual' || $qty !== 1))
            || ($unit['id'] ?? null) !== $sold['serial_id']) {
            throw new DomainException('Riwayat penjualan barang atau nomor seri tidak sesuai.');
        }
        $ref = (int)$correction['id'];
        $state = $correction['disposition'] === 'tersedia' ? 'dilepas' : 'karantina';
        self::move($item, $unit, $qty, $state, $source, $id, $detail, $ref);
        $before = (int)$stock['stock'];
        if (db_exec('UPDATE inventory SET stock=stock+? WHERE id=? AND stock=?', [$qty,$item,$before]) !== 1) {
            throw new DomainException('Stok berubah saat retur.');
        }
        db_insert('stock_transactions', [
            'inventory_id'=>$item, 'type'=>'retur', 'quantity'=>$qty,
            'stock_before'=>$before, 'stock_after'=>$before+$qty,
            'reference_type'=>'correction', 'reference_id'=>$ref,
            'unit_price'=>$line['sell_price'], 'notes'=>'Retur #'.$ref.' · '.$correction['disposition'],
            'user_id'=>currentUser()['id'],
        ]);
    }

    public static function retail(int $sale, bool $held, bool $settled, bool $release = false): void
    {
        self::requireSchema();
        $rows = db_query('SELECT d.*, i.has_serial FROM sales_items d JOIN inventory i ON i.id=d.inventory_id
            WHERE d.sale_id=?', [$sale]);
        foreach ($rows as $row) {
            $item = (int)$row['inventory_id'];
            $qty = (int)$row['quantity'];
            $unit = self::line(['id'=>$item, 'has_serial'=>$row['has_serial']], $qty, $row['serial_number'],
                $held ? 'dipesan' : 'tersedia');
            self::move($item, $unit, $qty, $release ? 'dilepas' : ($settled ? 'terjual' : ($held ? null : 'dipesan')),
                'sale', $sale, (int)$row['id']);
        }
    }
}
