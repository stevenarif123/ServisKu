# ServisKu · Sprint 14–17

**14 Desember 2026 · Skema 7 · Siap ditinjau di demo lokal**

[Serah terima](../handout.md) · [Riset dan alur awal](Riset-UX-ServisKu.md) · [Pemeriksaan 56 tampilan](ux/Pemeriksaan-Sprint-17.csv) · [Panduan toko](Panduan-Operasional.md)

## Mulai memeriksa

Gunakan data contoh. Masuk sebagai kasir, buka **Giliran** untuk memulai laci, lalu pilih **Loket**. Cari tiket dengan nama, nomor, atau perangkat. Di desktop, detail terbuka di samping daftar. Di HP, ketuk tiket dan gunakan tombol kembali untuk melanjutkan pencarian. Tekan **Alt+K** untuk mencari pekerjaan atau menu yang tersedia bagi peran tersebut.

| Tahap | Hasil yang bisa dicoba |
|---|---|
| 14 · Navigasi dan beranda | Admin melihat keputusan tertunda dan bisa membuka loket. Kasir melihat antrean tagihan, estimasi, penyerahan, dan proses. Teknisi langsung melihat tugasnya. Menu, pintasan, dan navigasi HP mengikuti peran. Ringkasan toko dengan grafik tetap tersedia. |
| 15 · Penerimaan dan bengkel | Cari pelanggan lama dan pilih perangkat secara eksplisit. Empat tahap mencakup identitas dan unit, kondisi, foto dan keluhan, lalu konfirmasi. Ringkasan menyediakan tombol Ubah. Workshop menyediakan daftar, papan, filter, dan detail tiket. Halaman pelanggan, foto, penyerahan, dan garansi mengikuti tampilan baru. |
| 16 · Pembayaran dan stok | Kasir melihat sisa tagihan, DP, uang diterima, kembalian, dan penerimaan bersih. Tiket lunas yang siap diambil mengarah ke serah terima. Eceran menyediakan cetak pertama dan salinan. Bukti bayar, giliran, koreksi, promo, pemasok, pesanan, dan stok memakai pola yang sama. Cari barang dengan nomor seri dan lihat stok bebas, reservasi, terpasang, serta karantina. |
| 17 · Administrasi dan keluaran | Masuk, akses terbatas, antrean WhatsApp, kotak masuk, koneksi, laporan, aktivitas, pengaturan, dan pratinjau nota memakai tampilan bersama. Tautan bagian di pengaturan mengarah langsung ke formulir yang dituju. Gaya pratinjau terpisah dari aturan cetak. |

### Contoh dari aplikasi

Tangkapan layar ini berasal dari basis data uji terpisah. Isi tiket di demo dapat berbeda.

[Loket](ux/sprint-17/loket.png) · [Pelanggan lama](ux/sprint-17/penerimaan.png) · [Workshop di HP](ux/sprint-17/workshop.png) · [Pelunasan tunai](ux/sprint-17/kasir.png)

## Perilaku yang perlu dipertahankan

- Draf per tab menggunakan nomor panel lama agar tetap bisa dipulihkan. PIN dan tanda tangan tidak disimpan dalam draf browser. Mengubah data setelah konfirmasi menghapus tanda tangan dan persetujuan. Tombol Coba lagi hanya mengirim foto yang gagal selama file masih tersedia di tab.
- Petugas dapat membuka tiket Workshop dengan Enter dan menutup detail dengan Escape. Papan tetap dapat dipilih. Daftar menjadi tampilan awal di layar kecil.
- Form pembayaran menunggu ringkasan tiket. Mengganti tiket membersihkan metode dan nominal sebelumnya. Contoh tangkapan layar memperlihatkan tagihan Rp180.000, DP Rp100.000, sisa Rp80.000, tunai Rp100.000, dan kembalian Rp20.000.
- Satu uji terpisah memutus respons setelah server menyimpan pelunasan Rp80.000. Pengulangan lewat tombol yang sama menghasilkan satu baris jurnal dengan uang diterima Rp100.000 dan kembalian Rp20.000.
- Pemeriksaan harga, persetujuan estimasi, versi transaksi, penyerahan, dan hak akses tetap dijalankan oleh layanan yang ada. Tidak ada migrasi database toko atau aktivasi WhatsApp.

## Bukti pengujian lokal

| Pemeriksaan | Hasil |
|---|---|
| [Peluncur Sprint 17](../Periksa-Sprint-17.bat) | Lulus. Mencakup 72 pengujian Node, 92 pengujian gateway tiruan, pengujian PHP, migrasi sintetis, pengujian offline, dan browser. |
| [Menu per peran](../tests/role-pages.py) | 5 menu teknisi, 15 kasir, 19 admin. Ketiga lebar 360, 768, dan 1366 piksel lulus. |
| [Interaksi](../tests/desk.py) | Pencarian dan navigasi HP, dua perangkat satu pelanggan, pemulihan draf, unggah gagal, tanda tangan layar penuh, filter Workshop, nomor seri, pelunasan berulang, barang eceran, stok, dan cetak ulang lulus. |
| [Offline](../tests/offline.py) | Tidak ada permintaan eksternal pada sesi uji. PDF A4 tiga halaman memuat 60 baris barang, bukti penyerahan, dan total. Uji selisih QRIS tetap menampilkan pengajuan di kesehatan toko hingga pemilik meninjau. |
| [Pemeriksaan otomatis](../tests/ux-audit.py) | Chromium dan axe-core 4.10.3 memeriksa 28 kombinasi halaman dan keadaan pada 360 × 800 dan 1366 × 768. Seluruh 23 halaman tercakup. Tidak ada pelanggaran terdeteksi oleh aturan yang dijalankan atau kelebihan lebar dokumen. |
| Paket lokal | 146 berkas diverifikasi terhadap daftar izin dan isi sumber. Arsip tanpa database, unggahan, sesi, log, atau cadangan toko. |

Uji pencadangan SQLite beruntun sempat berhenti merespons di Windows dengan Node 26.4. Pengatur waktu yang hanya berjalan pada proses uji Windows menjaga pemrosesan peristiwa tetap aktif. Seluruh 11 uji pemulihan dan rangkaian lengkap kemudian lulus. Mekanisme pencadangan aplikasi tidak diubah. Setelah perbaikan terakhir pada pemuatan tagihan, uji interaksi, 14 uji pembayaran, pemeriksaan paket, dan audit 56 tampilan dijalankan ulang.

### Mengulang pemeriksaan

Dari direktori proyek jalankan `.\Periksa-Sprint-17.bat`. Untuk pemeriksaan aksesibilitas terpisah, gunakan file axe-core lokal yang tepercaya dan nama CSV keluaran baru.

```powershell
python -X utf8 tests/ux-audit.py C:\alat\axe.min.js hasil-ux-baru.csv
```

Contoh jalur perlu disesuaikan dengan lokasi file. Pemindai memakai kelompok aturan WCAG 2.0 A dan AA, 2.1 A dan AA, serta 2.2 AA. Pemeriksaan otomatis tidak membuktikan kepatuhan penuh atau kecepatan kerja petugas.

## Sebelum dipakai di toko

Uji alur dengan kasir, teknisi, dan pemilik. Periksa kamera HP, cetak fisik, jaringan toko, dan pemulihan dari salinan. Catat waktu penerimaan serta selisih per metode selama lima hari sesuai panduan. Pengiriman WhatsApp nyata tetap menunggu keputusan pemilik.
