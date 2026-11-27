# Search API Reference

> > Layanan RESTful Web API berperan sebagai inti pengelolaan data pencarian perusahaan, otomatisasi pencocokan AI, manajemen profil pelamar, serta administrasi sistem secara terpusat berbasis arsitektur Laravel dan MySQL.

## 🌐 Base URL

| Environment | Base URL | Keterangan |
| :--- | :--- | :--- |
| **Development** | `http://localhost:5000/api` | Lingkungan pengujian lokal (*Local Machine*) |
| **Production** | `https://search.onrender.com/api` | Lingkungan produksi layanan (*Cloud Hosting*) |

---

## 🔐 Autentikasi

Seluruh endpoint yang memerlukan hak akses privat harus menyertakan token otorisasi pada header HTTP. API ini menggunakan format *Bearer Token* (Laravel Sanctum / Passport).

**Contoh Header:**
```http
Authorization: Bearer 1|abcdef123456789...
Accept: application/json
Content-Type: application/json
```

---

## 📋 Daftar Endpoint

| Method | Path | Keterangan | Auth |
| :--- | :--- | :--- | :--- |
| `GET` | `/v1/automation/ping` | Periksa kesehatan koneksi & status akses otomatisasi | Ya |
| `GET` | `/v1/admin/companies` | Menampilkan daftar perusahaan dengan filter & paginasi | Ya |
| `POST` | `/v1/admin/companies/{id}/verify` | Memverifikasi atau menolak data perusahaan | Ya |
| `GET` | `/v1/automation/queue-status` | Mendapatkan status antrean sistem | Ya |
| `POST` | `/v1/automation/queue/send-now` | Memproses pengiriman antrean secara langsung | Ya |
| `POST` | `/v1/automation/imports/preview` | Pratinjau impor data perusahaan dari berkas | Ya |
| `POST` | `/v1/automation/imports` | Memulai proses impor data perusahaan | Ya |
| `GET` | `/v1/automation/imports` | Menampilkan daftar riwayat batch impor | Ya |
| `GET` | `/v1/automation/imports/{id}` | Menampilkan detail batch impor berdasarkan ID | Ya |
| `POST` | `/v1/automation/matches` | Memicu proses pencocokan AI untuk perusahaan | Ya |
| `GET` | `/v1/automation/matches` | Mendapatkan daftar hasil pencocokan AI | Ya |
| `PATCH` | `/v1/automation/matches/{id}` | Memperbarui/meninjau hasil kecocokan spesifik | Ya |
| `GET` | `/v1/profile` | Mengambil data profil pengguna/pelamar | Ya |
| `PUT` | `/v1/profile` | Memperbarui data profil pengguna/pelamar | Ya |

---

## 🔍 Detail Spesifikasi Endpoint

### 1. Ping Automation
- **Method:** `GET`
- **Path:** `/v1/automation/ping`
- **Headers:** `Authorization: Bearer <TOKEN>`

**Response 200 OK:**
```json
{
  "message": "Automation access granted.",
  "user": "admin@example.com"
}
```

**Response 401 Unauthorized:**
```json
{
  "message": "Unauthenticated."
}
```

**cURL Request:**
```bash
curl -X GET "https://search.onrender.com/api/v1/automation/ping" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

---

### 2. Daftar Perusahaan (Admin)
- **Method:** `GET`
- **Path:** `/v1/admin/companies`
- **Query Parameters:**
  - `status` (string, opsional): Filter berdasarkan status (contoh: `verified`, `rejected`)
  - `source` (string, opsional): Sumber data perusahaan
  - `q` (string, opsional): Kata kunci pencarian nama perusahaan
  - `page` (integer, opsional): Nomor halaman (default: `1`)
  - `per_page` (integer, opsional): Jumlah item per halaman (default: `15`)

**Response 200 OK:**
```json
{
  "data": [
    {
      "id": 1,
      "name": "PT Teknologi Maju",
      "status": "verified",
      "source": "import",
      "created_at": "2023-10-01T00:00:00.000000Z"
    }
  ],
  "links": {
    "first": "...",
    "last": "..."
  },
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 1
  }
}
```

**cURL Request:**
```bash
curl -X GET "https://search.onrender.com/api/v1/admin/companies?status=verified&page=1" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

---

### 3. Verifikasi Perusahaan
- **Method:** `POST`
- **Path:** `/v1/admin/companies/{id}/verify`
- **Path Parameters:**
  - `id` (integer, wajib): ID perusahaan
- **Body JSON:**
  ```json
  {
    "status": "verified"
  }
  ```
  *(Nilai yang diizinkan untuk `status`: `verified` atau `rejected`)*

**Response 200 OK:**
```json
{
  "message": "Company status updated successfully.",
  "company": {
    "id": 1,
    "name": "PT Teknologi Maju",
    "status": "verified"
  }
}
```

**Response 404 Not Found:**
```json
{
  "message": "Company not found."
}
```

**cURL Request:**
```bash
curl -X POST "https://search.onrender.com/api/v1/admin/companies/1/verify" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"status": "verified"}'
```

---

### 4. Ambil Profil Pelamar
- **Method:** `GET`
- **Path:** `/v1/profile`

**Response 200 OK:**
```json
{
  "id": 10,
  "jurusan": "Teknik Informatika",
  "skills": ["PHP", "Laravel", "JavaScript"],
  "ringkasan": "Backend Developer berpengalaman..."
}
```

**cURL Request:**
```bash
curl -X GET "https://search.onrender.com/api/v1/profile" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

---

### 5. Perbarui Profil Pelamar
- **Method:** `PUT`
- **Path:** `/v1/profile`
- **Body JSON:**
  ```json
  {
    "jurusan": "Sistem Informasi",
    "skills": ["Laravel", "MySQL", "Docker"],
    "ringkasan": "Software Engineer berfokus pada arsitektur backend."
  }
  ```

**Response 200 OK:**
```json
{
  "id": 10,
  "jurusan": "Sistem Informasi",
  "skills": ["Laravel", "MySQL", "Docker"],
  "ringkasan": "Software Engineer berfokus pada arsitektur backend.",
  "updated_at": "2023-10-25T10:00:00.000000Z"
}
```

**cURL Request:**
```bash
curl -X PUT "https://search.onrender.com/api/v1/profile" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"jurusan": "Sistem Informasi", "skills": ["Laravel", "MySQL"]}'
```

---

## ⚠️ Kode Error & Penanganan

API ini menggunakan standar kode status HTTP untuk mengindikasikan keberhasilan atau kegagalan suatu permintaan:

| Kode Status | Deskripsi Error | Penanganan Umum |
| :--- | :--- | :--- |
| `200 OK` | Permintaan berhasil diproses. | Lanjutkan pemrosesan data pada respons. |
| `201 Created` | Sumber daya (*resource*) baru berhasil dibuat. | Ambil data dari payload balasan jika diperlukan. |
| `400 Bad Request` | Format JSON tidak valid atau parameter salah. | Periksa kembali struktur payload atau parameter query. |
| `401 Unauthorized` | Token autentikasi tidak disertakan atau kedaluwarsa. | Perbarui token akses (*Bearer Token*) pada header `Authorization`. |
| `403 Forbidden` | Akun tidak memiliki hak akses (*privilege*) ke endpoint ini. | Pastikan level akun pengguna sudah sesuai (Admin/Pelamar). |
| `404 Not Found` | Endpoint atau ID sumber daya tidak ditemukan. | Periksa kembali URL path atau ID yang dikirimkan. |
| `422 Unprocessable Entity` | Gagal validasi data masukan (*form request validation*). | Periksa detail error validasi pada body respons dan sesuaikan input. |
| `500 Internal Server Error` | Terjadi kesalahan pada sisi server/database. | Laporkan kendala kepada tim pengembang backend. |

**Contoh Format Respons Error (422 Unprocessable Entity):**
```json
{
  "message": "The given data was invalid.",
  "errors": {
    "status": [
      "The selected status is invalid."
    ]
  }
}