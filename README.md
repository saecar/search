# Search
> Search adalah sistem mesin pencari dan manajemen data web full-stack berperforma tinggi yang dibangun dengan arsitektur modern untuk mengindeks dan menyajikan informasi secara real-time.

<div align="center">

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)
[![Category: Web Fullstack](https://img.shields.io/badge/Category-Web%20Fullstack-blue.svg)](https://github.com/topics/portfolio)
[![Tech Stack: Laravel](https://img.shields.io/badge/Tech-Laravel%2010.x-red.svg)](https://laravel.com)
[![Tech Stack: PHP](https://img.shields.io/badge/PHP-8.2%2B-indigo.svg)](https://php.net)
[![Database: MySQL](https://img.shields.io/badge/Database-MySQL-orange.svg)](https://www.mysql.com)
[![API: RESTful](https://img.shields.io/badge/API-RESTful-green.svg)](https://github.com/saecar/search)

</div>

---

## 🌟 Fitur Utama

- ⚡ **Pencarian Real-Time Berkecepatan Tinggi**: Algoritma pengindeksan data yang dioptimalkan untuk memberikan hasil pencarian instan tanpa latensi tinggi.
- 🔌 **Arsitektur REST API yang Robust**: Menyediakan endpoint endpoint yang aman, terdokumentasi dengan baik, dan mudah diintegrasikan dengan berbagai klien (frontend/mobile).
- 🔐 **Sistem Autentikasi & Otorisasi Aman**: Menggunakan Laravel Sanctum untuk manajemen token autentikasi berbasis API yang handal.
- 📊 **Manajemen Data & Dashboard Relasional**: Struktur basis data relasional yang efisien untuk mengelola entitas pengguna, riwayat pencarian, dan metadata konten.

---

## 🛠 Tech Stack & Komponen

Proyek ini dibangun menggunakan teknologi standar industri untuk memastikan skalabilitas, keamanan, dan performa tinggi:

- **Backend Framework**: [Laravel 10.x](https://laravel.com) (PHP 8.2+) - Menyediakan struktur MVC yang bersih, Eloquent ORM, dan sistem routing yang kuat.
- **Database**: [MySQL 8.0+](https://www.mysql.com) - Penyimpanan data relasional utama yang dioptimalkan dengan indeks teks penuh (*full-text search*).
- **API & Protocol**: RESTful API JSON-based dengan autentikasi berbasis token (Laravel Sanctum).
- **Environment & Tools**: Composer, Git, Postman (untuk pengujian API).

### Arsitektur 3-Tier Terpadu
1. **Frontend Tier (Klien)**: Aplikasi antarmuka berbasis web/SPA yang berinteraksi langsung dengan pengguna dan melakukan *fetch* data secara asinkron.
2. **Backend / Application Tier (Server)**: Core aplikasi Laravel yang berjalan di server PHP, menangani business logic, validasi input, middleware keamanan, dan pemrosesan query pencarian.
3. **Database Tier (Persistence)**: Kluster MySQL yang menyimpan data terstruktur, menangani relasi antar entitas, serta eksekusi query kompleks.

### Skema Database & Flow Autentikasi
- **Entitas Utama**:
  - `users`: Menyimpan kredensial pengguna dan informasi profil.
  - `searches`: Menyimpan log dan riwayat kata kunci pencarian.
  - `items` / `documents`: Tabel utama yang diindeks untuk pencarian teks.
- **Flow Autentikasi**: Pengguna mengirimkan kredensial (`email` & `password`) ke endpoint `/api/v1/login`. Laravel Sanctum memvalidasi data dan menerbitkan token *Bearer* yang wajib disertakan pada header permintaan selanjutnya (`Authorization: Bearer <token>`).

---

## 🚀 Cara Pemasangan & Persiapan

Ikuti langkah-langkah di bawah ini untuk menyiapkan proyek secara lokal di mesin Anda.

### Prasyarat
Pastikan komputer Anda telah terinstal:
- PHP >= 8.2 (dengan ekstensi `BCMath`, `Ctype`, `JSON`, `Mbstring`, `OpenSSL`, `PDO`, `Tokenizer`, `XML`)
- Composer
- MySQL Server
- Git

### Panduan Langkah demi Langkah

1. **Clone Repositori**
   ```bash
   git clone https://github.com/saecar/search.git
   cd search
   ```

2. **Install Dependensi PHP**
   ```bash
   composer install
   ```

3. **Konfigurasi Environment (`.env`)**
   Salin file konfigurasi contoh dan sesuaikan dengan kredensial database lokal Anda:
   ```bash
   cp .env.example .env
   ```
   Buka file `.env` dan sesuaikan bagian database:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=search_db
   DB_USERNAME=root
   DB_PASSWORD=your_password
   ```

4. **Generate Application Key**
   ```bash
   php artisan key:generate
   ```

5. **Jalankan Migrasi Database & Seeder**
   ```bash
   php artisan migrate --seed
   ```

6. **Jalankan Server Lokal**
   ```bash
   php artisan serve
   ```
   Aplikasi backend dan REST API kini dapat diakses melalui `http://localhost:8000`.

---

## 📂 Struktur Folder

Struktur direktori proyek dirancang mengikuti standar desain bersih Laravel:

```text
search/
├── app/
│   ├── Http/
│   │   ├── Controllers/    # Logika endpoint API & Web
│   │   └── Middleware/     # Filter request & autentikasi
│   └── Models/             # Model Eloquent ORM (User, Search, Item)
├── database/
│   ├── migrations/         # Skema tabel database MySQL
│   └── seeders/            # Data dummy awal
├── routes/
│   ├── api.php             # Definisi endpoint REST API
│   └── web.php             # Route berbasis web
├── storage/                # File log, cache, dan unggahan
├── tests/                  # Unit dan Feature testing (Pest/PHPUnit)
├── .env.example            # Contoh konfigurasi environment
├── composer.json           # Manajemen dependensi PHP
└── README.md               # Dokumentasi Proyek
```

---

## 🤝 Kontribusi & Lisensi

### Kontribusi
Kontribusi, *issue*, dan *pull request* sangat dipersilakan! Jika Anda ingin memperbaiki *bug* atau menambahkan fitur baru:
1. Fork repositori ini.
2. Buat branch fitur baru (`git checkout -b feature/FiturBaru`).
3. Commit perubahan Anda (`git commit -m 'Menambahkan FiturBaru'`).
4. Push ke branch (`git push origin feature/FiturBaru`).
5. Buka *Pull Request*.

### Lisensi
Proyek ini dilisensikan di bawah [MIT License](LICENSE) - Anda bebas menggunakan, memodifikasi, dan mendistribusikan ulang perangkat lunak ini untuk keperluan pribadi maupun komersial.