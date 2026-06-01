<?php
/**
 * ServisKu - Template Footer
 * Tutup tag .main-content dan .app-layout
 */
?>
</main><!-- /main container -->
</div><!-- /flex app-layout -->

<!-- Scripts -->
<script src="<?= BASE_URL ?>/assets/js/app.js"></script>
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
