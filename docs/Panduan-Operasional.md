# ServisKu · panduan uji dan serah kelola

**13 Desember 2026 · Skema 7 · Usulan untuk pemilik, kasir dan teknisi**

[Catatan versi dan bukti](Sprint-08-12.md) · [Serah terima proyek](../handout.md) · [Checklist](Checklist-Implementasi-ServisKu.md)

## Sebelum membuka toko

1. Pemilik memeriksa akses GitHub, kata sandi, akun staf, masa garansi dan kebijakan bukti. Pada pemeriksaan lokal, 33 berkas operasional masih terlacak dalam repositori yang teridentifikasi publik. Batasi akses bersama administrator GitHub, tinjau paparan, cabut sesi yang mungkin terdampak, ganti rahasia terkait dan sepakati penanganan riwayat. Berkas yang sudah terlacak tetap ada meski masuk `.gitignore`. Hindari publikasi selama pemeriksaan.
2. Admin memeriksa **Pengaturan → Kesehatan toko**. Perhatikan waktu dan jenis cadangan terakhir, tugas gagal, stok bebas negatif, kesesuaian SN, selisih terbuka dan antrean. Catatan aplikasi hanya tersedia jika tugas sempat berjalan. Periksa juga hasil dan jadwal berikutnya di Task Scheduler. Cadangan khusus database belum mencakup lampiran.
3. Pastikan ada set cadangan lengkap berusia maksimal 24 jam yang berhasil diverifikasi. Gunakan folder utama dan salinan kedua di luar web serta Git. Periksa pemulihan dalam 60 menit pada mesin tujuan dan cocokkan angka awal. Pemilik memberi izin sebelum uji toko terbatas. Pertahankan metode kerja lama jika belum disetujui.
4. Selama latihan, gunakan demo lokal dengan data rekaan dan koneksi WhatsApp dinonaktifkan. Akun dan kata sandi demo tidak dipakai di toko. Jangan memakai nomor pelanggan asli atau membuka tautan WhatsApp selama simulasi.

## Kasir

1. Masuk dengan akun sendiri. Buka **Giliran kas**, hitung modal fisik lalu pilih **Buka giliran**. Satu laci digunakan bersama oleh kasir dan admin. Catat siapa yang memegang laci. Selesaikan giliran lama dulu saat pergantian petugas.
2. Di **Terima Servis**, cari pelanggan dengan nomor lengkap. Konfirmasikan pemilik dan perangkat sebelum memilih profil. Rekam SN, barang titipan, kondisi, foto yang diperlukan dan keluhan. Pastikan syarat dibaca dan ditandatangani. Bila unggahan gagal, muat ulang di tab yang sama, pilih ulang berkas dan periksa data sebelum menyimpan.
3. Di **Workshop**, catat keputusan pelanggan atas versi estimasi yang terlihat beserta kanal serta acuan bukti. Tunggu teknisi menyatakan lulus sebelum memilih **Siap Diambil**. Kesiapan teknis dan pelunasan dicatat terpisah.
4. Pilih **Kasir** atau **Kasir Retail**. Periksa nota, barang, SN, promo, DP dan sisa. Gunakan metode sebenarnya, lampirkan bukti nontunai yang diminta dan kembalikan kelebihan tunai. Jika koneksi terputus sesudah menyimpan, periksa riwayat dan ulangi permintaan yang sama dari tab yang sama. Jangan mengambil uang dua kali.
5. Cetak struk sesudah pembayaran atau pilih **Salinan struk** pada riwayat retail. Untuk retur dan pengembalian DP, ajukan **Retur dan DP** dengan alasan, kondisi barang dan bukti. Petugas lain yang berwenang memutuskan. Bukti transfer pengembalian tetap diperlukan di luar aplikasi.
6. Pada **Garansi & CRM → Pengambilan**, isi penerima, referensi bukti dan kelengkapan yang dikembalikan. Bila diwakilkan, periksa dan catat referensi izin pemilik. Centang pilihan pengingat hanya dengan persetujuan pemilik perangkat. Cetak bukti serah terima. Jika ada klaim, buka tiket asal dan rekam SN yang dibawa beserta keluhan.
7. Tutup dari **Giliran kas**. Cocokkan uang tunai dengan modal ditambah penerimaan tunai bersih dikurangi pengeluaran dan retur tunai. Masukkan jumlah uang fisik. Untuk setiap metode nontunai yang muncul, masukkan penerimaan dari bukti dikurangi pengeluaran dan retur pada metode yang sama. Masukkan angka negatif jika uang keluar lebih besar. Jelaskan tiap selisih, termasuk bila kekurangan pada satu metode sama dengan kelebihan pada metode lain. Serahkan bukti kepada pemilik untuk ditinjau di **Giliran kas**. Tulisan “Belum dicatat” di riwayat lama berarti bukti nontunai belum tercatat.

## Teknisi

1. Cocokkan label tiket, serial, kelengkapan dan kondisi awal. Pindahkan tiket yang ditugaskan ke **Sedang Dicek**. Isi diagnosis, jasa, part dan jadwal. Tahan pengerjaan sampai keputusan pelanggan tersedia. Perubahan biaya memerlukan revisi yang disetujui.
2. Pesan part sesuai rincian. Catat SN per unit dan pemasangannya. Saat batal, bedakan part yang masih layak dilepas dengan barang yang harus dikarantina. Laporkan perbedaan stok sebelum memakai unit lain.
3. Periksa fungsi dan barang titipan. Simpan hasil gagal beserta alasan, kerjakan ulang, lalu catat pemeriksaan baru. Hasil lulus diteruskan ke kasir. Bila ada klaim, lampirkan diagnosis dan SN pengganti kepada admin.

## Admin atau pemilik

- **Pembelian** — Buat PO di halaman pemasok. Tambahkan SKU, jumlah, biaya satuan dan ongkir. Cocokkan total dengan pesanan pemasok lalu setujui. Nomor surat jalan harus unik dalam PO. Masukkan barang baik dan SN yang diterima. Catat jumlah, SN dan alasan penolakan barang rusak di kolom terpisah. Simpan satu kiriman per bukti. Barang ditolak tidak menambah stok dan tetap menunggu pengganti. Periksa alokasi ongkir dan kewajiban sebelum mencatat pembayaran pemasok.
- **Garansi** — Tinjau tanggal, ketentuan asal, SN dan bukti penyerahan. Catat keputusan, alasan, biaya dan SN pengganti jika ada. Biaya klaim merupakan catatan keputusan. Catat arus uang sebenarnya melalui prosedur keuangan toko. Jangan mengganti syarat pada nota lama.
- **Selisih** — Cocokkan jurnal pembayaran, pengeluaran, koreksi, penerimaan pemasok, laporan dan stok. Periksa setiap selisih, termasuk yang saling meniadakan jika dijumlahkan. Isi tindakan pemilik pada giliran terkait.
- **Komunikasi** — Pengiriman otomatis ditahan. Tinjau risiko gateway terpisah. Pemicu perawatan hanya menyiapkan daftar. Buka **Antrean WA**, perbarui pengingat, periksa nomor serta izin, kemudian gunakan pilihan manual hanya jika pemilik mengizinkan komunikasi nyata. Konfirmasi sesudah melihat bukti pada perangkat. Jika ada permintaan berhenti, pilih **Hentikan semua pengingat pelanggan** dari rincian klaim. Periksa status pesan yang belum pasti sebelum tindakan apa pun. Jangan mengulang kiriman yang mungkin sudah sampai.

## Latihan perpindahan dan pemulihan

Jalankan dari instalasi latihan yang telah diisolasi. [Panduan cadangan](Sprint-02.md#latihan-pada-salinan) dan [catatan pemulihan](Sprint-05.md) memuat rincian. Konfigurasi direktori set lengkap memakai `SERVISKU_BACKUP_DIR` dan `SERVISKU_BACKUP_MIRROR`. Gunakan nilai dan izin yang sama untuk proses web dan penjadwal. Siapkan direktori tujuan kosong di luar folder web, Git dan cadangan.

1. Bekukan pencatatan, simpan versi kode serta konfigurasi sebelumnya, catat saldo dan kuantitas per SN. Verifikasi set terakhir. Contoh berikut hanya membaca dan memulihkan ke lokasi uji. Isi ID set serta jalur milik lingkungan latihan.

```powershell
node tools/servisku/backup.cjs list
node tools/servisku/backup.cjs verify $idSet
node tools/servisku/backup.cjs restore-test $idSet $tujuanUji
php tools/servisku/migrate.php --check $databaseUji
node tools/servisku/reconcile.cjs --copy $databaseUji Asia/Makassar
```

2. Pertahankan set awal. Di salinan kerja terpisah, latih migrasi dengan `--apply` dua kali. Harapkan versi 7, status `current`, daftar kolom hilang kosong dan `changed=false` saat pengulangan. Periksa lampiran, transaksi kas, koreksi, tiket, stok, sisa PO dan antrean.
3. Bila ada kegagalan migrasi, mutasi ganda, selisih kas yang belum jelas atau lampiran hilang, hentikan transaksi baru. Simpan keadaan gagal untuk pemeriksaan. Pulihkan set terakhir ke direktori baru dengan kode dan konfigurasi yang cocok. Jangan menimpa sumber atau menghapus baris migrasi.
4. Bandingkan saldo dan bukti dengan catatan sebelum perpindahan. Cocokkan transaksi setelah waktu cadangan satu per satu. Rekonsiliasikan pesan dengan perangkat dan antrean gateway secara terpisah. Folder kredensial dan antrean Node tidak termasuk paket kode atau set cadangan aplikasi. Minta keputusan pemilik sebelum membuka kembali.

## Lembar lima hari operasional

Catat satu baris per giliran, tambahkan baris bila perlu. Jadwalkan pendampingan pengembang pada hari 1, 3 dan 5. Gunakan referensi bukti tersamarkan. Kosong berarti belum diperiksa.

| Hari | Tanggal dan giliran | Kas harapan / fisik | Nontunai dan retur | Stok, SN, PO | Bukti tiket | Selisih dan tindakan | Paraf |
|---|---|---|---|---|---|---|---|
| 1 | | | | | | | |
| 2 | | | | | | | |
| 3 | | | | | | | |
| 4 | | | | | | | |
| 5 | | | | | | | |

Uji kamera dan printer toko, nota panjang, keyboard, perangkat kecil dan kondisi internet mati saat jaringan lokal hidup. Periksa alamat server dari ponsel. Alamat loopback hanya dapat dibuka di komputer server. Catat perangkat, gejala dan langkah reproduksi.

## Dukungan dan keputusan

Kasir atau teknisi menyampaikan nomor tiket tersamarkan, waktu, versi dan langkah kejadian kepada admin. Admin menyimpan bukti, memeriksa kesehatan serta mencocokkan jurnal. Jika perlu, pengembang mereproduksi masalah di salinan sintetis dan menjalankan kembali rangkaian uji sebelum pemilik memutuskan pemakaian. Selama uji, pemilik meninjau selisih setiap tutup giliran.

| Keputusan terpisah | Hasil dan syarat | Peninjau, tanggal dan tanda tangan |
|---|---|---|
| T35 · Izin pindah terbatas sesudah simulasi | Menunggu | |
| T36 · Perluasan setelah lima hari | Menunggu | |
| T44 · Aktivasi WhatsApp otomatis | Ditahan | |
| T48 · Serah kelola dan dukungan | Menunggu | |
