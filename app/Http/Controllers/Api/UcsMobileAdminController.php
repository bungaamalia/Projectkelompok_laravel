<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class UcsMobileAdminController extends Controller
{
    private function allDatabaseTables(): array
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $names = [];
        try {
            $rows = DB::select('SHOW TABLES');
            foreach ($rows as $r) {
                $arr = (array) $r;
                $val = reset($arr);
                if (is_string($val) && $val !== '') {
                    $names[] = $val;
                }
            }
        } catch (\Throwable $e) {
        }
        $cached = $names;
        return $names;
    }

    private function findTable(array $exactCandidates, array $keywordCandidates = [], array $excludeKeywords = []): ?string
    {
        $firstFound = null;

        foreach ($exactCandidates as $tbl) {
            if (Schema::hasTable($tbl)) {
                if ($firstFound === null) {
                    $firstFound = $tbl;
                }
                try {
                    if (DB::table($tbl)->count() > 0) {
                        return $tbl;
                    }
                } catch (\Throwable $e) {
                }
            }
        }

        if (!empty($keywordCandidates)) {
            foreach ($this->allDatabaseTables() as $tbl) {
                $low = strtolower($tbl);
                $excluded = false;
                foreach ($excludeKeywords as $ex) {
                    if (str_contains($low, strtolower($ex))) {
                        $excluded = true;
                        break;
                    }
                }
                if ($excluded) {
                    continue;
                }
                foreach ($keywordCandidates as $kw) {
                    if (str_contains($low, strtolower($kw))) {
                        if ($firstFound === null) {
                            $firstFound = $tbl;
                        }
                        try {
                            if (DB::table($tbl)->count() > 0) {
                                return $tbl;
                            }
                        } catch (\Throwable $e) {
                        }
                    }
                }
            }
        }

        return $firstFound;
    }

    private function mahasiswaTable(): ?string
    {
        return $this->findTable(['mahasiswas', 'mahasiswa'], ['mahasiswa'], ['sesi', 'presensi', 'izin']);
    }

    private function dosenTable(): ?string
    {
        return $this->findTable(['dosens', 'dosen'], ['dosen'], ['sesi', 'presensi', 'izin']);
    }

    private function mkTable(): ?string
    {
        return $this->findTable(
            ['mata_kuliahs', 'matakuliahs', 'mata_kuliah', 'matakuliah', 'mk'],
            ['kuliah', 'matkul'],
            ['jadwal', 'sesi', 'presensi', 'izin']
        );
    }

    private function jadwalTable(): ?string
    {
        return $this->findTable(
            ['jadwals', 'jadwal_kuliahs', 'jadwal_perkuliahans', 'jadwal_kuliah', 'jadwal'],
            ['jadwal'],
            ['sesi', 'presensi']
        );
    }

    private function izinTable(): ?string
    {
        return $this->findTable(
            ['pengajuan_izin', 'pengajuan_izins', 'izins', 'izin'],
            ['izin'],
            []
        );
    }

    private function presensiTable(): ?string
    {
        return $this->findTable(
            ['presensis', 'presensi', 'absensis', 'absensi'],
            ['presensi', 'absensi'],
            ['sesi']
        );
    }

    private function prodiTable(): ?string
    {
        return $this->findTable(
            ['prodis', 'program_studis', 'prodi', 'jurusans', 'jurusan'],
            ['prodi', 'jurusan'],
            []
        );
    }

    private function pickCol(string $table, array $candidates, ?string $fallback = null): ?string
    {
        foreach ($candidates as $col) {
            if (Schema::hasColumn($table, $col)) {
                return $col;
            }
        }
        return $fallback;
    }

    private function getPrimaryKeyCol(string $table, array $candidates = []): string
    {
        foreach ($candidates as $col) {
            if (Schema::hasColumn($table, $col)) {
                return $col;
            }
        }
        try {
            $keys = DB::select("SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'");
            if (!empty($keys) && !empty($keys[0]->Column_name)) {
                return (string) $keys[0]->Column_name;
            }
        } catch (\Throwable $e) {
        }
        $listing = Schema::getColumnListing($table);
        return $listing[0] ?? '';
    }

    private function fetchAllOrdered(string $table, string $pk, ?int $limit = null)
    {
        $query = DB::table($table);
        if ($pk !== '' && Schema::hasColumn($table, $pk)) {
            $query->orderByDesc($pk);
        }
        if ($limit !== null) {
            $query->limit($limit);
        }
        return $query->get();
    }

    private function filterExistingCols(string $table, array $data): array
    {
        $filtered = [];
        foreach ($data as $col => $val) {
            if (Schema::hasColumn($table, $col)) {
                $filtered[$col] = $val;
            }
        }
        return $filtered;
    }

    private function sanitizeInt($raw, int $default): int
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $raw);
        if ($digits === '' || $digits === null) {
            return $default;
        }
        $val = (int) $digits;
        return $val > 0 ? $val : $default;
    }

    private function fillRequiredDefaults(string $table, array $row): array
    {
        try {
            $cols = DB::select("SHOW COLUMNS FROM `{$table}`");
            foreach ($cols as $c) {
                $field = $c->Field;
                if (array_key_exists($field, $row)) {
                    continue;
                }
                if (stripos((string) $c->Extra, 'auto_increment') !== false) {
                    continue;
                }
                if ($c->Null === 'YES' || $c->Default !== null) {
                    continue;
                }
                $type = strtolower((string) $c->Type);
                if (in_array($field, ['created_at', 'updated_at'], true)) {
                    $row[$field] = now();
                } elseif ($field === 'angkatan' || str_contains($type, 'year')) {
                    $row[$field] = (int) date('Y');
                } elseif ($field === 'semester') {
                    $row[$field] = 1;
                } elseif ($field === 'sks') {
                    $row[$field] = 3;
                } elseif (str_contains($type, 'date') && !str_contains($type, 'datetime')) {
                    $row[$field] = date('Y-m-d');
                } elseif (str_contains($type, 'time') && !str_contains($type, 'datetime') && !str_contains($type, 'timestamp')) {
                    $row[$field] = date('H:i:s');
                } elseif (preg_match('/int|decimal|float|double|numeric|bit|bool/', $type)) {
                    $row[$field] = str_starts_with($field, 'id_') || str_ends_with($field, '_id') ? 1 : 0;
                } else {
                    $row[$field] = '-';
                }
            }
        } catch (\Throwable $e) {
        }
        return $row;
    }

    private function getUsersMap(): array
    {
        $byId = [];
        $byUsername = [];
        if (Schema::hasTable('users')) {
            foreach (DB::table('users')->get() as $u) {
                if (isset($u->id)) {
                    $byId[(string) $u->id] = $u;
                }
                if (!empty($u->username)) {
                    $byUsername[(string) $u->username] = $u;
                }
            }
        }
        return [$byId, $byUsername];
    }

    private function getProdiMaps(): array
    {
        $idToName = [];
        $list = [];
        $tbl = $this->prodiTable();
        if ($tbl) {
            $pk = $this->getPrimaryKeyCol($tbl, ['id_prodi', 'id']);
            $nameCol = $this->pickCol($tbl, ['nama_prodi', 'nama_jurusan', 'nama', 'prodi', 'jurusan'], $pk);
            foreach (DB::table($tbl)->get() as $p) {
                $pid = (string) ($p->$pk ?? '');
                $pname = (string) ($p->$nameCol ?? 'Teknik Informatika');
                if ($pid !== '') {
                    $idToName[$pid] = $pname;
                    $list[] = ['id' => $pid, 'nama' => $pname];
                }
            }
        }
        return [$idToName, $list];
    }

    private function resolveProdiId(string $prodiInput): ?int
    {
        $tbl = $this->prodiTable();
        if (!$tbl) {
            return null;
        }
        $pk = $this->getPrimaryKeyCol($tbl, ['id_prodi', 'id']);
        $nameCol = $this->pickCol($tbl, ['nama_prodi', 'nama_jurusan', 'nama', 'prodi', 'jurusan']);
        if (is_numeric($prodiInput) && $pk !== '') {
            $row = DB::table($tbl)->where($pk, (int) $prodiInput)->first();
            if ($row) {
                return (int) $row->$pk;
            }
        }
        if ($nameCol && $prodiInput !== '') {
            $row = DB::table($tbl)->where($nameCol, 'like', '%' . $prodiInput . '%')->first();
            if ($row && $pk !== '') {
                return (int) $row->$pk;
            }
        }
        $first = DB::table($tbl)->first();
        return ($first && $pk !== '') ? (int) $first->$pk : null;
    }

    
    private function resolveFakultasId(string $prodiInput, ?int $idProdi = null): ?int
    {
        $prodiTbl = $this->prodiTable();
        if ($prodiTbl && $idProdi !== null) {
            $pPk = $this->getPrimaryKeyCol($prodiTbl, ['id_prodi', 'id']);
            $pRow = $pPk !== '' ? DB::table($prodiTbl)->where($pPk, $idProdi)->first() : null;
            if ($pRow) {
                if (isset($pRow->id_fakultas) && is_numeric($pRow->id_fakultas)) {
                    return (int) $pRow->id_fakultas;
                }
                if (isset($pRow->fakultas_id) && is_numeric($pRow->fakultas_id)) {
                    return (int) $pRow->fakultas_id;
                }
            }
        }
        $fakTbl = $this->findTable(['fakultas', 'fakultass'], ['fakultas'], []);
        if ($fakTbl) {
            $fPk = $this->getPrimaryKeyCol($fakTbl, ['id_fakultas', 'id']);
            $fName = $this->pickCol($fakTbl, ['nama_fakultas', 'nama', 'fakultas']);
            if ($fName && $prodiInput !== '') {
                $fRow = DB::table($fakTbl)->where($fName, 'like', '%' . $prodiInput . '%')->first();
                if ($fRow && $fPk !== '') {
                    return (int) $fRow->$fPk;
                }
            }
            $first = DB::table($fakTbl)->first();
            if ($first && $fPk !== '') {
                return (int) $first->$fPk;
            }
        }
        return null;
    }

    public function dashboard()
    {
        $safeCount = function (?string $tbl): int {
            if (!$tbl || !Schema::hasTable($tbl)) {
                return 0;
            }
            try {
                return (int) DB::table($tbl)->count();
            } catch (\Throwable $e) {
                return 0;
            }
        };

        $mhsTbl = $this->mahasiswaTable();
        $dosenTbl = $this->dosenTable();
        $mkTbl = $this->mkTable();
        $jTbl = $this->jadwalTable();
        $pTbl = $this->presensiTable();
        $izinTbl = $this->izinTable();

        $totalMhs = $safeCount($mhsTbl);
        $totalDosen = $safeCount($dosenTbl);
        $totalMk = $safeCount($mkTbl);
        $totalJadwal = $safeCount($jTbl);
        $totalPresensi = $safeCount($pTbl);
        $totalUsers = $safeCount('users');

        $izinPending = 0;
        if ($izinTbl && Schema::hasTable($izinTbl)) {
            try {
                $statusCol = $this->pickCol($izinTbl, ['status', 'status_izin', 'status_pengajuan']);
                if ($statusCol) {
                    $rows = DB::table($izinTbl)->get();
                    foreach ($rows as $r) {
                        $st = strtolower(trim((string) ($r->$statusCol ?? '')));
                        if ($st === '' || in_array($st, ['pending', 'menunggu', 'diajukan', '0'], true)) {
                            $izinPending++;
                        }
                    }
                } else {
                    $izinPending = (int) DB::table($izinTbl)->count();
                }
            } catch (\Throwable $e) {
                $izinPending = 0;
            }
        }

        [, $prodiList] = $this->getProdiMaps();

        return response()->json([
            'status'           => true,
            'total_mahasiswa'  => $totalMhs,
            'total_dosen'      => $totalDosen,
            'total_matakuliah' => $totalMk,
            'total_jadwal'     => $totalJadwal,
            'total_presensi'   => $totalPresensi,
            'total_users'      => $totalUsers,
            'izin_pending'     => $izinPending,
            'prodis'           => $prodiList,
        ]);
    }

    
    public function listProdi()
    {
        [, $prodiList] = $this->getProdiMaps();
        return response()->json([
            'status' => true,
            'data'   => $prodiList,
        ]);
    }

    // =========================================================================
    // 1. CRUD MAHASISWA
    // =========================================================================
    public function listMahasiswa(Request $request)
    {
        $tbl = $this->mahasiswaTable();
        if (!$tbl) {
            return response()->json(['status' => true, 'data' => []]);
        }
        $q = trim((string) $request->query('q', ''));
        $pk = $this->getPrimaryKeyCol($tbl, ['id_mahasiswa', 'id', 'nim']);
        [$usersById, $usersByUsername] = $this->getUsersMap();
        [$prodiMap] = $this->getProdiMaps();

        $rows = $this->fetchAllOrdered($tbl, $pk);
        $result = [];
        foreach ($rows as $r) {
            $nimVal = (string) ($r->nim ?? '');
            $uidVal = (string) ($r->id_user ?? ($r->user_id ?? ''));
            $u = ($uidVal !== '' && isset($usersById[$uidVal]))
                ? $usersById[$uidVal]
                : ($usersByUsername[$nimVal] ?? null);

            $namaVal = (string) ($r->nama ?? ($r->nama_mahasiswa ?? ($r->nama_lengkap ?? ($u->name ?? $nimVal))));
            if (trim($namaVal) === '' || strtolower($namaVal) === 'null') {
                $namaVal = $u->name ?? $nimVal;
            }

            $prodiVal = (string) ($r->prodi ?? ($r->jurusan ?? ($r->program_studi ?? '')));
            $idProdiVal = (string) ($r->id_prodi ?? ($r->prodi_id ?? ''));
            if ((trim($prodiVal) === '' || strtolower($prodiVal) === 'null') && $idProdiVal !== '') {
                $prodiVal = $prodiMap[$idProdiVal] ?? '';
            }
            if (trim($prodiVal) === '' || strtolower($prodiVal) === 'null') {
                $prodiVal = 'Teknik Informatika';
            }

            $angkatanVal = (string) ($r->angkatan ?? date('Y'));
            $semVal = (string) ($r->semester ?? '1');

            if ($q !== '' && stripos($namaVal . ' ' . $nimVal . ' ' . $prodiVal . ' ' . $angkatanVal, $q) === false) {
                continue;
            }

            $result[] = [
                'id'       => (string) (($pk !== '' && isset($r->$pk)) ? $r->$pk : $nimVal),
                'nim'      => $nimVal,
                'nama'     => $namaVal,
                'email'    => (string) ($r->email ?? ($u->email ?? '')),
                'prodi'    => $prodiVal,
                'id_prodi' => $idProdiVal,
                'semester' => $semVal,
                'angkatan' => $angkatanVal,
                'no_hp'    => (string) ($r->no_hp ?? ($r->telepon ?? ($u->no_hp ?? ''))),
            ];
        }
        return response()->json(['status' => true, 'data' => $result]);
    }

    public function storeMahasiswa(Request $request)
    {
        try {
            $tbl = $this->mahasiswaTable() ?? 'mahasiswas';
            $nim = trim((string) $request->input('nim', ''));
            $nama = trim((string) $request->input('nama', ''));
            $email = trim((string) $request->input('email', ''));
            $prodi = trim((string) $request->input('prodi', 'Teknik Informatika'));
            $semesterInt = $this->sanitizeInt($request->input('semester', 1), 1);
            $angkatanInt = $this->sanitizeInt($request->input('angkatan', date('Y')), (int) date('Y'));
            $noHp = trim((string) $request->input('no_hp', ''));
            $password = (string) $request->input('password', '');

            if ($nim === '' || $nama === '') {
                return response()->json(['status' => false, 'message' => 'NIM dan Nama Mahasiswa wajib diisi.'], 422);
            }

            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'nim') && DB::table($tbl)->where('nim', $nim)->exists()) {
                return response()->json(['status' => false, 'message' => "NIM {$nim} sudah terdaftar."], 422);
            }

            $emailFinal = $email !== '' ? $email : "{$nim}@ucs.ac.id";
            $passFinal = $password !== '' ? $password : $nim;
            $userId = null;

            if (Schema::hasTable('users')) {
                $existingUser = DB::table('users')->where('username', $nim)->orWhere('email', $emailFinal)->first();
                if ($existingUser) {
                    $userId = $existingUser->id;
                    DB::table('users')->where('id', $userId)->update($this->filterExistingCols('users', [
                        'name'       => $nama,
                        'role'       => 'mahasiswa',
                        'updated_at' => now(),
                    ]));
                } else {
                    $uData = $this->filterExistingCols('users', [
                        'name'       => $nama,
                        'username'   => $nim,
                        'email'      => $emailFinal,
                        'password'   => Hash::make($passFinal),
                        'role'       => 'mahasiswa',
                        'no_hp'      => $noHp !== '' ? $noHp : null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $uData = $this->fillRequiredDefaults('users', $uData);
                    $userId = DB::table('users')->insertGetId($uData);
                }
            }

            $idProdi = (Schema::hasColumn($tbl, 'id_prodi') || Schema::hasColumn($tbl, 'prodi_id'))
                ? $this->resolveProdiId($prodi)
                : null;

            if (Schema::hasTable($tbl)) {
                $mRaw = [
                    'nim'            => $nim,
                    'nama'           => $nama,
                    'nama_mahasiswa' => $nama,
                    'nama_lengkap'   => $nama,
                    'email'          => $emailFinal,
                    'prodi'          => $prodi,
                    'jurusan'        => $prodi,
                    'program_studi'  => $prodi,
                    'semester'       => $semesterInt,
                    'angkatan'       => $angkatanInt,
                    'no_hp'          => $noHp !== '' ? $noHp : null,
                    'telepon'        => $noHp !== '' ? $noHp : null,
                    'id_user'        => $userId,
                    'user_id'        => $userId,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ];
                if ($idProdi !== null) {
                    $mRaw['id_prodi'] = $idProdi;
                    $mRaw['prodi_id'] = $idProdi;
                }
                $mData = $this->filterExistingCols($tbl, $mRaw);
                $mData = $this->fillRequiredDefaults($tbl, $mData);
                DB::table($tbl)->insert($mData);
            }

            return response()->json([
                'status'  => true,
                'message' => "Mahasiswa {$nama} ({$nim}) berhasil ditambahkan!",
            ]);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => 'Gagal menambah mahasiswa: ' . $e->getMessage()], 500);
        }
    }

    public function updateMahasiswa(Request $request)
    {
        try {
            $tbl = $this->mahasiswaTable() ?? 'mahasiswas';
            $id = (string) $request->input('id', '');
            $oldNim = trim((string) $request->input('old_nim', ''));
            $nim = trim((string) $request->input('nim', ''));
            $nama = trim((string) $request->input('nama', ''));
            $email = trim((string) $request->input('email', ''));
            $prodi = trim((string) $request->input('prodi', ''));
            $semesterInt = $this->sanitizeInt($request->input('semester', 1), 1);
            $angkatanInt = $this->sanitizeInt($request->input('angkatan', date('Y')), (int) date('Y'));
            $noHp = trim((string) $request->input('no_hp', ''));
            $password = (string) $request->input('password', '');

            if ($nim === '' || $nama === '') {
                return response()->json(['status' => false, 'message' => 'NIM dan Nama wajib diisi.'], 422);
            }

            $pk = $this->getPrimaryKeyCol($tbl, ['id_mahasiswa', 'id', 'nim']);
            $mhsRow = null;
            if ($id !== '' && $pk !== '' && Schema::hasColumn($tbl, $pk)) {
                $mhsRow = DB::table($tbl)->where($pk, $id)->first();
            }
            if (!$mhsRow && Schema::hasColumn($tbl, 'nim')) {
                $mhsRow = DB::table($tbl)->where('nim', $oldNim !== '' ? $oldNim : $nim)->first();
            }

            if (!$mhsRow) {
                return response()->json(['status' => false, 'message' => 'Data mahasiswa tidak ditemukan.'], 404);
            }

            $prevNim = (string) ($mhsRow->nim ?? $oldNim);
            $idProdi = ($prodi !== '' && (Schema::hasColumn($tbl, 'id_prodi') || Schema::hasColumn($tbl, 'prodi_id')))
                ? $this->resolveProdiId($prodi)
                : null;

            $mRaw = [
                'nim'            => $nim,
                'nama'           => $nama,
                'nama_mahasiswa' => $nama,
                'nama_lengkap'   => $nama,
                'email'          => $email !== '' ? $email : ($mhsRow->email ?? null),
                'prodi'          => $prodi !== '' ? $prodi : ($mhsRow->prodi ?? null),
                'jurusan'        => $prodi !== '' ? $prodi : ($mhsRow->jurusan ?? null),
                'semester'       => $semesterInt,
                'angkatan'       => $angkatanInt,
                'no_hp'          => $noHp !== '' ? $noHp : null,
                'telepon'        => $noHp !== '' ? $noHp : null,
                'updated_at'     => now(),
            ];
            if ($idProdi !== null) {
                $mRaw['id_prodi'] = $idProdi;
                $mRaw['prodi_id'] = $idProdi;
            }
            DB::table($tbl)->where($pk, $mhsRow->$pk)->update($this->filterExistingCols($tbl, $mRaw));

            if (Schema::hasTable('users')) {
                $uQuery = DB::table('users')->where('username', $prevNim);
                $uidVal = $mhsRow->id_user ?? ($mhsRow->user_id ?? null);
                if (!empty($uidVal)) {
                    $uQuery->orWhere('id', $uidVal);
                }
                $uRow = $uQuery->first();
                if ($uRow) {
                    $uUpd = $this->filterExistingCols('users', [
                        'name'       => $nama,
                        'username'   => $nim,
                        'email'      => $email !== '' ? $email : $uRow->email,
                        'no_hp'      => $noHp !== '' ? $noHp : null,
                        'updated_at' => now(),
                    ]);
                    if ($password !== '') {
                        $uUpd['password'] = Hash::make($password);
                    }
                    DB::table('users')->where('id', $uRow->id)->update($uUpd);
                }
            }

            return response()->json(['status' => true, 'message' => 'Data mahasiswa berhasil diperbarui!']);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function deleteMahasiswa(Request $request)
    {
        try {
            $tbl = $this->mahasiswaTable() ?? 'mahasiswas';
            $id = (string) $request->input('id', '');
            $nim = trim((string) $request->input('nim', ''));
            $pk = $this->getPrimaryKeyCol($tbl, ['id_mahasiswa', 'id', 'nim']);
            $mhsRow = null;
            if ($id !== '' && $pk !== '' && Schema::hasColumn($tbl, $pk)) {
                $mhsRow = DB::table($tbl)->where($pk, $id)->first();
            }
            if (!$mhsRow && $nim !== '' && Schema::hasColumn($tbl, 'nim')) {
                $mhsRow = DB::table($tbl)->where('nim', $nim)->first();
            }

            if ($mhsRow) {
                $targetNim = (string) ($mhsRow->nim ?? $nim);
                $targetUid = $mhsRow->id_user ?? ($mhsRow->user_id ?? null);
                DB::table($tbl)->where($pk, $mhsRow->$pk)->delete();
                if (Schema::hasTable('users')) {
                    if ($targetUid) {
                        DB::table('users')->where('id', $targetUid)->delete();
                    } elseif ($targetNim !== '') {
                        DB::table('users')->where('username', $targetNim)->where('role', 'mahasiswa')->delete();
                    }
                }
            }

            return response()->json(['status' => true, 'message' => 'Data mahasiswa berhasil dihapus!']);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // =========================================================================
    // 2. CRUD DOSEN
    // =========================================================================
    public function listDosen(Request $request)
    {
        $tbl = $this->dosenTable();
        if (!$tbl) {
            return response()->json(['status' => true, 'data' => []]);
        }
        $q = trim((string) $request->query('q', ''));
        $pk = $this->getPrimaryKeyCol($tbl, ['id_dosen', 'id', 'nidn', 'nip']);
        [$usersById, $usersByUsername] = $this->getUsersMap();
        [$prodiMap] = $this->getProdiMaps();

        $rows = $this->fetchAllOrdered($tbl, $pk);
        $result = [];
        foreach ($rows as $r) {
            $nidnVal = (string) ($r->nidn ?? ($r->nip ?? ($r->kode_dosen ?? '')));
            $uidVal = (string) ($r->id_user ?? ($r->user_id ?? ''));
            $u = ($uidVal !== '' && isset($usersById[$uidVal]))
                ? $usersById[$uidVal]
                : ($usersByUsername[$nidnVal] ?? null);

            $namaVal = (string) ($r->nama ?? ($r->nama_dosen ?? ($r->nama_lengkap ?? ($u->name ?? $nidnVal))));
            if (trim($namaVal) === '' || strtolower($namaVal) === 'null') {
                $namaVal = $u->name ?? $nidnVal;
            }

            $prodiVal = (string) ($r->prodi ?? ($r->fakultas ?? ($r->jurusan ?? '')));
            $idProdiVal = (string) ($r->id_prodi ?? ($r->prodi_id ?? ''));
            if ((trim($prodiVal) === '' || strtolower($prodiVal) === 'null') && $idProdiVal !== '') {
                $prodiVal = $prodiMap[$idProdiVal] ?? '';
            }
            if (trim($prodiVal) === '' || strtolower($prodiVal) === 'null') {
                $prodiVal = 'Teknik Informatika';
            }

            if ($q !== '' && stripos($namaVal . ' ' . $nidnVal . ' ' . $prodiVal, $q) === false) {
                continue;
            }

            $result[] = [
                'id'    => (string) (($pk !== '' && isset($r->$pk)) ? $r->$pk : $nidnVal),
                'nidn'  => $nidnVal,
                'nama'  => $namaVal,
                'email' => (string) ($r->email ?? ($u->email ?? '')),
                'prodi' => $prodiVal,
                'no_hp' => (string) ($r->no_hp ?? ($r->telepon ?? ($u->no_hp ?? ''))),
            ];
        }
        return response()->json(['status' => true, 'data' => $result]);
    }

    public function storeDosen(Request $request)
    {
        try {
            $tbl = $this->dosenTable() ?? 'dosens';
            $nidn = trim((string) $request->input('nidn', ''));
            $nama = trim((string) $request->input('nama', ''));
            $email = trim((string) $request->input('email', ''));
            $prodi = trim((string) $request->input('prodi', 'Teknik Informatika'));
            $noHp = trim((string) $request->input('no_hp', ''));
            $password = (string) $request->input('password', '');

            if ($nidn === '' || $nama === '') {
                return response()->json(['status' => false, 'message' => 'NIDN dan Nama Dosen wajib diisi.'], 422);
            }

            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'nidn') && DB::table($tbl)->where('nidn', $nidn)->exists()) {
                return response()->json(['status' => false, 'message' => "NIDN {$nidn} sudah terdaftar."], 422);
            }

            $emailFinal = $email !== '' ? $email : "{$nidn}@ucs.ac.id";
            $passFinal = $password !== '' ? $password : $nidn;
            $userId = null;

            if (Schema::hasTable('users')) {
                $existingUser = DB::table('users')->where('username', $nidn)->orWhere('email', $emailFinal)->first();
                if ($existingUser) {
                    $userId = $existingUser->id;
                    DB::table('users')->where('id', $userId)->update($this->filterExistingCols('users', [
                        'name'       => $nama,
                        'role'       => 'dosen',
                        'updated_at' => now(),
                    ]));
                } else {
                    $uData = $this->filterExistingCols('users', [
                        'name'       => $nama,
                        'username'   => $nidn,
                        'email'      => $emailFinal,
                        'password'   => Hash::make($passFinal),
                        'role'       => 'dosen',
                        'no_hp'      => $noHp !== '' ? $noHp : null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $uData = $this->fillRequiredDefaults('users', $uData);
                    $userId = DB::table('users')->insertGetId($uData);
                }
            }

            $idProdi = (Schema::hasColumn($tbl, 'id_prodi') || Schema::hasColumn($tbl, 'prodi_id'))
                ? $this->resolveProdiId($prodi)
                : null;

            if (Schema::hasTable($tbl)) {
                $dRaw = [
                    'nidn'         => $nidn,
                    'nip'          => $nidn,
                    'kode_dosen'   => $nidn,
                    'nama'         => $nama,
                    'nama_dosen'   => $nama,
                    'nama_lengkap' => $nama,
                    'email'        => $emailFinal,
                    'prodi'        => $prodi,
                    'fakultas'     => $prodi,
                    'no_hp'        => $noHp !== '' ? $noHp : null,
                    'telepon'      => $noHp !== '' ? $noHp : null,
                    'id_user'      => $userId,
                    'user_id'      => $userId,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ];
                if ($idProdi !== null) {
                    $dRaw['id_prodi'] = $idProdi;
                    $dRaw['prodi_id'] = $idProdi;
                }
                $dData = $this->filterExistingCols($tbl, $dRaw);
                $dData = $this->fillRequiredDefaults($tbl, $dData);
                DB::table($tbl)->insert($dData);
            }

            return response()->json([
                'status'  => true,
                'message' => "Dosen {$nama} ({$nidn}) berhasil ditambahkan!",
            ]);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => 'Gagal menambah dosen: ' . $e->getMessage()], 500);
        }
    }

    public function updateDosen(Request $request)
    {
        try {
            $tbl = $this->dosenTable() ?? 'dosens';
            $id = (string) $request->input('id', '');
            $oldNidn = trim((string) $request->input('old_nidn', ''));
            $nidn = trim((string) $request->input('nidn', ''));
            $nama = trim((string) $request->input('nama', ''));
            $email = trim((string) $request->input('email', ''));
            $prodi = trim((string) $request->input('prodi', ''));
            $noHp = trim((string) $request->input('no_hp', ''));
            $password = (string) $request->input('password', '');

            if ($nidn === '' || $nama === '') {
                return response()->json(['status' => false, 'message' => 'NIDN dan Nama Dosen wajib diisi.'], 422);
            }

            $pk = $this->getPrimaryKeyCol($tbl, ['id_dosen', 'id', 'nidn', 'nip']);
            $nidnCol = $this->pickCol($tbl, ['nidn', 'nip', 'kode_dosen'], $pk);
            $dosenRow = null;
            if ($id !== '' && $pk !== '' && Schema::hasColumn($tbl, $pk)) {
                $dosenRow = DB::table($tbl)->where($pk, $id)->first();
            }
            if (!$dosenRow && $nidnCol) {
                $dosenRow = DB::table($tbl)->where($nidnCol, $oldNidn !== '' ? $oldNidn : $nidn)->first();
            }

            if (!$dosenRow) {
                return response()->json(['status' => false, 'message' => 'Data dosen tidak ditemukan.'], 404);
            }

            $prevNidn = (string) ($dosenRow->$nidnCol ?? $oldNidn);
            $dUpd = $this->filterExistingCols($tbl, [
                'nidn'         => $nidn,
                'nip'          => $nidn,
                'nama'         => $nama,
                'nama_dosen'   => $nama,
                'nama_lengkap' => $nama,
                'email'        => $email !== '' ? $email : ($dosenRow->email ?? null),
                'prodi'        => $prodi !== '' ? $prodi : ($dosenRow->prodi ?? null),
                'fakultas'     => $prodi !== '' ? $prodi : ($dosenRow->fakultas ?? null),
                'no_hp'        => $noHp !== '' ? $noHp : null,
                'telepon'      => $noHp !== '' ? $noHp : null,
                'updated_at'   => now(),
            ]);
            DB::table($tbl)->where($pk, $dosenRow->$pk)->update($dUpd);

            if (Schema::hasTable('users')) {
                $uQuery = DB::table('users')->where('username', $prevNidn);
                $uidVal = $dosenRow->id_user ?? ($dosenRow->user_id ?? null);
                if (!empty($uidVal)) {
                    $uQuery->orWhere('id', $uidVal);
                }
                $uRow = $uQuery->first();
                if ($uRow) {
                    $uUpd = $this->filterExistingCols('users', [
                        'name'       => $nama,
                        'username'   => $nidn,
                        'email'      => $email !== '' ? $email : $uRow->email,
                        'no_hp'      => $noHp !== '' ? $noHp : null,
                        'updated_at' => now(),
                    ]);
                    if ($password !== '') {
                        $uUpd['password'] = Hash::make($password);
                    }
                    DB::table('users')->where('id', $uRow->id)->update($uUpd);
                }
            }

            return response()->json(['status' => true, 'message' => 'Data dosen berhasil diperbarui!']);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function deleteDosen(Request $request)
    {
        try {
            $tbl = $this->dosenTable() ?? 'dosens';
            $id = (string) $request->input('id', '');
            $nidn = trim((string) $request->input('nidn', ''));
            $pk = $this->getPrimaryKeyCol($tbl, ['id_dosen', 'id', 'nidn', 'nip']);
            $nidnCol = $this->pickCol($tbl, ['nidn', 'nip', 'kode_dosen'], $pk);
            $dosenRow = null;
            if ($id !== '' && $pk !== '' && Schema::hasColumn($tbl, $pk)) {
                $dosenRow = DB::table($tbl)->where($pk, $id)->first();
            }
            if (!$dosenRow && $nidn !== '' && $nidnCol) {
                $dosenRow = DB::table($tbl)->where($nidnCol, $nidn)->first();
            }

            if ($dosenRow) {
                $targetNidn = (string) ($dosenRow->$nidnCol ?? $nidn);
                $targetUid = $dosenRow->id_user ?? ($dosenRow->user_id ?? null);
                DB::table($tbl)->where($pk, $dosenRow->$pk)->delete();
                if (Schema::hasTable('users')) {
                    if ($targetUid) {
                        DB::table('users')->where('id', $targetUid)->delete();
                    } elseif ($targetNidn !== '') {
                        DB::table('users')->where('username', $targetNidn)->where('role', 'dosen')->delete();
                    }
                }
            }

            return response()->json(['status' => true, 'message' => 'Data dosen berhasil dihapus!']);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // =========================================================================
    // 3. CRUD MATA KULIAH
    // =========================================================================
    private function getDosenLookupMaps(): array
    {
        $byId = [];
        $byNidn = [];
        $tbl = $this->dosenTable();
        if ($tbl) {
            [$usersById, $usersByUsername] = $this->getUsersMap();
            $dPk = $this->getPrimaryKeyCol($tbl, ['id_dosen', 'id', 'nidn', 'nip']);
            foreach (DB::table($tbl)->get() as $d) {
                $nidn = (string) ($d->nidn ?? ($d->nip ?? ($d->kode_dosen ?? '')));
                $did = (string) (($dPk !== '' && isset($d->$dPk)) ? $d->$dPk : $nidn);
                $uidVal = (string) ($d->id_user ?? ($d->user_id ?? ''));
                $u = ($uidVal !== '' && isset($usersById[$uidVal]))
                    ? $usersById[$uidVal]
                    : ($usersByUsername[$nidn] ?? null);
                $nama = (string) ($d->nama ?? ($d->nama_dosen ?? ($d->nama_lengkap ?? ($u->name ?? $nidn))));
                $entry = ['id' => $did, 'nidn' => $nidn, 'nama' => $nama];
                if ($did !== '') {
                    $byId[$did] = $entry;
                }
                if ($nidn !== '') {
                    $byNidn[$nidn] = $entry;
                }
            }
        }
        return [$byId, $byNidn];
    }

    public function listMataKuliah(Request $request)
    {
        $tbl = $this->mkTable();
        if (!$tbl) {
            return response()->json(['status' => true, 'data' => []]);
        }
        $q = trim((string) $request->query('q', ''));
        $pk = $this->getPrimaryKeyCol($tbl, ['id_mk', 'id_matakuliah', 'id_matkul', 'id', 'kode_mk', 'kode_matkul']);
        $kodeCol = $this->pickCol($tbl, ['kode_mk', 'kode_matkul', 'kode_matakuliah', 'kode'], $pk);
        $namaCol = $this->pickCol($tbl, ['nama_mk', 'nama_matkul', 'nama_matakuliah', 'nama', 'matakuliah'], $kodeCol);
        [$dosenById, $dosenByNidn] = $this->getDosenLookupMaps();

        $rows = $this->fetchAllOrdered($tbl, $kodeCol ?: $pk);
        $result = [];
        foreach ($rows as $r) {
            $kode = (string) ($r->$kodeCol ?? ($r->$pk ?? ''));
            $nama = (string) ($r->$namaCol ?? $kode);
            $nidn = (string) ($r->nidn ?? ($r->nip ?? ($r->kode_dosen ?? '')));
            $idDosen = (string) ($r->id_dosen ?? ($r->dosen_id ?? ''));

            $dInfo = ($idDosen !== '' && isset($dosenById[$idDosen]))
                ? $dosenById[$idDosen]
                : ($dosenByNidn[$nidn] ?? null);

            $namaDosen = $dInfo['nama'] ?? '-';
            $resolvedNidn = $dInfo['nidn'] ?? $nidn;
            $resolvedIdDosen = $dInfo['id'] ?? $idDosen;

            if ($q !== '' && stripos($kode . ' ' . $nama . ' ' . $resolvedNidn . ' ' . $namaDosen, $q) === false) {
                continue;
            }
            $result[] = [
                'id'         => (string) (($pk !== '' && isset($r->$pk)) ? $r->$pk : $kode),
                'kode_mk'    => $kode,
                'nama_mk'    => $nama,
                'sks'        => (string) ($r->sks ?? '3'),
                'semester'   => (string) ($r->semester ?? '1'),
                'nidn'       => $resolvedNidn,
                'id_dosen'   => $resolvedIdDosen,
                'nama_dosen' => $namaDosen,
            ];
        }
        return response()->json(['status' => true, 'data' => $result]);
    }

    public function storeMataKuliah(Request $request)
    {
        try {
            $tbl = $this->mkTable() ?? 'mata_kuliahs';
            $kodeMk = strtoupper(trim((string) $request->input('kode_mk', '')));
            $namaMk = trim((string) $request->input('nama_mk', ''));
            $sks = $this->sanitizeInt($request->input('sks', 3), 3);
            $semester = $this->sanitizeInt($request->input('semester', 1), 1);
            $nidn = trim((string) $request->input('nidn', ''));
            $idDosenIn = trim((string) $request->input('id_dosen', ''));

            if ($kodeMk === '' || $namaMk === '') {
                return response()->json(['status' => false, 'message' => 'Kode MK dan Nama Mata Kuliah wajib diisi.'], 422);
            }

            $kodeCol = $this->pickCol($tbl, ['kode_mk', 'kode_matkul', 'kode_matakuliah', 'kode']);
            if ($kodeCol && DB::table($tbl)->where($kodeCol, $kodeMk)->exists()) {
                return response()->json(['status' => false, 'message' => "Kode MK {$kodeMk} sudah ada."], 422);
            }

            $idDosen = null;
            $dTbl = $this->dosenTable();
            if ($dTbl) {
                $dPk = $this->getPrimaryKeyCol($dTbl, ['id_dosen', 'id', 'nidn', 'nip']);
                $dRow = null;
                if ($idDosenIn !== '' && $dPk !== '') {
                    $dRow = DB::table($dTbl)->where($dPk, $idDosenIn)->first();
                }
                if (!$dRow && $nidn !== '') {
                    if (Schema::hasColumn($dTbl, 'nidn')) {
                        $dRow = DB::table($dTbl)->where('nidn', $nidn)->first();
                    } elseif ($dPk !== '') {
                        $dRow = DB::table($dTbl)->where($dPk, $nidn)->first();
                    }
                }
                if ($dRow) {
                    $idDosen = $dRow->$dPk;
                    if (!empty($dRow->nidn)) {
                        $nidn = (string) $dRow->nidn;
                    }
                }
            }

            $mkRaw = [
                'kode_mk'         => $kodeMk,
                'kode_matkul'     => $kodeMk,
                'kode_matakuliah' => $kodeMk,
                'kode'            => $kodeMk,
                'nama_mk'         => $namaMk,
                'nama_matkul'     => $namaMk,
                'nama_matakuliah' => $namaMk,
                'nama'            => $namaMk,
                'matakuliah'      => $namaMk,
                'sks'             => $sks,
                'semester'        => $semester,
                'nidn'            => $nidn !== '' ? $nidn : null,
                'id_dosen'        => $idDosen,
                'dosen_id'        => $idDosen,
                'created_at'      => now(),
                'updated_at'      => now(),
            ];
            $mkData = $this->filterExistingCols($tbl, $mkRaw);
            $mkData = $this->fillRequiredDefaults($tbl, $mkData);
            DB::table($tbl)->insert($mkData);

            return response()->json(['status' => true, 'message' => "Mata kuliah {$namaMk} berhasil ditambahkan!"]);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function updateMataKuliah(Request $request)
    {
        try {
            $tbl = $this->mkTable() ?? 'mata_kuliahs';
            $id = (string) $request->input('id', '');
            $oldKode = trim((string) $request->input('old_kode_mk', ''));
            $kodeMk = strtoupper(trim((string) $request->input('kode_mk', '')));
            $namaMk = trim((string) $request->input('nama_mk', ''));
            $sks = $this->sanitizeInt($request->input('sks', 3), 3);
            $semester = $this->sanitizeInt($request->input('semester', 1), 1);
            $nidn = trim((string) $request->input('nidn', ''));

            if ($kodeMk === '' || $namaMk === '') {
                return response()->json(['status' => false, 'message' => 'Kode MK dan Nama Mata Kuliah wajib diisi.'], 422);
            }

            $pk = $this->getPrimaryKeyCol($tbl, ['id_mk', 'id_matakuliah', 'id_matkul', 'id', 'kode_mk', 'kode_matkul']);
            $kodeCol = $this->pickCol($tbl, ['kode_mk', 'kode_matkul', 'kode_matakuliah', 'kode'], $pk);
            $mkRow = null;
            if ($id !== '' && $pk !== '') {
                $mkRow = DB::table($tbl)->where($pk, $id)->first();
            }
            if (!$mkRow && $kodeCol) {
                $mkRow = DB::table($tbl)->where($kodeCol, $oldKode !== '' ? $oldKode : $kodeMk)->first();
            }
            if (!$mkRow) {
                return response()->json(['status' => false, 'message' => 'Mata kuliah tidak ditemukan.'], 404);
            }

            $idDosen = null;
            $dTbl = $this->dosenTable();
            if ($nidn !== '' && $dTbl) {
                $dPk = $this->getPrimaryKeyCol($dTbl, ['id_dosen', 'id', 'nidn', 'nip']);
                $dRow = Schema::hasColumn($dTbl, 'nidn')
                    ? DB::table($dTbl)->where('nidn', $nidn)->first()
                    : ($dPk !== '' ? DB::table($dTbl)->where($dPk, $nidn)->first() : null);
                if ($dRow) {
                    $idDosen = $dRow->$dPk;
                }
            }

            $mkUpd = $this->filterExistingCols($tbl, [
                'kode_mk'         => $kodeMk,
                'kode_matkul'     => $kodeMk,
                'kode_matakuliah' => $kodeMk,
                'kode'            => $kodeMk,
                'nama_mk'         => $namaMk,
                'nama_matkul'     => $namaMk,
                'nama_matakuliah' => $namaMk,
                'nama'            => $namaMk,
                'matakuliah'      => $namaMk,
                'sks'             => $sks,
                'semester'        => $semester,
                'nidn'            => $nidn !== '' ? $nidn : null,
                'id_dosen'        => $idDosen,
                'dosen_id'        => $idDosen,
                'updated_at'      => now(),
            ]);
            DB::table($tbl)->where($pk, $mkRow->$pk)->update($mkUpd);

            return response()->json(['status' => true, 'message' => 'Mata kuliah berhasil diperbarui!']);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function deleteMataKuliah(Request $request)
    {
        try {
            $tbl = $this->mkTable() ?? 'mata_kuliahs';
            $id = (string) $request->input('id', '');
            $kodeMk = trim((string) $request->input('kode_mk', ''));
            $pk = $this->getPrimaryKeyCol($tbl, ['id_mk', 'id_matakuliah', 'id_matkul', 'id', 'kode_mk', 'kode_matkul']);
            $kodeCol = $this->pickCol($tbl, ['kode_mk', 'kode_matkul', 'kode_matakuliah', 'kode'], $pk);
            if ($id !== '' && $pk !== '') {
                DB::table($tbl)->where($pk, $id)->delete();
            } elseif ($kodeMk !== '' && $kodeCol) {
                DB::table($tbl)->where($kodeCol, $kodeMk)->delete();
            }

            return response()->json(['status' => true, 'message' => 'Mata kuliah berhasil dihapus!']);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // =========================================================================
    // 4. CRUD JADWAL PERKULIAHAN
    // =========================================================================
    public function listJadwal(Request $request)
    {
        $tbl = $this->jadwalTable();
        if (!$tbl) {
            return response()->json(['status' => true, 'data' => []]);
        }
        $q = trim((string) $request->query('q', ''));
        $pk = $this->getPrimaryKeyCol($tbl, ['id_jadwal', 'id']);

        $mkByKode = [];
        $mkById = [];
        $mkTbl = $this->mkTable();
        if ($mkTbl) {
            $mkPk = $this->getPrimaryKeyCol($mkTbl, ['id_mk', 'id_matakuliah', 'id_matkul', 'id', 'kode_mk', 'kode_matkul']);
            $mkKodeCol = $this->pickCol($mkTbl, ['kode_mk', 'kode_matkul', 'kode_matakuliah', 'kode'], $mkPk);
            $mkNameCol = $this->pickCol($mkTbl, ['nama_mk', 'nama_matkul', 'nama_matakuliah', 'nama', 'matakuliah'], $mkKodeCol);
            foreach (DB::table($mkTbl)->get() as $m) {
                $entry = [
                    'id'       => (string) ($m->$mkPk ?? ''),
                    'kode_mk'  => (string) ($m->$mkKodeCol ?? ($m->$mkPk ?? '')),
                    'nama_mk'  => (string) ($m->$mkNameCol ?? ($m->$mkKodeCol ?? '-')),
                    'nidn'     => (string) ($m->nidn ?? ''),
                    'id_dosen' => (string) ($m->id_dosen ?? ($m->dosen_id ?? '')),
                ];
                if ($entry['kode_mk'] !== '') {
                    $mkByKode[$entry['kode_mk']] = $entry;
                }
                if ($entry['id'] !== '') {
                    $mkById[$entry['id']] = $entry;
                }
            }
        }

        [$dosenById, $dosenByNidn] = $this->getDosenLookupMaps();

        $rows = $this->fetchAllOrdered($tbl, $pk);
        $result = [];
        foreach ($rows as $idx => $r) {
            $rawKode = (string) ($r->kode_mk ?? ($r->kode_matkul ?? ''));
            $rawMkId = (string) ($r->id_mk ?? ($r->mata_kuliah_id ?? ($r->matakuliah_id ?? ($r->id_matkul ?? ''))));

            $mkInfo = ($rawMkId !== '' && isset($mkById[$rawMkId]))
                ? $mkById[$rawMkId]
                : ($mkByKode[$rawKode] ?? null);

            $kode = $mkInfo['kode_mk'] ?? ($rawKode !== '' ? $rawKode : $rawMkId);
            $namaMk = $mkInfo['nama_mk'] ?? ($kode !== '' ? $kode : 'Mata Kuliah');

            $rawNidn = (string) ($r->nidn ?? ($mkInfo['nidn'] ?? ''));
            $rawDosenId = (string) ($r->id_dosen ?? ($r->dosen_id ?? ($mkInfo['id_dosen'] ?? '')));

            $dInfo = ($rawDosenId !== '' && isset($dosenById[$rawDosenId]))
                ? $dosenById[$rawDosenId]
                : ($dosenByNidn[$rawNidn] ?? null);

            $nidn = $dInfo['nidn'] ?? $rawNidn;
            $namaDosen = $dInfo['nama'] ?? '-';

            $hari = (string) ($r->hari ?? '-');
            $jamMulai = substr((string) ($r->jam_mulai ?? ($r->waktu_mulai ?? ($r->mulai ?? '08:00'))), 0, 5);
            $jamSelesai = substr((string) ($r->jam_selesai ?? ($r->waktu_selesai ?? ($r->selesai ?? '10:00'))), 0, 5);
            $ruangan = (string) ($r->ruangan ?? ($r->ruang ?? ($r->lokasi ?? ($r->kelas ?? '-'))));
            $kelas = (string) ($r->kelas ?? ($r->golongan ?? 'A'));

            if ($q !== '' && stripos($kode . ' ' . $namaMk . ' ' . $namaDosen . ' ' . $hari . ' ' . $ruangan, $q) === false) {
                continue;
            }
            $result[] = [
                'id'          => (string) (($pk !== '' && isset($r->$pk)) ? $r->$pk : ($idx + 1)),
                'kode_mk'     => $kode,
                'id_mk'       => $mkInfo['id'] ?? $rawMkId,
                'nama_mk'     => $namaMk,
                'nidn'        => $nidn,
                'id_dosen'    => $dInfo['id'] ?? $rawDosenId,
                'nama_dosen'  => $namaDosen,
                'hari'        => $hari,
                'jam_mulai'   => $jamMulai,
                'jam_selesai' => $jamSelesai,
                'ruangan'     => $ruangan,
                'kelas'       => $kelas,
            ];
        }
        return response()->json(['status' => true, 'data' => $result]);
    }

    public function storeJadwal(Request $request)
    {
        try {
            $tbl = $this->jadwalTable();
            if (!$tbl) {
                return response()->json(['status' => false, 'message' => 'Tabel jadwal tidak ditemukan di database.'], 500);
            }

            $kodeMk = trim((string) $request->input('kode_mk', ''));
            $idMkIn = trim((string) $request->input('id_mk', ''));
            $nidn = trim((string) $request->input('nidn', ''));
            $idDosenIn = trim((string) $request->input('id_dosen', ''));
            $hari = trim((string) $request->input('hari', 'Senin'));
            $jamMulai = trim((string) $request->input('jam_mulai', '08:00'));
            $jamSelesai = trim((string) $request->input('jam_selesai', '10:00'));
            $ruangan = trim((string) $request->input('ruangan', 'Ruang R.201'));
            $kelas = trim((string) $request->input('kelas', 'A'));

            if ($kodeMk === '' && $idMkIn === '') {
                return response()->json(['status' => false, 'message' => 'Mata Kuliah wajib dipilih.'], 422);
            }

            $idMk = null;
            $mkTbl = $this->mkTable();
            if ($mkTbl) {
                $mkPk = $this->getPrimaryKeyCol($mkTbl, ['id_mk', 'id_matakuliah', 'id_matkul', 'id', 'kode_mk', 'kode_matkul']);
                $mkKodeCol = $this->pickCol($mkTbl, ['kode_mk', 'kode_matkul', 'kode_matakuliah', 'kode'], $mkPk);
                $mkRow = ($idMkIn !== '' && $mkPk !== '')
                    ? DB::table($mkTbl)->where($mkPk, $idMkIn)->first()
                    : ($mkKodeCol ? DB::table($mkTbl)->where($mkKodeCol, $kodeMk)->first() : null);
                if ($mkRow) {
                    $idMk = $mkRow->$mkPk;
                    if (!empty($mkRow->$mkKodeCol)) {
                        $kodeMk = (string) $mkRow->$mkKodeCol;
                    }
                    if ($nidn === '' && !empty($mkRow->nidn)) {
                        $nidn = (string) $mkRow->nidn;
                    }
                    if ($idDosenIn === '' && (!empty($mkRow->id_dosen) || !empty($mkRow->dosen_id))) {
                        $idDosenIn = (string) ($mkRow->id_dosen ?? $mkRow->dosen_id);
                    }
                }
            }

            $idDosen = null;
            $dTbl = $this->dosenTable();
            if ($dTbl) {
                $dPk = $this->getPrimaryKeyCol($dTbl, ['id_dosen', 'id', 'nidn', 'nip']);
                $dRow = null;
                if ($idDosenIn !== '' && $dPk !== '') {
                    $dRow = DB::table($dTbl)->where($dPk, $idDosenIn)->first();
                }
                if (!$dRow && $nidn !== '') {
                    $dRow = Schema::hasColumn($dTbl, 'nidn')
                        ? DB::table($dTbl)->where('nidn', $nidn)->first()
                        : ($dPk !== '' ? DB::table($dTbl)->where($dPk, $nidn)->first() : null);
                }
                if ($dRow) {
                    $idDosen = $dRow->$dPk;
                    if (!empty($dRow->nidn)) {
                        $nidn = (string) $dRow->nidn;
                    }
                }
            }

            $jmFull = strlen($jamMulai) === 5 ? "{$jamMulai}:00" : $jamMulai;
            $jsFull = strlen($jamSelesai) === 5 ? "{$jamSelesai}:00" : $jamSelesai;

            $jRaw = [
                'kode_mk'        => $kodeMk,
                'kode_matkul'    => $kodeMk,
                'id_mk'          => $idMk,
                'mata_kuliah_id' => $idMk,
                'matakuliah_id'  => $idMk,
                'id_matkul'      => $idMk,
                'nidn'           => $nidn !== '' ? $nidn : null,
                'id_dosen'       => $idDosen,
                'dosen_id'       => $idDosen,
                'hari'           => $hari,
                'jam_mulai'      => $jmFull,
                'waktu_mulai'    => $jmFull,
                'mulai'          => $jmFull,
                'jam_selesai'    => $jsFull,
                'waktu_selesai'  => $jsFull,
                'selesai'        => $jsFull,
                'ruangan'        => $ruangan,
                'ruang'          => $ruangan,
                'lokasi'         => $ruangan,
                'kelas'          => $kelas,
                'golongan'       => $kelas,
                'created_at'     => now(),
                'updated_at'     => now(),
            ];
            $jData = $this->filterExistingCols($tbl, $jRaw);
            $jData = $this->fillRequiredDefaults($tbl, $jData);
            DB::table($tbl)->insert($jData);

            return response()->json(['status' => true, 'message' => 'Jadwal perkuliahan berhasil ditambahkan!']);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function updateJadwal(Request $request)
    {
        try {
            $tbl = $this->jadwalTable();
            if (!$tbl) {
                return response()->json(['status' => false, 'message' => 'Tabel jadwal tidak ditemukan.'], 500);
            }
            $id = $request->input('id');
            $pk = $this->getPrimaryKeyCol($tbl, ['id_jadwal', 'id']);
            $kodeMk = trim((string) $request->input('kode_mk', ''));
            $nidn = trim((string) $request->input('nidn', ''));
            $hari = trim((string) $request->input('hari', 'Senin'));
            $jamMulai = trim((string) $request->input('jam_mulai', '08:00'));
            $jamSelesai = trim((string) $request->input('jam_selesai', '10:00'));
            $ruangan = trim((string) $request->input('ruangan', ''));
            $kelas = trim((string) $request->input('kelas', 'A'));

            $idMk = null;
            $mkTbl = $this->mkTable();
            if ($kodeMk !== '' && $mkTbl) {
                $mkPk = $this->getPrimaryKeyCol($mkTbl, ['id_mk', 'id_matakuliah', 'id_matkul', 'id', 'kode_mk', 'kode_matkul']);
                $mkKodeCol = $this->pickCol($mkTbl, ['kode_mk', 'kode_matkul', 'kode_matakuliah', 'kode'], $mkPk);
                $mkRow = $mkKodeCol ? DB::table($mkTbl)->where($mkKodeCol, $kodeMk)->first() : null;
                if ($mkRow) {
                    $idMk = $mkRow->$mkPk;
                }
            }

            $idDosen = null;
            $dTbl = $this->dosenTable();
            if ($nidn !== '' && $dTbl) {
                $dPk = $this->getPrimaryKeyCol($dTbl, ['id_dosen', 'id', 'nidn', 'nip']);
                $dRow = Schema::hasColumn($dTbl, 'nidn')
                    ? DB::table($dTbl)->where('nidn', $nidn)->first()
                    : ($dPk !== '' ? DB::table($dTbl)->where($dPk, $nidn)->first() : null);
                if ($dRow) {
                    $idDosen = $dRow->$dPk;
                }
            }

            $jmFull = strlen($jamMulai) === 5 ? "{$jamMulai}:00" : $jamMulai;
            $jsFull = strlen($jamSelesai) === 5 ? "{$jamSelesai}:00" : $jamSelesai;

            $jUpd = $this->filterExistingCols($tbl, [
                'kode_mk'        => $kodeMk,
                'kode_matkul'    => $kodeMk,
                'id_mk'          => $idMk,
                'mata_kuliah_id' => $idMk,
                'matakuliah_id'  => $idMk,
                'id_matkul'      => $idMk,
                'nidn'           => $nidn !== '' ? $nidn : null,
                'id_dosen'       => $idDosen,
                'dosen_id'       => $idDosen,
                'hari'           => $hari,
                'jam_mulai'      => $jmFull,
                'waktu_mulai'    => $jmFull,
                'jam_selesai'    => $jsFull,
                'waktu_selesai'  => $jsFull,
                'ruangan'        => $ruangan,
                'ruang'          => $ruangan,
                'kelas'          => $kelas,
                'updated_at'     => now(),
            ]);
            if ($pk !== '') {
                DB::table($tbl)->where($pk, $id)->update($jUpd);
            }

            return response()->json(['status' => true, 'message' => 'Jadwal perkuliahan berhasil diperbarui!']);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function deleteJadwal(Request $request)
    {
        try {
            $tbl = $this->jadwalTable();
            if ($tbl) {
                $pk = $this->getPrimaryKeyCol($tbl, ['id_jadwal', 'id']);
                if ($pk !== '') {
                    DB::table($tbl)->where($pk, $request->input('id'))->delete();
                }
            }
            return response()->json(['status' => true, 'message' => 'Jadwal perkuliahan berhasil dihapus!']);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // =========================================================================
    // 5. CRUD USERS & RESET PASSWORD
    // =========================================================================
    public function listUsers(Request $request)
    {
        if (!Schema::hasTable('users')) {
            return response()->json(['status' => true, 'data' => []]);
        }
        $q = trim((string) $request->query('q', ''));
        $roleFilter = strtolower(trim((string) $request->query('role', '')));

        $rows = DB::table('users')->orderBy('role')->orderBy('name')->get();
        $result = [];
        foreach ($rows as $u) {
            $name = (string) ($u->name ?? '-');
            $uname = (string) ($u->username ?? '');
            $email = (string) ($u->email ?? '');
            $role = strtolower((string) ($u->role ?? 'mahasiswa'));
            if ($roleFilter !== '' && $roleFilter !== 'semua' && $role !== $roleFilter) {
                continue;
            }
            if ($q !== '' && stripos($name . ' ' . $uname . ' ' . $email . ' ' . $role, $q) === false) {
                continue;
            }
            $result[] = [
                'id'       => (string) $u->id,
                'name'     => $name,
                'username' => $uname,
                'email'    => $email,
                'role'     => $role,
                'no_hp'    => (string) ($u->no_hp ?? ''),
            ];
        }
        return response()->json(['status' => true, 'data' => $result]);
    }

    public function storeUser(Request $request)
    {
        try {
            $name = trim((string) $request->input('name', ''));
            $username = trim((string) $request->input('username', ''));
            $email = trim((string) $request->input('email', ''));
            $role = strtolower(trim((string) $request->input('role', 'admin')));
            $noHp = trim((string) $request->input('no_hp', ''));
            $password = (string) $request->input('password', '');

            if ($name === '' || $username === '' || $password === '') {
                return response()->json(['status' => false, 'message' => 'Nama, Username/NIM/NIDN, dan Password wajib diisi.'], 422);
            }

            $emailFinal = $email !== '' ? $email : "{$username}@ucs.ac.id";
            if (DB::table('users')->where('username', $username)->orWhere('email', $emailFinal)->exists()) {
                return response()->json(['status' => false, 'message' => 'Username atau Email sudah terdaftar.'], 422);
            }

            $uData = $this->filterExistingCols('users', [
                'name'       => $name,
                'username'   => $username,
                'email'      => $emailFinal,
                'role'       => $role,
                'no_hp'      => $noHp !== '' ? $noHp : null,
                'password'   => Hash::make($password),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $uData = $this->fillRequiredDefaults('users', $uData);
            $newUserId = DB::table('users')->insertGetId($uData);

            $mTbl = $this->mahasiswaTable();
            $dTbl = $this->dosenTable();

            if ($role === 'mahasiswa' && $mTbl && !DB::table($mTbl)->where('nim', $username)->exists()) {
                $mRaw = [
                    'nim'      => $username,
                    'nama'     => $name,
                    'email'    => $emailFinal,
                    'prodi'    => 'Teknik Informatika',
                    'semester' => 1,
                    'angkatan' => (int) date('Y'),
                    'id_user'  => $newUserId,
                ];
                if (Schema::hasColumn($mTbl, 'id_prodi')) {
                    $mRaw['id_prodi'] = $this->resolveProdiId('Teknik Informatika');
                }
                DB::table($mTbl)->insert($this->fillRequiredDefaults($mTbl, $this->filterExistingCols($mTbl, $mRaw)));
            } elseif ($role === 'dosen' && $dTbl && !DB::table($dTbl)->where('nidn', $username)->exists()) {
                $dRaw = [
                    'nidn'    => $username,
                    'nama'    => $name,
                    'email'   => $emailFinal,
                    'prodi'   => 'Teknik Informatika',
                    'id_user' => $newUserId,
                ];
                if (Schema::hasColumn($dTbl, 'id_prodi')) {
                    $dRaw['id_prodi'] = $this->resolveProdiId('Teknik Informatika');
                }
                DB::table($dTbl)->insert($this->fillRequiredDefaults($dTbl, $this->filterExistingCols($dTbl, $dRaw)));
            }

            return response()->json(['status' => true, 'message' => "Akun {$name} ({$role}) berhasil dibuat!"]);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function updateUser(Request $request)
    {
        try {
            $id = $request->input('id');
            $name = trim((string) $request->input('name', ''));
            $username = trim((string) $request->input('username', ''));
            $email = trim((string) $request->input('email', ''));
            $role = strtolower(trim((string) $request->input('role', '')));
            $noHp = trim((string) $request->input('no_hp', ''));
            $password = (string) $request->input('password', '');

            $uUpd = $this->filterExistingCols('users', [
                'name'       => $name,
                'username'   => $username,
                'email'      => $email,
                'no_hp'      => $noHp !== '' ? $noHp : null,
                'updated_at' => now(),
            ]);
            if ($role !== '') {
                $uUpd['role'] = $role;
            }
            if ($password !== '') {
                $uUpd['password'] = Hash::make($password);
            }
            DB::table('users')->where('id', $id)->update($uUpd);

            return response()->json(['status' => true, 'message' => 'Data user berhasil diperbarui!']);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function deleteUser(Request $request)
    {
        try {
            $id = $request->input('id');
            DB::table('users')->where('id', $id)->delete();
            return response()->json(['status' => true, 'message' => 'Akun user berhasil dihapus!']);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    // =========================================================================
    // 6. MONITORING PRESENSI & PERSETUJUAN IZIN
    // =========================================================================
    public function listPresensi(Request $request)
    {
        $tbl = $this->presensiTable();
        if (!$tbl) {
            return response()->json(['status' => true, 'data' => []]);
        }
        $q = trim((string) $request->query('q', ''));
        $statusFilter = strtolower(trim((string) $request->query('status', '')));
        $pk = $this->getPrimaryKeyCol($tbl, ['id_presensi', 'id']);

        [$usersById, $usersByUsername] = $this->getUsersMap();
        $mhsByNim = [];
        $mhsById = [];
        $mTbl = $this->mahasiswaTable();
        if ($mTbl) {
            $mPk = $this->getPrimaryKeyCol($mTbl, ['id_mahasiswa', 'id', 'nim']);
            foreach (DB::table($mTbl)->get() as $m) {
                $nim = (string) ($m->nim ?? '');
                $uidVal = (string) ($m->id_user ?? ($m->user_id ?? ''));
                $u = ($uidVal !== '' && isset($usersById[$uidVal]))
                    ? $usersById[$uidVal]
                    : ($usersByUsername[$nim] ?? null);
                $nama = (string) ($m->nama ?? ($m->nama_mahasiswa ?? ($u->name ?? $nim)));
                if ($nim !== '') {
                    $mhsByNim[$nim] = ['nim' => $nim, 'nama' => $nama];
                }
                if ($mPk !== '' && isset($m->$mPk)) {
                    $mhsById[(string) $m->$mPk] = ['nim' => $nim, 'nama' => $nama];
                }
            }
        }

        $mkByKode = [];
        $mkById = [];
        $mkTbl = $this->mkTable();
        if ($mkTbl) {
            $mkPk = $this->getPrimaryKeyCol($mkTbl, ['id_mk', 'id_matakuliah', 'id_matkul', 'id', 'kode_mk', 'kode_matkul']);
            $mkKodeCol = $this->pickCol($mkTbl, ['kode_mk', 'kode_matkul', 'kode_matakuliah', 'kode'], $mkPk);
            $mkNameCol = $this->pickCol($mkTbl, ['nama_mk', 'nama_matkul', 'nama_matakuliah', 'nama', 'matakuliah'], $mkKodeCol);
            foreach (DB::table($mkTbl)->get() as $mk) {
                $k = (string) ($mk->$mkKodeCol ?? '');
                $n = (string) ($mk->$mkNameCol ?? $k);
                if ($k !== '') {
                    $mkByKode[$k] = $n;
                }
                if ($mkPk !== '' && isset($mk->$mkPk)) {
                    $mkById[(string) $mk->$mkPk] = $n;
                }
            }
        }

        $sesiMap = [];
        $sesiTbl = $this->findTable(['sesi_presensis', 'sesi_presensi', 'sesis'], ['sesi'], []);
        if ($sesiTbl) {
            $sPk = $this->getPrimaryKeyCol($sesiTbl, ['id_sesi', 'id']);
            foreach (DB::table($sesiTbl)->get() as $s) {
                if ($sPk !== '' && isset($s->$sPk)) {
                    $sesiMap[(string) $s->$sPk] = $s;
                }
            }
        }

        $rows = $this->fetchAllOrdered($tbl, $pk, 200);
        $result = [];
        foreach ($rows as $idx => $p) {
            $rawNim = (string) ($p->nim ?? '');
            $rawMhsId = (string) ($p->id_mahasiswa ?? ($p->mahasiswa_id ?? ''));
            $mInfo = ($rawMhsId !== '' && isset($mhsById[$rawMhsId]))
                ? $mhsById[$rawMhsId]
                : ($mhsByNim[$rawNim] ?? ['nim' => $rawNim, 'nama' => $rawNim]);

            $nim = $mInfo['nim'];
            $namaMhs = $mInfo['nama'];

            $sesi = $sesiMap[(string) ($p->id_sesi ?? ($p->sesi_id ?? ''))] ?? null;
            $kodeMk = (string) ($p->kode_mk ?? ($sesi->kode_mk ?? ''));
            $idMk = (string) ($p->id_mk ?? ($sesi->id_mk ?? ($sesi->mata_kuliah_id ?? '')));
            $namaMk = ($idMk !== '' && isset($mkById[$idMk]))
                ? $mkById[$idMk]
                : ($mkByKode[$kodeMk] ?? ($kodeMk !== '' ? $kodeMk : '-'));

            $status = (string) ($p->status ?? 'Hadir');
            $tanggal = (string) ($p->tanggal ?? ($sesi->tanggal ?? '-'));

            if ($statusFilter !== '' && $statusFilter !== 'semua' && strtolower($status) !== $statusFilter) {
                continue;
            }
            if ($q !== '' && stripos($nim . ' ' . $namaMhs . ' ' . $kodeMk . ' ' . $namaMk, $q) === false) {
                continue;
            }

            $result[] = [
                'id'             => (string) (($pk !== '' && isset($p->$pk)) ? $p->$pk : ($idx + 1)),
                'id_sesi'        => (string) ($p->id_sesi ?? ''),
                'nim'            => $nim,
                'nama_mahasiswa' => $namaMhs,
                'kode_mk'        => $kodeMk,
                'nama_mk'        => $namaMk,
                'tanggal'        => $tanggal,
                'waktu_presensi' => (string) ($p->waktu_presensi ?? ($p->waktu_absen ?? '-')),
                'status'         => $status,
                'metode'         => (string) ($p->metode ?? 'QR'),
            ];
        }
        return response()->json(['status' => true, 'data' => $result]);
    }

    public function updatePresensiStatus(Request $request)
    {
        try {
            $tbl = $this->presensiTable() ?? 'presensis';
            $id = $request->input('id');
            $status = trim((string) $request->input('status', 'Hadir'));
            $pk = $this->getPrimaryKeyCol($tbl, ['id_presensi', 'id']);
            if ($pk !== '') {
                DB::table($tbl)->where($pk, $id)->update(['status' => $status]);
            }
            return response()->json(['status' => true, 'message' => "Status kehadiran diubah menjadi {$status}."]);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function listIzin()
    {
        $tbl = $this->izinTable();
        if (!$tbl) {
            return response()->json(['status' => true, 'data' => []]);
        }
        $pk = $this->getPrimaryKeyCol($tbl, ['id_izin', 'id_pengajuan', 'id']);
        [$usersById, $usersByUsername] = $this->getUsersMap();

        $mhsByNim = [];
        $mhsById = [];
        $mTbl = $this->mahasiswaTable();
        if ($mTbl) {
            $mPk = $this->getPrimaryKeyCol($mTbl, ['id_mahasiswa', 'id', 'nim']);
            foreach (DB::table($mTbl)->get() as $m) {
                $nim = (string) ($m->nim ?? '');
                $uidVal = (string) ($m->id_user ?? ($m->user_id ?? ''));
                $u = ($uidVal !== '' && isset($usersById[$uidVal]))
                    ? $usersById[$uidVal]
                    : ($usersByUsername[$nim] ?? null);
                $nama = (string) ($m->nama ?? ($m->nama_mahasiswa ?? ($u->name ?? $nim)));
                if ($nim !== '') {
                    $mhsByNim[$nim] = ['nim' => $nim, 'nama' => $nama];
                }
                if ($mPk !== '' && isset($m->$mPk)) {
                    $mhsById[(string) $m->$mPk] = ['nim' => $nim, 'nama' => $nama];
                }
            }
        }

        $rows = $this->fetchAllOrdered($tbl, $pk, 100);
        $result = [];
        foreach ($rows as $idx => $r) {
            $rawNim = (string) ($r->nim ?? '');
            $rawMhsId = (string) ($r->id_mahasiswa ?? ($r->mahasiswa_id ?? ''));
            $mInfo = ($rawMhsId !== '' && isset($mhsById[$rawMhsId]))
                ? $mhsById[$rawMhsId]
                : ($mhsByNim[$rawNim] ?? ['nim' => $rawNim, 'nama' => $rawNim]);

            $result[] = [
                'id'             => (string) (($pk !== '' && isset($r->$pk)) ? $r->$pk : ($idx + 1)),
                'nim'            => $mInfo['nim'],
                'nama_mahasiswa' => $mInfo['nama'],
                'kode_mk'        => (string) ($r->kode_mk ?? '-'),
                'tanggal'        => (string) ($r->tanggal ?? ($r->tanggal_izin ?? '-')),
                'jenis'          => (string) ($r->jenis_izin ?? ($r->jenis ?? 'Izin')),
                'keterangan'     => (string) ($r->keterangan ?? ($r->alasan ?? '-')),
                'status'         => (string) ($r->status ?? 'Pending'),
            ];
        }
        return response()->json(['status' => true, 'data' => $result]);
    }

    public function updateIzinStatus(Request $request)
    {
        try {
            $tbl = $this->izinTable();
            if (!$tbl) {
                return response()->json(['status' => false, 'message' => 'Tabel pengajuan izin tidak ditemukan.'], 404);
            }
            $pk = $this->getPrimaryKeyCol($tbl, ['id_izin', 'id_pengajuan', 'id']);
            $id = $request->input('id');
            $status = trim((string) $request->input('status', 'Disetujui'));
            if ($pk !== '') {
                DB::table($tbl)->where($pk, $id)->update(['status' => $status]);
            }
            return response()->json(['status' => true, 'message' => "Status izin diperbarui menjadi {$status}."]);
        } catch (\Throwable $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
        }
    }
}