@echo off
setlocal
pushd "%~dp0" || exit /b 1
set "result=0"
echo ServisKu - pemeriksaan Sprint 01
echo Pemeriksaan ini tidak menjalankan backup, pemulihan toko atau distribusi.
echo.
echo [1/4] Uji sintetis T01, T02 dan T03
node --test tests/inventory.test.cjs tests/recovery.test.cjs tests/release.test.cjs
if errorlevel 1 goto failed
echo.
echo [2/4] Inventaris instalasi lokal
node tools/servisku/inventory.cjs
if errorlevel 3 goto failed
if errorlevel 2 (
  echo Inventaris perlu ditinjau.
  set "result=2"
) else if errorlevel 1 goto failed
echo.
echo [3/4] Reproduksi masalah pada versi audit 12c6fba
node tests/transactions.cjs --baseline
if errorlevel 1 (
  echo Hasil berbeda dari versi audit. Periksa juga kemungkinan perubahan kode.
)
echo.
echo [4/4] Uji target perbaikan
node tests/transactions.cjs --target
if errorlevel 1 goto failed
echo Target transaksi lulus. Periksa peringatan inventaris dan bukti pemulihan secara terpisah.
goto done
:failed
echo Ada pengujian gagal atau proses tidak dapat dijalankan. Jangan lakukan perubahan data.
set "result=1"
:done
popd
echo.
echo Kode hasil %result% - 0 target lulus, 1 perlu pemeriksaan, 2 inventaris perlu tinjauan.
echo Bagikan hanya ringkasan uji yang telah disamarkan.
if /I not "%~1"=="--no-pause" pause
exit /b %result%
