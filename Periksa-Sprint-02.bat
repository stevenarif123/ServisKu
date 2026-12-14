@echo off
setlocal
pushd "%~dp0" || exit /b 1
echo Pemeriksaan ServisKu T01 sampai T08 dengan data transaksi sintetis.
echo Pengujian tidak memigrasikan atau memulihkan database toko.
node tools\servisku\readiness.cjs
set "result=%errorlevel%"
popd
echo Kode %result% - 0 otomatis lulus, 1 gagal, 2 tinjau inventaris.
if /I not "%~1"=="--no-pause" pause
exit /b %result%
