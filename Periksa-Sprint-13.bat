@echo off
setlocal
pushd "%~dp0" || exit /b 1
where php.exe >nul 2>&1
if errorlevel 1 (
  for /d %%D in ("%~dp0..\..\bin\php\php-*") do if exist "%%~fD\php.exe" call :usephp "%%~fD"
)
call "%~dp0Periksa-Sprint-12.bat" || goto :failed
python -X utf8 tests/role-pages.py || goto :failed
echo [OK] Sprint 13 lokal lulus. Rilis toko tetap menunggu verifikasi pemilik.
popd
exit /b 0

:usephp
set "PATH=%~1;%PATH%"
exit /b 0

:failed
echo [GAGAL] Periksa galat pertama. Jangan migrasi database toko.
popd
exit /b 1
