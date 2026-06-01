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

$period    = $_GET['period'] ?? date('Y-m');  // YYYY-MM
$dateFrom  = $_GET['from']   ?? date('Y-m-01');
$dateTo    = $_GET['to']     ?? date('Y-m-d');

// ── Ringkasan Bulan Ini ───────────────────────────────────────────────────────
if ($action === 'ringkasan') {
    $period = $_GET['period'] ?? date('Y-m');

    $pendapatan = db_one(
        "SELECT COALESCE(SUM(paid_amount), 0) AS total, COUNT(*) AS jumlah
         FROM services WHERE payment_status = 'lunas' AND strftime('%Y-%m', paid_at) = ?",
        [$period]
    );

    $hpp = db_one(
        "SELECT COALESCE(SUM(sd.buy_price * sd.quantity), 0) AS total
         FROM service_details sd
         JOIN services s ON s.id = sd.service_id
         WHERE s.payment_status = 'lunas' AND strftime('%Y-%m', s.paid_at) = ?",
        [$period]
    );

    $pengeluaran = db_one(
        "SELECT COALESCE(SUM(amount), 0) AS total
         FROM finance_logs WHERE type = 'pengeluaran' AND strftime('%Y-%m', created_at) = ?",
        [$period]
    );

    $outstandingCount = db_one(
        "SELECT COUNT(*) AS c, COALESCE(SUM(total_bill - COALESCE(dp_amount,0)), 0) AS total
         FROM services WHERE payment_status != 'lunas' AND status NOT IN ('batal', 'diambil')"
    );

    $laba    = (float)$pendapatan['total'] - (float)$hpp['total'] - (float)$pengeluaran['total'];
    $margin  = $pendapatan['total'] > 0 ? round($laba / $pendapatan['total'] * 100, 1) : 0;

    // Trend 12 bulan terakhir
    $trend = db_query(
        "SELECT strftime('%Y-%m', paid_at) AS month,
                COALESCE(SUM(paid_amount), 0) AS revenue,
                COUNT(*) AS count
         FROM services WHERE payment_status = 'lunas' AND paid_at >= date('now','-12 months')
         GROUP BY month ORDER BY month ASC"
    );

    // Top teknisi bulan ini
    $topTech = db_query(
        "SELECT u.full_name, COUNT(s.id) AS jumlah, COALESCE(SUM(s.paid_amount), 0) AS revenue
         FROM services s JOIN users u ON u.id = s.technician_id
         WHERE s.payment_status = 'lunas' AND strftime('%Y-%m', s.paid_at) = ?
         GROUP BY s.technician_id ORDER BY revenue DESC LIMIT 5",
        [$period]
    );

    // Metode pembayaran
    $payMethods = db_query(
        "SELECT payment_method, COUNT(*) AS jumlah, SUM(paid_amount) AS total
         FROM services WHERE payment_status = 'lunas' AND strftime('%Y-%m', paid_at) = ?
         GROUP BY payment_method",
        [$period]
    );

    jsonSuccess([
        'period'          => $period,
        'pendapatan'      => (float)$pendapatan['total'],
        'jumlah_servis'   => (int)$pendapatan['jumlah'],
        'hpp'             => (float)$hpp['total'],
        'pengeluaran'     => (float)$pengeluaran['total'],
        'laba_bersih'     => $laba,
        'margin_persen'   => $margin,
        'outstanding'     => ['count' => (int)$outstandingCount['c'], 'total' => (float)$outstandingCount['total']],
        'trend'           => $trend,
        'top_technicians' => $topTech,
        'pay_methods'     => $payMethods,
    ]);
}

// ── Daftar Transaksi ─────────────────────────────────────────────────────────
if ($action === 'transaksi') {
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 25;
    $search  = trim($_GET['search'] ?? '');
    $status  = trim($_GET['status'] ?? 'lunas');

    $where  = ["s.payment_status = ?"];
    $params = [$status];

    if ($dateFrom && $dateTo) {
        $where[]  = "date(s.paid_at) BETWEEN ? AND ?";
        $params[] = $dateFrom;
        $params[] = $dateTo;
    }
    if ($search) {
        $where[]  = "(s.service_number LIKE ? OR c.name LIKE ?)";
        $params[] = "%{$search}%";
        $params[] = "%{$search}%";
    }

    $whereStr = 'WHERE ' . implode(' AND ', $where);
    $total    = db_one("SELECT COUNT(*) as c FROM services s JOIN customers c ON c.id = s.customer_id {$whereStr}", $params)['c'];
    $pag      = paginate($total, $page, $perPage);

    $rows = db_query(
        "SELECT s.id, s.service_number, s.total_bill, s.paid_amount, s.dp_amount,
                s.payment_method, s.payment_status, s.paid_at, s.service_fee,
                s.device_type, s.device_brand, s.device_model,
                c.name AS customer_name, u.full_name AS technician_name
         FROM services s
         JOIN customers c ON c.id = s.customer_id
         LEFT JOIN users u ON u.id = s.technician_id
         {$whereStr}
         ORDER BY s.paid_at DESC, s.id DESC
         LIMIT ? OFFSET ?",
        [...$params, $perPage, $pag['offset']]
    );
    jsonSuccess(['rows' => $rows, 'pagination' => $pag, 'total_rows' => $total]);
}

// ── Pengeluaran ───────────────────────────────────────────────────────────────
if ($action === 'pengeluaran') {
    $rows = db_query(
        "SELECT fl.*, u.full_name AS user_name
         FROM finance_logs fl JOIN users u ON u.id = fl.user_id
         WHERE fl.type = 'pengeluaran' AND strftime('%Y-%m', fl.created_at) = ?
         ORDER BY fl.created_at DESC",
        [$period]
    );
    jsonSuccess($rows);
}

// ── Laporan Profit Margin ─────────────────────────────────────────────────────
if ($action === 'profit_margin') {
    $period = $_GET['period'] ?? date('Y-m');

    // Profit per servis
    $services = db_query(
        "SELECT s.id, s.service_number, s.paid_amount, s.service_fee, s.discount,
                s.total_parts_cost, s.total_parts_modal, s.paid_at,
                c.name AS customer_name,
                u.full_name AS technician_name
         FROM services s
         JOIN customers c ON c.id = s.customer_id
         LEFT JOIN users u ON u.id = s.technician_id
         WHERE s.payment_status = 'lunas' AND strftime('%Y-%m', s.paid_at) = ?
         ORDER BY s.paid_at DESC",
        [$period]
    );

    $totalRevenue = 0;
    $totalHPP = 0;
    $totalProfit = 0;
    $rows = [];

    foreach ($services as $s) {
        $revenue = (float)$s['paid_amount'];
        $hpp = (float)($s['total_parts_modal'] ?? 0);
        $profit = $revenue - $hpp;
        $marginPct = $revenue > 0 ? round($profit / $revenue * 100, 1) : 0;

        $totalRevenue += $revenue;
        $totalHPP += $hpp;
        $totalProfit += $profit;

        $rows[] = [
            'id'              => $s['id'],
            'service_number'  => $s['service_number'],
            'customer_name'   => $s['customer_name'],
            'technician_name' => $s['technician_name'],
            'revenue'         => $revenue,
            'hpp'             => $hpp,
            'service_fee'     => (float)$s['service_fee'],
            'profit'          => $profit,
            'margin_pct'      => $marginPct,
            'paid_at'         => $s['paid_at'],
        ];
    }

    // Profit dari retail
    $retailProfit = db_one(
        "SELECT COALESCE(SUM(si.sell_price * si.quantity), 0) AS revenue,
                COALESCE(SUM(si.buy_price * si.quantity), 0) AS hpp
         FROM sales_items si
         JOIN sales_transactions st ON st.id = si.sale_id
         WHERE st.payment_status = 'lunas' AND strftime('%Y-%m', st.paid_at) = ?",
        [$period]
    );

    $retailRevenue = (float)($retailProfit['revenue'] ?? 0);
    $retailHPP = (float)($retailProfit['hpp'] ?? 0);

    $overallMargin = ($totalRevenue + $retailRevenue) > 0
        ? round(($totalProfit + $retailRevenue - $retailHPP) / ($totalRevenue + $retailRevenue) * 100, 1)
        : 0;

    jsonSuccess([
        'period'          => $period,
        'services'        => $rows,
        'summary'         => [
            'total_revenue'    => $totalRevenue,
            'total_hpp'        => $totalHPP,
            'total_profit'     => $totalProfit,
            'avg_margin_pct'   => $totalRevenue > 0 ? round($totalProfit / $totalRevenue * 100, 1) : 0,
            'service_count'    => count($rows),
        ],
        'retail'          => [
            'revenue'  => $retailRevenue,
            'hpp'      => $retailHPP,
            'profit'   => $retailRevenue - $retailHPP,
        ],
        'overall_margin_pct' => $overallMargin,
    ]);
}

// ── Laporan Performa Teknisi ──────────────────────────────────────────────────
if ($action === 'technician_performance') {
    $period = $_GET['period'] ?? date('Y-m');

    $technicians = db_query(
        "SELECT u.id, u.full_name,
                COUNT(s.id) AS total_services,
                SUM(CASE WHEN s.payment_status = 'lunas' THEN 1 ELSE 0 END) AS completed,
                COALESCE(SUM(CASE WHEN s.payment_status = 'lunas' THEN s.paid_amount ELSE 0 END), 0) AS revenue,
                COALESCE(SUM(CASE WHEN s.payment_status = 'lunas' THEN s.total_parts_modal ELSE 0 END), 0) AS hpp,
                COALESCE(AVG(CASE
                    WHEN s.completed_at IS NOT NULL AND s.created_at IS NOT NULL
                    THEN CAST((julianday(s.completed_at) - julianday(s.created_at)) AS REAL)
                    ELSE NULL
                END), 0) AS avg_days_to_complete
         FROM users u
         LEFT JOIN services s ON s.technician_id = u.id
             AND strftime('%Y-%m', s.created_at) = ?
             AND s.deleted_at IS NULL
         WHERE u.role = 'teknisi' AND u.is_active = 1
         GROUP BY u.id
         ORDER BY revenue DESC",
        [$period]
    );

    $rows = array_map(function($t) {
        $revenue = (float)$t['revenue'];
        $hpp = (float)$t['hpp'];
        $profit = $revenue - $hpp;
        return [
            'id'                   => $t['id'],
            'full_name'            => $t['full_name'],
            'total_services'       => (int)$t['total_services'],
            'completed'            => (int)$t['completed'],
            'revenue'              => $revenue,
            'profit'               => $profit,
            'avg_days_to_complete' => round((float)$t['avg_days_to_complete'], 1),
        ];
    }, $technicians);

    jsonSuccess([
        'period'      => $period,
        'technicians' => $rows,
    ]);
}

// ── Perbandingan Bulanan ──────────────────────────────────────────────────────
if ($action === 'monthly_comparison') {
    $months = (int)($_GET['months'] ?? 6);
    $months = max(2, min(24, $months));

    $data = db_query(
        "SELECT strftime('%Y-%m', paid_at) AS month,
                COUNT(*) AS jumlah_servis,
                COALESCE(SUM(paid_amount), 0) AS pendapatan,
                COALESCE(SUM(total_parts_modal), 0) AS hpp
         FROM services
         WHERE payment_status = 'lunas'
           AND paid_at >= date('now', 'localtime', '-' || ? || ' months')
           AND deleted_at IS NULL
         GROUP BY month
         ORDER BY month ASC",
        [$months]
    );

    // Pengeluaran per bulan
    $expenses = db_query(
        "SELECT strftime('%Y-%m', created_at) AS month,
                COALESCE(SUM(amount), 0) AS pengeluaran
         FROM finance_logs
         WHERE type = 'pengeluaran'
           AND created_at >= date('now', 'localtime', '-' || ? || ' months')
         GROUP BY month
         ORDER BY month ASC",
        [$months]
    );

    // Retail per bulan
    $retail = db_query(
        "SELECT strftime('%Y-%m', paid_at) AS month,
                COUNT(*) AS jumlah_retail,
                COALESCE(SUM(paid_total), 0) AS pendapatan_retail
         FROM sales_transactions
         WHERE payment_status = 'lunas'
           AND paid_at >= date('now', 'localtime', '-' || ? || ' months')
         GROUP BY month
         ORDER BY month ASC",
        [$months]
    );

    $expenseMap = [];
    foreach ($expenses as $e) $expenseMap[$e['month']] = (float)$e['pengeluaran'];

    $retailMap = [];
    foreach ($retail as $r) $retailMap[$r['month']] = [
        'jumlah' => (int)$r['jumlah_retail'],
        'pendapatan' => (float)$r['pendapatan_retail'],
    ];

    $result = array_map(function($d) use ($expenseMap, $retailMap) {
        $month = $d['month'];
        $pendapatan = (float)$d['pendapatan'];
        $hpp = (float)$d['hpp'];
        $pengeluaran = $expenseMap[$month] ?? 0;
        $retailData = $retailMap[$month] ?? ['jumlah' => 0, 'pendapatan' => 0];
        $totalPendapatan = $pendapatan + $retailData['pendapatan'];
        $laba = $totalPendapatan - $hpp - $pengeluaran;

        return [
            'month'              => $month,
            'jumlah_servis'      => (int)$d['jumlah_servis'],
            'jumlah_retail'      => $retailData['jumlah'],
            'pendapatan_servis'  => $pendapatan,
            'pendapatan_retail'  => $retailData['pendapatan'],
            'total_pendapatan'   => $totalPendapatan,
            'hpp'                => $hpp,
            'pengeluaran'        => $pengeluaran,
            'laba_bersih'        => $laba,
            'margin_pct'         => $totalPendapatan > 0 ? round($laba / $totalPendapatan * 100, 1) : 0,
        ];
    }, $data);

    jsonSuccess([
        'months' => $months,
        'data'   => $result,
    ]);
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
         FROM customers c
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
