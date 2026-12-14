# T07 dan T08 • Cadangan lengkap dan verifikasi fondasi

**Status 12 Desember 2026.** Implementasi tersedia untuk uji terisolasi. Empat simulasi alur pencadangan dan lima skenario penilaian status menggunakan lingkungan tiruan. Proses PHP, SQLite asli, izin Windows, pemulihan data toko dan hasil cetak belum terverifikasi. Mode lengkap belum diaktifkan di toko. Jangan menutup T07 atau T08 berdasarkan simulasi.

## T07 Memilih mode cadangan

| Konfigurasi proses PHP | Dampak |
|---|---|
| Kedua variabel lokasi kosong | Implementasi lama tetap berlaku. Cadangan lama hanya menyimpan database. |
| SERVISKU_BACKUP_DIR berisi jalur absolut ke direktori privat yang sudah tersedia | Tombol pembuatan cadangan admin dan tugas cron memakai alat yang sama. Set mencakup database, uploads dan media gateway bila ada. |
| SERVISKU_BACKUP_MIRROR juga diisi | Alat membuat salinan kedua dan memeriksanya sebelum menerbitkan set utama. Gunakan volume atau media berbeda untuk melindungi dari kerusakan disk. |
| Hanya lokasi kedua diisi atau lokasi salah | Mode lengkap tidak dapat membuat set dan akan melaporkan kegagalan. Periksa konfigurasi. |

Gunakan Node dengan modul bawaan node:sqlite dan fungsi backup. Versi CLI yang terlihat pada audit awal adalah 26.4.0. PHP memerlukan proc_open yang berfungsi. Bila Node tidak ditemukan pada PATH akun layanan, tetapkan SERVISKU_NODE_BINARY ke jalur absolut node.exe. Jangan menempatkan nilai konfigurasi privat di Git.

**Sebelum mengaktifkan**, tuntaskan inventaris dan latihan pemulihan T02. Uji dahulu di instalasi sintetis. Proses web PHP dan penjadwal Windows harus membaca nilai lokasi yang sama. Variabel yang diatur dalam satu terminal PowerShell tidak otomatis tersedia pada layanan web atau penjadwal. Admin memeriksa hak baca sumber dan hak tulis tujuan untuk akun masing-masing.

Pastikan lokasi tidak berada di direktori aplikasi, direktori web, repositori, atau lokasi berbagi umum. Pemilik menyediakan izin Windows yang membatasi pembaca. Alat tidak mengenkripsi isi berkas, melindungi kunci atau memeriksa seluruh konfigurasi virtual host. Kedua tujuan tidak boleh bertumpuk. Sesi aplikasi, sesi gateway dan konfigurasi akun tidak disalin. Siapkan prosedur masuk ulang jika perangkat diganti.

## Prosedur uji pada instalasi terpisah

Buka terminal di direktori instalasi uji. Pastikan seluruh data di dalamnya fiktif. Gunakan folder yang telah tersedia, terpisah satu sama lain dan mempunyai cukup ruang.

```powershell
$env:SERVISKU_BACKUP_DIR = Read-Host 'Folder utama untuk cadangan uji'
$env:SERVISKU_BACKUP_MIRROR = Read-Host 'Folder untuk salinan kedua'
$env:SERVISKU_NODE_BINARY = (Get-Command node.exe).Source
php cron/backup-db.php
node tools/servisku/backup.cjs list
```

Buka aplikasi uji sebagai admin. Buat cadangan kedua dari pengaturan dan cocokkan dengan hasil perintah list. Periksa dua ID berbeda, ukuran, waktu, kelengkapan lampiran, dan penyimpanan salinan kedua. API admin juga menyediakan daftar metadata pada GET api/backup.php?action=list-full. Daftar membaca manifest. Jalankan verify untuk memeriksa berkas yang sebenarnya.

```powershell
$idSet = Read-Host 'ID set aktif yang akan diuji'
node tools/servisku/backup.cjs verify "$idSet"
$tujuan = Read-Host 'Folder induk latihan yang terpisah'
node tools/servisku/backup.cjs restore-test "$idSet" "$tujuan"
```

Perintah verify membandingkan kedua manifest dan memeriksa masing-masing set bila lokasi kedua dikonfigurasi. Perintah restore-test menggunakan set utama dan membuat direktori baru di tujuan. Jika hanya salinan kedua yang tersedia, gunakan lingkungan uji terpisah dengan salinan kedua sebagai sumber utama dan kosongkan lokasi kedua. Lakukan verifikasi lebih dahulu. Jangan mengarahkan aplikasi aktif ke lokasi cadangan.

**restore-test tidak mengganti database aktif.** Dalam mode lengkap, pemulihan yang menimpa berkas langsung dari antarmuka lama ditolak. Tombol lama dapat tetap terlihat. Gunakan prosedur [latihan T02](T02-Pemulihan.md) untuk membuka salinan pada aplikasi terisolasi serta memeriksa bukti dan cetakan. Sebelum perpindahan yang sebenarnya, buat dan buktikan salinan pra-pemulihan, hentikan penulisan secara terkoordinasi dan catat transaksi yang perlu direkonsiliasi. Penggantian data aktif tidak diotomatisasi dalam tahap ini.

## Pemeriksaan dan retensi

- Proses membuat satu kunci pada lokasi utama. Perintah kedua dengan lokasi utama yang sama harus berhenti bila proses pertama belum selesai.
- Alat menyalin lampiran dan menggunakan API backup SQLite dari koneksi hanya baca. Versi perubahan database dan hash media dibandingkan sebelum dan sesudah. Jika berubah, set ditahan. Jalankan pada waktu sepi untuk mengurangi kegagalan.
- Penggabungan WAL dilakukan hanya pada salinan. Pemeriksaan menggunakan integritas SQLite, referensi relasi, keberadaan lampiran, hash SHA-256, jumlah baris dan ringkasan saldo. Manifest disimpan bersama data sehingga tidak memberikan bukti keaslian terhadap penggantian data beserta manifest.
- Set baru memiliki nama servisku_set, waktu UTC dan akhiran acak. Hanya direktori yang berhasil melewati verifikasi diterbitkan. Lokasi kedua dipublikasikan terlebih dahulu. Bila proses terputus di antaranya, cocokkan ID pada kedua media sebelum menjalankan ulang.
- Tujuh set valid terbaru tetap aktif per lokasi. Set valid yang lebih lama dipindah ke direktori dengan awalan arsip-. Cadangan rusak dan cadangan lama berbentuk .db tidak ikut dihapus. Arsip tetap memakai ruang. Pemilik menentukan kebijakan penghapusan setelah pengecekan terpisah. Daftar biasa tidak menampilkan arsip.
- Periksa kapasitas sebelum menjadwalkan. Estimasi ruang awal memperhitungkan ukuran lampiran, halaman SQLite dan ruang kerja tambahan. Penghitungan ini tidak menjamin operasi berhasil bila ada perubahan kapasitas di tengah proses.

| Temuan | Tindakan |
|---|---|
| BACKUP_SEDANG_BERJALAN | Periksa proses web dan penjadwal. Jika proses sebelumnya terputus, pastikan tidak ada penulis aktif sebelum admin menangani kunci tertinggal. |
| SUMBER_BERUBAH | Cari unggahan, transaksi atau proses otomatis yang bersamaan. Ulangi pada waktu sepi. |
| RUANG_TIDAK_CUKUP | Periksa ruang pada kedua tujuan. Pertahankan salinan terakhir yang valid. |
| BUKTI_ATAU_RELASI_BERMASALAH | Periksa referensi historis pada salinan terisolasi, termasuk format jalur lama atau media hilang. Jangan menyatakan set lengkap. |
| DAFTAR_ATAU_HASH_BERBEDA | Hentikan pemulihan set tersebut. Verifikasi salinan lain dan telusuri perbedaan. |
| PERIKSA_NODE_DAN_KONFIGURASI | Cocokkan versi Node, jalur executable, izin akun dan variabel lingkungan proses PHP. Periksa juga batas waktu proses web. |
| pending, invalid atau rotationWarning | Periksa staging privat, manifest dan arsip. Jangan menghapus direktori otomatis. Set yang tertunda mungkin berisi data sensitif. |

## T08 Bukti kelulusan

Dari akar proyek jalankan satu perintah berikut. Peluncur tidak melakukan migrasi, pencadangan atau pemulihan terhadap basis toko.

```powershell
.\Periksa-Sprint-02.bat --no-pause
```

Pemeriksaan terdiri dari 12 pemeriksaan sintaks PHP, 5 pemeriksaan sintaks JavaScript, satu rangkaian uji Node, dua rangkaian uji PHP dan satu uji transaksi instalasi kosong. Jumlahnya 21 langkah, bukan 21 hasil uji toko. Inventaris lokal dinilai secara terpisah. Uji A01 menambahkan barang retail, menyelesaikan pembayaran servis dan retail masing-masing Rp80.000, memeriksa status lunas, saldo stok nol, dan jurnal gabungan Rp160.000.

| Kode keluar | Makna |
|---|---|
| 0 | Semua langkah otomatis dan inventaris lolos. Persetujuan toko tetap dibutuhkan. |
| 1 | Ada kegagalan pengujian atau inventaris tidak dapat dibaca. Periksa langkah yang gagal. |
| 2 | Langkah otomatis lolos dengan temuan inventaris yang perlu ditinjau. |

### Catatan penerimaan

| Bukti | Peninjau | Status awal |
|---|---|---|
| Versi kode, Node, PHP CLI dan PHP web, SQLite serta zona toko | Pengembang | Menunggu verifikasi |
| Hasil aktual 21 langkah dan peninjauan inventaris | Pengembang | Belum berjalan di Windows |
| Pencadangan manual dan harian pada instalasi terpisah | Admin | Belum diuji |
| Dua tujuan, simulasi ruang terbatas, kegagalan penyalinan dan rotasi | Admin | Perlu pengujian pada media uji |
| Pencocokan bukti, saldo, SN, riwayat dan cetak ulang | Kasir dan teknisi | Belum diuji |
| Pemulihan versi sebelumnya dan salinan pra-pemulihan | Pengembang dan pemilik | Belum diuji |
| Durasi pemulihan maksimal 60 menit, usia cadangan valid maksimal 24 jam | Pemilik | Belum diukur |
| Akses admin, kasir, teknisi dan perlindungan jalur berkas langsung | Admin | Perlu uji browser |
| Keputusan lanjut atau tunda | Pemilik | Belum disahkan |

Simpan hasil dan bukti yang disamarkan di luar Git. Catat kegagalan, pemilik tindakan, revisi yang diuji ulang dan tanggal keputusan. [Checklist utama](Checklist-Implementasi-ServisKu.md) tetap terbuka sampai bukti tersedia.
