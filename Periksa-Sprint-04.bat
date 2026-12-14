@echo off
setlocal
pushd "%~dp0" || exit /b 1
where php.exe >nul 2>&1
if errorlevel 1 (
  for /d %%D in ("%~dp0..\..\bin\php\php-*") do if exist "%%~fD\php.exe" call :usephp "%%~fD"
)
where node.exe >nul 2>&1 || goto :missing
node --check tools\servisku\reconcile.cjs || goto :failed
node tests\reconcile.cjs || goto :failed
where php.exe >nul 2>&1 || goto :missing
for %%F in (api\service-details.php api\inventory.php api\purchase-orders.php api\services.php includes\stock-availability.php includes\stock-units.php tests\stock-availability.php tools\servisku\inspect-copy.php inventory.php workshop.php kasir-retail.php) do (
  php -l "%%F" || goto :failed
)
php tests\stock-availability.php || goto :failed
node --check assets\js\workshop.js || goto :failed
call "%~dp0Periksa-Sprint-03.bat" || goto :failed
node tests\transactions.cjs --target || goto :failed
node --test tests\stock-flows.cjs || goto :failed
echo [OK] Uji otomatis stok, harga, transaksi dan rekonsiliasi selesai.
popd
exit /b 0

:usephp
set "PATH=%~1;%PATH%"
exit /b 0

:missing
echo [GAGAL] Periksa Node.js dan PHP dengan PDO SQLite di PATH.
:failed
echo [GAGAL] Simpan pesan di atas untuk pemeriksaan. Jangan migrasi database toko.
popd
exit /b 1
