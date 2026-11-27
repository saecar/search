# Search
> Search adalah sebuah aplikasi web fullstack modern berbasis Laravel yang dirancang untuk menyediakan layanan pencarian data berkecepatan tinggi, manajemen entitas terintegrasi, dan arsitektur REST API yang skalabel.

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)
[![Category: Web Fullstack](https://img.shields.io/badge/Category-Web_Fullstack-blue.svg)](https://github.com/saecar/search)
[![Tech Stack: Laravel](https://img.shields.io/badge/Tech%20Stack-Laravel%20%7C%20PHP%20%7C%20MySQL-red.svg)](https://laravel.com)
[![REST API](https://img.shields.io/badge/API-RESTful-green.svg)](https://github.com/saecar/search)

## 🌟 Fitur Utama

- ⚡ **Pencarian Real-Time Berkecepatan Tinggi**: Memanfaatkan indeks database MySQL yang dioptimalkan untuk performa pencarian instan tanpa latensi tinggi.
- 🔌 **Arsitektur REST API yang Tangguh**: Menyediakan endpoint API yang terdokumentasi dengan baik, aman, dan mudah diintegrasikan dengan berbagai klien (frontend/mobile).
- 🔐 **Sistem Autentikasi & Otorisasi Aman**: Implementasi otentikasi berbasis token (Sanctum/Passport) untuk mengamankan akses ke endpoint sensitif dan manajemen pengguna.
- 📊 **Manajemen Data Terpusat**: Panel kontrol dan migrasi database terstruktur untuk pengelolaan entitas data yang kompleks secara efisien.

## 🛠 Tech Stack & Komponen

Proyek ini dibangun menggunakan standar industri modern untuk memastikan performa, keamanan, dan kemudahan pemeliharaan (*maintainability*):

- **Backend Framework**: [Laravel](https://laravel.com/) (PHP v8.2+) - Menggunakan arsitektur MVC dan menyediakan layanan RESTful API yang bersih.
- **Database**: [MySQL](https://www.mysql.com/) - Relational Database Management System (RDBMS) untuk penyimpanan data terstruktur dengan integritas tinggi.
- **Arsitektur 3-Tier**:
  - **Presentation / Frontend Tier**: Antarmuka klien atau konsumsi API eksternal yang terhubung secara asinkron.
  - **Application / Logic Tier**: REST API Laravel yang menghandle business logic, validasi, dan middleware keamanan.
  - **Data Tier**: MySQL Database yang di-host secara terpusat untuk menjaga persistensi data.
- **Skema Database & Autentikasi**:
  - **Entitas Utama**: `users`, `searches`, `logs`, dan `tokens`.
  - **Relasi**: Hubungan *One-to-Many* (1:N) antara entitas `users` dan `searches`/`logs`.
  - **Flow Autentikasi**: Klien mengirimkan kredensial ke endpoint `/api/login`, server memvalidasi dan mengembalikan Bearer Token yang wajib disertakan pada header permintaan berikutnya (`Authorization: Bearer <token>`).

## 🚀 Cara Pemasangan & Persiapan

Ikuti langkah-langkah di bawah ini untuk menyiapkan lingkungan pengembangan lokal Anda:

### Prasyarat
Pastikan sistem Anda telah menginstal perangkat lunak berikut:
- PHP >= 8.2
- Composer
- MySQL / MariaDB
- Git

### Langkah 1: Clone Repositori
```bash
git clone https://github.com/saecar/search.git
cd search
```

### Langkah 2: Install Dependensi PHP
```bash
composer install
```

### Langkah 3: Konfigurasi Environment Variables
Salin file contoh environment dan sesuaikan konfigurasinya:
```bash
cp .env.example .env
```
Buka file `.env` dan sesuaikan konfigurasi database MySQL Anda:
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=search_db
DB_USERNAME=root
DB_PASSWORD=your_secure_password
```

### Langkah 4: Generate Application Key
```bash
php artisan key:generate
```

### Langkah 5: Jalankan Migrasi & Seeder Database
```bash
php artisan migrate --seed
```

### Langkah 6: Jalankan Server Pengembangan Lokal
```bash
php artisan serve
```
Aplikasi kini dapat diakses melalui `http://127.0.0.1:8000`.

## 📂 Struktur Folder

Struktur direktori proyek dirancang secara modular dan bersih mengikuti standar arsitektur Laravel:

```text
search/
├── app/
│   ├── Http/
│   │   ├── Controllers/   # Logika pengontrol REST API
│   │   └── Middleware/    # Penanganan autentikasi & request filter
│   Models/                # Model Eloquent ORM
│   Providers/             # Service providers aplikasi
├── database/
│   ├── factories/         # Factory untuk data dummy testing
│   ├── migrations/        # Skema migrasi database MySQL
│   └── seeders/           # Seeder data awal
├── public/                # Entry point publik (index.php, asset statis)
├── routes/
│   ├── api.php            # Definisi endpoint REST API
│   └── web.php            # Definisi rute web
├── storage/               # File log, cache, dan unggahan
├── tests/                 # Unit & Feature testing (PHPUnit)
├── .env.example           # Template variabel environment
├── composer.json          # Manajemen dependensi PHP
└── README.md              # Dokumentasi proyek
```

## 🤝 Kontribusi & Lisensi

Kontribusi, isu (*issues*), dan *pull requests* sangat diterima! Silakan buka diskusi terlebih dahulu untuk perubahan besar yang ingin Anda ajukan.

Proyek ini dilisensikan di bawah [MIT License](https://opensource.org/licenses/MIT).