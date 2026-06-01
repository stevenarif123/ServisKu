<?php
/**
 * ServisKu - Halaman 403 Akses Ditolak
 */
http_response_code(403);
$pageTitle = '403 - Akses Ditolak';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Akses Ditolak — ServisKu</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        body { display:flex; align-items:center; justify-content:center; min-height:100vh; }
        .error-page { text-align:center; padding: var(--sp-2xl); }
        .error-code { font-size:5rem; font-weight:800; background:linear-gradient(135deg,var(--status-danger),var(--status-warning)); -webkit-background-clip:text; -webkit-text-fill-color:transparent; }
        .error-title { font-size:1.4rem; font-weight:700; margin:var(--sp-md) 0; }
        .error-msg { color:var(--text-muted); margin-bottom:var(--sp-xl); }
    </style>
</head>
<body>
<div class="error-page">
    <div class="error-code">403</div>
    <div class="error-title">Akses Ditolak</div>
    <p class="error-msg">Anda tidak memiliki izin untuk mengakses halaman ini.</p>
    <a href="/index.php" class="btn btn-primary">← Kembali ke Dashboard</a>
</div>
</body>
</html>
