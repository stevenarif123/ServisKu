# Riset UX ServisKu

**13 Desember 2026 · Satu bengkel elektronik · Usulan untuk diuji**

[Prototipe interaktif](UX-ServisKu.html) · [Contoh loket](ux/antrean-loket.png) · [Contoh pemilik](ux/tinjauan-pemilik.png) · [Hasil pemeriksaan 36 tampilan](ux/Pemeriksaan-UX.csv)

## Keputusan yang disarankan

Begitu masuk, petugas melihat pekerjaan yang bisa ditindaklanjuti. Kasir mendapat antrean loket dengan sisa tagihan dan tindakan berikutnya. Teknisi mendapat daftar unit yang ditugaskan kepadanya. Pemilik mendapat daftar keputusan, dimulai dari selisih yang belum ditinjau. Grafik dan laporan tetap tersedia melalui menu Laporan.

Pakai **daftar dan rincian berdampingan** di komputer. Di ponsel, buka rincian satu per satu dan kembalikan petugas ke posisi semula setelah selesai. Pertahankan papan Workshop sebagai pilihan untuk membagi pekerjaan dan melihat beban tiap tahap di layar lebar. Simpan pilihan tampilan pengguna.

Ukuran keberhasilan terpenting dalam PRD ServisKu adalah median penerimaan pelanggan lama maksimal **4 menit** setelah adaptasi. Waktu itu dihitung dari mulai mengisi sampai tiket benar-benar terbit. Satu tiket, setiap rupiah dan setiap nomor seri tetap harus bisa ditelusuri. Belum ada pengukuran waktu petugas toko untuk rancangan baru ini.

| Workshop sekarang, 360 px | Usulan untuk teknisi, 360 px |
|---|---|
| ![Papan Workshop pada simulasi satu tiket](ux/workshop-saat-ini.png) | ![Daftar tugas pada simulasi tiga tiket](ux/tugas-teknisi.png) |

Kedua gambar memakai data fiktif berbeda untuk menunjukkan susunan informasi. Jumlah tiket yang tampak di gambar tidak mengukur produktivitas.

## Apa yang dilakukan aplikasi lain

Perbandingan ini memakai dokumentasi resmi. Produk bengkel memberi contoh alur perbaikan, produk kasir memberi contoh alur uang dan transaksi. Tingkat keberhasilan di ServisKu masih perlu diuji oleh petugas.

| Acuan | Cara kerja yang diamati | Penerapan di ServisKu | Batas pemakaian |
|---|---|---|---|
| [RepairDesk · kondisi unit](https://help.repairdesk.co/portal/en/kb/articles/how-to-make-it-compulsory-to-add-pre-post-repair-device-conditions) dan [pencarian tiket](https://help.repairdesk.co/portal/en/kb/articles/can-i-search-any-specific-ticket) | Pemeriksaan kondisi dapat diwajibkan pada tahap yang relevan. Tiket dapat disaring menurut petugas. | Tampilkan bukti kondisi awal dan hasil uji akhir pada tiket yang sama. Tunjukkan kekurangan spesifik seperti “Foto sisi belakang belum tersimpan” dan tautan ke isian. | Wajib atau opsional harus mengikuti kebijakan toko. Hindari meminta foto ulang jika bukti sudah sah. |
| [Orderry · aplikasi seluler](https://help.orderry.com/en/articles/9130458-features-of-the-orderry-mobile-app) dan [papan perbaikan](https://help.orderry.com/en/articles/9745513-the-work-orders-board-view) | Ponsel mendukung filter status, tenggat, teknisi dan pencarian lewat QR. Papan memisahkan pesanan menurut status. | Teknisi langsung melihat “Tugas saya”, target dan kendala. Buka tiket dari nomor atau QR. Admin tetap bisa memilih papan. | QR bergantung kamera. Nomor tiket tetap bisa diketik. Filter peran mengikuti izin server. |
| [Odoo Repairs · suku cadang](https://www.odoo.com/documentation/master/applications/inventory_and_mrp/repairs/repair_orders.html) | Kebutuhan dan pemakaian aktual ditampilkan terpisah. Ada peringatan ketika konsumsi berbeda, serta kolom seri untuk produk terlacak. | Tampilkan “Dibutuhkan”, “Dipesan untuk tiket”, “Dipasang” dan SN secara terpisah. Buka riwayat perubahan dari baris komponen. | Selisih tidak boleh mengubah biaya yang disetujui secara diam-diam. Perubahan nilai mengikuti revisi estimasi. |
| [Shopify POS · smart grid](https://help.shopify.com/en/manual/sell-in-person/getting-started/smart-grid) | Halaman awal menyediakan pintasan yang bisa disusun untuk pekerjaan kasir. | Mulai dengan tiga tindakan yang konsisten untuk kasir, yaitu menerima servis, mencari tiket dan membuka penjualan eceran. | Tunda penyunting susunan pintasan sampai frekuensi pemakaian di satu toko diketahui. |
| [Square · sesi laci kas](https://squareup.com/help/us/en/article/8344-start-and-end-a-cash-drawer-session) | Modal, penjualan, pengembalian, kas masuk dan keluar menjelaskan saldo yang diharapkan. | Beri rincian pembentuk saldo dan tautan transaksi asal pada setiap selisih. Tampilkan status giliran di loket sebelum petugas menagih. | Pertahankan aturan satu laci bersama. Pisahkan bukti QRIS, transfer dan kartu dari uang fisik. |
| [Kasir Pintar · alur shift](https://help.kasirpintar.co.id/knowledge-base/cara-menggunakan-fitur-shift-kasir-pintar-pos/) dan [akhir shift desktop](https://help.kasirpintar.co.id/knowledge-base/cara-mengakhiri-shift-kasir-pintar-desktop/) | Petugas mencatat uang aktual dan membandingkannya dengan hasil sistem. | Gunakan istilah “Saldo sistem”, “Hasil hitung” dan “Selisih”. Sediakan alasan dan tindakan pemilik di giliran yang sama. | Jangan otomatis menyalin saldo sistem ke hasil hitung. Dua selisih yang saling menutup tetap dilaporkan. |

## Temuan yang menentukan prioritas

Pengamatan dilakukan pada paket kode setelah Sprint 13 melalui akun sintetis dengan PHP dan SQLite di direktori sementara. Chromium menjalankan 18 kombinasi halaman, peran dan keadaan pada 360 × 800 dan 1366 × 768. Workshop juga diperiksa pada lebar 768. Sumber lokal meliputi [menu](../templates/sidebar.php), [penerimaan](../input-servis.php), [kasir](../kasir.php), [Workshop](../workshop.php) dan [panduan operasi](Panduan-Operasional.md).

| Prioritas | Bukti yang diamati | Intervensi dan cara memeriksa |
|---|---|---|
| 1 · Akses tiket | Enam kolom Workshop membentang 1.760 px dalam area 326 px di ponsel. Pada tablet, 2.040 px dalam 478 px. Pada komputer, 2.040 px dalam 1.076 px. | Tampilkan daftar terurut dan filter petugas. Tugas pertama dan terakhir harus bisa ditemukan tanpa menggeser papan ke samping. |
| 1 · Keyboard | Kartu Workshop memiliki `tabIndex=-1`. Sesudah pencarian, Tab melewati tiket dan mencapai kontrol panel detail termasuk isian suku cadang yang belum terlihat. Hasil berulang pada tiga lebar. | Jadikan tiket tombol atau tautan asli, keluarkan panel tertutup dari urutan fokus dengan `inert` atau `hidden`, pulihkan fokus saat kembali. Tawarkan tombol untuk tiap perubahan yang dapat dilakukan dengan menyeret. |
| 1 · Uang dan identitas | Pada layar 360 px, daftar servis terbaru di Kasir Servis memiliki tabel 557 px dalam wadah 276 px. Kolom identitas dan nominal berjauhan. | Satukan tiket, nama, perangkat dan sisa pada baris ringkas. Bedakan total, DP, uang diserahkan dan kembalian sebelum konfirmasi. |
| 2 · Awal kerja | Pada 1366 × 768, 15 menu kasir perlu 746 px dalam ruang 625 px. Sebanyak 19 menu admin perlu 944 px dalam ruang 583 px. Dasbor kasir mengulang tindakan penerimaan di kepala halaman dan badan. | Letakkan satu tindakan penerimaan utama. Pindahkan alat yang jarang dipakai ke kelompok sekunder yang tetap bisa dicari. Tinjau frekuensinya selama uji toko. |
| 2 · Penerimaan | Enam langkah terpisah. Di ponsel, urutan langkah melewati tepi layar dan kotak pencarian pelanggan baru mulai terlihat sekitar 605 px dari atas. Pemeriksaan nomor duplikat dan pemulihan draf sudah tersedia. | Uji empat kelompok kerja dan tempatkan pencarian di awal. Tampilkan “Langkah 1 dari 4” serta nama langkah aktif. Pertahankan pemeriksaan duplikat dan draf. |

### Aksesibilitas

Pemindaian axe-core 4.10.3 untuk aturan WCAG A dan AA sampai 2.2 menandai setidaknya satu hal pada **31 dari 36 tampilan**. Ada pengulangan komponen lintas halaman. Angka di bawah adalah jumlah tampilan yang memicu tiap aturan, sehingga satu tampilan bisa masuk beberapa baris. Lihat [data per halaman beserta contoh elemen](ux/Pemeriksaan-UX.csv).

| Aturan | Tampilan | Contoh dan tindakan |
|---|---:|---|
| Kontras | 26 | Judul kelompok menu kasir sekitar 1,91 banding 1 pada 10,4 px. Naikkan kontras teks biasa ke minimal 4,5 banding 1 sesuai [WCAG 1.4.3](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html). |
| Label input | 12 | Cek jumlah barang retail, jumlah komponen dan nama pemasok. Hubungkan label dengan input, termasuk pada dialog yang semula tertutup. |
| Nama pilihan | 8 | Beri nama yang terbaca perangkat bantu untuk kategori, status foto dan filter audit. Uji label setelah kolom diisi. |
| Area gulir dan fokus | 11 | Tinjau papan dan tabel yang memerlukan gulir. Pengguna keyboard harus bisa mencapai isinya. Lihat [akses keyboard](https://www.w3.org/TR/WCAG22/#keyboard) dan [fokus tidak tertutup](https://www.w3.org/WAI/WCAG22/Understanding/focus-not-obscured-minimum.html). |

Sebagian hasil menyangkut dialog tersembunyi yang tetap ada di struktur halaman. Temuan otomatis memerlukan verifikasi manual per komponen. Pembaca layar nyata, kamera fisik dan perilaku staf belum diuji.

## Alur yang perlu diuji lebih dulu

### 1. Penerimaan untuk pelanggan lama dan baru

1. **Pelanggan dan unit.** Cari nama atau nomor yang dinormalisasi. Tampilkan kecocokan beserta perangkat dan akhir SN. Petugas memilih unit secara eksplisit atau menambah perangkat. Jangan menyimpulkan pemilik hanya dari kemiripan nama.
2. **Keluhan dan kondisi.** Rekam keluhan dengan bahasa pelanggan, kelengkapan, kondisi awal dan bagian yang tidak dapat diuji.
3. **Bukti dan biaya.** Unggah foto ke draf yang sama. Tampilkan status per foto dan tombol untuk mengulang yang gagal. Bedakan biaya awal dan estimasi yang masih memerlukan persetujuan.
4. **Periksa dan tanda tangani.** Sediakan ringkasan beserta tautan Ubah per kelompok, syarat, tanda tangan dan satu tindakan “Terbitkan tiket”. Setelah berhasil, tampilkan nomor, cetak dan tautan ke tiket. Jika hasil belum diketahui, pertahankan ID permintaan dan arahkan ke pemeriksaan riwayat.

Pola ringkasan mengikuti [GOV.UK Check answers](https://design-system.service.gov.uk/patterns/check-answers/). Untuk galat, fokuskan ringkasan tertaut ke isian dan berikan keterangan di dekat masing-masing kesalahan sesuai [GOV.UK Error summary](https://design-system.service.gov.uk/components/error-summary/). Pengelompokan empat langkah adalah hipotesis. Pulihkan tahap lama jika pengelompokan memperlambat petugas atau membuat bukti terlewat.

### 2. Dari meja teknisi sampai serah terima

- **Teknisi** membuka unit yang ditugaskan, melihat keluhan, diagnosis terakhir, status suku cadang dan tindakan yang diizinkan. Simpan diagnosis terpisah dari keputusan pelanggan. Uji gagal harus mencatat alasan dan tindakan ulang.
- **Kasir** melihat versi estimasi, bukti keputusan dan pekerjaan yang disetujui. Setelah pemeriksaan akhir lulus, kasir mengonfirmasi kesiapan unit. Tahap perbaikan, pelunasan, pemberitahuan dan penyerahan memakai keterangan berbeda.
- **Contoh transaksi.** Total Rp180.000 dan DP Rp100.000 menyisakan Rp80.000. Saat diserahkan Rp100.000 tunai, kembalian Rp20.000 dan penerimaan bersih Rp80.000. Sesudah lunas, tindakan utama menjadi “Serahkan unit”. Verifikasi penerima, bukti dan kelengkapan tetap wajib sesuai kasus. [Contoh layar pembayaran](ux/pembayaran-tunai.png).
- **Pemilik** dapat menelusuri selisih ke transaksi asal, mencatat hasil tinjauan dan menjaga jurnal tetap utuh. Tampilkan perbedaan pada setiap metode meskipun jumlah keseluruhan nol.

## Peta perubahan untuk semua layar

Pertahankan PHP, SQLite, URL lama, pemeriksaan peran server, cetak browser, font lokal dan koneksi jaringan toko. Pemilih peran hanya untuk demonstrasi. Di aplikasi nyata setiap beranda dibentuk dari sesi dan izin pengguna.

| Kelompok | Halaman saat ini | Sasaran perubahan |
|---|---|---|
| Akses dan beranda | `login.php`, `index.php` | Masuk, ganti sandi bila diwajibkan, buka pekerjaan sesuai peran. Tampilkan status giliran dan layanan yang benar-benar memengaruhi pekerjaan. |
| Penerimaan | `input-servis.php`, `pelanggan.php`, `upload-foto.php` | Pencarian pelanggan dan unit sejak awal, riwayat per perangkat, draf dan bukti per tiket. |
| Bengkel dan purnajual | `workshop.php`, `garansi.php` | Daftar dan papan, keputusan estimasi, hasil uji, penyerahan, keluhan garansi dan tiket asal. |
| Pembayaran | `kasir.php`, `kasir-retail.php`, `upload-bukti-bayar.php` | Pertahankan transaksi servis dan eceran sebagai alur berbeda. Satukan pola ringkasan uang, DP, bukti, konfirmasi, hasil dan cetak ulang. |
| Kas dan koreksi | `giliran.php`, `koreksi.php` | Tunjukkan saldo dan bukti per metode, alasan, petugas pengaju, peninjau dan riwayat keputusan. |
| Persediaan dan harga | `inventory.php`, `supplier.php`, `pengaturan-promo.php` | Cari SKU atau SN. Bedakan stok bebas, reservasi dan karantina. Tampilkan urutan persetujuan PO, penerimaan sebagian dan dampak promo. |
| Komunikasi | `antrean-wa.php`, `whatsapp-inbox.php`, `whatsapp-admin.php` | Kaitkan percakapan, pelanggan dan unit. Bedakan pesan draf, mengantre, gagal dan belum diketahui. Persetujuan manual dan akses admin tetap berlaku. |
| Pengawasan | `laporan.php`, `audit-log.php`, `pengaturan.php` | Filter periode dan kanal yang konsisten, angka bisa ditelusuri, log, akun dan kesehatan toko dikelompokkan. Bedakan profil pribadi dari pengaturan admin. |
| Cetak | `cetak-nota.php`, `cetak-retail.php` | Pratinjau, tanda salinan, rincian SN, metode, waktu, garansi, bukti dan total utuh di pergantian halaman. |

Ini mencakup 23 halaman PHP tingkat atas. `router.php` menangani rute. Dialog, formulir di dalam tiket, panel samping, keadaan akses ditolak, hasil kosong dan layar cetak perlu diperiksa sebagai keadaan tersendiri.

## Aturan desain dan implementasi

- **Navigasi.** Di desktop, gunakan kelompok Loket, Bengkel, Persediaan, Kas, dan Pengelolaan. Pencarian tetap berada di awal ruang kerja. Di ponsel uji tiga tujuan utama per peran serta “Lainnya”. Kasir mendapat Antrean, Terima, Kasir. Teknisi mendapat Tugas, Foto, Stok. Pemilik mendapat Tinjauan, Kas, Laporan. Gunakan label teks, dan sembunyikan tujuan di luar izin. Simpan filter serta baris terakhir saat kembali.
- **Komponen.** Mulai dari [header](../templates/header.php), [navigasi](../templates/sidebar.php), [footer](../templates/footer.php), [gaya utama](../assets/css/style.css) dan [perilaku bersama](../assets/js/app.js). Pisahkan kelas rancangan baru dari gaya lama selama peralihan. Gunakan ulang pencarian, daftar hasil, panel rincian, label status, jumlah rupiah, dialog, ringkasan galat dan bukti transaksi. Hindari mengganti kontrak API atau ID formulir tanpa memperbarui tes bersama.
- **Bahasa visual.** Pertahankan Inter lokal. Gunakan teks isi 14–16 px, judul utama 24–32 px, nominal rata kanan dengan digit lebar tetap. Warna acuan dari prototipe adalah teks `#152839`, sekunder `#526578`, aksi `#184FBC` dan latar `#F3F6FA`. Sertakan kata “Lunas”, “Menunggu” atau “Selisih” pada warna status.
- **Interaksi.** Target internal tombol utama minimum 44 × 44 piksel CSS. [WCAG 2.5.8](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html) menetapkan 24 × 24 dengan pengecualian. Pastikan fokus terlihat, Tab masuk akal, Enter membuka tiket, Escape mengembalikan fokus dan aksi seret punya [alternatif satu penunjuk](https://www.w3.org/WAI/WCAG22/Understanding/dragging-movements.html).
- **Keadaan aplikasi.** Bedakan “Memuat”, “Belum ada tugas”, “Tidak ada hasil”, “Draf tersimpan”, “Gagal”, “Hasil belum diketahui”, “Sudah tersimpan” dan “Akses terbatas”. Internet putus dengan server lokal aktif masih memungkinkan kerja lokal. Ketika server toko tidak terjangkau, tampilkan langkah pemulihan dan hindari klaim transaksi sudah tersimpan. WhatsApp nonaktif tidak menghalangi pembayaran.

## Rencana pengujian dan urutan pengerjaan

| Urutan | Cakupan | Bukti untuk lanjut |
|---|---|---|
| 1 | Bandingkan alur lama dan contoh dengan kasir, teknisi, pemilik. Bangun navigasi bersama dan satu alur tiket dari daftar ke pembayaran di salinan. | Tiga peran bisa menemukan pekerjaannya. Verifikasi kasus nominal, keyboard, fokus dan izin. |
| 2 | Penerimaan, riwayat, Workshop dan penyerahan. | Tiket tunggal setelah putus sambungan. Bukti lengkap, persetujuan versi yang benar, uji ulang dan syarat penyerahan tetap berlaku. |
| 3 | Kasir eceran, giliran, koreksi, persediaan, PO dan promo. | Kas dan stok cocok. Pengulangan aman. Semua selisih tetap bisa ditinjau. |
| 4 | Komunikasi, laporan, pengaturan, audit, akses masuk dan cetak. | Periksa seluruh 23 halaman dan keadaan turunannya. Jalankan [regresi lokal](../Periksa-Sprint-13.bat), uji tanpa internet, cetak fisik dan uji lima hari sesuai [panduan toko](Panduan-Operasional.md). |

**Protokol untuk petugas.** Beri latihan singkat, lalu gunakan dua set data contoh setara. Ganti urutan antarmuka lama dan usulan agar efek latihan lebih kecil. Catat waktu mulai dan selesai, salah pilih, langkah mundur, bantuan dan hasil. Gunakan median per tugas dan pisahkan pelanggan lama dari pelanggan baru. Target tambahan di bawah merupakan usulan uji, belum menjadi hasil lapangan.

| Tugas uji | Ukuran penerimaan |
|---|---|
| Kasir menerima pelanggan lama dengan dua perangkat | Median sampai tiket terbit ≤ 4 menit sesuai PRD, perangkat benar, satu tiket dan bukti lengkap. |
| Teknisi menemukan unitnya dan mencatat hasil uji gagal | Tidak perlu menyeret atau menggeser papan, fokus terlihat, unit belum dapat diambil. |
| Kasir menerima Rp100.000 untuk sisa Rp80.000 lalu mengulang setelah respons terputus | Kembali Rp20.000, satu pencatatan Rp80.000, satu bukti. |
| Pemilik meninjau selisih QRIS dan transfer yang saling menutup | Kedua selisih ditemukan dan ditindaklanjuti. Jurnal tidak berubah karena tinjauan. |

**Cakupan contoh.** [Buka simulasi](UX-ServisKu.html), ganti peran, pilih pekerjaan, atau gunakan Alt+K untuk mencari. Penerimaan berhenti pada pratinjau draf. Pembayaran menunjukkan pelunasan tunai. Perubahan tersimpan di memori halaman dan hilang setelah muat ulang. Tidak ada koneksi ke API toko, cetak, pemindai, atau WhatsApp.

Prototipe diperiksa di Chromium pada 10 lebar dari 320 sampai 1.440 px. Delapan keadaan diperiksa dengan axe-core menggunakan aturan yang sama. Tidak ada temuan otomatis pada delapan keadaan tersebut. Perbedaan cakupan dengan aplikasi lama membuat persentase peningkatan tidak dapat disimpulkan. Wawancara, pengujian waktu dan persetujuan arah desain masih diperlukan.
