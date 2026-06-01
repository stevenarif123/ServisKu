# Requirements Document

## Introduction

Saat ini ServisKu hanya memiliki integrasi WhatsApp pasif berbasis tautan `wa.me` (lihat `includes/wa-helper.php`). Pengguna harus menekan tombol "Send" secara manual di WhatsApp setelah link dibuka. Pemilik bengkel ingin meningkatkannya menjadi *WhatsApp Web Client aktif* yang dapat:

1. Login menggunakan QR code (sama seperti WhatsApp Web di browser).
2. Mempertahankan sesi yang persisten sehingga tidak perlu scan ulang setiap kali aplikasi dibuka.
3. Mengirim pesan teks dan media secara otomatis (programmatically) dari ServisKu tanpa interaksi manual.
4. Menerima dan menampilkan pesan masuk, riwayat percakapan, dan daftar kontak/chat di dalam ServisKu.
5. Memicu pengiriman otomatis pada event yang sudah ada (status servis berubah, reminder maintenance, dll).

Karena PHP bersifat stateless dan tidak dapat memelihara koneksi WebSocket persisten ke server WhatsApp, fitur ini akan mengikuti arsitektur *gateway*: sebuah service Node.js terpisah (WA_Gateway) yang menjalankan klien WhatsApp Web (mis. `whatsapp-web.js` berbasis Puppeteer atau `Baileys` berbasis multi-device protocol), dan ServisKu PHP berkomunikasi dengan service tersebut melalui REST API lokal.

**Catatan risiko penting (akan ditegaskan dalam acceptance criteria):** WhatsApp Web automation menggunakan protokol yang tidak resmi dan melanggar [WhatsApp Terms of Service](https://www.whatsapp.com/legal/terms-of-service). Risikonya nyata: nomor WhatsApp dapat di-banned sementara atau permanen oleh Meta tanpa peringatan. Alternatif resmi adalah WhatsApp Business Cloud API (Meta) yang berbayar, berbasis template approval, dan tidak menggunakan QR login. Pemilik harus menerima risiko ini secara eksplisit sebelum fitur diaktifkan.

## Glossary

- **ServisKu_App**: Aplikasi PHP utama (folder `d:\laragon\www\ServisKu`) yang dijalankan di Laragon.
- **WA_Gateway**: Service Node.js terpisah yang menjalankan klien WhatsApp Web (multi-device protocol) dan mengekspos REST API lokal ke ServisKu_App.
- **WA_Bridge_API**: REST/JSON API HTTP yang disediakan oleh WA_Gateway pada `127.0.0.1:<port>` untuk dipanggil oleh ServisKu_App.
- **Session_Manager**: Komponen di WA_Gateway yang mengelola otentikasi QR code, penyimpanan kredensial multi-device, dan reconnection.
- **Message_Sender**: Komponen di WA_Gateway yang menerima permintaan kirim pesan dari WA_Bridge_API dan mengirim ke server WhatsApp.
- **Message_Listener**: Komponen di WA_Gateway yang menerima event pesan masuk dari server WhatsApp dan meneruskannya ke ServisKu_App.
- **Outbound_Queue**: Antrean pesan keluar yang dikelola WA_Gateway untuk menerapkan rate-limit dan retry.
- **Communication_Logger**: Mekanisme pencatatan ke tabel `communication_logs` yang sudah ada di ServisKu.
- **Operator**: Pengguna ServisKu (role Admin atau Owner) yang berwenang memindai QR dan mengelola sesi WhatsApp.
- **WA_Account**: Nomor WhatsApp milik bengkel yang ditautkan ke WA_Gateway melalui QR scan.
- **Risk_Acknowledgment**: Persetujuan eksplisit Operator atas risiko ToS WhatsApp, dicatat dengan timestamp dan user_id sebelum sesi pertama dibuat.
- **Connection_State**: Status sesi WhatsApp dengan nilai: `disconnected`, `qr_pending`, `authenticating`, `connected`, `reconnecting`, `banned`.
- **Chat**: Percakapan WhatsApp (1-on-1 atau grup), diidentifikasi dengan `chat_id` (mis. `628123@c.us` atau `123-456@g.us`).
- **Allowed_Feature_Set**: Subset fitur WhatsApp Web yang DI-DUKUNG oleh fitur ini (lihat Requirement 11). Frasa "100% fitur WhatsApp Web" diperjelas sebagai Allowed_Feature_Set.

## Requirements

### Requirement 1: Pemilihan Arsitektur dan Tech Stack

**User Story:** Sebagai pemilik bengkel, saya ingin tim teknis memilih arsitektur yang tepat untuk integrasi WhatsApp aktif, supaya implementasinya layak secara teknis di stack PHP/SQLite/Laragon.

#### Acceptance Criteria

1. THE ServisKu_App SHALL berkomunikasi dengan komponen WhatsApp melalui WA_Bridge_API berbasis HTTP/JSON, bukan dengan menjalankan klien WhatsApp langsung di proses PHP.
2. THE WA_Gateway SHALL berjalan sebagai service Node.js terpisah pada host yang sama (Laragon/Windows) dan SHALL listen pada interface loopback `127.0.0.1` saja secara default.
3. THE WA_Gateway SHALL menggunakan satu library WhatsApp Web client open-source berbasis multi-device protocol (`whatsapp-web.js` atau `Baileys`) yang dipilih dan didokumentasikan dalam design phase.
4. THE WA_Bridge_API SHALL mensyaratkan token autentikasi statis (shared secret) pada header `Authorization` untuk setiap request dari ServisKu_App.
5. IF token autentikasi tidak valid atau tidak ada, THEN THE WA_Bridge_API SHALL menolak request dengan HTTP 401.
6. THE ServisKu_App SHALL menyimpan konfigurasi WA_Gateway (base URL, token, timeout) di tabel `settings` atau file konfigurasi lokal yang tidak ter-commit ke version control.

### Requirement 2: Pengakuan Risiko ToS WhatsApp

**User Story:** Sebagai pemilik bengkel, saya ingin diberi tahu secara eksplisit tentang risiko banned sebelum fitur diaktifkan, supaya saya dapat membuat keputusan sadar.

#### Acceptance Criteria

1. WHEN Operator pertama kali membuka halaman aktivasi WhatsApp, THE ServisKu_App SHALL menampilkan disclaimer yang berisi: (a) sifat tidak resmi protokol, (b) potensi pelanggaran WhatsApp Terms of Service, (c) risiko banned sementara atau permanen, (d) alternatif resmi WhatsApp Business Cloud API.
2. THE ServisKu_App SHALL mensyaratkan Operator menekan tombol "Saya Mengerti dan Menerima Risiko" untuk membuat Risk_Acknowledgment sebelum fitur dapat dipakai.
3. THE ServisKu_App SHALL menyimpan Risk_Acknowledgment dengan field `user_id`, `accepted_at` (timestamp), dan `version` (versi disclaimer) di database.
4. IF Risk_Acknowledgment belum ada untuk versi disclaimer terbaru, THEN THE ServisKu_App SHALL memblokir akses ke endpoint kirim pesan otomatis dan halaman pemindaian QR.
5. THE ServisKu_App SHALL menampilkan banner peringatan kecil di setiap halaman yang menggunakan fitur WhatsApp aktif untuk mengingatkan status risiko.

### Requirement 3: Otentikasi via QR Code

**User Story:** Sebagai Operator, saya ingin login WhatsApp dengan memindai QR code dari aplikasi WhatsApp di ponsel saya, supaya saya tidak perlu memasukkan kredensial apapun.

#### Acceptance Criteria

1. WHEN Operator mengirim permintaan "mulai sesi baru" melalui ServisKu_App, THE WA_Gateway SHALL menginisialisasi klien WhatsApp dan SHALL menghasilkan QR code string.
2. THE WA_Bridge_API SHALL mengekspos endpoint untuk mengambil QR code terbaru dalam format data URI PNG dan/atau string mentah.
3. THE ServisKu_App SHALL menampilkan QR code tersebut sebagai gambar di halaman aktivasi WhatsApp dengan auto-refresh maksimal setiap 30 detik selama Connection_State adalah `qr_pending`.
4. WHEN Operator memindai QR code dengan WhatsApp di ponsel dan otentikasi berhasil, THE Session_Manager SHALL menyimpan kredensial sesi (multi-device keys) ke storage persisten lokal milik WA_Gateway.
5. WHEN otentikasi berhasil, THE WA_Gateway SHALL mengubah Connection_State menjadi `connected` dan SHALL mengembalikan informasi WA_Account (nomor, nama, foto profil URL) melalui WA_Bridge_API.
6. IF QR code expired sebelum dipindai, THEN THE Session_Manager SHALL menghasilkan QR code baru secara otomatis tanpa restart proses.
7. WHERE konfigurasi mengizinkan, THE Session_Manager SHALL mendukung pairing-code 8-digit sebagai alternatif QR code.

### Requirement 4: Sesi Persisten dan Reconnection

**User Story:** Sebagai Operator, saya ingin sesi WhatsApp tetap aktif setelah server di-restart, supaya saya tidak perlu scan QR berulang kali.

#### Acceptance Criteria

1. THE Session_Manager SHALL menyimpan kredensial multi-device di direktori lokal `wa-gateway/.sessions/<account-id>/` dengan permission file dibatasi pada user yang menjalankan WA_Gateway.
2. WHEN WA_Gateway start dan terdapat kredensial tersimpan yang valid, THE Session_Manager SHALL melanjutkan sesi tanpa meminta QR scan baru.
3. WHEN koneksi WebSocket ke server WhatsApp terputus karena gangguan jaringan, THE Session_Manager SHALL mencoba reconnect otomatis dengan exponential backoff dimulai dari 5 detik hingga maksimum 5 menit.
4. WHILE Connection_State adalah `reconnecting`, THE WA_Bridge_API SHALL menerima permintaan kirim pesan dan menyimpannya di Outbound_Queue, bukan menolaknya.
5. IF kredensial tersimpan ditolak oleh server WhatsApp (mis. di-logout dari ponsel), THEN THE Session_Manager SHALL mengubah Connection_State menjadi `qr_pending` dan SHALL menghapus kredensial yang tidak valid.
6. WHEN Operator menekan tombol "Logout" di ServisKu_App, THE WA_Bridge_API SHALL memutuskan sesi dan SHALL menghapus seluruh kredensial tersimpan.

### Requirement 5: Pemantauan Connection_State

**User Story:** Sebagai Operator, saya ingin melihat status koneksi WhatsApp secara real-time, supaya saya tahu apakah pesan otomatis sedang terkirim atau tertunda.

#### Acceptance Criteria

1. THE WA_Bridge_API SHALL mengekspos endpoint status yang mengembalikan Connection_State, timestamp perubahan terakhir, jumlah Outbound_Queue, dan informasi WA_Account.
2. THE ServisKu_App SHALL menampilkan indikator status WhatsApp (warna + label) di header halaman administrasi WhatsApp dengan polling maksimal setiap 10 detik.
3. WHEN Connection_State berubah menjadi `banned`, THE ServisKu_App SHALL menampilkan notifikasi error pada halaman administrasi WhatsApp dan SHALL menghentikan pemicu pesan otomatis.
4. THE WA_Gateway SHALL mencatat setiap transisi Connection_State ke log file lokal dengan timestamp.

### Requirement 6: Kirim Pesan Teks Programatik

**User Story:** Sebagai sistem ServisKu, saya ingin mengirim pesan teks WhatsApp tanpa interaksi manual Operator, supaya notifikasi servis selesai dan reminder dapat dikirim otomatis.

#### Acceptance Criteria

1. THE WA_Bridge_API SHALL mengekspos endpoint kirim pesan teks yang menerima parameter `phone` (nomor tujuan), `message` (isi teks), dan `client_message_id` (UUID dari ServisKu untuk idempotency).
2. WHEN endpoint kirim pesan teks dipanggil dengan parameter valid, THE Message_Sender SHALL mengantrikan pesan ke Outbound_Queue dan SHALL mengembalikan respons HTTP 202 dengan `wa_message_id` (jika tersedia) dan `status` awal `queued`.
3. THE Message_Sender SHALL menormalisasi nomor tujuan menggunakan aturan yang sama dengan `formatPhoneWA()` di `includes/helpers.php` sebelum mengirim.
4. IF nomor tujuan tidak terdaftar di WhatsApp, THEN THE Message_Sender SHALL mengubah status pesan menjadi `failed` dengan reason `recipient_not_on_whatsapp` dan SHALL melaporkannya ke ServisKu_App.
5. WHEN pesan terkirim dan diterima oleh server WhatsApp, THE Message_Sender SHALL mengubah status menjadi `sent` dan menyimpan `wa_message_id`.
6. WHEN ServisKu_App memanggil endpoint kirim dengan `client_message_id` yang sudah pernah diproses, THE Message_Sender SHALL mengembalikan hasil sebelumnya tanpa mengirim ulang (idempotency).
7. THE Outbound_Queue SHALL membatasi laju pengiriman ke maksimal 1 pesan per 3 detik per default untuk mengurangi risiko deteksi spam, dengan batas yang dapat dikonfigurasi.

### Requirement 7: Kirim Pesan Media

**User Story:** Sebagai Operator, saya ingin mengirim foto kondisi unit, foto kerusakan, dan PDF nota servis melalui WhatsApp, supaya pelanggan menerima dokumen lengkap.

#### Acceptance Criteria

1. THE WA_Bridge_API SHALL mengekspos endpoint kirim media yang menerima parameter `phone`, `media_url` atau `media_base64`, `mime_type`, `caption` (opsional), dan `client_message_id`.
2. THE Message_Sender SHALL mendukung pengiriman tipe media: `image/jpeg`, `image/png`, `image/webp`, `application/pdf`, `audio/ogg`, dan `video/mp4`.
3. IF ukuran media melebihi 16 MB (batas WhatsApp), THEN THE WA_Bridge_API SHALL menolak request dengan HTTP 413 dan reason `media_too_large`.
4. WHEN Operator memilih file foto kondisi servis dari ServisKu_App dan menekan "Kirim via WhatsApp", THE ServisKu_App SHALL mengirim file tersebut ke WA_Bridge_API menggunakan `media_base64` atau path lokal yang dapat diakses WA_Gateway.
5. THE Message_Sender SHALL melampirkan caption pada item media pertama jika caption diberikan.

### Requirement 8: Pemicu Otomatis dari Event ServisKu yang Sudah Ada

**User Story:** Sebagai pemilik bengkel, saya ingin pesan otomatis (status servis, reminder maintenance) langsung terkirim tanpa Operator menekan tombol, supaya pelanggan dapat info real-time.

#### Acceptance Criteria

1. WHEN status servis berubah ke nilai yang memiliki template aktif di tabel `wa_templates` (mis. `status_selesai`), THE ServisKu_App SHALL memanggil WA_Bridge_API untuk mengirim pesan menggunakan template tersebut.
2. WHEN cron `cron/maintenance-reminder.php` mengeksekusi reminder, THE ServisKu_App SHALL mengirim pesan reminder otomatis melalui WA_Bridge_API alih-alih hanya menghasilkan link `wa.me`.
3. THE ServisKu_App SHALL membuat record di `communication_logs` dengan `status='queued'` saat memanggil WA_Bridge_API dan SHALL mengupdate status menjadi `sent`, `failed`, atau `delivered` berdasarkan callback/polling status dari WA_Gateway.
4. WHERE pengaturan "kirim WA otomatis" di-disable oleh Owner, THE ServisKu_App SHALL kembali menggunakan link `wa.me` (perilaku saat ini) tanpa memanggil WA_Bridge_API.
5. IF WA_Bridge_API tidak dapat dihubungi (timeout atau connection refused), THEN THE ServisKu_App SHALL menyimpan record `communication_logs` dengan `status='failed'` dan reason `gateway_unreachable`, dan SHALL tetap menampilkan link `wa.me` sebagai fallback bagi Operator.

### Requirement 9: Penerimaan Pesan Masuk dan Riwayat Chat

**User Story:** Sebagai Operator, saya ingin melihat pesan masuk dari pelanggan dan riwayat percakapan di dalam ServisKu, supaya saya tidak perlu membuka aplikasi WhatsApp terpisah.

#### Acceptance Criteria

1. WHEN pesan masuk diterima oleh klien WhatsApp di WA_Gateway, THE Message_Listener SHALL meneruskan pesan ke ServisKu_App melalui salah satu mekanisme: webhook HTTP POST ke endpoint ServisKu, atau penyimpanan ke tabel buffer yang di-poll oleh ServisKu_App.
2. THE ServisKu_App SHALL menyimpan pesan masuk ke tabel `communication_logs` dengan `direction='incoming'`, `wa_message_id`, `chat_id`, `from_phone`, `body`, `media_path` (jika ada), dan `received_at`.
3. THE ServisKu_App SHALL menautkan otomatis pesan masuk ke `customer_id` jika `from_phone` cocok dengan nomor pelanggan terdaftar setelah normalisasi.
4. THE ServisKu_App SHALL menyediakan halaman "Inbox WhatsApp" yang menampilkan daftar Chat dengan pesan terbaru, jumlah pesan belum dibaca, dan pencarian berdasarkan nama/nomor.
5. WHEN Operator membuka satu Chat, THE ServisKu_App SHALL menampilkan riwayat pesan dari `communication_logs` dengan urutan kronologis dan SHALL menyediakan kotak balas pesan teks.
6. WHEN Operator mengirim balasan dari halaman Inbox, THE ServisKu_App SHALL memanggil WA_Bridge_API endpoint kirim pesan dan SHALL meng-append pesan ke tampilan Chat setelah respons `queued` diterima.

### Requirement 10: Otorisasi dan Kontrol Akses

**User Story:** Sebagai Owner, saya ingin hanya pengguna tertentu yang dapat mengelola sesi WhatsApp dan mengirim pesan manual, supaya nomor WA bengkel tidak disalahgunakan oleh staf.

#### Acceptance Criteria

1. THE ServisKu_App SHALL membatasi akses halaman aktivasi QR, halaman logout sesi, dan halaman pengaturan WA_Gateway hanya untuk role `admin` atau `owner`.
2. THE ServisKu_App SHALL membatasi akses halaman Inbox WhatsApp dan endpoint kirim pesan manual untuk role `admin`, `owner`, dan `kasir` sesuai konfigurasi role di `includes/auth.php`.
3. THE ServisKu_App SHALL mencatat setiap kirim pesan manual ke `audit_log` dengan `user_id`, `action='wa_send_manual'`, `target` (nomor tujuan), dan timestamp.
4. WHERE pengaturan "single active session" aktif, THE WA_Gateway SHALL menolak permintaan inisialisasi sesi baru selama Connection_State bukan `disconnected`.

### Requirement 11: Cakupan Fitur ("100% WhatsApp Web") - Allowed_Feature_Set

**User Story:** Sebagai pemilik bengkel, saya ingin tahu fitur WhatsApp Web mana yang DIDUKUNG dan mana yang TIDAK, supaya ekspektasi saya realistis dan tim teknis tidak overscope.

#### Acceptance Criteria

1. THE Allowed_Feature_Set SHALL mencakup fitur berikut sebagai IN-SCOPE: (a) kirim/terima pesan teks 1-on-1, (b) kirim/terima media gambar, PDF, audio voice note, dan video, (c) lihat daftar Chat dengan pesan terakhir, (d) kirim pesan ke grup yang sudah ada, (e) lihat daftar kontak yang ada di buku alamat WA_Account, (f) tanda terima pesan (sent/delivered/read receipts) jika diizinkan oleh privasi WhatsApp pengguna, (g) typing indicator outgoing saat ServisKu sedang mengirim balasan.
2. THE Allowed_Feature_Set SHALL mencantumkan fitur berikut sebagai OUT-OF-SCOPE pada rilis pertama: (a) panggilan suara/video, (b) update status/stories, (c) pembuatan/manajemen grup baru, (d) view-once messages, (e) reaksi emoji ke pesan, (f) pesan suara di-rekam langsung dari ServisKu_App (akan menggunakan upload file audio jadi alih-alih perekaman), (g) WhatsApp Channels.
3. THE design document SHALL menyebutkan secara eksplisit kapabilitas yang tersedia di library WhatsApp Web client yang dipilih dan SHALL menandai fitur Allowed_Feature_Set yang membutuhkan workaround.
4. WHEN Operator mengakses fitur yang berada di OUT-OF-SCOPE list melalui UI, THE ServisKu_App SHALL menampilkan label "Tidak Tersedia" dan SHALL tidak menampilkan kontrol untuk memicunya.

### Requirement 12: Logging dan Diagnostik

**User Story:** Sebagai pemilik bengkel, saya ingin riwayat lengkap pesan terkirim dan diagnostik error WA_Gateway, supaya saya dapat menelusuri masalah dengan cepat.

#### Acceptance Criteria

1. THE ServisKu_App SHALL menyimpan setiap kirim pesan keluar (otomatis atau manual) ke `communication_logs` dengan field minimum: `customer_id`, `service_id` (opsional), `direction='outgoing'`, `channel='whatsapp'`, `type` (event trigger), `message`, `status`, `wa_message_id` (opsional), `failure_reason` (opsional), `user_id`, `created_at`.
2. THE WA_Gateway SHALL menulis log operasional ke file `wa-gateway/logs/gateway-YYYY-MM-DD.log` dengan rotasi harian dan retensi minimum 30 hari.
3. THE ServisKu_App SHALL menyediakan halaman "Log Komunikasi WA" yang menampilkan `communication_logs` dengan filter status, tanggal, customer, dan tombol re-send untuk pesan berstatus `failed`.
4. WHEN Operator menekan tombol re-send, THE ServisKu_App SHALL membuat record baru di `communication_logs` dengan `client_message_id` baru, bukan menimpa record lama.

### Requirement 13: Penanganan Error dan Kondisi Tidak Diinginkan

**User Story:** Sebagai pemilik bengkel, saya ingin sistem tetap stabil dan terlacak ketika terjadi error WhatsApp, supaya pesan tidak hilang diam-diam.

#### Acceptance Criteria

1. IF WA_Bridge_API mengembalikan respons HTTP 5xx, THEN THE ServisKu_App SHALL menyimpan record `communication_logs` dengan `status='failed'` dan `failure_reason='gateway_error'` serta retry maksimum 3 kali dengan jeda eksponensial.
2. IF Connection_State adalah `banned`, THEN THE WA_Bridge_API SHALL menolak setiap permintaan kirim dengan HTTP 423 (Locked) dan reason `account_banned`.
3. IF Outbound_Queue mencapai batas maksimum (default 1000 pesan), THEN THE WA_Bridge_API SHALL menolak permintaan kirim baru dengan HTTP 503 dan reason `queue_full`.
4. IF nomor tujuan kosong atau format tidak valid setelah normalisasi, THEN THE ServisKu_App SHALL menolak request sebelum memanggil WA_Bridge_API dan menampilkan pesan error yang menyebutkan nomor yang bermasalah.
5. IF media yang akan dikirim tidak ditemukan di filesystem, THEN THE ServisKu_App SHALL menolak request dengan pesan error spesifik dan SHALL tidak memanggil WA_Bridge_API.
6. WHEN WA_Gateway mendeteksi sinyal banned dari server WhatsApp (mis. error code 401 multi-device handshake atau pesan stream:error), THE Session_Manager SHALL mengubah Connection_State ke `banned` dan SHALL menulis entry log khusus.

### Requirement 14: Keamanan Data Sesi

**User Story:** Sebagai pemilik bengkel, saya ingin kredensial sesi WhatsApp tersimpan aman, supaya pihak tidak berwenang tidak dapat menyalin sesi ke perangkat lain.

#### Acceptance Criteria

1. THE Session_Manager SHALL menyimpan kredensial sesi di luar `public_html`/document root web server.
2. THE WA_Gateway SHALL membatasi permission file kredensial ke pemilik proses (Windows: ACL hanya user Laragon; Linux: `0600`).
3. THE WA_Bridge_API SHALL tidak mengekspos endpoint untuk membaca isi kredensial sesi.
4. WHEN Operator menekan "Hapus Sesi dan Kredensial", THE Session_Manager SHALL menghapus seluruh file kredensial secara permanen dan SHALL mencatat aksi ke audit log.

### Requirement 15: Instalasi dan Lifecycle WA_Gateway di Laragon

**User Story:** Sebagai pemilik bengkel non-developer, saya ingin WA_Gateway mudah dijalankan saat Windows boot, supaya saya tidak perlu start manual setiap kali.

#### Acceptance Criteria

1. THE design document SHALL mendefinisikan langkah instalasi WA_Gateway pada Windows + Laragon, termasuk versi minimum Node.js, perintah install dependency, dan cara menjalankan service.
2. THE WA_Gateway SHALL dapat dijalankan sebagai background process Windows menggunakan salah satu mekanisme: `pm2-windows-service`, `nssm`, atau Windows Task Scheduler dengan trigger "At system startup".
3. THE WA_Gateway SHALL menulis PID file ke `wa-gateway/.run/gateway.pid` agar lifecycle dapat dikelola dari ServisKu_App.
4. THE ServisKu_App SHALL menyediakan halaman diagnostik yang menampilkan apakah WA_Gateway PID hidup, port ter-listen, dan versi WA_Gateway.

### Requirement 16: Konfigurasi Fallback ke wa.me

**User Story:** Sebagai pemilik bengkel, saya ingin tetap dapat menggunakan tautan wa.me yang sudah ada bila WA_Gateway sedang offline atau di-disable, supaya operasional toko tidak terhenti.

#### Acceptance Criteria

1. THE ServisKu_App SHALL mempertahankan fungsi `generateWALink()` di `includes/wa-helper.php` sebagai mekanisme fallback yang selalu tersedia.
2. WHERE WA_Gateway dimatikan atau pengaturan "Mode WA Aktif" di-disable, THE ServisKu_App SHALL menggunakan `generateWALink()` untuk seluruh tombol "Kirim WA" di UI.
3. WHEN WA_Gateway aktif dan Connection_State adalah `connected`, THE ServisKu_App SHALL mengganti tombol "Buka WA" yang menghasilkan link `wa.me` menjadi tombol "Kirim WA" yang memanggil WA_Bridge_API.
4. THE ServisKu_App SHALL mendokumentasikan toggle "Mode WA Aktif" di halaman Pengaturan dengan deskripsi singkat untung/rugi tiap mode.
