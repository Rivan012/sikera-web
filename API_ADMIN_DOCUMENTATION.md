# Panduan REST API Admin SIKERA (`v1`)

Panduan lengkap penggunaan seluruh **55 endpoint REST API Admin** SIKERA yang terpusat di bawah prefix `/api/v1/admin/`.

- **Base URL Lokal:** `http://localhost:8000/api/v1/admin`
- **Base URL Produksi:** `https://sikera.my.id/api/v1/admin`
- **Referensi API Mahasiswa / Publik:** [API_DOCUMENTATION.md](API_DOCUMENTATION.md)

---

## Autentikasi, Hak Akses, & Konvensi

Seluruh endpoint di bawah `/api/v1/admin/*` dilindungi middleware:
1. `auth:sanctum` (Bearer Token Sanctum yang diperoleh dari `POST /api/v1/auth/login`)
2. `can:use-active-account` (hanya akun dengan peran aktif `admin` atau `mahasiswa`)
3. `can:access-admin` (khusus pengguna dengan `role = "admin"`)

### Cara Mendapatkan Token Admin
```http
POST /api/v1/auth/login
Accept: application/json
Content-Type: application/json

{
  "email": "admin@sikera.id",
  "password": "password"
}
```
Ambil nilai `data.token` dari respons, lalu kirim pada setiap request admin:

```http
Authorization: Bearer <TOKEN>
Accept: application/json
Content-Type: application/json
```

> **Catatan Unggah Berkas (`multipart/form-data`):**
> - Untuk endpoint yang mengunggah file (`pdf_file`, `banner_file`, `excel_file`, `image_file`), kirim sebagai `multipart/form-data` dan **jangan** menyetel header `Content-Type: application/json`.
> - Untuk endpoint `PUT` atau `PATCH` yang membawa file upload (seperti mengganti `pdf_file` subbab atau `image_file` poster), PHP tidak memparsing body multipart pada method `PUT`/`PATCH` secara langsung. Kirim request menggunakan `POST` dengan tambahan field form `_method=PUT` atau `_method=PATCH`.

### Kode Status & Format Error Standar

| Status HTTP | Arti | Contoh Kondisi |
| --- | --- | --- |
| `200 OK` | Berhasil membaca, memperbarui, menghapus, atau mengunduh data | `GET`, `PUT`, `PATCH`, `DELETE`, unduh template/export |
| `201 Created` | Resource baru berhasil dibuat | `POST` user, modul, subbab, soal, poster, rating baru, layanan |
| `400 Bad Request` | Gagal memproses berkas impor Excel | Format isi workbook rusak/tidak terbaca |
| `401 Unauthorized` | Token tidak dikirim, kedaluwarsa, atau tidak valid | Header `Authorization` kosong/salah |
| `403 Forbidden` | Pengguna terautentikasi tetapi bukan `admin` | Token akun `mahasiswa` atau peran non-aktif |
| `404 Not Found` | ID resource tidak ditemukan atau tidak cocok dengan parent-nya | ID modul/subbab/evaluasi/user tidak ada |
| `422 Unprocessable Entity` | Validasi payload gagal atau melanggar aturan bisnis | Field wajib kosong, format salah, hapus akun admin sendiri |

Contoh respons `422`:
```json
{
  "message": "Judul poster wajib diisi.",
  "errors": {
    "title": ["Judul poster wajib diisi."]
  }
}
```

---

## Daftar Cepat Seluruh Endpoint Admin (55 Route)

| Modul | Method & Endpoint | Fungsi |
| --- | --- | --- |
| Dashboard | `GET /api/v1/admin/dashboard` | Ringkasan metrik riset, N-Gain, fakultas, & evaluasi terbaru |
| Pengguna | `GET /api/v1/admin/users` | Daftar pengguna aktif (`mahasiswa` & `admin`) + filter & cari |
| Pengguna | `POST /api/v1/admin/users` | Tambah pengguna baru |
| Pengguna | `GET /api/v1/admin/users/{user}` | Detail pengguna + ringkasan nilai evaluasi |
| Pengguna | `PUT \| PATCH /api/v1/admin/users/{user}` | Perbarui data atau kata sandi pengguna |
| Pengguna | `DELETE /api/v1/admin/users/{user}` | Hapus pengguna (menolak hapus akun sendiri) |
| Modul | `GET /api/v1/admin/modules` | Daftar modul lengkap (subbab, PDF, video, kuis + kunci) |
| Modul | `POST /api/v1/admin/modules` | Buat modul baru + subbab PDF pertama |
| Modul | `GET /api/v1/admin/modules/{id}` | Detail satu modul untuk admin |
| Modul | `DELETE /api/v1/admin/modules/{id}` | Hapus modul & file PDF terkait |
| Modul | `GET /api/v1/admin/modules/template` | Unduh template Excel modul (`.xlsx`) |
| Modul | `POST /api/v1/admin/modules/import` | Impor massal modul, subbab, & soal via Excel |
| Modul | `GET /api/v1/admin/modules/preview-banner` | Preview SVG banner modul |
| Modul | `POST /api/v1/admin/modules/{id}/banner` | Perbarui banner modul (`auto`, `upload`, atau `url`) |
| Subbab | `POST /api/v1/admin/modules/{id}/topics` | Tambah subbab PDF baru ke modul |
| Subbab | `PUT /api/v1/admin/modules/{id}/topics/reorder` | Urutkan ulang `order_index` subbab dalam modul |
| Subbab | `PUT \| PATCH /api/v1/admin/modules/{id}/topic/{topicId}` | Edit kode/judul subbab & opsional ganti PDF |
| Subbab | `DELETE /api/v1/admin/modules/{id}/topic/{topicId}` | Hapus subbab & file PDF terkait |
| Kuis Subbab | `GET \| PUT \| DELETE /api/v1/admin/modules/{moduleId}/topic/{topicId}/quiz` | Baca, simpan, & hapus kuis singkat pada subbab PDF |
| Video Subbab | `GET \| PUT \| POST \| DELETE /api/v1/admin/modules/{moduleId}/topic/{topicId}/videos` (alias `/video`, satuan `DELETE .../videos/{videoId}`) | Baca, simpan (1 sampai 10 video), tambah satuan, & hapus video YouTube pendamping subbab PDF |
| Bank Pre-Test | `GET \| POST /api/v1/admin/pretest-questions` | Daftar & tambah soal Pre-Test umum |
| Bank Pre-Test | `PUT \| DELETE /api/v1/admin/pretest-questions/{id}` | Perbarui & hapus soal Pre-Test |
| Bank Pre-Test | `GET /api/v1/admin/pretest-questions/template` | Unduh template Excel soal Pre-Test |
| Bank Pre-Test | `POST /api/v1/admin/pretest-questions/import` | Impor massal soal Pre-Test via Excel |
| Bank Post-Test | `GET \| POST /api/v1/admin/posttest-questions` | Daftar & tambah soal Post-Test umum |
| Bank Post-Test | `PUT \| DELETE /api/v1/admin/posttest-questions/{id}` | Perbarui & hapus soal Post-Test |
| Bank Post-Test | `GET /api/v1/admin/posttest-questions/template` | Unduh template Excel soal Post-Test |
| Bank Post-Test | `POST /api/v1/admin/posttest-questions/import` | Impor massal soal Post-Test via Excel |
| Poster | `GET \| POST /api/v1/admin/posters` | Daftar & tambah poster visual Kaspro |
| Poster | `GET \| PUT \| PATCH \| DELETE /api/v1/admin/posters/{poster}` | Detail, edit, & hapus poster Kaspro |
| Evaluasi | `GET /api/v1/admin/evaluations` | Daftar hasil evaluasi terpaginasi + statistik N-Gain |
| Evaluasi | `GET /api/v1/admin/evaluations/{id}` | Detail lembar jawaban per butir soal (PG & Likert) |
| Evaluasi | `GET /api/v1/admin/evaluations/export` | Ekspor data Post-Test ke berkas Excel (`.xlsx`) |
| Google Sheets | `GET /api/v1/admin/sheets` | Log sinkronisasi Google Sheets & rekap responden |
| Rating | `GET \| POST /api/v1/admin/ratings` | Daftar rating + ringkasan distribusi, & simpan rating |
| Rating | `GET \| PUT \| PATCH \| DELETE /api/v1/admin/ratings/{rating}` | Detail, ubah nilai, & hapus rating |
| Direktori Layanan | `GET \| POST /api/v1/admin/hotlines` | Daftar & tambah layanan rujukan landing page |
| Direktori Layanan | `GET \| PUT \| PATCH \| DELETE /api/v1/admin/hotlines/{hotline}` | Detail, edit, & hapus layanan rujukan |

---

## 1. Dashboard Admin

### `GET /api/v1/admin/dashboard`
Mengembalikan ringkasan statistik riset, rata-rata skor Pre-Test/Post-Test, indeks N-Gain, sebaran fakultas, 10 evaluasi terbaru, serta jumlah log aktivitas.

**Response `200 OK`:**
```json
{
  "success": true,
  "message": "Data ringkasan dashboard admin berhasil dimuat.",
  "data": {
    "total_mahasiswa": 42,
    "pretest_done": 36,
    "posttest_done": 24,
    "participation_rate": 85.7,
    "avg_n_gain": 0.742,
    "n_gain_category": "Tinggi",
    "avg_pre_score": 58.4,
    "avg_post_score": 89.2,
    "scores_by_module": [
      { "modul": "Modul 1", "pre": 58.4, "post": 89.2 }
    ],
    "fakultas_stats": [
      { "fakultas": "FKIP", "total": 14 }
    ],
    "recent_evaluations": [
      {
        "id": 18,
        "type": "post_test",
        "module_number": null,
        "total_score": 90,
        "pre_score": 50.0,
        "post_score": 90,
        "n_gain_score": 0.8,
        "paired_n_gain": 0.8,
        "submitted_at": "2026-12-25T10:15:00+07:00",
        "submitted_at_label": "25 Dec 2026, 10:15",
        "user_name": "Aisyah Putri",
        "user_nim": "A1A026001"
      }
    ],
    "total_pretest_questions": 12,
    "total_posttest_questions": 12,
    "total_period_logs": 65,
    "total_daily_activities": 180
  }
}
```

---

## 2. Manajemen Pengguna (`/api/v1/admin/users`)

Hanya mengelola akun dengan peran aktif (`mahasiswa` dan `admin`). Akun peran lama non-aktif (`dosen_pa`) tidak muncul di daftar, tidak dapat ditetapkan, dan mengembalikan `404 Not Found`.

### 2.1. Daftar Pengguna
- **Method & URL:** `GET /api/v1/admin/users`
- **Query Parameter Opsional:**
  - `role`: `all` (default), `mahasiswa`, atau `admin`
  - `q`: pencarian pada `name`, `email`, `nim`, atau `initials`
- **Response `200 OK`:**
  ```json
  {
    "success": true,
    "message": "Daftar pengguna berhasil dimuat.",
    "data": {
      "users": [
        {
          "id": 12,
          "name": "Budi Santoso",
          "initials": "BS",
          "email": "budi@unib.ac.id",
          "nim": "G1A026099",
          "role": "mahasiswa",
          "usia": 20,
          "gender": "L",
          "prodi": "Informatika",
          "fakultas": "Teknik",
          "points": 50,
          "is_biodata_filled": true,
          "pretest_completed": true,
          "posttest_completed": false,
          "pretest_avg_score": 70.0,
          "pretest_modules_count": 1,
          "posttest_score": null,
          "n_gain_score": null
        }
      ],
      "filters": { "role": "all", "q": null },
      "summary": {
        "total_all_users": 43,
        "total_mahasiswa_users": 42,
        "total_admin_users": 1
      }
    }
  }
  ```

### 2.2. Detail Pengguna
- **Method & URL:** `GET /api/v1/admin/users/{user}`
- **Response `200 OK`:** `{ "success": true, "message": "...", "data": { "user": { ... } } }`

### 2.3. Tambah Pengguna
- **Method & URL:** `POST /api/v1/admin/users`
- **Request Body (`application/json`):**
  - Wajib: `name`, `email` (unik), `role` (`mahasiswa|admin`), `password` (min. 6), `password_confirmation`
  - Opsional: `initials` (otomatis dibuat dari nama bila kosong), `nim` (unik, dinormalisasi huruf besar), `usia` (10-100), `gender` (`L|P`), `agama`, `prodi`, `fakultas`, `pendidikan_terakhir`, `points` (min. 0), `is_biodata_filled` (bool), `pretest_completed` (bool), `posttest_completed` (bool)
  ```json
  {
    "name": "Budi Santoso",
    "email": "budi@unib.ac.id",
    "nim": "G1A026099",
    "role": "mahasiswa",
    "usia": 20,
    "gender": "L",
    "prodi": "Informatika",
    "fakultas": "Fakultas Teknik",
    "is_biodata_filled": true,
    "password": "secret123",
    "password_confirmation": "secret123"
  }
  ```
- **Response:** `201 Created`

### 2.4. Perbarui Pengguna
- **Method & URL:** `PUT /api/v1/admin/users/{user}` (wajib kirim `name`, `email`, `role`) atau `PATCH /api/v1/admin/users/{user}` (parsial, cukup kirim field yang diubah).
- **Kata Sandi:** Hanya berubah apabila `password` dan `password_confirmation` dikirim tidak kosong.
- **Response:** `200 OK`

### 2.5. Hapus Pengguna
- **Method & URL:** `DELETE /api/v1/admin/users/{user}`
- **Response:** `200 OK`, atau `422 Unprocessable Entity` bila mencoba menghapus akun admin yang sedang login.

---

## 3. Manajemen Modul, Subbab PDF, Banner, Kuis, & Video (`/api/v1/admin/modules`)

### 3.1. Daftar & Detail Modul Admin
- `GET /api/v1/admin/modules` -> Mengembalikan `data.modules` (lengkap dengan `raw_banner_image`, semua `topics`, metadata PDF, `videos`, `video`, dan `quiz` beserta `correct_answer`), `total_topics`, `pdf_topics_count`, dan `next_module_number`.
- `GET /api/v1/admin/modules/{id}` -> Mengembalikan detail satu modul (`404` bila tidak ada).

### 3.2. Buat Modul Baru + Subbab PDF Pertama
- **Method & URL:** `POST /api/v1/admin/modules` (`multipart/form-data`)
- **Field Form:**
  - `module_number` (integer >= 1, unik, wajib)
  - `title` (string, maks. 255, wajib)
  - `subtitle` (string, maks. 255, opsional)
  - `description` (string, wajib)
  - `estimated_time` (string, maks. 100, wajib, contoh: `"15 Menit"`)
  - `banner_mode` (`auto|upload|url`, default `auto`)
  - `banner_theme` (`teal|amber|rose|indigo|emerald|purple`, default `teal`)
  - `banner_image` (string URL/path bila `banner_mode=url`)
  - `banner_file` (file `jpeg,png,jpg,gif,svg,webp`, maks. 5 MB bila `banner_mode=upload`)
  - `topic_code` (string, maks. 20, wajib, contoh: `"5.1"`)
  - `topic_title` (string, maks. 255, wajib)
  - `pdf_file` (file `.pdf`, `application/pdf`, maks. 20 MB, **wajib**)
- **Response:** `201 Created` dengan `data.module` dan `data.topic`.

### 3.3. Hapus Modul
- **Method & URL:** `DELETE /api/v1/admin/modules/{id}`
- Menghapus modul, seluruh subbab, serta file PDF terkait dari storage. Bank soal Pre-Test dan Post-Test umum tetap dipertahankan.

### 3.4. Template & Impor Excel Modul
- **Unduh Template:** `GET /api/v1/admin/modules/template` -> Mengunduh `Format_Modul_Edukasi_SIKERA.xlsx` (`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`).
- **Impor Excel:** `POST /api/v1/admin/modules/import` (`multipart/form-data`)
  - `excel_file` (file `.xlsx|.xls`, maks. 15 MB, wajib)
  - `overwrite` (boolean, default `true`, opsional)
  - **Response `200 OK`:** Statistik jumlah modul, subbab, dan soal yang dibuat/diperbarui.

### 3.5. Preview & Perbarui Banner Modul
- **Preview SVG:** `GET /api/v1/admin/modules/preview-banner?number=5&title=Judul&subtitle=Subjudul&theme=indigo` -> Mengembalikan gambar `image/svg+xml`.
- **Update Banner:** `POST /api/v1/admin/modules/{id}/banner` (`multipart/form-data` atau JSON untuk `url`/`auto`)
  - `banner_mode`: `auto|upload|url`
  - `banner_theme`: `teal|amber|rose|indigo|emerald|purple`
  - `banner_image`: string URL/path
  - `banner_file`: file gambar maks. 5 MB
  - **Response `200 OK`:** `data.module` berisi `banner_image` (URL API publik) dan `raw_banner_image`.

### 3.6. Kelola Subbab Materi
- **Tambah Subbab PDF:** `POST /api/v1/admin/modules/{id}/topics` (`multipart/form-data`)
  - Field wajib: `topic_code`, `title`, `pdf_file` (`.pdf`, maks. 20 MB).
  - **Response:** `201 Created`
- **Edit Subbab:** `PUT /api/v1/admin/modules/{id}/topic/{topicId}` atau `PATCH /api/v1/admin/modules/{id}/topic/{topicId}`
  - Field: `topic_code`, `title`, opsional `pdf_file` (bila ingin mengganti file PDF lama; pakai `POST` + `_method=PATCH` untuk upload multipart).
  - Mengembalikan `404` bila `topicId` bukan milik modul `{id}`.
- **Hapus Subbab:** `DELETE /api/v1/admin/modules/{id}/topic/{topicId}` -> Menghapus subbab beserta file PDF-nya.
- **Urutkan Ulang Subbab:** `PUT /api/v1/admin/modules/{id}/topics/reorder`
  ```json
  {
    "topic_ids": [14, 12, 13]
  }
  ```
  Wajib memuat seluruh ID subbab milik modul `{id}` tanpa duplikat dan tanpa ID modul lain.

### 3.7. Kelola Kuis Singkat pada Subbab PDF
Satu subbab PDF dapat memiliki maksimal 1 kuis (1 sampai 10 soal, masing-masing 2 sampai 6 pilihan berlabel `A` sampai `F`).
- `GET /api/v1/admin/modules/{moduleId}/topic/{topicId}/quiz` -> Mengembalikan kuis lengkap dengan `correct_answer` dan `explanation` (`404` bila belum ada).
- `PUT /api/v1/admin/modules/{moduleId}/topic/{topicId}/quiz` -> Buat (`201`) atau perbarui (`200`):
  ```json
  {
    "position": "middle",
    "questions": [
      {
        "question_text": "Berapa rentang siklus haid normal?",
        "options": [
          { "label": "A", "text": "21 sampai 35 hari" },
          { "label": "B", "text": "5 sampai 10 hari" }
        ],
        "correct_answer": "A",
        "explanation": "Siklus fisiologis normal berkisar 21 hingga 35 hari."
      }
    ]
  }
  ```
  Nilai `position`: `start`, `middle`, atau `end`. Subbab tanpa PDF ditolak dengan `422` (`errors.topic_id`).
- `DELETE /api/v1/admin/modules/{moduleId}/topic/{topicId}/quiz` -> Hapus kuis dan riwayat percobaannya.

### 3.8. Kelola Video YouTube Pendamping pada Subbab PDF
Satu subbab PDF dapat memiliki 1 hingga 10 video YouTube pendamping, masing-masing dengan titik kemunculan (`start`, `middle`, atau `end`) dan urutan (`order_index`).
- `GET /api/v1/admin/modules/{moduleId}/topic/{topicId}/videos` (alias `/video`) -> Mengembalikan `data.videos` dan `data.video` (`404` bila belum ada).
- `PUT /api/v1/admin/modules/{moduleId}/topic/{topicId}/videos` (alias `/video`) -> Buat (`201`) atau perbarui seluruh daftar (`200`):
  ```json
  {
    "videos": [
      {
        "position": "start",
        "youtube_video_id": "https://youtu.be/v3F4QW_h32M",
        "description": "Ringkasan visual pembuka materi (opsional, maks. 5.000 karakter)."
      },
      {
        "position": "end",
        "youtube_video_id": "https://www.youtube.com/watch?v=e7zP-b-YnS0",
        "description": "Ringkasan visual penutup materi."
      }
    ]
  }
  ```
  Payload objek tunggal (`position`, `youtube_video_id`, `description`) tetap didukung untuk kompatibilitas lama. Field `youtube_video_id` menerima URL YouTube (`watch?v=`, `youtu.be/`, `/embed/`, `/shorts/`, `/live/`) maupun ID 11 karakter langsung.
- `POST /api/v1/admin/modules/{moduleId}/topic/{topicId}/videos` -> Tambah satu video baru (`201`, ditolak `422` bila melebihi 10 video atau subbab non-PDF).
- `DELETE /api/v1/admin/modules/{moduleId}/topic/{topicId}/videos/{videoId}` -> Hapus satu video tertentu dan rapikan ulang `order_index`.
- `DELETE /api/v1/admin/modules/{moduleId}/topic/{topicId}/video` -> Hapus seluruh video pendamping dari subbab.

---

## 4. Bank Soal Pre-Test & Post-Test Umum

Baik Pre-Test maupun Post-Test menggunakan bank soal umum (`module_target = null`) dan mendukung dua bentuk soal (`answer_format`): `multiple_choice` dan `likert`.

### Endpoint
- **Pre-Test:**
  - `GET /api/v1/admin/pretest-questions`
  - `POST /api/v1/admin/pretest-questions`
  - `PUT /api/v1/admin/pretest-questions/{id}`
  - `DELETE /api/v1/admin/pretest-questions/{id}`
  - `GET /api/v1/admin/pretest-questions/template`
  - `POST /api/v1/admin/pretest-questions/import`
- **Post-Test:**
  - `GET /api/v1/admin/posttest-questions`
  - `POST /api/v1/admin/posttest-questions`
  - `PUT /api/v1/admin/posttest-questions/{id}`
  - `DELETE /api/v1/admin/posttest-questions/{id}`
  - `GET /api/v1/admin/posttest-questions/template`
  - `POST /api/v1/admin/posttest-questions/import`

### Contoh Payload Pilihan Ganda (`multiple_choice`)
```json
{
  "answer_format": "multiple_choice",
  "question_text": "Organ utama yang menghasilkan ovum adalah?",
  "options": [
    { "label": "A", "text": "Ovarium" },
    { "label": "B", "text": "Uterus" },
    { "label": "C", "text": "Tuba Falopi" },
    { "label": "D", "text": "Serviks" }
  ],
  "correct_answer": "A",
  "explanation": "Ovarium memproduksi sel telur serta hormon estrogen dan progesteron."
}
```
*(Mendukung 2 hingga 26 pilihan berlabel `A` sampai `Z`, serta format lama `option_a` sampai `option_d`.)*

### Contoh Payload Skala Likert (`likert`)
```json
{
  "answer_format": "likert",
  "question_text": "Saya memahami langkah menjaga kebersihan organ reproduksi saat menstruasi.",
  "options": [
    { "label": "A", "text": "Sangat Setuju", "points": 4 },
    { "label": "B", "text": "Setuju", "points": 3 },
    { "label": "C", "text": "Kurang Setuju", "points": 2 },
    { "label": "D", "text": "Tidak Setuju", "points": 1 }
  ],
  "explanation": "Item skala sikap Likert tidak membutuhkan correct_answer."
}
```

### Impor Massal Excel (`/import`)
- Kirim `multipart/form-data` dengan `excel_file` (`.xlsx`, maks. 10 MB) dan opsional `overwrite` (`true|false`, default `true`).

---

## 5. Manajemen Poster Visual Kaspro (`/api/v1/admin/posters`)

- `GET /api/v1/admin/posters` -> Daftar seluruh poster diurutkan terbaru.
- `GET /api/v1/admin/posters/{poster}` -> Detail satu poster.
- `POST /api/v1/admin/posters` (`application/json` atau `multipart/form-data`):
  - Wajib: `title` (maks. 255), `category` (maks. 255), `caption`
  - Opsional: `share_text` (default `"Edukasi SIKERA UNIB"`), `image_file` (gambar `jpeg,png,jpg,webp`, maks. 5 MB; default `/images/feed-new.svg`)
  - **Response:** `201 Created`
- `PUT | PATCH /api/v1/admin/posters/{poster}` -> Perbarui metadata poster dan/atau ganti `image_file` (file unggahan lama di storage otomatis dihapus).
- `DELETE /api/v1/admin/posters/{poster}` -> Hapus poster beserta gambar unggahannya.

---

## 6. Analisis & Lembar Jawaban Evaluasi (`/api/v1/admin/evaluations`)

### 6.1. Daftar Evaluasi Terpaginasi & Ringkasan N-Gain
- **Method & URL:** `GET /api/v1/admin/evaluations`
- **Query Parameter Opsional:**
  - `type`: `all` (default), `pre_test`, atau `post_test`
  - `module`: `all` (default), `general` (evaluasi umum `module_number = null`), atau nomor modul (`1`, `2`, dst.)
  - `q`: pencarian berdasarkan nama, NIM, inisial, atau prodi mahasiswa
  - `per_page`: jumlah baris per halaman (`1` sampai `100`, default `15`)
  - `page`: nomor halaman
- **Response `200 OK`:** Memuat `data.evaluations`, `data.pagination`, `data.filters`, dan `data.summary` (`total_evaluations`, `total_posttests`, `total_pretests`, `avg_post_score`, `avg_pre_score`, `avg_n_gain`, `high_gain_count`, `medium_gain_count`, `low_gain_count`).

### 6.2. Detail Lembar Jawaban Evaluasi
- **Method & URL:** `GET /api/v1/admin/evaluations/{id}`
- **Response `200 OK`:** Memuat `evaluation`, `student`, `question_items` (jawaban pengguna, kunci jawaban, status benar/poin Likert, penjelasan, dan jawaban pembanding), `correct_count`, `total_questions`, `mc_questions_count`, `mc_correct_count`, `likert_questions_count`, `likert_earned_points`, `likert_max_points`, dan `comparison_score`.

### 6.3. Ekspor Excel Post-Test
- **Method & URL:** `GET /api/v1/admin/evaluations/export`
- **Query Parameter Opsional:** `module`, `q`
- **Response `200 OK`:** Binary download `.xlsx` (`Data_Post_Test_SIKERA_YYYYMMDD_HHMMSS.xlsx`).

---

## 7. Lembar Data Google Sheets & Log Sinkronisasi (`/api/v1/admin/sheets`)

### `GET /api/v1/admin/sheets`
Mengembalikan ringkasan sinkronisasi, 20 log sinkronisasi terbaru, dan tabulasi seluruh responden mahasiswa.

**Response `200 OK`:**
```json
{
  "success": true,
  "message": "Data lembar sinkronisasi Google Sheets berhasil dimuat.",
  "data": {
    "summary": {
      "total_sync_count": 24,
      "success_sync_count": 24
    },
    "sync_logs": [
      {
        "id": 10,
        "user_id": 5,
        "event_type": "post_test",
        "student_identifier": "F1A026010",
        "fakultas_prodi": "FMIPA / Farmasi",
        "payload_data": { "score": 90 },
        "sync_status": "success",
        "sheet_range": "Responden!A2:M2",
        "synced_at": "2026-12-25T10:20:00+07:00",
        "user": { "id": 5, "name": "Rina Kartika", "nim": "F1A026010", "email": "rina@unib.ac.id" }
      }
    ],
    "responden_data": [
      {
        "user_id": 5,
        "nim": "F1A026010",
        "nama_inisial": "RK",
        "usia": 19,
        "gender": "P",
        "agama": "Islam",
        "prodi": "Farmasi",
        "fakultas": "FMIPA",
        "pendidikan_terakhir": "SMA/SMK Sederajat",
        "skor_pretest": 60.0,
        "skor_posttest": 90,
        "n_gain": 0.75,
        "status": "Lengkap"
      }
    ]
  }
}
```
Nilai `status`: `"Lengkap"`, `"Pre-Test Selesai"`, atau `"Belum Mulai"`.

---

## 8. Manajemen Rating Aplikasi (`/api/v1/admin/ratings`)

Setiap akun pengguna memiliki maksimal 1 data rating (`1` sampai `5`). Ringkasan rating nyata juga otomatis ditampilkan pada halaman landing page apabila `total_ratings > 0`.

### 8.1. Daftar Rating & Sebaran Skor
- **Method & URL:** `GET /api/v1/admin/ratings`
- **Query Parameter Opsional:**
  - `rating`: `all` (default) atau `1`, `2`, `3`, `4`, `5`
  - `q`: pencarian pada nama, email, NIM, prodi, atau fakultas pengguna
  - `per_page`: `1` sampai `100` (default `15`)
- **Response `200 OK`:**
  ```json
  {
    "success": true,
    "message": "Daftar rating aplikasi berhasil dimuat.",
    "data": {
      "ratings": [
        {
          "id": 1,
          "user_id": 8,
          "rating": 5,
          "created_at": "2026-12-25T09:00:00+07:00",
          "updated_at": "2026-12-25T09:00:00+07:00",
          "updated_at_label": "25 Dec 2026, 09:00",
          "user": {
            "id": 8,
            "name": "Citra Dewi",
            "initials": "CD",
            "email": "citra@unib.ac.id",
            "nim": "G1A026050",
            "prodi": "Informatika",
            "fakultas": "FT",
            "role": "mahasiswa"
          }
        }
      ],
      "pagination": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1 },
      "filters": { "rating": "all", "q": null },
      "summary": {
        "total_ratings": 1,
        "average_rating": 5,
        "distribution": [
          { "rating": 5, "count": 1, "percentage": 100 },
          { "rating": 4, "count": 0, "percentage": 0 },
          { "rating": 3, "count": 0, "percentage": 0 },
          { "rating": 2, "count": 0, "percentage": 0 },
          { "rating": 1, "count": 0, "percentage": 0 }
        ]
      }
    }
  }
  ```

### 8.2. Simpan atau Perbarui Rating Pengguna
- **Method & URL:** `POST /api/v1/admin/ratings`
- **Request Body:**
  ```json
  {
    "user_id": 8,
    "rating": 5
  }
  ```
- **Response:** `201 Created` jika baru dibuat, atau `200 OK` jika memperbarui rating pengguna yang sudah ada.

### 8.3. Detail, Ubah Nilai, & Hapus Rating
- `GET /api/v1/admin/ratings/{rating}` -> Detail rating.
- `PUT | PATCH /api/v1/admin/ratings/{rating}` -> Body `{ "rating": 4 }` (`1..5`).
- `DELETE /api/v1/admin/ratings/{rating}` -> Hapus rating pengguna.

---

## 9. Manajemen Direktori Layanan (`/api/v1/admin/hotlines`)

Seluruh layanan yang dikelola di sini langsung tampil di bagian **Direktori Layanan & Rujukan** pada landing page publik (`/`) dan endpoint publik `GET /api/v1/hotlines`.

Sistem otomatis memverifikasi `phone_number` dan `whatsapp_number`:
- Nomor dengan minimal 7 digit dan bukan pola placeholder (`78901234`, `1234567`, `67894321`, `000000`) berstatus `is_verified_phone: true` / `is_verified_whatsapp: true` dan menghasilkan tautan `tel:...` serta `https://wa.me/...` (awalan `0` pada WhatsApp otomatis dinormalisasi ke kode negara `62`).
- Nomor placeholder tetap tersimpan, namun `tel_href` / `whatsapp_href` bernilai `null` agar tidak tampil sebagai tombol kontak palsu di landing page.

### 9.1. Daftar Layanan
- **Method & URL:** `GET /api/v1/admin/hotlines`
- **Query Parameter Opsional:**
  - `category`: `all` (default) atau nama kategori spesifik (contoh: `PPKS Kampus`)
  - `q`: pencarian pada nama, kategori, telepon, WhatsApp, alamat, atau deskripsi
- **Response `200 OK`:**
  ```json
  {
    "success": true,
    "message": "Daftar direktori layanan berhasil dimuat.",
    "data": {
      "hotlines": [
        {
          "id": 1,
          "name": "IGD RSUD M. Yunus Bengkulu (Rujukan Medis)",
          "category": "Faskes & Rumah Sakit",
          "phone_number": "0736-52004",
          "whatsapp_number": "628117365200",
          "address": "Jl. Bhayangkara, Sidomulyo, Kota Bengkulu",
          "operating_hours": "24 Jam Setiap Hari",
          "description": "Fasilitas gawat darurat medis terpadu.",
          "is_verified_phone": true,
          "tel_href": "tel:073652004",
          "is_verified_whatsapp": true,
          "whatsapp_href": "https://wa.me/628117365200",
          "created_at": "2026-12-25T08:00:00+07:00",
          "updated_at": "2026-12-25T08:00:00+07:00"
        }
      ],
      "categories": ["PPKS Kampus", "Konseling Psikologi", "Faskes & Rumah Sakit"],
      "filters": { "category": "all", "q": null },
      "summary": {
        "total_hotlines": 3,
        "verified_phone_count": 2,
        "verified_whatsapp_count": 1
      }
    }
  }
  ```

### 9.2. Tambah Layanan
- **Method & URL:** `POST /api/v1/admin/hotlines`
- **Request Body:**
  - Wajib: `name` (maks. 255), `category` (maks. 100), `phone_number` (maks. 50)
  - Opsional: `whatsapp_number` (maks. 50), `address` (maks. 500), `operating_hours` (maks. 255, default `"24 Jam"`), `description` (maks. 2.000)
  ```json
  {
    "name": "Klinik Pratama UNIB",
    "category": "Faskes & Rumah Sakit",
    "phone_number": "0736-21170",
    "whatsapp_number": "0811-7365-333",
    "address": "Kampus Utama UNIB, Kandang Limun, Bengkulu",
    "operating_hours": "Senin - Jumat (08.00 - 15.00 WIB)",
    "description": "Layanan dokter umum dan konsultasi kesehatan mahasiswa."
  }
  ```
- **Response:** `201 Created`

### 9.3. Detail, Edit, & Hapus Layanan
- `GET /api/v1/admin/hotlines/{hotline}` -> Detail satu layanan.
- `PUT /api/v1/admin/hotlines/{hotline}` (wajib `name`, `category`, `phone_number`) atau `PATCH /api/v1/admin/hotlines/{hotline}` (parsial).
- `DELETE /api/v1/admin/hotlines/{hotline}` -> Hapus layanan dari direktori dan landing page.

### 9.4. Endpoint Publik Pendamping
- `GET /api/v1/hotlines` (tanpa token, mendukung `?category=...`) -> Mengembalikan daftar layanan untuk aplikasi mobile / klien publik dengan format aman (`phone_display`, `tel_href`, `whatsapp_display`, `whatsapp_href`).

---

## 10. Manajemen Dokumen Legal & PSP (`/api/v1/admin/legal-documents`)

Mengelola 3 dokumen wajib berformat PDF:
- `terms_conditions`: Syarat dan Ketentuan
- `privacy_policy`: Kebijakan Privasi
- `informed_consent_psp`: Lembar Informed Consent dan PSP

### 10.1. Daftar & Ringkasan Dokumen Admin
- **Method & URL:** `GET /api/v1/admin/legal-documents`
- **Response `200 OK`:** Mengembalikan `data.documents`, `data.required_types`, `data.missing_types`, `data.type_options`, dan `data.summary` (`total_documents`, `required_documents`, `is_empty`, `is_complete`, `consented_users_count`).

### 10.2. Unggah Dokumen PDF Baru
- **Method & URL:** `POST /api/v1/admin/legal-documents` (`multipart/form-data`)
- **Field Form:**
  - `type`: `terms_conditions | privacy_policy | informed_consent_psp` (wajib, unik per jenis)
  - `title`: string maks. 255 (wajib)
  - `version`: string maks. 50 (opsional, default `"1.0"`)
  - `description`: string maks. 2.000 (opsional)
  - `pdf_file`: file `.pdf`, `application/pdf`, maks. 20 MB (wajib)
- **Response:** `201 Created` dengan `data.document`.

### 10.3. Detail, Streaming PDF, Edit, & Hapus Dokumen
- `GET /api/v1/admin/legal-documents/{legalDocument}` -> Detail dokumen + jumlah persetujuan (`consents_count`).
- `GET /api/v1/admin/legal-documents/{legalDocument}/pdf` -> Streaming PDF inline (`application/pdf`, header CORS aktif).
- `PUT / PATCH /api/v1/admin/legal-documents/{legalDocument}` (gunakan `POST` + `_method=PATCH` saat mengganti `pdf_file` dengan `multipart/form-data`) -> Perbarui `title`, `version`, `description`, atau ganti berkas `pdf_file`. Mengubah `version` otomatis menandai persetujuan versi lama perlu ditinjau ulang (`needs_reconsent: true`).
- `DELETE /api/v1/admin/legal-documents/{legalDocument}` -> Hapus dokumen, berkas PDF di storage privat, dan catatan persetujuan terkait.

### 10.4. Endpoint Pengguna Pendamping (Hanya GET & POST Persetujuan)
- `GET /api/v1/legal-documents` *(Auth Required)* -> Daftar dokumen PDF beserta status persetujuan pengguna (`has_agreed_all`, `agreed_count`, `is_complete_documents`, `is_empty`).
- `GET /api/v1/legal-documents/{identifier}` & `GET /api/v1/legal-documents/{identifier}/pdf` -> Baca detail atau streaming PDF berdasarkan jenis (`terms_conditions`, `privacy_policy`, `informed_consent_psp`) atau ID.
- `POST /api/v1/legal-documents/consent` *(Auth Required)* -> Wajib menyetujui ketiga dokumen sekaligus:
  ```json
  {
    "agree_terms_conditions": true,
    "agree_privacy_policy": true,
    "agree_informed_consent_psp": true
  }
  ```
  (Atau format alternatif `{"agreed_types": ["terms_conditions", "privacy_policy", "informed_consent_psp"]}`). Mengembalikan `201 Created` (pertama kali lengkap), `200 OK` (pembaruan), atau `422 Unprocessable Entity` bila ada yang belum disetujui atau belum semua 3 dokumen tersedia.
