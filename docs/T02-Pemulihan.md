# T02 Latihan pemulihan ServisKu

**Status 12 Desember 2026** — alat dan enam skenario pengujian tersedia. Simulasi memakai sistem berkas, fungsi hash dan SQLite tiruan. Eksekusi asli pada Node Windows, pembuatan cadangan toko, pemulihan dan uji cetak masih menunggu verifikasi. Belum ada bukti bahwa data operasional sudah dicadangkan oleh alat ini.

## Prasyarat

1. Tuntaskan [inventaris T01](Sprint-01.md) dan periksa semua peringatan. Pastikan instalasi masih memakai `database/servisku.db`, `uploads/` dan, jika ada, `wa-gateway/media/`. Jika lokasi telah berubah atau lampiran disimpan di tempat lain, sesuaikan cakupan lebih dahulu.
2. Tetapkan folder lokal yang sudah ada, aksesnya terbatas bagi petugas berwenang dan berada di luar seluruh direktori web, Git, serta direktori yang dibagikan. Pilih media terpisah untuk salinan jangka panjang. Alat memeriksa beberapa nama direktori web umum tetapi tidak mengetahui semua virtual host, izin Windows, lokasi sinkronisasi atau berbagi jaringan.
3. Siapkan ruang bebas sedikitnya tiga kali ukuran berkas sumber untuk pemeriksaan awal. Alat membuat dua salinan lengkap berisi data sensitif. Isinya tidak dienkripsi oleh alat. Jangan membagikan folder, manifest atau laporan mentah.
4. Sepakati waktu jeda dengan pemilik dan petugas. Selesaikan transaksi yang sedang diproses. Jeda seluruh penulis termasuk loket lain, unggahan, webhook, layanan latar belakang dan tugas terjadwal. Skrip tidak mematikan layanan. Perbandingan hash membantu mendeteksi perubahan selama penyalinan, tetapi tidak menjamin transaksi lintas berkas yang sedang berlangsung sudah selesai.

## 1 Uji alat dengan data fiktif

Jalankan dari akar ServisKu dengan Node yang mendukung `node:sqlite`. Versi Node saat audit adalah 26.4.0. Tidak ada kebutuhan memasang paket npm baru.

```powershell
node --test tests/inventory.test.cjs tests/recovery.test.cjs
```

Hentikan jika ada uji gagal. Uji pemulihan memakai direktori sementara yang dibuat sendiri. Kasus pertama sengaja membuat transaksi di WAL tanpa menutup koneksi sumber. Tujuannya memeriksa bahwa transaksi ikut terbawa dan isi berkas utama serta WAL sumber tidak berubah. Kasus lain memeriksa perubahan lampiran, referensi hilang, tujuan tidak aman, jurnal aktif, database hilang dan bentuk jalur foto.

## 2 Buat cadangan dan pulihkan ke folder baru

Sesudah prasyarat terpenuhi, gunakan jalur absolut folder tujuan yang telah disetujui pemilik.

```powershell
$tujuan = Read-Host 'Folder tujuan privat yang sudah tersedia'
node tools/servisku/recovery.cjs drill "$tujuan"
```

Setiap eksekusi membuat direktori unik dengan awalan `ServisKu-`. Tidak ada pilihan pemulihan ke database aktif. Direktori baru memuat tiga keluaran berikut.

| Keluaran | Isi dan kegunaan |
|---|---|
| `cadangan/` | Salinan database yang telah menggabungkan transaksi WAL, unggahan dan media gateway, serta `manifest.json` berisi hash SHA-256 setiap berkas dan ringkasan pemeriksaan. |
| `latihan/` | Salinan kedua yang dibuat dari cadangan untuk menguji pemulihan ke lokasi kosong. Tidak ada sesi aktif, kredensial gateway atau kode aplikasi yang ikut disalin dari direktori konfigurasi. |
| `hasil.json` | Hasil pembandingan, jumlah berkas, jumlah baris tabel utama, jumlah masalah relasi dan lampiran, serta waktu dalam milidetik. Berkas ini hanya ditulis jika alur latihan mencapai tahap akhir. |

**Urutan pemeriksaan.** Skrip menghitung hash sumber sebelum penyalinan, menyalin berkas basis utama dan WAL berisi data bersama lampiran, lalu menghitung ulang hash sumber. Berkas SHM tidak disalin. Operasi SQLite yang menggabungkan WAL dan mengubah mode jurnal hanya dijalankan pada salinan. Database salinan diperiksa dengan integrity_check dan foreign_key_check. Alat membandingkan kembali hash berkas, jumlah baris serta ringkasan nominal servis, penjualan retail, pergerakan uang dan jumlah stok pada salinan latihan.

Referensi yang diperiksa meliputi foto servis, tanda tangan, bukti pembayaran servis, QR, bukti pada jurnal keuangan serta media komunikasi. Jalur yang tidak dikenal ditandai untuk pemeriksaan. Pemeriksaan tidak mengunduh URL atau menampilkan nama pelanggan. Kecocokan hash menunjukkan bahwa berkas yang dipulihkan sesuai dengan salinan pembanding. Hal itu tidak memastikan bahwa setiap transaksi lama telah dihitung benar atau setiap foto dapat dibuka.

## 3 Periksa ulang cadangan yang sudah dibuat

```powershell
$cadangan = Read-Host 'Jalur absolut ke subfolder cadangan yang memuat manifest.json'
node tools/servisku/recovery.cjs verify "$cadangan"
```

Mode ini memeriksa salinan terhadap manifest. Gunakan hanya untuk berkas cadangan yang berasal dari proses sendiri. Manifest disimpan bersama data dan tidak ditandatangani. Pemeriksaan ini tidak berfungsi sebagai bukti keaslian terhadap perubahan sengaja pada data dan manifest sekaligus.

| Kode | Arti | Tindak lanjut |
|---|---|---|
| 0 | Hasil pembandingan teknis cocok dan tidak ada temuan referensi pada cakupan tersebut. | Lanjutkan pemeriksaan manual dan cetak. |
| 2 | Ada masalah foreign key, bukti hilang atau jalur yang tidak dikenali. | Tinjau kolom foreignKeyIssues, evidence.missing dan evidence.unknown. Tentukan asal selisih sebelum menerima cadangan. |
| 1 | Proses gagal atau cadangan tidak valid. | Jangan gunakan sebagai sumber pemulihan. Lihat kode kesalahan. Direktori incomplete bisa berisi data privat. Lindungi dan pisahkan dari cadangan yang telah diterima. |

Jika mendapat SUMBER_BERUBAH atau JURNAL_AKTIF, periksa penulis yang belum berhenti dan ulangi ke direktori unik baru. Jangan menghapus WAL, SHM atau jurnal sumber. Bila checksum tidak cocok atau integrity_check gagal, pertahankan salinan sebelumnya dan selidiki pada lokasi terpisah. Tidak ada penghapusan otomatis atas cadangan lama atau hasil latihan yang gagal.

## 4 Verifikasi operasional

- [ ] Pengembang membandingkan jumlah nota, saldo DP, penerimaan bersih, contoh nomor seri, stok dan bukti terhadap rekap awal pada waktu jeda. Bila ada selisih, catat sumber dan tindakan tanpa menimpa data.
- [ ] Siapkan lingkungan aplikasi terisolasi dengan versi kode yang sama. Gunakan salinan tambahan dari hasil latihan. Pastikan database dan unggahan menunjuk ke lokasi latihan tersebut, sesi kosong, akses terbatas, gateway dan seluruh tugas otomatis mati. Jangan sajikan direktori cadangan atau manifest lewat server web.
- [ ] Kasir membuka satu tiket dengan lampiran, memeriksa tanda tangan serta foto, kemudian meninjau cetak A4 nota penerimaan dan pembayaran. Cocokkan nomor, rincian, DP, nominal diterima dan sisa dengan bukti asal. Hindari menyimpan hasil cetak yang berisi data pelanggan ke Git.
- [ ] Catat durasi dari awal pemulihan hingga nota dan bukti dapat dipakai. Target maksimal 60 menit. Nilai restoreMs hanya mengukur bagian otomatis dan belum termasuk uji aplikasi atau cetak. Pastikan umur cadangan valid maksimal 24 jam.
- [ ] Pemilik meninjau hasil. Catat waktu layanan dibuka kembali, hasil percobaan dan lokasi salinan terlindungi. Jika ada masalah, pertahankan data sumber dan dokumentasikan pengecualian.

## Catatan penerimaan

| Pemeriksaan | Hasil saat dokumen dibuat |
|---|---|
| T01 pada komputer toko | Menunggu eksekusi Windows |
| Pengujian Node dengan SQLite asli | Belum berjalan |
| Salinan toko dan hash | Belum dibuat |
| Saldo dan stok | Belum dibandingkan |
| Lampiran dan cetak | Belum diperiksa |
| Waktu pemulihan dan keputusan pemilik | Belum tersedia |

Pertahankan T02 sebagai tugas terbuka sampai ada bukti pengujian nyata. [Checklist implementasi](Checklist-Implementasi-ServisKu.md) memuat dependensi T03 dan T04.
