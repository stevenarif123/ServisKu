<?php
declare(strict_types=1);

// Satu transaksi SQLite untuk permintaan, pembayaran atau koreksi, audit, dan hasilnya.
final class Checkout
{
    private ?string $newProof = null;

    public static function validateProof(?array $file): array
    {
        if (!$file || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
            || !is_uploaded_file($file['tmp_name']) || $file['size'] > MAX_UPLOAD_SIZE) {
            throw new DomainException('Bukti pembayaran gagal diunggah. Gunakan gambar maksimal 5 MB.');
        }
        $mime = @getimagesize($file['tmp_name'])['mime'] ?? '';
        $ext = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime] ?? null;
        if (!$ext) throw new DomainException('Isi berkas harus berupa gambar JPG, PNG atau WEBP.');
        $file['name'] = 'proof.' . $ext;
        $file['type'] = $mime;
        return $file;
    }

    public function saveRetailProof(int $sale, ?array $file): string
    {
        $file = self::validateProof($file);
        $path = handleImageUpload($file, 'payment-proofs/sale_' . $sale);
        if (!$path) throw new DomainException('Gagal menyimpan bukti pembayaran retail.');
        return $this->newProof = $path;
    }

    public static function requireSchema(): void
    {
        if (!db_one("SELECT 1 FROM sqlite_master WHERE type='table' AND name='schema_migrations'")
            || !db_one("SELECT 1 FROM schema_migrations WHERE version=4 AND name='checkout_and_corrections'")) {
            throw new DomainException('Skema pembayaran v4 belum tersedia. Hubungi admin.');
        }
    }

    public static function run(string $operation, array $data, callable $save): never
    {
        $key = $data['request_id'] ?? null;
        if (!is_string($key) || !preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $key)) {
            jsonError('ID permintaan wajib diisi. Muat ulang halaman kasir.', 422);
        }
        $transaction = new self();
        $actor = (int)currentUser()['id'];
        $pdo = db();
        try {
            self::requireSchema();
            ksort($data);
            $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
            $pdo->beginTransaction();
            // Penulisan pertama memperoleh kunci sebelum membaca saldo, harga, atau status.
            $inserted = db_exec('INSERT INTO checkout_requests(request_id,operation,actor_id,fingerprint)
                VALUES(?,?,?,?) ON CONFLICT(request_id) DO NOTHING', [$key,$operation,$actor,$hash]);
            if (!$inserted) {
                $row = db_one('SELECT * FROM checkout_requests WHERE request_id=?', [$key]);
                if (!$row || $row['operation'] !== $operation || (int)$row['actor_id'] !== $actor
                    || !hash_equals($row['fingerprint'], $hash) || !$row['response']) {
                    throw new DomainException('ID permintaan sudah dipakai untuk transaksi atau petugas lain.');
                }
                $response = json_decode($row['response'], true, 512, JSON_THROW_ON_ERROR);
            } else {
                if (db_one('SELECT 1 FROM payment_journal WHERE request_id=?', [$key])) {
                    throw new DomainException('ID pembayaran lama sudah digunakan. Periksa riwayat nota.');
                }
                if (in_array($operation,['service.pay','sale.pay','po.pay'],true)) self::requireOpenShift();
                [$result, $message] = $save($transaction);
                $result['request_id'] = $key;
                $response = ['data'=>$result, 'message'=>$message];
                if (db_exec('UPDATE checkout_requests SET response=? WHERE request_id=?',
                    [json_encode($response, JSON_THROW_ON_ERROR),$key]) !== 1) {
                    throw new RuntimeException('Hasil transaksi gagal disimpan.');
                }
            }
            $pdo->commit();
            if ($inserted && $operation==='sale.pay') $_SESSION['retail_print'][$result['sale_id']]=$key;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($transaction->newProof !== null) deleteUploadedFile($transaction->newProof);
            if ($e instanceof DomainException || $e instanceof InvalidArgumentException) {
                jsonError($e->getMessage(), 409);
            }
            error_log('Transaksi ' . $operation . ' gagal (' . $e::class . ', kode ' . $e->getCode() . ')');
            jsonError('Transaksi gagal disimpan. Periksa nota lalu coba lagi.', 500);
        }
        jsonSuccess($response['data'], $response['message']);
    }

    public static function requireOpenShift(): void
    {
        if (db_one('SELECT 1 FROM schema_migrations WHERE version=7')
            && !db_one('SELECT 1 FROM cash_shifts WHERE closed_at IS NULL')) {
            throw new DomainException('Buka giliran kas sebelum mencatat transaksi.');
        }
    }

    public static function checkBalance(string $source, int $id, int $paid, array $data, ?int $pending = null): void
    {
        $column = $source === 'service' ? 'service_id' : 'sale_id';
        if (db_one("SELECT 1 FROM payment_corrections WHERE $column=? AND status='pending' AND id<>?", [$id,$pending ?? 0])) {
            throw new DomainException('Ada pengajuan koreksi yang belum diputuskan.');
        }
        if (isset($data['expected_paid']) && (int)$data['expected_paid'] !== $paid) {
            throw new DomainException('Saldo pembayaran berubah. Muat ulang nota sebelum menerima uang.');
        }
        $journal = db_one("SELECT COALESCE(SUM(received),0) AS paid FROM payment_journal WHERE $column=?", [$id]);
        if ($paid !== (int)$journal['paid']) {
            throw new DomainException('Saldo dan jurnal berbeda. Periksa pembayaran lama sebelum melanjutkan.');
        }
    }

    public static function postFinance(string $type, string $description, int $amount, ?string $method,
        ?int $poId = null, ?string $request = null): int
    {
        if (!db()->inTransaction()) throw new LogicException('Gunakan transaksi untuk mencatat keuangan.');
        if (!db_one("SELECT 1 FROM sqlite_master WHERE type='table' AND name='finance_events'")) {
            throw new DomainException('Skema keuangan v5 diperlukan. Hubungi admin.');
        }
        $id = db_insert('finance_logs', ['type'=>$type,'description'=>$description,'amount'=>$amount,
            'user_id'=>currentUser()['id'],'period'=>date('Y-m'),'created_at'=>date('Y-m-d H:i:s')]);
        db_insert('finance_events',['finance_log_id'=>$id,'po_id'=>$poId,'method'=>$method,'request_id'=>$request]);
        return $id;
    }

    public static function refunded(string $source, int $id): int
    {
        if (!db_one("SELECT 1 FROM sqlite_master WHERE type='table' AND name='payment_corrections'")) return 0;
        $column = $source === 'service' ? 'service_id' : 'sale_id';
        return (int)db_one("SELECT COALESCE(SUM(amount),0) AS total FROM payment_corrections
            WHERE $column=? AND status='approved'", [$id])['total'];
    }

    public static function editService(int $id, array $fields): ?int
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $locked = db_exec("UPDATE services SET version=version+1 WHERE id=? AND deleted_at IS NULL
                AND status NOT IN ('batal','diambil') AND payment_status='belum_bayar'", [$id]);
            if (!$locked) throw new DomainException('Nota sudah ditutup atau terkunci setelah pembayaran.');
            $old = db_one('SELECT * FROM services WHERE id=?', [$id]);
            if (array_key_exists('service_fee', $fields) || array_key_exists('discount', $fields)) {
                $parts = db_one('SELECT COALESCE(SUM(quantity*sell_price),0) AS total
                    FROM service_details WHERE service_id=?', [$id]);
                $fields['service_fee'] = self::amount($fields['service_fee'] ?? $old['service_fee']);
                require_once __DIR__.'/service-workflow.php';
                ServiceWorkflow::verify($id,$fields['service_fee']);
                $fields['discount'] = self::amount($fields['discount'] ?? $old['discount']);
                $fields['total_bill'] = max(0, (int)$parts['total'] + $fields['service_fee'] - $fields['discount']);
            }
            db_update('services', $fields, 'id=?', [$id]);
            logAudit('update','services',$id,$old,$fields);
            $pdo->commit();
            return $fields['total_bill'] ?? null;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function method(mixed $value): string
    {
        if (!in_array($value, ['tunai','transfer','qris','debit','kredit','lainnya'], true)) {
            throw new DomainException('Metode pembayaran tidak valid.');
        }
        return $value;
    }

    public static function amount(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value) && !is_float($value))
            || filter_var($value, FILTER_VALIDATE_INT) === false || $value < 0 || $value > 9007199254740991) {
            throw new DomainException('Nominal harus berupa rupiah bulat yang tidak negatif.');
        }
        return (int)$value;
    }
}
