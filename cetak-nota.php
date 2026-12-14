<?php
// =============================================================================
// ServisKu - Cetak Nota (Penerimaan / Pembayaran)
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/qrcode.php';

requireAuth();

$id = (int) ($_GET['id'] ?? 0);
if (!$id) { http_response_code(400); die('ID servis tidak valid'); }
$printType = strtolower(trim((string) ($_GET['type'] ?? 'penerimaan')));
$isPaymentReceipt = in_array($printType, ['pembayaran', 'payment', 'kasir'], true);

$service = db_one(
    "SELECT s.*, c.name AS customer_name, c.phone AS customer_phone,
            c.email AS customer_email, c.address AS customer_address,
            u.full_name AS technician_name,
            r.full_name AS received_by_name
     FROM services s
     JOIN customers c ON c.id = s.customer_id
     LEFT JOIN users u ON u.id = s.technician_id
     LEFT JOIN users r ON r.id = s.received_by
     WHERE s.id = ? AND s.deleted_at IS NULL", [$id]
);

if (!$service) { http_response_code(404); die('Servis tidak ditemukan'); }

$handoff=db_one("SELECT 1 FROM sqlite_master WHERE name='service_handoffs'") ? db_one('SELECT h.*, u.full_name FROM service_handoffs h JOIN users u ON u.id=h.actor_id WHERE service_id=?',[$id]) : null;
$parts     = db_query(
    "SELECT sd.*, i.name AS part_name, i.category
     FROM service_details sd JOIN inventory i ON i.id = sd.inventory_id
     WHERE sd.service_id = ? ORDER BY sd.installed_at", [$id]
);

$checklist  = $service['checklist_condition'] ? json_decode($service['checklist_condition'], true) : [];
$photos     = $service['photos'] ? json_decode($service['photos'], true) : [];
$shopName   = get_setting('shop_name', APP_NAME);
$shopAddr   = get_setting('shop_address', '');
$shopPhone  = get_setting('shop_phone', '');
$intake = db_one("SELECT 1 FROM sqlite_master WHERE name='service_intakes'")
    ? db_one('SELECT terms,terms_version FROM service_intakes WHERE service_id=?',[$id]) : null;
$tcText = $intake['terms'] ?? 'Arsip syarat untuk tiket lama tidak tersedia.';

// Generate QR Code URL (berisi service_number untuk scan di kasir)
$qrUrl = null;
if (function_exists('generateQRCode')) {
    $qrUrl = generateQRCode($service['service_number']);
}

$unit = trim(($service['device_brand'] ?? '') . ' ' . ($service['device_model'] ?? ''));
if (empty($unit)) $unit = $service['device_type'];

$partsTotal = 0.0;
foreach ($parts as $p) {
    $partsTotal += ((float) ($p['sell_price'] ?? 0)) * ((int) ($p['quantity'] ?? 0));
}
$serviceFee = (float) ($service['service_fee'] ?? 0);
$discount = (float) ($service['discount'] ?? 0);
$computedTotalBill = max(0, $partsTotal + $serviceFee - $discount);
$totalBill = max((float) ($service['total_bill'] ?? 0), $computedTotalBill);
$paidAmount = (float) ($service['paid_amount'] ?? 0);
$remainingBill = $service['status'] === 'batal' ? 0 : max(0, $totalBill - $paidAmount);
$paymentDateText = !empty($service['paid_at']) ? formatDate((string) $service['paid_at']) : 'Belum tercatat';

$paymentHistory = [];
if ($isPaymentReceipt) {
    $corrections = db_one("SELECT 1 FROM sqlite_master WHERE name='payment_corrections'")
        ? db_query("SELECT id,kind,amount,quantity,method,decided_at FROM payment_corrections
            WHERE service_id=? AND status='approved' ORDER BY id", [$id]) : [];
    $refunded = array_sum(array_column($corrections,'amount'));
    $paymentHistory = db_one("SELECT 1 FROM sqlite_master WHERE name='payment_journal'")
        ? db_query("SELECT j.received AS amount, f.created_at, f.description, u.full_name AS cashier_name
            FROM payment_journal j JOIN finance_logs f ON f.id=j.finance_log_id
            JOIN users u ON u.id=j.received_by WHERE j.service_id=? ORDER BY j.id", [$id]) : [];
    if (!$paymentHistory) {
        $label = 'Pembayaran servis ' . $service['service_number'];
        $paymentHistory = db_query("SELECT f.amount,f.created_at,f.description,u.full_name AS cashier_name
            FROM finance_logs f LEFT JOIN users u ON u.id=f.user_id
            WHERE f.type='pendapatan' AND f.description IN (?,?,?) ORDER BY f.id",
            [$label, $label.' (DP)', $label.' (Lunas)']);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $isPaymentReceipt ? 'Nota Pembayaran' : 'Nota Penerimaan' ?>
        <?= htmlspecialchars($service['service_number']) ?> — <?= htmlspecialchars($shopName) ?>
    </title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/print.css">
    <style>
        /* Screen style untuk nota sebelum print */
        body { background: var(--bg-base); }

        .nota-wrapper {
            max-width: 794px;
            margin: 0 auto;
            padding: var(--sp-lg);
        }

        .nota-card {
            background: white;
            color: black;
            border-radius: var(--r-lg);
            overflow: hidden;
            box-shadow: var(--shadow-lg);
        }

        .nota-inner {
            padding: 24px;
        }

        /* Print action bar */
        .print-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: var(--sp-md);
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: var(--r-md);
            padding: var(--sp-md) var(--sp-lg);
        }

        @media print {
            .print-bar, .no-print { display: none !important; }
            .nota-wrapper { max-width: 100%; padding: 0; margin: 0; }
            .nota-card { box-shadow: none; border-radius: 0; }
        }
    </style>
<link media="screen" rel="stylesheet" href="<?=BASE_URL?>/assets/css/desk.css?v=<?=filemtime(BASE_PATH.'/assets/css/desk.css')?>"></head>
<body class="sk-print cetak-nota">
<div class="nota-wrapper">

    <!-- Action Bar (hanya tampil di layar, tidak tercetak) -->
    <div class="print-bar no-print">
        <div style="display:flex;align-items:center;gap:var(--sp-md);">
            <a href="<?= BASE_URL ?>/index.php" style="color:var(--text-muted);font-size:0.85rem;">← Beranda</a>
            <span style="color:var(--text-muted)">|</span>
            <a href="<?= BASE_URL ?>/workshop.php?id=<?= $id ?>" style="color:var(--text-muted);font-size:0.85rem;">Workshop</a>
        </div>
        <div style="display:flex;gap:var(--sp-sm);">
            <?php if (!$isPaymentReceipt && !empty($service['customer_phone'])): ?>
            <?php
                require_once BASE_PATH . '/includes/wa-helper.php';
                $serviceData = array_merge($service, ['customer_name' => $service['customer_name']]);
                $waLink = generateWALinkForService($serviceData, 'status_antrian');
            ?>
            <a href="<?= $waLink ?>" target="_blank" class="btn btn-wa btn-sm">Kirim WA</a>
            <?php endif; ?>
            <button onclick="window.print()" class="btn btn-primary btn-sm">Cetak nota</button>
        </div>
    </div>

    <!-- Nota Content -->
    <div class="nota-card">
        <div class="nota-inner print-page">

            <!-- Header Toko -->
            <div class="nota-header">
                <div class="shop-name" style="font-size:18pt;font-weight:800;letter-spacing:-0.02em;">
                    🛠️ <?= htmlspecialchars($shopName) ?>
                </div>
                <?php if ($shopAddr): ?>
                <div class="shop-address"><?= htmlspecialchars($shopAddr) ?></div>
                <?php endif; ?>
                <?php if ($shopPhone): ?>
                <div class="shop-phone">📞 <?= htmlspecialchars($shopPhone) ?></div>
                <?php endif; ?>
            </div>

            <!-- Title Nota -->
            <div class="nota-title"><?= $isPaymentReceipt ? 'NOTA PEMBAYARAN SERVIS' : 'NOTA PENERIMAAN SERVIS' ?></div>

            <!-- Meta Info -->
            <div class="nota-meta">
                <div>
                    <div class="meta-row">
                        <span class="meta-key">No. Servis</span>
                        <span>: <strong><?= htmlspecialchars($service['service_number']) ?></strong></span>
                    </div>
                    <?php if ($isPaymentReceipt): ?>
                        <div class="meta-row">
                            <span class="meta-key">Tanggal Bayar</span>
                            <span>: <?= htmlspecialchars($paymentDateText) ?></span>
                        </div>
                        <div class="meta-row">
                            <span class="meta-key">Status Bayar</span>
                            <span>: <strong><?= htmlspecialchars(getPaymentStatusLabel((string) ($service['payment_status'] ?? 'belum_bayar'))) ?></strong></span>
                        </div>
                        <div class="meta-row">
                            <span class="meta-key">Metode</span>
                            <span>: <?= htmlspecialchars(ucfirst((string) ($service['payment_method'] ?: '—'))) ?></span>
                        </div>
                    <?php else: ?>
                        <div class="meta-row">
                            <span class="meta-key">Tanggal Masuk</span>
                            <span>: <?= formatDate($service['created_at']) ?></span>
                        </div>
                        <div class="meta-row">
                            <span class="meta-key">Diterima Oleh</span>
                            <span>: <?= htmlspecialchars($service['received_by_name'] ?? '—') ?></span>
                        </div>
                        <?php if ($service['technician_name']): ?>
                        <div class="meta-row">
                            <span class="meta-key">Teknisi</span>
                            <span>: <?= htmlspecialchars($service['technician_name']) ?></span>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <div>
                    <div class="meta-row">
                        <span class="meta-key">Pelanggan</span>
                        <span>: <strong><?= htmlspecialchars($service['customer_name']) ?></strong></span>
                    </div>
                    <div class="meta-row">
                        <span class="meta-key">No. HP</span>
                        <span>: <?= htmlspecialchars($service['customer_phone']) ?></span>
                    </div>
                    <?php if ($service['customer_address']): ?>
                    <div class="meta-row">
                        <span class="meta-key">Alamat</span>
                        <span>: <?= htmlspecialchars(truncate($service['customer_address'], 40)) ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Data Perangkat -->
            <div class="nota-section-title"><?= $isPaymentReceipt ? 'RINGKASAN SERVIS & PEMBAYARAN' : 'DATA PERANGKAT' ?></div>
            <div class="nota-meta">
                <div>
                    <div class="meta-row">
                        <span class="meta-key">Tipe</span>
                        <span>: <?= htmlspecialchars(ucfirst($service['device_type'])) ?></span>
                    </div>
                    <div class="meta-row">
                        <span class="meta-key">Merk / Model</span>
                        <span>: <?= htmlspecialchars($unit) ?></span>
                    </div>
                    <?php if ($service['serial_number']): ?>
                    <div class="meta-row">
                        <span class="meta-key">SN / IMEI</span>
                        <span>: <strong><?= htmlspecialchars($service['serial_number']) ?></strong></span>
                    </div>
                    <?php endif; ?>
                </div>
                <div>
                    <?php if ($isPaymentReceipt): ?>
                        <div class="meta-row">
                            <span class="meta-key">Total Tagihan</span>
                            <span>: <strong><?= formatRupiah($totalBill) ?></strong></span>
                        </div>
                        <div class="meta-row">
                            <span class="meta-key">Total Dibayar</span>
                            <span>: <strong><?= formatRupiah($paidAmount) ?></strong></span>
                        </div>
                        <div class="meta-row">
                            <span class="meta-key">Sisa Tagihan</span>
                            <span>: <strong><?= formatRupiah($remainingBill) ?></strong></span>
                        </div>
                    <?php else: ?>
                        <div class="meta-row">
                            <span class="meta-key">Keluhan</span>
                            <span>: <?= htmlspecialchars(truncate($service['complaint'], 80)) ?></span>
                        </div>
                        <?php if ($service['estimated_cost'] > 0): ?>
                        <div class="meta-row">
                            <span class="meta-key">Est. Biaya</span>
                            <span>: <?= formatRupiah((float)$service['estimated_cost']) ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="meta-row">
                            <span class="meta-key">Garansi Servis</span>
                            <span>: <?= $service['warranty_days'] ?> hari</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Checklist Kondisi Fisik -->
            <?php if (!$isPaymentReceipt && !empty($checklist)): ?>
            <div class="nota-section-title">KONDISI FISIK PERANGKAT</div>
            <div class="nota-checklist">
                <?php foreach ($checklist as $item => $kondisi): ?>
                <?php
                    $cls = '';
                    if ($kondisi === 'baik')       $cls = 'check-baik';
                    elseif ($kondisi === 'rusak')  $cls = 'check-rusak';
                    else                           $cls = 'check-tidak_ada';
                    $label = $kondisi === 'baik' ? 'Baik' : ($kondisi === 'rusak' ? 'Rusak' : 'N/A');
                ?>
                <div class="check-item <?= $cls ?>">
                    <?= htmlspecialchars($item) ?> (<?= $label ?>)
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Parts (jika sudah ada) -->
            <?php if (!empty($parts)): ?>
            <div class="nota-section-title"><?= $isPaymentReceipt ? 'RINCIAN TAGIHAN' : 'SPARE PART DIGUNAKAN' ?></div>
            <table class="nota-table">
                <thead>
                    <tr>
                        <th>Part / Komponen</th>
                        <th>SN Part</th>
                        <th>Qty</th>
                        <th style="text-align:right">Harga</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($parts as $p): ?>
                    <tr>
                        <td>
                            <?= htmlspecialchars($p['part_name']) ?>
                            <?php if (!empty($p['is_promo_item'])): ?>
                                <span style="font-size:10px; background:#e0f2fe; color:#166534; padding:2px 4px; border-radius:3px; margin-left:4px;">Bonus</span>
                            <?php endif; ?>
                        </td>
                        <td style="font-size:8pt;font-family:monospace"><?= htmlspecialchars($p['used_sn'] ?: '—') ?></td>
                        <td><?= $p['quantity'] ?></td>
                        <td style="text-align:right">
                            <?php if (!empty($p['is_promo_item']) && floatval($p['sell_price']) == 0): ?>
                                <span style="color:#166534">Rp0 (Gratis)</span>
                            <?php else: ?>
                                <?= formatRupiah((float)($p['sell_price'] * $p['quantity'])) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if ($serviceFee > 0 || $totalBill > 0): ?>
                <tfoot>
                    <?php if ($serviceFee > 0): ?>
                    <tr><td colspan="3">Biaya Jasa</td><td style="text-align:right"><?= formatRupiah($serviceFee) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($discount > 0): ?>
                    <tr><td colspan="3">Diskon</td><td style="text-align:right">- <?= formatRupiah($discount) ?></td></tr>
                    <?php endif; ?>
                    <tr class="total-row">
                        <td colspan="3"><strong>TOTAL PEMBAYARAN</strong></td>
                        <td style="text-align:right"><strong><?= formatRupiah($totalBill) ?></strong></td>
                    </tr>
                    <?php if ($isPaymentReceipt): ?>
                    <tr>
                        <td colspan="3">Sudah Dibayar</td>
                        <td style="text-align:right"><strong><?= formatRupiah($paidAmount) ?></strong></td>
                    </tr>
                    <tr>
                        <td colspan="3">Sisa Tagihan</td>
                        <td style="text-align:right"><strong><?= formatRupiah($remainingBill) ?></strong></td>
                    </tr>
                    <?php endif; ?>
                </tfoot>
                <?php endif; ?>
            </table>
            <?php endif; ?>

            <?php if ($isPaymentReceipt): ?>
            <div class="nota-section-title">RIWAYAT TRANSAKSI PEMBAYARAN</div>
            <?php if (!empty($paymentHistory)): ?>
            <table class="nota-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Keterangan</th>
                        <th>Kasir</th>
                        <th style="text-align:right">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($paymentHistory as $tx): ?>
                    <tr>
                        <td><?= formatDate((string) ($tx['created_at'] ?? ''), true) ?></td>
                        <td><?= htmlspecialchars((string) ($tx['description'] ?: 'Pembayaran servis')) ?></td>
                        <td><?= htmlspecialchars((string) ($tx['cashier_name'] ?: '—')) ?></td>
                        <td style="text-align:right"><?= formatRupiah((float) ($tx['amount'] ?? 0)) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="nota-tc" style="margin-top:8pt;">
                Tidak ada riwayat transaksi pendapatan yang tercatat untuk nomor servis ini.
            </div>
            <?php endif; ?>
            <?php endif; ?>

            <?php if ($isPaymentReceipt && $corrections): ?>
            <div class="nota-section-title">KOREKSI DISETUJUI</div>
            <?php foreach ($corrections as $correction): ?>
                <div class="meta-row">
                    <span>#<?= (int)$correction['id'] ?> · <?= $correction['kind'] === 'refund_dp' ? 'Pengembalian DP' : 'Retur ' . (int)$correction['quantity'] . ' unit' ?>
                        · <?= htmlspecialchars($correction['method']) ?></span>
                    <span>− <?= formatRupiah($correction['amount']) ?></span>
                </div>
            <?php endforeach; ?>
            <div class="meta-row"><strong>Penerimaan bersih</strong><strong><?= formatRupiah($paidAmount-$refunded) ?></strong></div>
            <?php endif; ?>

            <?php if ($handoff): ?>
            <section class="no-break" style="overflow-wrap:anywhere;margin:8pt 0">
                <div class="nota-section-title">BUKTI SERAH TERIMA</div>
                <p><?=htmlspecialchars($handoff['picked_at'].' UTC · Petugas '.$handoff['full_name'].' · Penerima '.$handoff['receiver']
                    .($handoff['proxy']?' (wakil) · Izin '.$handoff['authorization']:''))?></p>
                <p><?=htmlspecialchars('Kelengkapan '.$handoff['accessories'].' · Bukti '.$handoff['evidence'])?></p>
                <p><?=htmlspecialchars('Garansi sampai '.($handoff['warranty_until']??'—').' '.($handoff['terms']??''))?></p>
            </section>
            <?php endif; ?>
            <!-- Tanda Tangan -->
            <?php if (!$isPaymentReceipt): ?>
            <div class="nota-signatures">
                <div class="nota-sig-box">
                    <div class="sig-title">Penerima Servis</div>
                    <div class="sig-area">
                        <span style="font-size:8pt;color:#999;">[ Tanda Tangan Toko ]</span>
                    </div>
                    <div class="sig-name"><?= htmlspecialchars($service['received_by_name'] ?? $shopName) ?></div>
                </div>
                <div class="nota-sig-box">
                    <div class="sig-title">Pelanggan</div>
                    <div class="sig-area">
                        <?php if ($service['signature'] && file_exists(BASE_PATH . '/' . $service['signature'])): ?>
                            <img src="<?= BASE_URL . '/' . htmlspecialchars($service['signature']) ?>"
                                 alt="Tanda tangan pelanggan"
                                 style="max-height:50pt;max-width:100%;object-fit:contain;">
                        <?php else: ?>
                            <span style="font-size:8pt;color:#999;">[ Tanda Tangan Pelanggan ]</span>
                        <?php endif; ?>
                    </div>
                    <div class="sig-name"><?= htmlspecialchars($service['customer_name']) ?></div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Syarat & Ketentuan -->
            <?php if (!$isPaymentReceipt && $tcText): ?>
            <div class="nota-tc">
                <strong>SYARAT & KETENTUAN:</strong>
                <p style="white-space:pre-line;margin-top:3pt;"><?= htmlspecialchars($tcText) ?><?= $intake ? '<br>Versi '.substr($intake['terms_version'],0,12) : '' ?></p>
            </div>
            <?php endif; ?>

            <!-- QR Code & Footer -->
            <?php if (!$isPaymentReceipt): ?>
                <div class="nota-qr">
                    <?php if ($qrUrl): ?>
                        <img src="<?= $qrUrl ?>" alt="QR Code <?= htmlspecialchars($service['service_number']) ?>">
                    <?php else: ?>
                        <img id="ticket-code" alt="QR nomor servis" data-ticket="<?=htmlspecialchars($service['service_number'],ENT_QUOTES)?>">
                        <script src="<?=BASE_URL?>/assets/js/qrcode.js"></script>
                        <script>
                            const codeImage=document.getElementById('ticket-code');
                            const code=qrcode(0,'M');
                            code.addData(codeImage.dataset.ticket);
                            code.make();
                            codeImage.src=code.createDataURL(6,24);
                        </script>
                    <?php endif; ?>
                    <p style="font-weight:700;"><?= htmlspecialchars($service['service_number']) ?></p>
                    <p>Scan QR untuk cek status servis</p>
                </div>
            <?php endif; ?>

            <div class="nota-footer">
                <?php if ($isPaymentReceipt): ?>
                    <p>Terima kasih. Nota ini adalah bukti pembayaran servis di <strong><?= htmlspecialchars($shopName) ?></strong>.</p>
                <?php else: ?>
                    <p>Terima kasih telah mempercayakan servis Anda kepada <strong><?= htmlspecialchars($shopName) ?></strong></p>
                <?php endif; ?>
                <p style="margin-top:2pt;font-size:7pt;">Dicetak otomatis oleh ServisKu v<?= APP_VERSION ?> · <?= formatDate(date('Y-m-d H:i:s')) ?></p>
            </div>

        </div><!-- /nota-inner -->
    </div><!-- /nota-card -->
</div><!-- /nota-wrapper -->

<script>
// Auto-print jika ada parameter ?print=1
<?php if ($_GET['print'] ?? false): ?>
window.onload = () => { window.print(); };
<?php endif; ?>
</script>
</body>
</html>
