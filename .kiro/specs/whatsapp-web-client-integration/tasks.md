# Implementation Plan: WhatsApp Web Client Integration

## Overview

Implementasi integrasi WhatsApp Web Client aktif di ServisKu menggunakan arsitektur gateway: Node.js service (WA_Gateway) dengan whatsapp-web.js + Express.js, berkomunikasi dengan PHP app via REST API lokal. Implementasi dibagi menjadi 6 fase: setup infrastruktur, core gateway, PHP integration layer, frontend pages, integrasi trigger, dan final wiring.

## Tasks

- [x] 1. WA_Gateway Project Setup & Infrastructure
  - [x] 1.1 Create WA_Gateway project structure and package.json
    - Create `wa-gateway/` directory with subdirectories: `src/`, `src/routes/`, `src/services/`, `src/middleware/`, `src/utils/`, `.sessions/`, `.run/`, `logs/`, `media/`
    - Create `package.json` with dependencies: whatsapp-web.js, express, qrcode, winston, winston-daily-rotate-file, dotenv, uuid
    - Create `.env.example` with WA_AUTH_TOKEN, PORT, PHP_WEBHOOK_URL, RATE_LIMIT_MS, QUEUE_MAX_SIZE
    - Create `.gitignore` for `.sessions/`, `.env`, `logs/`, `node_modules/`, `.run/`
    - _Requirements: 1.1, 1.2, 1.3, 15.1_

  - [x] 1.2 Implement config loader and logger utility
    - Create `src/config.js` - load environment variables with defaults (PORT=3001, RATE_LIMIT_MS=3000, QUEUE_MAX_SIZE=1000)
    - Create `src/utils/logger.js` - Winston logger with daily rotation to `logs/gateway-YYYY-MM-DD.log`, 30-day retention
    - _Requirements: 12.2, 1.2_

  - [x] 1.3 Implement auth middleware for token validation
    - Create `src/middleware/auth.js` - validate `Authorization: Bearer <token>` header against `WA_AUTH_TOKEN` env var
    - Return HTTP 401 with JSON error if token missing or invalid
    - _Requirements: 1.4, 1.5_

  - [x] 1.4 Create Express app entry point with PID file management
    - Create `src/index.js` - Express app setup, apply auth middleware to all `/api/*` routes, listen on `127.0.0.1:PORT`
    - Write PID to `.run/gateway.pid` on start, remove on graceful shutdown
    - Register SIGINT/SIGTERM handlers for cleanup
    - _Requirements: 1.2, 15.3_

- [x] 2. WA_Gateway Core Services
  - [x] 2.1 Implement phone number normalization utility
    - Create `src/services/phone-utils.js` - normalize Indonesian phone numbers (strip +, leading 0→62, validate format)
    - Match logic from PHP `formatPhoneWA()` in `includes/helpers.php`
    - _Requirements: 6.3_

  - [x] 2.2 Implement WhatsApp client wrapper (singleton)
    - Create `src/services/whatsapp.js` - initialize whatsapp-web.js Client with LocalAuth strategy
    - Configure session storage path to `.sessions/`
    - Expose client instance, connection state, and event emitter
    - Handle client events: `qr`, `authenticated`, `auth_failure`, `ready`, `disconnected`
    - _Requirements: 1.3, 3.1, 3.4_

  - [x] 2.3 Implement session manager with QR and reconnection logic
    - Create `src/services/session-manager.js` - manage Connection_State transitions (disconnected→qr_pending→authenticating→connected→reconnecting→banned)
    - Implement QR code generation and auto-refresh on expiry
    - Implement exponential backoff reconnection (5s to 5min)
    - Handle credential invalidation (logout from phone → qr_pending)
    - Support optional pairing code (8-digit)
    - Log all state transitions
    - _Requirements: 3.1, 3.4, 3.5, 3.6, 3.7, 4.1, 4.2, 4.3, 4.5, 5.4, 13.6_

  - [x] 2.4 Implement outbound message queue with rate limiting
    - Create `src/utils/queue.js` - in-memory queue with configurable max size (default 1000)
    - Implement rate limiting: min 3s between messages, ±500ms jitter, batch cooldown (20 msgs → 60s pause)
    - Implement retry logic (max 3 retries with exponential backoff)
    - Track message status: queued→sending→sent→delivered→read→failed
    - Support idempotency via clientMessageId lookup
    - _Requirements: 6.2, 6.6, 6.7, 13.3_

  - [x] 2.5 Implement message sender service
    - Create `src/services/message-sender.js` - process queue items, send text and media via whatsapp-web.js
    - Validate recipient is on WhatsApp before sending
    - Handle typing indicator (1-2s before send)
    - Update message status on ACK events (sent/delivered/read)
    - Handle media size validation (reject >16MB)
    - _Requirements: 6.1, 6.2, 6.3, 6.4, 6.5, 7.1, 7.2, 7.3, 7.5_

  - [x] 2.6 Implement message listener and webhook dispatcher
    - Create `src/services/message-listener.js` - listen for incoming messages from whatsapp-web.js
    - Forward incoming messages to PHP webhook URL via HTTP POST
    - Include message data: id, from, body, type, timestamp, hasMedia, media data
    - Handle webhook delivery failures with retry
    - _Requirements: 9.1_

- [x] 3. WA_Bridge_API Express Routes
  - [x] 3.1 Implement status endpoint (GET /api/status)
    - Create `src/routes/status.js` - return Connection_State, stateChangedAt, account info, queue stats, uptime
    - _Requirements: 5.1_

  - [x] 3.2 Implement QR endpoint (GET /api/qr)
    - Create `src/routes/qr.js` - return QR code as data URI PNG + raw string + pairing code
    - Return 409 if already connected
    - _Requirements: 3.2_

  - [x] 3.3 Implement session management endpoints
    - Create `src/routes/session.js` - POST /api/session/start (initialize client, generate QR), POST /api/session/logout (destroy session, delete credentials)
    - Reject new session if already connected (single active session)
    - _Requirements: 3.1, 4.6, 10.4, 14.4_

  - [x] 3.4 Implement send endpoints (POST /api/send/text, POST /api/send/media, GET /api/send/status/:id)
    - Create `src/routes/send.js` - accept phone, message/media, clientMessageId
    - Return 202 with queued status
    - Return 413 for media >16MB
    - Return 423 if state=banned
    - Return 503 if queue full
    - Implement idempotency check on clientMessageId
    - _Requirements: 6.1, 6.2, 6.6, 7.1, 7.3, 13.1, 13.2, 13.3_

  - [x] 3.5 Implement chats and contacts endpoints
    - Create `src/routes/chats.js` - GET /api/chats (list with pagination, search), GET /api/chats/:chatId/messages (history with cursor pagination)
    - Create `src/routes/contacts.js` - GET /api/contacts (list all contacts)
    - _Requirements: 9.4, 11.1c, 11.1e_

- [x] 4. Checkpoint - WA_Gateway Complete
  - Ensure all tests pass, ask the user if questions arise.
  - Run `npm install` in wa-gateway directory and verify no errors
  - Verify Express app starts and responds to /api/status

- [x] 5. PHP Database Migrations
  - [x] 5.1 Add database migration for WA tables and columns
    - Modify `includes/db.php` - add migration to create tables: `wa_sessions`, `wa_risk_acknowledgments`, `wa_message_queue`
    - Add ALTER TABLE statements for `communication_logs` new columns: `wa_message_id`, `chat_id`, `from_phone`, `media_path`, `failure_reason`, `received_at`
    - Add indexes on `wa_message_queue(status)` and `wa_message_queue(client_message_id)`
    - _Requirements: 2.3, 3.5, 8.3, 9.2, 12.1_

  - [x] 5.2 Add WA Gateway settings to database
    - Insert default settings in migration: `wa_gateway_enabled`, `wa_gateway_url`, `wa_gateway_token`, `wa_auto_send`, `wa_rate_limit_ms`, `wa_queue_max_size`
    - Generate random 64-char hex token for `wa_gateway_token`
    - _Requirements: 1.6_

- [x] 6. PHP Integration Layer
  - [x] 6.1 Create wa-gateway-client.php REST client
    - Create `includes/wa-gateway-client.php` with functions: `wa_gateway_enabled()`, `wa_gateway_request()`, `wa_gateway_status()`, `wa_gateway_get_qr()`, `wa_gateway_start_session()`, `wa_gateway_logout()`, `wa_gateway_send_text()`, `wa_gateway_send_media()`, `wa_gateway_message_status()`, `generate_uuid()`
    - Implement timeout handling and error detection (gateway unreachable returns null)
    - _Requirements: 1.1, 1.6, 8.5_

  - [x] 6.2 Modify wa-helper.php with sendOrGenerateWALink function
    - Add `sendOrGenerateWALink(array $service, string $event): ?string` function
    - Implement decision tree: check gateway enabled → check gateway reachable → check connected → send via API or fallback to wa.me link
    - Log to communication_logs with appropriate status (queued/failed)
    - _Requirements: 8.1, 8.4, 8.5, 16.1, 16.2, 16.3_

  - [x] 6.3 Create PHP API endpoint for WA status polling
    - Create `api/wa-status.php` - return gateway status for frontend polling
    - Include connection state, account info, queue stats
    - Require authentication (session-based)
    - _Requirements: 5.1, 5.2_

  - [x] 6.4 Create PHP webhook endpoint for incoming messages
    - Create `api/wa-webhook.php` - receive POST from WA_Gateway with incoming message data
    - Validate webhook token (same WA_AUTH_TOKEN)
    - Normalize phone number and match to customer_id
    - Insert into communication_logs with direction='incoming'
    - _Requirements: 9.1, 9.2, 9.3_

  - [x] 6.5 Create PHP API endpoint for manual message sending
    - Create `api/wa-send.php` - accept phone, message, optional media, service_id, customer_id
    - Validate phone format before calling gateway
    - Validate media file exists if media_path provided
    - Log to communication_logs and audit_log
    - Return appropriate error for invalid phone or missing media
    - _Requirements: 6.1, 10.3, 13.4, 13.5_

  - [x] 6.6 Add WA_GATEWAY_PATH constant to config.php
    - Add `WA_GATEWAY_PATH` constant pointing to `wa-gateway/` directory
    - Add `wa_gateway_is_running()` function to check PID file
    - _Requirements: 15.3, 15.4_

- [x] 7. Checkpoint - PHP Integration Layer Complete
  - Ensure all tests pass, ask the user if questions arise.
  - Verify database migration runs without errors
  - Verify wa-gateway-client.php functions are callable

- [ ] 8. Frontend - WhatsApp Admin Page
  - [ ] 8.1 Create whatsapp-admin.php page structure
    - Create `whatsapp-admin.php` with layout: risk disclaimer section, QR code section, connection status section, account info section, diagnostics section
    - Implement role check (admin/owner only)
    - Check Risk_Acknowledgment status - show disclaimer if not accepted for current version
    - _Requirements: 2.1, 2.2, 2.4, 10.1_

  - [ ] 8.2 Implement risk acknowledgment UI and storage
    - Display disclaimer with: unofficial protocol nature, ToS violation risk, ban risk, official alternative mention
    - "Saya Mengerti dan Menerima Risiko" button
    - Store acknowledgment in `wa_risk_acknowledgments` table with user_id, version, timestamp
    - Block QR/send access if not acknowledged for latest version
    - _Requirements: 2.1, 2.2, 2.3, 2.4_

  - [ ] 8.3 Create whatsapp-admin.js for QR polling and status updates
    - Create `assets/js/whatsapp-admin.js`
    - Implement QR code polling (refresh every 30s while state=qr_pending)
    - Implement status polling (every 10s)
    - Handle session start/logout button actions
    - Display connection state with color indicators
    - Show gateway diagnostics (PID alive, port listening, version, queue size)
    - _Requirements: 3.3, 3.6, 5.2, 15.4_

- [ ] 9. Frontend - WhatsApp Inbox Page
  - [ ] 9.1 Create whatsapp-inbox.php page structure
    - Create `whatsapp-inbox.php` with layout: chat list sidebar (left), conversation area (right), reply input box
    - Implement role check (admin/owner/kasir)
    - Display risk warning banner
    - _Requirements: 9.4, 9.5, 2.5, 10.2_

  - [ ] 9.2 Create whatsapp-inbox.js for chat UI interactions
    - Create `assets/js/whatsapp-inbox.js`
    - Implement chat list loading with search and pagination
    - Implement conversation view with chronological message bubbles
    - Implement reply text input and send action
    - Implement media attachment button (file picker)
    - Show unread count badges
    - Auto-link customer names from database
    - Poll for new messages periodically
    - _Requirements: 9.4, 9.5, 9.6, 11.1a, 11.1b, 11.1c_

- [ ] 10. Frontend - Header Status Indicator & Settings
  - [ ] 10.1 Add WA status indicator to header template
    - Modify `templates/header.php` - add small WA connection indicator (🟢 Connected, 🟡 Reconnecting, 🔴 Disconnected, ⛔ Banned)
    - Add JS snippet for polling `api/wa-status.php` every 10s (only if wa_gateway_enabled)
    - _Requirements: 5.2, 5.3_

  - [ ] 10.2 Add WhatsApp Gateway section to settings page
    - Modify `pengaturan.php` - add "WhatsApp Gateway" section with toggles: Mode WA Aktif, Auto-send on triggers, Rate limit setting, Queue max size
    - Display token (masked) with regenerate button
    - Display gateway URL configuration
    - Add description of active mode vs wa.me fallback mode
    - _Requirements: 1.6, 16.4_

- [ ] 11. Checkpoint - Frontend Pages Complete
  - Ensure all tests pass, ask the user if questions arise.
  - Verify all pages render without PHP errors
  - Verify AJAX calls to api endpoints return expected responses

- [ ] 12. Integration with Existing Triggers
  - [ ] 12.1 Integrate WA send with service status change in services.php
    - Modify `api/services.php` - call `sendOrGenerateWALink()` when service status changes to a value with active template
    - Handle gateway unreachable gracefully (log failed, show wa.me fallback)
    - _Requirements: 8.1, 8.5_

  - [ ] 12.2 Integrate WA send with maintenance reminder cron
    - Modify `cron/maintenance-reminder.php` - use `sendOrGenerateWALink()` instead of generating wa.me links only
    - Respect `wa_auto_send` setting
    - _Requirements: 8.2, 8.4_

  - [ ] 12.3 Implement communication log UI with re-send capability
    - Add WA communication log view (can be part of existing communications page or whatsapp-admin.php)
    - Filter by status, date, customer
    - Re-send button for failed messages (creates new record with new client_message_id)
    - _Requirements: 12.3, 12.4_

  - [ ] 12.4 Implement banned state handling and auto-send disable
    - When state=banned: display error notification on admin page, halt all auto-send triggers
    - WA_Bridge_API returns 423 for all send requests when banned
    - _Requirements: 5.3, 13.2_

- [ ] 13. Final Wiring and Fallback Testing
  - [ ] 13.1 Wire fallback mechanism end-to-end
    - Verify `sendOrGenerateWALink()` correctly falls back to wa.me link when: gateway disabled, gateway unreachable, state not connected
    - Ensure UI buttons switch between "Kirim WA" (active) and "Buka WA" (fallback) based on gateway state
    - _Requirements: 16.1, 16.2, 16.3_

  - [ ] 13.2 Add out-of-scope feature labels in UI
    - Add "Tidak Tersedia" labels for out-of-scope features (voice/video calls, status/stories, group creation, view-once, emoji reactions, voice recording, channels)
    - Ensure no UI controls exist for triggering out-of-scope features
    - _Requirements: 11.2, 11.4_

  - [ ] 13.3 Create WA_Gateway lifecycle documentation
    - Create `wa-gateway/README.md` with: installation steps, Node.js version requirement, dependency install, PM2 setup commands, NSSM alternative, environment configuration, troubleshooting
    - _Requirements: 15.1, 15.2_

- [ ] 14. Final Checkpoint
  - Ensure all tests pass, ask the user if questions arise.
  - Verify WA_Gateway starts and responds to API calls
  - Verify PHP can communicate with gateway via wa-gateway-client.php
  - Verify fallback to wa.me works when gateway is offline
  - Verify role-based access control on all WA pages

## Notes

- Each task references specific requirements for traceability
- Checkpoints ensure incremental validation between major phases
- The design has no Correctness Properties section, so property-based tests are not included
- Unit tests and integration tests should be written as needed during implementation
- WA_Gateway must be started manually (`node src/index.js` or via PM2) for integration testing
- The `.sessions/` directory must be outside Apache document root for security
- Token in `.env` must match the value in SQLite `settings` table

## Task Dependency Graph

```json
{
  "waves": [
    { "id": 0, "tasks": ["1.1", "5.1"] },
    { "id": 1, "tasks": ["1.2", "1.3", "5.2"] },
    { "id": 2, "tasks": ["1.4", "2.1"] },
    { "id": 3, "tasks": ["2.2", "2.4", "6.6"] },
    { "id": 4, "tasks": ["2.3", "2.5", "2.6"] },
    { "id": 5, "tasks": ["3.1", "3.2", "3.3", "3.4", "3.5"] },
    { "id": 6, "tasks": ["6.1"] },
    { "id": 7, "tasks": ["6.2", "6.3", "6.4", "6.5"] },
    { "id": 8, "tasks": ["8.1", "8.2"] },
    { "id": 9, "tasks": ["8.3", "9.1"] },
    { "id": 10, "tasks": ["9.2", "10.1", "10.2"] },
    { "id": 11, "tasks": ["12.1", "12.2", "12.3", "12.4"] },
    { "id": 12, "tasks": ["13.1", "13.2", "13.3"] }
  ]
}
```
   