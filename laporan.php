<?php
// =============================================================================
// ServisKu - Halaman Laporan Keuangan
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);

$pageTitle  = 'Laporan Keuangan';
$activePage = 'laporan';

require_once BASE_PATH . '/includes/reports.php';
$tabs = ['ringkasan'=>'Ringkasan','transaksi'=>'Transaksi','profit'=>'Margin','pengeluaran'=>'Beban & pemasok',
    'teknisi'=>'Teknisi','bulanan'=>'Perbandingan'];
$tab = $_GET['tab'] ?? 'ringkasan';
if (!is_string($tab) || !isset($tabs[$tab])) $tab = 'ringkasan';
$period = $_GET['period'] ?? date('Y-m');
try {
    $report = new ShopReport($period, in_array($tab,['ringkasan','bulanan'],true) ? 12 : 1);
} catch (DomainException | TypeError $e) {
    http_response_code(422);
    exit('Periode laporan tidak valid.');
}
$m = $report->summary;
$e = static fn($v)=>htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$label = ['lunas'=>'Lunas','dp'=>'DP','return'=>'Retur','refund_dp'=>'DP kembali',
    'pengeluaran'=>'Beban','persediaan'=>'Barang masuk','bayar_pemasok'=>'Pembayaran pemasok'];
$channels = ['service'=>'Servis','retail'=>'Retail'];
$monthNames = ['','Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
$current = ShopReport::month($period);
$link = static fn($tab,$page=1)=>'?'.http_build_query(['period'=>$period,'tab'=>$tab,'page'=>$page]);
include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/laporan.css?v=<?= filemtime(BASE_PATH.'/assets/css/laporan.css') ?>">
<div class="report" id="shop-report">
    <header class="report-line">
        <div>
            <h1>Laporan keuangan</h1>
            <p><?= $monthNames[(int)$current->format('n')].' '.$current->format('Y') ?> · <?= $e(SHOP_TIMEZONE) ?> · Servis dan eceran</p>
        </div>
        <div class="report-line">
            <form method="get" class="report-line">
                <input type="hidden" name="tab" value="<?= $tab ?>">
                <input type="month" name="period" aria-label="Bulan laporan" required value="<?= $period ?>">
                <button class="secondary" type="submit">Tampilkan</button>
            </form>
            <a class="download" href="<?= BASE_URL ?>/api/export.php?type=finance&amp;period=<?= $period ?>">Unduh CSV</a>
        </div>
    </header>
    <nav aria-label="Laporan">
        <?php foreach ($tabs as $key=>$caption): ?>
            <a href="<?= $e($link($key)) ?>" <?= $tab===$key ? 'aria-current="page"' : '' ?>><?= $caption ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($report->legacy): ?>
        <p class="notice"><?= $report->legacy ?> catatan lama memakai waktu asli. Nota tanpa jurnal hanya dihitung sebagai penjualan. Periksa penerimaan dan pembelian lama pada salinan.</p>
    <?php endif; ?>
    <?php if ($tab==='ringkasan' || $tab==='profit'): ?>
        <div class="stats">
            <?php foreach ([
                'revenue'=>['Penjualan bersih',$m['jumlah_servis'].' servis · '.$m['jumlah_retail'].' retail'],
                'hpp'=>['HPP','Termasuk barang bonus'],
                'gross_profit'=>['Laba kotor','Margin '.ShopReport::margin($m['gross_profit'],$m['revenue']).'%'],
                'operating_profit'=>['Hasil usaha','Setelah beban '.formatRupiah($m['expense'])],
            ] as $key=>[$title,$sub]): ?>
            <section class="metric">
                <span><?= $title ?></span>
                <strong id="report-<?= $key ?>"><?= formatRupiah($m[$key]) ?></strong>
                <small><?= $sub ?></small>
            </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($tab==='ringkasan'): ?>
        <div class="split">
            <section>
                <div class="report-line"><h2>Penjualan per bulan</h2><a href="<?= $e($link('bulanan')) ?>">Bandingkan</a></div>
                <p>12 bulan terakhir hingga periode pilihan. Pilih bulan untuk melihat rinciannya.</p>
                <?php $peak = max(1,max(array_map(static fn($r)=>abs($r['revenue']),$report->months))); ?>
                <div class="bars">
                    <?php foreach ($report->months as $r):
                        $negative = $r['revenue']<0;
                        $caption = $r['month'].' · '.formatRupiah($r['revenue']);
                    ?>
                    <a href="?period=<?= $r['month'] ?>&amp;tab=transaksi" class="<?= $negative?'negative':'' ?>" title="<?= $caption ?>" aria-label="<?= $caption ?>">
                        <span class="bar" style="height:<?= round(abs($r['revenue'])/$peak*100,2) ?>%"></span>
                        <span><?= $negative ? '−' : '' ?><?= $monthNames[(int)substr($r['month'],5)] ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php if (min(array_column($report->months,'revenue')) < 0): ?>
                    <p>Batang merah bertanda minus menunjukkan bulan dengan nilai retur melebihi penjualan.</p>
                <?php endif; ?>
                <div class="report-line"><span>Servis <b><?= formatRupiah($m['pendapatan_servis']) ?></b></span><span>Retail <b><?= formatRupiah($m['pendapatan_retail']) ?></b></span></div>
            </section>
            <section>
                <h2>Penerimaan pelanggan</h2>
                <p>DP masuk saat diterima. Penjualan diakui saat lunas.</p>
                <dl>
                    <?php foreach (['tendered'=>'Diserahkan','change_amount'=>'Kembalian','received'=>'Diterima','refunded'=>'Dana kembali','net'=>'Penerimaan bersih'] as $key=>$title): ?>
                    <div class="report-line"><dt><?= $title ?></dt><dd id="report-<?= $key ?>"><?= formatRupiah($m[$key]) ?></dd></div>
                    <?php endforeach; ?>
                </dl>
                <p>Tagihan aktif sekarang · <?= $report->outstanding['count'] ?> nota · <?= formatRupiah($report->outstanding['total']) ?></p>
            </section>
        </div>
        <section>
            <div class="report-line"><h2>Kanal dan metode</h2><a href="<?= $e($link('transaksi')) ?>">Lihat transaksi</a></div>
            <div class="scroll" tabindex="0" role="region" aria-label="Tabel laporan"><table>
                <thead><tr><th>Kanal</th><th>Metode</th><th>Catatan</th><th>Diterima</th><th>Dana kembali</th><th>Bersih</th></tr></thead>
                <tbody>
                <?php foreach ($report->methods as $r): ?>
                <tr><td><?= $channels[$r['channel']] ?></td><td><?= $e(strtoupper($r['payment_method'])) ?></td><td><?= $r['jumlah'] ?></td>
                    <td><?= formatRupiah($r['received']) ?></td><td><?= formatRupiah($r['refunded']) ?></td><td><?= formatRupiah($r['total']) ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$report->methods): ?><tr><td colspan="6">Belum ada pembayaran atau pengembalian pada periode ini.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </section>
    <?php elseif ($tab==='transaksi' || $tab==='profit'): ?>
        <?php
            $profit = $tab==='profit';
            $rows = $profit ? $report->profit()['rows'] : $report->transactions();
            $pg = paginate(count($rows), (int)($_GET['page'] ?? 1), 25);
        ?>
        <section>
            <h2><?= $profit ? 'Margin per nota dan retur' : 'Pembayaran dan pengembalian' ?></h2>
            <p><?= count($rows) ?> catatan · Buka nomor nota untuk melihat referensi pembayaran dan mutasi stok.</p>
            <div class="scroll" tabindex="0" role="region" aria-label="Tabel laporan"><table>
            <thead><tr><th>Waktu lokal</th><th>Nota</th><th>Kanal</th><th>Jenis</th>
                <?php if ($profit): ?><th>Penjualan</th><th>HPP</th><th>Laba kotor</th><th>Margin</th>
                <?php else: ?><th>Metode</th><th>Kembalian</th><th>Diterima</th><th>Dana kembali</th><th>Bersih</th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach (array_slice($rows,$pg['offset'],$pg['per_page']) as $r): ?>
                <tr>
                    <td><?= $e(substr($r['paid_at'],0,16)) ?></td>
                    <td><details><summary><?= $e($r['number']) ?></summary>
                        <div><?= $e($r['customer_name']) ?></div>
                        <div><?= $r['legacy'] ? 'Nota lama' : (in_array($r['kind'],['return','refund_dp']) ? 'Koreksi' : 'Jurnal') ?> #<?= (int)$r['event_id'] ?></div>
                        <div>Keuangan <?= $r['finance_log_id'] ? '#'.(int)$r['finance_log_id'] : '—' ?></div>
                        <div>Mutasi stok <?= $e($r['stock_ids'] ?? '—') ?></div>
                        <small><?= $e($r['user_name']) ?></small>
                        <?php if ($r['channel']==='service'): ?><a href="<?= BASE_URL ?>/cetak-nota.php?type=pembayaran&amp;id=<?= (int)$r['source_id'] ?>" target="_blank" rel="noopener">Cetak nota</a><?php endif; ?>
                    </details></td>
                    <td><?= $channels[$r['channel']] ?></td><td><?= $label[$r['kind']] ?></td>
                    <?php if ($profit): ?>
                        <td><?= formatRupiah($r['revenue']) ?></td><td><?= formatRupiah($r['hpp']) ?></td>
                        <td><?= formatRupiah($r['gross_profit']) ?></td><td><?= $r['revenue']>0 ? $r['margin_pct'].'%' : '—' ?></td>
                    <?php else: ?>
                        <td><?= $e($r['payment_method']) ?></td><td><?= formatRupiah($r['change_amount']) ?></td>
                        <td><?= formatRupiah($r['received']) ?></td><td><?= formatRupiah($r['refunded']) ?></td><td><?= formatRupiah($r['net']) ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="<?= $profit?8:9 ?>">Belum ada transaksi pada periode ini.</td></tr><?php endif; ?>
            </tbody>
            </table></div>
            <?php if ($pg['total_pages']>1): ?>
                <div class="report-line">
                    <?php if ($pg['has_prev']): ?><a href="<?= $e($link($tab,$pg['current']-1)) ?>">Sebelumnya</a><?php endif; ?>
                    <span>Halaman <?= $pg['current'] ?> dari <?= $pg['total_pages'] ?></span>
                    <?php if ($pg['has_next']): ?><a href="<?= $e($link($tab,$pg['current']+1)) ?>">Berikutnya</a><?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php elseif ($tab==='pengeluaran'): ?>
        <section>
            <h2>Beban dan pembelian periode ini</h2>
            <p>Barang masuk <?= formatRupiah($m['inventory_receipt']) ?> · Pembayaran pemasok <?= formatRupiah($m['supplier_payment']) ?> · Beban usaha <?= formatRupiah($m['expense']) ?></p>
            <div class="scroll" tabindex="0" role="region" aria-label="Tabel laporan"><table>
                <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Jenis</th><th>Metode</th><th>Petugas</th><th>Nilai</th><th></th></tr></thead>
                <tbody>
                <?php $operating = array_filter($report->rows,static fn($r)=>$r['channel']==='operasional'); ?>
                <?php foreach ($operating as $r): ?>
                    <tr><td><?= $e(substr($r['paid_at'],0,10)) ?></td>
                        <td><?= $e($r['description']) ?><small>Keuangan #<?= $r['event_id'] ?><?= $r['stock_ids'] ? ' · Mutasi penerimaan '.$e($r['stock_ids']) : '' ?></small></td>
                        <td><?= $label[$r['kind']] ?></td><td><?= $e($r['payment_method'] ?? '—') ?></td>
                        <td><?= $e($r['user_name']) ?></td><td><?= formatRupiah($r['amount']) ?></td>
                        <td><?php if (isAdmin() && $r['kind']==='pengeluaran'): ?><button class="secondary" data-remove="<?= $r['event_id'] ?>">Hapus</button><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$operating): ?><tr><td colspan="7">Belum ada beban atau pembelian.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </section>
        <?php if (isAdmin()): ?>
        <div class="split">
        <?php foreach (['expense'=>'Catat beban usaha','supplier'=>'Catat pembayaran pemasok'] as $mode=>$title): ?>
            <section>
                <h2><?= $title ?></h2>
                <?php if ($mode==='supplier' && !$report->suppliers): ?>
                    <p>Belum ada tagihan PO aktif dari penerimaan baru.</p>
                <?php else: ?>
                <p><?= $mode==='supplier'?'Saldo PO saat ini. Catat hanya pembayaran yang sudah dilakukan.':'Gunakan untuk biaya operasional seperti listrik dan sewa.' ?> Tanggal pencatatan <?= date('d-m-Y') ?>.</p>
                <form class="entry" data-entry="<?= $mode ?>">
                    <?php if ($mode==='supplier'): ?>
                        <label>PO dan sisa tagihan<select name="po">
                            <?php foreach ($report->suppliers as $po): ?><option value="<?= $po['id'] ?>" data-balance="<?= $po['balance'] ?>"><?= $e($po['po_number'].' · '.$po['name'].' · '.formatRupiah($po['balance'])) ?></option><?php endforeach; ?>
                        </select></label>
                    <?php endif; ?>
                    <label><?= $mode==='supplier'?'Nomor bukti':'Keterangan' ?><input required name="note" maxlength="180"></label>
                    <label>Nominal (Rp)<input required name="amount" type="number" min="1"></label>
                    <label>Metode<select name="method"><option value="tunai">Tunai</option><option value="transfer">Transfer</option><option value="qris">QRIS</option><option value="debit">Debit</option></select></label>
                    <button type="submit">Simpan catatan</button>
                </form>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    <?php elseif ($tab==='teknisi'): ?>
        <section>
            <h2>Performa teknisi</h2>
            <p>Tiket masuk mengikuti tanggal penerimaan perangkat. Penjualan dan HPP mengikuti pelunasan serta retur bulan ini.</p>
            <div class="scroll" tabindex="0" role="region" aria-label="Tabel laporan"><table><thead><tr><th>Teknisi</th><th>Tiket masuk</th><th>Lunas</th><th>Penjualan</th><th>HPP</th><th>Laba kotor</th><th>Rata-rata hari</th></tr></thead>
            <tbody>
            <?php foreach ($report->technicians as $r): ?>
                <tr><td><?= $e($r['full_name']) ?></td><td><?= $r['total_services'] ?></td><td><?= $r['completed'] ?></td>
                    <td><?= formatRupiah($r['revenue']) ?></td><td><?= formatRupiah($r['hpp']) ?></td>
                    <td><?= formatRupiah($r['profit']) ?></td><td><?= $r['avg_days_to_complete'] ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$report->technicians): ?><tr><td colspan="7">Belum ada teknisi.</td></tr><?php endif; ?>
            </tbody></table></div>
        </section>
    <?php else: ?>
        <section>
            <h2>Perbandingan 12 bulan</h2>
            <div class="scroll" tabindex="0" role="region" aria-label="Tabel laporan"><table>
            <thead><tr><th>Bulan</th><th>Servis</th><th>Retail</th><th>Penjualan</th><th>HPP</th><th>Beban</th><th>Hasil usaha</th><th>Kas pelanggan bersih</th></tr></thead>
            <tbody>
            <?php foreach (array_reverse($report->months) as $r): ?>
                <tr><td><a href="?period=<?= $r['month'] ?>"><?= $r['month'] ?></a></td>
                <?php foreach (['pendapatan_servis','pendapatan_retail','revenue','hpp','expense','operating_profit','net'] as $key): ?>
                    <td><?= formatRupiah($r[$key]) ?></td>
                <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody></table></div>
        </section>
    <?php endif; ?>
</div>
<?php
$extraScripts = $tab==='pengeluaran' ? ['/assets/js/laporan.js?v='.filemtime(BASE_PATH.'/assets/js/laporan.js')] : [];
include BASE_PATH . '/templates/footer.php';
?>

