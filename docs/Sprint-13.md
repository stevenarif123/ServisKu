# Sprint 13 · Pemeriksaan tambahan ServisKu

**13 Desember 2026 · Skema 7 · Peninjauan lokal · Rilis toko ditahan**

[Serah terima](../handout.md) · [Hasil pengujian](Bukti-Sprint-13.txt) · [Panduan toko](Panduan-Operasional.md)

## Hasil yang memengaruhi pemakaian

| Alur | Temuan awal | Perubahan dan bukti |
|---|---|---|
| Pembuatan PO | Respons hilang lalu pengiriman ulang membuat dua PO. Pengulangan tambah barang mengubah total Rp70.000 menjadi Rp130.000. | Kasir mengulang dari tab yang sama. Untuk 10 barang seharga Rp6.000 dan ongkir Rp10.000, browser dan API mempertahankan satu PO, satu baris dan total Rp70.000. ID baru tetap bisa menambahkan barang yang sama secara sengaja. |
| Pemasok | Setelah teks pencarian diganti, pilihan lama masih tersimpan. | Mengubah teks membatalkan pilihan. Uji browser memakai pemasok yang namanya mengandung apostrof. |
| Tutup giliran | Sistem menampilkan mutasi per metode tetapi hanya mencatat selisih uang fisik. | Kasir mengisi nilai bersih tiap metode yang muncul. Kekurangan QRIS Rp5.000 dan kelebihan transfer Rp5.000 tetap memerlukan alasan dan tinjauan admin. Uji browser mencatat kekurangan QRIS Rp2.000 saat uang fisik cocok. Jumlah giliran yang menunggu tinjauan berubah dari satu menjadi nol setelah ditinjau. |
| Menu teknisi | Ada pintasan ke penerimaan servis dan kasir pada kepala halaman, dashboard, Workshop dan detail tiket. | Pintasan mengikuti peran. Teknisi mendapat jalur langsung ke Workshop. Tombol Bayar di detail tiket tetap tersedia bagi kasir dan admin. |
| Layar kecil | Batas kanan area kasir terlewati 60 piksel pada layar 360 dan 136 piksel pada layar 768. Filter persediaan melewati batas 41 piksel pada layar 768. | Tombol berpindah baris dan lebar halaman serta area utama diperiksa terpisah. Giliran kas memakai rincian per metode pada layar sempit agar nominal tidak pecah. |
| Konfigurasi | Rincian galat tampil secara bawaan. | Tampilan rincian dimatikan secara bawaan. Pengembang dapat mengaktifkannya khusus pada proses uji melalui `SERVISKU_DEBUG=1`. Kedua keadaan diperiksa di paket sementara. |

## Cara mengulang

Gunakan [lingkungan pengujian lokal](Sprint-08-12.md#lingkungan-dan-cara-mengulang) dengan dukungan fungsi JSON pada PDO SQLite, termasuk `json_each` dan `json_extract`. Dari PowerShell di akar proyek jalankan perintah berikut.

```powershell
.\Periksa-Sprint-13.bat
$LASTEXITCODE
```

[Peluncur](../Periksa-Sprint-13.bat) menjalankan Sprint 12 serta [uji menu](../tests/role-pages.py). Uji menu memasang paket kode di direktori sementara, membuat SQLite baru dan akun fiktif, lalu login lewat formulir. Ada 5 halaman menu teknisi, 15 kasir dan 19 admin. Masing-masing diperiksa pada lebar 360, 768 dan 1366 piksel. Ini menghasilkan 117 pemeriksaan ukuran untuk 39 pasangan peran dan menu. Pengujian navigasi mencakup tautan yang tampil dan detail tiket. Pemeriksaan tersebut tidak mencakup semua kemungkinan akses API atau seluruh kombinasi data toko.

[Uji operasi](../tests/operations.cjs) memeriksa jurnal dan permintaan berulang. [Uji browser](../tests/offline.py) menyimulasikan putusnya respons setelah server menyimpan PO, kemudian mengulang dari tab yang sama. Semua pengujian memakai data sintetis dan gateway tiruan.

## Dampak bagi pemakai

- Muat ulang tab lama sebelum mulai mencoba versi ini. Pembuatan PO dan penambahan baris memerlukan `request_id`. Formulir baru menyediakannya. Jika respons terputus, periksa daftar lalu ulangi dari tab yang sama dengan nilai yang sama.
- Saat tutup giliran, masukkan angka dari bukti tiap metode. Saldo yang berubah perlu diperiksa lagi. Nilai negatif dapat dipakai untuk pengeluaran bersih nontunai. Selisih uang fisik tetap dihitung terpisah. Riwayat lama tanpa angka pembanding menampilkan “Belum dicatat”.
- Selisih nontunai disimpan bersama rincian metode dalam `cash_shifts.totals`. Versi lama hanya membaca selisih tunai. Gunakan versi ini saat meninjau giliran baru. Tidak ada migrasi skema untuk Sprint 13.

## Hal yang masih menahan rilis

Pada 13 Desember 2026, `git ls-remote` dan `git rev-parse HEAD` menunjuk [commit yang sama](https://github.com/stevenarif123/ServisKu/commit/12c6fbae48db450c967e0087ab2f5b50b14ed27d). Metadata GitHub menunjukkan repositori publik. Pohon Git pada commit tersebut masih memuat nama 1 database, 26 berkas dalam cadangan, 3 sesi dan 3 unggahan. Pemeriksaan dibatasi pada metadata dan nama berkas. Isi dan tingkat paparan belum diklasifikasikan. Tidak ada perubahan indeks, riwayat, visibilitas atau remote.

Prioritaskan pembatasan akses bersama pemilik, peninjauan isi dan pencabutan rahasia yang terkonfirmasi terpapar. Koordinasikan penanganan riwayat dengan pengelola repositori sesuai [panduan GitHub](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/removing-sensitive-data-from-a-repository). Lihat juga [catatan perbandingan](Sprint-07.md#perbandingan-github-dan-lokal).

Hash database toko tetap sama sebelum dan sesudah pemeriksaan. Latihan migrasi dengan salinan data toko, printer, kamera, jaringan lokal, lima hari operasi nyata dan keputusan pemilik tentang WhatsApp masih menunggu. ZIP lokal hanya memuat kode yang diizinkan oleh [pembuat paket](../tools/servisku/release.cjs). Simpan cadangan operasional terpisah.
