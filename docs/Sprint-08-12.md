# Sprint 08–12 · catatan versi dan bukti lokal

**13 Desember 2026 · Basis Git `12c6fba` · Skema 7 · Menunggu peninjauan**

[Handout](../handout.md) · [Kriteria T29–T48](Checklist-Implementasi-ServisKu.md#sprint-8-penyerahan-dan-pembelian) · [Panduan, latihan dan lembar keputusan](Panduan-Operasional.md)

## Lingkungan dan cara mengulang

Gunakan PowerShell dari akar proyek. [Peluncur lengkap](../Periksa-Sprint-12.bat) membutuhkan PHP dengan PDO SQLite dan GD, Node.js, dependensi uji gateway, Python dengan Playwright, Chromium dan PyMuPDF. Lingkungan pengembangan menggunakan PHP 8.2.4, Node.js 26.4.0 dan Python 3.12. Gateway antrean memerlukan Node.js 22.13 atau lebih baru karena menggunakan SQLite bawaan.

```powershell
.\Periksa-Sprint-12.bat
$LASTEXITCODE
```

Untuk mengisolasi masalah, jalankan pemeriksaan berikut secara terpisah.

| Pemeriksaan | Perintah |
|---|---|
| Paket kode dan sintaks | `node tests/local-release.cjs` |
| Peningkatan dan galat skema | `php tests/migrations.php` |
| Penyerahan, klaim, PO, kas, pemulihan dan kesehatan | `node --test tests/operations.cjs` |
| Percakapan, status dan persetujuan | `node --test tests/messages.cjs` |
| Sembilan kelompok gateway di folder tanpa sesi dan konfigurasi toko | `node tests/gateway.cjs` |
| Penerimaan, workshop, keuangan, stok, cadangan, laporan dan beban lokal | `.\Periksa-Sprint-07.bat` |
| Chromium tanpa koneksi luar, kamera simulasi, akses keyboard dan PDF | `python -X utf8 tests/offline.py` |

Pemeriksaan memakai direktori sementara dengan basis, sesi, lampiran dan nomor fiktif. Uji browser memblokir koneksi di luar asal lokal. Endpoint PHP simulasi tidak dapat membuka URL keluar. Respons HTTP 400 untuk foto rusak dan 422 untuk tanda tangan kosong adalah hasil penolakan yang diharapkan.

## Sprint 08 · U03 dan U05

| Tugas, audit dan kebutuhan | Hasil pada salinan |
|---|---|
| T29 · A10 · R10 R11 | Tagihan belum lunas dan status lunas tanpa jurnal ditolak. Tagihan nol dengan penutupan sah dapat diserahkan. Izin wajib untuk wakil. Bukti menyimpan petugas, penerima, kelengkapan, waktu UTC dan ketentuan garansi. Bukti tampil pada nota. |
| T30 · A12 · R11 | Hari terakhir masih berlaku berdasarkan waktu toko. Sehari setelahnya memerlukan tinjauan. SN berbeda ditandai dan tidak otomatis disetujui. Keputusan admin menyimpan biaya dan pengganti. Perubahan keputusan berulang ditolak. |
| T31 · A14 · R12 | Rincian terbuka dari daftar atau pembuatan. Draf berisi pemasok, SKU, jumlah, harga satuan dan ongkir. Persetujuan admin memeriksa total dan mengunci baris. Penerimaan sebelum persetujuan dan perubahan manual ke diterima ditolak. |
| T32 · A07 A13 A14 · R04 R06 R12 | PO sepuluh unit seharga Rp6.000 dengan ongkir Rp10.000 diterima empat lalu enam. Kewajiban bertambah Rp28.000 lalu Rp42.000. Pengiriman ulang, surat jalan sama, SN kurang dan jumlah berlebih ditolak atau menghasilkan respons tersimpan. Kiriman rusak yang ditolak seluruhnya tidak memengaruhi saldo. |

Garansi mengikuti jumlah hari yang tersimpan pada tiket, mulai tanggal pengambilan ditambah jumlah hari tersebut, sampai akhir tanggal batas. Nol berarti tanpa garansi. Pemilik perlu mengonfirmasi cara hitung ini. PO lama tanpa bukti persetujuan ditahan untuk pemeriksaan. Kerusakan dicatat sebagai barang ditolak dengan referensi tertulis. Tindakan mengembalikan barang kepada pemasok tetap dilakukan petugas.

## Sprint 09 · U01–U05 dan U07

| Tugas, audit dan kebutuhan | Hasil pada salinan |
|---|---|
| T33 · A04 A15 · R14 | Satu laci bersama. Modal Rp200.000, penerimaan tunai bersih Rp500.000, QRIS Rp150.000, pengeluaran tunai Rp80.000 dan retur tunai Rp20.000 menghasilkan kas harapan Rp600.000. Hitungan fisik Rp595.000 menyisakan kekurangan Rp5.000. Penutupan tanpa alasan ditolak dan keputusan pemilik tersimpan. |
| T34 · A15 · R03 R14 | Struk menampilkan metode, DP, pembayaran, SN, kembalian, sisa dan koreksi yang disetujui. Uji cetak salinan dua kali menunjukkan stok dan jumlah baris jurnal serta buku kas tetap. |
| T35 · A20 A22 A23 · R08 R17 | Basis sintetis v6 dicadangkan, dinaikkan ke v7 dua kali dan dipulihkan ke direktori terpisah. Hasil pemulihan tetap v6 dengan satu tiket dan integritas OK. Salinan uji tetap v7. Uji v7 lain memulihkan lampiran, pemasangan, pelunasan dan karantina. Penerimaan Rp80.000 dikurangi retur Rp60.000 menghasilkan Rp20.000 bersih dengan selisih keuangan nol. |
| T36 · A04 A05 A07 A10 · R03 R04 R06 R10 R14 | Simulasi lima siklus buka, pengeluaran dan tutup dengan selisih nol. Lima hari operasional bersama petugas, pelatihan serta izin pemilik masih menunggu. |

## Sprint 10 dan 11 · U06

| Tugas, audit dan kebutuhan | Hasil pada salinan |
|---|---|
| T37 · A22 · R17 | Awalnya empat kelompok gagal dimuat. Tiruan Baileys dan pengujian webhook lokal memulihkan pengujian QR, koneksi, pengiriman dan penerimaan. Sembilan kelompok lulus, termasuk pengujian antrean persisten. |
| T38 · A16 A17 · R15 | Nomor lengkap menjadi identitas percakapan. Kontak tanpa profil atau tanpa kecocokan unik tidak diberi ID pelanggan buatan. Pesan masuk dan pengingat sistem tidak memakai akun petugas rekaan. |
| T39 · A16 · R15 | Dari 60 pesan dengan waktu identik, permintaan pertama mengembalikan 11–60. Pemuatan sebelumnya menambahkan 1–10. Dua nomor yang ujungnya sama tidak berbagi penanda baca. |
| T40 · A16 A17 · R15 | Pengulangan ID penyedia pada nomor yang sama tidak menggandakan pesan. ID sama pada kontak lain tetap diterima. Bila unduhan media gagal, percakapan memuat penanda. Isi media masuk tetap diperiksa di perangkat. |
| T41 · A18 · R16 | Dua pekerja mengakses satu berkas SQLite tiruan. Hanya satu yang memperoleh pesan. Item menunggu tetap dapat diproses setelah basis dibuka kembali. Waktu proses yang habis mengubah status menjadi belum terkonfirmasi. |
| T42 · A18 · R16 | Tiga kegagalan sebelum pengiriman mengakhiri upaya. Putus setelah pemanggilan kirim tidak diulang otomatis. Konfirmasi penerimaan mengubah status menjadi diterima. Respons terlambat tidak menurunkan status akhir. Konfirmasi manual menutup item terkait satu kali. |
| T43 · A19 · R16 | Dua perangkat yang disetujui masuk daftar. Perangkat tanpa izin dikecualikan. Servis baru mengeluarkan satu perangkat dari daftar. Eksekusi ulang tidak membuat pengingat kedua. Pilihan berhenti membatalkan yang tertunda dan tetap dihormati setelah penggabungan profil. |
| T44 · A16 A17 A18 A19 A22 · R15 R16 R17 | Pengingat hanya menyiapkan antrean manual. Pengiriman otomatis ditahan. Keputusan aktivasi, pemeriksaan perangkat dan uji operator masih menunggu pemilik. Tidak ada kiriman nyata. |

Antrean PHP menyimpan hubungan pesan dengan tujuan, tiket dan petugas. Gateway menjalankan antrean pekerja di `~/.servisku/gateway.sqlite` milik akun proses Node. Pakai akun dan lokasi penyimpanan yang tetap. Batasi akses folder tersebut. Selepas interupsi, item dalam proses diberi waktu dua menit untuk memperoleh hasil. Gunakan **Periksa status** pada Antrean WA. Keadaan belum pasti memerlukan pemeriksaan perangkat. Riwayat percakapan v7 memakai tabel tersendiri. Log lama tetap dapat diperiksa lewat API riwayat komunikasi tanpa menebak ulang nomor sumber.

Pengingat mensyaratkan SN, tanggal pengambilan, izin eksplisit pemilik perangkat, nomor yang memenuhi format, serta template aktif. Wakil tidak dapat memberikan persetujuan. Satu periode dihitung sekali per tanggal pengambilan dan tiket. Perubahan nomor pelanggan menahan pengingat sampai konfirmasi ulang. Gateway kirim saat ini membatasi tujuan ke nomor Indonesia.

## Sprint 12 · U01–U07

| Tugas, audit dan kebutuhan | Hasil pada salinan |
|---|---|
| T45 · A25 · R18 | CSS Tailwind, Inter, Material Symbols, grafik dan QR tersedia lokal. Chromium dengan konteks baru memuat aset dari server PHP. QR penerimaan dan tautan unggah pembayaran terbentuk tanpa mengirim alamat ke layanan luar. |
| T46 · A09 A25 · R09 R18 | Uji lebar 360, 768 dan 1366 piksel pada 11 halaman. Fokus keyboard, menu seluler, kamera sintetis, status teks, foto dan tanda tangan diuji. Nota panjang menghasilkan tiga halaman A4 dengan 60 baris, total dan bukti penyerahan. Perlu uji fisik pada perangkat toko. |
| T47 · A20 A22 A23 A25 · R06 R08 R17 R18 | Pengaturan admin menampilkan waktu serta jenis cadangan, hasil tugas terakhir, konflik stok dan SN, selisih terbuka dan antrean bermasalah. Skenario gagal memeriksa bahwa nomor, nama dan isi pesan tidak muncul. Regresi menguji batas bulan, pemulihan dan beban lokal. |
| T48 · A22 · R17 R18 | Panduan per peran, lembar lima hari, bukti, pemulihan dan rencana dukungan tersedia. Persetujuan serta serah kelola fisik belum dilakukan. |

## Hasil rangkaian akhir

Pada 13 Desember 2026, `Periksa-Sprint-12.bat` selesai dengan kode 0. [Ringkasan keluaran](Bukti-Sprint-12.txt) mencakup nama pengujian, hasil, waktu dan identitas paket. Playwright 1.40.0 dan PyMuPDF 1.26.5 digunakan untuk pemeriksaan browser dan PDF. Versi Baileys yang terpasang adalah 6.7.21. Uji gateway memakai tiruan.

- 12 uji migrasi, 7 skenario operasional dan 3 skenario komunikasi lulus. Seluruh 92 tes dalam 9 kelompok gateway lulus.
- Regresi mencakup 9 skenario workshop, 4 transaksi target, 8 skenario stok, 14 pembayaran, 19 pengujian alat dan 10 skenario laporan. Peluncur juga memeriksa sesi, harga, formulir promo, konflik stok dan rekonsiliasi.
- Simulasi memakai lima akun, 10.000 tiket dan 5.000 SKU. Pengukuran berikut mencakup 20 sampel per operasi PHP lokal.

| Operasi | Persentil ke-95 | Batas |
|---|---|---|
| Pencarian tiket | 289 ms | 2.000 ms |
| Pencarian barang | 195 ms | 2.000 ms |
| Pembayaran | 218 ms | 3.000 ms |

Konteks baru Chromium mencatat nol permintaan eksternal dan tidak mendeteksi luapan horizontal dokumen di tiga lebar yang diuji. Waktu cetak, unggah, jaringan toko serta layanan luar tidak masuk pengukuran p95.

Arsip lokal `ServisKu-Sprint-12-lokal.zip` berisi 142 berkas dari daftar izin paket kode. Isi setiap berkas ZIP dibandingkan dengan paket hasil verifikasi. Arsip tidak berisi database SQLite, unggahan, cadangan, kredensial sesi, konfigurasi lokal, dependensi Node terpasang atau data percobaan. Gunakan hanya untuk peninjauan di lokasi baru. Pengujian, utilitas migrasi dan panduan pengembang tetap berada di folder kerja.

SHA-256 paket `719a2ea9692534e4b98d4e3f8ba7f9c497d572b1068855442b05642daf14135e`.

## Pemeliharaan aset

Aset yang sudah dikompilasi disertakan dalam paket kode. Saat kelas tampilan atau dependensi berubah, bangun ulang dari direktori proyek, lalu jalankan pengujian. Pemasangan dependensi pengembangan memerlukan akses registri atau cache yang sesuai.

```powershell
npm ci --ignore-scripts --prefix tools/servisku/frontend
node tools/servisku/frontend/build.cjs
```

Versi sumber tercantum dalam [manifest frontend](../tools/servisku/frontend/package.json) dan berkas kunci. Sumber mencakup [Tailwind CSS](https://v3.tailwindcss.com/docs/installation), [Inter](https://fontsource.org/fonts/inter), [Material Symbols](https://github.com/marella/material-symbols), Chart.js dan qrcode-generator. Lisensi aset ikut dalam distribusi.

## Keputusan rilis

Hasil lokal memerlukan peninjauan pemilik, admin, kasir dan teknisi. Belum ada izin memperluas pemakaian toko atau mengaktifkan pengiriman otomatis. Prosedur uji, daftar bukti dan tindakan jika muncul masalah tercantum di [panduan operasional](Panduan-Operasional.md). Jangan menggabungkan direktori operasional dengan paket kode. Perbandingan GitHub pada 13 Desember 2026 tetap menunjukkan revisi yang sama di kedua sisi. Pekerjaan ini berada di direktori lokal dan belum dipublikasikan.
