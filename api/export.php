<?php
// =============================================================================
// ServisKu - API: Export Data (CSV)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);

$method = $_SERVER['REQUEST_METHOD'];
if ($method !== 'GET') jsonError('Method tidak diizinkan', 405);

$type = $_GET['type'] ?? '';

// ── Helper: Output CSV ────────────────────────────────────────────────────────
function outputCSV(string $filename, array $headers, array $rows): never {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache, no-store, must-revalidate');

    $output = fopen('php://output', 'w');
    // BOM untuk Excel agar baca UTF-8 dengan benar
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, $headers, ',', '"', '');
    foreach ($rows as $row) {
        $row = array_map(static function ($value) {
            if (is_string($value) && preg_match('/^\\s*[=+@-]/', $value)) return "'".$value;
            return $value;
        }, $row);
        fputcsv($output, $row, ',', '"', '');
    }
    fclose($output);
    exit;
}

// ── Export Servis ─────────────────────────────────────────────────────────────
if ($type === 'services') {
    $status   = trim($_GET['status'] ?? '');
    $dateFrom = $_GET['from'] ?? date('Y-m-01');
    $dateTo   = $_GET['to']   ?? date('Y-m-d');

    $where  = ["s.deleted_at IS NULL AND date(s.created_at) BETWEEN ? AND ?"];
    $params = [$dateFrom, $dateTo];

    if ($status) {
        $where[]  = "s.status = ?";
        $params[] = $status;
    }

    $whereStr = 'WHERE ' . implode(' AND ', $where);
    $rows = db_query(
        "SELECT s.service_number, s.created_at, s.status, s.priority,
                c.name AS customer_name, c.phone AS customer_phone,
                s.device_type, s.device_brand, s.device_model,
                s.complaint, s.service_fee, s.total_parts_cost, s.discount,
                s.total_bill, s.paid_amount, s.dp_amount, s.payment_status,
                s.payment_method, s.paid_at,
                u.full_name AS technician_name
         FROM services s
         JOIN customers c ON c.id = s.customer_id
         LEFT JOIN users u ON u.id = s.technician_id
         {$whereStr}
         ORDER BY s.created_at DESC",
        $params
    );

    $csvRows = array_map(fn($r) => [
        $r['service_number'],
        $r['created_at'],
        getStatusLabel($r['status']),
        getPriorityLabel($r['priority']),
        $r['customer_name'],
        $r['customer_phone'],
        $r['device_type'],
        $r['device_brand'],
        $r['device_model'],
        $r['complaint'],
        $r['technician_name'] ?? '-',
        $r['service_fee'],
        $r['total_parts_cost'],
        $r['discount'],
        $r['total_bill'],
        $r['dp_amount'],
        $r['paid_amount'],
        getPaymentStatusLabel($r['payment_status']),
        $r['payment_method'] ?? '-',
        $r['paid_at'] ?? '-',
    ], $rows);

    outputCSV(
        "servis_{$dateFrom}_{$dateTo}.csv",
        ['No Servis', 'Tanggal Masuk', 'Status', 'Prioritas', 'Pelanggan', 'Telepon',
         'Tipe Device', 'Merk', 'Model', 'Keluhan', 'Teknisi',
         'Biaya Jasa', 'Total Part', 'Diskon', 'Total Tagihan', 'DP', 'Dibayar',
         'Status Bayar', 'Metode Bayar', 'Tanggal Bayar'],
        $csvRows
    );
}

// ── Export Inventory ──────────────────────────────────────────────────────────
if ($type === 'inventory') {
    $rows = db_query(
        "SELECT sku, name, category, unit, stock, min_stock, buy_price, sell_price, location, has_serial
         FROM inventory WHERE is_active = 1
         ORDER BY category ASC, name ASC"
    );

    $csvRows = array_map(fn($r) => [
        $r['sku'],
        $r['name'],
        $r['category'],
        $r['unit'],
        $r['stock'],
        $r['min_stock'],
        $r['buy_price'],
        $r['sell_price'],
        $r['location'],
        $r['has_serial'] ? 'Ya' : 'Tidak',
    ], $rows);

    outputCSV(
        "inventory_" . date('Ymd') . ".csv",
        ['SKU', 'Nama', 'Kategori', 'Satuan', 'Stok', 'Min Stok', 'Harga Beli', 'Harga Jual', 'Lokasi', 'Serial'],
        $csvRows
    );
}

// ── Export Keuangan ───────────────────────────────────────────────────────────
if ($type === 'finance') {
    require_once BASE_PATH . '/includes/reports.php';
    try {
        $report = new ShopReport($_GET['period'] ?? date('Y-m'));
    } catch (DomainException | TypeError $e) {
        jsonError('Periode laporan tidak valid.',422);
    }
    $csvRows = [];
    foreach ($report->rows as $r) {
        $csvRows[] = [
            $r['paid_at'], $r['legacy'] ? 'Lokal lama' : SHOP_TIMEZONE, $r['channel'], $r['kind'], $r['number'],
            $r['event_id'], $r['finance_log_id'], $r['stock_ids'], $r['payment_method'], $r['user_name'],
            $r['description'] ?: $r['customer_name'], $r['tendered'], $r['change_amount'], $r['received'],
            $r['refunded'], $r['net'], $r['revenue'], $r['hpp'], $r['gross_profit'], $r['expense'],
            $r['operating_profit'], $r['inventory_receipt'], $r['supplier_payment'],
        ];
    }
    outputCSV("keuangan_{$report->period}.csv", [
        'Tanggal','Zona','Kanal','Jenis','Nota','ID sumber','ID keuangan','ID mutasi stok','Metode','Petugas',
        'Keterangan','Diserahkan','Kembalian','Diterima','Dana kembali','Penerimaan bersih','Penjualan','HPP',
        'Laba kotor','Beban','Hasil usaha','Persediaan masuk','Pembayaran pemasok',
    ], $csvRows);
}

// ── Export Pelanggan ──────────────────────────────────────────────────────────
if ($type === 'customers') {
    $rows = db_query(
        "SELECT name, phone, email, address, total_services, created_at
         FROM customer_directory ORDER BY name ASC"
    );

    $csvRows = array_map(fn($r) => [
        $r['name'],
        $r['phone'],
        $r['email'] ?? '-',
        $r['address'] ?? '-',
        $r['total_services'],
        $r['created_at'],
    ], $rows);

    outputCSV(
        "pelanggan_" . date('Ymd') . ".csv",
        ['Nama', 'Telepon', 'Email', 'Alamat', 'Total Servis', 'Terdaftar Sejak'],
        $csvRows
    );
}

// ── Export Transaksi Retail ───────────────────────────────────────────────────
if ($type === 'sales') {
    $dateFrom = $_GET['from'] ?? date('Y-m-01');
    $dateTo   = $_GET['to']   ?? date('Y-m-d');

    $rows = db_query(
        "SELECT st.sale_number, st.created_at, st.status, st.payment_status,
                st.grand_total, st.paid_total, st.payment_method, st.paid_at,
                COALESCE(c.name, 'Pelanggan Umum') AS customer_name,
                u.full_name AS cashier_name
         FROM sales_transactions st
         LEFT JOIN customers c ON c.id = st.customer_id
         LEFT JOIN users u ON u.id = st.cashier_id
         WHERE date(st.created_at) BETWEEN ? AND ?
           AND st.status != 'voided'
         ORDER BY st.created_at DESC",
        [$dateFrom, $dateTo]
    );

    $csvRows = array_map(fn($r) => [
        $r['sale_number'],
        $r['created_at'],
        $r['customer_name'],
        $r['status'],
        $r['payment_status'],
        $r['grand_total'],
        $r['paid_total'],
        $r['payment_method'] ?? '-',
        $r['paid_at'] ?? '-',
        $r['cashier_name'],
    ], $rows);

    outputCSV(
        "penjualan_{$dateFrom}_{$dateTo}.csv",
        ['No Transaksi', 'Tanggal', 'Pelanggan', 'Status', 'Status Bayar',
         'Grand Total', 'Dibayar', 'Metode', 'Tanggal Bayar', 'Kasir'],
        $csvRows
    );
}

jsonError('Tipe export tidak valid. Gunakan: services, inventory, finance, customers, sales', 400);
