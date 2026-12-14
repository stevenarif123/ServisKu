@echo off
setlocal
pushd "%~dp0" || exit /b 1
where php.exe >nul 2>&1
if errorlevel 1 (
  for /d %%D in ("%~dp0..\..\bin\php\php-*") do if exist "%%~fD\php.exe" call :usephp "%%~fD"
)
call "%~dp0Periksa-Sprint-13.bat" || goto :failed
for %%F in (includes\work-queue.php templates\work-queue.php templates\header.php templates\footer.php templates\sidebar.php *.php) do php -l "%%F" || goto :failed
for %%F in (assets\js\desk.js assets\js\app.js assets\js\kasir.js assets\js\kasir-retail.js) do node --check "%%F" || goto :failed
python -X utf8 tests/desk.py || goto :failed
echo [OK] Sprint 14-17 lokal lulus. Rilis toko tetap menunggu verifikasi pemilik.
popd
exit /b 0

:usephp
set "PATH=%~1;%PATH%"
exit /b 0

:failed
echo [GAGAL] Periksa galat pertama. Jangan migrasi database toko.
popd
exit /b 1
