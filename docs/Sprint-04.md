# Sprint 04 — Reservasi dan nomor seri

**12 Desember 2026 · T13–T16 siap ditinjau teknisi · U03 belum lengkap**

Pengujian memakai kode lokal di atas Git `12c6fba`, PHP 8.2.4, PDO SQLite, Node.js v26.4.0, serta data fiktif. Database toko belum dimigrasikan. Pengujian tidak mengirim WhatsApp.

## Cara kerja

- **Saldo.** Stok bebas adalah stok fisik dikurangi reservasi servis, DP retail, part terpasang yang belum lunas, dan unit karantina. Draf retail belum menahan stok. Pencarian kasir dan workshop menampilkan jumlah bebas. Detail persediaan menampilkan setiap kelompok.
- **SN.** Masukkan satu nomor seri per unit saat mengisi stok awal, menerima barang, atau mengeluarkan barang. API penerimaan PO menerima `serial_numbers` per baris. Servis dan retail memakai satu baris per SN. Pembandingan mengabaikan spasi tepi dan kapital ASCII dalam SKU yang sama. Bonus berserial tetap ditolak.
- **Workshop.** Tambahkan part untuk memesan. Gunakan **Pasang** setelah pemasangan fisik. Setelah DP, pemasangan part yang sudah dipesan tetap dapat dicatat tanpa mengubah harga dan jumlah. Pelunasan mengurangi stok fisik satu kali. Riwayat per SN dapat dibuka dari detail persediaan.
- **Pembatalan.** Tanpa dana dan tanpa pemasangan, pembatalan melepaskan reservasi. Jika part sudah dipasang, lepaskan fisiknya dahulu dan konfirmasikan karantina. API meminta `disposition=karantina` saat membatalkan tiket terkait. Penghapusan part terpasang juga mengarantina unit. Nota dengan DP atau pelunasan harus melalui koreksi. Retur dan pengembalian DP dijelaskan di [Sprint 05](Sprint-05.md). Pengeluaran dari karantina masih menunggu keputusan pemilik.
- **Transaksi.** Kasir dan workshop memperoleh hak tulis SQLite sebelum mengubah alokasi. Status dan pemilik SN diperiksa ulang pada transaksi yang menyimpan perubahan. View dan trigger sementara hanya berlaku di koneksi yang memasangnya. Penulisan langsung ke SQLite berada di luar pengaman API.

## Migrasi dan pemulihan

Riwayat stok diperkenalkan pada v3. Instalasi baru memakai skema [v6](Sprint-07.md). Pada instalasi lama, ikuti [prosedur salinan kerja](Sprint-02.md#latihan-pada-salinan) setelah [latihan pemulihan](T02-Pemulihan.md). Periksa versi 6, status `current`, `missing` kosong, dan `changed=false` saat pengulangan. Jangan menjalankan pembaruan pada database toko selama tahap uji.

Migrasi menambahkan `service_details.stock_state`, `stock_events` dan indeks. Nilai `installed_at` lama terisi saat memasukkan part sehingga tidak cukup untuk menyimpulkan pemasangan. Rincian lama dibiarkan tanpa status. Penanganan part lama yang belum jelas memerlukan pemeriksaan dokumen asal. Jika verifikasi gagal, hentikan penggunaan salinan kerja dan pulihkan salinan baru dari cadangan terverifikasi.

## Bukti uji sintetis

Jalankan dari akar proyek.

```powershell
.\Periksa-Sprint-04.bat
```

Saat Sprint 04 peluncur memeriksa sintaks, 23 kasus rekonsiliasi, SQLite dua koneksi, Sprint 03 termasuk 8 uji migrasi, 4 transaksi target dan 8 skenario di [stock-flows.cjs](../tests/stock-flows.cjs).

| Tugas dan skenario | Hasil aktual |
|---|---|
| T13 · Saldo dan mutasi | Masuk 1, masuk 1, penyesuaian keluar 1 dan PO masuk 2 menghasilkan stok 3. Setelah stok sengaja diubah ke 5 dan satu mutasi dirusak, laporan tetap menghitung 3 serta menandai mutasi bermasalah. |
| T14 · A05 | Teknisi memesan unit terakhir. Pembayaran retail ditolak. Stok tetap 1, nilai dibayar Rp0, status belum bayar, tanpa mutasi, pembayaran, jurnal atau pendapatan. Pelunasan servis dan percobaan ulang menghasilkan satu mutasi dan satu jurnal Rp80.000. |
| T15 · A06 | SN kosong, ganda, jumlah tidak sesuai dan pemilik berbeda ditolak. Reservasi tanpa pemasangan dilepas sekali. Pembatalan berulang tidak mencabut DP retail atas SN yang sudah digunakan kembali. |
| T15 · Pemasangan | Part terpasang tetap terikat saat DP. Penghapusan nota berbayar ditolak. Pembatalan tanpa konfirmasi karantina ditolak. Setelah konfirmasi, stok fisik 1, karantina 1, bebas 0. |
| T16 · Dua kasir | Dua proses PHP dengan akun kasir berbeda menunggu satu sama lain sebelum memanggil API untuk satu unit. Satu nota lunas, satu tetap belum bayar, satu stok keluar, satu pembayaran, satu pendapatan dan satu jurnal untuk kasir yang menang. |
| T16 · Kegagalan simpan | Kegagalan penulisan log yang dipaksakan membatalkan pelepasan SN dan penghapusan rincian. Penghapusan tiket antrian tanpa dana kemudian melepaskan unit. |
| Pemulihan v3 | Salinan yang dipulihkan memuat lampiran fiktif, urutan masuk, dipesan, terpasang, terjual dan penerimaan Rp80.000. Rekonsiliasi menghasilkan kode 0 dan selisih Rp0. |

Uji terpisah di Chromium dengan server PHP lokal dan aset eksternal diblokir memeriksa fungsi formulir. Dua unit dimasukkan, satu dipasang, dan satu terjual Rp80.000. Detail persediaan menunjukkan fisik 1 dan bebas 0. Riwayat unit merujuk ke nota yang tepat. Pembatalan melalui workshop memindahkan unit terpasang ke karantina. Tampilan cetak dan dua perangkat fisik belum diuji.

## Pemeriksaan salinan untuk T21–T23

Gunakan salinan konsisten yang telah dipulihkan ke lokasi terpisah. Perintah tidak memuat aplikasi atau menjalankan migrasi. Koneksi sumber dibuka hanya-baca. Ganti lokasi contoh dengan lokasi salinan.

```powershell
node tools/servisku/reconcile.cjs --copy "D:\uji\salinan-servisku.sqlite" Asia/Makassar
```

Zona Asia/Makassar adalah asumsi laporan, dapat diganti dengan Asia/Jakarta bila sesuai keputusan toko. Rekonsiliasi v4 mengelompokkan waktu UTC dari jurnal baru dan persetujuan koreksi. Waktu lama tidak digeser.

| Keluaran | Arti |
|---|---|
| cash_by_day | Penerimaan jurnal per tanggal lokal, kanal dan metode, termasuk nominal diserahkan, kembalian, pengembalian dana dan penerimaan bersih. Tidak menghitung pendapatan akrual atau laba. |
| absolute_finance_difference | Jumlah selisih absolut penerimaan jurnal dan pengembalian terhadap finance_logs yang tertaut. Baris finance_logs tanpa tautan tidak direkonstruksi. |
| stock_reconstruction | Saldo sebelum mutasi pertama, hasil perhitungan dari mutasi, saldo tersimpan dan jumlah mutasi bermasalah per barang. Saldo pembuka tanpa bukti ditandai untuk pemeriksaan. |
| issues | Kandidat selisih, misalnya stok negatif, SN ganda, bonus bertarif, pembayaran retail berlebih, sumber atau waktu tidak valid. Periksa bukti sebelum koreksi. |
| missing | Pemeriksaan yang belum dapat dilakukan, misalnya jurnal v2 atau tabel unit tidak tersedia. |

Kode keluar 0 berarti tidak ada temuan dalam cakupan yang diperiksa. Kode 1 berarti ada temuan atau informasi yang tidak tersedia. Kode 2 berarti pemeriksaan tidak selesai. Sejak Sprint 06 pemeriksaan juga mencakup selisih biaya dan mutasi PO. Rekonstruksi HPP dan seluruh penerimaan lama tetap memerlukan bukti.

## Sisa pemeriksaan

1. Teknisi meninjau bukti T13–T16 dan membandingkan unit fisik dengan saldo serta riwayat pada salinan terpisah. Periksa `serial_ownership`, `serial_balance` dan `unverified_parts` sebelum menindaklanjuti data lama.
2. Lihat [hasil T17–T20](Sprint-05.md) untuk kegagalan simpan, pengulangan DP, retur dan pemulihan v4. Disposisi akhir barang karantina masih perlu dikonfirmasi.
3. U03 juga mencakup penerimaan PO bertahap 4 dan 6, pengulangan dan retur. Persetujuan rilis masih ditahan.
