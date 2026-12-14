# Project Akademik Gabungan (Laravel)

Project ini menggabungkan FR-01 sampai FR-08 dari file sumber yang tersedia, dan dilengkapi REST API Presensi UCS (`/api/v1`).

## Fitur yang digabungkan
- FR-01: halaman login/logout (kredensial demo sesuai AuthController sumber).
- FR-02: profil pengguna dan perubahan data profil.
- FR-03: CRUD Mahasiswa dan Dosen berbasis database.
- FR-04: CRUD Mata Kuliah dan Jadwal Perkuliahan berbasis database.
- FR-05/06: informasi jadwal dan sesi presensi dosen dari kode sumber.
- FR-07: pencatatan presensi dan token menggunakan session/data demo sesuai sumber.
- FR-08: riwayat presensi menggunakan session/data demo sesuai sumber.

## Persiapan
1. Pastikan PHP 8.2+, Composer, dan MySQL/MariaDB (XAMPP) tersedia.
2. Salin `.env.example` menjadi `.env`, lalu atur DB_DATABASE, DB_USERNAME, dan DB_PASSWORD.
3. Buat database kosong sesuai DB_DATABASE (contoh: `presensi_ucs`) lewat phpMyAdmin.
4. Jalankan `composer install`.
5. Jalankan `php artisan key:generate`.
6. Jalankan `php artisan migrate:fresh --seed`.
7. Jalankan `php artisan storage:link`.
8. Jalankan `php artisan serve`.

## REST API
- Base URL lokal: `http://127.0.0.1:8000/api/v1`
- Autentikasi: Bearer Token (Laravel Sanctum), header `Authorization: Bearer <token>`
- Semua request wajib memakai header `Accept: application/json`
- Spesifikasi endpoint: lihat dokumen *Spesifikasi REST API Presensi UCS v1.0*
- Pengujian: Postman (environment `base_url` dan `token`)

Akun demo (password: `password`): `admin`, `0412089001` (dosen), `24100001` (mahasiswa).

## Catatan penting
FR-03/04 memakai tabel database dan operasi CRUD. Pada file sumber FR-07/08, data presensi di antarmuka web masih berupa data dummy yang disimpan pada session, bukan tabel database. Kode itu dipertahankan sesuai implementasi sumber. Login web FR-01 juga masih menggunakan akun demo hardcoded dari sumber. REST API memakai database asli dan tidak bergantung pada session web.