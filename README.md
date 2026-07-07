# 🛠️ ServisKu — Aplikasi Manajemen Bengkel Servis Laptop & HP

[![PHP Version](https://img.shields.io/badge/php-%3E%3D%208.0-777bb4.svg?style=flat-square&logo=php)](https://www.php.net/)
[![Database](https://img.shields.io/badge/database-SQLite%203-003b57.svg?style=flat-square&logo=sqlite)](https://www.sqlite.org/)
[![CSS Framework](https://img.shields.io/badge/css-Tailwind%20CSS-06b6d4.svg?style=flat-square&logo=tailwindcss)](https://tailwindcss.com/)
[![License](https://img.shields.io/badge/license-MIT-green.svg?style=flat-square)](LICENSE)

**ServisKu** adalah aplikasi web manajemen servis elektronik (laptop, HP, komputer, dll) komprehensif yang dirancang untuk merampingkan operasional harian toko reparasi dari awal penerimaan barang hingga penyelesaian transaksi. 

Dirancang dengan prinsip **Single-Deploy** (cukup salin folder ke server lokal tanpa konfigurasi server database yang rumit), ServisKu menggabungkan manajemen servis dengan perlindungan hukum pelanggan, pelacakan suku cadang berbasis nomor seri unik, POS retail aksesoris, serta otomatisasi CRM berbasis WhatsApp.

---

## 🚀 Fitur Unggulan

Aplikasi ini mencakup 7 modul utama yang saling terintegrasi:

### 1. Modul Front-Office & Perlindungan Hukum (Penerimaan Barang)
*   **Registrasi Cepat:** Pencatatan data pelanggan, unit (Brand/Model, SN/IMEI), keluhan, kelengkapan, dan estimasi biaya.
*   **Visual & Functional Checklist:** Pemeriksaan kondisi fisik (lecet, penyok) dan fungsi perangkat (LCD, Keyboard, Wi-Fi, baterai) saat unit diserahkan.
*   **Upload Bukti Visual:** Kamera terintegrasi untuk memfoto kondisi fisik unit dari berbagai sisi sebelum pengerjaan.
*   **Digital Signature & T&C:** Pelanggan menandatangani nota digital secara langsung di layar perangkat (HP/Tablet/Signature Pad). Nota digital mencantumkan pasal-pasal perlindungan hukum (*data loss disclaimer*, risiko unit mati total karena kondisi awal yang rapuh, dan unit yang tidak diambil dalam 90 hari akan disita/dibuang).

### 2. Modul Inventory & Traceability (Pelacakan Suku Cadang)
*   **Manajemen Stok:** Kontrol inventaris, harga modal (HPP), harga jual, serta notifikasi stok minimum (*Low Stock Alert*).
*   **Traceability Serial Number (SN):** Teknisi wajib menginput atau memindai nomor seri unik suku cadang (misal: SN Baterai/LCD) saat dipasang ke unit pelanggan. SN ini akan terikat secara permanen pada nomor nota servis guna mencegah klaim garansi palsu atau kecurangan penukaran suku cadang.

### 3. Modul Workshop (Proses Kerja Teknisi)
*   **Papan Kanban Status:** Visualisasi antrean dinamis (*Antre -> Dicek -> Menunggu Part -> Dikerjakan -> Selesai -> Siap Diambil*).
*   **Log Aktivitas & Catatan:** Riwayat log pengerjaan teknisi untuk memudahkan kolaborasi internal.
*   **WhatsApp Status Trigger:** Notifikasi WhatsApp otomatis dikirimkan ke pelanggan saat status servis berubah (misal: dari "Dikerjakan" ke "Selesai").

### 4. Modul Billing, Kasir & POS Retail
*   **Invoice Otomatis:** Gabungan biaya jasa teknisi dan harga suku cadang yang digunakan berdasarkan harga jual saat itu.
*   **POS Retail Aksesoris:** Modul penjualan retail cepat untuk aksesoris non-servis (mouse, keyboard, tas) dengan fitur pencatatan harga beli/jual historis secara *snapshot* agar laporan keuangan tetap akurat meskipun harga master inventaris berubah.

### 5. Modul After-Sales & CRM
*   **Warranty Validator:** Pengecekan status garansi dengan mencocokkan nomor seri unik suku cadang dan tanggal penyelesaian transaksi.
*   **Maintenance Auto-Reminder:** Pengingat otomatis via WhatsApp setelah 6 bulan (misal: tawaran pembersihan debu/pasta thermal).

### 6. Keamanan & Audit Trail
*   **Role-Based Access Control (RBAC):** Pembatasan hak akses berdasarkan 3 role utama: **Admin (Owner)**, **Kasir**, dan **Teknisi**.
*   **Audit Log:** Pencatatan log sistem yang mencatat setiap aksi penambahan, perubahan, atau penghapusan data penting (mencegah manipulasi keuangan atau penghapusan transaksi).

### 7. Backup & Cron Jobs
*   **Automated Daily Backup:** Pencatatan pencadangan database SQLite secara otomatis ke folder lokal terpisah untuk mencegah kehilangan data.
*   **Cron Job Service:** Berjalan di latar belakang untuk memproses antrean pesan WhatsApp dan pengingat pemeliharaan.

---

## 🛠️ Stack Teknologi

*   **Backend:** PHP Native (PHP 8.0+) dengan PDO Extension.
*   **Database:** SQLite 3 (File-based database).
*   **Frontend:** Tailwind CSS (via CDN) & Google Material Symbols.
*   **JavaScript:** Vanilla JS (AJAX Fetch API).
*   **Libraries (No Composer Dependency):**
    *   [Signature Pad JS](https://github.com/szimek/signature_pad) (Tanda tangan digital).
    *   [phpqrcode](https://sourceforge.net/projects/phpqrcode/) (Pembuat QR Code nota).
    *   [Chart.js](https://www.chartjs.org/) (Visualisasi grafik laba rugi).

---

## 📁 Struktur Folder Proyek

```plaintext
ServisKu/
├── assets/                  # Aset statis frontend
│   ├── css/                 # Desain sistem & global stylesheets
│   ├── js/                  # Logika aplikasi frontend (Kanban, kasir, dll)
│   └── img/                 # Gambar logo & placeholder
├── uploads/                 # Foto unit & tanda tangan pelanggan
├── database/                # Database SQLite (.db) dan file migrasi (.sql)
├── includes/                # Logika backend (koneksi db, helper, auth)
├── api/                     # REST API / AJAX endpoints (JSON response)
├── vendor/                  # Library PHP pihak ketiga (phpqrcode)
├── backups/                 # Folder penyimpanan auto-backup database
├── cron/                    # Script otomatis untuk backup & reminder
├── templates/               # Potongan HTML reusable (header, sidebar, footer)
├── index.php                # Dashboard utama aplikasi
├── login.php                # Halaman autentikasi login
├── input-servis.php         # Formulir penerimaan barang masuk
├── inventory.php            # Manajemen stok inventaris & suku cadang
├── workshop.php             # Papan Kanban status pengerjaan teknisi
├── kasir.php                # Kasir transaksi servis dan POS retail
├── laporan.php              # Haporan laba rugi, keuangan, & grafik
├── garansi.php              # CRM & pencarian status garansi unit
├── pengaturan.php           # Konfigurasi aplikasi & manajemen pengguna
└── audit-log.php            # Riwayat pencatatan audit log sistem
```

---

## ⚙️ Persyaratan Sistem & Instalasi

### Persyaratan Minimum:
*   **PHP 8.0** atau versi di atasnya.
*   Ekstensi PHP **`pdo_sqlite`** dan **`sqlite3`** diaktifkan di file `php.ini`.
*   Web Server lokal seperti **Laragon** (sangat direkomendasikan) atau Apache/XAMPP.

### Langkah Instalasi (Menggunakan Laragon):
1.  Unduh atau klon repositori ini ke folder root web server Anda (misal: `C:\laragon\www\ServisKu`).
2.  Buka kontrol panel **Laragon** lalu klik **Start All**.
3.  Akses aplikasi melalui browser di alamat: `http://localhost/ServisKu` atau `http://servisku.test`.
4.  Database SQLite akan terbuat secara otomatis pada saat aplikasi pertama kali dijalankan di `database/servisku.db`.

### Langkah Instalasi (Menggunakan PHP Built-in Server):
1.  Buka terminal/CMD lalu arahkan ke direktori proyek:
    ```bash
    cd path/to/ServisKu
    ```
2.  Jalankan perintah server bawaan PHP:
    ```bash
    php -S localhost:8000
    ```
3.  Buka browser dan kunjungi `http://localhost:8000`.

---

## 🔑 Akun Login Default

Saat pertama kali database diinisialisasi, sistem akan membuat satu pengguna administrator bawaan secara otomatis:
*   **Username:** `admin`
*   **Password:** `admin123`

> [!IMPORTANT]
> Demi keamanan, Anda wajib segera mengubah password default ini di menu **Pengaturan > Manajemen User** setelah berhasil masuk untuk pertama kalinya.

---

## 💬 WhatsApp Integration & Gateway

Aplikasi ServisKu memiliki dua metode integrasi WhatsApp:
1.  **Metode Click-to-Chat (Gratis):**
    Menggunakan URL tautan API WhatsApp resmi (`wa.me`). Sistem akan memformat teks pesan secara otomatis, lalu saat tombol WhatsApp diklik, browser akan membuka tab baru ke WhatsApp Web/Aplikasi untuk mengirimkan pesan secara manual tanpa biaya API.
2.  **Mode WhatsApp Gateway Aktif:**
    Anda dapat mengaktifkan koneksi ke layanan gateway eksternal (API berbasis Node.js/HTTP Post) pada halaman **Pengaturan**. Cukup isi URL Gateway dan Token Autentikasi untuk mengirim pesan secara otomatis di latar belakang tanpa interaksi manual dari kasir/teknisi.

---

## ⏱️ Backup Otomatis & Cron Job

Untuk menjadwalkan backup database harian dan pengiriman pesan antrean otomatis, Anda dapat mendaftarkan cron job lokal Anda dengan mengarahkan ke script berikut:

*   **Pencadangan Database:** `cron/backup-db.php`
*   **Pengingat Perawatan Bulanan:** `cron/maintenance-reminder.php`

**Contoh Setup Task Scheduler di Windows:**
```powershell
# Jalankan script backup setiap hari pukul 23:00
php -f "D:\laragon\www\ServisKu\cron\backup-db.php"
```

---

## 🔒 Perlindungan Keamanan Folder

Aplikasi ini dilengkapi dengan file `.htaccess` di dalam direktori sensitif (`database/` dan `uploads/`) untuk memblokir akses HTTP langsung dari luar ke file database SQLite `.db`. Hal ini memastikan data sensitif Anda tidak dapat diunduh secara bebas dari internet.

---

## 📝 Lisensi

Aplikasi ini dirilis di bawah lisensi [MIT License](LICENSE). Anda bebas menyalin, memodifikasi, dan mendistribusikannya untuk kebutuhan pribadi maupun komersial dengan tetap menyertakan atribusi pembuat asli.
