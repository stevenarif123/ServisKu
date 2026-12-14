@echo off
setlocal
pushd "%~dp0" || exit /b 1
where php.exe >nul 2>&1
if errorlevel 1 (
  for /d %%D in ("%~dp0..\..\bin\php\php-*") do if exist "%%~fD\php.exe" call :usephp "%%~fD"
)
call "%~dp0Periksa-Sprint-04.bat" || goto :failed
for %%F in (includes\checkout.php includes\helpers.php api\finance.php api\corrections.php koreksi.php cetak-nota.php templates\sidebar.php templates\footer.php kasir.php) do (
  php -l "%%F" || goto :failed
)
for %%F in (assets\js\app.js assets\js\koreksi.js tests\payment-flows.cjs) do (
  node --check "%%F" || goto :failed
)
node --test tests\payment-flows.cjs || goto :failed
echo [OK] Uji pembayaran, pengulangan, koreksi dan alur stok selesai.
popd
exit /b 0

:usephp
set "PATH=%~1;%PATH%"
exit /b 0

:failed
echo [GAGAL] Periksa pesan pertama di atas. Jangan migrasi database toko.
popd
exit /b 1
