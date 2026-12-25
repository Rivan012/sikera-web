# Dokumen Perubahan REST API SIKERA (`v1`)

Tanggal pembaruan: `2026-12-24`  
Cakupan commit: `12e82b4` dan `a696c13`  
Base URL: `/api/v1` (seluruh endpoint terproteksi memerlukan header `Authorization: Bearer <TOKEN>` dan `Accept: application/json`)

Dokumen ini merangkum seluruh perubahan kontrak REST API SIKERA versi `v1`, meliputi **breaking changes**, **endpoint baru**, **endpoint yang dipensiunkan (`410 Gone`)**, **perubahan struktur JSON**, serta **panduan migrasi klien Mobile (Flutter)**. Untuk referensi keseluruhan endpoint aktif, lihat [API_DOCUMENTATION.md](API_DOCUMENTATION.md).

---

## Ringkasan Daftar Perubahan Endpoint

| Kategori | Method & Endpoint | Status | Ringkasan |
| --- | --- | --- | --- |
| Pre-Test | `GET /api/v1/pretest/status` | **BARU** | Cek status pengerjaan Pre-Test awal terpadu (1x). |
| Pre-Test | `GET /api/v1/pretest` | **BARU** | Ambil seluruh butir soal Pre-Test umum (ditolak `403` jika sudah pernah submit). |
| Pre-Test | `POST /api/v1/pretest` | **BARU** | Kirim jawaban Pre-Test awal (1x saja, membuka Modul 1, `+25` poin). |
| Pre-Test Lama | `GET /api/v1/modules/{id}/pretest` | **410 GONE** | Dipensiunkan; mengarahkan klien ke `/api/v1/pretest`. |
| Pre-Test Lama | `POST /api/v1/modules/{id}/pretest` | **410 GONE** | Dipensiunkan; mengarahkan klien ke `/api/v1/pretest`. |
| Post-Test | `GET /api/v1/posttest` | **BERUBAH** | Dibatasi ketat 1x pengerjaan (`403 already_completed` jika sudah selesai); terbuka 3 hari setelah semua modul aktif tuntas. |
| Post-Test | `POST /api/v1/posttest` | **BERUBAH** | Dibatasi ketat 1x pengiriman dengan transaksi terkunci (`403 already_completed` pada percobaan ulang). |
| Dashboard & Modul | `GET /api/v1/dashboard` | **BERUBAH** | Menambah `pretest_status` serta metadata kunci berurutan (`is_locked`, `lock_reason`, `required_module_*`) pada tiap item `modules`. |
| Modul | `GET /api/v1/modules` | **BERUBAH** | Respons `data` kini berbentuk objek `{ modules, pretest_status, posttest_gate }` dengan metadata kunci berurutan tiap modul. |
| Detail Modul | `GET /api/v1/modules/{id}` | **BREAKING** | Menambah metadata kunci modul & `pretest_status`; pada `topics[]`, field `has_video`, `youtube_video_id`, dan `material_description` dihapus lalu diganti objek `video`. |
| Baca Subbab | `GET /api/v1/modules/{id}/topic/{topicId}` | **BREAKING** | Menolak akses `403` bila modul terkunci berurutan; pada `data.topic`, field `youtube_video_id`, `youtube_embed_url`, dan `material_description` dihapus lalu diganti objek `video`. |
| Video Materi | `GET /api/v1/modules/{id}/topic/{topicId}/video` | **BARU** | Ambil detail video pendamping PDF untuk mahasiswa (mengikuti kunci Pre-Test & urutan modul). |
| Rating | `POST /api/v1/rating` | **BARU** | Simpan atau perbarui rating aplikasi (`1` sampai `5`, maksimal 1 data per pengguna). |
| Admin Modul | `POST /api/v1/admin/modules` | **BREAKING** | Dipindahkan dari `/api/v1/modules` ke `/api/v1/admin/modules`; mode video-only dihapus dan `pdf_file` wajib diunggah untuk subbab pertama. |
| Admin Modul | `GET /api/v1/admin/modules`, `GET /{id}`, `GET /template`, `GET /preview-banner`, `POST /import`, `POST /{id}/banner`, `DELETE /{id}` | **BARU / PINDAH** | Seluruh pengelolaan modul, template, impor Excel, dan banner admin disatukan di bawah `/api/v1/admin/modules`. |
| Admin Subbab | `POST /api/v1/admin/modules/{id}/topics` | **BREAKING** | Dipindahkan dari `/api/v1/modules/{id}/topics` ke `/api/v1/admin/modules/{id}/topics`; `pdf_file` wajib diunggah. |
| Admin Subbab | `PUT\|PATCH\|DELETE /api/v1/admin/modules/{id}/topic/{topicId}` | **BREAKING** | Dipindahkan dari `/api/v1/modules/{id}/topic/{topicId}` ke `/api/v1/admin/modules/{id}/topic/{topicId}`; pengaturan video dipindah ke endpoint `/video`. |
| Admin Urutan | `PUT /api/v1/admin/modules/{id}/topics/reorder` | **BARU** | Urutkan ulang `order_index` subbab dalam satu modul tanpa mengubah `topic_code`. |
| Admin Video | `GET /api/v1/admin/modules/{moduleId}/topic/{topicId}/video` | **BARU** | Ambil konfigurasi video pendamping pada subbab PDF. |
| Admin Video | `PUT /api/v1/admin/modules/{moduleId}/topic/{topicId}/video` | **BARU** | Pasang atau perbarui video pendamping (`position`, `youtube_video_id`, `description`) pada subbab PDF. |
| Admin Video | `DELETE /api/v1/admin/modules/{moduleId}/topic/{topicId}/video` | **BARU** | Hapus video pendamping dari subbab. |
| Admin Soal | `GET\|POST\|PUT /api/v1/admin/pretest-questions` | **BERUBAH** | Bank soal Pre-Test kini bersifat umum (`module_target = null`), mendukung `answer_format` (`multiple_choice` \| `likert`), serta memiliki endpoint `/template` dan `/import`. |
| Admin Dashboard | `GET /api/v1/admin/dashboard` | **BARU** | Ringkasan statistik evaluasi, N-Gain, fakultas, dan aktivitas harian untuk admin. |
| Admin Users | `GET\|POST /api/v1/admin/users`, `GET\|PUT\|PATCH\|DELETE /api/v1/admin/users/{user}` | **BARU** | CRUD penuh pengguna aktif (`mahasiswa` & `admin`) beserta filter, pencarian, dan proteksi hapus akun sendiri. |
| Admin Posters | `GET\|POST /api/v1/admin/posters`, `GET\|PUT\|PATCH\|DELETE /api/v1/admin/posters/{poster}` | **BARU** | CRUD penuh poster visual Kaspro termasuk unggah gambar opsional. |
| Admin Evaluations | `GET /api/v1/admin/evaluations`, `GET /{id}`, `GET /export` | **BARU** | Daftar evaluasi terpaginasi, detail lembar jawaban (PG & Likert), dan export Excel Post-Test. |
| Admin Sheets | `GET /api/v1/admin/sheets` | **BARU** | Rekap responden dan 20 log sinkronisasi Google Sheets terbaru. |
| Admin Ratings | `GET\|POST /api/v1/admin/ratings`, `GET\|PUT\|PATCH\|DELETE /api/v1/admin/ratings/{rating}` | **BARU** | Kelola rating aplikasi beserta ringkasan rata-rata dan sebaran skor 1 sampai 5. |
| Admin Direktori Layanan | `GET\|POST /api/v1/admin/hotlines`, `GET\|PUT\|PATCH\|DELETE /api/v1/admin/hotlines/{hotline}` | **BARU** | Kelola Direktori Layanan & Rujukan yang tampil pada landing page publik. |
| Direktori Layanan Publik | `GET /api/v1/hotlines` | **BARU** | Daftar publik layanan rujukan dengan tautan telepon dan WhatsApp terverifikasi. |

---

## 1. Sistem Pre-Test Baru (1x Global di Awal)

Pre-Test tidak lagi dikerjakan per modul, melainkan **1 kali saja di awal** menggunakan bank soal umum (`module_target = null`), sejajar dengan Post-Test.

### 1.1. Cek Status Pre-Test (`GET /api/v1/pretest/status`)
- **Auth**: Bearer Token Sanctum
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Status Pre-Test berhasil dimuat.",
    "data": {
      "pretest_status": {
        "state": "ready",
        "has_completed_pretest": false,
        "has_submitted_pretest": false,
        "is_pretest_unlocked": true,
        "score": null,
        "submitted_at": null,
        "submitted_at_label": null,
        "total_questions": 10
      }
    }
  }
  ```
  Nilai `state` bernilai `"ready"` (belum dikerjakan) atau `"completed"` (sudah dikerjakan).

### 1.2. Ambil Soal Pre-Test (`GET /api/v1/pretest`)
- **Response `200 OK`** (saat belum pernah mengerjakan):
  ```json
  {
    "success": true,
    "message": "Soal Pre-Test berhasil dimuat.",
    "data": {
      "total_questions": 10,
      "questions": [
        {
          "id": 1,
          "answer_format": "multiple_choice",
          "question_text": "Pertanyaan evaluasi...",
          "options": [
            { "label": "A", "text": "Pilihan A" },
            { "label": "B", "text": "Pilihan B" },
            { "label": "C", "text": "Pilihan C" },
            { "label": "D", "text": "Pilihan D" }
          ]
        }
      ],
      "pretest_status": { ... }
    }
  }
  ```
- **Response `403 Forbidden`** (jika mahasiswa sudah pernah mengirim Pre-Test):
  ```json
  {
    "success": false,
    "reason": "already_completed",
    "message": "Pre-Test hanya dapat dikerjakan satu kali.",
    "data": {
      "pretest_status": { ... }
    }
  }
  ```

### 1.3. Kirim Jawaban Pre-Test (`POST /api/v1/pretest`)
- **Request Body**:
  ```json
  {
    "answers": {
      "1": "B",
      "2": "A"
    }
  }
  ```
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Pre-Test selesai! Modul 1 kini telah dibuka.",
    "data": {
      "total_questions": 10,
      "correct_answers": 8,
      "score": 80,
      "points_earned": 25,
      "pretest_status": {
        "state": "completed",
        "has_completed_pretest": true,
        "has_submitted_pretest": true,
        "is_pretest_unlocked": false,
        "score": 80,
        "submitted_at": "2026-12-24T10:00:00+07:00",
        "submitted_at_label": "24 Dec 2026, 10:00",
        "total_questions": 10
      }
    }
  }
  ```
- **Response `403 Forbidden`**: Dikembalikan dengan `reason: "already_completed"` apabila mahasiswa mencoba mengirim ulang.

### 1.4. Endpoint Pre-Test Lama per Modul (`410 Gone`)
`GET /api/v1/modules/{id}/pretest` dan `POST /api/v1/modules/{id}/pretest` kini mengembalikan HTTP `410 Gone`:
```json
{
  "success": false,
  "reason": "moved_to_global_pretest",
  "message": "Pre-Test kini dikerjakan satu kali di awal sebelum Modul 1 melalui endpoint /api/v1/pretest.",
  "redirect_endpoint": "/api/v1/pretest",
  "data": {
    "pretest_status": { ... }
  }
}
```

---

## 2. Kunci Modul Berurutan (Sequential Locking) & Gerbang Post-Test

Urutan belajar mahasiswa kini dikunci secara berurutan:
1. **Sebelum Pre-Test**: Seluruh modul terkunci dengan `lock_reason: "pretest_required"`.
2. **Setelah Pre-Test**: Modul aktif pertama (misalnya Modul 1) terbuka; Modul 2 dan seterusnya terkunci dengan `lock_reason: "previous_module_incomplete"` beserta rujukan modul prasyarat (`required_module_id`, `required_module_number`, `required_module_title`).
3. **Modul Kosong**: Modul yang belum memiliki subbab tidak memblokir modul berikutnya dan tidak dihitung sebagai pembagi ketuntasan Post-Test.
4. **Hitung Mundur Post-Test (3 Hari)**: Timestamp `all_modules_completed_at` baru dicatat ketika seluruh subbab pada seluruh modul aktif telah selesai dibaca. Post-Test terbuka otomatis 3 hari (72 jam) kemudian dan hanya dapat dikerjakan **1 kali** (`403`, `reason: "already_completed"` bila sudah selesai).

### 2.1. Perubahan Payload `GET /api/v1/modules` dan `GET /api/v1/dashboard`
Setiap objek modul di dalam `data.modules` kini menyertakan field status kunci:
```json
{
  "id": 2,
  "module_number": 2,
  "title": "Kesehatan Menstruasi & Dismenore",
  "subtitle": "...",
  "description": "...",
  "banner_image": "http://localhost:8000/api/v1/modules/2/banner",
  "estimated_time": "15 Menit",
  "total_topics": 3,
  "completed_topics": 0,
  "progress_percentage": 0,
  "is_locked": true,
  "lock_reason": "previous_module_incomplete",
  "required_module_id": 1,
  "required_module_number": 1,
  "required_module_title": "Anatomi, Fisiologi, & Higienitas Reproduksi",
  "has_pretest": true,
  "pretest_score": 80,
  "all_topics_done": false,
  "has_posttest": false,
  "posttest_score": null,
  "n_gain": null
}
```
> Catatan: Pada `GET /api/v1/dashboard`, item modul memuat field yang sama kecuali `description`, `required_module_title`, dan `all_topics_done`. Baik `/api/v1/dashboard` maupun `/api/v1/modules` kini menyertakan `data.pretest_status` dan `data.posttest_gate`.

### 2.2. Respons `403 Forbidden` Saat Mengakses Subbab, PDF, atau Video pada Modul Terkunci
Berlaku pada `GET /api/v1/modules/{id}/topic/{topicId}`, `GET /api/v1/modules/{id}/topic/{topicId}/pdf`, dan `GET /api/v1/modules/{id}/topic/{topicId}/video`:

- **Jika belum menyelesaikan Pre-Test awal**:
  ```json
  {
    "success": false,
    "message": "Materi terkunci! Silakan selesaikan Pre-Test awal terlebih dahulu.",
    "requires_pretest": true,
    "lock_reason": "pretest_required",
    "module_id": 1
  }
  ```
- **Jika modul sebelumnya belum tuntas**:
  ```json
  {
    "success": false,
    "message": "Modul 2 masih terkunci! Selesaikan seluruh subbab pada Modul 1 terlebih dahulu.",
    "requires_previous_module": true,
    "lock_reason": "previous_module_incomplete",
    "required_module_id": 1,
    "required_module_number": 1,
    "module_id": 2
  }
  ```

---

## 3. Materi Video Pendamping PDF (Pola Mini Quiz) & Penghapusan Mode Video-Only

Konsep video pada subbab kini **identik dengan mini quiz pada materi PDF**:
- Video tidak lagi menjadi jenis materi mandiri pengganti PDF (`material_type = video` dihapus).
- Setiap subbab baru wajib berupa berkas PDF, dan satu subbab PDF dapat dipasangi maksimal **1 video pendamping** dengan titik kemunculan (`position`):
  - `"start"` -> muncul saat halaman `1` PDF terlihat.
  - `"middle"` -> muncul saat halaman `ceil(total_pages / 2)` PDF terlihat.
  - `"end"` -> muncul saat halaman terakhir (`total_pages`) PDF terlihat.
- Menonton atau menutup video tidak mengubah status penyelesaian bacaan subbab.

### 3.1. Breaking Change pada Payload Subbab (`GET /api/v1/modules/{id}` & `GET /api/v1/modules/{id}/topic/{topicId}`)

**Sebelum**:
```json
{
  "id": 1,
  "topic_code": "1.1",
  "title": "Pengenalan Anatomi",
  "has_video": true,
  "youtube_video_id": "v3F4QW_h32M",
  "youtube_embed_url": "https://www.youtube.com/embed/v3F4QW_h32M",
  "material_description": "Ringkasan materi...",
  "has_pdf": true,
  "quiz": null
}
```

**Sesudah**:
Field `has_video`, `youtube_video_id`, `youtube_embed_url`, dan `material_description` pada level subbab **dihapus**, digantikan oleh objek `video` (bernilai `null` bila subbab tidak memiliki video atau tidak memiliki PDF):
```json
{
  "id": 1,
  "topic_code": "1.1",
  "title": "Pengenalan Anatomi",
  "order_index": 1,
  "format": "pdf_flipbook",
  "has_pdf": true,
  "pdf_url": "http://localhost:8000/api/v1/modules/1/topic/1/pdf",
  "pdf_original_name": "subbab-1-1.pdf",
  "pdf_size": 245760,
  "content_html": null,
  "video": {
    "position": "middle",
    "youtube_video_id": "v3F4QW_h32M",
    "youtube_embed_url": "https://www.youtube.com/embed/v3F4QW_h32M",
    "description": "Ringkasan visual materi anatomi."
  },
  "quiz": {
    "position": "end",
    "total_questions": 2
  }
}
```
> Catatan: Pada daftar `data.topics[]` di `GET /api/v1/modules/{id}`, setiap item memiliki struktur `video` dan `quiz` yang sama ditambah `is_completed` dan `is_locked` (tanpa `format` dan `content_html`).

### 3.2. Endpoint Mahasiswa: Ambil Video Subbab (`GET /api/v1/modules/{id}/topic/{topicId}/video`)
- **Auth**: Bearer Token Sanctum
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Video materi berhasil dimuat.",
    "data": {
      "video": {
        "id": 4,
        "position": "middle",
        "youtube_video_id": "v3F4QW_h32M",
        "youtube_embed_url": "https://www.youtube.com/embed/v3F4QW_h32M",
        "description": "Ringkasan visual materi anatomi."
      }
    }
  }
  ```
- **Kode Error**:
  - `403 Forbidden`: Pre-Test belum selesai (`lock_reason: "pretest_required"`) atau modul sebelumnya belum tuntas (`lock_reason: "previous_module_incomplete"`).
  - `404 Not Found`: Subbab tidak termasuk dalam modul `{id}`, subbab tidak memiliki berkas PDF, atau video belum ditambahkan pada subbab tersebut.

### 3.3. Endpoint Admin: Kelola Video Subbab (`/api/v1/admin/modules/{moduleId}/topic/{topicId}/video`)
Seluruh endpoint ini memerlukan akun dengan `role = "admin"`:

1. **Ambil Konfigurasi Video**: `GET /api/v1/admin/modules/{moduleId}/topic/{topicId}/video`
   - Mengembalikan `200 OK` dengan `data.video` atau `404 Not Found` bila belum ada video.
2. **Tambah / Perbarui Video**: `PUT /api/v1/admin/modules/{moduleId}/topic/{topicId}/video`
   - **Request Body**:
     ```json
     {
       "position": "middle",
       "youtube_video_id": "https://youtu.be/v3F4QW_h32M",
       "description": "Ringkasan visual materi anatomi (opsional, maks. 5.000 karakter)."
     }
     ```
     Field `youtube_video_id` menerima tautan YouTube (`youtube.com/watch?v=...`, `youtu.be/...`, `/embed/...`, `/shorts/...`, `/live/...`) maupun ID YouTube 11 karakter secara langsung, lalu disimpan dalam bentuk ID 11 karakter yang sudah dinormalisasi.
   - **Response**: `201 Created` saat video baru dibuat, atau `200 OK` saat video yang sudah ada diperbarui.
   - **Validasi `422 Unprocessable Entity`**: Dikembalikan jika `position` di luar `start|middle|end`, tautan YouTube tidak valid, `description` melebihi 5.000 karakter, atau subbab tidak memiliki berkas PDF (`errors.topic_id`).
3. **Hapus Video**: `DELETE /api/v1/admin/modules/{moduleId}/topic/{topicId}/video`
   - Mengembalikan `200 OK` setelah video dihapus, atau `404 Not Found` jika subbab belum memiliki video.

### 3.4. Breaking Change pada Endpoint Admin Buat/Edit Modul & Subbab
Seluruh endpoint admin modul dan subbab kini dipindahkan ke bawah `/api/v1/admin/modules/...`:
- `POST /api/v1/admin/modules` (multipart/form-data): `pdf_file` **wajib** diunggah (`mimes:pdf`, maks. 20 MB). Field `material_type`, `youtube_video_id`, dan `material_description` dihapus dari validasi.
- `POST /api/v1/admin/modules/{id}/topics` (multipart/form-data): `topic_code`, `title`, dan `pdf_file` **wajib** diisi.
- `PUT | PATCH /api/v1/admin/modules/{id}/topic/{topicId}` (multipart/form-data atau JSON untuk nama/kode): `pdf_file` bersifat opsional (hanya dikirim bila ingin mengganti berkas PDF lama).
- `DELETE /api/v1/admin/modules/{id}`, `DELETE /api/v1/admin/modules/{id}/topic/{topicId}`, dan `POST /api/v1/admin/modules/import` juga dipindahkan dari prefix `/api/v1/modules`.

---

## 4. Endpoint Baru: Urutkan Ulang Subbab (`PUT /api/v1/admin/modules/{id}/topics/reorder`)

Mengatur ulang urutan tampil (`order_index` `1..N`) seluruh subbab dalam satu modul tanpa mengubah `topic_code`.

- **Auth**: Bearer Token Sanctum (`role = "admin"`)
- **Request Body**:
  ```json
  {
    "topic_ids": [14, 12, 13]
  }
  ```
  `topic_ids` wajib mencantumkan seluruh ID subbab milik modul `{id}` tepat satu kali (tanpa duplikat dan tanpa ID dari modul lain).
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Urutan subbab Modul 1 berhasil diperbarui.",
    "data": {
      "module_id": 1,
      "topics": [
        {
          "id": 14,
          "topic_code": "1.3",
          "title": "Subbab yang Dipindah ke Urutan Pertama",
          "order_index": 1,
          "format": "pdf_flipbook",
          "has_pdf": true,
          "pdf_url": "http://localhost:8000/api/v1/modules/1/topic/14/pdf",
          "pdf_original_name": "materi-3.pdf",
          "pdf_size": 128000,
          "content_html": null,
          "video": null,
          "quiz": null
        }
      ]
    }
  }
  ```
- **Kode Error**: `403` jika bukan admin, `404` jika modul tidak ditemukan, `422` jika daftar `topic_ids` tidak lengkap atau memuat ID subbab milik modul lain.

---

## 5. Endpoint Baru: Rating Aplikasi (`POST /api/v1/rating`)

Menyimpan penilaian pengguna terhadap aplikasi dalam rentang `1` sampai `5`. Setiap pengguna hanya memiliki maksimal satu baris rating (pengiriman berikutnya memperbarui rating milik pengguna tersebut).

- **Auth**: Bearer Token Sanctum (akun aktif)
- **Request Body**:
  ```json
  {
    "rating": 5
  }
  ```
- **Response `201 Created`** (saat pertama kali memberi rating) atau **`200 OK`** (saat memperbarui rating sebelumnya):
  ```json
  {
    "success": true,
    "message": "Terima kasih, rating Anda berhasil disimpan.",
    "data": {
      "rating": {
        "id": 1,
        "user_id": 12,
        "rating": 5,
        "created_at": "2026-12-24T10:05:00+07:00",
        "updated_at": "2026-12-24T10:05:00+07:00"
      }
    }
  }
  ```
- **Validasi `422 Unprocessable Entity`**: Dikembalikan apabila `rating` kosong, bukan bilangan bulat (`integer`), kurang dari `1`, atau lebih dari `5`.

---

## 6. Checklist Migrasi untuk Klien Mobile (Flutter)

1. **Alur Pre-Test**:
   - Ganti pemanggilan `GET/POST /api/v1/modules/{id}/pretest` dengan `GET /api/v1/pretest/status`, `GET /api/v1/pretest`, dan `POST /api/v1/pretest`.
   - Tampilkan kartu Pre-Test satu kali di awal sebelum daftar modul dibuka; sembunyikan atau tandai selesai ketika `pretest_status.has_completed_pretest == true`.
2. **Status Kunci Modul Berurutan**:
   - Gunakan `module.is_locked` dan `module.lock_reason` dari `GET /api/v1/dashboard` atau `GET /api/v1/modules`.
   - Jika `lock_reason == "pretest_required"`, arahkan pengguna ke layar Pre-Test.
   - Jika `lock_reason == "previous_module_incomplete"`, tampilkan keterangan bahwa pengguna perlu menuntaskan `Modul ${module.required_module_number}` terlebih dahulu.
3. **Model Subbab & Video Pendamping PDF**:
   - Hapus pembacaan field `has_video`, `youtube_video_id`, `youtube_embed_url`, dan `material_description` dari root objek `topic`.
   - Baca objek nullable `topic.video` (`position`, `youtube_video_id`, `youtube_embed_url`, `description`) atau panggil `GET /api/v1/modules/{id}/topic/{topicId}/video`.
   - Di layar pembaca PDF Flipbook, terapkan logika pemicu halaman yang sama seperti `quiz` (`start` -> halaman `1`, `middle` -> `ceil(totalPages / 2)`, `end` -> `totalPages`) untuk menampilkan kartu dan dialog pemutar video (hindari membuka modal video dan modal kuis bertumpuk di waktu yang sama bila keduanya berada di halaman yang sama).
4. **Post-Test & Rating**:
   - Tangani respons `403` dengan `reason == "already_completed"` pada `/api/v1/pretest` dan `/api/v1/posttest`.
   - Hubungkan komponen penilaian bintang (`1..5`) ke `POST /api/v1/rating`.
