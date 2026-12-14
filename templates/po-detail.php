<?php
$poId=(int)$_GET['po_id'];
$po=db_one('SELECT p.*,s.name supplier FROM purchase_orders p JOIN suppliers s ON s.id=p.supplier_id WHERE p.id=?',[$poId]);
if (!$po) { echo '<p class="ops">PO tidak ditemukan.</p>'; return; }
$lines=db_query('SELECT l.*,i.has_serial FROM purchase_order_items l LEFT JOIN inventory i ON i.id=l.inventory_id WHERE po_id=? ORDER BY l.id',[$poId]);
$draft=$po['status']==='draft';
$approved=db_one('SELECT a.*,u.full_name FROM po_approvals a JOIN users u ON a.approved_by=u.id WHERE po_id=?',[$poId]);
$esc=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES);
?>
<section class="ops">
<a href="supplier.php">Kembali ke daftar</a>
<h2><?=$esc($po['po_number'].' · '.$po['supplier'].' · '.$po['status'])?></h2>
<p>Ongkir <?=formatRupiah($po['shipping_cost'])?> · Total <?=formatRupiah($po['total'])?></p>
<?php if ($approved): ?><small>Disetujui <?=$esc($approved['full_name'].' · '.$approved['approved_at'])?> UTC</small><?php endif; ?>
<?php if ($draft): ?>
<form data-method="PUT" data-op="purchase-orders.php?id=<?=$poId?>">
<label>Pemasok<select name="supplier_id"><?php foreach(db_query('SELECT id,name FROM suppliers WHERE is_active=1 ORDER BY name') as $sup): ?>
<option value="<?=$sup['id']?>" <?=$sup['id']==$po['supplier_id']?'selected':''?>><?=$esc($sup['name'])?></option><?php endforeach; ?></select></label>
<label>Ongkir (Rp)<input name="shipping_cost" type="number" required min="0" value="<?=(int)$po['shipping_cost']?>"></label>
<button>Simpan rincian</button></form>
<form data-op="purchase-orders.php?action=add_item">
<input type="hidden" name="po_id" value="<?=$poId?>">
<label>Barang<select name="inventory_id" required><option value="">Pilih SKU</option>
<?php foreach(db_query('SELECT id,name,sku FROM inventory WHERE is_active=1 ORDER BY name') as $item): ?>
<option value="<?=$item['id']?>"><?=$esc($item['sku'].' · '.$item['name'])?></option><?php endforeach; ?></select></label>
<label>Jumlah<input required name="quantity" type="number" min="1"></label>
<label>Biaya satuan (Rp)<input required name="unit_price" type="number" min="0"></label>
<button>Tambah baris</button></form>
<?php endif; ?>
<?php foreach($lines as $line): ?>
<article><?=$esc($line['item_name'])?> · <?= (int)$line['received_qty']?> dari <?= (int)$line['quantity']?> diterima × <?=formatRupiah($line['unit_price'])?>
<?php if ($draft): ?><form data-op="purchase-orders.php?action=remove_item"><input type="hidden" name="item_id" value="<?=$line['id']?>"><button>Hapus baris</button></form><?php endif; ?></article>
<?php endforeach; ?>
<?php if ($draft && isAdmin() && $lines): ?>
<form data-op="purchase-orders.php?action=update_status">
<input type="hidden" name="po_id" value="<?=$poId?>"><input type="hidden" name="status" value="ordered">
<input type="hidden" name="expected_total" value="<?=(int)$po['total']?>"><button>Setujui dan kunci PO</button>
</form>
<?php elseif (in_array($po['status'],['partial','ordered'],true)): ?>
<?php if (!$approved): ?><p>Persetujuan lama belum terverifikasi. Tahan penerimaan untuk pemeriksaan pemilik.</p><?php else: ?>
<h3>Kiriman baru</h3>
<small>Masukkan hanya jumlah yang diterima baik. Catat barang rusak yang dikembalikan beserta jumlah dan SN terpisah.</small>
<form data-op="purchase-orders.php?action=receive_items">
<input type="hidden" name="po_id" value="<?=$poId?>">
<input type="hidden" name="expected_received" value="<?=array_sum(array_column($lines,'received_qty'))?>">
<?php foreach($lines as $line): $left=$line['quantity']-$line['received_qty']; if (!$left) continue; ?>
<div data-line="<?=$line['id']?>"><label><?=$esc($line['item_name'])?> · sisa <?=$left?><input required type="number" min="0" max="<?=$left?>" value="0"></label>
<?php if ($line['has_serial']): ?><label>SN per baris<textarea></textarea></label><?php endif; ?></div>
<?php endforeach; ?>
<label>Nomor surat jalan<input name="evidence" required maxlength="200"></label>
<label>Barang rusak yang ditolak<textarea name="damaged" maxlength="500"></textarea></label>
<button>Catat kiriman</button>
</form>
<?php endif; endif; ?>
<?php foreach(db_query('SELECT r.*,u.full_name FROM po_receipts r JOIN users u ON u.id=r.received_by WHERE po_id=? ORDER BY r.id DESC',[$poId]) as $batch): ?>
<article><strong><?=$esc($batch['evidence'])?></strong> · <?=$esc($batch['full_name'].' · '.$batch['received_at'])?> UTC · <?=formatRupiah($batch['amount'])?> termasuk ongkir <?=formatRupiah($batch['freight'])?>
<?php foreach(json_decode($batch['lines'],true) as $entry): ?>
<p>Baris #<?=(int)$entry['item_id']?> · <?=(int)$entry['quantity']?> × <?=formatRupiah($entry['unit_price'])?> · <?=$esc(implode(', ',$entry['serial_numbers']))?></p>
<?php endforeach; if ($batch['damaged']): ?><p>Ditolak · <?=$esc($batch['damaged'])?></p><?php endif; ?></article>
<?php endforeach; ?>
</section>
