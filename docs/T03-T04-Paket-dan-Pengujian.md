# Sprint 01 • Pemisahan kode dan pengujian transaksi

**Status 12 Desember 2026.** T03 dan T04 telah disiapkan untuk verifikasi. Empat skenario pembentukan paket diuji menggunakan sistem berkas dan hash tiruan. Empat penilai transaksi diuji dengan respons lama serta respons target sintetis. Kode belum dijalankan melalui Node, PHP, Git dan SQLite asli pada komputer toko. Belum ada paket rilis yang disahkan atau perubahan pelacakan data lama.

## Pemeriksaan di Windows

Dengan Node yang menyediakan modul bawaan `node:sqlite` dan PHP CLI dengan ekstensi SQLite yang aktif, buka `Periksa-Sprint-01.bat` dari folder utama. Peluncur memanggil pemeriksaan berikut secara berurutan. Buka dari terminal dengan argumen `--no-pause` jika tidak memerlukan jeda di akhir.

```powershell
node --test tests/inventory.test.cjs tests/recovery.test.cjs tests/release.test.cjs
node tools/servisku/inventory.cjs
node tests/transactions.cjs --baseline
node tests/transactions.cjs --target
```

Tiga berkas uji pertama menggunakan direktori sementara. Inventaris membaca metadata instalasi. Dua perintah terakhir membuat database fiktif untuk masing-masing skenario. Peluncur tidak menjalankan pemulihan toko, pembuatan paket atau perubahan Git. Hasil ditampilkan di layar tanpa laporan permanen. Jalur komputer dan rincian instalasi perlu disamarkan sebelum dibagikan.

| Kode keluar peluncur | Arti |
|---|---|
| 0 | Alat pengujian, inventaris dan empat target memenuhi pemeriksaan yang dijalankan. Ini belum membuktikan pemulihan toko atau penerimaan pemilik. |
| 1 | Pengujian gagal, target belum tercapai, atau runtime tidak tersedia. Tinjau tahap yang berhenti. |
| 2 | Target transaksi lulus, tetapi peringatan inventaris perlu diperiksa. |

Mode baseline menguji perilaku pada revisi audit. Sesudah perbaikan, perbedaan terhadap baseline wajar. Peluncur menilai kesiapan berdasarkan target dan pengujian alat. Kegagalan baseline tidak menggugurkan target secara otomatis. Pada revisi awal, target diperkirakan masih gagal.

## T03 Paket kode

### Pemisahan tiga area

1. **Kode sumber.** Repositori memuat aplikasi dan alat pengembangan. Aturan pengabaian membatasi penambahan data kerja baru. Aturan export-ignore memberi lapisan tambahan saat memakai arsip Git dari revisi yang sudah memuat aturan tersebut.
2. **Paket distribusi.** Buat folder baru yang hanya memuat kode yang disetujui dan migrasi. Jangan menjalankan aplikasi dari paket yang masih diperiksa. Instalasi aktif menyimpan data di lokasi lamanya. Tidak ada pemindahan direktori secara otomatis.
3. **Data operasional.** Database, unggahan, cadangan, sesi, media WA, konfigurasi lokal dan log tetap terpisah dari paket. Jangan menyinkronkan paket dengan opsi yang menghapus berkas tujuan yang tidak ada dalam paket. Pembaruan harus mempertahankan data lama serta konfigurasi yang sudah disetujui.

### Cara membuat dan memeriksa

Setelah T02 terbukti aman, pilih folder absolut yang telah tersedia di luar direktori web, proyek dan repositori Git. Perintah pertama menghasilkan jalur output unik. Masukkan jalur output tersebut ketika memeriksa ulang.

```powershell
$tujuan = Read-Host 'Folder induk paket'
node tools/servisku/release.cjs build "$tujuan"
$paket = Read-Host 'Jalur output paket yang akan diperiksa'
node tools/servisku/release.cjs verify "$paket"
```

Alat memilih berkas berdasarkan daftar izin, menolak tautan, tidak menimpa keluaran lama dan membandingkan SHA-256 dengan kode pada direktori kerja. Jika pemeriksaan gagal, jangan gunakan folder yang ditandai incomplete. Verifikasi sebelum memasang dependensi atau menjalankan aplikasi. Direktori tambahan hasil instalasi akan ditolak.

**Batas paket.** Pemeriksaan nama dan hash tidak mendeteksi rahasia yang ditulis langsung dalam berkas kode. Tinjau konfigurasi produksi, versi PHP, dependensi QR, aset baru dan paket Node gateway sebelum pemasangan. Paket memakai direktori kerja yang dapat berisi perubahan lokal. Catat revisi serta hasil pemeriksaan perbedaan sebelum distribusi. Setiap komponen baru perlu ditinjau dan ditambahkan ke daftar izin. Jangan menggunakan paket ini sebagai pengganti cadangan.

### Berkas yang telanjur tercatat di Git

Aturan pengabaian tidak mengeluarkan berkas yang sudah terlacak. Lihat hitungan `tracked` dari T01 tanpa menyalin nama file privat. Sesudah T02 selesai, inventarisasi setiap instalasi yang mengambil pembaruan dari Git, siapkan salinan independen, dan uji pembaruan pada salinan instalasi lama. Pelepasan pelacakan di repositori dapat menghapus berkas pada komputer lain saat menerima perubahan. Rencanakan perlindungan semua instalasi tersebut terlebih dahulu.

Pemilik meninjau akses dan salinan historis. Pelepasan pelacakan, penanganan salinan lama dan perubahan riwayat repositori merupakan keputusan terpisah. Alat ini tidak menjalankan tindakan tersebut.

### Kriteria selesai

- [ ] Empat uji T03 lulus melalui Node asli.
- [ ] Paket baru lulus build dan verify, tanpa data operasional atau rahasia, serta telah ditinjau.
- [ ] Instalasi baru dan pembaruan pada salinan versi lama berhasil. Database, media dan bukti lama tetap tersedia.
- [ ] Hasil pemulihan T02 disetujui. Pelacakan data kerja lama telah ditangani dengan aman di seluruh instalasi.
- [ ] Pemilik mencatat keputusan untuk salinan yang pernah dibagikan.

## T04 Pengujian transaksi

Setiap kasus mendapat direktori sementara sendiri. Hanya kode PHP terpilih dan SQL migrasi promo yang disalin. PHP CLI menjalankan handler dengan sesi admin fiktif dan data POST simulasi. Batas akses berkas PHP diarahkan ke folder uji, fungsi komunikasi yang umum dipakai dinonaktifkan, pengaturan WA dimatikan, dan berkas lingkungan atau sesi toko tidak disalin. Uji tidak membutuhkan server web atau gateway berjalan.

**Mode baseline** mengharapkan gejala audit pada kode lama. Kasus A01 memakai instalasi kosong. Kasus lain membentuk skema lama sintetis yang dilengkapi migrasi dan dua kolom promo agar pengujian tidak berhenti pada A01. Ini bukan salinan tersamarkan data pelanggan.

**Mode target** selalu memakai instalasi yang dibuat aplikasi sendiri tanpa penambalan skema uji. Jika A01 belum diperbaiki, kegagalan skema juga dapat menghalangi pengujian lainnya. Perbaiki skema dan ulangi seluruh target sebelum menyimpulkan masalah lain telah selesai.

| Kasus | Gejala audit | Kondisi target |
|---|---|---|
| A01 | Penambahan item retail dan pembayaran servis gagal karena is_promo_item hilang. | Kedua operasi berhasil tanpa SQL manual. |
| A03 | Bonus Rp25.000 membuat tagihan jasa Rp80.000 menjadi Rp105.000 dan status DP. | Lunas Rp80.000 dengan HPP hadiah Rp12.000 dan stok berkurang satu. |
| A04 | Tagihan Rp80.000 dibayar Rp100.000. Jurnal servis dan riwayat retail masih menyimpan Rp100.000. | Pembayaran bersih Rp80.000 dan kembalian Rp20.000 pada kedua kanal. |
| A05 | Retail mengambil satu barang yang sudah dipesan teknisi sehingga pembayaran servis gagal. | Retail menolak transaksi karena stok, tidak mencatat pembayaran, dan servis dapat dilunasi. |

Jika desain data berubah, sesuaikan pembacaan jurnal pada pengujian dengan kontrak data baru sambil mempertahankan nilai bisnis yang diuji. Contohnya, nominal uang yang diserahkan boleh disimpan terpisah selama rekap penerimaan tetap memakai nominal bersih.

### Kriteria selesai

- [ ] Node, PHP CLI dan SQLite asli berhasil menjalankan pengujian di Windows.
- [ ] Empat masalah awal dapat direproduksi sebelum perbaikan atau perbedaannya dapat dijelaskan melalui revisi.
- [ ] Isolasi direktori, sesi, lampiran dan gateway terverifikasi. Tidak ada perubahan basis atau pesan nyata.
- [ ] Catatan hasil menyebut revisi kode, versi runtime, mode, kasus, hasil dan peninjau tanpa data pelanggan.
- [ ] Cakupan lanjutan dijadwalkan untuk transaksi serentak, permintaan ganda, retur, pengujian HTTP, browser dan pengujian tiga peran.

Lihat [inventaris T01](Sprint-01.md), [pemulihan T02](T02-Pemulihan.md) dan [checklist utama](Checklist-Implementasi-ServisKu.md).
