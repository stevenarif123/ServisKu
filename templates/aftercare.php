<?php
$pick=(int)($_GET['handoff']??0);
$ticketId=$pick?:(int)($_GET['claim']??0);
if (!$ticketId) return;
$ticket=db_one('SELECT * FROM services WHERE id=? AND deleted_at IS NULL',[$ticketId]);
if (!$ticket) return;
$esc=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES);
?>
<section class="ops">
<h2><?= $pick?'Serah terima':'Klaim garansi' ?> · <?=$esc($ticket['service_number'])?></h2>
<p><?=$esc($ticket['device_brand'].' '.$ticket['device_model'])?> · SN <?=$esc($ticket['serial_number']?:'tidak tercatat')?> · <?= (int)$ticket['warranty_days']?> hari</p>
<?php if ($pick): ?>
<form data-op="services.php?action=status&amp;id=<?=$ticketId?>" data-method="PUT" data-next="?claim=<?=$ticketId?>">
<input type="hidden" name="status" value="diambil"><input type="hidden" name="version" value="<?=(int)$ticket['version']?>">
<label>Penerima<input required name="receiver"></label>
<label>Diwakilkan<input type="checkbox" name="proxy" value="1"></label>
<label>Referensi izin wakil<input name="authorization"></label>
<label>Bukti penyerahan<input required name="evidence" placeholder="Nomor tanda terima"></label>
<label>Kelengkapan<input required name="accessories"></label>
<label>Pemilik perangkat setuju pengingat perawatan<input type="checkbox" name="reminder" value="1"></label>
<button>Catat penyerahan</button>
</form>
<small>Pengambilan oleh wakil tidak mengaktifkan pengingat.</small>
<?php else: ?>
<p>Garansi sampai <?=$esc($ticket['warranty_until']??'—')?> · <?=$esc($ticket['warranty_notes'])?></p>
<a href="cetak-nota.php?id=<?=$ticketId?>&amp;type=pembayaran">Cetak bukti serah terima</a>
<?php $opt=db_one('SELECT enabled FROM reminder_preferences WHERE customer_id=?',[$ticket['customer_id']]); ?>
<form data-op="operations.php?action=preference">
<input type="hidden" name="customer_id" value="<?=(int)$ticket['customer_id']?>">
<input type="hidden" name="enabled" value="<?=($opt && !$opt['enabled'])?1:0?>">
<label>Bukti pilihan pelanggan<input required name="note"></label>
<button><?=($opt && !$opt['enabled'])?'Izinkan kembali untuk perangkat yang disetujui':'Hentikan semua pengingat pelanggan'?></button></form>
<form data-op="operations.php?action=claim">
<input type="hidden" name="service_id" value="<?=$ticketId?>">
<label>SN yang dibawa<input required name="presented_serial"></label>
<label>Alasan klaim<input required name="reason"></label><button>Ajukan tinjauan</button>
</form>
<?php foreach (db_query('SELECT * FROM warranty_claims WHERE service_id=? ORDER BY id DESC',[$ticketId]) as $row): ?>
<article>
<h3>#<?=$row['id']?> · <?=$esc($row['review'])?> · <?=['pending'=>'Menunggu','approved'=>'Disetujui','rejected'=>'Ditolak'][$row['decision']]?></h3>
<p><?=$esc($row['reason'].' · SN awal '.$row['original_serial'].' · SN diperiksa '.$row['presented_serial'])?></p>
<?php if ($row['decision']!=='pending'): ?>
<p><?=$esc($row['note'].' · Pengganti '.($row['replacement_serial']?:'—'))?> · <?=formatRupiah($row['cost'])?></p>
<?php elseif (isAdmin()): ?>
<form data-op="operations.php?action=decide_claim">
<input type="hidden" name="claim_id" value="<?=$row['id']?>">
<label>Keputusan<select required name="decision"><option value="">Pilih</option><option value="approved">Setujui</option><option value="rejected">Tolak</option></select></label>
<label>Hasil pemeriksaan<input required name="note"></label>
<label>SN pengganti<input name="replacement_serial"></label>
<label>Biaya klaim (Rp)<input required type="number" min="0" name="cost" value="0"></label>
<button>Simpan keputusan</button></form>
<?php endif; ?></article>
<?php endforeach; endif; ?>
</section>
