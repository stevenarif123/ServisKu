<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/checkout.php';
require_once BASE_PATH . '/includes/stock-units.php';

requireAuth();
if (!isKasir()) jsonError('Akses kasir diperlukan.', 403);
$action = $_GET['action'] ?? '';
$actor = (int)currentUser()['id'];

function correctionText(mixed $value): string
{
    if (!is_string($value) || trim($value) === '' || strlen($value) > 600) {
        throw new DomainException('Lengkapi nomor, alasan, rujukan bukti atau catatan keputusan.');
    }
    return trim($value);
}

// Hanya dua sumber nota. Perhitungan diulang di bawah kunci tulis saat mengajukan dan memutuskan.
function correctionInvoice(string $source, string $number, ?int $pending = null): array
{
    $service = $source === 'service';
    if (!$service && $source !== 'sale') throw new DomainException('Jenis nota tidak valid.');
    $column = $service ? 'service_id' : 'sale_id';
    $doc = db_one($service
        ? "SELECT id,service_number AS number,payment_status,payment_method,paid_amount AS paid
            FROM services WHERE service_number=? AND deleted_at IS NULL AND status<>'batal' AND dp_amount=paid_amount"
        : "SELECT id,sale_number AS number,payment_status,payment_method,paid_total AS paid
            FROM sales_transactions WHERE sale_number=? AND status<>'voided'", [$number]);
    if (!$doc || !in_array($doc['payment_status'], ['dp','lunas'], true)) {
        throw new DomainException('Nota dengan DP atau status lunas tidak ditemukan.');
    }
    $id = (int)$doc['id'];
    Checkout::checkBalance($source, $id, (int)$doc['paid'], [], $pending);
    $doc['source'] = $source;
    $doc['refunded'] = Checkout::refunded($source, $id);
    $doc['balance'] = (int)$doc['paid'] - $doc['refunded'];
    $doc['kind'] = $doc['payment_status'] === 'dp' ? 'refund_dp' : 'return';
    $doc['lines'] = db_query($service
        ? 'SELECT d.id,d.inventory_id,i.name,d.used_sn AS sn,d.quantity,d.sell_price,
                d.sell_price*d.quantity AS value,d.stock_state FROM service_details d
                JOIN inventory i ON i.id=d.inventory_id WHERE service_id=?'
        : 'SELECT id,inventory_id,item_name AS name,serial_number AS sn,quantity,sell_price,line_total AS value,
                NULL AS stock_state FROM sales_items WHERE sale_id=? AND inventory_id IS NOT NULL', [$id]);
    $doc['installed'] = in_array('terpasang', array_column($doc['lines'], 'stock_state'), true);
    $totals = db_query("SELECT line_id,SUM(quantity) AS returned FROM payment_corrections
        WHERE $column=? AND status='approved' GROUP BY line_id", [$id]);
    $returned = array_column($totals,'returned','line_id');
    foreach ($doc['lines'] as &$line) {
        $line['returned'] = (int)($returned[$line['id']] ?? 0);
        $line['available'] = (int)$line['quantity'] - $line['returned'];
    }
    return $doc;
}

function validateCorrection(array $doc, array $data): ?array
{
    $amount = Checkout::amount($data['amount'] ?? null);
    $qty = Checkout::amount($data['quantity'] ?? 0);
    $state = $data['disposition'] ?? '';
    if (($data['kind'] ?? '') !== $doc['kind'] || $amount > $doc['balance']) {
        throw new DomainException('Jenis koreksi atau nominal tidak sesuai dengan saldo nota.');
    }
    if ($doc['kind'] === 'refund_dp') {
        if (!$amount || $qty || isset($data['line_id']) || $amount !== $doc['balance']
            || $state !== ($doc['installed'] ? 'karantina' : 'lepas_reservasi')) {
            throw new DomainException('Kembalikan seluruh DP, lepaskan pesanan dan karantina part terpasang.');
        }
        return null;
    }
    if (!$qty || !in_array($state, ['tersedia','karantina'], true)) {
        throw new DomainException('Pilih jumlah dan kondisi barang retur.');
    }
    $lineId = Checkout::amount($data['line_id'] ?? null);
    foreach ($doc['lines'] as $line) {
        if ((int)$line['id'] !== $lineId) continue;
        if ($qty > $line['available']) throw new DomainException('Jumlah retur melebihi sisa barang pada nota.');
        // Alokasikan potongan per baris dengan pembulatan kumulatif, termasuk bonus bernilai nol.
        $before = $line['returned'];
        $cap = floor($line['value'] * ($before+$qty) / $line['quantity'])
            - floor($line['value'] * $before / $line['quantity']);
        if ($amount > $cap) throw new DomainException('Nominal melebihi nilai barang yang diretur.');
        return $line;
    }
    throw new DomainException('Barang tidak ditemukan pada nota asal.');
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        Checkout::requireSchema();
        if ($action === 'lookup') {
            jsonSuccess(correctionInvoice($_GET['source'] ?? '', correctionText($_GET['number'] ?? null)));
        }
        $rows = db_query("SELECT c.id,c.kind,c.quantity,c.amount,c.method,c.disposition,c.reason,c.evidence,
            c.requested_by,c.created_at,c.status,c.decided_at,c.decision_note,
            COALESCE(s.service_number,t.sale_number) AS number,
            COALESCE(i.name,r.item_name) AS item,COALESCE(d.used_sn,r.serial_number) AS sn,
            u.full_name AS requester,a.full_name AS reviewer
            FROM payment_corrections c
            LEFT JOIN services s ON s.id=c.service_id LEFT JOIN sales_transactions t ON t.id=c.sale_id
            LEFT JOIN service_details d ON d.service_id=c.service_id AND d.id=c.line_id
            LEFT JOIN inventory i ON i.id=d.inventory_id
            LEFT JOIN sales_items r ON r.sale_id=c.sale_id AND r.id=c.line_id
            JOIN users u ON u.id=c.requested_by LEFT JOIN users a ON a.id=c.decided_by
            ORDER BY (c.status='pending') DESC,c.id DESC LIMIT 100");
        foreach ($rows as &$row) {
            $row['can_decide'] = $row['status']==='pending' && isAdmin() && (int)$row['requested_by'] !== $actor;
        }
        jsonSuccess($rows);
    } catch (DomainException $e) {
        jsonError($e->getMessage(), 409);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonError('Metode tidak diizinkan.', 405);
$data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
if ($action === 'request') {
    Checkout::run('correction.request', $data, static function () use ($data,$actor) {
        $doc = correctionInvoice($data['source'] ?? '', correctionText($data['number'] ?? null));
        $line = validateCorrection($doc, $data);
        if ($line && Checkout::amount($data['expected_returned'] ?? null) !== $line['returned']) {
            throw new DomainException('Jumlah retur sudah berubah. Muat ulang nota.');
        }
        $entry = [
            $doc['source'].'_id'=>$doc['id'], 'kind'=>$doc['kind'], 'line_id'=>$line['id'] ?? null,
            'quantity'=>(int)($data['quantity'] ?? 0), 'amount'=>(int)$data['amount'],
            'method'=>Checkout::method($data['method'] ?? null), 'disposition'=>$data['disposition'],
            'reason'=>correctionText($data['reason'] ?? null), 'evidence'=>correctionText($data['evidence'] ?? null),
            'requested_by'=>$actor, 'request_id'=>$data['request_id'],
        ];
        $id = db_insert('payment_corrections', $entry);
        logAudit('create', 'payment_corrections', $id, null, [
            'status'=>'pending','amount'=>$entry['amount'],'quantity'=>$entry['quantity'],
        ]);
        return [['id'=>$id,'status'=>'pending'], 'Pengajuan tersimpan. Tunggu keputusan admin lain.'];
    });
}

if ($action === 'decide') {
    if (!isAdmin()) jsonError('Hanya admin yang dapat memberi keputusan.', 403);
    Checkout::run('correction.decide', $data, static function () use ($data,$actor) {
        $id = Checkout::amount($data['id'] ?? null);
        $row = db_one("SELECT c.*,COALESCE(s.service_number,t.sale_number) AS number
            FROM payment_corrections c LEFT JOIN services s ON s.id=c.service_id
            LEFT JOIN sales_transactions t ON t.id=c.sale_id WHERE c.id=? AND c.status='pending'", [$id]);
        if (!$row) throw new DomainException('Pengajuan tidak ditemukan atau sudah diputuskan.');
        if ((int)$row['requested_by'] === $actor) throw new DomainException('Pengaju tidak dapat memutuskan koreksi sendiri.');
        $decision = $data['status'] ?? '';
        if (!in_array($decision, ['approved','rejected'], true)) throw new DomainException('Keputusan tidak valid.');
        $update = ['status'=>$decision, 'decided_by'=>$actor, 'decided_at'=>gmdate('Y-m-d H:i:s'),
            'decision_note'=>correctionText($data['decision_note'] ?? null)];
        if ($decision === 'approved') {
            $source = $row['service_id'] ? 'service' : 'sale';
            $doc = correctionInvoice($source, $row['number'], $id);
            $invoice = (int)$doc['id'];
            $line = validateCorrection($doc, $row);
            if ($line) {
                StockUnits::returnLine($source, $invoice, $line, $row);
            } elseif ($source === 'service') {
                StockUnits::service($invoice,'release');
                db_exec("UPDATE services SET status='batal',payment_status='dikembalikan',version=version+1
                    WHERE id=?", [$invoice]);
                db_insert('service_logs', ['service_id'=>$invoice, 'type'=>'status','new_value'=>'batal',
                    'message'=>'Pengembalian DP lewat koreksi #'.$id,'user_id'=>$actor]);
            } else {
                StockUnits::retail($invoice,true,false,true);
                db_update('sales_transactions', ['status'=>'voided','payment_status'=>'dikembalikan',
                    'voided_at'=>date('Y-m-d H:i:s')], 'id=?', [$invoice]);
            }
            if ($row['amount'] > 0) {
                Checkout::requireOpenShift();
                $update['finance_log_id'] = db_insert('finance_logs', [
                    'type'=>'pengembalian','description'=>'Koreksi #'.$id.' · '.$row['number'],
                    'amount'=>$row['amount'],'period'=>date('Y-m'),'user_id'=>$actor,
                ]);
            }
        }
        if (db_update('payment_corrections', $update, "id=? AND status='pending'", [$id]) !== 1) {
            throw new DomainException('Pengajuan sudah diputuskan.');
        }
        logAudit('update','payment_corrections',$id,['status'=>'pending'],['status'=>$decision,'amount'=>$row['amount']]);
        return [['id'=>$id,'status'=>$decision], $decision==='approved' ? 'Koreksi disetujui dan dicatat.' : 'Pengajuan ditolak.'];
    });
}
jsonError('Aksi tidak dikenal.', 400);
