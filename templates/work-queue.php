<?php
$desk = WorkQueue::build($deskMode, currentUser());
$h = static fn($v)=>htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$deskUrl = static fn($params)=>'index.php?'.http_build_query(array_merge(['view'=>$deskMode,'q'=>$desk['query'],'filter'=>$desk['group']],$params));
$chosen = 0;
foreach ($desk['rows'] as $n=>$work) if ($work['code']===($_GET['item']??null)) $chosen=$n;
$viewing = isset($_GET['item']) && ($desk['rows'][$chosen]['code']??null)===$_GET['item'];
?>
<div class="sk-page sk-desk<?=$viewing?' viewing':''?>" data-desk>
    <div class="sk-head">
        <div><h1><?=$h($pageTitle)?></h1>
            <?php if ($desk['tech']): ?><p>Perangkat yang ditugaskan kepada Anda</p>
            <?php else: ?><p><a class="sk-live<?=!$desk['shift']?' closed':''?>" href="giliran.php"><?=$desk['shift']?'Giliran kas terbuka':'Giliran kas belum dibuka'?></a>
                <a class="sk-link" href="index.php?view=stats">Ringkasan toko</a></p>
            <?php endif; ?>
        </div>
        <?php if ($desk['admin']): ?><a class="sk-button" href="index.php?view=counter"><span class="material-symbols-outlined">storefront</span>Buka loket</a>
        <?php elseif ($desk['tech']): ?><a class="sk-button" href="workshop.php"><span class="material-symbols-outlined">view_kanban</span>Workshop</a>
        <?php else: ?><a class="sk-button" href="input-servis.php"><span class="material-symbols-outlined">add</span>Terima servis</a>
        <?php endif; ?>
    </div>
    <?php if ($desk['admin'] && !$desk['query'] && !$desk['group'] && !$desk['total']): ?>
    <section class="sk-panel sk-clear">
        <div><span class="material-symbols-outlined">task_alt</span><h2>Semua tinjauan sudah selesai</h2>
        <p>Belum ada selisih, pengajuan koreksi, pesanan berisi barang atau klaim yang menunggu keputusan.</p></div>
        <div class="sk-shortcuts">
            <a href="index.php?view=counter"><span class="material-symbols-outlined">receipt_long</span><b>Antrean loket</b><small>Tagihan dan penyerahan</small></a>
            <a href="workshop.php"><span class="material-symbols-outlined">build</span><b>Workshop</b><small>Pekerjaan dan teknisi</small></a>
            <a href="giliran.php"><span class="material-symbols-outlined">point_of_sale</span><b>Giliran kas</b><small>Saldo dan bukti</small></a>
            <a href="pengaturan.php#kesehatan"><span class="material-symbols-outlined">monitor_heart</span><b>Kesehatan toko</b><small>Cadangan dan stok</small></a>
        </div>
    </section>
    <?php else: ?>
    <div class="sk-split">
        <section class="sk-panel sk-list" aria-label="Daftar pekerjaan">
            <form class="sk-search" id="desk-search" method="get" role="search">
                <input type="hidden" name="view" value="<?=$h($deskMode)?>">
                <input type="hidden" name="filter" value="<?=$h($desk['group'])?>">
                <input name="q" value="<?=$h($desk['query'])?>" type="search" maxlength="120" autocomplete="off" aria-label="Cari pekerjaan" placeholder="<?=$desk['admin']?'Nomor atau pengajuan':'Nama, tiket, atau perangkat'?>">
                <button type="submit" aria-label="Cari" title="Cari (Alt+K)"><span class="material-symbols-outlined">search</span></button>
            </form>
            <nav class="sk-filters" aria-label="Saring pekerjaan">
            <?php foreach ([''=>'Semua']+$desk['groups'] as $key=>$name): ?>
                <a href="<?=$h($deskUrl(['filter'=>$key]))?>" <?=$key===$desk['group']?'aria-current="page"':''?>><?=$name?><?php $groupCount=$key===''?array_sum($desk['counts']):$desk['counts'][$key]; ?><b class="<?=$groupCount?'':'sk-zero'?>"><?=$groupCount?></b></a>
            <?php endforeach; ?>
            </nav>
            <?php if (!$desk['rows']): ?>
            <div class="sk-empty"><span class="material-symbols-outlined">inbox</span>
                <?php if ($desk['query']!=='' || $desk['group']): ?><h2>Tidak ada hasil yang cocok</h2><a href="index.php?view=<?=$h($deskMode)?>" class="sk-link">Hapus pencarian dan filter</a>
                <?php else: ?><h2><?=$desk['tech']?'Belum ada tugas untuk Anda':'Antrean masih kosong'?></h2>
                    <p><?=$desk['tech']?'Tiket akan muncul setelah Anda ditugaskan.':'Terima unit untuk membuat tiket pertama.'?></p>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="sk-cols" aria-hidden="true"><span><?=$desk['admin']?'Perlu keputusan':($desk['tech']?'Perangkat dan tiket':'Pelanggan dan tiket')?></span><span>Tahap</span><span><?=$desk['tech']?'Prioritas':'Rincian'?></span></div>
            <?php foreach ($desk['rows'] as $i=>$r): ?>
            <a class="sk-entry" data-row="<?=$i?>" <?=$chosen===$i?'aria-current="true"':''?> href="<?=$h($deskUrl(['page'=>$desk['page'],'item'=>$r['code']]))?>">
                <span class="sk-id"><span class="sk-thumb material-symbols-outlined"><?=$r['icon']?></span>
                    <span><strong><?=$h($deskMode==='counter'?$r['sub']:$r['title'])?></strong><small><?=$h($r['code'])?> · <?=$h($deskMode==='counter'?$r['title']:$r['sub'])?></small></span></span>
                <span class="sk-tag <?=$r['tone']?>"><?=$h($r['status'])?></span>
                <span class="sk-value"><strong><?=$h($r['amount'])?></strong><small><?=$h($r['label'])?></small></span>
                <span class="material-symbols-outlined">chevron_right</span>
            </a>
            <?php endforeach; ?>
            <?php if ($desk['pages']>1): ?>
            <nav class="sk-pages" aria-label="Halaman pekerjaan">
                <?php if ($desk['page']>1): ?><a href="<?=$h($deskUrl(['page'=>$desk['page']-1]))?>">Sebelumnya</a><?php endif; ?>
                <span><?=$desk['page']?> dari <?=$desk['pages']?></span>
                <?php if ($desk['page']<$desk['pages']): ?><a href="<?=$h($deskUrl(['page'=>$desk['page']+1]))?>">Berikutnya</a><?php endif; ?>
            </nav>
            <?php endif; endif; ?>
        </section>
        <?php if (!$desk['rows']): ?><div class="sk-panel sk-empty sk-desktop">Rincian pekerjaan akan tampil di sini.</div><?php endif; ?>
        <?php foreach ($desk['rows'] as $i=>$r): ?>
        <article data-card="<?=$i?>" class="sk-panel sk-detail" <?=$chosen===$i?'':'hidden'?>>
            <a class="sk-back" href="<?=$h($deskUrl(['page'=>$desk['page']]))?>"><span class="material-symbols-outlined">arrow_back</span>Kembali ke daftar</a>
            <div class="sk-code"><span><?=$h($r['code'])?></span><span class="sk-tag <?=$r['tone']?>"><?=$h($r['status'])?></span></div>
            <div class="sk-product"><div><h2 tabindex="-1"><?=$h($r['title'])?></h2><p><?=$h($r['sub'])?></p></div>
                <span class="material-symbols-outlined"><?=$r['icon']?></span></div>
            <p class="sk-desc"><?=$h($r['desc'])?></p>
            <dl><?php foreach ($r['fields'] as $name=>$value): ?><div><dt><?=$h($name)?></dt><dd><?=$h($value)?></dd></div><?php endforeach; ?></dl>
            <div class="sk-amount"><span><?=$h($r['label'])?></span><strong><?=$h($r['amount'])?></strong></div>
            <a class="sk-button" href="<?=$h($r['link'])?>"><?=$h($r['action'])?><span class="material-symbols-outlined">arrow_forward</span></a>
            <?php if (in_array($r['group'],['bayar','serah'],true)): ?><a class="sk-link" href="workshop.php?id=<?=(int)$r['id']?>">Detail tiket</a><?php endif; ?>
            <p class="sk-tip"><span class="material-symbols-outlined">info</span><?=$h($r['hint'])?></p>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
