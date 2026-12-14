<?php
define('BASE_PATH',__DIR__);
foreach (['config','db','auth','helpers','wa-helper','wa-gateway-client'] as $file) require_once BASE_PATH."/includes/$file.php";
requireRole(['admin','kasir']);
$pageTitle='Antrean WhatsApp';
$activePage='antrean-wa';
include BASE_PATH.'/templates/header.php';
include BASE_PATH.'/templates/sidebar.php';
$labels=['pending'=>'Perlu tinjauan','dispatching'=>'Menunggu konfirmasi gateway','queued'=>'Mengantre','sending'=>'Dalam proses',
    'uncertain'=>'Belum terkonfirmasi','sent'=>'Dikirim','delivered'=>'Diterima','failed'=>'Gagal','manual'=>'Dikonfirmasi manual','cancelled'=>'Dibatalkan'];
$due=array_column(getMaintenanceDueCustomers(),'destination','service_id');
$esc=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES);
?>
<section class="ops">
<h1>Antrean WhatsApp</h1>
<p>Pengingat otomatis ditahan. Periksa nomor dan persetujuan pelanggan. Bila status belum pasti, periksa perangkat sebelum mengambil tindakan.</p>
<?php if (wa_risk_acknowledged(currentUser()['id'])): ?>
<a href="whatsapp-inbox.php">Buka kotak masuk</a>
<?php else: ?>
<p>Gateway ini tidak resmi. Penggunaannya berisiko membuat nomor diblokir. Persetujuan admin diperlukan untuk akses gateway.</p>
<form data-op="wa-risk-accept.php"><button>Saya memahami risiko gateway</button></form>
<?php endif; ?>
<form data-op="operations.php?action=schedule"><button>Perbarui daftar pengingat</button></form>
<?php foreach(db_query("SELECT * FROM wa_message_queue ORDER BY status IN ('pending','uncertain','dispatching','failed','queued','sending') DESC,id DESC LIMIT 100") as $row):
    $eligible=$row['trigger_event']!=='maintenance'||($due[$row['service_id']]??null)===$row['phone'];
?>
<article>
<h3>#<?=$row['id']?> · <?=$esc($labels[$row['status']]??$row['status'])?> · <?=$esc($row['phone'])?></h3>
<small><?=$esc($row['created_at'])?> · Percobaan ulang <?=(int)$row['retry_count']?> / <?=(int)$row['max_retries']?></small>
<p><?=$esc($row['body'])?></p>
<?php if (!$eligible && $row['status']==='pending'): ?><p>Pengingat tidak berlaku lagi. Perbarui daftar.</p>
<?php elseif (in_array($row['status'],['pending','failed'],true) && !$row['media_path']): ?>
<a target="_blank" rel="noopener noreferrer" href="<?=$esc(generateWALink('+'.$row['phone'],$row['body']))?>">Buka WhatsApp manual</a>
<form data-op="operations.php?action=manual"><input type="hidden" name="queue_id" value="<?=$row['id']?>">
<label>Bukti kirim di perangkat<input name="note" required maxlength="500"></label><button>Konfirmasi sudah dikirim</button></form>
<?php elseif (in_array($row['status'],['dispatching','queued','sending','uncertain','sent'],true)): ?>
<form data-op="operations.php?action=refresh"><input type="hidden" name="queue_id" value="<?=$row['id']?>"><button>Periksa status</button></form>
<?php endif; ?>
</article>
<?php endforeach; ?>
</section>
<?php include BASE_PATH.'/templates/footer.php'; ?>
