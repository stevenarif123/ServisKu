<?php
// =============================================================================
// ServisKu - API: Laporan Keuangan
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? 'ringkasan';

if ($method !== 'GET') jsonError('Method tidak diizinkan', 405);

require_once BASE_PATH . '/includes/reports.php';

if ($action !== 'customer_ltv') {
    $period = $_GET['period'] ?? date('Y-m');
    $months = $action === 'monthly_comparison' ? min(24,max(2,(int)($_GET['months'] ?? 6)))
        : ($action === 'ringkasan' ? 12 : 1);
    try {
        $range = $action === 'transaksi';
        $report = new ShopReport($period, $months, $range ? ($_GET['from'] ?? null) : null,
            $range ? ($_GET['to'] ?? null) : null, $action !== 'monthly_comparison');
    } catch (DomainException | TypeError $e) {
        jsonError('Periode atau rentang laporan tidak valid.',422);
    }
    if ($action === 'transaksi') {
        $rows = $report->transactions(trim($_GET['search'] ?? ''),trim($_GET['status'] ?? ''),trim($_GET['channel'] ?? ''));
        $pag = paginate(count($rows), (int)($_GET['page'] ?? 1),25);
        jsonSuccess(['rows'=>array_slice($rows,$pag['offset'],$pag['per_page']),'pagination'=>$pag,'total_rows'=>count($rows)]);
    }
    $result = match ($action) {
        'ringkasan'=>$report->overview(),
        'pengeluaran'=>array_values(array_filter($report->rows,static fn($r)=>$r['kind']==='pengeluaran')),
        'profit_margin'=>$report->profit(),
        'technician_performance'=>['period'=>$period,'technicians'=>$report->technicians],
        'monthly_comparison'=>['months'=>$months,'data'=>array_values($report->months)],
        default=>null,
    };
    if ($result === null) jsonError('Jenis laporan tidak dikenal.',400);
    jsonSuccess($result);
}

// ── Customer Lifetime Value ───────────────────────────────────────────────────
if ($action === 'customer_ltv') {
    $limit = min(50, max(10, (int)($_GET['limit'] ?? 20)));

    $rows = db_query(
        "SELECT c.id, c.name, c.phone, c.total_services,
                COUNT(s.id) AS service_count,
                COALESCE(SUM(CASE WHEN s.payment_status = 'lunas' THEN s.paid_amount ELSE 0 END), 0) AS total_spent,
                COALESCE(AVG(CASE WHEN s.payment_status = 'lunas' THEN s.paid_amount ELSE NULL END), 0) AS avg_spend,
                MIN(s.created_at) AS first_service,
                MAX(s.created_at) AS last_service
         FROM customer_directory c
         LEFT JOIN services s ON s.customer_id = c.id AND s.deleted_at IS NULL
         GROUP BY c.id
         HAVING total_spent > 0
         ORDER BY total_spent DESC
         LIMIT ?",
        [$limit]
    );

    $totalCustomerSpend = array_sum(array_column($rows, 'total_spent'));
    $avgLTV = count($rows) > 0 ? $totalCustomerSpend / count($rows) : 0;

    jsonSuccess([
        'customers'     => $rows,
        'summary'       => [
            'total_customers_with_spend' => count($rows),
            'total_revenue_from_top'     => $totalCustomerSpend,
            'avg_ltv'                    => round($avgLTV, 0),
        ],
    ]);
}

jsonSuccess([], 'Tidak ada data');
