# Sprint 01 ServisKu

## T01 Inventarisasi instalasi dan risiko

**Status 12 Desember 2026 — menunggu verifikasi Windows.** Inventaris awal mengacu pada audit versi `12c6fba`. Skrip dan empat skenario uji telah disiapkan. Logika empat skenario lulus dengan sistem berkas dan perintah simulasi. Eksekusi Node di komputer toko, penjadwal aktif dan hasil pemulihan belum terverifikasi. T01 dan T02 tetap terbuka.

Lakukan inventarisasi sebelum pemindahan data. Gunakan laporan agregat tanpa nama pelanggan, nomor telepon, isi sesi, kredensial, atau nama lampiran. Simpan bukti pemulihan di luar direktori aplikasi.

### Instalasi yang diketahui

| Komponen | Hasil pemeriksaan sebelumnya | Verifikasi T01 |
|---|---|---|
| Proyek | `D:\laragon\www\ServisKu`, cabang main, revisi `12c6fba` | Bandingkan dengan revisi saat pelaksanaan. Jangan menyertakan berkas kerja pelanggan saat menyiapkan paket. |
| PHP CLI | PHP 8.2.4 dari XAMPP dengan PDO SQLite dan SQLite3 | Cocokkan versi dan ekstensi dengan PHP yang digunakan server web. Lokasi proyek di Laragon tidak menjamin versi PHP web sama dengan CLI. |
| Node | Node 26.4.0 saat audit, gateway di `wa-gateway` | Catat versi saat ini. Pemeriksaan tidak memulai gateway. |
| Waktu | PHP aplikasi memakai Asia/Jakarta. Sebagian operasi SQLite memakai waktu lokal mesin. | Bandingkan appZone dan machineZone. Pemilik menetapkan zona toko sebelum normalisasi waktu. |
| Basis utama | `database/servisku.db`, SQLite WAL. Skema lokal memiliki kolom promo yang tidak tersedia pada instalasi kosong lama. | Catat ukuran, waktu perubahan dan berkas pendamping. Jangan menjalankan inisialisasi aplikasi untuk memperoleh inventaris. |
| Data dalam Git | Audit menemukan database, berkas cadangan, sesi dan unggahan terlacak. | Periksa hitungan per direktori. Pisahkan data pada T03 setelah pemulihan awal berhasil. |

### Peta data dan pemilik

| Lokasi relatif proyek | Perlakuan saat persiapan T02 | Penanggung jawab yang diusulkan |
|---|---|---|
| `database/servisku.db` beserta keadaan WAL | Ambil snapshot SQLite yang konsisten. Menyalin berkas utama saat ada penulisan berisiko melewatkan transaksi. | Pengembang dan pemilik |
| `uploads/` termasuk foto, tanda tangan, bukti bayar dan QR | Inventarisasi seluruh pohon dan periksa referensi dari database. Uji satu contoh cetak penerimaan dan pembayaran setelah pemulihan terpisah. | Kasir dan pengembang |
| `wa-gateway/media/` | Periksa pemakaian media tambahan serta referensi percakapan sebelum menetapkan cakupan salinan. | Admin |
| `storage/sessions/`, `wa-gateway/.sessions/`, konfigurasi lokal | Pisahkan dari paket distribusi dan salinan uji. Tentukan prosedur masuk ulang. Jangan menampilkan isi sesi atau token. | Admin |
| `backups/` | Tinjau kondisi salinan lama. Waktu berkas terbaru tidak membuktikan keberhasilan pemulihan. Hindari menyertakan direktori ini secara rekursif dalam cadangan baru. | Pemilik |
| `logs/` dan `wa-gateway/logs/` | Periksa ukuran, izin dan retensi secara terpisah. Jangan masukkan log mentah dalam bukti pengujian. | Admin |

### Jalur yang dapat menulis data

Inventaris berikut merangkum jalur dari kode yang diperiksa. Ini belum membuktikan proses tersebut sedang berjalan. Saat merencanakan jeda, periksa seluruh titik akses dan penjadwal di toko.

| Jalur | Perubahan yang mungkin terjadi | Tindakan sebelum T02 |
|---|---|---|
| Browser kasir, teknisi, admin dan perangkat unggah | API servis, pelanggan, foto, tanda tangan, transaksi, inventaris, PO, garansi, pengguna, pengaturan dan notifikasi dapat menulis ke SQLite atau berkas. | Selesaikan transaksi terbuka, tunda unggah baru dan sepakati jeda bersama petugas. |
| Koneksi PHP melalui `includes/db.php` | Koneksi memanggil inisialisasi dan migrasi. Bahkan halaman yang tampak hanya membaca dapat memicu penulisan. | Pastikan tidak ada permintaan baru selama jeda. Inventaris berjalan mandiri tanpa memuat PHP aplikasi. |
| Gateway, webhook dan kotak masuk WhatsApp | Pesan masuk, status, log, media dan berkas sesi dapat berubah terpisah dari loket. | Admin memeriksa antrean dan mencatat status sebelum jeda. Hindari pengiriman ulang saat pemulihan uji. |
| `cron/backup-db.php` | Membuat dan merotasi snapshot lokal serta memperbarui informasi cadangan. | Cocokkan waktu terakhir berhasil dan jadwal berikutnya. Hindari rotasi saat membuat salinan awal. |
| `cron/cleanup-drafts.php` | Menghapus draf kosong lebih dari 24 jam dan draf terbengkalai lebih dari tujuh hari. | Periksa draf yang perlu dipertahankan dan hindari tumpang tindih dengan jadwal salinan. |
| `cron/maintenance-reminder.php` | Menulis riwayat komunikasi dan bisa mengirim pengingat melalui gateway aktif. | Periksa jadwal serta hasil sebelumnya. Isolasi tugas ini dari lingkungan latihan. |
| Pemulihan manual dan proses peluncuran lokal | Tindakan admin dapat mengganti database. Peluncur lokal dapat menghidupkan kembali layanan. | Identifikasi mekanisme peluncuran aktif dan jangan lakukan pemulihan ke jalur sumber. |

### Menjalankan pemeriksaan

Dari direktori proyek pada Windows, gunakan Node yang sudah tersedia. Tidak diperlukan instalasi paket. Jalankan uji terlebih dahulu.

```powershell
node --test tests/inventory.test.cjs
node tools/servisku/inventory.cjs
```

Skrip hanya membaca metadata direktori data, zona waktu dari kode konfigurasi, versi CLI, ruang kosong volume proyek, hitungan berkas Git serta waktu dan kode hasil tugas Windows aktif yang menyebut ServisKu serta nama skrip. Skrip tidak membuka koneksi database, menjalankan berkas cron, membuat sesi aplikasi, menyalin data atau mengirim pesan. Uji Node menggunakan folder sementara milik pengujian dan perintah tiruan.

- Kode keluar 0 berarti tidak ada peringatan dari pemeriksaan yang diprogram. Ini belum membuktikan cadangan dapat dipulihkan.
- Kode keluar 2 berarti laporan dihasilkan dan ada hal yang perlu ditinjau. Nilai null berarti informasi tidak dapat diverifikasi. Tidak ditemukannya jadwal Windows tidak menyingkirkan pembungkus skrip, penjadwal lain atau layanan eksternal.
- Nilai freeBytesOnProjectVolume mengukur volume proyek. Jika cadangan ditempatkan di volume lain, periksa ruang tujuan secara terpisah. Kolom lastRunUtc dan nextRunUtc menunjukkan waktu terakhir dan berikutnya yang diketahui. Nilai result adalah kode hasil tugas terakhir, bukan hasil uji integritas salinan.
- Waktu berkas dalam laporan memakai UTC. Nilai bytes menunjukkan ukuran berkas. Entri skipped menunjukkan tautan, berkas yang berubah atau lokasi yang tidak dapat dibaca. Pastikan pemilik meninjau setiap pengecualian.
- Laporan mencantumkan jalur instalasi. Perlakukan sebagai catatan internal. Jangan menyimpan laporan aktual, database, sesi atau lampiran dalam Git.

### Bukti untuk menutup T01

| Bukti | Status awal |
|---|---|
| Versi PHP CLI dan web, Node, SQLite, revisi serta zona mesin | Hasil historis tersedia sebagian. Perlu pencocokan terbaru. |
| Ukuran database, WAL, unggahan, media WA dan ruang tujuan pemulihan | Perlu pengukuran lokal. Sediakan ruang untuk salinan dan pemulihan terpisah. |
| Frekuensi, waktu terakhir berhasil, waktu berikutnya dan pemilik setiap tugas terjadwal | Perlu verifikasi penjadwal aktif dan sumber peluncuran lainnya. |
| Petugas, lokasi terpisah, akses dan jendela jeda | Belum disepakati. Jangan menghentikan layanan tanpa koordinasi. |
| Hasil uji Node dan daftar peringatan yang sudah ditinjau | Empat skenario lulus dalam simulasi. Belum dijalankan pada Windows. |

Setelah bukti lengkap, lanjut ke T02 sesuai [checklist implementasi](Checklist-Implementasi-ServisKu.md). T02 memerlukan pemulihan pada lokasi kosong, pembandingan saldo, stok dan lampiran, uji cetak contoh serta pencatatan durasi. Jangan mengubah pelacakan Git atau memindahkan data aktif sebelum hasil tersebut tersedia.
