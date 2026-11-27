# Web PKL API - Backend REST API

Backend REST API untuk platform pencarian tempat Praktik Kerja Lapangan (PKL) / Magang, dibangun menggunakan **Laravel 11 / 12**, **PHP 8.3**, **PostgreSQL 16**, **Laravel Sanctum**, **Google Gemini AI**, dan **Gmail API (Google OAuth 2.0)**.

---

## Fitur Utama

1. **Area Publik**:
   - Pencarian lowongan PKL dan profil perusahaan terverifikasi dengan Trigram search (`pg_trgm`).
   - Privasi kontak: Email perusahaan **tidak pernah diekspos** di endpoint publik (`/companies` dan `/companies/{id}`). Perusahaan hasil import Excel yang belum terverifikasi disembunyikan dari pencarian publik.
2. **Area Pelamar**:
   - Unggah & ekstraksi CV otomatis berbasis AI (`POST /api/v1/cv/scan`) dengan verifikasi consent eksplisit dan magic bytes PDF `%PDF-`.
   - Hak privasi CV: Hapus berkas CV dan data hasil scan kapan saja melalui `DELETE /api/v1/cv`.
   - Retensi data otomatis: Pembersihan berkas CV kedaluwarsa setelah 30 hari via scheduled task (`cv:prune-retention`).
3. **Area Automation (Khusus Akun Whitelist)**:
   - Terisolasi penuh melalui middleware `whitelist` dan Policy otorisasi.
   - Import data perusahaan via Excel / CSV (chunked 100 rows, formula injection sanitization).
   - Penilaian kecocokan perusahaan (AI Matching) dengan auto-chunk splitting dan exponential backoff.
   - Personalisasi draft email outreach (AI Drafts) dan integrasi Gmail OAuth (scope `gmail.send`).
   - Idempotensi pengiriman atomik (`UPDATE ... WHERE status = 'queued'`) dengan pencegahan duplikasi ketat (1 Perusahaan = 1 Pesan global).

---

## Setup Google OAuth

Agar fitur integrasi Gmail API (`gmail.send`) dan pengiriman outreach berjalan di lokal maupun staging/production, lakukan langkah berikut di **Google Cloud Console**:

1. **Aktifkan Gmail API**:
   - Buka proyek Google Cloud Anda, masuk ke **APIs & Services -> Library**, lalu cari dan klik **Enable** pada **Gmail API**.

2. **Konfigurasi OAuth Consent Screen / Google Auth Platform**:
   - Masuk ke **Google Auth Platform** (**Overview / Branding -> Audience -> Data Access**).
   - Pilih tipe user **External** (untuk akun `@gmail.com` biasa) atau **Internal** (khusus organisasi Google Workspace).
   - Pada menu **Data Access (Scopes)**, klik **Add or remove scopes** dan pastikan scope berikut terdaftar (sesuai permintaan di backend):
     - `https://www.googleapis.com/auth/gmail.send`
     - `https://www.googleapis.com/auth/userinfo.email`

3. **Tambahkan Test Users (Audience)**:
   - Selama aplikasi masih berstatus **Testing**, buka menu **Audience -> Test users** dan daftarkan seluruh alamat Gmail yang akan digunakan oleh akun whitelist. Akun di luar daftar ini akan ditolak Google dengan `Error 403: access_denied`.

4. **Buat OAuth Client ID & Redirect URI (Tanpa Trailing Slash)**:
   - Masuk ke **Clients -> Create OAuth client ID** dan pilih **Application type: Web application**.
   - Pada **Authorized redirect URIs**, masukkan URL callback backend **persis tanpa trailing slash (`/`)**:
     ```text
     http://localhost:8000/api/v1/automation/google/callback
     ```
   - Pada **Authorized JavaScript origins** (opsional), isi hanya origin frontend tanpa path maupun trailing slash (misalnya `http://localhost:5173`), bukan URL callback `/api/v1/...`.
   - Salin **Client ID** dan **Client Secret** ke file `.env` lokal Anda (`GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, dan `GOOGLE_REDIRECT_URI`), serta sesuaikan `FRONTEND_URL` / `CORS_ALLOWED_ORIGINS` (default lokal Vite: `http://localhost:5173`).

> [!IMPORTANT]
> **Kedaluwarsa Refresh Token di Mode Testing**: Aplikasi OAuth Google yang masih berstatus **Testing** (*Publishing status: Testing*) menerbitkan **refresh token yang kedaluwarsa sekitar 7 hari**. Jika token sudah kedaluwarsa atau dicabut, hubungkan ulang akun Gmail melalui endpoint `/api/v1/automation/google/redirect`.

---

## Panduan Uji Kirim Email ke Alamat Sendiri (Allowlist Mode)

Untuk menguji pengiriman email nyata menggunakan akun Google/Gmail asli Anda tanpa risiko terkirim ke alamat email perusahaan sungguhan, gunakan mode **`allowlist`**.

### Langkah-langkah Pengujian Aman:

1. **Konfigurasikan `.env`**:
   Atur `OUTREACH_MODE=allowlist` dan daftarkan email pribadi Anda ke `OUTREACH_ALLOWED_RECIPIENTS`:
   ```env
   # Mode pengiriman aman
   OUTREACH_MODE=allowlist

   # HANYA email-email di bawah ini yang diizinkan menerima email dari sistem
   OUTREACH_ALLOWED_RECIPIENTS=email-anda@gmail.com,email-alternatif@gmail.com

   # Konfigurasi Google OAuth (Gmail API)
   GOOGLE_CLIENT_ID=kredensial-asli-anda.apps.googleusercontent.com
   GOOGLE_CLIENT_SECRET=kredensial-rahasia-google
   GOOGLE_REDIRECT_URI=http://localhost:8000/api/v1/automation/google/callback
   ```

2. **Login Akun Whitelist & Hubungkan Gmail**:
   - Pastikan akun whitelist telah dibuat via `php artisan user:create-whitelist email-anda@example.com`.
   - Login dan hubungkan akun Google Anda melalui endpoint `/api/v1/automation/google/redirect` untuk mendapatkan OAuth token yang valid.

3. **Uji Pengiriman**:
   - Masukkan dummy perusahaan dengan alamat email yang terdaftar di `OUTREACH_ALLOWED_RECIPIENTS` (misal: `email-anda@gmail.com`).
   - Generate draft dan approve pesan outreach.
   - Jalankan perintah worker / pengiriman:
     ```powershell
     php artisan outreach:send
     php artisan queue:work --once
     ```
   - **Hasil**: Email akan terkirim nyata hanya ke kotak masuk `email-anda@gmail.com`.
   - Jika ada pesan yang ditujukan ke perusahaan lain (di luar `OUTREACH_ALLOWED_RECIPIENTS`), sistem secara otomatis menandainya sebagai `allowlist_skipped` dan **tidak akan pernah menghubungi Google API**.

---

## Ringkasan Mode Pengiriman (`OUTREACH_MODE`)

| Mode | Lingkungan (`APP_ENV`) | Perilaku Pengiriman |
| :--- | :--- | :--- |
| `dry_run` *(default)* | Semua (`local`, `testing`, `staging`, `production`) | **Aman 100%**. Simulasi internal saja; tidak pernah memanggil Google/Gmail API. |
| `allowlist` | `local`, `staging`, `production` | Hanya mengirim email sungguhan jika alamat penerima terdaftar di `OUTREACH_ALLOWED_RECIPIENTS` dan Google Token asli. |
| `live` | HANYA `production` | Pengiriman massal langsung ke semua perusahaan. Jika dipanggil di non-production, otomatis ditolak dan di-downgrade ke `dry_run`. |

---

## Keamanan Host & Reverse Proxy (`APP_URL`, `TRUSTED_HOSTS`, `TRUSTED_PROXIES`)

Secara default aplikasi mengaktifkan proteksi **TrustHosts** (dengan `subdomains: false`) dan **TrustProxies**:

- Ketika `TRUSTED_HOSTS` dikosongkan (`TRUSTED_HOSTS=`), backend otomatis mengambil hostname dari `APP_URL`. Untuk `APP_URL=http://localhost:8000`, host yang diizinkan adalah `^localhost$` (Symfony mencocokkan hostname tanpa nomor port, sehingga `http://localhost:8000` diterima sedangkan `Host` palsu seperti `evil.attacker.com` maupun subdomain `sub.localhost` ditolak dengan HTTP `400`).
- Untuk menambahkan host lain (misalnya `127.0.0.1` saat pengembangan lokal atau domain tambahan saat staging/production) **tanpa melemahkan perlindungan**, daftarkan host eksplisit yang diizinkan secara spesifik dipisahkan koma di `.env`:
  ```env
  TRUSTED_HOSTS=localhost,127.0.0.1
  ```
- **Catatan penting**:
  - Ketika `TRUSTED_HOSTS` diisi, daftar tersebut menggantikan fallback dari `APP_URL` — pastikan host utama (seperti `localhost`) tetap ikut dicantumkan bersama host tambahan (`127.0.0.1`).
  - Isikan nama host tanpa skema (`http://`/`https://`); nomor port opsional seperti `:8000` pada entri host biasa otomatis dinormalisasi menjadi hostname agar cocok dengan validasi Symfony.
  - **Jangan pernah** menggunakan wildcard permisif seperti `TRUSTED_HOSTS=^.*$` atau `TRUSTED_PROXIES=*`, karena memungkinkan pemalsuan header `Host`, `X-Forwarded-Host`, dan `Forwarded`. Isi `TRUSTED_PROXIES` hanya dengan IP/CIDR reverse proxy resmi Anda.

---

## Menjalankan Pengujian Otomatis

Jalankan rangkaian test dengan Pest:
```powershell
vendor/bin/pest
```
