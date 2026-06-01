# ============================================================================
# ServisKu - PowerShell Launcher
# Jalankan: Right-click > Run with PowerShell
# ============================================================================

$Host.UI.RawUI.WindowTitle = "ServisKu Server"
$port = 8080
$host_ = "localhost"
$appDir = Split-Path -Parent $MyInvocation.MyCommand.Path

Write-Host ""
Write-Host "  ============================================" -ForegroundColor Cyan
Write-Host "       ServisKu - Service Management" -ForegroundColor White
Write-Host "  ============================================" -ForegroundColor Cyan
Write-Host ""

# Cek PHP
$phpPath = Get-Command php -ErrorAction SilentlyContinue
if (-not $phpPath) {
    Write-Host "  [ERROR] PHP tidak ditemukan di PATH." -ForegroundColor Red
    Write-Host "  Pastikan PHP sudah terinstall dan ada di PATH." -ForegroundColor Yellow
    Write-Host ""
    Read-Host "  Tekan Enter untuk keluar"
    exit 1
}

Write-Host "  [OK] PHP: $($phpPath.Source)" -ForegroundColor Green
Write-Host ""

# Cek apakah port sudah dipakai
$portInUse = Get-NetTCPConnection -LocalPort $port -ErrorAction SilentlyContinue | Where-Object { $_.State -eq "Listen" }
if ($portInUse) {
    Write-Host "  [INFO] Port $port sudah aktif. Membuka browser..." -ForegroundColor Yellow
    Start-Process "http://${host_}:${port}/"
    Start-Sleep -Seconds 2
    exit 0
}

# Buat folder yang dibutuhkan
$folders = @("database", "uploads", "uploads\photos", "storage", "storage\sessions", "backups")
foreach ($f in $folders) {
    $path = Join-Path $appDir $f
    if (-not (Test-Path $path)) { New-Item -ItemType Directory -Path $path -Force | Out-Null }
}

Write-Host "  [OK] Server berjalan di: http://${host_}:${port}/" -ForegroundColor Green
Write-Host ""
Write-Host "  ============================================" -ForegroundColor Cyan
Write-Host "   Browser akan terbuka otomatis..." -ForegroundColor White
Write-Host "   Tekan Ctrl+C untuk menghentikan server" -ForegroundColor Yellow
Write-Host "  ============================================" -ForegroundColor Cyan
Write-Host ""

# Buka browser setelah delay
Start-Job -ScriptBlock {
    Start-Sleep -Seconds 2
    Start-Process "http://localhost:8080/"
} | Out-Null

# Jalankan PHP server
php -S "${host_}:${port}" -t "$appDir" "$appDir\router.php"

Write-Host ""
Write-Host "  Server dihentikan." -ForegroundColor Yellow
Read-Host "  Tekan Enter untuk keluar"
