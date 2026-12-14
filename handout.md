# ServisKu · Serah terima untuk penerus

**14 Desember 2026 · Sprint 1–17 selesai diuji secara lokal · Skema 7 · Belum dirilis ke toko**

## Mulai dalam lima menit

1. Baca [hasil Sprint 14–17](docs/Sprint-14-17.md), lalu lihat [loket](docs/ux/sprint-17/loket.png), [penerimaan](docs/ux/sprint-17/penerimaan.png), [Workshop HP](docs/ux/sprint-17/workshop.png) dan [kasir](docs/ux/sprint-17/kasir.png). [Riset UX](docs/Riset-UX-ServisKu.md) menjelaskan alasan desain.
2. Periksa cabang dan status Git sebelum mengedit. Revisi `12c6fba` adalah titik awal audit. Perubahan semua sprint dikumpulkan dalam satu PR. Jalankan `git log -1 --oneline` untuk mengetahui revisi yang sedang dibuka.
3. Jalankan `python -X utf8 tests/desk.py` untuk uji singkat. Uji membuat paket, server lokal, dan SQLite sementara sendiri. Gunakan [peluncur lengkap](Periksa-Sprint-17.bat) sebelum menyerahkan perubahan. Persyaratan ada di [panduan pengujian](docs/Sprint-08-12.md#lingkungan-dan-cara-mengulang).
4. Untuk mencoba transaksi di demo, masuk sebagai kasir dan buka **Giliran** terlebih dahulu. Gunakan data fiktif. Detail lingkungan khusus mesin pengembang ada di `handout.local.md` apabila tersedia.

## Yang sudah diverifikasi

- Pengujian Sprint 17 lulus, termasuk 72 uji Node dan 92 uji gateway tiruan. Pemeriksaan tiga peran mencakup 39 kombinasi menu. [CSV aksesibilitas](docs/ux/Pemeriksaan-Sprint-17.csv) berisi 56 tampilan dari 23 halaman. Pemeriksaan otomatis tidak mengukur kemudahan penggunaan oleh petugas.
- Perbaikan terakhir memastikan nominal baru bisa diisi setelah ringkasan tiket dimuat. Saat berganti tiket, metode dan nominal lama dibersihkan. Uji interaksi, 14 uji pembayaran, verifikasi paket 146 berkas, dan audit 56 tampilan lulus kembali.
- Pada penyiapan PR, konfirmasi pembayaran eceran dan kembalian kini muncul sebelum pemuatan ulang daftar transaksi hari ini. Uji pada salinan indeks Git lulus untuk struk pertama, salinan struk, 14 skenario pembayaran dan verifikasi paket. Buat ulang paket dari revisi terbaru sebelum distribusi.
- Jika uji pencadangan beruntun berhenti merespons di Windows, periksa versi Node dan [uji pemulihan](tests/recovery.test.cjs). Pengatur waktu untuk proses uji Windows sudah disertakan. Jangan menguji pemulihan pada berkas toko.

## Lanjut dari sini

**Sprint 18 masih berupa usulan.** Awali dengan uji bersama kasir, teknisi, dan pemilik. Catat situasi awal, waktu, kesalahan dan bantuan yang diperlukan. Prioritaskan hambatan nyata sebelum menambah animasi atau mengubah tata letak.

| Peran | Skenario yang diperiksa | Kriteria selesai |
|---|---|---|
| Kasir | Cari pelanggan lama dengan dua perangkat, pilih unit, unggah foto, cek ringkasan dan tanda tangan | Unit benar, satu tiket terbit. Ukur target median empat menit setelah adaptasi. |
| Teknisi | Buka tugas dari HP, catat uji gagal dan periksa ulang | Tidak perlu menggeser papan. Unit belum bisa diserahkan bila uji gagal. |
| Kasir | Bayar sisa Rp80.000 dengan Rp100.000 lalu ulangi sesudah respons terputus | Kembalian Rp20.000, hanya satu penerimaan Rp80.000. |
| Pemilik | Tinjau selisih dua metode walaupun totalnya nol | Kedua selisih terlihat, putusan tercatat dan jurnal asal tetap utuh. |

**Batas rilis.** Uji kamera HP, printer, jaringan dan pemulihan pada salinan. Isi [lembar lima hari](docs/Panduan-Operasional.md) dan [checklist](docs/Checklist-Implementasi-ServisKu.md). Aktivasi WhatsApp nyata dan migrasi toko memerlukan keputusan terpisah. Merge kode tidak mengaktifkan layanan tersebut.

**Perhatian untuk pemilik.** Revisi awal sudah melacak berkas operasional. Periksa akses dan penanganan riwayat bersama pemilik. Aturan pengabaian tidak menghentikan pelacakan lama. Gunakan paket kode hasil [pembuat rilis](tools/servisku/release.cjs) untuk distribusi dan tinjau pemulihan sebelum mengganti instalasi. Jangan sertakan data operasional dalam commit, laporan, atau tangkapan layar.

## 1. Konteks proyek

- Folder kerja Windows berada di `D:\laragon\www\ServisKu`. Aplikasi menggunakan PHP, SQLite, JavaScript, dan gateway WhatsApp opsional berbasis Node.js.
- Targetnya adalah operasional satu bengkel dengan peran admin, kasir, dan teknisi. Rencana mencakup 48 tugas dalam 12 sprint dan tujuh kelompok uji.
- Audit awal mencakup 25 temuan pada revisi `12c6fba`. Gunakan [catatan perbandingan](docs/Sprint-07.md) untuk melihat konteks historis.
- Gunakan [checklist proyek](docs/Checklist-Implementasi-ServisKu.md) sebagai acuan. Kode A menandai temuan audit, R kebutuhan, T tugas, dan U kelompok uji.

## 2. Mulai di sesi berikutnya

Buka PowerShell dari folder proyek. Periksa perubahan yang belum di-commit dan file baru sebelum mengedit. Pertahankan pekerjaan lokal yang sudah ada.

```powershell
Set-Location -LiteralPath 'D:\laragon\www\ServisKu'
git status --short
git log -1 --oneline
git diff --stat
php -v
php -r "echo extension_loaded('pdo_sqlite') ? 'PDO SQLite OK' : 'PDO SQLite tidak tersedia';"
node --version
```

Periksa isi peluncur dan pastikan uji transaksi memakai direktori sementara serta data fiktif. Jangan mengarahkan pengujian ke database toko atau mengirim WhatsApp nyata. Jalankan perintah berikut satu per satu.

```powershell
Get-Content -LiteralPath .\Periksa-Sprint-17.bat
Get-Content -LiteralPath .\Periksa-Sprint-13.bat
Get-Content -LiteralPath .\Periksa-Sprint-12.bat
Get-Content -LiteralPath .\Periksa-Sprint-07.bat
Get-Content -LiteralPath .\Periksa-Sprint-06.bat
Get-Content -LiteralPath .\Periksa-Sprint-05.bat
Get-Content -LiteralPath .\Periksa-Sprint-04.bat
Get-Content -LiteralPath .\Periksa-Sprint-03.bat
.\Periksa-Sprint-17.bat
$LASTEXITCODE
```

[Peluncur Sprint 17](Periksa-Sprint-17.bat) menguji alur antarmuka setelah regresi Sprint 13. [Peluncur Sprint 13](Periksa-Sprint-13.bat) menjalankan [Sprint 12](Periksa-Sprint-12.bat) dan login browser untuk tiga peran. Sprint 12 memeriksa paket kode, operasi, pesan, gateway dan browser. Peluncur juga memanggil [Sprint 07](Periksa-Sprint-07.bat), [Sprint 06](Periksa-Sprint-06.bat), [Sprint 05](Periksa-Sprint-05.bat) beserta [Sprint 04](Periksa-Sprint-04.bat) dan [Sprint 03](Periksa-Sprint-03.bat). Jika gagal, catat galat pertama, perbaiki penyebabnya, lalu ulangi seluruh rangkaian. Untuk mengisolasi kegagalan, jalankan pemeriksaan terkait berikut.

| Perintah | Yang diperiksa |
|---|---|
| `python -X utf8 tests/desk.py` | Navigasi HP, draf, tanda tangan, tiket, kasir, cetak, dan pengulangan pembayaran |
| `node tests/reconcile.cjs` | Pengelompokan penerimaan, zona waktu, selisih, dan data yang belum tersedia |
| `php tests/stock-availability.php` | Dua koneksi SQLite, stok terakhir, pelepasan, DP, dan nomor seri |
| `node tests/promo-form.cjs` | Perilaku formulir dengan antarmuka dan API tiruan |
| `php tests/pricing.php` | Harga, bonus, DP, jurnal, penolakan nontunai, dan pembacaan salinan sintetis |
| `php tests/migrations.php` | Peningkatan skema, pengulangan, dan kegagalan migrasi |
| `node tests/transactions.cjs --target` | Transaksi aplikasi untuk A01, A03, A04, dan A05 |
| `node --test tests/stock-flows.cjs` | Delapan skenario unit, dua proses kasir, pemulihan v7 dan rekonsiliasi |
| `node --test tests/payment-flows.cjs` | Empat belas skenario pembayaran, kegagalan simpan, DP, pengulangan, koreksi, retur dan karantina |
| `node --test tests/report-flows.cjs` | Periode lokal, HPP, pengulangan, penerimaan dan pembayaran PO, CSV serta selisih historis |
| `node --test tests/workshop-flows.cjs` | Pelanggan, draf, persetujuan, hasil uji, usia pengambilan dan tiket terhapus |
| `node --test tests/operations.cjs` | Pengulangan PO, bukti nontunai, giliran, klaim dan pemulihan |
| `python -X utf8 tests/role-pages.py` | Login admin, kasir dan teknisi, menu, pintasan, konfigurasi debug dan tiga lebar layar |
| `node tests/report-load.cjs` | Lima kasir, 10.000 tiket, 5.000 SKU dan p95 tiap operasi PHP |

[Perintah lengkap dan prasyarat browser](docs/Sprint-08-12.md#lingkungan-dan-cara-mengulang) kini mencakup sembilan pengujian operasi, tiga skenario komunikasi dan pengujian Jest terisolasi.

**Lingkungan terverifikasi.** Peluncur Windows berhasil dijalankan dengan PHP 8.2.4, PDO SQLite dan Node.js v26.4.0. Target skema v7 menambahkan penyerahan, keputusan klaim, persetujuan dan bukti PO, giliran, kotak masuk dan pilihan pengingat. Skema v6 menambahkan bukti penerimaan, penggabungan pelanggan, estimasi dan pemeriksaan akhir. Tanda tangan membutuhkan GD. Kejadian keuangan dan mutasi per penerimaan tersedia sejak v5. Pembayaran dan koreksi diperkenalkan pada v4, pelacakan stok pada v3. Instalasi lama tidak menerima migrasi berversi otomatis. Ikuti [latihan pada salinan terpisah](docs/Sprint-02.md#latihan-pada-salinan).

## 3. Status dan lokasi perubahan

| Tahap | Pekerjaan yang tercatat | Bukti yang masih diperlukan |
|---|---|---|
| Sprint 01–02 · T01–T08 | 19 uji alat inventaris, pemulihan dan paket lulus. Uji kebijakan sesi, peran dan audit lulus. | Verifikasi hasil pemulihan dan cetak di lingkungan toko serta uji akses menyeluruh U01. |
| [Sprint 03](docs/Sprint-03.md) · T09–T12 | Form promo, harga, jurnal v2, migrasi dan skenario A01, A03, A04 lulus pada data sintetis. | API promo tiap peran dan kesesuaian layar, nota cetak serta laporan. |
| [Sprint 04](docs/Sprint-04.md) · T13–T16 | Skema v3, reservasi, pemasangan, pelacakan SN, karantina, stok bebas, persaingan dua kasir dan rekonstruksi mutasi. | Tinjauan teknisi, bukti fisik, anomali data lama, retur dan penerimaan PO bertahap untuk U03. |
| [Sprint 05](docs/Sprint-05.md) · T17–T20 | Skema v4, pembayaran atomik, pengulangan aman, bukti per cicilan, nota terkunci, persetujuan koreksi serta retur. | Persetujuan kasir dan pemilik, pemeriksaan fisik, kebijakan DP retail dan aturan akhir karantina. |
| [Sprint 06](docs/Sprint-06.md) · T21–T24 | Skema v5, laporan servis dan retail, pengelompokan pembayaran, HPP, biaya, PO, ekspor, deteksi selisih dan uji beban lokal. | Konfirmasi zona waktu, HPP dan retur, pemeriksaan data lama, perangkat toko serta persetujuan pemilik. |
| [Sprint 07](docs/Sprint-07.md) · T25–T28 | Skema v6, pelanggan dan perangkat, draf, bukti penerimaan, persetujuan berversi, pemeriksaan akhir dan status siap. | Tinjauan kasir, teknisi dan pemilik, kebijakan bukti dan uji pada perangkat toko. |
| [Sprint 08](docs/Sprint-08-12.md) · T29–T32 | Bukti penyerahan, klaim terkait tiket asal, persetujuan dan penerimaan per kiriman. | Kebijakan garansi, bukti wakil dan PO lama. |
| [Sprint 09](docs/Sprint-08-12.md) · T33–T36 | Satu laci bersama, struk dan salinan retail, simulasi lima giliran, pemulihan v6 dan v7. | Izin T35, pelatihan, lima hari operasional dan keputusan T36. |
| [Sprint 10–11](docs/Sprint-08-12.md) · T37–T44 | Gateway tiruan, kotak masuk per nomor, antrean persisten, pengingat per perangkat. | Pengujian manual bersama admin dan keputusan pemilik. Pengiriman otomatis ditahan. |
| [Sprint 12](docs/Sprint-08-12.md) · T45–T48 | Aset lokal, pemeriksaan tiga lebar layar, PDF A4, indikator kesehatan, prosedur serah kelola. | Perangkat dan jaringan toko, bukti operasional dan tanda tangan pemilik. |
| [Sprint 13](docs/Sprint-13.md) · Peninjauan tambahan | Ulangi pembuatan PO tanpa duplikasi, cocokkan bukti nontunai, sesuaikan pintasan peran dan periksa lebar area kerja. | Penanganan berkas publik bersama pemilik dan pemeriksaan toko. |
| [Sprint 14–17](docs/Sprint-14-17.md) · UI | Beranda per peran, empat tahap penerimaan, Workshop, pembayaran dan halaman operasional. | Validasi petugas, perangkat fisik dan jaringan toko. |

**Hasil uji lokal.** Bukti dan perintah pengujian ada di [Sprint 08–12](docs/Sprint-08-12.md), [Sprint 13](docs/Sprint-13.md) dan [Sprint 14–17](docs/Sprint-14-17.md). Dalam uji pemulihan v7 sintetis dengan lampiran, kas masuk Rp80.000, retur Rp60.000, penerimaan bersih Rp20.000 dan selisih Rp0. Database toko tidak dimigrasikan dan WhatsApp nyata tidak dikirim.

### Peta kode untuk penelusuran

| Alur | Berkas utama |
|---|---|
| Beranda, navigasi dan tata letak | `includes/work-queue.php`, `templates/work-queue.php`, `templates/sidebar.php`, `assets/css/desk.css`, `assets/js/desk.js` |
| Penyerahan, klaim dan PO | `templates/aftercare.php`, `templates/po-detail.php`, `api/operations.php`, `api/purchase-orders.php` |
| Giliran dan struk | `giliran.php`, `includes/shifts.php`, `cetak-retail.php` |
| Percakapan dan pengingat | `includes/messaging.php`, `includes/wa-helper.php`, `antrean-wa.php`, `cron/maintenance-reminder.php`, `wa-gateway/src/utils/queue.js` |
| Kesehatan dan aset | `includes/health.php`, `pengaturan.php`, `tools/servisku/frontend/build.cjs` |
| Penerimaan dan workshop | `includes/service-intake.php`, `includes/service-workflow.php`, `api/customers.php`, `api/services.php`, `assets/js/service-form.js`, `assets/js/service-workflow.js` |
| Aturan promo dan harga | `includes/promo-pricing.php`, `api/promotions.php`, `pengaturan-promo.php` |
| Pembayaran dan kasir | `api/kasir.php`, `api/sales.php`, `assets/js/kasir.js`, `assets/js/kasir-retail.js`, `cetak-nota.php` |
| Koreksi dan pengulangan | `includes/checkout.php`, `api/corrections.php`, `koreksi.php`, `assets/js/koreksi.js`, `assets/js/app.js` |
| Jurnal dan skema | `includes/payment-journal.php`, `includes/schema-migrations.php`, `tools/servisku/migrate.php` |
| Stok dan nomor seri | `includes/stock-availability.php`, `includes/stock-units.php`, `api/service-details.php`, `api/services.php`, `api/inventory.php`, `api/purchase-orders.php` |
| Laporan dan pembukuan | `includes/reports.php`, `index.php`, `laporan.php`, `api/laporan.php`, `api/export.php`, `api/finance.php`, `assets/js/laporan.js`, `assets/css/laporan.css` |
| Rekonsiliasi dan distribusi | `tools/servisku/inspect-copy.php`, `tools/servisku/reconcile.cjs`, `tools/servisku/release.cjs` |

## 4. Urutan penyelesaian inti

1. **Pertahankan hasil A05 dan A06.** Jalankan kembali uji stok sebelum dan sesudah perubahan kasir. Konfirmasikan bukti T13–T16 dengan teknisi sebelum mencentang checklist. U03 juga mencakup retur dan PO bertahap.
2. **Periksa data lama pada salinan.** Tinjau saldo pembuka, mutasi tidak konsisten, ketidaksesuaian SN dan part tanpa status pemasangan. Kolom `installed_at` lama terisi otomatis saat pencatatan part. Jangan menyimpulkan riwayat pemasangan dari tanggal itu saja.
3. **Tinjau pembayaran dan koreksi.** Cocokkan saldo, nota, persetujuan, bukti penyerahan dana serta kondisi barang. Tinjau pembagian diskon tingkat nota dan pajak saat retur. Aplikasi mencatat dana kembali tanpa melakukan transfer. Konfirmasikan aturan pengakuan penjualan dan HPP di Sprint 06.
4. **Rekonsiliasi dan uji rilis.** Cocokkan layar, nota, jurnal, mutasi stok, laporan, dan ekspor. Simpan revisi kode, data sintetis, hasil aktual, galat, dan bukti tersamarkan untuk setiap uji. Perbarui checklist setelah peninjau memeriksa bukti.
5. **Tinjau kesiapan toko.** Mulai dengan penanganan paparan GitHub dan pemeriksaan salinan data. Gunakan [lembar keputusan](docs/Panduan-Operasional.md#dukungan-dan-keputusan) untuk T35, T36, T44 dan T48. Simpan bukti tersamarkan dan tanggal persetujuan setiap peran.

| Skenario penerimaan | Hasil wajib |
|---|---|
| Tagihan Rp80.000, tunai Rp100.000 | Diterima Rp80.000, kembali Rp20.000. Kelebihan nontunai ditolak. |
| Jasa Rp80.000, bonus Rp25.000 dengan HPP Rp12.000 | Tagihan Rp80.000, laba kotor Rp68.000, stok bonus keluar sekali. |
| Tagihan Rp300.000, DP Rp100.000 lalu tunai Rp250.000 bulan berikutnya | Penerimaan Rp100.000 dan Rp200.000 pada periode masing-masing, kembalian Rp50.000. |
| Stok satu sudah dipesan teknisi | Retail ditolak tanpa pembayaran atau jurnal baru. Pelunasan servis tidak menggandakan mutasi. |

## 5. Data toko dan keputusan pemilik

Gunakan salinan konsisten yang sudah dipulihkan terpisah. Ganti lokasi contoh di bawah dengan lokasi salinan uji. Kedua perintah berikut ditujukan untuk pemeriksaan.

```powershell
php tools/servisku/migrate.php --check "D:\uji\salinan-servisku.sqlite"
node tools/servisku/reconcile.cjs --copy "D:\uji\salinan-servisku.sqlite" Asia/Makassar
```

Rekonsiliasi mengembalikan kode 0 bila tidak ada temuan dalam cakupannya, 1 bila ada selisih atau informasi yang belum tersedia, dan 2 bila proses gagal. Jurnal v2 tidak merekonstruksi pembayaran lama. Tinjau bukti sebelum mengoreksi transaksi historis.

Konfirmasikan zona waktu toko, prioritas promo, kebijakan DP retail, metode HPP, dan persetujuan koreksi dengan pemilik. Zona sementara `Asia/Makassar` dapat diganti lewat `SERVISKU_TIMEZONE`. Metode sementara memakai harga rata-rata tertimbang dengan ongkir dan membalik HPP saat retur layak jual. Jangan menggeser waktu historis yang asalnya belum jelas.

**Tahan rilis** sampai pemulihan, pengujian transaksi, dan rekonsiliasi inti terbukti. Uji toko lima hari dan aktivasi WhatsApp otomatis memerlukan keputusan pemilik yang terpisah.
