---
title: "ServisKu - Aplikasi Manajemen Bengkel Servis Laptop & HP"
date: "2026-07-07"
excerpt: "Sistem manajemen servis elektronik berbasis web yang memadukan pencatatan servis dengan proteksi hukum (digital signature), traceability suku cadang (serial number tracking), POS retail, dan CRM terintegrasi WhatsApp."
coverImage: "https://images.unsplash.com/photo-1597740985671-2a8a3b80502e?auto=format&fit=crop&w=1200&q=80"
tags: ["PHP Native", "SQLite 3", "Tailwind CSS", "Vanilla JS", "WhatsApp Click-to-Chat"]
demoUrl: ""
repoUrl: ""
status: "Completed"
featured: true
---

# ServisKu: Aplikasi Manajemen Bengkel Servis Laptop & HP

## Deskripsi Umum
**ServisKu** adalah aplikasi manajemen bengkel servis elektronik (seperti HP, laptop, dan komputer) berbasis web yang dirancang untuk merampingkan operasional harian toko reparasi dari awal penerimaan barang hingga penyelesaian transaksi. 

Dikembangkan menggunakan arsitektur *single-deploy* berbasis PHP Native dan database SQLite 3, aplikasi ini dapat dijalankan secara lokal (local development) dengan mudah menggunakan web server portabel seperti Laragon tanpa memerlukan instalasi database server yang rumit. Aplikasi ini mengintegrasikan seluruh alur kerja bengkel reparasi, mulai dari manajemen pelanggan, diagnosis unit masuk, inventaris suku cadang, papan pemantauan kerja teknisi (Kanban), pembuatan nota/invoice, hingga pencatatan laporan laba rugi bengkel yang presisi.

---

## 🎯 Masalah (The Challenge)
Dalam menjalankan bisnis bengkel servis elektronik, pemilik bengkel sering menghadapi beberapa tantangan operasional dan hukum yang krusial:
1. **Tuntutan Hukum dari Pelanggan**: Seringkali ada klaim sepihak dari pelanggan mengenai kondisi fisik unit (misal: "bodi laptop saya lecet saat servis"), kehilangan data penting, atau kerusakan unit pasca-servis yang sebenarnya disebabkan oleh kondisi internal komponen yang sudah rapuh.
2. **Klaim Garansi Palsu & Fraud Internal**: Pelanggan yang menukar suku cadang baru dengan yang lama lalu mengklaim garansi palsu, atau teknisi nakal yang menukar suku cadang baru milik toko dengan suku cadang bekas demi keuntungan pribadi.
3. **Komunikasi yang Lambat dengan Pelanggan**: Proses konfirmasi manual mengenai estimasi harga atau status servis yang memakan waktu dan menurunkan tingkat kepuasan pelanggan.
4. **Pencatatan Keuangan yang Tidak Akurat**: Kesulitan melacak laba bersih yang sesungguhnya karena fluktuasi harga modal suku cadang dan tidak adanya integrasi antara data inventaris, biaya operasional bengkel, serta transaksi servis.
5. **Unit Terbengkalai**: Banyaknya barang servis yang sudah selesai dikerjakan namun tidak kunjung diambil oleh pelanggan selama berbulan-bulan, sehingga menumpuk di gudang toko.

---

## 🛠️ Peran Anda & Teknologi
**Peran:** *Lead Full-Stack Developer & System Architect*

Sebagai Lead Full-Stack Developer, saya bertanggung jawab penuh untuk merancang arsitektur database relasional SQLite, membangun antarmuka pengguna yang responsif, mengimplementasikan logika kontrol internal, serta mengintegrasikan modul-modul sistem agar dapat berkomunikasi satu sama lain dengan andal.

### Rincian Teknologi yang Dipilih & Alasannya:
*   **PHP Native (PDO)**: Dipilih karena kemudahan deploy (*zero-configuration*) pada berbagai server lokal atau hosting murah, serta performanya yang stabil dan ringan untuk kebutuhan internal bengkel.
*   **SQLite 3**: Database berbasis file tunggal yang sangat cocok untuk aplikasi lokal dengan throughput rendah-menengah. Sangat praktis untuk dicopy-paste tanpa perlu setup server database MySQL/PostgreSQL, serta memudahkan implementasi auto-backup harian.
*   **Tailwind CSS (via CDN)**: Digunakan untuk mempercepat pembuatan antarmuka modern yang bersih, responsif, dan konsisten di berbagai perangkat (PC kasir, tablet admin, HP teknisi).
*   **Vanilla JS**: Digunakan untuk interaksi dinamis pada form penerimaan, kalkulator kasir, interaksi AJAX dengan backend API, serta manipulasi DOM tanpa overhead library yang berat.
*   **Signature Pad JS Library**: Library Javascript ringan untuk mengintegrasikan area tanda tangan digital pada halaman penerimaan barang.
*   **WhatsApp Click-to-Chat (wa.me)**: Solusi gratis dan tanpa biaya langganan API berbayar untuk mengirimkan template pesan otomatis berisi status servis, rincian biaya, atau pengingat servis dari sistem.

---

## 🚀 Fitur Utama
1.  **Modul Front-Office & Perlindungan Hukum (Penerimaan Barang)**:
    *   Registrasi data pelanggan dan detail unit secara detail (Nama, Nomor WA, Brand/Model, SN/IMEI).
    *   Formulir diagnosis fisik dan fungsional serta fitur upload foto kondisi fisik unit dari berbagai sisi sebagai bukti visual sebelum pengerjaan.
    *   **Digital Signature & Terms & Conditions (T&C)**: Pelanggan wajib memberikan tanda tangan digital di layar saat menyerahkan unit. Nota digital secara otomatis menyertakan syarat & ketentuan hukum (kehilangan data, risiko unit mati total karena kondisi komponen yang sudah rapuh, serta ketentuan barang tidak diambil dalam 90 hari akan disita/dibuang).
2.  **Modul Inventory dengan Serial Number (SN) Tracking**:
    *   Manajemen stok barang masuk, harga modal (HPP), dan harga jual.
    *   Peringatan stok minimum (*Low Stock Alert*).
    *   **Traceability SN**: Mewajibkan teknisi menginput atau memindai nomor seri unik spare part baru yang dipasang pada unit pelanggan. SN ini terkunci secara permanen di database nota transaksi servis, mencegah klaim garansi palsu dan kecurangan internal.
3.  **Modul Workshop (Kanban Board)**:
    *   Pemantauan alur servis dalam bentuk antrean visual (*Antre, Dicek, Menunggu Part, Dikerjakan, Selesai, Siap Diambil*).
    *   Log aktivitas pengerjaan oleh teknisi untuk pelacakan internal.
    *   Integrasi template pesan WhatsApp otomatis berdasarkan status pekerjaan.
4.  **Modul Billing & POS Retail Aksesoris**:
    *   Kalkulasi biaya otomatis yang menggabungkan biaya jasa teknisi dan harga spare part.
    *   **POS Retail**: Memungkinkan transaksi penjualan aksesoris (mouse, keyboard, tas) secara langsung (tanpa nota servis) dengan snapshot harga jual-beli saat transaksi untuk menjaga akurasi laporan historis keuangan walaupun harga master inventory berubah.
5.  **Modul Finance & Laporan Laba/Rugi**:
    *   Laporan keuangan laba/rugi bulanan otomatis berdasarkan rumus:
        $$\text{Laba Bersih} = \sum (\text{Harga Jual Jasa} + \text{Harga Jual Part}) - \sum (\text{Modal HPP Part}) - \sum (\text{Biaya Operasional})$$
    *   Pencatatan biaya operasional harian (sewa, listrik, gaji, alat bengkel).
6.  **Layanan Purna Jual & CRM**:
    *   Klaim garansi servis dengan validasi kecocokan nomor seri part yang terpasang dan tanggal garansi aktif.
    *   Pengingat pemeliharaan otomatis via WhatsApp untuk pelanggan (misal: servis pembersihan kipas setelah 6 bulan).
7.  **Keamanan & Audit Trail**:
    *   Autentikasi dengan hak akses terpisah untuk *Admin/Owner*, *Kasir*, dan *Teknisi*.
    *   **Audit Log**: Pencatatan aktivitas sensitif (seperti pengubahan atau penghapusan data servis/keuangan) untuk menjaga transparansi dan meminimalkan fraud.

---

## 📊 Diagram Alur Kerja Aplikasi
Berikut adalah alur perjalanan servis dari saat unit masuk hingga diserahkan kembali kepada pelanggan:

```mermaid
graph TD
    A[Unit Rusak Masuk] --> B(Input Data Pelanggan & Spesifikasi Unit)
    B --> C(Diagnosa Visual/Fungsi & Upload Foto Unit)
    C --> D(Tanda Tangan Digital Pelanggan & Persetujuan T&C)
    D --> E(Cetak Nota Servis dengan QR Code)
    E --> F[Antrean Papan Kerja Workshop / Kanban]
    F --> G{Pemeriksaan Teknisi}
    G -->|Butuh Spare Part| H(Pemasangan Part & Scan/Input SN Suku Cadang)
    G -->|Hanya Jasa| I(Pengerjaan Servis Jasa)
    H --> J(Update Status: Selesai)
    I --> J
    J --> K(Kirim Notifikasi WhatsApp Otomatis ke Pelanggan)
    K --> L[Pelanggan Datang & Scan QR Nota di Kasir]
    L --> M(Pembayaran Invoice Servis & POS Retail Aksesoris)
    M --> N(Update Status: Diambil & Stok Suku Cadang Berkurang)
    N --> O(Laporan Laba/Rugi Bulanan Terupdate secara Presisi)
```
