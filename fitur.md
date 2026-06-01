# STRUKTUR FITUR APLIKASI MANAJEMEN SERVIS (LENGKAP)

## 1. Modul Front-Office & Perlindungan Hukum (Penerimaan Barang)
Bagian ini adalah pintu masuk yang melindungi kamu dari tuntutan hukum di kemudian hari.

- **Data Pelanggan & Unit:** Nama, WA, tipe laptop/HP, SN/IMEI unit.
- **Checklist Diagnosa Visual & Fungsi:** (Layar, Keyboard, Wi-Fi, Bodi, Baut, dll).
- **Fitur Foto Kondisi Fisik:** Ambil foto dari berbagai sisi untuk bukti visual.

### [Poin 1] Digital Signature & T&C (Syarat & Ketentuan):
- **Fitur:** Pelanggan wajib menandatangani nota digital di layar HP/Tablet admin saat barang masuk.
- **Isi T&C Otomatis di Nota:**
  - **Data Loss:** Toko tidak bertanggung jawab atas kehilangan data.
  - **Risiko Pengerjaan:** Risiko jika unit mati total saat proses servis karena kondisi komponen yang sudah rapuh.
  - **Pengambilan Barang:** Barang yang tidak diambil dalam 90 hari menjadi milik toko/dibuang.
- **Manfaat:** Kamu punya bukti kuat secara hukum bahwa pelanggan sudah setuju dengan risiko servis.

## 2. Modul Inventory & Traceability (Stok & Pelacakan Part)
Bagian ini memastikan modal kamu terhitung akurat dan mencegah kecurangan.

- **Manajemen Stok:** Input stok masuk, harga modal (HPP), dan harga jual.
- **Low Stock Alert:** Notifikasi jika stok spare part mulai habis.

### [Poin 2] Serial Number (SN) Tracking untuk Spare Part:
- **Fitur:** Saat teknisi memasang part (misal: Baterai atau LCD), aplikasi wajib meminta teknisi untuk scan atau input SN unik part tersebut.
- **Pencatatan Riwayat:** SN tersebut akan terikat secara permanen pada nomor nota servis pelanggan tersebut.
- **Manfaat:** 
  - **Cegah Klaim Palsu:** Jika pelanggan komplain 2 bulan kemudian, kamu bisa cek apakah SN part yang ada di dalam unit masih sama dengan yang kamu pasang.
  - **Cegah Tukar Part:** Memastikan teknisi tidak menukar part baru dengan part bekas milik sendiri.

## 3. Modul Workshop (Proses Kerja Teknisi)
- **Antrean & Status Servis:** (Antre -> Dicek -> Menunggu Part -> Dikerjakan -> Selesai -> Siap Diambil).
- **Log Pengerjaan:** Catatan teknisi mengenai kesulitan atau temuan baru di dalam unit.
- **WhatsApp Gateway:** Kirim notifikasi otomatis setiap kali status berubah (misal: "Barang Anda sedang dikerjakan").

## 4. Modul Billing & Finance (Kasir & Laporan Keuangan)
Inilah kunci keakuratan laporan bulananmu.

- **Invoice Otomatis:** Gabungan Biaya Jasa + Biaya Spare Part (berdasarkan harga jual di inventory).
- **Detail Transaksi Berjenjang:**
  - _Contoh:_ Total Bayar Rp400rb (Jasa 100rb + RAM 300rb).
  - _Sisi Belakang (Internal):_ Untung = (Total Bayar - Modal RAM).
- **Pencatatan Biaya Operasional:** Input biaya listrik, sewa, gaji, dan belanja alat bengkel.
- **Laporan Laba/Rugi Bulanan:** Perhitungan otomatis (Total Pendapatan - Total Modal Part - Biaya Operasional).

## 5. Modul After-Sales & CRM (Layanan Purna Jual)
- **Manajemen Garansi:** Notifikasi jika ada pelanggan datang untuk klaim garansi (Cek SN part dan tanggal berakhir).
- **Reminder Maintenance:** Otomatis kirim pesan WA ke pelanggan setelah 6 bulan (misal: "Waktunya bersihkan kipas/ganti pasta thermal").

## 6. Keamanan & Audit (Internal Control)
- **Multi-User Access:** Admin (Owner), Kasir, dan Teknisi punya hak akses berbeda.
- **Audit Log:** Mencatat setiap kali ada data yang diubah atau dihapus (Mencegah admin atau teknisi nakal menghapus riwayat transaksi).

## 7. Modul POS Aksesoris (Penjualan Non-Servis)
Supaya aplikasi juga berfungsi sebagai mesin kasir pembelian langsung.

- **Transaksi Retail Cepat:** Kasir bisa membuat transaksi tanpa nomor servis.
- **Pilih Pelanggan (Opsional):** Bisa dikaitkan ke customer lama atau transaksi umum (walk-in).
- **Multi Item dalam 1 Struk:** Contoh mouse + keyboard + tas laptop dalam satu transaksi.
- **Snapshot Harga Saat Jual:** Harga beli/jual item disimpan per transaksi agar histori tetap valid walau harga inventory berubah.
- **Metode Bayar & Cicilan:** Tunai/transfer/QRIS, bisa DP/lunas dengan riwayat pembayaran.
- **Stok Otomatis Berkurang:** Item retail yang terhubung inventory akan mengurangi stok otomatis.
- **Laporan Gabungan:** Pendapatan servis + retail bisa dilihat terpisah maupun digabung di laporan.

## Alur Kerja Singkat di Aplikasi:
1. **Barang Masuk:** Input data -> Foto unit -> Checklist fungsi -> Pelanggan Tanda Tangan T&C -> Cetak Nota dengan QR Code.
2. **Pengerjaan:** Teknisi update status -> Input spare part yang dipakai -> Input Serial Number Part baru.
3. **Selesai:** Sistem kirim WA otomatis ke pelanggan.
4. **Pengambilan:** Scan QR Nota -> Pembayaran -> Stok berkurang otomatis -> Profit tercatat di laporan keuangan.
5. **Penjualan Aksesoris:** Kasir pilih item retail -> proses bayar -> stok berkurang -> transaksi tercatat di laporan.