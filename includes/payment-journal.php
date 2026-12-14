<?php
declare(strict_types=1);

final class PaymentJournal
{
    public const FIELDS = ['id','service_id','sale_id','finance_log_id','sales_payment_id',
        'tendered','received','change_amount','method','payment_status','receipt_photo',
        'received_by','request_id','created_at'];

    public static function install(PDO $db): void
    {
        $db->exec("CREATE TABLE payment_journal (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            service_id INTEGER REFERENCES services(id),
            sale_id INTEGER REFERENCES sales_transactions(id),
            finance_log_id INTEGER UNIQUE REFERENCES finance_logs(id),
            sales_payment_id INTEGER UNIQUE REFERENCES sales_payments(id),
            tendered INTEGER NOT NULL CHECK(tendered >= 0),
            received INTEGER NOT NULL CHECK(received >= 0),
            change_amount INTEGER NOT NULL CHECK(change_amount >= 0),
            method TEXT NOT NULL,
            payment_status TEXT NOT NULL CHECK(payment_status IN ('dp','lunas')),
            receipt_photo TEXT,
            received_by INTEGER NOT NULL REFERENCES users(id),
            request_id TEXT NOT NULL UNIQUE,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CHECK ((service_id IS NULL) <> (sale_id IS NULL)),
            CHECK (tendered = received + change_amount)
        )");
        $db->exec('CREATE INDEX payment_journal_service ON payment_journal(service_id, id)');
        $db->exec('CREATE INDEX payment_journal_sale ON payment_journal(sale_id, id)');
    }

    public static function record(PDO $db, array $entry): void
    {
        if (!$db->inTransaction()) throw new LogicException('Jurnal harus disimpan dalam transaksi kasir.');
        if ($entry['change_amount'] > 0 && !in_array(strtolower(trim((string)$entry['method'])), ['tunai', 'cash'], true)) {
            throw new DomainException('Pembayaran nontunai tidak boleh menghasilkan kembalian.');
        }
        if (!$db->query("SELECT 1 FROM schema_migrations WHERE version = 2 AND name = 'payment_journal'")->fetchColumn()) {
            throw new DomainException('Jurnal pembayaran belum siap.');
        }

        $request = trim((string)($entry['request_id'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $request)) {
            throw new InvalidArgumentException('ID pembayaran tidak valid.');
        }
        $stmt = $db->prepare("INSERT INTO payment_journal
            (service_id, sale_id, finance_log_id, sales_payment_id, tendered, received,
             change_amount, method, payment_status, receipt_photo, received_by, request_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $entry['service_id'] ?? null, $entry['sale_id'] ?? null,
            $entry['finance_log_id'] ?? null, $entry['sales_payment_id'] ?? null,
            $entry['tendered'], $entry['received'], $entry['change_amount'],
            $entry['method'], $entry['payment_status'], $entry['receipt_photo'] ?? null,
            $entry['received_by'], $request,
        ]);
    }
}
