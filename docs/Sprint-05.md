# Sprint 05 — Pembayaran, retur dan pengembalian DP

**13 Desember 2026 · T17–T20 siap ditinjau kasir dan pemilik · U02 dan U03 masih terbuka**

Pengujian memakai perubahan lokal di atas Git `12c6fba`, PHP 8.2.4, PDO SQLite dan Node.js v26.4.0 di Windows. Basis, sesi, bukti dan cadangan uji dibuat terpisah. Tidak ada migrasi database toko, pengiriman WhatsApp atau perpindahan uang nyata.

## Panduan kasir

1. Buka nota servis atau retail dan cocokkan barang, diskon, metode serta saldo. Untuk nontunai, lampirkan JPG, PNG atau WEBP hingga 5 MB untuk setiap pembayaran. Kasir servis mengunggah bukti dahulu. Retail menyertakan gambar saat menyimpan pembayaran.
2. Gunakan **Simpan DP** untuk pembayaran sebagian. Setelah DP, harga, diskon, pajak dan rincian tagihan terkunci. DP retail aktif tetap dapat dibuka lintas hari. Pemasangan part yang dipesan pada servis masih dapat dicatat sebelum ada pengajuan koreksi.
3. Jika koneksi terputus, cek riwayat dan saldo terlebih dahulu. Bila perlu, ulangi pengiriman dari tab yang sama dengan data yang sama. Jangan menerima uang dua kali. ID yang belum terkonfirmasi disimpan di tab browser. Menutup tab, mengganti perangkat atau menghapus penyimpanan dapat menghilangkan ID tersebut.
4. Buka **Keuangan → Retur dan DP**, pilih jenis nota dan masukkan nomor lengkap. Untuk nota lunas, pilih satu baris barang dan jumlah yang diretur. Pilih **Karantina** bila kelayakan jual belum dipastikan. Isi nominal, metode, alasan serta rujukan bukti, lalu ajukan.
5. Admin yang berbeda memeriksa barang dan bukti, mengisi catatan, lalu menyetujui atau menolak. Pengajuan tertunda menahan pembayaran lanjutan. Persetujuan mencatat pengembalian dalam pembukuan. Petugas tetap perlu memeriksa penyerahan uang atau transfer yang dilakukan terpisah.

## Aturan yang perlu dikonfirmasi pemilik

- Pengaju dapat berupa kasir atau admin. Hanya admin lain yang dapat memberi keputusan. Satu nota memiliki paling banyak satu pengajuan aktif melalui API.
- Pengembalian DP mencakup seluruh dana yang diterima dan menutup nota. Reservasi dilepas tanpa menambah fisik. Part terpasang harus dilepas untuk karantina. Nota dan jurnal penerimaan asal tetap tersimpan.
- Retur berlaku untuk barang pada nota lunas yang memiliki riwayat penjualan. Barang masuk fisik satu kali. Karantina tidak menambah jumlah siap jual. Batas nominal mengikuti nilai baris setelah potongan baris, jumlah unit yang diretur dan sisa dana pada nota. Kasir dan admin memeriksa pembagian diskon tingkat nota dan pajak. Bonus bernilai nol tidak menghasilkan dana keluar.
- Pengembalian sebagian DP, koreksi biaya jasa tanpa barang, serta pelepasan barang dari karantina belum dicakup. Perlu keputusan pemilik untuk kebijakan tersebut dan penggunaan DP retail.
- Bukti gambar diperiksa format serta keterkaitannya dengan pembayaran. Aplikasi tidak memvalidasi penerimaan dana ke bank. Pengajuan koreksi menggunakan rujukan bukti tertulis.

## Bukti teknis

Sebelum perubahan, pengiriman ulang DP retail Rp30.000 dapat menghasilkan saldo Rp60.000. Permintaan servis berulang memicu galat keunikan jurnal. Perubahan biaya setelah DP juga masih diterima. Jalankan rangkaian terbaru dari akar proyek.

```powershell
.\Periksa-Sprint-05.bat
$LASTEXITCODE
```

Peluncur memanggil Sprint 04 dan Sprint 03. Hasil terakhir berkode 0. Sebanyak 9 uji migrasi, 4 transaksi target, 8 skenario stok, 28 pemeriksaan rekonsiliasi dan 14 [skenario pembayaran](../tests/payment-flows.cjs) lulus. Uji sesi serta 19 uji inventaris, cadangan dan distribusi juga dijalankan terpisah.

| Tugas | Hasil aktual pada data sintetis |
|---|---|
| T17 · R02–R04 | Kegagalan yang dipaksakan saat menulis keuangan, jurnal dan audit pada kedua kanal membatalkan seluruh pembayaran, termasuk bonus, stok dan hasil permintaan. Setelah pemicu kegagalan dilepas, ID yang sama dapat digunakan untuk satu keberhasilan. |
| T18 · R03 | Dua proses mengirim DP Rp30.000 dengan ID yang sama. Satu penerimaan dan satu jurnal tersimpan. Pada sisa Rp50.000, tunai Rp70.000 menghasilkan kembalian Rp20.000. Pengulangan sesudah lunas mengembalikan jawaban DP semula. Nominal nontunai berlebih serta versi, keranjang dan saldo kedaluwarsa ditolak. |
| T19 · R05 | Biaya dan rincian setelah DP, pembatalan langsung atas dana masuk, penghapusan penerimaan dan penyerahan sebelum lunas ditolak. |
| T20 · R05 | Retur satu dari tiga unit dilanjutkan dua unit sisanya. Pengulangan keputusan tidak menambah mutasi. Pengembalian DP retail melepaskan SN. Part terpasang pada servis masuk karantina. Penolakan mempertahankan dana dan reservasi. Retur bonus tidak membuat catatan uang keluar. |
| Pemulihan v4 | Salinan terpisah memuat lampiran, tiga hasil permintaan, riwayat SN hingga karantina, penerimaan Rp80.000 dan retur Rp60.000. Penerimaan bersih Rp20.000. Selisih terhadap catatan keuangan Rp0, tanpa temuan rekonsiliasi. |

Pengujian Chromium terpisah memakai server lokal dan memblokir akses eksternal. Klik ganda dan hilangnya respons setelah penyimpanan tidak menggandakan DP. Gambar tidak valid ditolak. Bukti transfer DP servis tidak terpilih saat pelunasan. Kegagalan audit retail menghapus berkas pembayaran yang gagal, sedangkan pengiriman ulang setelah sukses menyisakan satu berkas. Pengajuan kasir, persetujuan admin, karantina dan halaman cetak ulang servis setelah pengembalian DP terverifikasi. Printer fisik, dua perangkat toko dan gateway nyata belum diuji.

## Skema, rekonsiliasi dan pemulihan

Pakai [salinan kerja hasil pemulihan](Sprint-02.md#latihan-pada-salinan). Periksa versi 6, status `current`, `missing` kosong dan `changed=false` saat pengulangan. Instalasi lama tidak dimigrasikan otomatis. Pembayaran dan koreksi memerlukan v4. Bila verifikasi gagal, kembali ke salinan terverifikasi dengan kode yang sesuai. Jangan menghapus riwayat untuk memaksakan migrasi ulang.

- `checkout_requests` mencatat ID, operasi, petugas, sidik data dan hasil transaksi. Pengulangan identik mengembalikan hasil terdahulu. Perbedaan petugas atau isi ditolak. SQLite mengunci penulisan sebelum membaca ulang nota, jurnal dan saldo. Cetak dan tautan WhatsApp tersedia setelah penyimpanan.
- `payment_corrections` menautkan keputusan ke nota, baris dan catatan keuangan. Dana kembali yang disetujui dicatat positif dengan tipe `pengembalian`. Retur menghubungkan mutasi fisik dan riwayat unit ke nomor koreksi.
- [Rekonsiliasi salinan](Sprint-04.md) menghitung `received`, `refunded` dan `net` per kanal, metode serta tanggal lokal berdasarkan waktu UTC pembayaran dan persetujuan. Data tanpa jurnal atau bukti penjualan yang cukup perlu pemeriksaan manual.
- [Sprint 06](Sprint-06.md) menyatukan dashboard, HPP, periode dan ekspor. Peninjau tetap perlu memeriksa U02 dan U03, termasuk penerimaan PO bertahap.
