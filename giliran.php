<?php
define('BASE_PATH',__DIR__);
foreach (['config','db','auth','helpers','shifts'] as $file) require_once BASE_PATH."/includes/$file.php";
requireRole(['admin','kasir']);
$pageTitle='Giliran kas';
$activePage='giliran';
include BASE_PATH.'/templates/header.php';
include BASE_PATH.'/templates/sidebar.php';
$esc=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES);
$active=db_one('SELECT * FROM cash_shifts WHERE closed_at IS NULL');
?>
<section class="ops shift-panel">
<header class="sk-head"><h1>Giliran kas</h1>
<span class="sk-tag"><?= $active?'Giliran terbuka':'Belum dibuka' ?></span></header>
<p>Semua kasir memakai satu laci. Saldo tunai sudah memperhitungkan kembalian.</p>
<?php if (!$active): ?>
<form data-op="operations.php?action=open_shift">
<label>Modal tunai (Rp)<input required type="number" min="0" name="opening"></label><button>Buka giliran</button>
</form>
<?php endif; ?>
<?php foreach (db_query('SELECT * FROM (
    SELECT s.*,u.full_name,'.CashShift::HAS_DIFFERENCE.' AS has_difference
    FROM cash_shifts s JOIN users u ON s.opened_by=u.id
    ) WHERE id IN (SELECT id FROM cash_shifts ORDER BY id DESC LIMIT 30)
    OR (has_difference AND reviewed_by IS NULL) ORDER BY id DESC') as $shift):
    $closed=$shift['closed_at'];
    $totals=$closed?['rows'=>json_decode($shift['totals'],true),'expected'=>$shift['expected']]:CashShift::summary($shift); ?>
<article class="<?= $shift['has_difference'] && !$shift['reviewed_by']?'sk-pending':'' ?>" id="shift-<?=(int)$shift['id']?>">
<h3>Giliran #<?=$shift['id']?> · <?=$esc($shift['full_name'])?></h3>
<small>Buka <?=$esc($shift['opened_at'])?> UTC · <?=$closed?'Tutup '.$esc($closed).' UTC':'Masih terbuka'?></small>
<p>Modal <?=formatRupiah($shift['opening'])?> · Saldo tunai <?=formatRupiah($totals['expected'])?></p>
<?php if ($totals['rows']):
    $labels = ['Penerimaan', 'Pengeluaran', 'Retur dan DP kembali', 'Saldo sistem'];
    if ($closed) array_push($labels, 'Fisik atau bukti', 'Selisih'); ?>
<div class="scroll"><table class="shift-methods">
<thead><tr><th scope="col">Metode</th>
<?php foreach ($labels as $label): ?><th scope="col"><?=$label?></th><?php endforeach; ?>
</tr></thead>
<tbody>
<?php foreach ($totals['rows'] as $row):
    $cash = $row['method'] === 'tunai';
    $system = $cash ? $totals['expected'] : $row['incoming'] - $row['expense'] - $row['refund'];
    $values = [$row['incoming'], $row['expense'], $row['refund'], $system];
    if ($closed) {
        $values[] = $cash ? $shift['counted'] : ($row['counted'] ?? null);
        $values[] = $cash ? $shift['variance'] : ($row['variance'] ?? null);
    } ?>
<tr>
    <th scope="row"><?=$esc($row['method']==='qris'?'QRIS':ucfirst($row['method']))?></th>
    <?php foreach ($values as $column=>$value): ?>
    <td data-label="<?=$labels[$column]?>" class="<?=$column===5 && $value ? 'shift-difference' : ''?>">
        <?=$value===null?'Belum dicatat':formatRupiah($value)?>
    </td>
    <?php endforeach; ?>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<?php if (!$closed): ?>
<?php if (array_diff(array_column($totals['rows'], 'method'), ['tunai'])): ?>
<p>Masukkan nilai bersih tiap bukti nontunai setelah dikurangi pengeluaran dan retur. Gunakan tanda minus untuk nilai negatif.</p>
<?php endif; ?>
<form data-op="operations.php?action=close_shift">
<input type="hidden" name="shift_id" value="<?=$shift['id']?>"><input type="hidden" name="expected" value="<?=$totals['expected']?>">
<label>Uang fisik (Rp)<input type="number" min="0" name="counted" required></label>
<?php foreach ($totals['rows'] as $row): if ($row['method']==='tunai') continue; ?>
<input type="hidden" name="expected_<?=$esc($row['method'])?>" value="<?=$row['expected']?>">
<label>Bukti bersih <?=$esc(strtoupper($row['method']))?> (Rp)<input type="number" step="1" name="counted_<?=$esc($row['method'])?>" required></label>
<?php endforeach; ?>
<label>Alasan selisih<input name="note" maxlength="500"></label>
<button>Tutup giliran</button></form>
<?php else: ?>
<p>Fisik <?=formatRupiah($shift['counted'])?> · Selisih tunai <?=formatRupiah($shift['variance'])?> <?=$esc($shift['reason'])?></p>
<?php if ($shift['has_difference']): ?>
<p><?=$shift['reviewed_at']?'Ditinjau '.$shift['reviewed_at'].' · '.$esc($shift['review']):'Menunggu tinjauan pemilik'?></p>
<?php if (isAdmin() && !$shift['reviewed_at']): ?>
<form data-op="operations.php?action=review_shift">
<input type="hidden" name="shift_id" value="<?=$shift['id']?>"><label>Tindakan pemilik<input name="note" maxlength="500" required></label><button>Catat tinjauan</button>
</form>
<?php endif; endif; endif; ?></article>
<?php endforeach; ?>
</section>
<?php include BASE_PATH.'/templates/footer.php'; ?>
