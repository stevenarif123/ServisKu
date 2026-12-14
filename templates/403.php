<?php
http_response_code(403);
$origin = htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Akses terbatas — ServisKu</title>
    <link rel="stylesheet" href="<?= $origin ?>/assets/css/local.css">
    <link rel="stylesheet" href="<?= $origin ?>/assets/css/desk.css?v=<?=filemtime(BASE_PATH.'/assets/css/desk.css')?>">
</head>
<body class="sk-app sk-login">
    <main class="sk-panel sk-login-box w-full max-w-md text-center">
        <div class="sk-logo"><span class="material-symbols-outlined text-primary" aria-hidden="true">lock</span> ServisKu</div>
        <h1>Akses terbatas</h1>
        <p class="text-on-surface-variant mt-2 mb-6">Peran Anda tidak memiliki akses ke halaman ini. Hubungi admin toko jika Anda memerlukannya.</p>
        <a class="sk-button" href="<?= $origin ?>/index.php">Kembali ke beranda</a>
    </main>
</body>
</html>
