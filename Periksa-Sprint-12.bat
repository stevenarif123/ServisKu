@echo off
setlocal
pushd "%~dp0" || exit /b 1
where php.exe >nul 2>&1
if errorlevel 1 (
  for /d %%D in ("%~dp0..\..\bin\php\php-*") do if exist "%%~fD\php.exe" call :usephp "%%~fD"
)
node tests\local-release.cjs || goto :failed
node --test tests\operations.cjs tests\messages.cjs || goto :failed
node tests\gateway.cjs || goto :failed
call "%~dp0Periksa-Sprint-07.bat" || goto :failed
python -X utf8 tests\offline.py || goto :failed
echo [OK] U01-U07 lokal selesai. Bukti toko dan keputusan pemilik tetap diperlukan.
popd
exit /b 0

:usephp
set "PATH=%~1;%PATH%"
exit /b 0

:failed
echo [GAGAL] Periksa galat pertama. Jangan migrasi database toko.
popd
exit /b 1
