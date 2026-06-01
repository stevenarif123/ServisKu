# 🛠️ Dokumen Pengembangan: Service Manager (PHP + SQLite)

## 1. Arsitektur Database (SQLite)
Karena SQLite adalah file-based, pastikan folder database memiliki izin akses (permission) yang tepat. Berikut adalah skema tabel utama untuk mendukung fitur yang kamu inginkan:

| Nama Tabel | Deskripsi Utama |
|---|---|
| `users` | Role: Admin, Kasir, Teknisi. |
| `customers` | Nama, No. WA, Alamat. |
| `inventory` | Nama part, Merk, HPP (Harga Modal), Harga Jual, Stok. |
| `services` | Unit, Keluhan, Kondisi Fisik, Status, Digital Signature, T&C Agreement. |
| `service_details` | Relasi part yang digunakan dalam satu servis + Serial Number Part. |
| `finance_logs` | Catatan pengeluaran operasional (Listrik, Sewa, dll). |

## 2. Struktur Folder Proyek
Agar mudah di-deploy (tinggal copy-paste folder), gunakan struktur sederhana:

```plaintext
/servis-app
├── /assets (css, js, images)
├── /uploads (foto kondisi fisik unit)
├── /database
│   └── service_pro.db  <-- Database kamu di sini
├── /includes (koneksi db, fungsi wa, fungsi cetak)
├── index.php (dashboard)
├── input-servis.php
├── kasir.php
└── laporan.php
```

## 3. Logika Fitur Unggulan (Poin 1 & 2)

### A. Proteksi Hukum (Poin 1)
- Untuk tanda tangan digital, kamu bisa gunakan library JS ringan seperti Signature Pad.
- **Logika:** Hasil tanda tangan dikonversi ke format Base64 lalu simpan ke kolom signature di tabel services.
- **T&C:** Tampilkan modal pop-up syarat dan ketentuan sebelum tombol "Simpan" aktif.

### B. Traceability Serial Number (Poin 2)
Saat teknisi menambahkan spare part ke dalam daftar servis:

```sql
-- Contoh query input part ke detail servis
INSERT INTO service_details (service_id, part_id, used_sn, cost_price, sell_price)
VALUES (101, 5, 'SN-BATT-99021', 250000, 450000);
```
**Catatan:** Menyimpan cost_price (harga modal) saat transaksi terjadi itu WAJIB. Supaya kalau tahun depan harga part naik, laporan keuangan tahun ini tetap akurat berdasarkan harga beli saat itu.

## 4. Perhitungan Keuangan Akurat
Aplikasi kamu akan menghitung Laba Bersih dengan rumus:
$$Laba = \sum (Harga Jual Jasa + Harga Jual Part) - \sum (Modal Part) - \sum (Biaya Operasional)$$

## 5. Implementasi Cetak & QR
- **Cetak Nota:** Gunakan library `window.print()` di CSS untuk mengatur layout kertas thermal (lebar 58mm atau 80mm).
- **QR Code:** Gunakan library PHP sederhana (seperti `phpqrcode`) untuk mengubah ID Servis menjadi QR Code agar mudah di-scan saat pengambilan.