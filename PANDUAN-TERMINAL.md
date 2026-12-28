# Panduan Terminal — POS Cafe (Laravel 13)

Dua jalur untuk menjalankan aplikasi POS Cafe. Pilih salah satu.

---

## JALUR A — Pakai zip yang sudah jadi (cepat, direkomendasikan)

Aplikasi sudah 100% selesai di `poscafe.zip`. Anda hanya perlu memasang dependensi & menyiapkan database.

### A1. Ekstrak zip
```bash
# Di folder mana pun, misal C:\laragon\www\ (Windows/Laragon) atau ~/projects/ (Linux/Mac)
unzip poscafe.zip          # Linux/Mac/Windows dengan 7-Zip
# Hasil: folder poscafe/ berisi semua kode (tanpa vendor/)
```

### A2. Masuk folder & pasang dependensi Composer
```bash
cd poscafe
composer install
```
> Perlu koneksi internet sekali di langkah ini. Mengunduh sekitar 50 MB ke `vendor/`.

### A3. Salin file environment
```bash
# Linux/Mac/Git Bash:
cp .env.example .env

# Windows CMD:
copy .env.example .env

# Windows PowerShell:
Copy-Item .env.example .env
```

### A4. Buat kunci aplikasi
```bash
php artisan key:generate
```
> Ini mengisi `APP_KEY` di `.env` (wajib, kalau tidak ada error 500).

### A5. Buat database — pilih SQLite (uji cepat) ATAU MySQL (produksi)

**Opsi 1 — SQLite (paling cepat, untuk test):**
```bash
# Linux/Mac/Git Bash:
touch database/database.sqlite

# Windows CMD:
type nul > database\database.sqlite
```
Pastikan `.env` berisi (sudah default dari .env.example):
```
DB_CONNECTION=sqlite
```

**Opsi 2 — MySQL (untuk Laragon / produksi):**
1. Buka phpMyAdmin (Laragon) → buat database kosong bernama `poscafe`.
2. Edit `.env`, ganti blok DB jadi:
```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=poscafe
DB_USERNAME=root
DB_PASSWORD=
```
> Di Laragon default user `root` tanpa password. Sesuaikan bila berbeda.

### A6. Jalankan migrasi + seed data awal
```bash
php artisan migrate --seed
```
> Membuat semua tabel + mengisi data awal: 1 Owner, 3 crew, 3 kategori, 8 menu, 3 grup modifier, 1 baris pengaturan.

### A7. Jalankan server & buka di browser
```bash
php artisan serve
# Server running on [http://127.0.0.1:8000]
```
Buka browser:
- **Admin:** http://localhost:8000/login
- **Kasir:** http://localhost:8000/kasir

Login admin pertama (dari `.env`):
- Email: `owner@cafeterassadulur.test`
- Kata sandi: `GantiSaya123!`

PIN crew (untuk kasir & aksi admin):
| Nama | Peran | PIN |
| --- | --- | --- |
| Ayu Lestari | kasir | 2468 |
| Budi Santoso | operator | 1357 |
| Citra Dewi | manager | 8642 |
| Dimas Pratama | owner | 7531 |

---

## JALUR B — Bangun dari nol (reproduksi penuh)

Hanya kalau Anda ingin membangun ulang tanpa zip. Banyak file (70+), jadi di sini saya beri kerangka; isi setiap file sesuai kode yang sudah saya tulis di `poscafe.zip` (buka zip sebagai referensi).

### B1. Buat project Laravel 13 baru
```bash
composer create-project laravel/laravel poscafe
cd poscafe
```
> Mengunduh Laravel 13.47.0 (butuh PHP 8.3+).

### B2. Hapus migrasi default yang tidak dipakai
```bash
# Linux/Mac/Git Bash:
rm database/migrations/0001_01_01_000000_create_users_table.php
rm database/migrations/0001_01_01_000001_create_cache_table.php
rm database/migrations/0001_01_01_000002_create_jobs_table.php

# Windows CMD:
del database\migrations\0001_01_01_000000_create_users_table.php
del database\migrations\0001_01_01_000001_create_cache_table.php
del database\migrations\0001_01_01_000002_create_jobs_table.php
```

### B3. Konfigurasi `.env` dan `config/app.php`
Edit `.env` (lihat isi lengkap di zip). Intinya:
```
APP_LOCALE=id
APP_FALLBACK_LOCALE=id
DB_CONNECTION=sqlite
SESSION_DRIVER=database
SESSION_LIFETIME=60
ADMIN_EMAIL=owner@cafeterassadulur.test
ADMIN_PASSWORD=GantiSaya123!
POS_DEMO_TOOLS=true
```
Edit `config/app.php`, ganti `'timezone' => 'UTC'` jadi:
```php
'timezone' => 'Asia/Jakarta',
```

### B4. Buat semua file (struktur)
```bash
# Folder yang perlu dibuat
mkdir -p app/Http/Middleware app/Support
mkdir -p public/css public/js public/vendor
mkdir -p resources/views/layouts resources/views/auth
mkdir -p resources/views/admin resources/views/kasir
mkdir -p docs
```

Lalu buat file-file berikut (kode lengkap ada di zip — salin isiannya):

**Backend (app/):**
- `app/Support/DatabaseCheck.php`
- `app/Models/User.php` (timpa default), `Category.php`, `Product.php`, `ModifierGroup.php`, `Modifier.php`, `Order.php`, `OrderItem.php`, `Setting.php`, `ActivityLog.php`
- `app/Http/Controllers/AuthController.php`, `AdminController.php`, `LaporanController.php`, `KasirController.php`
- `app/Http/Middleware/PrivateNetwork.php`, `AdminAuth.php`, `OwnerOnly.php`, `SecurityHeaders.php`
- `bootstrap/app.php` (timpa default — daftarkan middleware)

**Database:**
- 10 file di `database/migrations/` (2026_12_16_000001 sampai 000010)
- `database/seeders/DatabaseSeeder.php` (timpa), `DemoDataSeeder.php`

**Frontend:**
- `public/css/admin.css`, `public/css/kasir.css`
- `public/js/admin-charts.js`, `admin-format.js`, `admin-dashboard.js`, `admin-pesanan.js`, `admin-bill.js`, `admin-settings.js`, `admin-logs.js`, `admin-laporan.js`, `admin-crud.js`, `kasir.js`
- `public/vendor/alpine.min.js` (unduh: `curl -L -o public/vendor/alpine.min.js https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js`)
- 12 file Blade di `resources/views/`
- `routes/web.php` (timpa default)

**Tes & docs:**
- `tests/Feature/PosFeatureTest.php`
- `docs/KAMUS-NAMA.md`, `README.md`, `start-server.bat`, `backup.bat`

### B5. Lanjut dari langkah A4 (key:generate) sampai A7
Setelah semua file dibuat, jalankan:
```bash
php artisan key:generate
touch database/database.sqlite          # atau setup MySQL
php artisan migrate --seed
php artisan test                        # 17 tes harus pass
php artisan serve
```

---

## Cara test aplikasi setelah jalan

### Test lewat browser
1. Buka http://localhost:8000/login → login sebagai Owner.
2. Klik menu **Dashboard** → kalau grafik kosong, ke **Pengaturan** → klik **Isi Data Contoh (12 bulan)** → balik Dashboard.
3. Buka tab baru http://localhost:8000/kasir → masukkan PIN `2468` → pilih menu → **Bayar Sekarang** → masukkan PIN lagi → bayar Tunai.
4. Buka tab **Belum Bayar** dan **Bar** di kasir untuk lihat sinkronisasi.

### Test lewat terminal (verifikasi otomatis)
```bash
# 1. Reset & isi ulang database
php artisan migrate:fresh --seed

# 2. Jalankan semua tes (17 tes, 49 assertion)
php artisan test

# 3. Cek celah keamanan dependensi
composer audit

# 4. Lihat semua rute terdaftar
php artisan route:list

# 5. (Opsional) isi data demo 12 bulan via tinker
php artisan tinker
# Di dalam tinker:
>>> app(Database\Seeders\DemoDataSeeder::class)->run();
>>> exit
```

### Test di LAN (akses dari HP/tablet)
**Lewat Laragon (produksi, disarankan):**
1. Salin folder `poscafe` ke `C:\laragon\www\poscafe`.
2. Start Apache + MySQL di Laragon.
3. Dari HP (jaringan WiFi yang sama) buka:
   - Admin: `http://IP-LAPTOP/poscafe/public/login`
   - Kasir: `http://IP-LAPTOP/poscafe/public/kasir`
4. Cek IP laptop: `ipconfig` di CMD → cari baris "IPv4 Address".

**Lewat php artisan serve (uji cepat):**
```bash
# Klik dua kali start-server.bat, ATAU manual:
php artisan serve --host=0.0.0.0 --port=8000
```
Buka dari HP: `http://IP-LAPTOP:8000/kasir`

**Firewall Windows (jalankan sekali sebagai Admin):**
```bat
netsh advfirewall firewall add rule name="POS Cafe HTTP" dir=in action=allow protocol=TCP localport=80 profile=private
netsh advfirewall firewall add rule name="POS Cafe 8000" dir=in action=allow protocol=TCP localport=8000 profile=private
```

---

## Pemecahan masalah umum

| Gejala | Perintah perbaikan |
| --- | --- |
| `No application encryption key` | `php artisan key:generate` |
| Halaman blank / error 500 | `php artisan config:clear && php artisan cache:clear` |
| Login ditolak padahal benar | `php artisan migrate:fresh --seed` (reset data) |
| Tombol demo tidak muncul | set `POS_DEMO_TOOLS=true` di `.env`, login Owner |
| `composer install` lambat/gagal | cek koneksi internet; coba `composer install --no-dev` |
| Akses dari HP error 403 | HP harus di WiFi yang sama; Laragon Apache listen `0.0.0.0` |
| Port 8000 dipakai | `php artisan serve --port=8001` |

---

## Checklist sebelum dipakai live

```bash
# 1. Matikan debug & alat demo (edit .env lalu):
#    APP_DEBUG=false
#    POS_DEMO_TOOLS=false
php artisan config:clear

# 2. Ganti password Owner (edit .env ADMIN_PASSWORD) & PIN crew lewat panel

# 3. Pakai MySQL (bukan SQLite) agar CHECK constraint jalan

# 4. Tes terakhir
php artisan test
composer audit
```
