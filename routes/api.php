<?php



use App\Http\Controllers\Api\UcsMobileAuthController;

// === UCS_MOBILE_AUTH_ROUTES_START ===
Route::prefix('ucs-mobile-v2/auth')->group(function () {
    Route::post('/forgot-password', [UcsMobileAuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [UcsMobileAuthController::class, 'resetPassword']);
});
// === UCS_MOBILE_AUTH_ROUTES_END ===
use App\Http\Controllers\Api\UcsMobileAdminController;

// === UCS_MOBILE_ADMIN_ROUTES_START ===
Route::prefix('ucs-mobile-v2/admin')->group(function () {
    Route::get('/dashboard', [UcsMobileAdminController::class, 'dashboard']);
    Route::get('/prodi', [UcsMobileAdminController::class, 'listProdi']);

    Route::get('/mahasiswa', [UcsMobileAdminController::class, 'listMahasiswa']);
    Route::post('/mahasiswa', [UcsMobileAdminController::class, 'storeMahasiswa']);
    Route::post('/mahasiswa/update', [UcsMobileAdminController::class, 'updateMahasiswa']);
    Route::post('/mahasiswa/delete', [UcsMobileAdminController::class, 'deleteMahasiswa']);

    Route::get('/dosen', [UcsMobileAdminController::class, 'listDosen']);
    Route::post('/dosen', [UcsMobileAdminController::class, 'storeDosen']);
    Route::post('/dosen/update', [UcsMobileAdminController::class, 'updateDosen']);
    Route::post('/dosen/delete', [UcsMobileAdminController::class, 'deleteDosen']);

    Route::get('/matakuliah', [UcsMobileAdminController::class, 'listMataKuliah']);
    Route::post('/matakuliah', [UcsMobileAdminController::class, 'storeMataKuliah']);
    Route::post('/matakuliah/update', [UcsMobileAdminController::class, 'updateMataKuliah']);
    Route::post('/matakuliah/delete', [UcsMobileAdminController::class, 'deleteMataKuliah']);

    Route::get('/jadwal', [UcsMobileAdminController::class, 'listJadwal']);
    Route::post('/jadwal', [UcsMobileAdminController::class, 'storeJadwal']);
    Route::post('/jadwal/update', [UcsMobileAdminController::class, 'updateJadwal']);
    Route::post('/jadwal/delete', [UcsMobileAdminController::class, 'deleteJadwal']);

    Route::get('/users', [UcsMobileAdminController::class, 'listUsers']);
    Route::post('/users', [UcsMobileAdminController::class, 'storeUser']);
    Route::post('/users/update', [UcsMobileAdminController::class, 'updateUser']);
    Route::post('/users/delete', [UcsMobileAdminController::class, 'deleteUser']);

    Route::get('/presensi', [UcsMobileAdminController::class, 'listPresensi']);
    Route::post('/presensi/status', [UcsMobileAdminController::class, 'updatePresensiStatus']);
    Route::get('/izin', [UcsMobileAdminController::class, 'listIzin']);
    Route::post('/izin/status', [UcsMobileAdminController::class, 'updateIzinStatus']);
});
// === UCS_MOBILE_ADMIN_ROUTES_END ===
use App\Http\Controllers\Api\MobileApiController;
use Illuminate\Support\Facades\Route;

// Publik: Login Mobile (mengembalikan Sanctum Bearer Token)
Route::post('/login', [MobileApiController::class, 'login']);

// Terproteksi: Wajib header Authorization: Bearer <token>
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [MobileApiController::class, 'me']);
    Route::post('/profil/foto', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'uploadFotoProfil']);
    Route::get('/foto-file/{filename}', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'streamFoto']);
    Route::post('/logout', [MobileApiController::class, 'logout']);

    // Jadwal & Sesi Aktif
    Route::get('/jadwal', [MobileApiController::class, 'jadwal']);
    Route::get('/sesi-aktif', [MobileApiController::class, 'sesiAktif']);

    // Presensi & Izin Mahasiswa
    Route::post('/presensi/catat', [MobileApiController::class, 'catatPresensi']);
    Route::post('/presensi/izin', [MobileApiController::class, 'ajukanIzin']);
    Route::get('/presensi/riwayat', [MobileApiController::class, 'riwayatPresensi']);

    // Manajemen Sesi oleh Dosen
    Route::post('/dosen/sesi/buka', [MobileApiController::class, 'bukaSesiDosen']);
    Route::post('/dosen/sesi/{id}/tutup', [MobileApiController::class, 'tutupSesiDosen']);
});

// [UCS_MOBILE_SYNC_START]
Route::prefix('ucs-mobile')->group(function () {
    Route::get('/beranda', [\App\Http\Controllers\Api\UcsMobileSyncController::class, 'beranda']);
    Route::get('/riwayat', [\App\Http\Controllers\Api\UcsMobileSyncController::class, 'riwayat']);
    Route::get('/izin', [\App\Http\Controllers\Api\UcsMobileSyncController::class, 'listIzin']);
    Route::post('/izin/ajukan', [\App\Http\Controllers\Api\UcsMobileSyncController::class, 'ajukanIzin']);
    Route::post('/izin/{id}/verifikasi', [\App\Http\Controllers\Api\UcsMobileSyncController::class, 'verifikasiIzin']);
    Route::get('/notifikasi', [\App\Http\Controllers\Api\UcsMobileSyncController::class, 'notifikasi']);
});
// [UCS_MOBILE_SYNC_END]

// [UCS_MOBILE_BERANDA_START]
Route::prefix('ucs-mobile-v2')->group(function () {
    Route::get('/beranda', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'beranda']);
    Route::get('/riwayat-presensi', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'riwayatPresensiUniversal']);
    Route::get('/dosen/riwayat-presensi', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'dosenRiwayatPresensi']);
    Route::post('/dosen/update-presensi', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'dosenUpdatePresensi']);
    Route::post('/scan-qr', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'scanQrPresensi']);
    Route::get('/notifikasi', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'notifikasi']);
    Route::post('/profil/foto', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'uploadFotoProfil']);
    Route::get('/foto-file/{filename}', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'streamFoto']);
    Route::get('/izin/opsi-matkul', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'opsiIzinMahasiswa']);
    Route::post('/izin/ajukan', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'ajukanIzinMahasiswa']);
    Route::get('/dosen/izin-list', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'dosenDaftarIzin']);
    Route::post('/dosen/izin', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'dosenProsesIzin']);
    Route::post('/dosen/sesi', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'dosenToggleSesi']);
    Route::get('/admin/{menu}', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'adminMenuData']);
});
// [UCS_MOBILE_BERANDA_END]

// ============================================================================
// ENDPOINT ADMIN LENGKAP (FLUTTER <-> LARAVEL SYNC)
// ============================================================================
Route::prefix('ucs-mobile-v2/admin')->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'dashboard']);

    // Mahasiswa CRUD
    Route::get('/mahasiswa', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'listMahasiswa']);
    Route::post('/mahasiswa', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'storeMahasiswa']);
    Route::post('/mahasiswa/update', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'updateMahasiswa']);
    Route::post('/mahasiswa/delete', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'deleteMahasiswa']);

    // Dosen CRUD
    Route::get('/dosen', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'listDosen']);
    Route::post('/dosen', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'storeDosen']);
    Route::post('/dosen/update', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'updateDosen']);
    Route::post('/dosen/delete', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'deleteDosen']);

    // Mata Kuliah CRUD
    Route::get('/matakuliah', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'listMataKuliah']);
    Route::post('/matakuliah', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'storeMataKuliah']);
    Route::post('/matakuliah/update', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'updateMataKuliah']);
    Route::post('/matakuliah/delete', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'deleteMataKuliah']);

    // Jadwal Perkuliahan CRUD
    Route::get('/jadwal', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'listJadwal']);
    Route::post('/jadwal', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'storeJadwal']);
    Route::post('/jadwal/update', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'updateJadwal']);
    Route::post('/jadwal/delete', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'deleteJadwal']);

    // Manajemen Users & Reset Password
    Route::get('/users', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'listUsers']);
    Route::post('/users', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'storeUser']);
    Route::post('/users/update', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'updateUser']);
    Route::post('/users/delete', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'deleteUser']);

    // Rekap Presensi & Persetujuan Izin
    Route::get('/presensi', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'listPresensi']);
    Route::post('/presensi/status', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'updatePresensiStatus']);
    Route::get('/izin', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'listIzin']);
    Route::post('/izin/status', [\App\Http\Controllers\Api\UcsMobileAdminController::class, 'updateIzinStatus']);
});