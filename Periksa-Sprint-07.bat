@echo off
setlocal
pushd "%~dp0" || exit /b 1
where php.exe >nul 2>&1
if errorlevel 1 (
  for /d %%D in ("%~dp0..\..\bin\php\php-*") do if exist "%%~fD\php.exe" call :usephp "%%~fD"
)
for %%F in (includes\service-intake.php includes\service-workflow.php includes\db.php includes\wa-helper.php api\communications.php api\customers.php api\services.php api\service-photos.php api\upload.php api\signature.php api\wa-send-status.php pelanggan.php input-servis.php workshop.php garansi.php) do (
  php -l "%%F" || goto :failed
)
for %%F in (assets\js\service-workflow.js assets\js\service-form.js assets\js\workshop.js) do (
  node --check "%%F" || goto :failed
)
node --test tests\workshop-flows.cjs || goto :failed
call "%~dp0Periksa-Sprint-06.bat" || goto :failed
echo [OK] Uji penerimaan, pelanggan, estimasi, pemeriksaan akhir dan regresi selesai.
popd
exit /b 0

:usephp
set "PATH=%~1;%PATH%"
exit /b 0

:failed
echo [GAGAL] Periksa galat pertama di atas. Jangan migrasi database toko.
popd
exit /b 1
