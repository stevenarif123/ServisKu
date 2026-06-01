# WA_Gateway - WhatsApp Web Client Gateway untuk ServisKu

## Overview

WA_Gateway adalah service Node.js terpisah yang menjalankan klien WhatsApp Web (multi-device protocol) menggunakan library `whatsapp-web.js`. Service ini berfungsi sebagai jembatan antara aplikasi PHP ServisKu dan server WhatsApp, memungkinkan:

- **Pengiriman pesan otomatis** — notifikasi status servis, reminder maintenance, tanpa klik manual
- **Penerimaan pesan masuk** — pesan dari pelanggan diteruskan ke ServisKu via webhook
- **Manajemen sesi** — login via QR code, sesi persisten, auto-reconnect
- **Inbox 2 arah** — lihat dan balas chat langsung dari ServisKu

ServisKu PHP berkomunikasi dengan WA_Gateway melalui REST API lokal (`127.0.0.1:3001`). Gateway hanya listen di loopback interface sehingga tidak dapat diakses dari luar.

### Arsitektur

```
┌──────────────────────┐    HTTP/JSON     ┌────────────────┐
│   ServisKu PHP App   │◄───────────────►│   WA_Gateway   │
│   (Apache + PHP)     │  127.0.0.1:3001  │   (Node.js)    │
└──────────────────────┘                  └───────┬────────┘
                                                  │ WebSocket
                                                  ▼
                                          WhatsApp Servers
```

---

## Prerequisites

| Requirement | Minimum Version | Catatan |
|-------------|----------------|---------|
| Node.js | 18.x | Disarankan LTS terbaru |
| npm | 9.x | Bundled dengan Node.js |
| OS | Windows 10/11 | Dijalankan di Laragon |
| Disk space | ~300 MB | Untuk Chromium (auto-download) |
| RAM | ~300 MB | Saat gateway aktif |

Pastikan Node.js sudah terinstall dan tersedia di PATH:

```bash
node --version   # harus >= 18.x
npm --version    # harus >= 9.x
```

---

## Instalasi

### 1. Masuk ke direktori wa-gateway

```bash
cd d:\laragon\www\ServisKu\wa-gateway
```

### 2. Install dependencies

```bash
npm install
```

> Proses ini akan otomatis mendownload Chromium (~200 MB) yang dibutuhkan oleh whatsapp-web.js/Puppeteer.

### 3. Konfigurasi environment

```bash
copy .env.example .env
```

### 4. Generate auth token

Buka terminal dan jalankan perintah berikut untuk generate token 64-karakter hex:

```bash
node -e "console.log(require('crypto').randomBytes(32).toString('hex'))"
```

Salin output-nya dan paste ke file `.env` sebagai nilai `WA_AUTH_TOKEN`.

### 5. Konfigurasi PHP agar cocok

Di ServisKu, buka halaman **Pengaturan > WhatsApp Gateway** dan masukkan:

| Setting | Nilai |
|---------|-------|
| Mode WA Aktif | Aktif (1) |
| Gateway URL | `http://127.0.0.1:3001` |
| Gateway Token | _(token yang sama dari langkah 4)_ |

Atau langsung insert ke database:

```sql
INSERT OR REPLACE INTO settings (key, value) VALUES ('wa_gateway_enabled', '1');
INSERT OR REPLACE INTO settings (key, value) VALUES ('wa_gateway_url', 'http://127.0.0.1:3001');
INSERT OR REPLACE INTO settings (key, value) VALUES ('wa_gateway_token', 'TOKEN_ANDA_DISINI');
```

> **Penting:** Token di `.env` (WA_AUTH_TOKEN) dan di database PHP (wa_gateway_token) HARUS sama persis.

---

## Menjalankan Gateway

### Manual (Development)

```bash
# Mode production
node src/index.js

# Atau via npm script
npm start

# Mode development (auto-restart saat file berubah)
npm run dev
```

Gateway akan listen di `http://127.0.0.1:3001` dan menulis PID ke `.run/gateway.pid`.

### Dengan PM2 (Recommended untuk Production)

PM2 adalah process manager yang menjaga gateway tetap berjalan dan auto-restart jika crash.

```bash
# Install PM2 secara global
npm install -g pm2

# Start gateway
pm2 start src/index.js --name wa-gateway

# Simpan konfigurasi agar persist setelah reboot
pm2 save

# Setup auto-start saat Windows boot
npm install -g pm2-windows-startup
pm2-startup install
```

Perintah PM2 yang berguna:

```bash
pm2 status              # Lihat status semua proses
pm2 logs wa-gateway     # Lihat log real-time
pm2 restart wa-gateway  # Restart gateway
pm2 stop wa-gateway     # Stop gateway
pm2 delete wa-gateway   # Hapus dari PM2
```

### Dengan NSSM (Alternatif - Windows Service)

NSSM (Non-Sucking Service Manager) mendaftarkan gateway sebagai Windows Service native.

```bash
# Download NSSM dari https://nssm.cc lalu:

# Install sebagai service
nssm install WAGateway "C:\Program Files\nodejs\node.exe" "D:\laragon\www\ServisKu\wa-gateway\src\index.js"

# Set working directory
nssm set WAGateway AppDirectory "D:\laragon\www\ServisKu\wa-gateway"

# Set environment variables
nssm set WAGateway AppEnvironmentExtra "NODE_ENV=production"

# Set output log
nssm set WAGateway AppStdout "D:\laragon\www\ServisKu\wa-gateway\logs\service-stdout.log"
nssm set WAGateway AppStderr "D:\laragon\www\ServisKu\wa-gateway\logs\service-stderr.log"

# Start service
nssm start WAGateway
```

Perintah NSSM yang berguna:

```bash
nssm status WAGateway   # Cek status service
nssm stop WAGateway     # Stop service
nssm restart WAGateway  # Restart service
nssm remove WAGateway   # Hapus service (confirm)
```

---

## Environment Variables

| Variable | Default | Deskripsi |
|----------|---------|-----------|
| `WA_AUTH_TOKEN` | _(wajib)_ | Token autentikasi 64-char hex, shared secret dengan PHP |
| `PORT` | `3001` | Port Express server |
| `PHP_WEBHOOK_URL` | `http://127.0.0.1/ServisKu/api/wa-webhook.php` | URL webhook untuk notifikasi pesan masuk ke PHP |
| `RATE_LIMIT_MS` | `3000` | Jeda minimum antar pesan keluar (milidetik) |
| `QUEUE_MAX_SIZE` | `1000` | Kapasitas maksimum antrian pesan keluar |

---

## API Endpoints

Semua endpoint memerlukan header autentikasi:

```
Authorization: Bearer <WA_AUTH_TOKEN>
```

| Method | Endpoint | Deskripsi |
|--------|----------|-----------|
| `GET` | `/api/status` | Status koneksi WhatsApp, info akun, queue stats |
| `GET` | `/api/qr` | Ambil QR code (data URI PNG) untuk login |
| `POST` | `/api/session/start` | Mulai sesi baru (generate QR) |
| `POST` | `/api/session/logout` | Logout dan hapus kredensial sesi |
| `POST` | `/api/send/text` | Kirim pesan teks |
| `POST` | `/api/send/media` | Kirim pesan media (gambar, PDF, dll) |
| `GET` | `/api/send/status/:clientMessageId` | Cek status pengiriman pesan |
| `GET` | `/api/chats` | Daftar chat aktif |
| `GET` | `/api/chats/:chatId/messages` | Riwayat pesan dalam satu chat |
| `GET` | `/api/contacts` | Daftar kontak WhatsApp |

Untuk detail lengkap request/response format, lihat design document di `.kiro/specs/whatsapp-web-client-integration/design.md`.

---

## Troubleshooting

### Gateway tidak mau start

**Port sudah digunakan:**
```
Error: listen EADDRINUSE: address already in use 127.0.0.1:3001
```
Solusi: Cek proses yang menggunakan port 3001 dan matikan, atau ubah `PORT` di `.env`.
```bash
netstat -ano | findstr :3001
taskkill /PID <pid> /F
```

**Node.js version terlalu rendah:**
```
SyntaxError: Unexpected token '?.'
```
Solusi: Update Node.js ke versi 18 atau lebih baru.
```bash
node --version
```

**File .env tidak ditemukan:**
Pastikan sudah copy `.env.example` ke `.env` dan isi `WA_AUTH_TOKEN`.

---

### QR code tidak muncul

**Chromium gagal download:**
```
ERROR: Failed to download Chromium
```
Solusi:
1. Pastikan koneksi internet stabil
2. Coba jalankan manual: `node node_modules/puppeteer/install.mjs`
3. Jika di belakang proxy, set `HTTP_PROXY` dan `HTTPS_PROXY` environment variable
4. Pastikan ada ~300 MB disk space tersedia

**QR expired terus-menerus:**
- QR code hanya valid ~30 detik. Pastikan scan segera setelah muncul.
- Jika terus expired, restart gateway dan coba lagi.

---

### Pesan tidak terkirim

**Token mismatch:**
```json
{"error": "unauthorized", "message": "Invalid or missing auth token"}
```
Solusi: Pastikan `WA_AUTH_TOKEN` di `.env` sama persis dengan `wa_gateway_token` di database ServisKu.

**Rate limiting:**
Pesan masuk antrian tapi lambat terkirim — ini normal. Default jeda 3 detik antar pesan untuk menghindari deteksi spam. Cek queue status via `GET /api/status`.

**Connection state bukan "connected":**
Pesan akan masuk antrian (queued) tapi tidak terkirim sampai status kembali `connected`. Cek status di halaman Admin WhatsApp ServisKu.

**Nomor tidak terdaftar di WhatsApp:**
Pesan akan gagal dengan reason `recipient_not_on_whatsapp`. Pastikan nomor tujuan aktif di WhatsApp.

---

### Akun di-banned

Jika Connection_State berubah ke `banned`:

1. **Jangan panik** — banned bisa bersifat sementara (24 jam) atau permanen
2. **Stop gateway** — `pm2 stop wa-gateway` atau `nssm stop WAGateway`
3. **Hapus sesi** — delete folder `.sessions/`
4. **Tunggu** — untuk banned sementara, tunggu 24-48 jam
5. **Ajukan banding** — buka https://www.whatsapp.com/contact/banned untuk request review
6. **Evaluasi penggunaan** — kurangi volume pesan, tambah jeda, hindari pesan berulang identik

**Pencegahan:**
- Jangan kirim lebih dari 200 pesan/hari
- Variasikan isi pesan (jangan copy-paste identik)
- Jangan kirim ke nomor yang tidak kenal/tidak pernah chat
- Gunakan jeda minimum 3 detik (atau lebih) antar pesan
- Hindari broadcast massal

---

## Security Notes

### Loopback Only
Gateway hanya listen di `127.0.0.1` — tidak dapat diakses dari jaringan luar. Ini memastikan hanya aplikasi di mesin yang sama yang dapat berkomunikasi dengan gateway.

### Token Authentication
Setiap request ke API harus menyertakan token di header `Authorization: Bearer <token>`. Token adalah shared secret 64-karakter hex antara PHP dan Node.js.

### Session Files
- Kredensial sesi WhatsApp disimpan di `.sessions/` (di luar document root Apache)
- Folder ini sudah di-`.gitignore` — jangan pernah commit ke version control
- Tidak ada endpoint API yang mengekspos isi kredensial
- Saat logout, semua file kredensial dihapus permanen

### Best Practices
- Jangan share token via channel yang tidak aman
- Rotasi token secara berkala (generate baru, update di kedua sisi)
- Backup `.sessions/` hanya jika diperlukan, simpan terenkripsi
- Monitor log di `logs/` untuk aktivitas mencurigakan

---

## Struktur Direktori

```
wa-gateway/
├── .env                    # Konfigurasi (JANGAN commit)
├── .env.example            # Template konfigurasi
├── .gitignore              # Exclude .sessions, .env, logs, node_modules
├── package.json            # Dependencies dan scripts
├── README.md               # Dokumentasi ini
├── src/
│   ├── index.js            # Entry point Express app
│   ├── config.js           # Environment config loader
│   ├── routes/
│   │   ├── status.js       # GET /api/status
│   │   ├── qr.js           # GET /api/qr
│   │   ├── send.js         # POST /api/send/text, /api/send/media
│   │   ├── chats.js        # GET /api/chats, /api/chats/:id/messages
│   │   ├── contacts.js     # GET /api/contacts
│   │   └── session.js      # POST /api/session/start, /api/session/logout
│   ├── services/
│   │   ├── whatsapp.js     # WhatsApp client wrapper (singleton)
│   │   ├── session-manager.js  # QR, auth, reconnection logic
│   │   ├── message-sender.js   # Outbound queue + rate limiting
│   │   ├── message-listener.js # Incoming message handler + webhook
│   │   └── phone-utils.js      # Phone number normalization
│   ├── middleware/
│   │   └── auth.js         # Token validation middleware
│   └── utils/
│       ├── logger.js       # Winston logger with daily rotation
│       └── queue.js        # In-memory queue with persistence
├── .sessions/              # WhatsApp session credentials (gitignored)
├── .run/
│   └── gateway.pid         # PID file untuk lifecycle management
├── logs/                   # Daily rotated log files (gitignored)
└── media/                  # Temporary media storage
```

---

## Perintah Berguna

```bash
# Cek apakah gateway berjalan
curl http://127.0.0.1:3001/api/status -H "Authorization: Bearer TOKEN"

# Generate token baru
node -e "console.log(require('crypto').randomBytes(32).toString('hex'))"

# Lihat log hari ini
type logs\gateway-2025-01-01.log

# Hapus sesi (force re-login QR)
rmdir /s /q .sessions
mkdir .sessions

# Jalankan tests
npm test
```
