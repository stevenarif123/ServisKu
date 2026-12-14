<?php
/**
 * ServisKu - Template Footer
 * Tutup tag .main-content dan .app-layout
 */
?>
<?php if (isset($shortcuts)): ?>
<nav class="sk-mobile" aria-label="Pintasan ponsel">
<?php foreach ($shortcuts as $id=>$label): if (!isset($byId[$id])) continue; ?>
    <a href="<?=BASE_URL.$byId[$id]['href']?>" <?=$activePage===$id?'aria-current="page"':''?>><span class="material-symbols-outlined"><?=$byId[$id]['icon']?></span><?=$label?></a>
<?php endforeach; ?>
    <button type="button" aria-controls="sidebar" onclick="toggleSidebar()"><span class="material-symbols-outlined">apps</span>Lainnya</button>
</nav>
<?php endif; ?>
</main><!-- /main container -->
</div><!-- /flex app-layout -->

<!-- Scripts -->
<script src="<?= BASE_URL ?>/assets/js/app.js?v=<?= filemtime(BASE_PATH . '/assets/js/app.js') ?>"></script>
<?php if (isset($inlineScript) && $inlineScript): ?>
<script><?= $inlineScript ?></script>
<?php endif; ?>

<?php if (isset($extraScripts) && is_array($extraScripts)): ?>
    <?php foreach ($extraScripts as $src): ?>
        <?php
        $scriptSrc = (str_starts_with($src, 'http://') || str_starts_with($src, 'https://'))
            ? $src
            : BASE_URL . $src;
        ?>
        <script src="<?= $scriptSrc ?>"></script>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
