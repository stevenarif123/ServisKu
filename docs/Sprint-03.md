# Sprint 03 — Harga, promo, dan jurnal pembayaran

Delapan pemeriksaan formulir promo, uji PHP dan SQLite serta transaksi A01, A03, A04 lulus pada data sintetis. Tampilan cetak dan kesesuaian laporan masih perlu diperiksa. Database toko belum dimigrasikan.

## Perubahan T09–T12

| Tugas | Perilaku yang perlu diverifikasi |
| --- | --- |
| T09 · Pengaturan promo | Admin bisa membuat, mengubah, menonaktifkan, dan mengaktifkan promo. Kasir dapat mengevaluasi promo. Menonaktifkan promo mempertahankan referensi pada nota lama. |
| T10 · Harga | Perhitungan servis dan retail menggunakan PromoPricing. Nominal rupiah dibulatkan ke bilangan bulat. Bonus bernilai tagih Rp0 dan HPP-nya tetap tercatat. |
| T11 · Konfirmasi kasir | Jika total yang dikirim layar kasir berbeda dari perhitungan server, kasir perlu memuat ulang sebelum membayar. Pelunasan mempertahankan nilai nota saat DP. |
| T12 · Jurnal | Skema v2 menambahkan payment_journal. Setiap pembayaran baru menyimpan jenis nota, kasir, metode, jumlah diserahkan, jumlah diterima, kembalian dan tautan ke pencatatan terkait. |

## Aturan harga yang dipakai

- Nilai dasar servis adalah harga part berbayar ditambah jasa. Retail memakai jumlah nilai baris setelah diskon item. Bonus dikeluarkan dari dasar promo.
- Satu promo aktif berlaku pada tanggal mulai hingga tanggal akhir, termasuk kedua tanggal tersebut. Ambang belanja tertinggi yang terpenuhi menang. Jika sama, gunakan ID terkecil.
- Diskon nominal atau persen menggantikan diskon manual. Bonus barang mempertahankan diskon manual. Potongan dibatasi sebesar nilai dasar, kemudian pajak ditambahkan. Pecahan setengah rupiah dibulatkan naik.
- Bonus terdiri dari satu unit barang aktif tanpa nomor seri. Jika stok setelah reservasi tidak mencukupi, proses dihentikan dengan pesan untuk kasir. Admin dapat memperbaiki atau menonaktifkan promo.
- Nota DP yang nilainya sudah berbeda dari rincian tersimpan perlu diperiksa sebelum pelunasan. Ini juga berlaku untuk nota lama yang pernah menagihkan nilai bonus.

## Cara memeriksa

Jalankan dari PowerShell di folder proyek dengan PHP, PDO SQLite dan Node.js tersedia.

```powershell
.\Periksa-Sprint-03.bat
```

Peluncur memeriksa sintaks, formulir promo, perhitungan harga, jurnal, migrasi dan transaksi A01, A03, A04. Uji harga memakai SQLite dalam memori. Uji transaksi memakai salinan aplikasi dengan data uji. Peluncur [Sprint 04](Sprint-04.md) mencakup pemeriksaan ini dan pengujian stok A05 serta A06.

```powershell
node tests/transactions.cjs --target
```

### Uji kasir pada salinan data

1. Buat promo bonus minimal Rp75.000 dengan harga jual barang Rp25.000, HPP Rp12.000 dan stok satu. Siapkan nota jasa Rp80.000 tanpa part berbayar. Pastikan layar dan nota cetak menunjukkan tagihan Rp80.000. Periksa HPP bonus Rp12.000.
2. Bayar DP Rp30.000. Nonaktifkan promo, kemudian lunasi dengan Rp70.000. Cocokkan penerimaan Rp30.000 dan Rp50.000 dengan dua baris jurnal. Kembalian Rp20.000. Stok bonus berkurang satu kali saat lunas.
3. Ulangi pada retail dengan stok uji baru. Periksa item gratis dan pembelian biasa atas barang yang sama. Satu unit stok tidak boleh digunakan untuk keduanya.
4. Ubah diskon dari sesi admin setelah kasir membuka nota yang belum dibayar. Jika nilai berubah, pastikan pembayaran ditolak tanpa penambahan jurnal, pengurangan stok, atau perubahan status.
5. Cocokkan bukti pembayaran, laporan pendapatan dan nota cetak. Simulasikan kegagalan penyimpanan jurnal dan pastikan perubahan dalam transaksi ikut dibatalkan.

## Migrasi v2

Gunakan prosedur pencadangan dan pemulihan Sprint 01 sebelum migrasi. Uji dahulu pada salinan database yang terpisah dari aplikasi aktif. Ganti lokasi contoh berikut dengan lokasi salinan uji.

```powershell
php tools/servisku/migrate.php --check "D:\uji\salinan-servisku.sqlite"
php tools/servisku/migrate.php --apply "D:\uji\salinan-servisku.sqlite"
php tools/servisku/migrate.php --check "D:\uji\salinan-servisku.sqlite"
```

Jurnal ditambahkan pada v2. Target saat ini adalah [v6](Sprint-07.md) dengan status `current` tanpa kolom yang hilang. Hentikan proses jika skema tidak konsisten. Jurnal baru tidak merekonstruksi pembayaran historis. Sejak [Sprint 05](Sprint-05.md), kasir memerlukan skema v4 dan ID permintaan dari browser. Pengulangan oleh petugas yang sama dengan data yang sama mengembalikan hasil tersimpan. Penggunaan ID untuk data atau petugas berbeda ditolak.
