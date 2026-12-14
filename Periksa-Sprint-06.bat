@echo off
setlocal
pushd "%~dp0" || exit /b 1
where php.exe >nul 2>&1
if errorlevel 1 (
  for /d %%D in ("%~dp0..\..\bin\php\php-*") do if exist "%%~fD\php.exe" call :usephp "%%~fD"
)
call "%~dp0Periksa-Sprint-05.bat" || goto :failed
for %%F in (templates\header.php includes\config.php includes\reports.php includes\schema-migrations.php api\laporan.php api\export.php api\kasir.php api\sales.php laporan.php index.php) do (
  php -l "%%F" || goto :failed
)
for %%F in (assets\js\kasir.js assets\js\kasir-retail.js assets\js\laporan.js tests\report-flows.cjs tests\report-load.cjs) do (
  node --check "%%F" || goto :failed
)
php tests\request-policy.php || goto :failed
node --test tests\inventory.test.cjs tests\recovery.test.cjs tests\release.test.cjs || goto :failed
node --test tests\report-flows.cjs || goto :failed
node tests\report-load.cjs || goto :failed
echo [OK] Uji laporan, rekonsiliasi dan beban lokal selesai. Validasi toko tetap diperlukan.
popd
exit /b 0

:usephp
set "PATH=%~1;%PATH%"
exit /b 0

:failed
echo [GAGAL] Periksa pesan pertama di atas. Jangan migrasi database toko.
popd
exit /b 1
