<?php
define('BASE_PATH',__DIR__);
foreach (['config','db','auth','helpers'] as $file) require_once BASE_PATH."/includes/$file.php";
requireRole(['admin','kasir']);
$id=(int)($_GET['id']??0);
$bill=db_one("SELECT * FROM sales_transactions WHERE id=? AND sale_type='retail'",[$id]);
$payments=db_query('SELECT * FROM payment_journal WHERE sale_id=? ORDER BY id',[$id]);
if (!$bill || !$payments) { http_response_code(404); exit('Struk tidak ditemukan.'); }
$lines=db_query('SELECT * FROM sales_items WHERE sale_id=? ORDER BY id',[$id]);
$refunds=db_query("SELECT * FROM payment_corrections WHERE sale_id=? AND status='approved' ORDER BY id",[$id]);
$esc=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES);
$copy=!isset($_SESSION['retail_print'][$id]) || $_SESSION['retail_print'][$id]!==end($payments)['request_id'] || !empty($_GET['copy']);
if (!$copy) unset($_SESSION['retail_print'][$id]);
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Struk <?=$esc($bill['sale_number'])?></title>
<style>
body{font:14px/1.55 monospace;max-width:72mm;margin:1rem auto;padding:0 3mm;overflow-wrap:anywhere}
h1{font-size:1.1rem}article{break-inside:avoid;border-bottom:1px dashed;padding:.6em 0}button{padding:.8em}
@media print{.print-bar,button{display:none}body{margin:0;font-size:10pt}}
</style><link media="screen" rel="stylesheet" href="<?=BASE_URL?>/assets/css/desk.css?v=<?=filemtime(BASE_PATH.'/assets/css/desk.css')?>"></head><body class="sk-print cetak-retail">
<div class="print-bar"><a href="<?=BASE_URL?>/kasir-retail.php">← Eceran</a><button onclick="window.print()">Cetak struk</button></div>
<h1><?=$esc(get_setting('shop_name','ServisKu'))?> · RETAIL <?=$copy?'SALINAN':''?></h1>
<p><?=$esc($bill['sale_number'].' · '.$bill['payment_status'])?></p>
<?php foreach($lines as $line): ?>
<article><?=$esc($line['item_name'])?><br><?=$line['quantity']?> × <?=formatRupiah($line['sell_price'])?> · <?=formatRupiah($line['line_total'])?>
<?php if ($line['serial_number']): ?><br>SN <?=$esc($line['serial_number'])?><?php endif; ?></article>
<?php endforeach; ?>
<p>Diskon <?=formatRupiah($bill['discount'])?><br>Pajak <?=formatRupiah($bill['tax'])?><br><strong>Total <?=formatRupiah($bill['grand_total'])?></strong></p>
<?php foreach ($payments as $payment): ?>
<article><?=$esc($payment['created_at'])?> UTC<br><?=$payment['payment_status']==='dp'?'DP':'Pelunasan'?> · <?=$esc($payment['method'])?>
<br>Diserahkan <?=formatRupiah($payment['tendered'])?><br>Diterima <?=formatRupiah($payment['received'])?><br>Kembali <?=formatRupiah($payment['change_amount'])?></article>
<?php endforeach; ?>
<?php foreach ($refunds as $row): ?><p>Koreksi #<?=$row['id']?> · <?=$esc($row['method'])?> −<?=formatRupiah($row['amount'])?></p><?php endforeach; ?>
<p>Bersih <?=formatRupiah(array_sum(array_column($payments,'received'))-array_sum(array_column($refunds,'amount')))?>
<br>Sisa <?=formatRupiah($bill['status']==='voided'?0:max(0,$bill['grand_total']-$bill['paid_total']))?></p>
</body></html>
