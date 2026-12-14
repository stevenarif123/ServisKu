<?php
/**
 * ServisKu - Router untuk PHP Built-in Server
 * 
 * File ini menggantikan .htaccess saat menggunakan `php -S`
 * Jangan gunakan file ini di Apache/Nginx — gunakan .htaccess
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$requestedFile = __DIR__ . $uri;

// ── Blokir akses ke folder/file sensitif ──────────────────────────────────────
$blockedPatterns = [
    '#^/(database|includes|backups|vendor|storage|wa-gateway|logs|tools|tests|templates|\.kiro)(/|$)#i',
    '#\.(db|sqlite|sqlite3|log|env|sh)$#i',
    '#^/\..+#', // file yang dimulai dengan titik
];

foreach ($blockedPatterns as $pattern) {
    if (preg_match($pattern, $uri)) {
        http_response_code(403);
        echo '403 Forbidden';
        return true;
    }
}

// ── Izinkan akses ke cron/backup-db.php (dilindungi auth di script) ───────────
if (preg_match('#^/cron/backup-db\.php#', $uri)) {
    return false; // Let PHP handle it
}

// ── Blokir akses ke folder cron lainnya ───────────────────────────────────────
if (preg_match('#^/cron/#', $uri)) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}

// ── Serve static files langsung ───────────────────────────────────────────────
if ($uri !== '/' && is_file($requestedFile)) {
    // Jangan serve .bat file
    if (preg_match('#\.bat$#i', $uri)) {
        http_response_code(403);
        echo '403 Forbidden';
        return true;
    }
    return false; // PHP built-in server akan serve file statis
}

// ── Default: serve index.php atau file PHP yang diminta ───────────────────────
if ($uri === '/') {
    $uri = '/index.php';
    $requestedFile = __DIR__ . $uri;
}

if (is_file($requestedFile)) {
    return false;
}

// 404 untuk file yang tidak ditemukan
http_response_code(404);
echo '404 Not Found';
return true;
