# Checklist teknis ServisKu

**Draf per 13 Desember 2026 · Acuan kode `12c6fba` · 48 tugas**

[Panduan operasional](Panduan-Operasional.md) · [Serah terima](../handout.md)

Gunakan dokumen ini untuk menyiapkan perubahan per tugas. Dokumen `implementation_plan.md` di akar proyek menjelaskan rancangan awal aplikasi. Checklist ini berfokus pada perbaikan pasca-audit. Perubahan lokal tercatat di [handout](../handout.md). Tinjauan manusia masih terbuka. [Bukti T29–T48](Sprint-08-12.md) dan [lembar keputusan](Panduan-Operasional.md) memisahkan hasil simulasi dari bukti kegiatan toko.

## Cara mengerjakan

1. Baca prasyarat tugas dan keputusan bisnis terkait. T01 sampai T04 dikerjakan lebih dulu. Uji pemulihan sebelum memindahkan data atau mengubah pelacakan berkas Git.
2. Kerjakan satu perubahan yang dapat ditinjau secara terpisah. Sertakan nomor tugas, nomor temuan A, kebutuhan R dan skenario uji U. Jalankan uji yang memperlihatkan masalah sebelum memperbaiki kode.
3. Gunakan basis sementara dan data sintetis. Pisahkan direktori sesi, lampiran dan cadangan selama pengujian. Gunakan tiruan gateway. Jangan masukkan data pelanggan, rahasia atau bukti asli ke Git.
4. Periksa skenario berhasil, gagal dan pengulangan. Untuk perubahan skema, buktikan instalasi bersih, pembaruan berulang dan pemulihan. Untuk mutasi, periksa transaksi serentak dan pembatalan di tengah simpan.
5. Centang hanya setelah peninjau memeriksa bukti. Simpan catatan versi, perintah pengujian, hasil aktual, contoh tersamarkan, keputusan dan prosedur pemulihan. Tulis alasan jika ada pengujian yang masih tertunda.

Setiap sprint berdurasi dua minggu dengan delapan hari tugas pengembang ditambah dua hari cadangan. Total rencana adalah 96 hari tugas dan 24 hari cadangan untuk satu pengembang. T36 memerlukan lima hari operasional pemantauan, termasuk tiga hari kerja pengembang yang disebar selama periode itu.

## Batas rilis

| Selesai sampai | Keputusan | Persyaratan |
|---|---|---|
| T08 | Siap mengembangkan transaksi | U01 lulus pada basis terpisah. Data toko aman dipulihkan. |
| T24 | Kandidat inti | Semua P0 tertutup. Uji keuangan, stok dan migrasi lulus. Belum untuk perluasan toko. |
| T35 | Izin uji terbatas | Pemilik menerima simulasi perpindahan, daftar saldo dan prosedur kembali. |
| T36 | Perluasan operasional | Lima hari operasional, tidak ada selisih tak terjelaskan atau mutasi ganda. Seluruh bukti tiket baru lengkap. |
| T44 | Keputusan otomasi | Kelompok uji gateway lulus dan pengiriman sesuai pilihan pelanggan. Otomasi memerlukan keputusan terpisah. |
| T48 | Serah kelola | Seluruh U01–U07 lulus dan bukti tersamarkan diserahkan. |

## Peta kebutuhan ke tugas

| PRD | Ruang kerja | Tugas |
|---|---|---|
| R01 | Instalasi dan migrasi berversi | T05, T08, T24 |
| R02 | Admin mengatur promo dan kasir mengevaluasinya | T09, T10, T11, T17, T24 |
| R03 | Catat setiap pembayaran dan DP dengan referensi transaksi, metode, petugas, waktu, bukti dan kunci permintaan unik. | T12, T17, T18, T23, T24, T34, T36 |
| R04 | Persediaan dan alokasi dipakai bersama oleh workshop, retail, bonus, PO dan penyesuaian | T13, T14, T15, T16, T17, T23, T24, T32, T36 |
| R05 | Kunci nota final | T19, T20, T23, T24 |
| R06 | Dashboard, laporan, margin, grafik bulanan dan CSV memakai aturan periode, kanal dan HPP yang sama | T10, T21, T22, T23, T24, T32, T36, T47 |
| R07 | Pisahkan data operasional dari paket kode | T01, T03, T06, T08, T24 |
| R08 | Cadangan otomatis dan manual menggunakan prosedur konsisten yang mencakup database, lampiran dan daftar pemeriksaan berkas. | T01, T02, T07, T08, T24, T35, T47 |
| R09 | Draf penerimaan dapat dilanjutkan | T26, T46 |
| R10 | Aturan transisi ada di server | T27, T28, T29, T36 |
| R11 | Serah terima dan klaim garansi mencatat identitas penerima, petugas, waktu, perangkat, SN, keluhan dan keputusan. | T29, T30 |
| R12 | Tampilkan rincian PO dari daftar dan setelah pembuatan | T31, T32 |
| R13 | Sediakan riwayat per perangkat dan pelanggan | T25 |
| R14 | Buka dan tutup giliran kasir, cetak struk retail, tampilkan riwayat DP, koreksi dan selisih per metode. | T33, T34, T36 |
| R15 | Kotak masuk memakai identitas percakapan dan nomor lengkap yang dinormalisasi | T38, T39, T40, T44 |
| R16 | Simpan antrean dan status kirim secara persisten | T41, T42, T43, T44 |
| R17 | Otomatiskan uji migrasi, transaksi, stok, akses dan pemulihan | T04, T08, T16, T24, T35, T37, T44, T47, T48 |
| R18 | Sediakan CSS, ikon, font dan skrip penting secara lokal | T45, T46, T47, T48 |

## Sprint 1 Pemulihan awal dan perlindungan data

Lihat [inventaris awal dan prosedur T01](Sprint-01.md) untuk menjalankan pemeriksaan hanya baca, mencocokkan jadwal dan menilai kesiapan T02.

Ikuti [prosedur T02](T02-Pemulihan.md) untuk menguji cadangan dan pemulihan di lokasi terpisah. Verifikasi teknis perlu dilengkapi pemeriksaan saldo, lampiran dan cetak sebelum T02 ditutup.

[Panduan T03 dan T04](T03-T04-Paket-dan-Pengujian.md) menjelaskan pembentukan paket kode, pengujian transaksi sintetis serta perbedaan mode baseline dan target. Jalankan `Periksa-Sprint-01.bat` untuk memeriksa alat dan transaksi tanpa memulai backup toko.

**Minggu 1–2 · Peninjau pemilik · U01**

Satu salinan terpisah dapat dibuka dan seluruh uji memakai data fiktif.

Titik awal pemeriksaan kode meliputi `includes/config.php`, `cron/backup-db.php`, `api/backup.php`, `includes/helpers.php`.

- [ ] **T01 · Petakan instalasi dan risiko** (1 hari)
  - Prasyarat — Awal
  - Cakupan — A08 A20 · R07 R08
  - Kriteria selesai — Catat versi, lokasi data, ukuran lampiran, zona mesin, jadwal dan penanggung jawab. Buat daftar proses yang dapat menulis ke database.

- [ ] **T02 · Latih pemulihan awal** (2 hari)
  - Prasyarat — T01
  - Cakupan — A20 · R08
  - Kriteria selesai — Ambil salinan konsisten database beserta lampiran saat penulisan dijeda. Pulihkan terpisah, cocokkan jumlah tiket, lampiran dan cetak satu nota sebelum perubahan apa pun.

- [ ] **T03 · Pisahkan data dari distribusi** (2 hari)
  - Prasyarat — T02
  - Cakupan — A08 · R07
  - Kriteria selesai — Tetapkan direktori data di luar paket kode, aturan pengabaian dan pemeriksaan isi paket. Lindungi instalasi lama saat pembaruan. Dokumentasikan salinan terdahulu untuk ditinjau pemilik.

- [ ] **T04 · Bangun pengujian inti** (3 hari)
  - Prasyarat — T02
  - Cakupan — A01 A03 A04 A05 A22 · R17
  - Kriteria selesai — Siapkan basis kosong, versi lama tersamarkan dan data sintetis. Reproduksi empat kegagalan awal. Blokir pengujian ke basis toko dan kiriman WhatsApp nyata.

## Sprint 2 Migrasi dan kontrol akses

Lihat [panduan T05 dan T06](Sprint-02.md) untuk pengujian skema serta sesi. Jalankan `Periksa-Sprint-02.bat` untuk pemeriksaan terisolasi. Migrasi database toko tidak termasuk dalam peluncur.

[Panduan T07 dan T08](T07-T08-Cadangan-dan-Verifikasi.md) memuat konfigurasi lokasi privat, pemeriksaan set, latihan pemulihan dan bukti keputusan. Mode lengkap memerlukan konfigurasi eksplisit pada PHP web dan penjadwal.

**Minggu 3–4 · Peninjau pemilik · U01**

Instalasi dan pembaruan berulang aman. Cadangan yang rusak ditolak sebelum menyentuh data aktif.

Titik awal pemeriksaan kode meliputi `includes/db.php`, `database/migration_promotions.sql`, `includes/auth.php`, `api/users.php`, `api/backup.php`, `cron/backup-db.php`.

- [ ] **T05 · Versikan migrasi** (2 hari)
  - Prasyarat — T03, T04
  - Cakupan — A01 · R01
  - Kriteria selesai — Catat versi dan hasil migrasi. Lengkapi tabel promo, promo_id dan is_promo_item pada kedua kanal. Uji instalasi kosong, sebagian termigrasi, dua kali pembaruan dan kegagalan di tengah.

- [ ] **T06 · Periksa hak dan sesi** (2 hari)
  - Prasyarat — T03, T04
  - Cakupan — A08 A21 · R07
  - Kriteria selesai — Periksa hak di server, sinkronkan sesi saat perubahan sandi dan peran. Gunakan daftar kolom audit yang diperbolehkan. Uji akses lampiran dan reset sandi tiga peran.

- [ ] **T07 · Satukan pencadangan** (3 hari)
  - Prasyarat — T02, T05
  - Cakupan — A20 · R08
  - Kriteria selesai — Satukan cadangan manual dan harian, manifest, checksum, versi skema, retensi dan salinan terpisah. Uji basis sibuk, bukti hilang, media penuh dan pemulihan pra-penggantian.

- [ ] **T08 · Buktikan kesiapan dasar** (1 hari)
  - Prasyarat — T05, T06, T07
  - Cakupan — A01 A20 A22 · R01 R07 R08 R17
  - Kriteria selesai — Jalankan U01 dan transaksi sederhana tanpa promo di kedua kanal. Simpan bukti pemulihan, durasi dan hasil pemeriksaan tiga peran. Tahan migrasi aktif jika ada kegagalan.

## Sprint 3 Harga dan promo bersama

Perubahan kode dan skenario uji tercantum di [Sprint 03](Sprint-03.md). Uji PHP, SQLite, promo dan transaksi A01, A03, A04 lulus pada data sintetis. Kesesuaian nota cetak dan laporan masih perlu ditinjau.

**Minggu 5–6 · Peninjau kasir · U02**

Pratinjau servis dan retail menghasilkan angka yang sama dengan perhitungan server.

Titik awal pemeriksaan kode meliputi `pengaturan-promo.php`, `api/promotions.php`, `api/kasir.php`, `api/sales.php`, `assets/js/kasir.js`, `assets/js/kasir-retail.js`, `cetak-nota.php`.

- [ ] **T09 · Pulihkan pengaturan promo** (1 hari)
  - Prasyarat — T08
  - Cakupan — A02 · R02
  - Kriteria selesai — Gunakan pemeriksaan peran yang tersedia dan kolom barang yang valid. Admin mengatur promo, kasir hanya mengevaluasi. Uji halaman dan API untuk tiga peran.

- [ ] **T10 · Satukan aturan harga** (3 hari)
  - Prasyarat — T09
  - Cakupan — A03 A07 · R02 R06
  - Kriteria selesai — Buat kalkulasi rupiah bersama untuk harga historis, diskon, prioritas promo, pajak, batas nol dan biaya bonus. Uji ambang, akhir masa berlaku dan pembulatan.

- [ ] **T11 · Selaraskan dua kasir** (2 hari)
  - Prasyarat — T10
  - Cakupan — A03 · R02
  - Kriteria selesai — Tampilkan rincian dan hasil hitung yang sama pada dua kasir serta nota. Pratinjau tidak mengubah data. Hadiah habis memerlukan pilihan ulang dan persetujuan.

- [ ] **T12 · Rancang jurnal pembayaran** (2 hari)
  - Prasyarat — T05, T10
  - Cakupan — A04 A15 · R03
  - Kriteria selesai — Tambahkan referensi sumber, nominal diserahkan, diterima, kembalian, metode, bukti per cicilan, petugas, waktu dan ID permintaan unik. Catat relasi ke data lama tanpa mengubah nilai asal.

## Sprint 4 Reservasi dan nomor seri

[Bukti uji T13–T16](Sprint-04.md) tersedia untuk peninjau. Pada 12 Desember 2026, A05 dan delapan skenario stok lulus, termasuk dua proses kasir, pelepasan SN, pemasangan, karantina, rekonstruksi mutasi serta pemulihan v3. Kotak tugas menunggu peninjauan teknisi. Retur dan PO bertahap tetap bagian dari U03.

**Minggu 7–8 · Peninjau teknisi · U03**

Satu unit hanya tersedia untuk satu transaksi. Pembatalan mengembalikan alokasi yang benar.

Titik awal pemeriksaan kode meliputi `api/inventory.php`, `api/service-details.php`, `api/kasir.php`, `api/sales.php`, `api/purchase-orders.php`, `inventory.php`, `assets/js/workshop.js`.

- [ ] **T13 · Tetapkan saldo persediaan** (2 hari)
  - Prasyarat — T08
  - Cakupan — A05 A13 · R04
  - Kriteria selesai — Pisahkan stok layak, dipesan, terpasang dan karantina. Rekonstruksi saldo awal dari mutasi. Catat anomali stok lama tanpa otomatis mengubahnya.

- [ ] **T14 · Pusatkan reservasi** (2 hari)
  - Prasyarat — T13
  - Cakupan — A05 · R04
  - Kriteria selesai — Seluruh kanal memeriksa stok bebas pada saat simpan. Pisahkan reservasi dari pemasangan. Penyesuaian tidak boleh memakai stok yang sedang dipesan.

- [ ] **T15 · Lacak SN per unit** (2 hari)
  - Prasyarat — T13, T14
  - Cakupan — A06 A13 · R04
  - Kriteria selesai — Validasi SN unik per barang, jumlah SN dan status pada stok masuk, servis, retail serta bonus. Unit lama dengan SN bermasalah masuk daftar pemeriksaan.

- [ ] **T16 · Uji perebutan dan pelepasan** (2 hari)
  - Prasyarat — T14, T15
  - Cakupan — A05 A06 A22 · R04 R17
  - Kriteria selesai — Jalankan dua transaksi serentak untuk stok terakhir. Satu berhasil. Batalkan reservasi dan pastikan stok serta SN dapat digunakan sekali lagi.

## Sprint 5 Pembayaran dan koreksi

[Bukti T17–T20](Sprint-05.md) tersedia per 13 Desember 2026. Empat belas skenario pembayaran dan koreksi lulus pada data sintetis. Uji Chromium mencakup hilangnya respons setelah simpan, bukti nontunai dan persetujuan admin lain. Pemulihan v4 dengan retur menghasilkan selisih Rp0. Kotak tugas menunggu peninjauan kasir dan pemilik.

**Minggu 9–10 · Peninjau kasir dan pemilik · U02 U03**

Kembalian tepat, klik ganda aman, nota final terkunci dan koreksi dapat ditelusuri.

Titik awal pemeriksaan kode meliputi `api/kasir.php`, `api/sales.php`, `api/finance.php`, `api/services.php`, `api/service-details.php`, `cetak-nota.php`, `assets/js/kasir.js`, `assets/js/kasir-retail.js`.

- [ ] **T17 · Simpan transaksi secara utuh** (3 hari)
  - Prasyarat — T11, T12, T16
  - Cakupan — A03 A04 A05 · R02 R03 R04
  - Kriteria selesai — Baca ulang versi dan saldo, lalu simpan rincian, promo, mutasi, pembayaran, jurnal dan audit bersama. Kegagalan membatalkan semua. Cetak dan pesan berjalan sesudah penyimpanan.

- [ ] **T18 · Tangani DP dan pengulangan** (2 hari)
  - Prasyarat — T17
  - Cakupan — A04 A15 · R03
  - Kriteria selesai — Pisahkan penerimaan bersih dari uang diserahkan. Bekukan harga setelah DP. Simulasikan klik ganda, putus sesudah simpan, bukti gagal dan jumlah nontunai berlebih.

- [ ] **T19 · Kunci nota dan pembatalan** (1 hari)
  - Prasyarat — T17, T18
  - Cakupan — A06 A15 · R05
  - Kriteria selesai — Tolak perubahan langsung atas nota final. Pelepasan reservasi tetap terlacak. Bila ada dana atau part terpasang, minta penyelesaian sebelum menutup tiket.

- [ ] **T20 · Proses retur dan dana kembali** (2 hari)
  - Prasyarat — T19
  - Cakupan — A06 A15 · R05
  - Kriteria selesai — Buat koreksi dengan nota asal, alasan, persetujuan dan disposisi barang. Uji retur sebagian, pengembalian DP, karantina dan permintaan berulang tanpa mutasi kedua.

## Sprint 6 Laporan dan kelulusan inti

**Minggu 11–12 · Peninjau pemilik dan pengelola pembukuan · U01 U02 U03 U07**

Kandidat inti dapat diuji di lingkungan terpisah. Seluruh penghambat inti harus ditutup dengan bukti.

[Bukti pengujian lokal T21–T24](Sprint-06.md) tersedia untuk peninjau. Kelulusan toko masih menunggu keputusan pemilik, pemeriksaan data lama pada salinan dan pengujian perangkat.

Titik awal pemeriksaan kode meliputi `index.php`, `laporan.php`, `api/laporan.php`, `api/export.php`, `api/purchase-orders.php`, `includes/config.php`.

- [ ] **T21 · Samakan periode dan HPP** (2 hari)
  - Prasyarat — T20
  - Cakupan — A07 A23 · R06
  - Kriteria selesai — Gunakan zona toko, waktu baru dalam UTC dan batas periode lokal. Pisahkan penerimaan persediaan, pembayaran pemasok dan beban. Simpan HPP per unit dan biaya hadiah sekali.

- [ ] **T22 · Gunakan sumber laporan bersama** (3 hari)
  - Prasyarat — T21
  - Cakupan — A07 A04 · R06
  - Kriteria selesai — Samakan dashboard, rincian, margin, grafik dan ekspor per metode serta kanal. Sertakan bulan tanpa servis. Sediakan penelusuran sampai pembayaran dan mutasi.

- [ ] **T23 · Rekonsiliasi data lama** (2 hari)
  - Prasyarat — T22
  - Cakupan — A03 A04 A06 A07 · R03 R04 R05 R06
  - Kriteria selesai — Buat laporan selisih pada salinan. Pisahkan nota berlebih, bonus tertagih, SN tertahan dan PO terhitung dua kali. Setiap koreksi memerlukan bukti dan keputusan pemilik.

- [ ] **T24 · Uji calon rilis inti** (1 hari)
  - Prasyarat — T08, T16, T20, T23
  - Cakupan — A01 A02 A03 A04 A05 A06 A07 A08 A22 · R01 R02 R03 R04 R05 R06 R07 R08 R17
  - Kriteria selesai — Jalankan ulang U01, bagian inti U02, U03 dan U07. Tidak ada selisih tak terjelaskan, duplikasi atau P0 terbuka. Catat kasus yang menunggu antarmuka giliran dan PO.

## Sprint 7 Penerimaan dan workshop

**Minggu 13–14 · Peninjau kasir dan teknisi · U04**

Draf bisa dilanjutkan dan setiap perubahan biaya serta hasil pemeriksaan dapat dibuktikan.

[Bukti lokal T25–T28 dan perbandingan GitHub](Sprint-07.md) tersedia untuk ditinjau kasir dan teknisi. Pengujian toko dan persetujuan T24 tetap terbuka.

Titik awal pemeriksaan kode meliputi `api/customers.php`, `api/services.php`, `api/signature.php`, `api/service-photos.php`, `assets/js/service-form.js`, `assets/js/workshop.js`, `workshop.php`, `index.php`, `cetak-nota.php`.

- [ ] **T25 · Rapikan pelanggan dan perangkat** (2 hari)
  - Prasyarat — T24
  - Cakupan — A11 A24 · R13
  - Kriteria selesai — Normalisasi nomor, tampilkan kandidat duplikat dan riwayat per perangkat. Gabung hanya setelah konfirmasi. Terapkan filter tiket terhapus pada semua daftar, hitungan dan pengingat.

- [ ] **T26 · Amankan penerimaan** (2 hari)
  - Prasyarat — T25
  - Cakupan — A09 · R09
  - Kriteria selesai — Draf bertahan saat unggah gagal. Validasi bukti, persetujuan dan tanda tangan di server. Gunakan identitas berkas unik dan versi syarat yang sama pada cetak ulang.

- [ ] **T27 · Catat persetujuan estimasi** (2 hari)
  - Prasyarat — T26
  - Cakupan — A10 · R10
  - Kriteria selesai — Simpan versi jasa, part, jadwal, keputusan, kanal dan bukti. Tolak pengerjaan berbiaya tanpa persetujuan. Kenaikan biaya memerlukan persetujuan baru.

- [ ] **T28 · Atur status dan pemeriksaan akhir** (2 hari)
  - Prasyarat — T27
  - Cakupan — A10 A11 · R10
  - Kriteria selesai — Terapkan transisi di server. Hasil gagal kembali ke pengerjaan. Pisahkan status teknis dari pembayaran. Hitung usia belum diambil sejak siap dan uji tiket terhapus.

## Sprint 8 Penyerahan dan pembelian

**Minggu 15–16 · Peninjau teknisi dan pemilik · U03 U05**

Penyerahan dan klaim memiliki bukti. PO hanya ditutup lewat penerimaan yang sesuai.

Titik awal pemeriksaan kode meliputi `garansi.php`, `api/services.php`, `includes/helpers.php`, `supplier.php`, `api/purchase-orders.php`, `api/inventory.php`, `api/finance.php`.

- [ ] **T29 · Buktikan serah terima** (2 hari)
  - Prasyarat — T28
  - Cakupan — A10 · R10 R11
  - Kriteria selesai — Tolak penyerahan belum lunas kecuali tagihan nol yang sah. Catat waktu, petugas, penerima, izin wakil dan kelengkapan. Mulai masa garansi menurut kebijakan aktif.

- [ ] **T30 · Kelola klaim** (2 hari)
  - Prasyarat — T29
  - Cakupan — A12 · R11
  - Kriteria selesai — Hubungkan tiket asal, SN awal dan pengganti, biaya dan keputusan. Uji hari terakhir, sehari setelahnya dan SN berbeda. Jangan mengubah ketentuan lama.

- [ ] **T31 · Lengkapi rincian PO** (2 hari)
  - Prasyarat — T24
  - Cakupan — A14 · R12
  - Kriteria selesai — Buka rincian dari daftar atau sesudah pembuatan. Isi pemasok, baris barang, jumlah, biaya dan ongkir. Terapkan persetujuan sebelum menerima dan larang perubahan manual ke status diterima.

- [ ] **T32 · Terima barang bertahap** (2 hari)
  - Prasyarat — T31, T15, T21
  - Cakupan — A07 A13 A14 · R04 R06 R12
  - Kriteria selesai — Terima 4 lalu 6 dari pesanan 10. Simpan SN dan bukti per pengiriman, ongkir sekali, biaya per batch dan kewajiban pemasok. Uji kiriman lebih, pengulangan dan barang rusak.

## Sprint 9 Tutup kas dan uji toko

**Minggu 17–18 · Peninjau pemilik dan kasir · U01 U02 U03 U04 U05 U07**

Satu kasir dan satu teknisi menjalankan lima hari operasional yang dapat direkonsiliasi.

Titik awal pemeriksaan kode meliputi `kasir.php`, `kasir-retail.php`, `api/kasir.php`, `api/sales.php`, `api/finance.php`, `laporan.php`, `cetak-nota.php`.

- [ ] **T33 · Buka dan tutup giliran** (2 hari)
  - Prasyarat — T22, T24
  - Cakupan — A04 A15 · R14
  - Kriteria selesai — Catat saldo awal, penerimaan, pengeluaran, retur dan saldo fisik. Pisahkan tunai, transfer, QRIS dan kartu. Selisih memerlukan alasan dan tinjauan pemilik.

- [ ] **T34 · Terbitkan struk retail** (1 hari)
  - Prasyarat — T33
  - Cakupan — A15 · R03 R14
  - Kriteria selesai — Sertakan metode, DP, sisa, kembalian, koreksi dan SN. Cetak ulang berlabel salinan dan tidak mengubah stok atau jurnal.

- [ ] **T35 · Latih perpindahan versi** (2 hari)
  - Prasyarat — T30, T32, T34
  - Cakupan — A20 A22 A23 · R08 R17
  - Kriteria selesai — Uji ulang instalasi, kas, stok, PO, layanan dan beban lokal. Latih petugas serta prosedur kembali. Pemilik menyetujui hasil simulasi sebelum perpindahan terbatas.

- [ ] **T36 · Jalankan uji toko terbatas** (3 hari)
  - Prasyarat — T35
  - Cakupan — A04 A05 A07 A10 · R03 R04 R06 R10 R14
  - Kriteria selesai — Alokasikan tiga hari kerja pengembang yang tersebar dalam lima hari operasional. Cocokkan setiap giliran, bukti dan stok. Pemilik menilai hasil sebelum memperluas pemakaian.

## Sprint 10 Kotak masuk WhatsApp

**Minggu 19–20 · Peninjau admin dan kasir · U06**

Riwayat pesan benar per kontak dan setiap kelompok uji gateway dapat dimuat.

Titik awal pemeriksaan kode meliputi `api/wa-webhook.php`, `api/wa-chats.php`, `api/wa-messages.php`, `api/wa-send.php`, `assets/js/whatsapp-inbox.js`, `wa-gateway/package.json`.

- [ ] **T37 · Pulihkan pengujian gateway** (2 hari)
  - Prasyarat — T24
  - Cakupan — A22 · R17
  - Kriteria selesai — Selaraskan tiruan layanan dan konfigurasi modul dengan Baileys. Jalankan ulang sembilan kelompok termasuk empat yang sebelumnya gagal dimuat. Gunakan data fiktif.

- [ ] **T38 · Bedakan pengirim dan pelaku** (2 hari)
  - Prasyarat — T25, T37
  - Cakupan — A16 A17 · R15
  - Kriteria selesai — Pisahkan identitas percakapan, nomor lengkap, pelanggan opsional dan pelaku sistem. Nomor belum terdaftar dapat diterima tanpa referensi semu.

- [ ] **T39 · Benahi urutan percakapan** (2 hari)
  - Prasyarat — T38
  - Cakupan — A16 · R15
  - Kriteria selesai — Ambil 50 pesan terbaru dengan urutan stabil dan muat pesan sebelumnya saat diminta. Dua nomor berakhiran sama tetap terpisah termasuk hitungan belum dibaca.

- [ ] **T40 · Cegah pencatatan ganda** (2 hari)
  - Prasyarat — T38, T39
  - Cakupan — A16 A17 · R15
  - Kriteria selesai — Identifikasi pesan masuk dengan ID penyedia. Uji pengiriman ulang peristiwa, waktu identik, kontak baru dan media gagal. Dari 60 pesan tampil 11–60 lalu 1–10.

## Sprint 11 Antrean dan pengingat

**Minggu 21–22 · Peninjau admin dan pemilik · U06**

Pesan tertunda bertahan setelah mulai ulang. Persetujuan pelanggan menentukan pengingat.

Titik awal pemeriksaan kode meliputi `includes/wa-helper.php`, `includes/wa-gateway-client.php`, `api/wa-send.php`, `api/wa-send-status.php`, `api/wa-comm-logs.php`, `cron/maintenance-reminder.php`, `wa-gateway/src/utils/queue.js`.

- [ ] **T41 · Simpan antrean secara persisten** (3 hari)
  - Prasyarat — T40
  - Cakupan — A18 · R16
  - Kriteria selesai — Simpan ID lokal, referensi tujuan, status dan percobaan di penyimpanan persisten. Dua pekerja tidak boleh mengirim perintah yang sama. Uji mulai ulang di tengah proses.

- [ ] **T42 · Selaraskan hasil pengiriman** (2 hari)
  - Prasyarat — T41
  - Cakupan — A18 · R16
  - Kriteria selesai — Bedakan antre, dikirim, diterima, gagal dan belum terkonfirmasi. Batasi percobaan ulang. Kiriman manual menutup antrean terkait setelah dikonfirmasi petugas.

- [ ] **T43 · Jadwalkan per perangkat** (2 hari)
  - Prasyarat — T29, T41
  - Cakupan — A19 · R16
  - Kriteria selesai — Gunakan pengambilan terakhir per perangkat dan pilihan menerima pengingat. Uji servis baru pada satu dari dua perangkat, pilihan berhenti dan dua eksekusi jadwal.

- [ ] **T44 · Uji dan putuskan aktivasi** (1 hari)
  - Prasyarat — T36, T37, T42, T43
  - Cakupan — A16 A17 A18 A19 A22 · R15 R16 R17
  - Kriteria selesai — Jalankan U06 termasuk gangguan koneksi. Admin menguji pilihan manual. Tahan pengiriman otomatis sampai semua kelompok lulus dan pemilik menyetujui aktivasi.

## Sprint 12 Kemandirian lokal dan serah kelola

**Minggu 23–24 · Peninjau pemilik dan petugas toko · U01 U02 U03 U04 U05 U06 U07**

Operasi utama berjalan tanpa internet selama server lokal tersedia. Tim mampu memulihkan dan merawat sistem.

Titik awal pemeriksaan kode meliputi `templates/header.php`, `templates/footer.php`, `assets/js/app.js`, `index.php`, `input-servis.php`, `kasir.php`, `kasir-retail.php`, `cetak-nota.php`, `pengaturan.php`.

- [ ] **T45 · Sediakan aset lokal** (2 hari)
  - Prasyarat — T36
  - Cakupan — A25 · R18
  - Kriteria selesai — Sajikan CSS, ikon, font dan skrip penting secara lokal. Uji dari cache kosong dengan internet diputus dan jaringan lokal tetap hidup.

- [ ] **T46 · Uji perangkat dan aksesibilitas** (2 hari)
  - Prasyarat — T45
  - Cakupan — A09 A25 · R09 R18
  - Kriteria selesai — Periksa layar 360, 768 dan 1366 piksel, kamera, fokus keyboard, status berbasis teks dan nota A4 panjang. Catat masalah pada perangkat toko.

- [ ] **T47 · Uji beban dan kesehatan** (2 hari)
  - Prasyarat — T44, T46
  - Cakupan — A20 A22 A23 A25 · R06 R08 R17 R18
  - Kriteria selesai — Ulangi simulasi lima pengguna, akhir bulan dan pemulihan. Tampilkan cadangan terakhir, kegagalan terjadwal, konflik stok dan antrean tanpa data pribadi.

- [ ] **T48 · Serahkan pengelolaan** (2 hari)
  - Prasyarat — T47
  - Cakupan — A22 · R17 R18
  - Kriteria selesai — Jalankan U01–U07, serahkan panduan per peran, bukti tersamarkan, catatan versi dan rencana dukungan. Pemilik menandatangani keputusan serta daftar pekerjaan lanjutan.

## Bukti pengujian per kelompok

| Kelompok | Waktu pemeriksaan | Bukti yang harus tersedia |
|---|---|---|
| U01 · Instalasi, akses dan pemulihan | Sprint 2, 6, 9, 12 | Catatan instalasi kosong, pembaruan dua kali, galat tengah migrasi, sesi tiga peran dan pemulihan. Lampiran hilang harus ditolak. Pemulihan maksimal 60 menit dan usia cadangan valid maksimal 24 jam. |
| U02 · Kas dan promo | Sprint 3, 5, 6, 9, 12 | Seluruh contoh keuangan, promo kedaluwarsa, diskon manual, klik ganda, putus sesudah simpan, tagihan nol, DP dan cetak ulang. Lengkapi uji giliran pada sprint 9. |
| U03 · Stok dan pembelian | Sprint 4–6, 8, 9, 12 | Catatan per SN, dua kasir berebut stok, batal, retur parsial, penerimaan PO 4 dan 6, bukti bahwa pengulangan tidak menambah stok. |
| U04 · Penerimaan dan estimasi | Sprint 7, 9, 12 | Draf pulih setelah gagal unggah, versi syarat lama tetap tercetak, penolakan biaya, pemeriksaan ulang dan daftar aktif yang benar. |
| U05 · Penyerahan dan klaim | Sprint 8, 9, 12 | Penyerahan belum lunas ditolak, bukti wakil tercatat, SN berbeda ditinjau dan batas tanggal garansi tepat. |
| U06 · WhatsApp | Sprint 10–12 | Semua kelompok uji dimuat dan lulus. Percakapan berbeda tidak tercampur, pengingat tidak ganda, antrean pulih, kiriman tak pasti tidak otomatis diulang. |
| U07 · Kinerja dan perangkat | Sprint 6, 9, 12 | Uji akhir bulan pukul 23.59 dan 00.01, bulan khusus retail dan bulan khusus biaya. Dengan lima pengguna, 10.000 tiket dan 5.000 SKU sintetis, target persentil ke-95 pencarian maksimal 2 detik dan pembayaran lokal 3 detik, di luar unggah, cetak dan layanan luar. Sprint 12 melengkapi uji tanpa internet. |

## Contoh pembanding untuk data sintetis

Gunakan data fiktif dengan pajak nol untuk contoh berikut. Semua hasil adalah target penerimaan. Cocokkan layar, nota, pembayaran, mutasi stok, jurnal dan ekspor yang relevan. Untuk angka kas, jumlahkan selisih absolut per transaksi agar kelebihan dan kekurangan tidak saling menutupi.

| Contoh | Hasil wajib |
|---|---|
| Tagihan Rp80.000, tunai Rp100.000 | Penerimaan Rp80.000 dan kembalian Rp20.000 di servis maupun retail. Pengulangan permintaan tidak menciptakan pembayaran kedua. |
| Jasa Rp80.000, bonus bernilai Rp25.000 dan harga pokok Rp12.000 | Tagihan Rp80.000, lunas, biaya Rp12.000 dan laba kotor Rp68.000. Stok hadiah keluar sekali. |
| Tagihan Rp300.000, DP Rp100.000 lalu tunai Rp250.000 bulan berikutnya | Kas masuk masing-masing Rp100.000 dan Rp200.000, kembali Rp50.000. Penjualan lunas Rp300.000 hanya pada bulan kedua menurut kebijakan usulan. |
| Stok satu unit dipesan teknisi lalu diminta kasir retail | Retail ditolak sebelum menerima uang. Pemasangan dan pelunasan servis tidak menggandakan mutasi. Setelah pembatalan reservasi yang belum dipasang, stok bebas kembali satu. |
| Dua barang seharga Rp100.000 per unit dengan biaya Rp60.000 per unit, satu dikembalikan layak jual | Dana kembali Rp100.000, stok bertambah satu, harga pokok dibalik Rp60.000. Laba kotor tersisa Rp40.000. |
| Servis Rp300.000, retail Rp200.000 dengan diskon Rp20.000, HPP Rp100.000 dan Rp110.000, beban Rp50.000 | Penjualan Rp480.000, total harga pokok penjualan atau HPP Rp210.000 dan hasil usaha Rp220.000. Pembelian stok belum terjual Rp70.000 tidak mengurangi hasil ini. |
| Saldo awal Rp200.000, tunai bersih Rp500.000, QRIS Rp150.000, pengeluaran tunai Rp80.000 dan pengembalian tunai Rp20.000 | Harapan kas fisik Rp600.000. Bila terhitung Rp595.000, tandai kekurangan Rp5.000 dan minta alasan. QRIS diperiksa terpisah. |

## Format catatan penyelesaian

| Kolom | Isi |
|---|---|
| Tugas dan versi | Nomor T, A, R, U serta revisi kode yang diuji |
| Kondisi awal | Versi skema, peran, stok dan nominal awal |
| Pengujian | Langkah, perintah, keluaran yang diharapkan dan aktual, kasus negatif serta pengulangan |
| Rekonsiliasi | Selisih nominal, jumlah pergerakan stok dan perubahan status |
| Pemulihan | Langkah membatalkan rilis beserta hasil latihan |
| Persetujuan | Nama peninjau, tanggal, bukti tersamarkan dan sisa risiko |
