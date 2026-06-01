# 🛠️ ServisKu — Implementation Plan

> Aplikasi Manajemen Servis komprehensif untuk bengkel laptop/HP.  
> Stack: **PHP 8+ (Native)** · **SQLite 3** · **Vanilla JS/CSS** · **Laragon (Local Dev)**  
> Bahasa: **Indonesia** · Print: **Browser Print (A4/reguler)** · WA: **wa.me Click-to-Chat (Gratis)**

---

## Ringkasan Proyek

ServisKu adalah aplikasi web manajemen servis yang dirancang untuk bengkel reparasi elektronik (laptop/HP). Aplikasi ini mencakup 7 modul utama: penerimaan barang dengan perlindungan hukum, inventory dengan pelacakan serial number, workshop management, billing & finance, POS retail aksesoris, after-sales CRM, dan sistem keamanan & audit. Dirancang untuk *single-deploy* (copy-paste folder) tanpa dependency server tambahan selain PHP + SQLite.

---

## User Review Required

> [!NOTE]
> **Keputusan yang sudah disetujui:**
> - ✅ **WhatsApp:** Menggunakan `wa.me` click-to-chat link (100% gratis, tanpa API key). Pesan otomatis di-generate, user tinggal klik untuk kirim via WhatsApp Web/App.
> - ✅ **Bahasa:** Indonesia saja, tanpa multi-language.
> - ✅ **Print:** Browser print biasa (A4/reguler) via `window.print()` + CSS `@media print`. Bukan thermal printer.
> - ✅ **Cron Job:** Diaktifkan untuk auto-reminder maintenance.
> - ✅ **Backup:** Auto-backup file SQLite secara lokal (daily rotating backup).

> [!WARNING]
> **SQLite Limitation:** SQLite cocok untuk single-toko (1-5 user concurrent). Jika ke depan ingin multi-cabang atau >10 user bersamaan, perlu migrasi ke MySQL/MariaDB. Arsitektur kode akan didesain agar migrasi mudah (PDO abstraction).

---

## Arsitektur & Folder Structure

```plaintext
d:\laragon\www\ServisKu\
│
├── 📁 assets/
│   ├── 📁 css/
│   │   ├── style.css              # Design system & global styles
│   │   ├── dashboard.css          # Dashboard-specific styles
│   │   ├── forms.css              # Form components
│   │   └── print.css              # Print layout (A4/reguler) via @media print
│   ├── 📁 js/
│   │   ├── app.js                 # Global app logic, sidebar, notifications
│   │   ├── signature-pad.min.js   # Library: Signature Pad (vendor)
│   │   ├── qr-scanner.min.js     # Library: QR Scanner (vendor, optional)
│   │   ├── chart.min.js           # Library: Chart.js untuk grafik laporan
│   │   ├── service-form.js        # Logic form penerimaan servis
│   │   ├── inventory.js           # Logic inventory & stock
│   │   ├── workshop.js            # Logic workshop board (drag & drop status)
│   │   ├── kasir.js               # Logic pembayaran & invoice
│   │   └── laporan.js             # Logic laporan & chart rendering
│   └── 📁 img/
│       ├── logo.png               # Logo aplikasi
│       └── no-photo.png           # Placeholder foto
│
├── 📁 uploads/
│   ├── 📁 photos/                 # Foto kondisi fisik unit (per service_id)
│   └── 📁 signatures/            # Tanda tangan digital (base64 → PNG)
│
├── 📁 database/
│   └── servisku.db                # SQLite database file
│
├── 📁 includes/
│   ├── config.php                 # Konfigurasi global (app name, timezone)
│   ├── db.php                     # PDO connection ke SQLite + auto-backup
│   ├── auth.php                   # Session & authentication logic
│   ├── middleware.php             # Role-based access control middleware
│   ├── helpers.php                # Fungsi umum (format rupiah, tanggal, dll)
│   ├── wa-helper.php             # WhatsApp wa.me link generator
│   └── qrcode.php                # QR Code generator wrapper (phpqrcode)
│
├── 📁 api/                        # AJAX endpoints (JSON response)
│   ├── auth.php                   # Login/logout API
│   ├── services.php               # CRUD servis + update status
│   ├── customers.php              # CRUD pelanggan
│   ├── inventory.php              # CRUD inventory + stock adjustment
│   ├── workshop.php               # Update status, log pengerjaan
│   ├── billing.php                # Generate invoice, proses bayar
│   ├── finance.php                # Input biaya operasional, laporan
│   ├── upload.php                 # Upload foto kondisi fisik
│   ├── backup.php                 # Manual trigger backup database
│   ├── signature.php              # Simpan tanda tangan digital
│   └── audit.php                  # Ambil audit log
│
├── 📁 vendor/                     # Third-party PHP libraries (manual, no composer)
│   └── 📁 phpqrcode/             # QR Code generator
│
├── 📁 backups/                    # Auto-backup SQLite database (daily rotating)
│
├── 📁 cron/                       # Cron job scripts
│   ├── backup-db.php              # Daily backup SQLite database
│   └── maintenance-reminder.php   # Auto-send reminder WA link list
│
├── 📁 templates/                  # Reusable HTML fragments
│   ├── header.php                 # <!DOCTYPE>, <head>, navbar
│   ├── sidebar.php                # Sidebar navigation
│   ├── footer.php                 # Scripts, closing tags
│   └── print-nota.php             # Template cetak nota (A4 reguler)
│
├── 📄 index.php                   # Dashboard (redirect jika belum login)
├── 📄 login.php                   # Halaman login
├── 📄 input-servis.php            # Form penerimaan barang (Modul 1)
├── 📄 pelanggan.php               # Manajemen pelanggan
├── 📄 inventory.php               # Manajemen stok & spare part (Modul 2)
├── 📄 workshop.php                # Board status servis / Kanban (Modul 3)
├── 📄 kasir.php                   # Kasir & pembayaran (Modul 4)
├── 📄 laporan.php                 # Laporan keuangan (Modul 4)
├── 📄 garansi.php                 # Cek garansi & after-sales (Modul 5)
├── 📄 pengaturan.php              # Settings: user management, WA config (Modul 6)
├── 📄 audit-log.php               # Audit trail viewer (Modul 6)
├── 📄 cetak-nota.php              # Cetak nota via QR/ID (browser print)
├── 📄 cetak-invoice.php           # Cetak invoice pembayaran (browser print)
└── 📄 .htaccess                   # Proteksi folder database & uploads
```

---

## Database Schema (SQLite)

### Tabel 1: `users` — Manajemen Pengguna

```sql
CREATE TABLE users (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    username    TEXT NOT NULL UNIQUE,
    password    TEXT NOT NULL,               -- password_hash()
    full_name   TEXT NOT NULL,
    role        TEXT NOT NULL DEFAULT 'teknisi', -- 'admin', 'kasir', 'teknisi'
    phone       TEXT,
    avatar      TEXT,                        -- path to avatar image
    is_active   INTEGER NOT NULL DEFAULT 1,
    created_at  TEXT DEFAULT (datetime('now','localtime')),
    updated_at  TEXT DEFAULT (datetime('now','localtime'))
);
```

### Tabel 2: `customers` — Data Pelanggan

```sql
CREATE TABLE customers (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    name        TEXT NOT NULL,
    phone       TEXT NOT NULL,               -- Nomor WhatsApp
    email       TEXT,
    address     TEXT,
    notes       TEXT,                        -- Catatan khusus pelanggan
    total_services INTEGER DEFAULT 0,       -- Counter total servis (denormalized)
    created_at  TEXT DEFAULT (datetime('now','localtime')),
    updated_at  TEXT DEFAULT (datetime('now','localtime'))
);
```

### Tabel 3: `inventory` — Stok Spare Part

```sql
CREATE TABLE inventory (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    sku         TEXT UNIQUE,                 -- Kode internal part
    name        TEXT NOT NULL,               -- Nama part (LCD iPhone 12, dll)
    category    TEXT,                        -- Kategori: LCD, Baterai, IC, dll
    brand       TEXT,                        -- Merk part
    cost_price  REAL NOT NULL DEFAULT 0,     -- Harga Modal (HPP)
    sell_price  REAL NOT NULL DEFAULT 0,     -- Harga Jual
    stock       INTEGER NOT NULL DEFAULT 0,  -- Jumlah stok saat ini
    min_stock   INTEGER NOT NULL DEFAULT 2,  -- Batas minimum untuk alert
    location    TEXT,                        -- Lokasi rak/laci
    notes       TEXT,
    is_active   INTEGER NOT NULL DEFAULT 1,
    created_at  TEXT DEFAULT (datetime('now','localtime')),
    updated_at  TEXT DEFAULT (datetime('now','localtime'))
);
```

### Tabel 4: `inventory_logs` — Riwayat Pergerakan Stok

```sql
CREATE TABLE inventory_logs (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    inventory_id INTEGER NOT NULL,
    type        TEXT NOT NULL,               -- 'in' (beli), 'out' (terpakai servis), 'adjust' (koreksi)
    quantity    INTEGER NOT NULL,
    cost_price  REAL,                        -- Harga modal saat transaksi ini
    reference   TEXT,                        -- Nomor nota/invoice supplier
    notes       TEXT,
    user_id     INTEGER NOT NULL,            -- Siapa yang input
    created_at  TEXT DEFAULT (datetime('now','localtime')),
    FOREIGN KEY (inventory_id) REFERENCES inventory(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
);
```

### Tabel 5: `services` — Data Servis Utama

```sql
CREATE TABLE services (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    service_number  TEXT NOT NULL UNIQUE,     -- Format: SRV-20260410-001
    customer_id     INTEGER NOT NULL,
    
    -- Data Unit
    device_type     TEXT NOT NULL,            -- 'laptop' / 'hp' / 'tablet' / 'lainnya'
    device_brand    TEXT,                     -- Merk: Asus, Samsung, dll
    device_model    TEXT,                     -- Model: ROG Strix G15, dll
    serial_number   TEXT,                     -- SN / IMEI unit pelanggan
    device_password TEXT,                     -- Password unit (jika perlu)
    
    -- Keluhan & Diagnosa
    complaint       TEXT NOT NULL,            -- Keluhan pelanggan
    initial_diagnosis TEXT,                   -- Diagnosa awal admin/teknisi
    
    -- Checklist Kondisi Fisik (JSON)
    checklist_condition TEXT,                 -- JSON: {"layar":"baik","keyboard":"rusak_3_tombol",...}
    
    -- Foto Kondisi Fisik
    photos          TEXT,                     -- JSON array: ["uploads/photos/SRV-xxx/1.jpg",...]
    
    -- Digital Signature & T&C
    signature       TEXT,                     -- Base64 encoded signature image
    tc_agreed       INTEGER DEFAULT 0,       -- 1 = pelanggan sudah setuju T&C
    tc_agreed_at    TEXT,                     -- Timestamp persetujuan
    
    -- Status & Assignment
    status          TEXT NOT NULL DEFAULT 'antrian',
    -- Values: 'antrian', 'dicek', 'menunggu_part', 'dikerjakan', 'selesai', 'siap_diambil', 'diambil', 'batal'
    priority        TEXT DEFAULT 'normal',   -- 'urgent', 'normal', 'low'
    technician_id   INTEGER,                 -- FK ke users (teknisi yang mengerjakan)
    
    -- Estimasi & Biaya
    estimated_cost  REAL DEFAULT 0,          -- Estimasi biaya (untuk info ke pelanggan)
    service_fee     REAL DEFAULT 0,          -- Biaya jasa
    total_parts_cost REAL DEFAULT 0,         -- Total harga jual part (denormalized)
    total_parts_modal REAL DEFAULT 0,        -- Total modal part (denormalized, internal)
    discount        REAL DEFAULT 0,          -- Diskon (jika ada)
    total_bill      REAL DEFAULT 0,          -- Grand total tagihan
    
    -- Pembayaran
    payment_status  TEXT DEFAULT 'belum_bayar', -- 'belum_bayar', 'dp', 'lunas'
    payment_method  TEXT,                    -- 'cash', 'transfer', 'qris'
    dp_amount       REAL DEFAULT 0,          -- Jumlah DP
    paid_amount     REAL DEFAULT 0,          -- Total sudah dibayar
    paid_at         TEXT,                    -- Timestamp pelunasan
    
    -- Garansi
    warranty_days   INTEGER DEFAULT 30,      -- Masa garansi (hari)
    warranty_until  TEXT,                    -- Tanggal garansi berakhir
    warranty_notes  TEXT,                    -- Catatan garansi
    
    -- QR & Nota
    qr_code_path    TEXT,                    -- Path ke file QR code
    
    -- Timestamps
    received_by     INTEGER,                 -- FK ke users (admin yang menerima)
    completed_at    TEXT,                    -- Timestamp selesai dikerjakan
    picked_up_at    TEXT,                    -- Timestamp diambil pelanggan
    created_at      TEXT DEFAULT (datetime('now','localtime')),
    updated_at      TEXT DEFAULT (datetime('now','localtime')),
    
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    FOREIGN KEY (technician_id) REFERENCES users(id),
    FOREIGN KEY (received_by) REFERENCES users(id)
);
```

### Tabel 6: `service_details` — Part yang Digunakan per Servis

```sql
CREATE TABLE service_details (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    service_id  INTEGER NOT NULL,
    inventory_id INTEGER NOT NULL,
    quantity    INTEGER NOT NULL DEFAULT 1,
    used_sn     TEXT,                        -- Serial Number part yang dipasang
    cost_price  REAL NOT NULL,               -- Harga modal SAAT transaksi (snapshot)
    sell_price  REAL NOT NULL,               -- Harga jual SAAT transaksi (snapshot)
    notes       TEXT,
    installed_by INTEGER,                    -- FK ke users (teknisi yang pasang)
    installed_at TEXT DEFAULT (datetime('now','localtime')),
    FOREIGN KEY (service_id) REFERENCES services(id),
    FOREIGN KEY (inventory_id) REFERENCES inventory(id),
    FOREIGN KEY (installed_by) REFERENCES users(id)
);
```

### Tabel 7: `service_logs` — Log Pengerjaan & Status Changes

```sql
CREATE TABLE service_logs (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    service_id  INTEGER NOT NULL,
    type        TEXT NOT NULL,               -- 'status_change', 'note', 'wa_sent'
    old_value   TEXT,                        -- Status lama (untuk status_change)
    new_value   TEXT,                        -- Status baru
    message     TEXT,                        -- Catatan teknisi / pesan WA
    user_id     INTEGER NOT NULL,
    created_at  TEXT DEFAULT (datetime('now','localtime')),
    FOREIGN KEY (service_id) REFERENCES services(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
);
```

### Tabel 8: `finance_logs` — Biaya Operasional

```sql
CREATE TABLE finance_logs (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    type        TEXT NOT NULL,               -- 'listrik', 'sewa', 'gaji', 'belanja_alat', 'lainnya'
    description TEXT NOT NULL,
    amount      REAL NOT NULL,
    period      TEXT,                        -- Format: '2026-04' (bulan)
    receipt_photo TEXT,                      -- Foto bukti pembayaran
    user_id     INTEGER NOT NULL,
    created_at  TEXT DEFAULT (datetime('now','localtime')),
    FOREIGN KEY (user_id) REFERENCES users(id)
);
```

### Tabel 9: `wa_templates` — Template Pesan WhatsApp

```sql
CREATE TABLE wa_templates (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    trigger_event TEXT NOT NULL UNIQUE,       -- 'status_dicek', 'status_dikerjakan', 'status_selesai', 'reminder_maintenance'
    template    TEXT NOT NULL,               -- Template dengan placeholder: {nama}, {no_servis}, {unit}
    is_active   INTEGER DEFAULT 1,
    updated_at  TEXT DEFAULT (datetime('now','localtime'))
);
```

### Tabel 10: `audit_logs` — Audit Trail

```sql
CREATE TABLE audit_logs (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id     INTEGER NOT NULL,
    action      TEXT NOT NULL,               -- 'create', 'update', 'delete', 'login', 'logout'
    table_name  TEXT,                        -- Tabel yang terpengaruh
    record_id   INTEGER,                    -- ID record yang terpengaruh
    old_data    TEXT,                        -- JSON snapshot data lama
    new_data    TEXT,                        -- JSON snapshot data baru
    ip_address  TEXT,
    user_agent  TEXT,
    created_at  TEXT DEFAULT (datetime('now','localtime')),
    FOREIGN KEY (user_id) REFERENCES users(id)
);
```

### Tabel 11: `settings` — Konfigurasi Aplikasi

```sql
CREATE TABLE settings (
    key         TEXT PRIMARY KEY,
    value       TEXT,
    description TEXT,
    updated_at  TEXT DEFAULT (datetime('now','localtime'))
);

-- Default settings
INSERT INTO settings (key, value, description) VALUES
('shop_name', 'Nama Toko Servis', 'Nama bengkel/toko'),
('shop_address', 'Jl. Contoh No. 123', 'Alamat toko'),
('shop_phone', '08123456789', 'Nomor telepon toko'),
('wa_api_key', '', 'API key Fonnte / provider WA gateway'),
('wa_device_id', '', 'Device ID untuk WA Gateway'),
('default_warranty_days', '30', 'Masa garansi default (hari)'),
('abandoned_days', '90', 'Jumlah hari sebelum barang dianggap ditinggalkan'),
('maintenance_reminder_days', '180', 'Hari sebelum kirim reminder maintenance'),
('print_width', '80', 'Lebar kertas thermal: 58 atau 80 mm'),
('tc_text', 'Syarat dan Ketentuan...', 'Teks T&C yang ditampilkan ke pelanggan');
```

### Tabel 12: `checklist_templates` — Template Checklist Diagnosa

```sql
CREATE TABLE checklist_templates (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    device_type TEXT NOT NULL,               -- 'laptop', 'hp'
    item_name   TEXT NOT NULL,               -- 'Layar', 'Keyboard', 'Wi-Fi', dll
    sort_order  INTEGER DEFAULT 0,
    is_active   INTEGER DEFAULT 1
);

-- Default checklist items
INSERT INTO checklist_templates (device_type, item_name, sort_order) VALUES
('laptop', 'Layar / LCD', 1),
('laptop', 'Keyboard', 2),
('laptop', 'Touchpad', 3),
('laptop', 'Speaker', 4),
('laptop', 'Webcam', 5),
('laptop', 'Wi-Fi', 6),
('laptop', 'Bluetooth', 7),
('laptop', 'Port USB', 8),
('laptop', 'Port Charging', 9),
('laptop', 'Baterai', 10),
('laptop', 'Engsel / Hinge', 11),
('laptop', 'Baut Lengkap', 12),
('laptop', 'Kondisi Bodi (Lecet/Penyok)', 13),
('hp', 'Layar / LCD', 1),
('hp', 'Touchscreen', 2),
('hp', 'Speaker', 3),
('hp', 'Mic', 4),
('hp', 'Kamera Depan', 5),
('hp', 'Kamera Belakang', 6),
('hp', 'Wi-Fi', 7),
('hp', 'Bluetooth', 8),
('hp', 'Port Charging', 9),
('hp', 'Baterai', 10),
('hp', 'Tombol Volume', 11),
('hp', 'Tombol Power', 12),
('hp', 'Kondisi Bodi (Lecet/Retak)', 13);
```

### Tabel 13: `sales_transactions` — Header Transaksi POS (Retail/Servis)

```sql
CREATE TABLE sales_transactions (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  sale_number     TEXT NOT NULL UNIQUE,      -- Contoh: POS-20260410-001
  sale_type       TEXT NOT NULL DEFAULT 'retail', -- 'retail', 'service', 'mixed'
  customer_id     INTEGER,
  service_id      INTEGER,                    -- optional: link ke servis jika transaksi gabungan
  status          TEXT NOT NULL DEFAULT 'draft',
  subtotal        REAL NOT NULL DEFAULT 0,
  discount        REAL NOT NULL DEFAULT 0,
  tax             REAL NOT NULL DEFAULT 0,
  grand_total     REAL NOT NULL DEFAULT 0,
  paid_total      REAL NOT NULL DEFAULT 0,
  change_amount   REAL NOT NULL DEFAULT 0,
  payment_status  TEXT NOT NULL DEFAULT 'belum_bayar', -- 'belum_bayar','dp','lunas','refund'
  payment_method  TEXT,
  notes           TEXT,
  cashier_id      INTEGER NOT NULL,
  paid_at         TEXT,
  voided_at       TEXT,
  created_at      TEXT DEFAULT (datetime('now','localtime')),
  updated_at      TEXT DEFAULT (datetime('now','localtime')),
  FOREIGN KEY (customer_id) REFERENCES customers(id),
  FOREIGN KEY (service_id) REFERENCES services(id),
  FOREIGN KEY (cashier_id) REFERENCES users(id)
);
```

### Tabel 14: `sales_items` — Detail Item Transaksi POS

```sql
CREATE TABLE sales_items (
  id                  INTEGER PRIMARY KEY AUTOINCREMENT,
  sale_id             INTEGER NOT NULL,
  inventory_id        INTEGER,
  item_type           TEXT NOT NULL DEFAULT 'inventory', -- 'inventory' / 'custom'
  item_name           TEXT NOT NULL,
  sku_snapshot        TEXT,
  category_snapshot   TEXT,
  unit                TEXT NOT NULL DEFAULT 'pcs',
  quantity            INTEGER NOT NULL DEFAULT 1,
  buy_price           REAL NOT NULL DEFAULT 0,           -- snapshot modal
  sell_price          REAL NOT NULL DEFAULT 0,           -- snapshot jual
  discount            REAL NOT NULL DEFAULT 0,
  line_total          REAL NOT NULL DEFAULT 0,
  serial_number       TEXT,
  is_service_fee      INTEGER NOT NULL DEFAULT 0,
  notes               TEXT,
  created_at          TEXT DEFAULT (datetime('now','localtime')),
  updated_at          TEXT DEFAULT (datetime('now','localtime')),
  FOREIGN KEY (sale_id) REFERENCES sales_transactions(id) ON DELETE CASCADE,
  FOREIGN KEY (inventory_id) REFERENCES inventory(id)
);
```

### Tabel 15: `sales_payments` — Riwayat Pembayaran per Transaksi

```sql
CREATE TABLE sales_payments (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  sale_id         INTEGER NOT NULL,
  method          TEXT NOT NULL,
  amount          REAL NOT NULL,
  reference_no    TEXT,
  notes           TEXT,
  received_by     INTEGER NOT NULL,
  paid_at         TEXT DEFAULT (datetime('now','localtime')),
  created_at      TEXT DEFAULT (datetime('now','localtime')),
  updated_at      TEXT DEFAULT (datetime('now','localtime')),
  FOREIGN KEY (sale_id) REFERENCES sales_transactions(id) ON DELETE CASCADE,
  FOREIGN KEY (received_by) REFERENCES users(id)
);
```

---

## Proposed Changes — Per Modul

### Modul 0: Foundation & Core

> Setup dasar yang menjadi fondasi seluruh aplikasi.

#### [NEW] `includes/config.php`
- Konstanta global: `APP_NAME`, `APP_VERSION`, `BASE_URL`, `DB_PATH`, `UPLOAD_PATH`
- Timezone setting: `Asia/Jakarta`
- Session configuration
- Error reporting settings (dev vs production mode)

#### [NEW] `includes/db.php`
- PDO connection singleton ke SQLite
- Auto-create database & semua tabel jika file `.db` belum ada (first-run setup)
- Insert default data (admin user, settings, checklist templates, WA templates)
- Helper functions: `query()`, `queryOne()`, `insert()`, `update()`, `delete()`
- Default admin credentials: `admin` / `admin123` (wajib ganti saat pertama kali)

#### [NEW] `includes/auth.php`
- `login($username, $password)` — Verifikasi via `password_verify()`
- `logout()` — Destroy session
- `currentUser()` — Return data user aktif
- `isLoggedIn()` — Check session
- `requireRole($roles)` — Middleware role check

#### [NEW] `includes/helpers.php`
- `formatRupiah($amount)` — Format ke "Rp 300.000"
- `formatDate($date)` — Format ke "10 Apr 2026, 14:30"
- `generateServiceNumber()` — Generate "SRV-20260410-001"
- `generateSlug($text)` — Slug untuk filename
- `sanitize($input)` — XSS prevention
- `jsonResponse($data, $code)` — Standard JSON API response
- `logAudit($action, $table, $id, $old, $new)` — Audit trail helper
- `resizeImage($path, $maxWidth)` — Resize foto upload

#### [NEW] `includes/middleware.php`
- Check session validity di setiap request
- Redirect ke login jika belum auth
- Role-based page access control

#### [NEW] `includes/wa-helper.php`
- `generateWALink($phone, $message)` — Generate `https://wa.me/62xxx?text=...` link
- `generateStatusMessage($service, $templateEvent)` — Generate pesan berdasarkan template event
- Template placeholders: `{nama}`, `{no_servis}`, `{unit}`, `{status}`, `{toko}`
- Fungsi untuk bulk generate link reminder maintenance
- **100% gratis**, tanpa API key, tanpa library tambahan

#### [NEW] `assets/css/style.css`
- **Design System:** Modern dark theme dengan accent color biru/cyan
- CSS Custom Properties untuk theming
- Component styles: cards, buttons, forms, tables, badges, modals
- Responsive layout (sidebar + content area)
- Smooth transitions & micro-animations
- Typography: Google Fonts (Inter)

#### [NEW] `assets/css/print.css`
- CSS `@media print` untuk layout cetak nota & invoice
- Hide sidebar, navbar, dan elemen non-print
- Layout optimized untuk kertas A4
- Ukuran font & spacing yang sesuai untuk cetak

#### [NEW] `assets/js/app.js`
- Sidebar toggle (mobile responsive)
- Global toast notification system
- AJAX helper wrapper (fetch API)
- Confirmation dialog utility
- Search/filter utility untuk tabel

#### [NEW] `templates/header.php`, `sidebar.php`, `footer.php`
- Shared layout components
- Sidebar navigation dengan highlight halaman aktif
- Role-based menu visibility (admin lihat semua, teknisi hanya workshop, kasir hanya kasir+laporan)
- Notification bell (low stock alerts, barang belum diambil)

#### [NEW] `.htaccess`
- Deny access ke folder `database/`
- Deny access ke folder `includes/`
- Protect `.db` files dari download langsung

---

### Modul 1: Front-Office & Perlindungan Hukum

#### [NEW] `login.php`
- Form login (username + password)
- Redirect ke dashboard setelah sukses
- Branding & logo toko

#### [NEW] `index.php` — Dashboard
- **Statistik Ringkasan:** Total servis aktif, selesai hari ini, menunggu part, pendapatan hari ini
- **Grafik Mini:** Tren servis 7 hari terakhir (Chart.js bar chart)
- **Quick Actions:** Tombol "Servis Baru", "Cek Garansi"
- **Daftar Servis Terbaru:** 10 servis terakhir dengan status badge
- **Alert:** Barang >90 hari belum diambil, stok menipis

#### [NEW] `input-servis.php` — Form Penerimaan Barang
- **Step 1 — Data Pelanggan:** Autocomplete nama pelanggan (cari dari database), atau input baru
- **Step 2 — Data Unit:** Tipe, brand, model, SN/IMEI, password unit
- **Step 3 — Checklist Kondisi:** Dynamic checklist berdasarkan `device_type` dari `checklist_templates`. Setiap item punya opsi: Baik / Rusak / Tidak ada. Kolom catatan per item
- **Step 4 — Foto Kondisi:** Multi-photo upload (camera capture dari HP/tablet admin). Preview grid foto. Compress & resize otomatis sebelum upload
- **Step 5 — Keluhan & Diagnosa:** Textarea keluhan pelanggan. Textarea diagnosa awal
- **Step 6 — T&C & Tanda Tangan:**
  - Modal popup Syarat & Ketentuan (isi dari `settings.tc_text`)
  - Checkbox "Saya setuju"
  - **Signature Pad** canvas untuk tanda tangan pelanggan
  - Tombol "Simpan" hanya aktif jika sudah tanda tangan
- **Step 7 — Simpan & Cetak:**
  - Generate `service_number`
  - Generate QR Code (berisi URL: `cetak-nota.php?id=xxx` atau plain text service_number)
  - Auto-print nota penerimaan (thermal)
  - Kirim WA konfirmasi penerimaan ke pelanggan

#### [NEW] `assets/js/service-form.js`
- Multi-step form wizard logic
- Signature Pad initialization & save to base64
- Camera capture API (`navigator.mediaDevices.getUserMedia`)
- Photo preview, crop area
- Checklist dynamic loading via AJAX
- Form validation per step

#### [NEW] `pelanggan.php` — Manajemen Pelanggan
- Tabel daftar pelanggan dengan search & pagination
- Detail pelanggan: riwayat semua servis
- Edit data pelanggan
- Quick WhatsApp link (wa.me)

---

### Modul 2: Inventory & Traceability

#### [NEW] `inventory.php` — Manajemen Stok
- **Tabel Stok:** Daftar part dengan filter kategori, search nama, sort by stok
- **Badge Stok Alert:** Merah jika stok ≤ min_stock
- **Modal Tambah Part:** Form input part baru (nama, kategori, merk, HPP, harga jual, stok awal, lokasi rak)
- **Modal Edit Part:** Update harga, stok minimum
- **Modal Stok Masuk:** Input pembelian baru — jumlah, harga modal baru, nomor nota supplier. Otomatis update stok & rata-rata HPP
- **Modal Stok Adjust:** Koreksi manual stok (dengan alasan wajib — untuk audit)
- **Riwayat Pergerakan Stok:** Per-item log (masuk, keluar, koreksi) dengan referensi ke servis terkait

#### [NEW] `assets/js/inventory.js`
- CRUD operations via fetch API
- Real-time search & filter
- Modal form handling
- Stock badge color logic

#### [NEW] `api/inventory.php`
- `GET` — List semua inventory (dengan filter & search)
- `POST` — Tambah part baru
- `PUT` — Update part
- `POST /stock-in` — Input stok masuk
- `POST /stock-adjust` — Koreksi stok
- `GET /logs?id=x` — Riwayat pergerakan stok per item
- `GET /low-stock` — Daftar part dengan stok menipis (untuk dashboard alert)

---

### Modul 3: Workshop (Proses Kerja Teknisi)

#### [NEW] `workshop.php` — Kanban Board Status Servis
- **Kanban View:** Drag-and-drop cards antar kolom status: `Antrian → Dicek → Menunggu Part → Dikerjakan → Selesai → Siap Diambil`
- **Card Info:** No. servis, nama pelanggan, unit, prioritas (badge warna), assigned teknisi
- **List View (alternatif):** Tabel sortable dengan semua data
- **Filter:** Berdasarkan teknisi, prioritas, tanggal
- **Tombol WA:** Setiap perubahan status menampilkan tombol "Kirim WA" yang membuka wa.me link dengan pesan otomatis
- **Detail Panel:** Klik card → slide panel dari kanan:
  - Info lengkap servis
  - Assign/reassign teknisi
  - Log pengerjaan (teknisi bisa tambah catatan)
  - Input spare part yang dipakai + SN part
  - Update estimasi biaya
  - Tombol kirim update WA manual

#### [NEW] `assets/js/workshop.js`
- Kanban board rendering (vanilla JS drag & drop)
- Status update via AJAX
- Detail panel slide-in/out animation
- Spare part picker (search dari inventory)
- SN input field per part

#### [NEW] `api/workshop.php`
- `GET` — List servis aktif (grouped by status)
- `PUT /status` — Update status servis → generate wa.me link untuk notifikasi
- `POST /log` — Tambah log pengerjaan
- `POST /add-part` — Tambah spare part ke servis (+ SN, update stok)
- `DELETE /remove-part` — Hapus part dari servis (return stok)
- `PUT /assign` — Assign teknisi

> [!NOTE]
> **WhatsApp via wa.me (Gratis):** Setiap kali status berubah, sistem men-generate link `wa.me` dengan pesan pre-filled. User/admin tinggal klik tombol "Kirim WA" → otomatis buka WhatsApp Web/App dengan pesan siap kirim. Tidak perlu API key, tidak ada biaya.

---

### Modul 4: Billing & Finance (Print Reguler)

#### [NEW] `kasir.php` — Kasir & Pembayaran
- **Cari Servis:** Input no. servis / scan QR code
- **Detail Invoice:**
  - Biaya jasa (editable)
  - Daftar spare part + harga jual masing-masing
  - Subtotal, diskon, grand total
  - **Internal view (admin only):** Modal part, margin per item
- **Metode Bayar:** Cash / Transfer / QRIS
- **DP (Uang Muka):** Bisa bayar sebagian, status "DP"
- **Pelunasan:** Sisa bayar dari DP
- **Cetak Invoice/Nota:** Browser print (A4/reguler) via `window.print()` + `print.css`
- **Update status otomatis** ke "Diambil" setelah lunas

#### [NEW] `assets/js/kasir.js`
- QR Scanner integration (opsional, pakai kamera)
- Invoice preview & calculation
- Payment flow logic
- Print trigger

#### [NEW] `laporan.php` — Laporan Keuangan
- **Filter Periode:** Hari ini, minggu ini, bulan ini, custom range
- **Ringkasan Dashboard:**
  - Total pendapatan (jasa + part)
  - Total modal part terpakai
  - Total biaya operasional
  - **Laba Bersih** = Pendapatan - Modal Part - Biaya Operasional
- **Grafik:**
  - Pendapatan vs Pengeluaran (line chart, Chart.js)
  - Breakdown pendapatan per kategori part (pie chart)
  - Tren servis per bulan (bar chart)
- **Tabel Detail:** Semua transaksi dalam periode
- **Input Biaya Operasional:** Form input listrik, sewa, gaji, dll
- **Export:** Download laporan sebagai CSV

#### [NEW] `api/finance.php`
- `GET /summary?from=&to=` — Ringkasan keuangan
- `GET /transactions?from=&to=` — Detail transaksi
- `POST /expense` — Input biaya operasional
- `GET /expense?period=` — List biaya operasional per bulan
- `GET /export?from=&to=` — Export CSV

#### [NEW] `api/billing.php`
- `GET /invoice?service_id=` — Get invoice detail
- `POST /pay` — Proses pembayaran (update service)
- `GET /receipt?service_id=` — Get data untuk cetak nota

#### [NEW] POS Retail Aksesoris (Tanpa Nomor Servis)
- **Tujuan:** Menjadikan ServisKu juga sebagai mesin kasir penjualan aksesoris.
- **Skenario:** Customer beli barang saja (mouse, keyboard, charger, dll) tanpa proses servis.
- **Fitur Inti:**
  - Buat transaksi `sale_type='retail'`
  - Pilih customer (opsional, bisa walk-in)
  - Tambah multi-item dari inventory atau custom item
  - Snapshot harga jual/modal di `sales_items`
  - Pembayaran bertahap dicatat di `sales_payments`
  - Stok item inventory otomatis berkurang + catat ke `stock_transactions`
  - Catat pendapatan ke `finance_logs` dengan deskripsi transaksi retail
- **Integrasi Laporan:** Pendapatan dapat dipisah antara servis dan retail atau digabung total.

---

### Modul 5: After-Sales & CRM

#### [NEW] `garansi.php` — Manajemen Garansi
- **Cek Garansi:** Input no. servis → tampilkan info garansi (berlaku / expired)
- **Verifikasi SN:** Cek apakah SN part di unit masih sama dengan yang tercatat (untuk klaim palsu)
- **Klaim Garansi:** Buat servis baru linked ke servis lama (free of charge jika masih garansi)
- **Reminder Maintenance:**
  - List pelanggan yang sudah 6 bulan sejak servis terakhir
  - Tombol generate bulk wa.me links untuk reminder
  - **Cron job** (`cron/maintenance-reminder.php`): Setiap hari cek pelanggan yang due reminder, generate list link WA yang bisa diakses admin dari dashboard

#### [NEW] `api/services.php` (tambahan endpoint)
- `GET /warranty?service_number=` — Cek status garansi
- `GET /maintenance-due` — List pelanggan yang butuh reminder
- `POST /send-reminder` — Kirim WA reminder maintenance

---

### Modul 6: Keamanan & Audit

#### [NEW] `pengaturan.php` — Settings & User Management
- **Tab Profil Toko:** Nama, alamat, telepon, logo
- **Tab User Management (Admin only):**
  - Tambah/edit/deactivate user
  - Set role (Admin, Kasir, Teknisi)
  - Reset password
- **Tab WhatsApp:** Preview template pesan, test generate wa.me link
- **Tab Template WA:** Edit template pesan per trigger event (status change, reminder)
- **Tab Backup:** Manual trigger backup database, lihat daftar backup, restore
- **Tab Cetak:** Preview layout cetak nota & invoice
- **Tab T&C:** Edit teks Syarat & Ketentuan
- **Tab Checklist:** Kelola item checklist diagnosa

#### [NEW] `audit-log.php` — Audit Trail Viewer
- Tabel log semua perubahan data (siapa, kapan, apa yang diubah)
- Filter: berdasarkan user, tabel, tanggal
- Detail: view old data vs new data (JSON diff)
- **Admin only access**

#### [NEW] `cetak-nota.php` — Cetak Nota Universal
- Terima parameter `?id=service_id` atau scan QR
- Render nota dengan layout cetak A4/reguler
- Info nota: No. servis, data pelanggan, data unit, checklist, part & biaya, tanda tangan, T&C, QR code
- CSS `@media print` untuk styling kertas A4
- Tombol "Print" yang memanggil `window.print()`

#### [NEW] `cron/backup-db.php` — Auto Backup Database
- Copy file `servisku.db` ke folder `backups/` dengan timestamp
- Format nama: `servisku_backup_20260410_1430.db`
- Retain policy: simpan 7 backup terakhir, hapus yang lebih lama
- Bisa dijalankan via cron (`php cron/backup-db.php`) atau manual dari halaman Pengaturan
- Cron schedule: `0 2 * * *` (setiap jam 2 pagi)

#### [NEW] `cron/maintenance-reminder.php` — Auto Reminder
- Query pelanggan yang servis terakhirnya sudah ≥ `maintenance_reminder_days` (default 180 hari)
- Generate daftar wa.me links ke file/database
- Admin bisa lihat daftar ini dari dashboard dan klik satu-satu
- Cron schedule: `0 8 * * *` (setiap jam 8 pagi)

---

## Hak Akses per Role

| Halaman | Admin | Kasir | Teknisi |
|---------|-------|-------|---------|
| Dashboard | ✅ Full stats | ✅ Ringkasan kasir | ✅ Antrian saya |
| Input Servis | ✅ | ✅ | ❌ |
| Pelanggan | ✅ CRUD | ✅ View | ❌ |
| Inventory | ✅ Full | ✅ View only | ✅ View only |
| Workshop | ✅ Full | ✅ View only | ✅ Update status & log |
| Kasir | ✅ | ✅ | ❌ |
| Laporan | ✅ Full (+ laba/modal) | ✅ Pendapatan only | ❌ |
| Garansi | ✅ | ✅ | ✅ View only |
| Pengaturan | ✅ Full | ❌ | ❌ |
| Audit Log | ✅ | ❌ | ❌ |

---

## UI/UX Design Direction

### Visual Style
- **Theme:** Dark mode utama (background `#0f1117`), dengan opsi light mode
- **Accent Color:** Electric Blue `#3b82f6` + Cyan `#06b6d4`
- **Cards:** Glassmorphism cards dengan subtle border + backdrop blur
- **Typography:** Google Fonts — Inter (clean, modern, multi-language support)
- **Icons:** Lucide Icons (open source, ringan, konsisten)
- **Animations:** Smooth transitions (300ms ease), hover scale effects, slide-in panels
- **Layout:** Fixed sidebar (collapsible) + scrollable content area
- **Mobile:** Responsive — sidebar menjadi hamburger menu, tables menjadi cards

### Key UI Components
1. **Kanban Board** — Drag & drop cards dengan warna prioritas
2. **Multi-step Form** — Progress bar + step indicator untuk input servis
3. **Toast Notifications** — Slide-in dari kanan atas untuk feedback aksi
4. **Modal System** — Centered modals dengan backdrop blur
5. **Data Tables** — Sortable, searchable, paginated
6. **Status Badges** — Warna sesuai status (kuning=antrian, biru=dikerjakan, hijau=selesai)
7. **Signature Canvas** — Full-width canvas untuk tanda tangan

---

## Phased Development Roadmap

### Phase 1 — Foundation & Core (Estimasi: 2-3 hari)
1. Setup folder structure lengkap
2. Buat `db.php` dengan auto-create schema
3. Buat `config.php`, `auth.php`, `helpers.php`, `middleware.php`
4. Buat `style.css` design system (tokens, components)
5. Buat `templates/` (header, sidebar, footer)
6. Buat `login.php` fungsional
7. Buat `index.php` dashboard (dengan dummy data)
8. Buat `.htaccess` untuk proteksi

### Phase 2 — Modul 1: Front-Office (Estimasi: 2-3 hari)
1. Buat `input-servis.php` multi-step form
2. Integrate Signature Pad
3. Implement foto upload + camera capture
4. Implement dynamic checklist
5. Generate QR Code (phpqrcode)
6. Buat `cetak-nota.php` thermal print
7. Buat `pelanggan.php` CRUD
8. API endpoints: `api/services.php`, `api/customers.php`, `api/upload.php`, `api/signature.php`

### Phase 3 — Modul 2: Inventory (Estimasi: 1-2 hari)
1. Buat `inventory.php` full CRUD
2. Stok masuk, stok adjust, riwayat log
3. Low stock alert logic
4. API endpoints: `api/inventory.php`

### Phase 4 — Modul 3: Workshop (Estimasi: 2-3 hari)
1. Buat `workshop.php` kanban board
2. Drag & drop status update
3. Detail panel: log, part input, SN tracking
4. Implement wa.me link generator (`wa-helper.php`)
5. WA button on status change (generate wa.me link)
6. API endpoints: `api/workshop.php`

### Phase 5 — Modul 4: Billing & Finance (Estimasi: 2-3 hari)
1. Buat `kasir.php` invoice & payment
2. Buat `laporan.php` financial reports
3. Chart.js integration
4. Profit calculation logic
5. Input biaya operasional
6. Browser print layout (print.css)
7. Export CSV
8. API endpoints: `api/billing.php`, `api/finance.php`

### Phase 6 — Modul 5 & 6: After-Sales & Security (Estimasi: 1-2 hari)
1. Buat `garansi.php` warranty check & SN verify
2. Maintenance reminder system
3. Buat `pengaturan.php` settings management
4. Buat `audit-log.php` audit trail
5. Finalize role-based access control
6. Buat `cron/backup-db.php` auto-backup
7. Buat `cron/maintenance-reminder.php`
8. Backup management UI di Pengaturan

### Phase 7 — Polish & Testing (Estimasi: 1-2 hari)
1. Cross-browser testing
2. Mobile responsive testing
3. Print testing (58mm & 80mm)
4. Security review (SQL injection, XSS)
5. Default data seeding
6. Documentation

**Total estimasi: ~12-18 hari kerja**

---

## Verification Plan

### Automated Tests
- Test semua API endpoint dengan Postman / curl
- Test database auto-creation (hapus `.db`, refresh browser)
- Test role-based access (login sebagai admin, kasir, teknisi — verify menu & akses)
- Test cron scripts: `php cron/backup-db.php` dan `php cron/maintenance-reminder.php`

### Manual Verification
- [ ] Flow penerimaan barang end-to-end (input → photo → sign → cetak nota)
- [ ] Flow workshop (update status → wa.me link muncul → klik buka WA)
- [ ] Flow kasir (bayar → stok berkurang → laporan terupdate)
- [ ] Cetak nota & invoice via browser print (A4)
- [ ] Cek garansi + verifikasi SN part
- [ ] Audit log tercatat untuk setiap perubahan data
- [ ] Mobile responsive (test di HP)
- [ ] Login/logout security (session hijacking prevention)
- [ ] Auto-backup database terbuat di folder `backups/`
- [ ] Restore backup berfungsi dari halaman Pengaturan

### Browser Testing
- Chrome (primary)
- Firefox
- Safari (jika perlu)
- Mobile Chrome / Safari

---

## Keputusan yang Sudah Final ✅

| # | Topik | Keputusan |
|---|-------|----------|
| 1 | WhatsApp Gateway | **wa.me click-to-chat** (gratis, tanpa API key) |
| 2 | Bahasa | **Indonesia saja** |
| 3 | Cron Job | **Ya**, untuk auto-reminder maintenance & auto-backup DB |
| 4 | Print | **Browser print biasa** (A4/reguler), bukan thermal |
| 5 | Backup | **Auto-backup lokal** (daily rotating, simpan 7 terakhir) |
