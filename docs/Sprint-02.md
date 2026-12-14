# Sprint 02 • T05 dan T06

**Status 13 Desember 2026** — Pengujian sintetis dengan PHP, SQLite dan Node di Windows telah dijalankan. Lihat [hasil pengujian terbaru](Sprint-05.md). Belum ada migrasi yang dijalankan oleh pengembang pada database toko. Jangan menganggap Sprint 01 atau Sprint 02 selesai berdasarkan dokumen ini.

## Periksa perubahan tanpa memigrasikan data toko

Peluncur kini juga mencakup pengujian cadangan, paket serta penilaian inventaris. Gunakan [urutan lengkap dan arti kode hasil T08](T07-T08-Cadangan-dan-Verifikasi.md). Tabel di bawah merinci bagian T05 dan T06.

Buka `Periksa-Sprint-02.bat` dari akar proyek. Untuk menjalankan dari PowerShell tanpa jeda di akhir, gunakan perintah berikut.

```powershell
.\Periksa-Sprint-02.bat --no-pause
```

Peluncur memeriksa sintaks, menjalankan sembilan skenario migrasi SQLite dalam memori, menguji kebijakan sesi dan log dengan data fiktif, kemudian menjalankan kasus A01 dalam direktori sementara. Peluncur tidak memanggil migrasi terhadap berkas toko. PHP CLI memerlukan PDO SQLite. Node harus menyediakan modul bawaan node:sqlite.

| Tahap | Bukti yang diharapkan |
|---|---|
| Sintaks | Seluruh berkas PHP yang diubah serta skrip Node terkait dapat dimuat atau diperiksa. |
| php tests/migrations.php | Sembilan skenario lulus tanpa membaca data pelanggan. |
| php tests/request-policy.php | Ketiga peran, penonaktifan akun, perubahan sandi dan daftar atribut audit sesuai ekspektasi. |
| node tests/transactions.cjs --schema | Instalasi kosong bisa menambah satu produk retail dan melunasi servis tanpa menambahkan kolom secara manual. |

Mode --schema hanya menjalankan A01. Gunakan `node tests/transactions.cjs --target` untuk melihat keempat target audit. Kasus harga bonus, kembalian dan stok merupakan pekerjaan berikutnya. Mode --baseline menggambarkan revisi 12c6fba sehingga hasilnya bisa berbeda sesudah perbaikan.

## T05 Versi skema promo

Instalasi baru menjalankan inisialisasi dasar dilanjutkan migrasi promo v1, jurnal v2, riwayat stok v3, pencatatan pengulangan dan koreksi v4, [kejadian keuangan dan tautan mutasi v5](Sprint-06.md) serta [alur servis v6](Sprint-07.md) dalam satu transaksi migrasi. Database yang sudah memiliki tabel tidak menerima migrasi berversi otomatis. Mekanisme pembaruan lama dalam `db_migrate` tetap berjalan. Jika instalasi terhenti setelah inisialisasi dasar, periksa skema melalui CLI pada salinan.

| Objek | Perubahan versi 1 |
|---|---|
| promotions | Buat tabel dengan sembilan kolom jika belum tersedia. Jika tabel lama tidak lengkap, hentikan migrasi tanpa menebak definisi datanya. |
| services dan sales_transactions | Tambahkan referensi promo_id yang belum ada. |
| service_details dan sales_items | Tambahkan is_promo_item dengan nilai awal 0 untuk baris biasa. Biarkan nilai kolom yang sudah ada tetap utuh. |
| schema_migrations | Catat versi, nama migrasi dan waktu UTC setelah seluruh pemeriksaan struktur berhasil. |

**Batas pemeriksaan.** Pemeriksa memastikan keberadaan tabel dan nama kolom yang diperlukan. Pemeriksa tidak memvalidasi seluruh indeks, batasan, tipe atau ketepatan nilai historis. Catatan versi lebih baru atau struktur yang tidak sesuai riwayat tidak diturunkan otomatis. Migrasi ini tidak memperbaiki tagihan lama, mengubah stok atau mengembalikan dana.

### Latihan pada salinan

Gunakan hasil pemulihan T02 sebagai sumber untuk membuat salinan kerja tambahan di lokasi terpisah. Jangan mengubah cadangan, manifest atau salinan pembanding. Perintah berikut ditujukan pada salinan kerja yang sudah ada, tanpa koneksi aplikasi aktif. Jalankan dari folder sumber yang memiliki alat pemeliharaan, karena pembuat paket kode tidak membawa alat CLI.

```powershell
$salinan = Read-Host 'Jalur absolut database salinan kerja'
php tools/servisku/migrate.php --check "$salinan"
```

Periksa versi dan daftar missing sebelum melanjutkan. Status pending juga berlaku untuk skema lama yang sudah lengkap tetapi belum memiliki catatan versi. Jika status inconsistent, periksa penyebab pada salinan dan hentikan pembaruan. Kode keluar 0 berarti current, 2 berarti perlu peninjauan dan 1 berarti perintah gagal.

```powershell
php tools/servisku/migrate.php --apply "$salinan"
php tools/servisku/migrate.php --check "$salinan"
php tools/servisku/migrate.php --apply "$salinan"
```

Saat pengulangan, periksa versi 6, status current, missing kosong dan changed bernilai false. Bandingkan nilai nota, jumlah baris, saldo DP, SN, dan lampiran dengan pembanding T02. Jalankan pengujian kedua kasir pada instalasi terisolasi dengan gateway dimatikan. Jangan menjalankan SQL migrasi promo lama secara manual setelah proses ini.

**Kriteria T05.** Versi 1 lulus pada instalasi kosong, skema parsial, dan instalasi lama yang lengkap. Uji pengulangan tidak menambah baris versi atau mengubah angka lama. Kegagalan setelah penambahan kolom mengembalikan struktur sebelum migrasi. Penerapan di toko menunggu verifikasi cadangan, persetujuan jeda dan uji pemulihan.

## T06 Peran dan sesi

- Permintaan yang melewati requireAuth membaca kembali ID, status aktif, peran dan kewajiban ganti sandi. Akun nonaktif atau peran yang tidak diakui kehilangan sesi aplikasi.
- Ketika penggantian sandi diwajibkan, pengguna dapat membuka halaman pengaturan dan mengirim perubahan sandi sendiri. Sesi diperbarui setelah perubahan berhasil.
- Pembaruan akun memeriksa tiga peran yang dipakai aplikasi, yaitu admin, kasir dan teknisi.
- Nilai lama dan baru yang melewati logAudit dibatasi pada atribut bisnis terpilih. Perubahan ini tidak membersihkan riwayat terdahulu dan tidak mencakup log komunikasi, log gateway atau catatan yang ditulis langsung di luar logAudit.

### Verifikasi manual dengan akun fiktif

| Skenario | Hasil yang harus diamati |
|---|---|
| Reset admin, kasir dan teknisi | Untuk setiap peran, masuk dengan akun uji yang wajib mengganti sandi. Perubahan yang sah mengakhiri pengalihan dan halaman kerja dapat dibuka tanpa login berulang. |
| Sandi lama salah atau konfirmasi berbeda | Perubahan ditolak dan kewajiban ganti sandi tetap aktif. |
| Peran berubah saat sesi aktif | Permintaan berikutnya memakai kewenangan terbaru. Periksa halaman dan API, termasuk akses yang tidak lagi diizinkan. |
| Akun dinonaktifkan | Sesi aktif tidak lagi bisa membuka halaman kerja yang dilindungi. |
| Audit perubahan akun dan servis | Nilai bisnis yang diperlukan tersedia. Hash sandi, PIN, token, isi pesan, foto, tanda tangan dan kontak pribadi tidak muncul pada old_data serta new_data. |
| Lampiran | Uji akses pengguna yang berwenang dan penolakan pengguna tanpa izin pada foto, tanda tangan serta bukti bayar. Catat setiap jalur file langsung yang masih dapat dibuka. |

**Pekerjaan T06 yang masih terbuka** mencakup pemeriksaan izin setiap halaman dan API terhadap matriks PRD, perlindungan jalur berkas langsung, verifikasi pengaturan produksi dan pengujian sesi melalui browser. Pengujian kelas kebijakan sendiri belum membuktikan bahwa semua rute memakainya.

## Jika ada kegagalan

Catat versi kode, runtime, nama skenario, hasil aktual yang telah disamarkan dan perbedaan saldo. Untuk latihan, ulangi dari salinan kerja baru. Hindari menghapus tabel, kolom atau riwayat secara manual. Jika data operasional kelak sudah menerima transaksi sesudah pembaruan, rekonsiliasi transaksi baru sebelum memutuskan pemulihan. Lihat [T02](T02-Pemulihan.md) dan [checklist utama](Checklist-Implementasi-ServisKu.md).
