# Laporan Tindak Lanjut Audit 004 (2026-12-24)

Mode aktif: **Mode 2 (AFTER)**
Rujukan temuan: [audit-004-2026-12-24.md](file:///d:/sikera-web/anti-slop/audit-004-2026-12-24.md)
Cakupan perbaikan: Temuan `1, 2, 3, 4, 5` (seluruh temuan disetujui pengguna).

## Ringkasan Perbaikan per Temuan

1. **Selesai [HIGH] [R-27] Pesan error `topic_id` dan gagal simpan pada dialog video admin**
   - Berkas: [Index.tsx](file:///d:/sikera-web/resources/js/Pages/Admin/Modules/Index.tsx#L350-L367) dan [Index.tsx](file:///d:/sikera-web/resources/js/Pages/Admin/Modules/Index.tsx#L986-L993)
   - Perubahan: Menambahkan kotak `role="alert"` untuk merender `videoForm.errors.topic_id` maupun fallback gagal simpan jaringan (`videoSubmitError`), serta mereset state error saat dialog dibuka atau ditutup.

2. **Selesai [HIGH] [R-27] Status muat, peringatan lambat/terblokir, dan tautan langsung `Buka di YouTube` pada dialog video mahasiswa**
   - Berkas: [Topic.tsx](file:///d:/sikera-web/resources/js/Pages/Modules/Topic.tsx#L130-L157) dan [Topic.tsx](file:///d:/sikera-web/resources/js/Pages/Modules/Topic.tsx#L345-L425)
   - Perubahan: Menambahkan status pemuatan `role="status"` (`Memuat pemutar video YouTube...`), deteksi muat lambat 8 detik / `onError` (`videoLoadSlow`), keterangan bantuan di bawah pemutar, serta tautan langsung `<a href="https://www.youtube.com/watch?v=..." target="_blank" rel="noopener noreferrer">Buka di YouTube</a>` dengan tinggi sentuh 44px pada `DialogFooter`.

3. **Selesai [HIGH] [R-35] Verifikasi klik-langsung browser pada tema terang, tema gelap, dan ukuran ponsel**
   - Berkas: [Index.tsx](file:///d:/sikera-web/resources/js/Pages/Admin/Modules/Index.tsx), [Show.tsx](file:///d:/sikera-web/resources/js/Pages/Modules/Show.tsx), dan [Topic.tsx](file:///d:/sikera-web/resources/js/Pages/Modules/Topic.tsx)
   - Perubahan & Bukti: Menghapus berkas usang `public/hot` yang sebelumnya mengarah ke server Vite mati (`http://[::1]:5173`), menjalankan server lokal sementara di `http://127.0.0.1:8124` dengan database SQLite terisolasi, dan memverifikasi seluruh kontrol interaktif lewat browser nyata (lihat laporan Delivery Gate di bawah).

4. **Selesai [MEDIUM] [R-09] Pembedaan warna badge `Flipbook PDF` dan `Video Pendamping`**
   - Berkas: [Show.tsx](file:///d:/sikera-web/resources/js/Pages/Modules/Show.tsx#L210-L221)
   - Perubahan: Mengubah badge `Flipbook PDF` pada baris subbab menjadi `color="gray"` (slate, selaras dengan badge ringkasan header modul di baris 92) sehingga kontras secara visual dari `Video Pendamping` (`color="info"`, sky) dan `Sudah Dibaca` (`color="success"`, emerald).

5. **Selesai [LOW] [R-31] Keseragaman ringkasan status `Video` dan `Kuis` pada baris subbab admin**
   - Berkas: [Index.tsx](file:///d:/sikera-web/resources/js/Pages/Admin/Modules/Index.tsx#L587-L598)
   - Perubahan: Menambahkan badge `Kuis ({awal/tengah/akhir}, {jumlah} soal)` (`color="primary"`, teal) sejajar dengan badge `Video ({awal/tengah/akhir})` (`color="info"`, sky) dan `PDF` (`color="success"`, emerald).

## Delivery Gate (PASS/FAIL)

- **Design Read & Dials**: Halaman aplikasi edukasi kesehatan akademik SIKERA untuk mahasiswa dan pengelola riset, bahasa visual akademik tenang berbasis palet teal/pine/slate yang sudah ditetapkan proyek, dial `ENERGY 1 / RHYTHM 2 / MOTION 1`.
- **R-02 PASS**: Pemeriksaan `Select-String` terhadap `Admin/Modules/Index.tsx`, `Modules/Show.tsx`, dan `Modules/Topic.tsx` menghasilkan `0` karakter em dash.
- **R-03 PASS**: Pada viewport ponsel `375x812` (`360px` area konten bersih), `/admin/modules`, `/modules/1`, dan `/modules/1/topic/1` (termasuk saat dialog video terbuka) memiliki lebar kontainer `360px` tanpa luapan horizontal, serta tombol `Tutup` dan `Buka di YouTube` masing-masing berukuran `286.67 x 44 px`.
- **R-09 & R-31 PASS**: Setiap badge menandai status atau format nyata dengan warna terpisah: `gray` untuk format dokumen (`Flipbook PDF`), `info` untuk media pendamping (`Video`), `primary` untuk evaluasi formatif (`Kuis`), dan `success` untuk penyelesaian (`Sudah Dibaca` / berkas tersedia).
- **R-17, R-18, R-36, R-38 PASS**: Tidak ada angka, klaim, testimoni, atau metrik performa yang dikarang; jumlah halaman, ukuran berkas, dan jumlah soal berasal langsung dari data model.
- **R-24 & R-26 PASS**: Semua tombol dan tautan memiliki aksi nyata (`openEditVideo`, `submitVideo`, `confirmDeleteVideo`, `handleVideoOpenChange`, serta tautan eksternal `https://www.youtube.com/watch?v=...`).
- **R-25 PASS**: Seluruh pasangan warna teks dan latar baru/terdampak dihitung menggunakan rumus luminansi relatif WCAG 2.x dan melampaui batas minimum `4.5:1` (`gray` terang `13.35:1` / gelap `11.87:1`, `info` terang `8.87:1` / gelap `10.46:1`, `primary` terang `9.09:1` / gelap `11.48:1`, `success` terang `9.23:1` / gelap `11.81:1`, alert `rose` terang `8.71:1` / gelap `13.02:1`, peringatan `amber` terang `14.44:1` / gelap `13.45:1`, teks muat video `16.36:1`, teks bantu terang `7.58:1` / gelap `12.02:1`).
- **R-27 PASS**: Dialog admin merender peringatan non-PDF serta kotak `role="alert"` untuk `topic_id`/kesalahan jaringan; dialog video mahasiswa merender status muat, peringatan muat lambat, dan tautan cadangan `Buka di YouTube`.
- **R-32, R-34, R-39 PASS**: Semua kontrol menggunakan elemen semantik asli (`<button>`, `<a href>`, `<select>`, `<input>`, `<textarea>`) dengan `<Label htmlFor>` yang tampak, penutupan dialog dengan tombol `Escape` terverifikasi, serta tema terang dan gelap berfungsi tanpa kerusakan tata letak.
- **R-33 PASS**: Seluruh perubahan ditulis langsung pada kode sumber TypeScript/React tanpa skrip penambal.
- **R-35 PASS**: Build (`npx tsc --noEmit` dan `npm run build`) lulus, PHPUnit lulus (`19/19` test fitur video/PDF), dan klik-langsung browser pada `http://127.0.0.1:8124` terverifikasi tanpa error konsol aplikasi:
  - `/login` -> masuk sebagai admin menuju `/admin/dashboard`.
  - `/admin/modules` -> badge `Kuis (akhir, 1 soal)` tampil; `Tambah Video` membuka dialog `Video Subbab 1.1`; `Escape` menutup dialog; URL tidak valid menampilkan `"Masukkan tautan video YouTube yang valid."`; simpan video `Awal materi` menampilkan badge `Video (awal)` dan mengubah tombol menjadi `Atur Video`; tambah lalu `Hapus video` -> `Ya, Hapus Video` pada Subbab `1.2` menghapus badge dan mengembalikan tombol `Tambah Video`; toggle tema gelap/terang dan ponsel `375x812` bebas overflow.
  - `Keluar` -> masuk sebagai mahasiswa menuju `/modules/1` -> badge `Flipbook PDF (1 KB)` (`slate`) dan `Video Pendamping` (`sky`) tampil berbeda warna di tema terang/gelap dan ponsel `375x812`.
  - `Buka Flipbook` -> `/modules/1/topic/1` -> halaman 1 PDF termuat dan dialog video terbuka otomatis; `iframe` (`960x540`), `Deskripsi Video`, teks bantuan, dan tautan `Buka di YouTube` (`target="_blank"`) tampil; `Escape` menutup dialog dan melepas `iframe` dari DOM; tombol `Tonton video` membuka ulang dialog dan `Tutup` menutupnya kembali pada desktop maupun ponsel `375x812` mode gelap.
- **R-40 PASS**: `<iframe>` YouTube memiliki atribut `width={960}`, `height={540}`, kontainer `aspect-video` yang mencadangkan ruang sebelum muat, dan hanya di-mount saat dialog terbuka. Metrik Core Web Vitals lapangan: tidak diukur (`not measured`).
