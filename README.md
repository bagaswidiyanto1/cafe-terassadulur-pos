# ☕ Cafe Terassadulur · POS

Sistem Point of Sale (POS) untuk **Cafe Terassadulur** berbasis **Laravel 13** + **Alpine.js** + **Tailwind CSS**.  
Dirancang untuk berjalan di laptop lokal sebagai server, lalu diakses dari HP/tablet dalam jaringan Wi-Fi yang sama.

![Dashboard Admin](docs/dashboard.png)

## 📸 Tangkapan Layar

| Layar Kasir (Desktop)            | Layar Kasir (Mobile)                   |
| -------------------------------- | -------------------------------------- |
| ![Kasir Desktop](docs/kasir.png) | ![Kasir Mobile](docs/kasir-mobile.png) |

| Papan Bar (KDS)          | Laporan Admin               |
| ------------------------ | --------------------------- |
| ![Bar KDS](docs/bar.png) | ![Laporan](docs/report.png) |

---

## ✨ Fitur Utama

### Layar Kasir (`/kasir`)

- Antarmuka cepat & interaktif **tanpa reload** (Alpine.js + Axios).
- Katalog menu dengan kategori, pencarian instan, dan modifier (wajib/opsional).
- Keranjang dengan Dine-in / Takeaway, nama/meja, catatan item, qty.
- **Tampilan responsif**: desktop (3 kolom), tablet (3 kolom lebih rapat), mobile (floating cart bar + bottom sheet).
- Verifikasi **PIN** untuk pembuat order dan penerima pembayaran.
- Pembayaran **Tunai**, **QRIS**, dan **Virtual Account BCA** (mode simulasi).
- Tab **Belum Bayar** (bill terbuka) dan **Bar/KDS** (Baru → Diproses → Selesai).
- Tiket selesai otomatis hilang dari papan Bar setelah pergantian hari bisnis (04:00 pagi).
- Tema Otomatis / Terang / Gelap.

### Panel Admin (`/admin`)

- **Login email + password** dengan rate limiting & proteksi role.
- **Dashboard**: filter periode (1–365 hari / kustom), perbandingan periode sebelumnya, omzet, transaksi, rata-rata, item terjual, bill terbuka, menu terlaris, jam ramai, metode bayar, kategori, kinerja crew.
- **Laporan**: 7 tab tanpa reload (Ringkasan, Penjualan Menu, Kategori, Metode Bayar, Crew, Jam & Hari, Void & Tidak Terbayar), ekspor CSV, cetak/PDF (filter tidak ikut tercetak).
- **Pesanan**: tabel Yajra DataTables server-side, detail audit, aksi **Void** / **Tandai Tidak Terbayar** dengan PIN Manager/Owner.
- **Bill Terbuka** dengan indikator umur bill.
- **CRUD** Kategori, Menu, Modifier, Crew & PIN (validasi unik, arsip/pulihkan, toggle habis/tersedia).
- **Pengaturan** outlet, pajak, metode bayar, awalan VA.
- **Log Aktivitas** dengan snapshot **sebelum → sesudah** tiap perubahan.
- Fitur **Isi/Hapus Data Contoh (12 bulan)** untuk uji laporan.

### Keamanan

- Login admin: email + password (hash), rate limit 5x per menit.
- PIN crew: hash (`Hash::make`), validasi PIN unik, larangan PIN umum (`0000`, `1111`, `1234`).
- CSRF protection di semua endpoint kasir & admin.
- UUID di seluruh tabel bisnis.
- Middleware `SecurityHeaders`, `AdminOnly`, `ShareAdminData`.
- Snapshot audit (`created_by`, `settled_by`, `closed_by`, `close_reason`).

---

## 🧱 Teknologi

| Lapisan  | Teknologi                                                  |
| -------- | ---------------------------------------------------------- |
| Backend  | Laravel 13, PHP 8.3+                                       |
| Database | MySQL 8 / MariaDB 10.2+ / PostgreSQL                       |
| Frontend | Alpine.js, Axios, SweetAlert2, Tom-Select, Tailwind CSS v4 |
| Tabel    | Yajra DataTables (server-side)                             |
| Build    | Vite                                                       |
| Lainnya  | Spatie Activitylog (terpasang), Carbon locale `id`         |

---

## 📁 Struktur Penting

```
app/
├── Http/
│   ├── Controllers/
│   │   ├── Auth/AdminLoginController.php
│   │   ├── Kasir/ (Catalog, Order, Payment, Bar, Pin)
│   │   └── Admin/ (Dashboard, Report, Order, Bill, Menu, Category, Modifier, Crew, Setting, Log)
│   └── Middleware/ (SecurityHeaders, AdminOnly, ShareAdminData)
├── Models/ (Order, OrderItem, Menu, Category, ModifierGroup, Modifier, User, Outlet, OutletSetting, ActivityLog)
├── Services/ (OrderService, ReportService)
└── Support/ (helpers.php, Pin.php)

database/
├── migrations/
└── seeders/DatabaseSeeder.php

resources/
├── css/ (app.css, kasir.css)
├── js/ (app.js, admin.js, kasir.js)
└── views/
    ├── auth/login.blade.php
    ├── kasir/app.blade.php
    ├── kasir/partials/cart.blade.php
    ├── admin/ (dashboard, reports, orders, bills, menus, categories, modifiers, users, settings, logs)
    └── layouts/admin.blade.php

routes/web.php
```

---

## 🚀 Instalasi

### 1. Prasyarat

- PHP **8.3+** dengan ekstensi standar Laravel (`pdo`, `mbstring`, `openssl`, `xml`, `curl`, `fileinfo`, `ctype`, `tokenizer`, `dom`, `filter`, `hash`, `pcre`, `session`).
- Composer, Node.js 18+, npm.
- MySQL / MariaDB / PostgreSQL.

### 2. Clone & Install

```bash
git clone https://github.com/<username>/cafe-terassadulur-pos.git
cd cafe-terassadulur-pos

composer install
npm install
```

### 3. Konfigurasi `.env`

```bash
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

```dotenv
APP_NAME="Cafe Terassadulur"
APP_ENV=local
APP_DEBUG=true
APP_TIMEZONE=Asia/Jakarta
APP_URL=http://192.168.1.7:8000   # ganti dengan IP LAN laptop

APP_LOCALE=id
APP_FALLBACK_LOCALE=id
APP_FAKER_LOCALE=id_ID

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=db_cafe
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=file
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=false

CACHE_STORE=file
QUEUE_CONNECTION=sync
```

Buat database `db_cafe` di MySQL.

### 4. Migrasi & Seeder

```bash
php artisan migrate --seed
```

### 5. Build Aset

```bash
npm run build
```

### 6. Jalankan Server

```bash
php artisan serve --host=0.0.0.0 --port=8000
```

Buka di laptop: `http://localhost:8000/kasir`

---

## 👤 Akun Awal (dari Seeder)

| Nama          | Peran    | Email              | Password   | PIN    |
| ------------- | -------- | ------------------ | ---------- | ------ |
| Dimas Pratama | Owner    | `admin@cafe.local` | `password` | `7531` |
| Citra Dewi    | Manager  | `citra@cafe.local` | `password` | `8642` |
| Ayu Lestari   | Kasir    | `ayu@cafe.local`   | `password` | `2468` |
| Budi Santoso  | Operator | `budi@cafe.local`  | `password` | `1357` |

> **Segera ganti password & PIN default** sebelum operasional melalui **Admin → Crew & PIN**.

Login admin di: `http://localhost:8000/admin/login`

---

## 📶 Mengakses dari HP/Tablet (Jaringan Lokal)

1. Pastikan laptop & HP/tablet terhubung ke **Wi-Fi yang sama**.
2. Cari IP LAN laptop:
    ```bash
    # Windows
    ipconfig
    # macOS/Linux
    ifconfig | grep inet
    ```
3. Jalankan server dengan binding semua interface:
    ```bash
    php artisan serve --host=0.0.0.0 --port=8000
    ```
4. Izinkan port `8000` di firewall Windows (Inbound Rule TCP 8000, Allow).
5. Buka dari HP/tablet:
    - **Kasir**: `http://192.168.1.7:8000/kasir`
    - **Admin**: `http://192.168.1.7:8000/admin/login`

> Tips: atur DHCP reservation di router agar IP laptop tidak berubah, dan matikan sleep laptop saat charger tersambung.

---

## 🧪 Alur Pengujian Singkat

1. **Kasir** → tambah menu → isi nama/meja → **Simpan (Bayar Nanti)** → masukkan PIN (`2468`) → pindah ke **Belum Bayar**.
2. **Bar** → klik tiket → **Mulai Proses** → **Tandai Selesai**.
3. **Admin → Pesanan** → lihat detail audit, coba **Void** dengan PIN Manager (`8642`).
4. **Admin → Laporan** → ganti periode, tab, ekspor CSV, cetak/PDF.
5. **Admin → Pengaturan** → ubah pajak 10% → kembali ke kasir (refresh) → pajak mengikuti.
6. **Admin → Log Aktivitas** → lihat kolom “Perubahan” (sebelum → sesudah).

---

## 🔒 Catatan Keamanan

- `APP_DEBUG=false` dan `APP_ENV=production` saat operasional.
- Password & PIN disimpan ter-hash, tidak pernah ditampilkan di UI/log.
- Log perubahan menyimpan snapshot `before` & `after` (tanpa password/PIN).
- Semua endpoint kasir memakai session + CSRF; verifikasi PIN dilakukan di server, bukan hanya di frontend.
- Rate limit PIN (frontend 5x → lock 60 detik; backend `RateLimiter`).

---

## 🛠️ Troubleshooting

| Gejala                                   | Solusi                                                                                    |
| ---------------------------------------- | ----------------------------------------------------------------------------------------- |
| `Table 'db_cafe.cache' doesn't exist`    | Set `CACHE_STORE=file` & `SESSION_DRIVER=file`, lalu `php artisan optimize:clear`         |
| `Unable to locate file in Vite manifest` | Jalankan `npm run build`; pastikan `resources/js/admin.js` & `app.js` ada                 |
| `kasirApp is not defined`                | Pastikan `Alpine.data('kasirApp', kasirApp)` sebelum `Alpine.start()`                     |
| HP tidak bisa akses `http://IP:8000`     | Jalankan `--host=0.0.0.0`, buka firewall port 8000, pastikan Wi-Fi sama                   |
| DataTables tampil mentah                 | Pastikan CSS DataTables ada di `app.css` dan CDN jQuery+DataTables dimuat di layout admin |
| `&amp;` muncul di tabel                  | Jangan escape ganda; biarkan DataTables meng-escape kolom non-raw                         |

---

## 📄 Lisensi

Proyek ini dibuat untuk kebutuhan internal **Cafe Terassadulur**.  
Silakan gunakan dan modifikasi sesuai kebutuhan operasional.
