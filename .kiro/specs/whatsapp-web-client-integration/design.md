# Design Document: WhatsApp Web Client Integration

## Overview

Dokumen ini menjelaskan arsitektur teknis dan desain implementasi untuk integrasi WhatsApp Web Client aktif di ServisKu. Fitur ini menggantikan pendekatan pasif `wa.me` link dengan gateway Node.js yang menjalankan klien WhatsApp Web multi-device, memungkinkan pengiriman pesan otomatis tanpa interaksi manual.

## Architecture

### High-Level Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                        LARAGON (Windows)                         │
│                                                                  │
│  ┌──────────────────────┐       HTTP/JSON        ┌────────────┐ │
│  │   ServisKu PHP App   │◄─────────────────────►│ WA_Gateway │ │
│  │   (Apache + PHP)     │   127.0.0.1:3001      │  (Node.js) │ │
│  │                      │                        │            │ │
│  │  ┌────────────────┐  │   POST /api/send       │ whatsapp-  │ │
│  │  │wa-gateway-     │  │   GET  /api/status     │ web.js     │ │
│  │  │client.php      │──┼──►GET  /api/qr         │            │ │
│  │  └────────────────┘  │   POST /api/logout     │ Puppeteer/ │ │
│  │                      │   GET  /api/chats      │ Chromium   │ │
│  │  ┌────────────────┐  │                        │            │ │
│  │  │wa-helper.php   │  │   Webhook callback:    │ Sessions   │ │
│  │  │(fallback mode) │  │   POST /api/wa/webhook │ stored in  │ │
│  │  └────────────────┘  │◄──────────────────────│ .sessions/ │ │
│  │                      │                        │            │ │
│  │  ┌────────────────┐  │                        └────────────┘ │
│  │  │SQLite DB       │  │                                       │
│  │  │(servisku.db)   │  │                                       │
│  │  └────────────────┘  │                                       │
│  └──────────────────────┘                                       │
└─────────────────────────────────────────────────────────────────┘
                                    │
                                    │ WebSocket (multi-device protocol)
                                    ▼
                        ┌───────────────────────┐
                        │  WhatsApp Servers      │
                        │  (Meta Infrastructure) │
                        └───────────────────────┘
```

### Component Breakdown

| Component | Technology | Responsibility |
|-----------|-----------|----------------|
| ServisKu_App | PHP 8.x + Apache | UI, business logic, database, REST client ke gateway |
| WA_Gateway | Node.js 18+ | WhatsApp Web client, session management, message queue |
| WA_Bridge_API | Express.js (di WA_Gateway) | REST API endpoints untuk PHP |
| whatsapp-web.js | npm package | Library klien WhatsApp Web multi-device |
| SQLite | servisku.db | Persistent storage untuk logs, settings, templates |

### Technology Decision: whatsapp-web.js

Dipilih `whatsapp-web.js` (bukan Baileys) karena:
1. **Stabilitas**: Lebih mature, komunitas besar (60k+ GitHub stars)
2. **Dokumentasi**: Lebih lengkap dengan contoh use-case
3. **Multi-device support**: Sudah mendukung protokol multi-device terbaru
4. **Puppeteer-based**: Lebih reliable untuk QR code generation
5. **Media handling**: Built-in support untuk kirim/terima media

Trade-off: Membutuhkan Chromium (~200MB disk), lebih berat dari Baileys yang pure WebSocket.

---

## WA_Gateway Node.js Project Structure

```
wa-gateway/
├── package.json
├── .env                    # WA_AUTH_TOKEN, PORT, PHP_WEBHOOK_URL
├── .env.example
├── src/
│   ├── index.js            # Entry point, Express app setup
│   ├── config.js           # Environment config loader
│   ├── routes/
│   │   ├── status.js       # GET /api/status
│   │   ├── qr.js           # GET /api/qr
│   │   ├── send.js         # POST /api/send/text, POST /api/send/media
│   │   ├── chats.js        # GET /api/chats, GET /api/chats/:id/messages
│   │   ├── contacts.js     # GET /api/contacts
│   │   └── session.js      # POST /api/session/start, POST /api/session/logout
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
│       └── queue.js        # Simple in-memory queue with persistence
├── .sessions/              # WhatsApp session credentials (gitignored)
├── .run/
│   └── gateway.pid         # PID file for lifecycle management
├── logs/                   # Daily rotated log files
└── media/                  # Temporary media storage for send/receive
```

---

## WA_Bridge_API Endpoints

### Authentication

Semua endpoint memerlukan header:
```
Authorization: Bearer <WA_AUTH_TOKEN>
```

### Endpoints

#### 1. GET /api/status
Mengembalikan status koneksi WhatsApp.

**Response 200:**
```json
{
  "state": "connected",           // disconnected|qr_pending|authenticating|connected|reconnecting|banned
  "stateChangedAt": "2025-01-01T10:00:00Z",
  "account": {
    "phone": "6281234567890",
    "name": "Bengkel ServisKu",
    "profilePicUrl": "https://..."
  },
  "queue": {
    "pending": 3,
    "maxSize": 1000
  },
  "uptime": 3600
}
```

#### 2. GET /api/qr
Mengambil QR code untuk login.

**Response 200 (state=qr_pending):**
```json
{
  "qr": "data:image/png;base64,...",
  "qrRaw": "2@abc...",
  "expiresIn": 30,
  "pairingCode": "ABCD1234"    // optional, jika pairing code enabled
}
```

**Response 409 (state=connected):**
```json
{ "error": "already_connected", "message": "Session already active" }
```

#### 3. POST /api/session/start
Memulai sesi baru (generate QR).

**Response 200:**
```json
{ "state": "qr_pending", "message": "QR code ready for scanning" }
```

#### 4. POST /api/session/logout
Logout dan hapus kredensial.

**Response 200:**
```json
{ "state": "disconnected", "message": "Session destroyed" }
```

#### 5. POST /api/send/text
Kirim pesan teks.

**Request Body:**
```json
{
  "phone": "081234567890",
  "message": "Halo, servis Anda sudah selesai!",
  "clientMessageId": "uuid-from-php"
}
```

**Response 202:**
```json
{
  "status": "queued",
  "clientMessageId": "uuid-from-php",
  "waMessageId": null,
  "queuePosition": 5
}
```

#### 6. POST /api/send/media
Kirim pesan media.

**Request Body:**
```json
{
  "phone": "081234567890",
  "mediaBase64": "base64-encoded-data",
  "mimeType": "image/jpeg",
  "caption": "Foto kondisi unit",
  "clientMessageId": "uuid-from-php"
}
```

**Response 202:** (sama dengan send/text)

#### 7. GET /api/send/status/:clientMessageId
Cek status pengiriman pesan.

**Response 200:**
```json
{
  "clientMessageId": "uuid",
  "status": "sent",           // queued|sending|sent|delivered|read|failed
  "waMessageId": "3EB0...",
  "failureReason": null,
  "updatedAt": "2025-01-01T10:00:05Z"
}
```

#### 8. GET /api/chats
Daftar chat aktif.

**Query params:** `?limit=50&offset=0&search=keyword`

**Response 200:**
```json
{
  "chats": [
    {
      "chatId": "6281234567890@c.us",
      "name": "Budi Santoso",
      "phone": "6281234567890",
      "isGroup": false,
      "lastMessage": "Kapan bisa diambil?",
      "lastMessageAt": "2025-01-01T09:30:00Z",
      "unreadCount": 2
    }
  ],
  "total": 150
}
```

#### 9. GET /api/chats/:chatId/messages
Riwayat pesan dalam satu chat.

**Query params:** `?limit=50&before=messageId`

**Response 200:**
```json
{
  "messages": [
    {
      "id": "3EB0...",
      "from": "6281234567890@c.us",
      "body": "Kapan bisa diambil?",
      "type": "chat",
      "timestamp": 1704067800,
      "fromMe": false,
      "hasMedia": false,
      "ack": 3
    }
  ]
}
```

#### 10. GET /api/contacts
Daftar kontak WhatsApp.

**Response 200:**
```json
{
  "contacts": [
    {
      "id": "6281234567890@c.us",
      "name": "Budi Santoso",
      "phone": "6281234567890",
      "isMyContact": true
    }
  ]
}
```

---

## Database Schema Changes

### Tabel Baru: `wa_sessions`

```sql
CREATE TABLE IF NOT EXISTS wa_sessions (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    account_phone   TEXT,
    account_name    TEXT,
    profile_pic_url TEXT,
    state           TEXT NOT NULL DEFAULT 'disconnected',
    state_changed_at TEXT DEFAULT (datetime('now','localtime')),
    started_by      INTEGER NOT NULL,
    started_at      TEXT DEFAULT (datetime('now','localtime')),
    disconnected_at TEXT,
    FOREIGN KEY (started_by) REFERENCES users(id)
);
```

### Tabel Baru: `wa_risk_acknowledgments`

```sql
CREATE TABLE IF NOT EXISTS wa_risk_acknowledgments (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id         INTEGER NOT NULL,
    disclaimer_version TEXT NOT NULL DEFAULT '1.0',
    accepted_at     TEXT DEFAULT (datetime('now','localtime')),
    FOREIGN KEY (user_id) REFERENCES users(id)
);
```

### Tabel Baru: `wa_message_queue`

```sql
CREATE TABLE IF NOT EXISTS wa_message_queue (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    client_message_id   TEXT NOT NULL UNIQUE,
    phone               TEXT NOT NULL,
    message_type        TEXT NOT NULL DEFAULT 'text',
    body                TEXT,
    media_path          TEXT,
    mime_type           TEXT,
    caption             TEXT,
    status              TEXT NOT NULL DEFAULT 'pending',
    wa_message_id       TEXT,
    failure_reason      TEXT,
    retry_count         INTEGER NOT NULL DEFAULT 0,
    max_retries         INTEGER NOT NULL DEFAULT 3,
    trigger_event       TEXT,
    customer_id         INTEGER,
    service_id          INTEGER,
    created_by          INTEGER,
    created_at          TEXT DEFAULT (datetime('now','localtime')),
    sent_at             TEXT,
    updated_at          TEXT DEFAULT (datetime('now','localtime')),
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    FOREIGN KEY (service_id) REFERENCES services(id),
    FOREIGN KEY (created_by) REFERENCES users(id)
);
CREATE INDEX IF NOT EXISTS idx_wa_mq_status ON wa_message_queue(status);
CREATE INDEX IF NOT EXISTS idx_wa_mq_client_id ON wa_message_queue(client_message_id);
```

### Modifikasi Tabel: `communication_logs`

Tambah kolom baru:
```sql
ALTER TABLE communication_logs ADD COLUMN wa_message_id TEXT;
ALTER TABLE communication_logs ADD COLUMN chat_id TEXT;
ALTER TABLE communication_logs ADD COLUMN from_phone TEXT;
ALTER TABLE communication_logs ADD COLUMN media_path TEXT;
ALTER TABLE communication_logs ADD COLUMN failure_reason TEXT;
ALTER TABLE communication_logs ADD COLUMN received_at TEXT;
```

### Settings Baru

| Key | Default | Description |
|-----|---------|-------------|
| `wa_gateway_enabled` | `0` | Toggle mode WA aktif (1) vs wa.me fallback (0) |
| `wa_gateway_url` | `http://127.0.0.1:3001` | Base URL WA_Gateway |
| `wa_gateway_token` | _(generated)_ | Auth token untuk WA_Bridge_API |
| `wa_auto_send` | `1` | Kirim otomatis saat trigger event |
| `wa_rate_limit_ms` | `3000` | Jeda antar pesan (ms) |
| `wa_queue_max_size` | `1000` | Maks antrian pesan |

---

## PHP-Side Implementation

### File Baru: `includes/wa-gateway-client.php`

```php
<?php
/**
 * ServisKu - WA Gateway REST Client
 * Berkomunikasi dengan WA_Gateway Node.js service
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

/**
 * Cek apakah WA Gateway mode aktif
 */
function wa_gateway_enabled(): bool {
    return get_setting('wa_gateway_enabled', '0') === '1';
}

/**
 * Panggil WA_Bridge_API
 */
function wa_gateway_request(string $method, string $endpoint, array $data = []): ?array {
    $baseUrl = get_setting('wa_gateway_url', 'http://127.0.0.1:3001');
    $token   = get_setting('wa_gateway_token', '');
    $timeout = 10; // seconds

    $url = rtrim($baseUrl, '/') . $endpoint;

    $opts = [
        'http' => [
            'method'  => $method,
            'header'  => "Content-Type: application/json\r\n" .
                         "Authorization: Bearer {$token}\r\n",
            'timeout' => $timeout,
            'ignore_errors' => true,
        ]
    ];

    if ($method === 'POST' && !empty($data)) {
        $opts['http']['content'] = json_encode($data);
    }

    $context  = stream_context_create($opts);
    $response = @file_get_contents($url, false, $context);

    if ($response === false) {
        return null; // Gateway unreachable
    }

    return json_decode($response, true);
}

/**
 * Ambil status koneksi WA Gateway
 */
function wa_gateway_status(): ?array {
    return wa_gateway_request('GET', '/api/status');
}

/**
 * Ambil QR code untuk login
 */
function wa_gateway_get_qr(): ?array {
    return wa_gateway_request('GET', '/api/qr');
}

/**
 * Mulai sesi baru
 */
function wa_gateway_start_session(): ?array {
    return wa_gateway_request('POST', '/api/session/start');
}

/**
 * Logout sesi
 */
function wa_gateway_logout(): ?array {
    return wa_gateway_request('POST', '/api/session/logout');
}

/**
 * Kirim pesan teks via gateway
 */
function wa_gateway_send_text(string $phone, string $message, ?string $clientMessageId = null): ?array {
    if (!$clientMessageId) {
        $clientMessageId = generate_uuid();
    }
    return wa_gateway_request('POST', '/api/send/text', [
        'phone'           => $phone,
        'message'         => $message,
        'clientMessageId' => $clientMessageId,
    ]);
}

/**
 * Kirim media via gateway
 */
function wa_gateway_send_media(string $phone, string $mediaPath, string $mimeType, ?string $caption = null): ?array {
    $mediaBase64 = base64_encode(file_get_contents($mediaPath));
    return wa_gateway_request('POST', '/api/send/media', [
        'phone'           => $phone,
        'mediaBase64'     => $mediaBase64,
        'mimeType'        => $mimeType,
        'caption'         => $caption,
        'clientMessageId' => generate_uuid(),
    ]);
}

/**
 * Cek status pengiriman pesan
 */
function wa_gateway_message_status(string $clientMessageId): ?array {
    return wa_gateway_request('GET', "/api/send/status/{$clientMessageId}");
}

/**
 * Generate UUID v4
 */
function generate_uuid(): string {
    $data = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}
```

### Modifikasi: `includes/wa-helper.php`

Fungsi `generateWALinkForService()` akan dimodifikasi untuk menggunakan gateway jika aktif:

```php
function sendOrGenerateWALink(array $service, string $event): ?string {
    $message = generateWAMessage($service, $event);
    if ($message === null) return null;

    $phone = $service['customer_phone'] ?? ($service['phone'] ?? '');
    if (empty($phone)) return null;

    // Coba kirim via gateway jika aktif
    if (wa_gateway_enabled()) {
        require_once __DIR__ . '/wa-gateway-client.php';
        $status = wa_gateway_status();

        if ($status && ($status['state'] ?? '') === 'connected') {
            $result = wa_gateway_send_text($phone, $message);
            if ($result && isset($result['status'])) {
                // Log dengan status queued
                logCommunication(
                    (int)($service['customer_id'] ?? 0),
                    (int)($service['id'] ?? 0),
                    $event,
                    $message
                );
                return 'sent'; // Indikator bahwa pesan sudah dikirim
            }
        }
    }

    // Fallback ke wa.me link
    logCommunication(
        (int)($service['customer_id'] ?? 0),
        (int)($service['id'] ?? 0),
        $event,
        $message
    );
    return generateWALink($phone, $message);
}
```

---

## Frontend Pages

### 1. Halaman Admin WhatsApp (`whatsapp-admin.php`)

Fitur:
- Disclaimer + Risk Acknowledgment (pertama kali)
- QR Code display dengan auto-refresh
- Connection status indicator (warna + label)
- Tombol Start Session / Logout
- Info akun terhubung (nomor, nama, foto)
- Diagnostik: gateway status, queue size, uptime

### 2. Halaman Inbox WhatsApp (`whatsapp-inbox.php`)

Fitur:
- Daftar chat (sidebar kiri) dengan search
- Area percakapan (kanan) dengan bubble messages
- Input box untuk balas pesan teks
- Tombol attach media
- Badge unread count
- Auto-link ke customer jika nomor cocok

### 3. Status Indicator (Global Header)

Di `templates/header.php`, tambahkan indikator kecil:
- 🟢 Connected
- 🟡 Reconnecting
- 🔴 Disconnected
- ⛔ Banned

Polling setiap 10 detik via AJAX ke `api/wa-status.php`.

---

## Security Design

### Token Authentication
- Token di-generate saat pertama kali setup (random 64-char hex)
- Disimpan di tabel `settings` key `wa_gateway_token`
- Juga disimpan di `wa-gateway/.env` sebagai `WA_AUTH_TOKEN`
- WA_Gateway hanya listen di `127.0.0.1` (tidak accessible dari luar)

### Session Credential Storage
- Disimpan di `wa-gateway/.sessions/` (di luar document root Apache)
- File permission: Windows ACL restricted ke user Laragon
- Tidak ter-commit ke git (`.gitignore`)
- Endpoint API tidak pernah mengekspos isi kredensial

### RBAC
| Action | Owner | Admin | Kasir | Teknisi |
|--------|-------|-------|-------|---------|
| Scan QR / Manage Session | ✅ | ✅ | ❌ | ❌ |
| View Inbox | ✅ | ✅ | ✅ | ❌ |
| Send Manual Message | ✅ | ✅ | ✅ | ❌ |
| View WA Settings | ✅ | ✅ | ❌ | ❌ |
| Auto-send (system) | ✅ | ✅ | ✅ | ✅ |

---

## Lifecycle Management (Windows)

### Option 1: PM2 (Recommended)
```bash
npm install -g pm2
npm install -g pm2-windows-startup
pm2 start wa-gateway/src/index.js --name wa-gateway
pm2 save
pm2-startup install
```

### Option 2: NSSM
```bash
nssm install WAGateway "C:\Program Files\nodejs\node.exe" "D:\laragon\www\ServisKu\wa-gateway\src\index.js"
nssm set WAGateway AppDirectory "D:\laragon\www\ServisKu\wa-gateway"
nssm start WAGateway
```

### PID File
WA_Gateway menulis PID ke `wa-gateway/.run/gateway.pid` saat start.
PHP dapat mengecek apakah proses hidup via:
```php
function wa_gateway_is_running(): bool {
    $pidFile = BASE_PATH . '/wa-gateway/.run/gateway.pid';
    if (!file_exists($pidFile)) return false;
    $pid = (int) file_get_contents($pidFile);
    // Windows: tasklist check
    exec("tasklist /FI \"PID eq {$pid}\" 2>NUL", $output);
    return count($output) > 1;
}
```

---

## Message Flow Diagrams

### Auto-send on Status Change

```
[Operator ubah status servis]
        │
        ▼
[services.php → update status]
        │
        ▼
[wa-helper.php → sendOrGenerateWALink()]
        │
        ├── wa_gateway_enabled() === true?
        │       │
        │       ▼ YES
        │   [wa-gateway-client.php → wa_gateway_send_text()]
        │       │
        │       ▼
        │   [HTTP POST → WA_Gateway /api/send/text]
        │       │
        │       ▼
        │   [Message queued → rate limited → sent via WhatsApp]
        │       │
        │       ▼
        │   [communication_logs: status=queued → sent]
        │
        └── NO (fallback)
                │
                ▼
            [generateWALink() → wa.me URL → user clicks manually]
```

### Incoming Message Flow

```
[WhatsApp Server → pesan masuk]
        │
        ▼
[WA_Gateway Message_Listener]
        │
        ▼
[HTTP POST → ServisKu /api/wa/webhook]
        │
        ▼
[api/wa-webhook.php]
        │
        ├── Normalize phone → match customer_id
        │
        ├── Insert communication_logs (direction=incoming)
        │
        └── Create notification for operator
```

---

## Rate Limiting & Anti-Ban Strategy

1. **Message delay**: Minimum 3 detik antar pesan (configurable)
2. **Daily limit**: Soft limit 200 pesan/hari (warning di UI)
3. **Typing simulation**: Kirim typing indicator 1-2 detik sebelum pesan
4. **Random delay jitter**: ±500ms random pada setiap delay
5. **Batch cooldown**: Setelah 20 pesan berturut-turut, pause 60 detik
6. **No broadcast**: Tidak ada fitur broadcast massal (high ban risk)

---

## Fallback Mechanism

```
┌─────────────────────────────────────────────┐
│           Decision Tree per Request          │
├─────────────────────────────────────────────┤
│                                             │
│  wa_gateway_enabled = false?                │
│       └── YES → Use wa.me link (current)    │
│                                             │
│  wa_gateway_enabled = true?                 │
│       └── Gateway reachable?                │
│              └── NO → Log failed + wa.me    │
│              └── YES → state=connected?     │
│                     └── NO → Queue + wa.me  │
│                     └── YES → Send via API  │
│                                             │
└─────────────────────────────────────────────┘
```

---

## File Changes Summary

### New Files
| File | Purpose |
|------|---------|
| `wa-gateway/` (entire directory) | Node.js WA Gateway service |
| `includes/wa-gateway-client.php` | PHP REST client untuk WA_Gateway |
| `whatsapp-admin.php` | Halaman admin WA (QR, status, settings) |
| `whatsapp-inbox.php` | Halaman inbox chat 2 arah |
| `api/wa-status.php` | API endpoint status WA untuk polling |
| `api/wa-webhook.php` | Webhook receiver untuk pesan masuk |
| `api/wa-send.php` | API endpoint kirim pesan manual |
| `assets/js/whatsapp-admin.js` | JS untuk QR polling, status update |
| `assets/js/whatsapp-inbox.js` | JS untuk chat UI, real-time messages |

### Modified Files
| File | Changes |
|------|---------|
| `includes/wa-helper.php` | Tambah `sendOrGenerateWALink()`, modifikasi flow |
| `includes/db.php` | Tambah migrasi tabel baru + kolom baru |
| `includes/config.php` | Tambah konstanta `WA_GATEWAY_PATH` |
| `templates/header.php` | Tambah WA status indicator |
| `pengaturan.php` | Tambah section pengaturan WhatsApp Gateway |
| `api/services.php` | Panggil `sendOrGenerateWALink()` saat status change |
| `cron/maintenance-reminder.php` | Gunakan gateway untuk kirim reminder |

---

## Dependencies

### Node.js (WA_Gateway)
```json
{
  "dependencies": {
    "whatsapp-web.js": "^1.26.0",
    "express": "^4.18.2",
    "qrcode": "^1.5.3",
    "winston": "^3.11.0",
    "winston-daily-rotate-file": "^4.7.1",
    "dotenv": "^16.3.1",
    "uuid": "^9.0.0"
  },
  "devDependencies": {
    "nodemon": "^3.0.2"
  }
}
```

### System Requirements
- Node.js >= 18.x
- Chromium (auto-downloaded by puppeteer via whatsapp-web.js)
- ~300MB additional disk space
- ~150MB RAM saat idle, ~300MB saat aktif
