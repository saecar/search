# Search API Reference

> > Layanan RESTful Web API berperan sebagai mesin penggerak data yang komprehensif untuk pengelolaan otomasi pencarian, manajemen data perusahaan, antrean sistem, profil pelamar, dan pencocokan berbasis kecerdasan buatan (AI) terintegrasi.

## 🌐 Base URL

| Environment | Base URL |
| :--- | :--- |
| **Development (Lokal)** | `http://localhost:5000/api` |
| **Production** | `https://search.onrender.com/api` |

---

## 🔐 Autentikasi

Sebagian besar endpoint dalam layanan ini memerlukan mekanisme autentikasi menggunakan token akses berbasis *Bearer Token*. Token harus disertakan pada setiap pengiriman HTTP Request melalui header `Authorization`.

**Contoh Header:**
```http
Authorization: Bearer <your_api_token_here>
Accept: application/json
```

---

## 📋 Daftar Endpoint

| Method | Path | Keterangan | Auth |
| :--- | :--- | :--- | :--- |
| `GET` | `/v1/automation/ping` | Memeriksa status kesehatan koneksi/akses otomasi | Ya |
| `GET` | `/v1/admin/companies` | Menampilkan daftar seluruh perusahaan (dengan filter) | Ya |
| `POST` | `/v1/admin/companies/{id}/verify` | Memverifikasi atau menolak data perusahaan | Ya |
| `GET` | `/v1/automation/queue-status` | Mendapatkan status antrean sistem otomasi | Ya |
| `POST` | `/v1/automation/queue/send-now` | Memicu eksekusi pengiriman antrean secara langsung | Ya |
| `POST` | `/v1/automation/imports/preview` | Pratinjau data impor perusahaan dari file | Ya |
| `POST` | `/v1/automation/imports` | Memulai proses impor data perusahaan | Ya |
| `GET` | `/v1/automation/imports` | Mendapatkan daftar riwayat batch impor | Ya |
| `GET` | `/v1/automation/imports/{id}` | Menampilkan detail batch impor berdasarkan ID | Ya |
| `POST` | `/v1/automation/matches` | Memicu pencocokan AI untuk perusahaan | Ya |
| `GET` | `/v1/automation/matches` | Mendapatkan daftar hasil pencocokan perusahaan | Ya |
| `PATCH` | `/v1/automation/matches/{id}` | Memperbarui/meninjau hasil kecocokan spesifik | Ya |
| `GET` | `/v1/profile` | Mendapatkan profil data pelamar yang sedang login | Ya |
| `PUT` | `/v1/profile` | Memperbarui informasi profil pelamar | Ya |

---

## 🔍 Detail Spesifikasi Endpoint

### 1. Ping Automation
* **Method:** `GET`
* **Path:** `/v1/automation/ping`
* **Headers:**
  * `Authorization: Bearer <token>`
  * `Accept: application/json`

#### Response (200 OK)
```json
{
  "message": "Automation access granted.",
  "user": "john.doe@example.com"
}
```

#### Response (401 Unauthorized)
```json
{
  "message": "Unauthenticated."
}
```

#### Contoh cURL
```bash
curl -X GET "http://localhost:5000/api/v1/automation/ping" \
  -H "Authorization: Bearer <your_token>" \
  -H "Accept: application/json"
```

---

### 2. List Admin Companies
* **Method:** `GET`
* **Path:** `/v1/admin/companies`
* **Query Parameters:**
  * `status` (string, optional): Filter berdasarkan status perusahaan (`verified`, `rejected`, dll).
  * `source` (string, optional): Filter berdasarkan sumber data.
  * `q` (string, optional): Kata kunci pencarian nama perusahaan.
  * `page` (integer, optional): Nomor halaman paginasi (Default: `1`).
  * `per_page` (integer, optional): Jumlah item per halaman (Default: `15`).

#### Response (200 OK)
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
    "first": "http://localhost:5000/api/v1/admin/companies?page=1",
    "last": "http://localhost:5000/api/v1/admin/companies?page=1"
  },
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 1
  }
}
```

#### Contoh cURL
```bash
curl -X GET "http://localhost:5000/api/v1/admin/companies?status=verified&page=1" \
  -H "Authorization: Bearer <your_token>" \
  -H "Accept: application/json"
```

---

### 3. Verify Admin Company
* **Method:** `POST`
* **Path:** `/v1/admin/companies/{id}/verify`
* **Path Parameters:**
  * `id` (integer, required): ID unik perusahaan.
* **Body JSON:**
  ```json
  {
    "status": "verified"
  }
  ```
  *(Catatan nilai `status`: `verified` atau `rejected`)*

#### Response (200 OK)
```json
{
  "message": "Company status successfully updated.",
  "company": {
    "id": 1,
    "name": "PT Teknologi Maju",
    "status": "verified"
  }
}
```

#### Response (404 Not Found)
```json
{
  "message": "Company not found."
}
```

#### Contoh cURL
```bash
curl -X POST "http://localhost:5000/api/v1/admin/companies/1/verify" \
  -H "Authorization: Bearer <your_token>" \
  -H "Content-Type: application/json" \
  -d '{"status": "verified"}'
```

---

### 4. Fetch Profile
* **Method:** `GET`
* **Path:** `/v1/profile`

#### Response (200 OK)
```json
{
  "id": 5,
  "jurusan": "Teknik Informatika",
  "skills": ["PHP", "Laravel", "JavaScript"],
  "ringkasan": "Backend developer berpengalaman..."
}
```

#### Contoh cURL
```bash
curl -X GET "http://localhost:5000/api/v1/profile" \
  -H "Authorization: Bearer <your_token>" \
  -H "Accept: application/json"
```

---

### 5. Update Profile
* **Method:** `PUT`
* **Path:** `/v1/profile`
* **Body JSON:**
  ```json
  {
    "jurusan": "Sistem Informasi",
    "skills": ["Python", "FastAPI", "MySQL"],
    "ringkasan": "Fullstack developer yang adaptif."
  }
  ```

#### Response (200 OK)
```json
{
  "id": 5,
  "jurusan": "Sistem Informasi",
  "skills": ["Python", "FastAPI", "MySQL"],
  "ringkasan": "Fullstack developer yang adaptif."
}
```

#### Contoh cURL
```bash
curl -X PUT "http://localhost:5000/api/v1/profile" \
  -H "Authorization: Bearer <your_token>" \
  -H "Content-Type: application/json" \
  -d '{"jurusan": "Sistem Informasi", "skills": ["Python", "FastAPI"], "ringkasan": "Updated profile"}'
```

---

## ⚠️ Kode Error & Penanganan

Sistem menggunakan kode status HTTP standar untuk mengindikasikan keberhasilan atau kegagalan suatu permintaan:

| Kode Status | Deskripsi Error | Penanganan Umum |
| :--- | :--- | :--- |
| `200 OK` | Permintaan berhasil diproses. | - |
| `201 Created` | Sumber data baru berhasil dibuat. | - |
| `400 Bad Request` | Permintaan tidak valid / kesalahan format parameter input. | Periksa kembali payload atau query parameter yang dikirim. |
| `401 Unauthorized` | Token akses tidak valid, kedaluwarsa, atau tidak disertakan. | Lakukan autentikasi ulang dan pastikan header `Authorization` terpasang dengan benar. |
| `403 Forbidden` | Kredensial valid, namun Anda tidak memiliki hak akses ke resource ini. | Hubungi administrator untuk eskalasi hak akses. |
| `404 Not Found` | Resource atau endpoint yang diminta tidak ditemukan. | Periksa kembali URL path atau ID parameter yang dikirim. |
| `422 Unprocessable Entity` | Validasi data gagal (Laravel Validation Error). | Periksa struktur atribut body JSON yang wajib diisi sesuai spesifikasi. |
| `500 Internal Server Error` | Terjadi kesalahan pada sisi server/backend. | Coba beberapa saat lagi atau laporkan kendala ke tim Technical Support. |