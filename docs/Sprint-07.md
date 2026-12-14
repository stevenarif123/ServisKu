# Sprint 07 · Penerimaan dan workshop

**13 Desember 2026 · T25–T28 · U04 · Menunggu peninjauan kasir dan teknisi**

[Serah terima](../handout.md) · [Kriteria Sprint 07](Checklist-Implementasi-ServisKu.md#sprint-7-penerimaan-dan-workshop) · [Bukti Sprint 06](Sprint-06.md)

## Perbandingan GitHub dan lokal

Pada pemeriksaan 13 Desember 2026, [repositori publik ServisKu](https://github.com/stevenarif123/ServisKu) hanya menampilkan cabang `main`. Setelah pengambilan riwayat, `HEAD` lokal dan `origin/main` menunjuk [12c6fba, 7 Juli 2026](https://github.com/stevenarif123/ServisKu/commit/12c6fbae48db450c967e0087ab2f5b50b14ed27d). Selisih riwayat masing-masing nol commit. Pekerjaan sprint di direktori lokal belum masuk commit.

Saat pemeriksaan akhir, 44 berkas terlacak berubah dan 62 berkas baru belum dilacak. Dari 44 perubahan itu, 43 merupakan berkas kode. Satu database toko sudah berbeda dari GitHub sebelum pengerjaan dan hash-nya tetap sama selama Sprint 07. Tidak ada perubahan yang masuk indeks Git.

| Bagian | GitHub pada 12c6fba | Direktori kerja lokal |
|---|---|---|
| Penerimaan | [API awal](https://github.com/stevenarif123/ServisKu/blob/12c6fbae48db450c967e0087ab2f5b50b14ed27d/api/services.php#L170-L172) bisa menerima tanda tangan kosong. Cetak ulang mengambil pengaturan terbaru. | Draf per tab, bukti terikat petugas dan draf, syarat tersimpan beserta versi. |
| Pelanggan | [Pencarian duplikat](https://github.com/stevenarif123/ServisKu/blob/12c6fbae48db450c967e0087ab2f5b50b14ed27d/api/customers.php#L95) membandingkan teks nomor. | Nomor dinormalisasi, kandidat ditinjau manual, riwayat dikelompokkan berdasarkan SN. |
| Workshop | [Perubahan status](https://github.com/stevenarif123/ServisKu/blob/12c6fbae48db450c967e0087ab2f5b50b14ed27d/api/services.php#L259-L260) memeriksa daftar nama status. Pelunasan bisa menandai unit siap. | Transisi, persetujuan per versi, hasil uji dan konfirmasi siap dipisahkan dari pelunasan. |
| Kasir, stok, pembukuan | Belum ada modul jurnal, pelacakan unit, koreksi, migrasi berversi dan sumber laporan bersama versi lokal. | [Sprint 03](Sprint-03.md), [Sprint 04](Sprint-04.md), [Sprint 05](Sprint-05.md) dan [Sprint 06](Sprint-06.md) mencakup perubahan beserta pengujian. |
| Dokumentasi dan uji | Belum ada `handout.md`, direktori `docs`, `tests` dan `tools/servisku`. | Tersedia peluncur uji Sprint 01–07, bukti lokal, alat pemulihan dan rekonsiliasi. |

**Risiko data publik.** Dari nama dan jenis berkas pada pohon Git, 33 berkas operasional terlacak. Rinciannya satu database utama, 26 berkas di folder cadangan termasuk berkas pendamping SQLite, tiga berkas sesi dan tiga PNG di folder tanda tangan. Isi data belum diklasifikasikan. Batasi akses, tinjau bersama pemilik dan cabut sesi atau rahasia yang terpapar bila ada. [Aturan pengabaian Git](https://docs.github.com/en/repositories/working-with-files/managing-files/ignoring-files) lokal tidak menghapus berkas yang telah dilacak. [Penanganan riwayat sensitif](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/removing-sensitive-data-from-a-repository) memerlukan koordinasi terpisah. Pemeriksaan ini tidak mengubah indeks, riwayat, visibilitas atau isi remote.

Perintah pembanding dari direktori proyek dapat digunakan kembali.

```powershell
git fetch --no-tags origin
git rev-list --left-right --count HEAD...origin/main
git diff --shortstat origin/main -- . ':(exclude)database/servisku.db'
git status --short --untracked-files=all
git ls-files --others --exclude-standard
```

## Cara mencoba

1. Masuk sebagai admin untuk mencoba alur lengkap. Pada penggunaan tiga peran, kasir menerima perangkat dan menetapkan teknisi. Teknisi yang ditugaskan mencatat diagnosis, estimasi dan pemeriksaan. Kasir mencatat keputusan pelanggan dan mengonfirmasi kesiapan.
2. Buka **Terima Servis**. Cari nomor dalam bentuk lokal atau internasional dan pilih profil yang sesuai. Pada halaman **Pelanggan**, detail profil menampilkan riwayat per perangkat dan kandidat dengan nomor yang sama. Hanya admin dapat menggabungkan dua profil setelah konfirmasi. Nama dan kontak tujuan dipertahankan. Profil asal diarsipkan dalam `customer_merges`.
3. Isi perangkat, kondisi awal dan keluhan. Foto penerimaan tetap opsional mengikuti formulir saat ini. Jika unggahan gagal, pilih ulang berkas. Draf disimpan di `sessionStorage` per sesi dan tab. Muat ulang di tab yang sama untuk melanjutkan. PIN perangkat, persetujuan dan tanda tangan perlu diisi ulang. Menutup tab atau keluar dari sesi dapat menghilangkan akses draf.
4. Baca syarat dan tanda tangani. Sistem menolak tanda tangan kosong, bukti dari draf lain, daftar periksa belum lengkap dan versi syarat kedaluwarsa. Nomor draf mencegah tiket ganda ketika respons hilang setelah simpan. Nota penerimaan menampilkan syarat yang diarsipkan. Tiket lama tanpa arsip diberi penjelasan.
5. Di **Workshop**, ubah antrean ke **Sedang Dicek**. Isi diagnosis, jasa, jadwal dan part. Kasir mencatat persetujuan atau penolakan beserta kanal dan referensi bukti. Revisi menunggu keputusan baru. Reservasi part, pemasangan dan tagihan diperiksa terhadap estimasi aktif. Setelah pembayaran, perubahan biaya mengikuti alur koreksi.
6. Ubah ke **Dikerjakan**, pasang part dan periksa fungsi serta kelengkapan. Uji gagal menyimpan alasan dan mempertahankan status **Dikerjakan**. Hasil lulus memindahkan tiket ke **Selesai**. Kasir mengonfirmasi **Siap Diambil**. Pengingat mengikuti waktu konfirmasi tersebut. Pelunasan tidak mengubah status teknis.

## Bukti pengujian

[Peluncur Sprint 07](../Periksa-Sprint-07.bat) menjalankan [skenario U04](../tests/workshop-flows.cjs), pemeriksaan sintaks dan [regresi melalui Sprint 06](../Periksa-Sprint-06.bat). Uji memakai data sintetis dalam direktori sementara.

Peluncur selesai dengan kode 0. Seluruh 9 skenario Sprint 07 dan 11 uji migrasi lulus, beserta 4 transaksi target, 8 skenario stok, 14 skenario pembayaran, 19 uji alat dan 10 skenario laporan. Pada lima akun sintetis, p95 proses PHP lokal tercatat 367 ms untuk pencarian tiket, 339 ms untuk barang dan 235 ms untuk pembayaran.

| Kasus | Hasil pengujian |
|---|---|
| T25 · A11, A24 · R13 | Nomor lokal dan internasional menemukan kandidat yang sama. Perubahan ke nomor terpakai ditolak. Penggabungan tanpa konfirmasi atau oleh kasir ditolak. Dua tiket dengan SN sama muncul pada satu perangkat. |
| T26 · A09 · R09 | Chromium menolak foto rusak dan tanda tangan kosong. Muat ulang memulihkan draf tanpa PIN. Simulasi kehilangan respons lalu pengulangan menghasilkan satu pelanggan, satu tiket dan satu berkas tanda tangan. Nota lama tetap memuat syarat A setelah pengaturan diganti ke B. |
| T27 · A10 · R10 | Penolakan, keputusan basi, kenaikan jasa tanpa persetujuan dan part di luar rincian ditolak. Estimasi jasa Rp80.000 dan satu part Rp80.000 menunjukkan Rp160.000. |
| T28 · A10, A11 · R10 | Uji gagal lalu lulus menyimpan dua hasil. Kegagalan penulisan log membatalkan perubahan. Tiket terhapus tidak muncul di daftar aktif, foto dan kasir. Alur workshop berhasil diuji pada lebar 390 piksel. |

## Batas dan tindak lanjut

- Target skema v6 menambah empat tabel tanpa mengisi persetujuan historis. Ikuti [latihan pada salinan](Sprint-02.md#latihan-pada-salinan). Pastikan PHP memiliki GD dan PDO SQLite. Aplikasi demo memakai salinan terpisah. Database toko belum dimigrasikan.
- Tiket lama tanpa bukti memerlukan peninjauan sebelum transaksi lanjutan. Gunakan **Sedang Dicek** untuk mencatat estimasi dan keputusan sebenarnya. Riwayat tanpa SN dipisahkan per tiket. Nomor yang sama dapat dipakai anggota keluarga, sehingga penggabungan selalu memerlukan pemeriksaan identitas.
- Pemilik perlu menetapkan kebijakan foto, masa simpan draf dan bukti, dasar persetujuan jarak jauh, serta garansi. Konfirmasi kasir dan teknisi serta syarat rilis T24 masih terbuka. Lanjutkan [Sprint 08](Checklist-Implementasi-ServisKu.md#sprint-8-penyerahan-dan-pembelian) untuk bukti serah terima, klaim dan antarmuka PO.
