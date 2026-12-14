<?php
// =============================================================================
// ServisKu - API: Finance Logs (Pengeluaran manual)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

require_once BASE_PATH . '/includes/checkout.php';
requireRole(['admin', 'kasir']);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    require_once BASE_PATH . '/includes/reports.php';
    try {
        $month = ShopReport::month($_GET['period'] ?? date('Y-m'));
    } catch (DomainException | TypeError $e) {
        jsonError('Periode tidak valid.',422);
    }
    $end = $month->modify('+1 month');
    $utc = new DateTimeZone('UTC');
    $type = $_GET['type'] ?? '';
    $joins = $times = [];
    $tables = array_column(db_query("SELECT name FROM sqlite_master WHERE type='table'"),'name');
    foreach (['payment_journal'=>'created_at','payment_corrections'=>'decided_at','finance_events'=>'recorded_at'] as $table=>$column) {
        if (!in_array($table,$tables,true)) continue;
        $joins[] = "LEFT JOIN $table ON $table.finance_log_id=fl.id";
        $times[] = "$table.$column";
    }
    $time = count($times)>1 ? 'COALESCE('.implode(',',$times).')' : ($times[0] ?? 'NULL');
    $rows = db_query(
        "SELECT fl.*,u.full_name AS user_name,$time AS utc_time FROM finance_logs fl
         JOIN users u ON u.id=fl.user_id ".implode(' ',$joins)."
         WHERE ($time>=? AND $time<?) OR ($time IS NULL AND fl.created_at>=? AND fl.created_at<?)",
        [$month->setTimezone($utc)->format('Y-m-d H:i:s'),$end->setTimezone($utc)->format('Y-m-d H:i:s'),
         $month->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')]
    );
    foreach ($rows as &$row) {
        if ($row['utc_time'] !== null) {
            $row['created_at'] = (new DateTimeImmutable($row['utc_time'],$utc))->setTimezone($month->getTimezone())->format('Y-m-d H:i:s');
        } elseif ($row['type']==='pengeluaran' && stripos($row['description'],'Penerimaan PO #')===0) {
            $row['type'] = 'persediaan';
        }
        $row['period'] = $month->format('Y-m');
        unset($row['utc_time']);
    }
    unset($row);
    if ($type !== '') $rows = array_values(array_filter($rows,static fn($r)=>$r['type']===$type));
    usort($rows,static fn($a,$b)=>[$b['created_at'],$b['id']] <=> [$a['created_at'],$a['id']]);
    jsonSuccess($rows);
}

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $type = trim($data['type'] ?? 'pengeluaran');
    if ($type !== 'pengeluaran') jsonError('Hanya pengeluaran manual yang dapat ditambahkan.');
    $desc = trim($data['description'] ?? '');
    if ($desc === '') jsonError('Keterangan wajib diisi.');
    if (stripos($desc,'Penerimaan PO #') === 0) jsonError('Gunakan penerimaan pada PO.');
    $save = static function () use ($data,$desc) {
        Checkout::requireOpenShift();
        $amt = Checkout::amount($data['amount'] ?? null);
        if (!$amt) throw new DomainException('Jumlah harus lebih dari 0.');
        $id = Checkout::postFinance('pengeluaran',$desc,$amt,Checkout::method($data['method'] ?? 'tunai'),
            null,$data['request_id'] ?? null);
        logAudit('create','finance_logs',$id,null,['type'=>'pengeluaran','amount'=>$amt]);
        return [['id'=>$id],'Beban usaha tercatat.'];
    };
    if (isset($data['request_id'])) Checkout::run('expense.add',$data,$save);
    // Dukungan formulir pengeluaran lama.
    try {
        db()->beginTransaction();
        [$result,$message] = $save();
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        jsonError($e instanceof DomainException ? $e->getMessage() : 'Beban gagal disimpan.',409);
    }
    jsonSuccess($result,$message);
}

if ($method === 'DELETE') {
    requireRole(['admin']);
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonError('ID wajib diisi');
    $existing = db_one("SELECT id, type, description, amount, user_id, created_at FROM finance_logs WHERE id = ?", [$id]);
    if (!$existing) jsonError('Catatan tidak ditemukan', 404);
    if ($existing['type'] !== 'pengeluaran' || stripos($existing['description'],'Penerimaan PO #')===0 ||
        (db_one("SELECT 1 FROM sqlite_master WHERE name='payment_journal'") &&
            db_one('SELECT 1 FROM payment_journal WHERE finance_log_id=?', [$id]))) {
        jsonError('Catatan pembayaran dan koreksi tidak dapat dihapus.', 409);
    }
    try {
        db()->beginTransaction();
        if (db_one("SELECT 1 FROM sqlite_master WHERE name='cash_shifts'") &&
            db_one("SELECT 1 FROM cash_shifts WHERE closed_at IS NOT NULL AND finance_start<?
                AND NOT EXISTS(SELECT 1 FROM cash_shifts x WHERE x.id>cash_shifts.id AND x.finance_start<?)",[$id,$id])) {
            throw new DomainException('Pengeluaran sudah ditutup dalam giliran.');
        }
        if (db_delete('finance_logs', "id=? AND type='pengeluaran' AND description NOT LIKE 'Penerimaan PO #%'", [$id]) !== 1) {
            throw new DomainException('Catatan berubah. Muat ulang laporan.');
        }
        logAudit('delete', 'finance_logs', $id, $existing, null);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        jsonError($e instanceof DomainException ? $e->getMessage() : 'Beban gagal dihapus.',409);
    }
    jsonSuccess(null, 'Catatan dihapus');
}

jsonError('Method tidak diizinkan', 405);
