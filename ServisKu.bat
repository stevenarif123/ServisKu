@echo off
title ServisKu - Service Management System
color 0A

echo.
echo  ============================================
echo       ServisKu - Service Management
echo  ============================================
echo.
echo  Memulai server...
echo.

:: Konfigurasi
set PORT=8080
set HOST=localhost
set APP_DIR=%~dp0

:: Cek apakah PHP tersedia
where php >nul 2>nul
if %errorlevel% neq 0 (
    echo  [ERROR] PHP tidak ditemukan di PATH sistem.
    echo.
    echo  Pastikan PHP sudah terinstall dan ada di PATH.
    echo  Jika menggunakan Laragon, tambahkan:
    echo    C:\laragon\bin\php\php-8.x.x-Win32-vs16-x64
    echo  ke Environment Variables ^> PATH
    echo.
    pause
    exit /b 1
)

:: Cek apakah port sudah dipakai
netstat -ano | findstr ":%PORT% " | findstr "LISTENING" >nul 2>nul
if %errorlevel% equ 0 (
    echo  [INFO] Port %PORT% sudah digunakan.
    echo  Mencoba membuka aplikasi di browser...
    echo.
    start "" "http://%HOST%:%PORT%/"
    timeout /t 3 >nul
    exit /b 0
)

:: Buat folder yang dibutuhkan jika belum ada
if not exist "%APP_DIR%database" mkdir "%APP_DIR%database"
if not exist "%APP_DIR%uploads" mkdir "%APP_DIR%uploads"
if not exist "%APP_DIR%uploads\photos" mkdir "%APP_DIR%uploads\photos"
if not exist "%APP_DIR%storage" mkdir "%APP_DIR%storage"
if not exist "%APP_DIR%storage\sessions" mkdir "%APP_DIR%storage\sessions"
if not exist "%APP_DIR%backups" mkdir "%APP_DIR%backups"

echo  [OK] PHP ditemukan: 
php -v | findstr /i "PHP"
echo.
echo  [OK] Menjalankan server di http://%HOST%:%PORT%/
echo.
echo  ============================================
echo   Buka browser: http://%HOST%:%PORT%/
echo   Tekan Ctrl+C untuk menghentikan server
echo  ============================================
echo.

:: Buka browser setelah 2 detik (beri waktu server start)
start "" /b cmd /c "timeout /t 2 /nobreak >nul & start http://%HOST%:%PORT%/"

:: Jalankan PHP built-in server
cd /d "%APP_DIR%"
php -S %HOST%:%PORT% -t . router.php

echo.
echo  Server dihentikan.
pause
