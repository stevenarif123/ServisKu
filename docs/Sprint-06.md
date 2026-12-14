# Sprint 06 · Laporan dan pengujian inti

**13 Desember 2026 · T21–T24 · Menunggu tinjauan pemilik dan pengelola pembukuan**

[Checklist](Checklist-Implementasi-ServisKu.md#sprint-6-laporan-dan-kelulusan-inti) · [Serah terima](../handout.md) · [Pembayaran dan retur](Sprint-05.md)

Uji lokal memakai perubahan di atas Git `12c6fba`, Windows, PHP 8.2.4, PDO SQLite dan Node.js v26.4.0. Seluruh contoh memakai data fiktif dengan pajak nol. Database toko tidak dimigrasikan. Tidak ada pengiriman WhatsApp atau transfer uang.

## T21 dan T22 · Periode, HPP dan laporan bersama

A04, A07, A23 · R06 · U02, U03, U07

Sebelum perbaikan, retail Rp200.000 dengan diskon Rp20.000 dan modal Rp110.000 menghasilkan ringkasan Rp0, penjualan di margin Rp200.000 dan CSV Rp180.000. Bulan itu hilang dari pembanding. Setelah perbaikan, penjualan Rp180.000, HPP Rp110.000 dan laba kotor Rp70.000. Bulan yang hanya memiliki retail, hanya beban atau tanpa transaksi tetap muncul.

[ShopReport](../includes/reports.php) membaca kejadian dalam satu transaksi baca SQLite per laporan. Dashboard, kedua API kasir, [laporan](../laporan.php), [API laporan](../api/laporan.php) dan [CSV keuangan](../api/export.php) memakai sumber yang sama. Pada tab Transaksi buka detail nota untuk melihat ID jurnal atau koreksi, catatan keuangan dan mutasi stok. Pada tab Beban & pemasok, admin dapat mencatat beban dan pembayaran yang sudah dilakukan. Tanggal pencatatan memakai hari ini walaupun periode yang ditinjau berbeda.

| Aturan sementara yang perlu disahkan pemilik | Cara menghitung |
|---|---|
| Zona toko | `SERVISKU_TIMEZONE` memakai `Asia/Makassar` secara bawaan. Jurnal, keputusan koreksi dan kejadian keuangan baru menyimpan waktu UTC. Periode lokal dimulai pukul 00.00 dan berakhir tepat sebelum 00.00 periode berikutnya. |
| Kas pelanggan | Jumlah diterima setelah kembalian dihitung sesuai tanggal tiap pembayaran. Dana kembali mengurangi penerimaan bersih pada tanggal persetujuan. Metode dipisah per kanal. |
| Penjualan | Nilai tagihan setelah diskon diakui saat lunas. DP masuk ke penerimaan pada harinya. Retur yang disetujui mengurangi penjualan, pengembalian DP hanya mengurangi penerimaan bersih. |
| Harga pokok | Gunakan harga beli tersimpan pada baris dikali jumlah, termasuk hadiah sekali. HPP dibalik hanya untuk retur layak jual. Barang karantina menunggu keputusan akhir. |
| Persediaan | Rata-rata tertimbang stok fisik dan pembelian, dibulatkan ke rupiah per unit. Ongkir dibagi menurut nilai penerimaan kumulatif. Jika semua barang gratis, gunakan jumlah unit. |
| Hasil usaha | Penjualan dikurangi HPP dan beban usaha. Barang masuk serta pembayaran pemasok dicatat terpisah. Saldo pemasok dan piutang merupakan posisi saat ini. |

[Penerimaan PO](../api/purchase-orders.php) menggunakan `request_id` dan `expected_received` untuk membedakan pengulangan dari penerimaan baru. Pembayaran pemasok memerlukan ID permintaan, sisa tagihan yang dilihat admin dan nomor bukti. Aplikasi hanya mencatat transaksi. Setiap tahap penerimaan memiliki tautan sendiri ke mutasi persediaan.

## T23 · Pemeriksaan data lama

A03, A04, A06, A07 · R03, R04, R05, R06

1. Pulihkan cadangan dan lampiran di lokasi terpisah mengikuti [T02](T02-Pemulihan.md). Pertahankan pembanding asli dan buat salinan kerja tambahan.
2. Jalankan [pemeriksaan salinan](../tools/servisku/inspect-copy.php) lewat perintah di bawah. Simpan temuan dengan ID internal di lokasi terbatas.
3. Kelompokkan tagihan berlebih, bonus tertagih, SN tertahan, selisih antara pembayaran dan jurnal, pendapatan tanpa jurnal, biaya PO lama, selisih mutasi dan nilai PO. Selisih hasil simulasi Rp2.000 terdeteksi. Setiap kasus perlu bukti, keputusan pemilik dan pemeriksaan ulang.
4. Ikuti [latihan migrasi](Sprint-02.md#latihan-pada-salinan) pada salinan kerja. Versi 5 menambahkan `finance_events` dan `finance_stock_movements`. Target saat ini adalah [v6](Sprint-07.md). Saat diulang, pastikan `current`, `missing=[]` dan `changed=false`. Jika gagal, gunakan kembali salinan pembanding dengan versi kode yang sesuai.
5. Bandingkan ulang laporan, nota, saldo dan mutasi. Tanpa jurnal, penjualan lunas lama memakai tanggal yang tersimpan dan diberi tanda. Sistem tidak merekayasa penerimaan atau tanggal DP. Pengeluaran lama berawalan `Penerimaan PO #` ditandai sebagai persediaan untuk ditinjau. Saldo pemasok lama memerlukan bukti terpisah.

```powershell
$salinan = Read-Host 'Jalur absolut salinan kerja'
php tools/servisku/migrate.php --check "$salinan"
node tools/servisku/reconcile.cjs --copy "$salinan" Asia/Makassar
$LASTEXITCODE
```

Kode rekonsiliasi 0 berarti tidak ditemukan masalah dalam cakupan pemeriksaan, 1 berarti ada temuan atau data belum tersedia, dan 2 berarti pemeriksaan gagal. Alat baca tidak mengubah data. Rekonsiliasi histori toko masih menunggu salinan terverifikasi.

## T24 · Bukti pengujian lokal

A01–A08, A22 · R01–R08, R17 · U01, U02, U03, U07

```powershell
.\Periksa-Sprint-06.bat
$LASTEXITCODE
```

[Peluncur](../Periksa-Sprint-06.bat) selesai dengan kode 0. Lulus 10 uji migrasi, 4 transaksi target, 8 skenario stok, 14 skenario pembayaran, 35 pemeriksaan rekonsiliasi, 19 uji inventaris, pemulihan dan distribusi, serta 10 [skenario laporan](../tests/report-flows.cjs). Pemeriksaan sintaks, sesi, peran, harga dan promo juga lulus.

| Pengujian | Hasil aktual |
|---|---|
| U01 · Pemulihan sintetis v5 | Lampiran dan riwayat unit pulih. Rp80.000 diterima, Rp60.000 dikembalikan, bersih Rp20.000, selisih Rp0. Admin dan kasir bisa membaca laporan, API dan CSV. Teknisi mendapat HTTP 403 pada ketiganya. |
| U02 · DP lintas bulan | Jurnal simulasi pada 30 November 23.59 WITA mencatat Rp100.000 melalui QRIS. Pada 1 Desember 00.01, tunai Rp250.000 menghasilkan penerimaan Rp200.000 dan kembalian Rp50.000. Penjualan Rp300.000 hanya di Desember. |
| U02 · Bonus dan nol | Jasa Rp80.000 dengan bonus bermodal Rp12.000 menghasilkan laba kotor Rp68.000 dan satu mutasi. Tagihan nol di kedua kasir tidak menambah penerimaan. |
| U02 · Gabungan dan CSV | Servis Rp300.000 dan retail Rp180.000 menghasilkan penjualan Rp480.000. HPP Rp210.000 dan beban Rp50.000 menyisakan hasil usaha Rp220.000. Pembelian stok Rp70.000 terpisah. |
| U03 · Retur | Retur layak jual satu dari dua unit menambah satu stok dan membalik HPP Rp60.000. Laba kotor tersisa Rp40.000. Retur karantina bulan berikutnya tidak membalik HPP. |
| U03 · PO | Empat unit Rp28.000 lalu enam unit Rp42.000 sudah termasuk ongkir Rp10.000. Pengulangan tidak menggandakan stok atau biaya. CSV menunjukkan mutasi terpisah. Pembayaran Rp40.000 menyisakan Rp30.000. |
| U02 · Beban | Pengulangan menghasilkan satu catatan. Jika audit penghapusan gagal, beban beserta kejadian keuangannya tetap ada. |

[Uji beban lokal](../tests/report-load.cjs) menjalankan lima akun bersamaan atas 10.000 tiket dan 5.000 SKU sintetis. Tiap operasi memiliki 20 sampel. Waktu mencakup proses PHP dan SQLite. Pengukuran belum mencakup jaringan, unggah, cetak atau layanan luar.

| Operasi | p95 lokal | Batas |
|---|---:|---:|
| Pencarian tiket | 400 ms | 2.000 ms |
| Pencarian barang | 305 ms | 2.000 ms |
| Pembayaran | 298 ms | 3.000 ms |

Uji Chromium terpisah memeriksa enam tab pada lebar 390 dan 1.100 piksel, tautan transaksi, kesamaan angka dashboard dan laporan, serta cadangan grafik dengan CDN diblokir. Pada instalasi sementara, diuji pula klik ganda, kehilangan respons setelah simpan, bukti pembayaran gagal, koreksi, cetak ulang, beban dan pembayaran pemasok.

Saat diuji berulang pada server bawaan PHP di Windows, HTML halaman stok sesekali terpotong meskipun server mengirim HTTP 200. Penyanggaan saja masih menyisakan satu respons terpotong pada 65.024 byte. [Templat halaman](../templates/header.php) kini mengumpulkan HTML dan memakai kompresi jika didukung pada server lokal Windows tersebut. Dengan gzip, formulir stok berhasil dibuka 160 kali berturut-turut pada salinan uji dan 40 kali di demo lokal. Periksa kembali jika browser atau server tidak mendukung kompresi.

## Keputusan rilis

**Rilis toko tetap ditahan.** Pengujian lokal belum membuktikan bahwa seluruh penghambat utama telah selesai di toko.

- Pemilik dan pembukuan perlu menyetujui zona waktu, dasar pengakuan penjualan, biaya, pajak, DP retail dan perlakuan retur karantina. Selesaikan setiap selisih data lama pada salinan.
- U01 memerlukan pembuktian usia cadangan paling lama 24 jam, pemulihan maksimal 60 menit dan cetak di perangkat toko.
- U03 menguji penerimaan bertahap melalui API. Antarmuka penerimaan PO lengkap dan pemeriksaan barang fisik menunggu Sprint 08. Giliran kasir dan hitung kas fisik menunggu Sprint 09.
- U07 memerlukan pengukuran ulang di perangkat toko dan pengujian tanpa internet secara menyeluruh pada Sprint 12. Uji grafik tanpa CDN hanya mencakup halaman yang diperiksa.
