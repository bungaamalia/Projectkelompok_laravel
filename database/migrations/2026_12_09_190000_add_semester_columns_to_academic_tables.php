<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mahasiswas', function (Blueprint $table) {
            if (!Schema::hasColumn('mahasiswas', 'semester')) {
                $table->unsignedTinyInteger('semester')->default(1)->after('angkatan');
            }
            if (!Schema::hasColumn('mahasiswas', 'status_akademik')) {
                $table->enum('status_akademik', ['Aktif', 'Cuti', 'Lulus'])->default('Aktif')->after('semester');
            }
        });

        Schema::table('mata_kuliahs', function (Blueprint $table) {
            if (!Schema::hasColumn('mata_kuliahs', 'semester')) {
                $table->unsignedTinyInteger('semester')->default(1)->after('sks');
            }
            if (!Schema::hasColumn('mata_kuliahs', 'program_studi')) {
                $table->string('program_studi')->default('Teknik Informatika')->after('semester');
            }
        });
    }

    public function down(): void
    {
        Schema::table('mahasiswas', function (Blueprint $table) {
            $cols = array_filter(['semester', 'status_akademik'], fn ($c) => Schema::hasColumn('mahasiswas', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('mata_kuliahs', function (Blueprint $table) {
            $cols = array_filter(['semester', 'program_studi'], fn ($c) => Schema::hasColumn('mata_kuliahs', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};