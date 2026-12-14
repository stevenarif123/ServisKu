@echo off
setlocal
pushd "%~dp0" || exit /b 1
where php.exe >nul 2>&1
if errorlevel 1 (
    for /d %%D in ("%~dp0..\..\bin\php\php-*") do if exist "%%~fD\php.exe" call :usephp "%%~fD"
)
where php.exe >nul 2>&1 || goto :missing
where node.exe >nul 2>&1 || goto :missing
php -r "exit(extension_loaded('pdo_sqlite') ? 0 : 1);" || goto :missing
for %%F in (includes\payment-journal.php includes\promo-pricing.php includes\schema-migrations.php api\kasir.php api\sales.php api\promotions.php pengaturan-promo.php tests\pricing.php tests\migrations.php) do (
    php -l "%%F" || goto :failed
)
for %%F in (assets\js\kasir.js assets\js\kasir-retail.js tools\servisku\release.cjs tests\transactions.cjs) do (
    node --check "%%F" || goto :failed
)
node tests\promo-form.cjs || goto :failed
php tests\pricing.php || goto :failed
php tests\migrations.php || goto :failed
node tests\transactions.cjs --pricing || goto :failed
echo [OK] Pemeriksaan Sprint 03 selesai.
popd
exit /b 0

:usephp
set "PATH=%~1;%PATH%"
exit /b 0

:missing
echo [GAGAL] Pastikan PHP dengan PDO SQLite dan Node.js tersedia di PATH.
:failed
echo [GAGAL] Pemeriksaan belum tuntas. Periksa pesan di atas.
popd
exit /b 1
