<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('no_hp', 20)->nullable();
            $t->string('foto')->nullable();
            $t->boolean('is_active')->default(true);
        });

        Schema::table('jadwal_perkuliahans', function (Blueprint $t) {
            $t->string('status', 20)->default('Aktif');
        });

        Schema::table('sesi_presensis', function (Blueprint $t) {
            $t->string('token_qr', 64)->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->unsignedInteger('radius_meter')->default(100);
        });

        Schema::table('presensis', function (Blueprint $t) {
            $t->string('metode', 10)->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
        });

        Schema::create('prodis', function (Blueprint $t) {
            $t->string('kode_prodi', 10)->primary();
            $t->string('nama_prodi');
            $t->string('jenjang', 5)->default('S1');
            $t->timestamps();
        });

        Schema::create('pengajuan_izins', function (Blueprint $t) {
            $t->id('id_izin');
            $t->string('nim', 20);
            $t->unsignedBigInteger('id_sesi')->nullable();
            $t->enum('jenis', ['Izin', 'Sakit']);
            $t->date('tanggal');
            $t->text('alasan');
            $t->string('file_bukti')->nullable();
            $t->enum('status', ['Pending', 'Approved', 'Rejected'])->default('Pending');
            $t->text('catatan')->nullable();
            $t->unsignedBigInteger('verified_by')->nullable();
            $t->timestamps();

            $t->foreign('nim')->references('nim')->on('mahasiswas')->cascadeOnDelete();
            $t->foreign('id_sesi')->references('id_sesi')->on('sesi_presensis')->nullOnDelete();
        });

        Schema::create('notifikasis', function (Blueprint $t) {
            $t->id('id_notifikasi');
            $t->foreignId('id_user')->constrained('users')->cascadeOnDelete();
            $t->string('judul');
            $t->text('pesan');
            $t->boolean('is_read')->default(false);
            $t->timestamps();
        });

        Schema::create('device_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_user')->constrained('users')->cascadeOnDelete();
            $t->string('token')->unique();
            $t->string('platform', 10)->default('android');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
        Schema::dropIfExists('notifikasis');
        Schema::dropIfExists('pengajuan_izins');
        Schema::dropIfExists('prodis');

        Schema::table('presensis', function (Blueprint $t) {
            $t->dropColumn(['metode', 'latitude', 'longitude']);
        });

        Schema::table('sesi_presensis', function (Blueprint $t) {
            $t->dropColumn(['token_qr', 'latitude', 'longitude', 'radius_meter']);
        });

        Schema::table('jadwal_perkuliahans', function (Blueprint $t) {
            $t->dropColumn('status');
        });

        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['no_hp', 'foto', 'is_active']);
        });
    }
};