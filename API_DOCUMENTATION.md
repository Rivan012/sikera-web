# Dokumentasi REST API SIKERA (Mobile Flutter Version)

Base URL: `http://localhost:8000/api/v1` atau `http://10.0.2.2:8000/api/v1` (Android Emulator)

> **Catatan Perubahan Terbaru (`2026-12-24`)**: Lihat [API_CHANGES.md](API_CHANGES.md) untuk rincian lengkap *breaking changes*, daftar endpoint baru (`/api/v1/pretest`, `/api/v1/modules/{id}/topic/{topicId}/video`, `/api/v1/admin/modules/{id}/topics/reorder`, `/api/v1/rating`), serta panduan migrasi dari versi sebelumnya.

Semua request yang memerlukan autentikasi wajib menyertakan header:
```http
Authorization: Bearer <TOKEN>
Accept: application/json
Content-Type: application/json
```

---

## 1. Autentikasi & Profil (`/api/v1/auth`)

### 1.1. Registrasi Mahasiswa Baru
- **Method & URL**: `POST /api/v1/auth/register`
- **Request Body**:
  ```json
  {
    "name": "Aisyah Putri",
    "initials": "AP",
    "usia": 18,
    "gender": "P",
    "agama": "Islam",
    "prodi": "Pendidikan Bahasa Inggris",
    "fakultas": "Fakultas Keguruan dan Ilmu Pendidikan (FKIP)",
    "pendidikan_terakhir": "SMA/SMK/MA/Sederajat",
    "nim": "A1D026045",
    "email": "aisyah@unib.ac.id",
    "password": "password123",
    "password_confirmation": "password123"
  }
  ```
- **Response `201 Created`**:
  ```json
  {
    "success": true,
    "message": "Pendaftaran akun mahasiswa berhasil!",
    "data": {
      "token": "1|abcdef123456...",
      "token_type": "Bearer",
      "user": { ... }
    }
  }
  ```

### 1.2. Login
- **Method & URL**: `POST /api/v1/auth/login`
- Untuk login Google dari aplikasi, kirim `{"id_token":"<ID token Google>"}`. Setelah token terverifikasi (mendukung `GOOGLE_CLIENT_ID`, `GOOGLE_ANDROID_CLIENT_ID`, `GOOGLE_IOS_CLIENT_ID`, dan `GOOGLE_ALLOWED_CLIENT_IDS`), format respons sama dengan login email.
- **Request Body**:
  ```json
  {
    "email": "mhs@unib.ac.id",
    "password": "password"
  }
  ```
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Login berhasil!",
    "data": {
      "token": "2|ghijk789012...",
      "token_type": "Bearer",
      "user": { ... }
    }
  }
  ```

### 1.3. Profil User Saat Ini & Lengkapi Biodata (Setelah Login Google)
- **Method & URL Profil**: `GET /api/v1/auth/me` *(Auth Required)*
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "data": {
      "needs_biodata": false,
      "user": {
        "id": 1,
        "name": "Aisyah Putri Maharani",
        "email": "mhs@unib.ac.id",
        "avatar": null,
        "gender": "P",
        "tempat_tinggal": "Kos/Kontrakan/Asrama",
        "pendidikan_terakhir_orang_tua": "Sarjana (S1)",
        "pekerjaan_orang_tua": "Wiraswasta / Pedagang",
        "is_biodata_filled": true,
        "points": 50,
        "streak_days": 3
      }
    }
  }
  ```
  Properti `avatar` dan `needs_biodata` juga tersedia pada respons login (termasuk login Google dengan `id_token`). Apabila `needs_biodata` bernilai `true` (`is_biodata_filled = false`), arahkan mahasiswa untuk melengkapi biodata melalui endpoint berikut:
- **Ambil Data & Opsi Biodata**: `GET /api/v1/auth/biodata` *(Auth Required)* -> Mengembalikan `is_biodata_filled`, `needs_biodata`, nilai `biodata` saat ini, dan `options` (`tempat_tinggal`, `pendidikan_terakhir_orang_tua`).
- **Simpan / Lengkapi Biodata**: `PUT /api/v1/auth/biodata` atau `POST /api/v1/auth/biodata` *(Auth Required)*
  - Field wajib: `usia` (15..40), `gender` (`L|P`), `agama`, `prodi`, `pendidikan_terakhir`, `tempat_tinggal` (`Kos/Kontrakan/Asrama` atau `Bersama Orang Tua/Keluarga`), `pendidikan_terakhir_orang_tua` (maks. 100), dan `pekerjaan_orang_tua` (maks. 150).
  - Field opsional: `name`, `initials`, `nim`, `fakultas`, `menarche_age` (8..25).
  - Contoh Request Body:
    ```json
    {
      "name": "Aisyah Putri Maharani",
      "usia": 19,
      "gender": "P",
      "agama": "Islam",
      "prodi": "Pendidikan Biologi",
      "fakultas": "Fakultas Keguruan dan Ilmu Pendidikan (FKIP)",
      "pendidikan_terakhir": "SMA/SMK/MA/Sederajat",
      "tempat_tinggal": "Kos/Kontrakan/Asrama",
      "pendidikan_terakhir_orang_tua": "Sarjana (S1)",
      "pekerjaan_orang_tua": "Wiraswasta / Pedagang"
    }
    ```
  - **Response `200 OK`**: Mengembalikan `is_biodata_filled: true`, `needs_biodata: false`, dan objek `user` terbaru.
- **Perbarui Profil**: `PUT /api/v1/auth/me` *(Auth Required)* -> Juga mendukung pembaruan `tempat_tinggal`, `pendidikan_terakhir_orang_tua`, dan `pekerjaan_orang_tua`.

### 1.4. Logout
- **Method & URL**: `POST /api/v1/auth/logout` *(Auth Required)*

---

## 2. Beranda & Menu Utama (`/api/v1/dashboard`)

- **Method & URL**: `GET /api/v1/dashboard` *(Auth Required)*
- **Deskripsi**: Mengambil seluruh ringkasan data beranda (profil ringkas, daftar modul beserta status kunci berurutan, `pretest_status` terpadu 1x, `posttest_gate` terpadu dengan jeda 3 hari, poster unggulan, dan data haid/IMT terakhir).
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "data": {
      "user": { "id": 1, "name": "Aisyah", "points": 50, "streak_days": 3 },
      "modules": [
        {
          "id": 1,
          "module_number": 1,
          "title": "Anatomi, Fisiologi, & Higienitas Reproduksi",
          "banner_image": "http://localhost:8000/api/v1/modules/1/banner",
          "estimated_time": "15 Menit",
          "total_topics": 4,
          "completed_topics": 2,
          "progress_percentage": 50,
          "is_locked": false,
          "lock_reason": null,
          "required_module_id": null,
          "required_module_number": null,
          "has_pretest": true,
          "pretest_score": 80,
          "has_posttest": false,
          "posttest_score": null,
          "n_gain": null
        }
      ],
      "pretest_status": {
        "state": "completed",
        "has_completed_pretest": true,
        "has_submitted_pretest": true,
        "is_pretest_unlocked": false,
        "score": 80,
        "submitted_at": "2026-12-24T09:00:00+07:00",
        "submitted_at_label": "24 Dec 2026, 09:00",
        "total_questions": 10
      },
      "posttest_gate": {
        "state": "locked_incomplete",
        "total_modules": 4,
        "completed_modules": 0,
        "total_topics": 16,
        "completed_topics": 2,
        "all_modules_completed": false,
        "all_modules_completed_at": null,
        "posttest_available_at": null,
        "is_posttest_unlocked": false,
        "remaining_seconds": 0,
        "delay_days": 3,
        "has_completed_posttest": false,
        "latest_posttest": null
      },
      "posters": [ ... ],
      "selfcare": {
        "is_female": true,
        "latest_period": { ... },
        "latest_bmi": { ... }
      }
    }
  }
  ```

---

## 3. Modul Edukasi, Flipbook PDF, & Evaluasi (`/api/v1/pretest`, `/api/v1/modules`, & `/api/v1/posttest`)

Alur evaluasi dan pembelajaran SIKERA mengikuti protokol bertahap berurutan:
1. **Pre-Test Awal Terpadu (1x Saja)**: Dikerjakan satu kali di awal sebelum Modul 1 terbuka menggunakan bank soal umum (`module_target = null`).
2. **Pembelajaran Modul Berurutan**: Setelah Pre-Test selesai, Modul 1 terbuka (Modul 2 terkunci dengan `lock_reason = "previous_module_incomplete"`). Modul berikutnya terbuka berurutan setelah seluruh subbab pada modul sebelumnya selesai dibaca. Modul tanpa subbab tidak memblokir modul berikutnya.
3. **Post-Test Terpadu (Jeda 3 Hari / 72 Jam, 1x Saja)**: Ketika seluruh subbab di semua modul aktif selesai dibaca, sistem mencatat timestamp `all_modules_completed_at`. Post-Test terbuka otomatis pada `all_modules_completed_at + 3 hari` dan hanya dapat dikirim satu kali.

### 3.1. Daftar Semua Modul
- **Method & URL**: `GET /api/v1/modules` *(Auth Required)*
- Mengembalikan `data.modules` (beserta `is_locked`, `lock_reason`, `required_module_id`, `required_module_number`, `required_module_title`, `all_topics_done`), `data.pretest_status`, dan `data.posttest_gate`.

### 3.2. Detail Modul & Daftar Submateri
- **Method & URL**: `GET /api/v1/modules/{id}` *(Auth Required)*
- Setiap item `topics` memuat `order_index`, `has_pdf`, `pdf_url` (`/api/v1/modules/{id}/topic/{topicId}/pdf`), `pdf_original_name`, `pdf_size`, `videos` (daftar video YouTube pendamping dengan `id`, `position`, `youtube_video_id`, `youtube_embed_url`, `description`, `order_index`), `video` (video pertama untuk kompatibilitas lama, atau `null`), `quiz` (`position`, `total_questions`, atau `null`), `is_completed`, dan `is_locked`.

### Banner Modul (Publik)
- **Method & URL**: `GET /api/v1/modules/{id}/banner`
- **Deskripsi**: Mengambil banner modul dalam format file yang tersimpan. Format PNG, JPG/JPEG, dan SVG didukung; banner otomatis yang dibuat sistem menggunakan SVG. Respons mengirimkan `Content-Type` sesuai format gambar.

### 3.3. Cek Status & Ambil Soal Pre-Test Awal Terpadu (1x)
- **Method & URL Status**: `GET /api/v1/pretest/status` *(Auth Required)*
- **Method & URL Soal**: `GET /api/v1/pretest` *(Auth Required; mengembalikan `403` dengan `reason = "already_completed"` jika mahasiswa sudah pernah mengerjakan)*
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Soal Pre-Test berhasil dimuat.",
    "data": {
      "total_questions": 2,
      "questions": [
        {
          "id": 1,
          "answer_format": "multiple_choice",
          "question_text": "Arah yang benar saat membersihkan...",
          "options": [
            { "label": "A", "text": "..." },
            { "label": "B", "text": "..." },
            { "label": "C", "text": "..." },
            { "label": "D", "text": "..." }
          ]
        }
      ],
      "pretest_status": { ... }
    }
  }
  ```

### 3.4. Submit Pre-Test Awal Terpadu (1x, Membuka Modul 1)
- **Method & URL**: `POST /api/v1/pretest` *(Auth Required)*
- **Request Body**:
  ```json
  {
    "answers": {
      "1": "B",
      "2": "B"
    }
  }
  ```
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Pre-Test selesai! Modul 1 kini telah dibuka.",
    "data": {
      "total_questions": 2,
      "correct_answers": 2,
      "score": 100,
      "points_earned": 25,
      "pretest_status": { ... }
    }
  }
  ```
- *Catatan migrasi*: Endpoint lama `GET/POST /api/v1/modules/{id}/pretest` kini mengembalikan `410 Gone` (`reason: "moved_to_global_pretest"`, `redirect_endpoint: "/api/v1/pretest"`).

### 3.5. Baca Submateri & Streaming Berkas PDF Flipbook
- **Method & URL Metadata**: `GET /api/v1/modules/{moduleId}/topic/{topicId}` *(Auth Required)*
- **Method & URL Streaming PDF**: `GET /api/v1/modules/{moduleId}/topic/{topicId}/pdf` *(Auth Required, mengembalikan binary `application/pdf` dengan header CORS untuk pembaca flipbook)*
- **Catatan**: Mengembalikan `403 Forbidden` apabila Pre-Test awal belum selesai (`lock_reason: "pretest_required"`, `requires_pretest: true`) atau modul sebelumnya belum tuntas (`lock_reason: "previous_module_incomplete"`, `requires_previous_module: true`). Saat seluruh subbab di semua modul aktif selesai dibaca, `posttest_gate.all_modules_completed_at` otomatis terisi.
- Field `topic.videos` (array), `topic.video` (video pertama), dan `topic.quiz` hanya tersedia untuk materi PDF (`position`: `start`, `middle`, atau `end`); selain itu nilainya `[]` / `null`.
- **Response Metadata `200 OK`**:
  ```json
  {
    "success": true,
    "data": {
      "topic": {
        "id": 1,
        "topic_code": "1.1",
        "title": "Pengenalan Anatomi Organ Reproduksi Pria & Wanita",
        "order_index": 1,
        "format": "pdf_flipbook",
        "has_pdf": true,
        "pdf_url": "http://localhost:8000/api/v1/modules/1/topic/1/pdf",
        "pdf_original_name": "subbab-1-1.pdf",
        "pdf_size": 245760,
        "content_html": null,
        "video": {
          "id": 1,
          "position": "middle",
          "youtube_video_id": "v3F4QW_h32M",
          "youtube_embed_url": "https://www.youtube.com/embed/v3F4QW_h32M",
          "description": "Ringkasan penjelasan video anatomi organ reproduksi.",
          "order_index": 1
        },
        "videos": [
          {
            "id": 1,
            "position": "middle",
            "youtube_video_id": "v3F4QW_h32M",
            "youtube_embed_url": "https://www.youtube.com/embed/v3F4QW_h32M",
            "description": "Ringkasan penjelasan video anatomi organ reproduksi.",
            "order_index": 1
          }
        ],
        "quiz": null
      },
      "points_earned": 10,
      "all_topics_completed": false,
      "ready_for_posttest": false,
      "posttest_gate": { ... }
    }
  }
  ```

### Kuis Singkat di Dalam Materi PDF
Satu submateri PDF dapat memiliki satu kuis dengan maksimal 10 soal pilihan ganda. Admin memilih posisi `start`, `middle`, atau `end`; untuk `middle`, aplikasi pembaca menampilkan kuis pada halaman `ceil(jumlah_halaman / 2)` (nomor halaman dimulai dari 1). Kuis tidak mengubah status selesai materi dan mahasiswa boleh mengirim percobaan lebih dari sekali.

- **Ambil kuis mahasiswa**: `GET /api/v1/modules/{moduleId}/topic/{topicId}/quiz` *(Auth Required; tetap mengikuti gate Pre-Test)*
- **Submit jawaban**: `POST /api/v1/modules/{moduleId}/topic/{topicId}/quiz/attempts`
- `GET` hanya mengembalikan teks soal dan pilihan; `correct_answer` tidak dikirim sampai jawaban dinilai.
- **Request submit**:
  ```json
  {
   "answers": {
     "101": "A",
     "102": "C"
   }
  }
  ```
- **Response submit** mengembalikan `attempt_id`, `correct_answers`, `total_questions`, `score` (0–100), dan hasil tiap soal (`selected_answer`, `correct_answer`, `is_correct`, `explanation`).
- Kedua endpoint mahasiswa mengembalikan `404` bila materi bukan PDF atau kuis belum tersedia, `403` bila Pre-Test belum selesai, dan `422` untuk jawaban tidak lengkap/tidak valid.

### Video Pendamping di Dalam Materi PDF
Satu submateri PDF dapat memiliki 1 hingga 10 video YouTube pendamping, masing-masing dengan titik kemunculan `start` (halaman `1`), `middle` (`ceil(jumlah_halaman / 2)`), atau `end` (halaman terakhir), serupa dengan kuis singkat. Menonton video tidak mengubah progres penyelesaian bacaan.

- **Ambil daftar video mahasiswa**: `GET /api/v1/modules/{moduleId}/topic/{topicId}/videos` (alias kompatibel: `/video`) *(Auth Required; mengikuti kunci Pre-Test dan urutan modul)*
- **Response `200 OK`**: Mengembalikan `data.videos` (daftar video terurut berdasarkan `order_index`, berisi `id`, `position`, `youtube_video_id`, `youtube_embed_url`, `description`, `order_index`) serta `data.video` (video pertama).
- Mengembalikan `404` bila subbab bukan PDF atau belum memiliki video, serta `403` bila modul masih terkunci.

### 3.6. Cek Status & Hitung Mundur 3 Hari Post-Test Terpadu
- **Method & URL**: `GET /api/v1/posttest/status` *(Auth Required)*
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Status kelayakan Post-Test berhasil dimuat.",
    "data": {
      "pretest_average_score": 75.0,
      "posttest_gate": {
        "state": "waiting_delay",
        "total_modules": 4,
        "completed_modules": 4,
        "total_topics": 16,
        "completed_topics": 16,
        "all_modules_completed": true,
        "all_modules_completed_at": "2026-11-25T10:00:00+07:00",
        "posttest_available_at": "2026-11-28T10:00:00+07:00",
        "is_posttest_unlocked": false,
        "remaining_seconds": 259200,
        "delay_days": 3,
        "has_completed_posttest": false,
        "latest_posttest": null
      }
    }
  }
  ```

### 3.7. Ambil Soal Post-Test Terpadu
- **Method & URL**: `GET /api/v1/posttest` *(Auth Required)*
- **Response `403 Forbidden`** (jika modul belum selesai atau masih dalam masa jeda 3 hari):
  - `reason`: `"modules_incomplete"` atau `"waiting_period"`, disertai `data.posttest_gate`.
- **Response `200 OK`** (setelah melewati jeda 3 hari):
  ```json
  {
    "success": true,
    "message": "Soal Post-Test berhasil dimuat.",
    "data": {
      "pretest_average_score": 75.0,
      "total_questions": 6,
      "questions": [
        {
          "id": 9,
          "question_text": "Seorang mahasiswi mengalami siklus haid...",
          "options": [
            { "label": "A", "text": "..." },
            { "label": "B", "text": "..." },
            { "label": "C", "text": "..." },
            { "label": "D", "text": "..." }
          ]
        }
      ],
      "posttest_gate": { ... }
    }
  }
  ```

### 3.8. Submit Post-Test Terpadu (Hitung N-Gain Total, Tetap Login)
- **Method & URL**: `POST /api/v1/posttest` *(Auth Required)*
- **Request Body**:
  ```json
  {
    "answers": {
      "9": "B",
      "10": "C"
    }
  }
  ```
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Post-Test selesai dikerjakan. Skor akhir dan N-Gain telah disimpan.",
    "data": {
      "pretest_score": 60.0,
      "posttest_score": 100,
      "n_gain_score": 1.0,
      "effectiveness_category": "Tinggi",
      "correct_answers": 6,
      "total_questions": 6,
      "points_earned": 100
    }
  }
  ```
- *Catatan migrasi*: Endpoint lama `GET/POST /api/v1/modules/{id}/posttest` mengembalikan `410 Gone` (`redirect_endpoint: "/api/v1/posttest"`).

### 3.9. Endpoint Khusus Admin (`/api/v1/admin/*`)
> **Panduan Lengkap API Admin:** Lihat [API_ADMIN_DOCUMENTATION.md](API_ADMIN_DOCUMENTATION.md) untuk contoh payload, parameter query, respons JSON, aturan validasi, dan kode error lengkap seluruh 55 endpoint admin.

Seluruh endpoint administrasi kini terpusat di bawah prefix `/api/v1/admin/` dan dilindungi middleware `auth:sanctum`, `can:use-active-account`, dan `can:access-admin` (`role = 'admin'`). Pengguna non-admin menerima `403 Forbidden`, sedangkan permintaan tanpa token menerima `401 Unauthorized`.

- **Dashboard Admin**:
  - `GET /api/v1/admin/dashboard` -> Ringkasan statistik admin (`total_mahasiswa`, `pretest_done`, `posttest_done`, `participation_rate`, `avg_n_gain`, `n_gain_category`, `avg_pre_score`, `avg_post_score`, `scores_by_module`, `fakultas_stats`, `recent_evaluations`, `total_pretest_questions`, `total_posttest_questions`, `total_period_logs`, `total_daily_activities`).
- **Manajemen Pengguna (CRUD)**:
  - `GET /api/v1/admin/users` -> Daftar pengguna aktif (`mahasiswa` & `admin`), mendukung filter `?role=all|mahasiswa|admin` dan pencarian `?q=...`.
  - `POST /api/v1/admin/users` -> Tambah pengguna baru (`name`, `email`, `role`, `password`, `password_confirmation`, serta field biodata opsional). Mengembalikan `201 Created`.
  - `GET /api/v1/admin/users/{user}` -> Detail pengguna beserta ringkasan nilai evaluasi (untuk mahasiswa).
  - `PUT / PATCH /api/v1/admin/users/{user}` -> Perbarui data pengguna (termasuk penggantian `password` opsional).
  - `DELETE /api/v1/admin/users/{user}` -> Hapus pengguna (`422` jika mencoba menghapus akun admin yang sedang dipakai).
- **Manajemen Modul Edukasi, Subbab PDF, Banner, Kuis, & Video**:
  - `GET /api/v1/admin/modules` -> Daftar seluruh modul lengkap dengan subbab, metadata PDF, video, kuis beserta kunci jawaban, serta `next_module_number`.
  - `GET /api/v1/admin/modules/{id}` -> Detail modul lengkap untuk admin.
  - `POST /api/v1/admin/modules` -> Buat modul baru beserta subbab PDF pertama (`module_number`, `title`, `description`, `estimated_time`, `topic_code`, `topic_title`, dan `pdf_file` wajib).
  - `DELETE /api/v1/admin/modules/{id}` -> Hapus modul beserta seluruh subbab dan berkas PDF terkait (bank soal Pre-Test dan Post-Test umum tetap dipertahankan).
  - `GET /api/v1/admin/modules/template` -> Unduh template Excel modul (`Format_Modul_Edukasi_SIKERA.xlsx`).
  - `POST /api/v1/admin/modules/import` -> Impor modul, subbab, dan soal via file Excel (`.xlsx`/`.xls`).
  - `GET /api/v1/admin/modules/preview-banner` -> Preview SVG banner modul (`?number=...&title=...&subtitle=...&theme=...`).
  - `POST /api/v1/admin/modules/{id}/banner` -> Perbarui banner modul (`banner_mode`: `auto|upload|url`, `banner_image`, `banner_file`, `banner_theme`).
  - `POST /api/v1/admin/modules/{id}/topics` -> Tambah subbab PDF baru ke modul (`topic_code`, `title`, dan `pdf_file` wajib).
  - `PUT / PATCH /api/v1/admin/modules/{id}/topic/{topicId}` -> Perbarui kode/judul subbab dan opsional ganti `pdf_file`.
  - `DELETE /api/v1/admin/modules/{id}/topic/{topicId}` -> Hapus subbab materi dari modul terkait.
  - `PUT /api/v1/admin/modules/{id}/topics/reorder` -> Urutkan ulang `order_index` subbab dalam satu modul (`topic_ids[]`) tanpa mengubah `topic_code`.
  - `GET /api/v1/admin/modules/{moduleId}/topic/{topicId}/videos` (alias `/video`) -> Ambil daftar video pendamping PDF.
  - `PUT /api/v1/admin/modules/{moduleId}/topic/{topicId}/videos` (alias `/video`) -> Simpan/ganti 1 sampai 10 video pendamping PDF via payload `videos[]` (atau objek tunggal untuk kompatibilitas lama).
  - `POST /api/v1/admin/modules/{moduleId}/topic/{topicId}/videos` -> Tambahkan satu video baru ke subbab PDF (maks. 10 video).
  - `DELETE /api/v1/admin/modules/{moduleId}/topic/{topicId}/videos/{videoId}` -> Hapus satu video tertentu dari subbab.
  - `DELETE /api/v1/admin/modules/{moduleId}/topic/{topicId}/video` -> Hapus seluruh video pendamping dari subbab.
  - `GET /api/v1/admin/modules/{moduleId}/topic/{topicId}/quiz` -> Ambil konfigurasi kuis, termasuk kunci jawaban.
  - `PUT /api/v1/admin/modules/{moduleId}/topic/{topicId}/quiz` -> Buat atau ganti konfigurasi kuis PDF (`position`, `questions[]`). Satu kuis per PDF.
  - `DELETE /api/v1/admin/modules/{moduleId}/topic/{topicId}/quiz` -> Hapus kuis dan riwayat percobaannya.
- **Bank Soal Evaluasi (Pre-Test & Post-Test Umum)**:
  - `GET /api/v1/admin/pretest-questions` -> Daftar seluruh soal `pre_test`.
  - `POST /api/v1/admin/pretest-questions` -> Tambah soal Pre-Test (`answer_format`: `multiple_choice|likert`, `question_text`, `options`, `correct_answer` untuk pilihan ganda, `explanation`).
  - `PUT /api/v1/admin/pretest-questions/{id}` -> Perbarui soal Pre-Test.
  - `DELETE /api/v1/admin/pretest-questions/{id}` -> Hapus soal Pre-Test.
  - `GET /api/v1/admin/pretest-questions/template` & `POST /api/v1/admin/pretest-questions/import` -> Unduh template dan impor massal soal Pre-Test via Excel.
  - `GET /api/v1/admin/posttest-questions` -> Daftar seluruh soal `post_test`.
  - `POST /api/v1/admin/posttest-questions` -> Tambah soal Post-Test.
  - `PUT /api/v1/admin/posttest-questions/{id}` -> Perbarui soal Post-Test.
  - `DELETE /api/v1/admin/posttest-questions/{id}` -> Hapus soal Post-Test.
  - `GET /api/v1/admin/posttest-questions/template` & `POST /api/v1/admin/posttest-questions/import` -> Unduh template dan impor massal soal Post-Test via Excel.
- **Manajemen Poster Visual Kaspro**:
  - `GET /api/v1/admin/posters` -> Daftar seluruh poster Kaspro.
  - `POST /api/v1/admin/posters` -> Buat poster baru (`title`, `category`, `caption`, opsional `share_text`, opsional `image_file` JPG/PNG/WEBP maks. 5 MB).
  - `GET /api/v1/admin/posters/{poster}` -> Detail poster Kaspro.
  - `PUT / PATCH /api/v1/admin/posters/{poster}` -> Perbarui data atau gambar poster.
  - `DELETE /api/v1/admin/posters/{poster}` -> Hapus poster (dan gambar unggahan terkait).
- **Analisis & Lembar Jawaban Evaluasi + Export Excel**:
  - `GET /api/v1/admin/evaluations` -> Daftar hasil evaluasi terpaginasi (`?type=all|pre_test|post_test&module=all|general|<angka>&q=...&per_page=15`) beserta ringkasan statistik dan kategori N-Gain.
  - `GET /api/v1/admin/evaluations/{id}` -> Detail lembar jawaban per butir soal (pilihan ganda & Likert) serta skor pembanding.
  - `GET /api/v1/admin/evaluations/export` -> Unduh rekap Post-Test dalam format Excel (`.xlsx`), mendukung filter `?module=...&q=...`.
- **Lembar Data Google Sheets & Sync Logs**:
  - `GET /api/v1/admin/sheets` -> Ringkasan sinkronisasi, 20 log sinkronisasi terbaru (`sync_logs`), dan rekap data responden mahasiswa (`responden_data`).
- **Manajemen Rating Aplikasi**:
  - `GET /api/v1/admin/ratings` -> Daftar rating terpaginasi (`?rating=all|1..5&q=...&per_page=15`) beserta ringkasan rata-rata dan sebaran skor 1 sampai 5.
  - `POST /api/v1/admin/ratings` -> Simpan atau perbarui rating pengguna (`user_id`, `rating` 1..5).
  - `GET /api/v1/admin/ratings/{rating}` -> Detail rating pengguna.
  - `PUT / PATCH /api/v1/admin/ratings/{rating}` -> Perbarui nilai rating (`1..5`).
  - `DELETE /api/v1/admin/ratings/{rating}` -> Hapus rating pengguna.
- **Manajemen Direktori Layanan (Landing Page)**:
  - `GET /api/v1/admin/hotlines` -> Daftar layanan rujukan (`?category=all|<kategori>&q=...`), daftar kategori, dan status verifikasi telepon/WhatsApp.
  - `POST /api/v1/admin/hotlines` -> Tambah layanan rujukan baru (`name`, `category`, `phone_number`, opsional `whatsapp_number`, `address`, `operating_hours`, `description`).
  - `GET /api/v1/admin/hotlines/{hotline}` -> Detail layanan rujukan.
  - `PUT / PATCH /api/v1/admin/hotlines/{hotline}` -> Perbarui layanan rujukan.
  - `DELETE /api/v1/admin/hotlines/{hotline}` -> Hapus layanan rujukan.
  - Endpoint publik baca direktori layanan: `GET /api/v1/hotlines` (opsional `?category=...`, hanya menampilkan tautan `tel:` dan `wa.me` untuk nomor terverifikasi).
- **Manajemen Dokumen Legal & PSP (Admin CRUD & Persetujuan Pengguna)**:
  - **User (`auth:sanctum`)**:
    - `GET /api/v1/legal-documents` -> Ambil daftar dokumen PDF (`terms_conditions`, `privacy_policy`, `informed_consent_psp`) beserta status persetujuan pengguna (`has_agreed_all`, `agreed_count`, `is_empty`, `missing_types`).
    - `GET /api/v1/legal-documents/{identifier}` -> Detail 1 dokumen berdasarkan jenis (`terms_conditions`, `privacy_policy`, `informed_consent_psp`) atau ID.
    - `GET /api/v1/legal-documents/{identifier}/pdf` -> Streaming berkas PDF inline (`application/pdf` dengan header CORS).
    - `POST /api/v1/legal-documents/consent` -> Simpan persetujuan pengguna atas ketiga dokumen secara wajib (`agree_terms_conditions: true`, `agree_privacy_policy: true`, `agree_informed_consent_psp: true`, atau `agreed_types: ["terms_conditions", "privacy_policy", "informed_consent_psp"]`). Mengembalikan `201 Created` saat persetujuan penuh pertama kali, `200 OK` saat pembaruan, dan `422` bila kurang dari 3 dokumen disetujui atau dokumen belum lengkap.
  - **Admin CRUD (`/api/v1/admin/legal-documents`)**:
    - `GET /api/v1/admin/legal-documents` -> Daftar seluruh dokumen PDF legal & PSP beserta ringkasan kelengkapan dan jumlah pengguna yang menyetujui ketiganya.
    - `POST /api/v1/admin/legal-documents` -> Unggah dokumen PDF (`multipart/form-data`: `type`, `title`, opsional `version`, `description`, wajib `pdf_file` `.pdf` maks. 20 MB).
    - `GET /api/v1/admin/legal-documents/{legalDocument}` & `GET /api/v1/admin/legal-documents/{legalDocument}/pdf` -> Detail dan streaming PDF.
    - `PUT / PATCH /api/v1/admin/legal-documents/{legalDocument}` (atau `POST` + `_method=PATCH` untuk mengganti berkas PDF via `multipart/form-data`) -> Perbarui metadata atau ganti berkas PDF.
    - `DELETE /api/v1/admin/legal-documents/{legalDocument}` -> Hapus dokumen beserta berkas PDF terkait.

---

## 4. Self-Care Tools & Perkiraan Siklus Menstruasi (`/api/v1/selfcare`)

Perhitungan perkiraan siklus menstruasi pada SIKERA:
1. **Perkiraan Hari ke-1 Haid Berikutnya**: `LMP + Rata-rata Panjang Siklus` (rata-rata bergerak 3-6 siklus terakhir).
2. **Estimasi Hari Ovulasi**: `Estimasi Hari ke-1 Haid Berikutnya - 14 Hari` (fase luteal 14 hari sebelum haid).
3. **Jendela Masa Subur 6 Hari**: `(Hari Ovulasi - 5 Hari) s.d. (Hari Ovulasi + 1 Hari)` (periode peluang pembuahan optimal).
4. **Variasi Siklus**: Awal = `Siklus Terpendek - 18`, Akhir = `Siklus Terpanjang - 11`.

---

### 4.1. Ringkasan & Prediksi Siklus Haid + IMT
- **Method & URL**: `GET /api/v1/selfcare/summary` *(Auth Required)*
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Ringkasan data self-care berhasil dimuat.",
    "data": {
      "is_female": true,
      "period_tracker": {
        "available": true,
        "latest_period": {
          "id": 1,
          "start_date": "2026-09-01",
          "end_date": "2026-09-06",
          "cycle_length": 28,
          "period_duration": 5,
          "flow_level": "sedang",
          "flow_color": "Merah Terang",
          "nrs_pain_score": 3,
          "symptoms": ["Kram Perut"]
        },
        "predictions": {
          "next_period_date": "2026-09-29",
          "ovulation_date": "2026-09-15",
          "fertile_window_start": "2026-09-10",
          "fertile_window_end": "2026-09-16",
          "countdown_text": "17 hari lagi",
          "summary_narrative": "Haid berikutnya diperkirakan tiba pada tanggal 29 September 2026 (sekitar 17 hari lagi).",
          "details": { ... },
          "current_status": {
            "cycle_day": 12,
            "phase_name": "Masa Subur",
            "fertility_status": "Tinggi"
          }
        }
      },
      "bmi_tracker": { ... }
    }
  }
  ```

### 4.2. Prediksi Siklus Menstruasi Pengguna Terdaftar (Khusus Perempuan)
- **Method & URL**: `GET /api/v1/selfcare/period/prediction` *(Auth Required)*
- **Deskripsi**: Mengambil perkiraan siklus haid, narasi ringkas yang mudah dipahami, masa subur, ovulasi, status fase siklus saat ini, dan proyeksi siklus mendatang berdasarkan riwayat data pengguna.
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Prediksi siklus menstruasi dan masa subur pengguna berhasil dimuat.",
    "data": {
      "summary_narrative": "Haid berikutnya diperkirakan tiba pada tanggal 29 September 2026 (sekitar 17 hari lagi).",
      "countdown_text": "17 hari lagi",
      "cycle_metrics": {
        "average_cycle_length": 28,
        "shortest_cycle": 28,
        "longest_cycle": 28,
        "is_regular": true,
        "regularity_status": "Siklus Teratur",
        "cycle_category": "Normal (21 - 35 hari)"
      },
      "current_status": {
        "cycle_day": 12,
        "phase_name": "Masa Subur",
        "phase_description": "Periode waktu di mana sel telur bersiap dilepaskan dan peluang pembuahan optimal.",
        "days_until_next_period": 17,
        "countdown_text": "17 hari lagi",
        "summary_narrative": "Haid berikutnya diperkirakan tiba pada tanggal 29 September 2026 (sekitar 17 hari lagi).",
        "is_period_late": false
      },
      "predictions": {
        "next_period": {
          "start_date": "2026-09-29",
          "end_date": "2026-10-03",
          "countdown_text": "17 hari lagi",
          "narrative": "Haid berikutnya diperkirakan tiba pada tanggal 29 September 2026 (sekitar 17 hari lagi).",
          "formula_applied": "Dihitung dari haid terakhir (01/09/2026) + siklus 28 hari"
        },
        "ovulation": {
          "date": "2026-09-15",
          "narrative": "Pelepasan sel telur matang diperkirakan pada tanggal 15 September 2026.",
          "formula_applied": "14 hari sebelum perkiraan haid berikutnya (29/09/2026)"
        },
        "fertile_window": {
          "start_date": "2026-09-10",
          "end_date": "2026-09-16",
          "total_days": 6,
          "peak_date": "2026-09-15",
          "narrative": "Masa subur berlangsung selama 6 hari (10 Sep s.d. 16 Sep 2026) dengan peluang pembuahan paling tinggi.",
          "formula_applied": "Rentang 6 hari (5 hari sebelum puncak ovulasi hingga 1 hari setelahnya)"
        },
        "ogino_knaus": {
          "applicable": true,
          "cycle_day_start": 10,
          "cycle_day_end": 17,
          "narrative": "Dengan variasi siklusmu, masa subur diperkirakan berlangsung antara 11 Sep sampai 18 Sep 2026.",
          "formula_applied": "Disesuaikan dengan siklus terpendek dan terpanjang"
        }
      },
      "upcoming_cycles": [ ... ],
      "clinical_disclaimer": "Perkiraan siklus haid ini dihitung sebagai panduan pola tubuh mandiri agar kamu lebih siap setiap bulannya. Tanggal sebenarnya dapat maju atau mundur beberapa hari tergantung kondisi fisik dan pikiranmu."
    }
  }
  ```

### 4.3. Kalkulator & Prediksi Siklus Haid Ilmiah (On-Demand / Simulasi)
- **Method & URL**: `POST /api/v1/selfcare/period/calculate` *(Publik & Auth)*
- **Request Body**:
  ```json
  {
    "last_period_date": "2026-09-01",
    "cycle_length": 28,
    "period_duration": 5,
    "cycle_history": [26, 31, 28, 29],
    "target_date": "2026-09-12",
    "projection_count": 3
  }
  ```
- **Response `200 OK`**: Mengembalikan hasil kalkulasi lengkap (Metrik Siklus, Status Hari Ini, Prediksi ACOG, Ovulasi WHO, Fertile Window Wilcox 6 hari, Ogino-Knaus, serta proyeksi multi-siklus).

### 4.4. Kalkulator & Simulasi Skor Dismenore WaLIDD (Publik & Auth)
- **Method & URL**: `POST /api/v1/selfcare/period/walidd/calculate`
- **Deskripsi**: Menghitung skor multidimensional WaLIDD (*Working ability, Location, Intensity, Days of pain*) dan menentukan kategori klinis dismenore secara otomatis.
- **Request Body**:
  ```json
  {
    "working_ability": 1,
    "locations": ["perut_bawah", "pinggang"],
    "nrs_score": 5,
    "pain_days": 2
  }
  ```
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Perhitungan skor WaLIDD dan kategori dismenore berhasil dihitung.",
    "data": {
      "working_ability_score": 1,
      "location_score": 2,
      "intensity_score": 2,
      "pain_days_score": 1,
      "total_score": 6,
      "max_score": 12,
      "category": "Dismenore Sedang",
      "nrs_score": 5,
      "nrs_category": "Nyeri Sedang",
      "pain_days": 2,
      "selected_locations": ["perut_bawah", "pinggang"],
      "interpretation": "Nyeri kram haid mulai mengganggu konsentrasi dan menurunkan efisiensi aktivitas harian.",
      "action_advice": "Istirahat yang cukup, aplikasikan kompres hangat secara teratur, kurangi konsumsi kafein berlebih, dan konsultasikan dengan tenaga medis jika keluhan mengganggu kegiatan perkuliahan.",
      "color": "orange",
      "formula": "W (1) + L (2) + I (2) + D (1) = 6/12"
    }
  }
  ```

### 4.5. Kalkulator & Simulasi Skor Visual PBAC & Volume FIGO (Publik & Auth)
- **Method & URL**: `POST /api/v1/selfcare/period/pbac/calculate`
- **Deskripsi**: Menghitung skor visual PBAC (*Pictorial Blood Loss Assessment Chart - Higham et al.*) untuk mengestimasi volume pengeluaran darah menstruasi per siklus dan mendeteksi risiko Menoragia / *Heavy Menstrual Bleeding* (HMB &ge; 80 ml).
- **Request Body**:
  ```json
  {
    "pads_light": 3,
    "pads_medium": 2,
    "pads_heavy": 5,
    "clots_small": 1,
    "clots_large": 2
  }
  ```
- **Response `200 OK`**:
  ```json
  {
    "success": true,
    "message": "Perhitungan skor PBAC dan klasifikasi volume darah berhasil dihitung.",
    "data": {
      "total_score": 124,
      "is_hmb": true,
      "code": "menoragia",
      "category": "Menoragia / HMB (Heavy Menstrual Bleeding)",
      "estimated_volume": "> 80 ml (Perdarahan Berlebih)",
      "interpretation": "Skor PBAC ≥ 100 poin mengindikasikan volume darah haid berlebih / menoragia (≥ 80 ml) dengan sensitivitas dan spesifisitas klinis > 80%. Kondisi ini berisiko memicu anemia defisiensi besi.",
      "action_advice": "Waspadai gejala lemas, cepat lelah, atau pusing. Dianjurkan memeriksa kadar hemoglobin (Hb) dan berkonsultasi dengan dokter spesialis obstetri & ginekologi (Sp.OG).",
      "color": "error",
      "breakdown": {
        "pads": {
          "light": { "count": 3, "points_per_item": 1, "score": 3 },
          "medium": { "count": 2, "points_per_item": 5, "score": 10 },
          "heavy": { "count": 5, "points_per_item": 20, "score": 100 },
          "total_score": 113
        },
        "clots": {
          "small": { "count": 1, "points_per_item": 1, "score": 1 },
          "large": { "count": 2, "points_per_item": 5, "score": 10 },
          "total_score": 11
        }
      },
      "formula": "Pembalut (113) + Gumpalan (11) = 124 Poin PBAC"
    }
  }
  ```

### 4.6. Simpan Catatan Siklus Haid (5 Komponen Referensi - Khusus Perempuan)
- **Method & URL**: `POST /api/v1/selfcare/period` *(Auth Required)*
- **Deskripsi**: Mencatat siklus menstruasi komprehensif berdasarkan 5 komponen (Menarche, Waktu Siklus, Karakteristik Aliran/Volume FIGO & Skoring PBAC, Keteraturan Siklus, serta Evaluasi Dismenore & WaLIDD).
- **Request Body**:
  ```json
  {
    "menarche_age": 12,
    "start_date": "2026-09-01",
    "end_date": "2026-09-06",
    "cycle_length": 28,
    "period_duration": 6,
    "is_regular": true,
    "flow_level": "sangat_deras",
    "flow_color": "Merah Terang",
    "blood_consistency": "Bergumpal",
    "pbac_pads_light": 2,
    "pbac_pads_medium": 3,
    "pbac_pads_heavy": 5,
    "pbac_clots_small": 1,
    "pbac_clots_large": 1,
    "nrs_pain_score": 4,
    "has_dysmenorrhea": true,
    "walidd_working_ability": 1,
    "walidd_locations": ["perut_bawah", "pinggang"],
    "walidd_pain_days": 2,
    "symptoms": ["Kram Perut", "Lelah"],
    "notes": "Keluhan kram hari pertama sampai kedua."
  }
  ```
- **Response `201 Created`**:
  ```json
  {
    "success": true,
    "message": "Catatan siklus haid dan evaluasi dismenore berhasil disimpan (+10 poin).",
    "data": {
      "period_log": {
        "id": 1,
        "menarche_age": 12,
        "start_date": "2026-09-01",
        "end_date": "2026-09-06",
        "cycle_length": 28,
        "period_duration": 6,
        "is_regular": true,
        "flow_level": "sangat_deras",
        "flow_color": "Merah Terang",
        "blood_consistency": "Bergumpal",
        "volume_category": "menoragia",
        "pbac_score": 122,
        "pbac_details": { ... },
        "nrs_pain_score": 4,
        "has_dysmenorrhea": true,
        "walidd_total_score": 6,
        "walidd_category": "Dismenore Sedang",
        "walidd_interpretation": "Nyeri kram haid mulai mengganggu konsentrasi...",
        ...
      },
      "prediction": { ... },
      "points_earned": 10
    }
  }
  ```

### 4.7. Riwayat Siklus Haid
- **Method & URL**: `GET /api/v1/selfcare/period/history` *(Auth Required)*

### 4.8. Hitung & Simpan IMT
- **Method & URL**: `POST /api/v1/selfcare/bmi` *(Auth Required)*
- **Request Body**:
  ```json
  {
    "weight_kg": 54.0,
    "height_cm": 162.0
  }
  ```

### 4.9. Panduan Visual Warna Darah & Higienitas
- `GET /api/v1/selfcare/guides/blood`
- `GET /api/v1/selfcare/guides/hygiene`

---

## 5. Projek Visual Poster Kaspro (`/api/v1/posters`)

- `GET /api/v1/posters` &rarr; Daftar seluruh poster Kaspro.
- `POST /api/v1/posters/{id}/download` &rarr; Catat unduhan poster.
- `POST /api/v1/posters/{id}/share` &rarr; Catat share poster ke media sosial.

---

## 6. Studi Kasus & Forum Anonim (`/api/v1/cases` & `/api/v1/forum`)

- `GET /api/v1/cases` &rarr; Daftar studi kasus nyata indekos/kampus (hukum UU TPKS & medis).
- `GET /api/v1/cases/{id}` &rarr; Detail studi kasus.
- `GET /api/v1/forum` &rarr; Daftar pertanyaan forum tanya jawab.
- `POST /api/v1/forum` &rarr; Tulis pertanyaan anonim baru (`title`, `topic`, `content`).
- `GET /api/v1/forum/{id}` &rarr; Detail pertanyaan & daftar balasan konselor.
- `POST /api/v1/forum/{id}/reply` &rarr; Kirim balasan (`reply_content`).

---

## 7. Gamifikasi Harian (`/api/v1/gamification`)

- `GET /api/v1/gamification/diary` &rarr; Daftar riwayat catatan mood.
- `POST /api/v1/gamification/diary` &rarr; Simpan catatan mood (`mood`, `encrypted_note`, `entry_date`).

---

## 8. Rating Aplikasi (`/api/v1/rating`)

- **Method & URL**: `POST /api/v1/rating` *(Auth Required)*
- **Deskripsi**: Menyimpan atau memperbarui penilaian pengguna terhadap aplikasi (rentang bilangan bulat `1` sampai `5`, satu rating per pengguna). Mengembalikan `201 Created` saat pertama kali dibuat dan `200 OK` saat diperbarui.
- **Request Body**:
  ```json
  {
    "rating": 5
  }
  ```
