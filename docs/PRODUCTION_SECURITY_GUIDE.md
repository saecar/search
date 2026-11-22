# Panduan Konfigurasi Production & Operasional Web PKL

Dokumen ini adalah standar operasional dan keamanan resmi untuk deployment backend **Web PKL** ke environment production.

---

## 1. Konfigurasi Environment & Keamanan Aplikasi

Pastikan variabel-variabel berikut diatur pada `.env` server production:

| Variabel | Nilai Wajib | Keterangan |
|---|---|---|
| `APP_ENV` | `production` | Mengaktifkan perlindungan mode live dan optimasi framework. |
| `APP_DEBUG` | `false` | **WAJIB false**. Mencegah kebocoran stack trace, SQL query, dan credentials saat error. |
| `APP_URL` | `https://api.webpkl.id` | Gunakan skema `https://` resmi. |
| `SESSION_SECURE_COOKIE` | `true` | Memastikan cookie sesi hanya ditransmisikan melalui kanal HTTPS terenkripsi. |
| `TRUSTED_PROXIES` | `10.0.0.0/8,...` | Cantumkan IP / subnet reverse proxy (Nginx, Cloudflare, AWS ALB) agar header client IP dan SSL terverifikasi dengan benar. |
| `OUTREACH_MODE` | `live` / `dry_run` | Default aman adalah `dry_run`. Ubah ke `live` hanya setelah testing koneksi Gmail selesai. |

### Security Response Headers
Backend Web PKL secara otomatis menyisipkan security headers pada seluruh HTTP response melalui `SecurityHeaders` middleware:
- `X-Frame-Options: DENY` (mencegah Clickjacking)
- `X-Content-Type-Options: nosniff` (mencegah MIME type sniffing)
- `X-XSS-Protection: 1; mode=block`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Strict-Transport-Security: max-age=31536000; includeSubDomains; preload` (khusus production via HTTPS)

---

## 2. Kritis: Proteksi dan Backup `APP_KEY`

> [!CAUTION]
> Kolom `access_token` dan `refresh_token` pada tabel `google_tokens` disimpan menggunakan enkripsi simetris bawaan Laravel (`casts: encrypted`).
> Enkripsi ini menggunakan `APP_KEY` sebagai kunci cipher.

- **DILARANG** menjalankan `php artisan key:generate` pada instance production yang sudah berjalan atau memiliki data token Google yang tersimpan.
- Jika `APP_KEY` berganti atau hilang, seluruh token Google yang tersimpan **TIDAK AKAN BISA DIDEKRIPSI** dan akan memicu runtime error saat outreach dikirim.
- Simpan salinan `APP_KEY` di vault rahasia terpusat (seperti AWS Secrets Manager, HashiCorp Vault, atau 1Password for Teams).

---

## 3. Isolasi Database PostgreSQL di Docker

Pada file `docker-compose.yml`, pastikan database tidak dapat diakses langsung dari internet publik:

1. **Jaringan Internal**: Service `app`, `queue`, dan `scheduler` terhubung ke PostgreSQL menggunakan nama host `postgres:5432` melalui internal bridge network Docker.
2. **Port Host**: Di lingkungan production, hapus mapping port `5432:5432` atau batasi hanya ke `127.0.0.1:5432` untuk mencegah eksposur port database ke internet.
3. **Kredensial Kuat**: Gunakan password acak berukuran minimal 32 karakter alfanumerik untuk `POSTGRES_PASSWORD`.

---

## 4. Prosedur & Strategi Backup PostgreSQL

Jadwalkan backup berkala menggunakan `cron` pada host server setiap hari (atau setiap jam jika transaksi tinggi):

### Skrip Backup Harian (pg_dump)
```bash
#!/usr/bin/env bash
set -e

BACKUP_DIR="/var/backups/webpkl"
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
FILENAME="${BACKUP_DIR}/webpkl_${TIMESTAMP}.dump"

mkdir -p "${BACKUP_DIR}"

# Dump database PostgreSQL dalam format custom terkompresi (-Fc)
docker exec -t web_pkl_postgres pg_dump -U postgres -Fc web_pkl > "${FILENAME}"

# Hapus backup yang lebih lama dari 30 hari
find "${BACKUP_DIR}" -type f -name "*.dump" -mtime +30 -delete

echo "[$(date)] Backup completed successfully: ${FILENAME}"
```

### Prosedur Restore Database
Jika terjadi bencana atau migrasi server:
```bash
# 1. Pastikan container postgres berjalan
docker exec -i web_pkl_postgres pg_restore -U postgres -d web_pkl -c /var/backups/webpkl/webpkl_backup.dump
```

---

## 5. Checklist Verifikasi Sebelum Go-Live

- [ ] `APP_DEBUG=false` sudah diverifikasi melalui response error (tidak menampilkan Ignition/stack trace).
- [ ] CORS terpasang ketat hanya untuk domain frontend React resmi di `CORS_ALLOWED_ORIGINS`.
- [ ] Akun whitelist didaftarkan melalui command CLI `php artisan automation:create-user {email}` dan sudah terverifikasi (`email_verified_at` terisi).
- [ ] Kuota scan CV (`AI_CV_DAILY_LIMIT=5`) dan Circuit Breaker (`AI_GLOBAL_DAILY_LIMIT=1000`) aktif.
- [ ] Queue worker (`php artisan queue:work --tries=1 --timeout=90`) dan scheduler (`php artisan schedule:work`) berjalan di background sebagai supervisor/systemd/docker service.
