<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class ResetAkademikSeeder extends Seeder
{
    public function run(): void
    {
        Schema::disableForeignKeyConstraints();

        $tables = [
            'pengajuan_izins',
            'presensis',
            'sesi_presensis',
            'jadwal_perkuliahans',
            'mahasiswas',
            'dosens',
            'mata_kuliahs',
            'personal_access_tokens',
        ];

        foreach ($tables as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->truncate();
            }
        }

        User::where('role', '!=', 'Admin')->delete();

        $admin = User::where('role', 'Admin')->first();
        if (!$admin) {
            $admin = User::create([
                'name'     => 'Administrator',
                'username' => 'admin',
                'email'    => 'admin@kampus.ac.id',
                'password' => Hash::make('password'),
                'role'     => 'Admin',
            ]);
        }

        Schema::enableForeignKeyConstraints();

        $this->command?->info("Database akademik bersih! Akun Admin aktif: {$admin->username} (password: password)");
    }
}