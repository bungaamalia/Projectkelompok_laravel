<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\JadwalController;
use App\Http\Controllers\SesiPresensiController;
use App\Http\Controllers\MahasiswaController;
use App\Http\Controllers\DosenController;
use App\Http\Controllers\MataKuliahController;
use App\Http\Controllers\PresensiController;
use App\Http\Controllers\ProdiController;

// 1. PUBLIC ROUTES (Login & Logout)
Route::get('/', function () {
    return session()->has('user')
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Lupa Password via Email
Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');

// 2. PROTECTED ROUTES (Hanya bisa diakses jika sudah login)
Route::middleware('check.auth')->group(function () {

    // Dashboard Redirector (Mengarahkan sesuai Role User)
    Route::get('/dashboard', function () {
        $role = session('user.role');

        if ($role === 'Admin') {
            return redirect()->route('mahasiswa.index');
        }

        if ($role === 'Dosen') {
            return redirect()->route('sesi.index');
        }

        return redirect()->route('jadwal.index');
    })->name('dashboard');

    // Profil Pengguna & Manajemen User
    Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');
    Route::post('/profile/update', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/change-password', [ProfileController::class, 'password'])->name('profile.password');
    Route::post('/profile/store-user', [ProfileController::class, 'storeUser'])->name('profile.storeUser');

    // Master Data Akademik (CRUD Resources)
    Route::resource('prodi', ProdiController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('mahasiswa/naik-semester', [MahasiswaController::class, 'naikSemester'])->name('mahasiswa.naikSemester');
    Route::resource('mahasiswa', MahasiswaController::class)->except(['show']);
    Route::resource('dosen', DosenController::class)->except(['show']);
    Route::resource('mata-kuliah', MataKuliahController::class)->except(['show']);
    Route::resource('jadwal', JadwalController::class)->except(['show']);

    // Alias URL untuk Sidebar Matakuliah
    Route::get('/matakuliah', function () {
        return redirect()->route('mata-kuliah.index');
    })->name('matakuliah.index');

    // Sesi Presensi
        Route::post('/jadwal/bulk-lepas', [\App\Http\Controllers\JadwalController::class, 'bulkLepas'])->name('jadwal.bulkLepas');
    Route::post('/jadwal/bulk-hapus', [\App\Http\Controllers\JadwalController::class, 'bulkHapus'])->name('jadwal.bulkHapus');
    Route::get('/sesi-presensi', [SesiPresensiController::class, 'index'])->name('sesi.index');
    Route::post('/sesi-presensi/{id}/tutup', [\App\Http\Controllers\SesiPresensiController::class, 'tutup'])->name('sesi.tutup');
    Route::post('/sesi-presensi/{id}/token', [\App\Http\Controllers\SesiPresensiController::class, 'perbaruiToken'])->name('sesi.token');
    Route::post('/sesi-presensi/store', [SesiPresensiController::class, 'store'])->name('sesi.store');
    Route::post('/sesi-presensi/{id}/tutup', [\App\Http\Controllers\SesiPresensiController::class, 'tutup'])->name('sesi.tutup');
    Route::post('/sesi-presensi/{id}/token', [\App\Http\Controllers\SesiPresensiController::class, 'perbaruiToken'])->name('sesi.token');
    Route::post('/sesi-presensi/close/{id}', [SesiPresensiController::class, 'close'])->name('sesi.close');
    Route::post('/sesi-presensi/{id}/tutup', [\App\Http\Controllers\SesiPresensiController::class, 'tutup'])->name('sesi.tutup');
    Route::post('/sesi-presensi/{id}/token', [\App\Http\Controllers\SesiPresensiController::class, 'perbaruiToken'])->name('sesi.token');
    Route::post('/sesi-presensi/submit', [SesiPresensiController::class, 'submit'])->name('sesi.submit');
    Route::post('/sesi-presensi/{id}/tutup', [\App\Http\Controllers\SesiPresensiController::class, 'tutup'])->name('sesi.tutup');
    Route::post('/sesi-presensi/{id}/token', [\App\Http\Controllers\SesiPresensiController::class, 'perbaruiToken'])->name('sesi.token');
    Route::delete('/sesi-presensi/{id}', [SesiPresensiController::class, 'destroy'])->name('sesi.destroy');
    Route::post('/sesi-presensi/{id}/tutup', [\App\Http\Controllers\SesiPresensiController::class, 'tutup'])->name('sesi.tutup');
    Route::post('/sesi-presensi/{id}/token', [\App\Http\Controllers\SesiPresensiController::class, 'perbaruiToken'])->name('sesi.token');

    // Presensi Terpadu (Pencatatan, Riwayat, Detail & Update Status)
    Route::prefix('presensi')->name('presensi.')->group(function () {
        Route::get('/', [PresensiController::class, 'index'])->name('index');
        Route::post('/catat', [PresensiController::class, 'catat'])->name('catat');
        Route::post('/ajukan-izin', [PresensiController::class, 'ajukanIzin'])->name('ajukanIzin');
        Route::get('/export-csv', [PresensiController::class, 'exportCsv'])->name('exportCsv');
        Route::post('/izin/{idIzin}/verifikasi', [PresensiController::class, 'verifikasiIzin'])->name('verifikasiIzin');
        Route::post('/perbarui-token', [PresensiController::class, 'perbaruiToken'])->name('perbaruiToken');
        Route::post('/{id}/status', [PresensiController::class, 'updateStatus'])->name('updateStatus');
        Route::get('/{id}/detail', [PresensiController::class, 'detail'])->name('detail');
    });

    // Alias URL lama /riwayat-presensi agar tetap diarahkan ke halaman presensi baru
    Route::get('/riwayat-presensi', function () {
        return redirect()->route('presensi.index');
    })->name('riwayat-presensi.index');
});
// Pengaturan Foto Profil Pengguna
Route::post('/profil/foto', [\App\Http\Controllers\FotoProfilController::class, 'update'])->name('profil.foto.update');
Route::delete('/profil/foto', [\App\Http\Controllers\FotoProfilController::class, 'destroy'])->name('profil.foto.destroy');

// [UCS_IZIN_ROUTES_START]
Route::post('/presensi/izin/ucs-ajukan', [\App\Http\Controllers\PresensiController::class, 'ucsAjukanIzin'])->name('presensi.izin.ajukan');
Route::post('/presensi/izin/{id}/ucs-terima', [\App\Http\Controllers\PresensiController::class, 'ucsTerimaIzin'])->name('presensi.izin.terima');
Route::post('/presensi/izin/{id}/ucs-tolak', [\App\Http\Controllers\PresensiController::class, 'ucsTolakIzin'])->name('presensi.izin.tolak');
Route::get('/bukti-izin/{filename}', function ($filename) {
    $safeName = basename((string) $filename);
    $path = storage_path('app/public/bukti_izin/' . $safeName);
    if (!file_exists($path)) {
        abort(404);
    }
    return response()->file($path);
})->name('presensi.izin.bukti');
// [UCS_IZIN_ROUTES_END]

Route::post('/presensi/scan-qr', [\App\Http\Controllers\Api\UcsMobileBerandaController::class, 'scanQrPresensi'])->middleware('web')->name('presensi.scan-qr');
