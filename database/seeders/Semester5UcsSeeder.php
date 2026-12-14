<?php

namespace Database\Seeders;

use App\Models\Dosen;
use App\Models\JadwalPerkuliahan;
use App\Models\Mahasiswa;
use App\Models\MataKuliah;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class Semester5UcsSeeder extends Seeder
{
    public function run(): void
    {
        $noHpDefault = '08123456789';
        $passwordDefault = Hash::make('password');

        // 1. DATA 4 DOSEN PENGAMPU SEMESTER 5
        $dosens = [
            [
                'nidn'       => '0410018801',
                'nama'       => 'Laksmita Dewi Supraba, S.Tr.Kom., M.Pd., M.Kom.',
                'email'      => 'laksmita.supraba@ucs.ac.id',
                'bidang'     => 'Jaringan Komputer & Pengembangan Karir IT',
                'pendidikan' => 'S2 Ilmu Komputer & Pendidikan',
            ],
            [
                'nidn'       => '0410028902',
                'nama'       => 'Isa Mulia Insan, S.Kom., M.Kom.',
                'email'      => 'isa.insan@ucs.ac.id',
                'bidang'     => 'Pemrograman Web & Mobile',
                'pendidikan' => 'S2 Ilmu Komputer',
            ],
            [
                'nidn'       => '0410039003',
                'nama'       => 'Fardan Zamakhsyari, S.Kom., M.Kom.',
                'email'      => 'fardan.zamakhsyari@ucs.ac.id',
                'bidang'     => 'Machine Learning & Data Mining',
                'pendidikan' => 'S2 Ilmu Komputer',
            ],
            [
                'nidn'       => '0410049104',
                'nama'       => 'Rizka Suuhana, S.Kom., M.Kom.',
                'email'      => 'rizka.suuhana@ucs.ac.id',
                'bidang'     => 'Sistem Pendukung Keputusan',
                'pendidikan' => 'S2 Ilmu Komputer',
            ],
        ];

        foreach ($dosens as $d) {
            $user = User::updateOrCreate(
                ['username' => $d['nidn']],
                [
                    'name'     => $d['nama'],
                    'email'    => $d['email'],
                    'password' => $passwordDefault,
                    'role'     => 'Dosen',
                ]
            );

            $dosenData = [];
            if (Schema::hasColumn('dosens', 'id_user')) {
                $dosenData['id_user'] = $user->id;
            }
            if (Schema::hasColumn('dosens', 'nama')) {
                $dosenData['nama'] = $d['nama'];
            }
            if (Schema::hasColumn('dosens', 'email')) {
                $dosenData['email'] = $d['email'];
            }
            if (Schema::hasColumn('dosens', 'bidang_keahlian')) {
                $dosenData['bidang_keahlian'] = $d['bidang'];
            }
            if (Schema::hasColumn('dosens', 'pendidikan_terakhir')) {
                $dosenData['pendidikan_terakhir'] = $d['pendidikan'];
            }
            foreach (['no_hp', 'no_telp', 'telepon'] as $phoneCol) {
                if (Schema::hasColumn('dosens', $phoneCol)) {
                    $dosenData[$phoneCol] = $noHpDefault;
                }
            }

            Dosen::updateOrCreate(['nidn' => $d['nidn']], $dosenData);
        }

        // 2. DATA 7 MATA KULIAH & JADWAL SEMESTER 5 TEKNIK INFORMATIKA
        $jadwals = [
            [
                'kode_mk'     => 'TIF501',
                'nama_mk'     => 'Software Sistem Jaringan',
                'sks'         => 4,
                'nidn'        => '0410018801',
                'hari'        => 'Senin',
                'jam_mulai'   => '14:00:00',
                'jam_selesai' => '17:20:00',
                'kelas'       => 'TI20245',
            ],
            [
                'kode_mk'     => 'TIF502',
                'nama_mk'     => 'Pengenalan Dunia Kerja',
                'sks'         => 2,
                'nidn'        => '0410018801',
                'hari'        => 'Senin',
                'jam_mulai'   => '17:20:00',
                'jam_selesai' => '18:00:00',
                'kelas'       => 'TI20246',
            ],
            [
                'kode_mk'     => 'TIF503',
                'nama_mk'     => 'Pemrograman Web 2',
                'sks'         => 3,
                'nidn'        => '0410028902',
                'hari'        => 'Selasa',
                'jam_mulai'   => '14:00:00',
                'jam_selesai' => '16:00:00',
                'kelas'       => 'TI20247',
            ],
            [
                'kode_mk'     => 'TIF504',
                'nama_mk'     => 'Pemrograman Mobile Lanjut',
                'sks'         => 3,
                'nidn'        => '0410028902',
                'hari'        => 'Rabu',
                'jam_mulai'   => '14:00:00',
                'jam_selesai' => '16:00:00',
                'kelas'       => 'TI20248',
            ],
            [
                'kode_mk'     => 'TIF505',
                'nama_mk'     => 'Machine Learning 2',
                'sks'         => 3,
                'nidn'        => '0410039003',
                'hari'        => 'Kamis',
                'jam_mulai'   => '14:00:00',
                'jam_selesai' => '16:00:00',
                'kelas'       => 'TI20249',
            ],
            [
                'kode_mk'     => 'TIF506',
                'nama_mk'     => 'Decision Support System',
                'sks'         => 3,
                'nidn'        => '0410049104',
                'hari'        => 'Jumat',
                'jam_mulai'   => '14:00:00',
                'jam_selesai' => '16:00:00',
                'kelas'       => 'TI20250',
            ],
            [
                'kode_mk'     => 'TIF507',
                'nama_mk'     => 'Data Mining',
                'sks'         => 3,
                'nidn'        => '0410039003',
                'hari'        => 'Jumat',
                'jam_mulai'   => '16:00:00',
                'jam_selesai' => '17:30:00',
                'kelas'       => 'TI20251',
            ],
        ];

        foreach ($jadwals as $j) {
            MataKuliah::updateOrCreate(
                ['kode_mk' => $j['kode_mk']],
                [
                    'nama_mk'       => $j['nama_mk'],
                    'sks'           => $j['sks'],
                    'semester'      => 5,
                    'program_studi' => 'Teknik Informatika',
                ]
            );

            $jadwalPayload = [
                'nidn'        => $j['nidn'],
                'jam_mulai'   => $j['jam_mulai'],
                'jam_selesai' => $j['jam_selesai'],
                'ruangan'     => $j['kelas'],
            ];
            if (Schema::hasColumn('jadwal_perkuliahans', 'kelas')) {
                $jadwalPayload['kelas'] = $j['kelas'];
            }

            JadwalPerkuliahan::updateOrCreate(
                [
                    'kode_mk' => $j['kode_mk'],
                    'hari'    => $j['hari'],
                ],
                $jadwalPayload
            );
        }

        // 3. DATA 10 MAHASISWA SEMESTER 5 ANGKATAN 2024
        $mahasiswas = [
            ['nim' => '24100001', 'nama' => 'Bunga Amalia',                 'email' => 'bunga.amalia@student.ucs.ac.id'],
            ['nim' => '24100002', 'nama' => 'Dito Dwi Ade Saputra',         'email' => 'dito.saputra@student.ucs.ac.id'],
            ['nim' => '24100003', 'nama' => 'Enrio Putra Yurian',           'email' => 'enrio.yurian@student.ucs.ac.id'],
            ['nim' => '24100004', 'nama' => 'Frandica Galih Kesuma',        'email' => 'frandica.kesuma@student.ucs.ac.id'],
            ['nim' => '24100005', 'nama' => 'Frida Putri Eka Ayu Ismawati', 'email' => 'frida.ismawati@student.ucs.ac.id'],
            ['nim' => '24100006', 'nama' => 'Ilham Januar Akbar',           'email' => 'ilham.akbar@student.ucs.ac.id'],
            ['nim' => '24100007', 'nama' => 'Sean Ryan AL Dziqri',          'email' => 'sean.dziqri@student.ucs.ac.id'],
            ['nim' => '24100008', 'nama' => 'Putri Ayu Enis Margareta',     'email' => 'putri.margareta@student.ucs.ac.id'],
            ['nim' => '24100009', 'nama' => 'Wilda Safinah',                'email' => 'wilda.safinah@student.ucs.ac.id'],
            ['nim' => '24100010', 'nama' => 'Hanifah Enjly Fatha',          'email' => 'hanifah.fatha@student.ucs.ac.id'],
        ];

        foreach ($mahasiswas as $m) {
            $user = User::updateOrCreate(
                ['username' => $m['nim']],
                [
                    'name'     => $m['nama'],
                    'email'    => $m['email'],
                    'password' => $passwordDefault,
                    'role'     => 'Mahasiswa',
                ]
            );

            $mhsData = [
                'program_studi' => 'Teknik Informatika',
                'semester'      => 5,
            ];
            if (Schema::hasColumn('mahasiswas', 'id_user')) {
                $mhsData['id_user'] = $user->id;
            }
            if (Schema::hasColumn('mahasiswas', 'nama')) {
                $mhsData['nama'] = $m['nama'];
            }
            if (Schema::hasColumn('mahasiswas', 'email')) {
                $mhsData['email'] = $m['email'];
            }
            if (Schema::hasColumn('mahasiswas', 'angkatan')) {
                $mhsData['angkatan'] = '2024';
            }
            if (Schema::hasColumn('mahasiswas', 'status_akademik')) {
                $mhsData['status_akademik'] = 'Aktif';
            }
            foreach (['no_hp', 'no_telp', 'telepon'] as $phoneCol) {
                if (Schema::hasColumn('mahasiswas', $phoneCol)) {
                    $mhsData[$phoneCol] = $noHpDefault;
                }
            }

            Mahasiswa::updateOrCreate(['nim' => $m['nim']], $mhsData);
        }

        $this->command?->info('Berhasil mengisi 4 Dosen, 7 Mata Kuliah/Jadwal Semester 5, dan 10 Mahasiswa Angkatan 2024!');
    }
}