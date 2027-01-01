<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\LogAudit;
use App\Models\Peran;
use App\Models\User;
use App\Services\Buku;
use App\Support\Ditolak;
use App\Support\Isian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Pengguna, peran dan izin, serta log aktivitas. */
class PenggunaController extends Controller
{
    private const STATUS = ['menunggu' => 'Menunggu persetujuan', 'aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'];

    public const AKSI = ['lihat' => 'Lihat', 'tambah' => 'Tambah', 'ubah' => 'Ubah', 'batalkan' => 'Batalkan', 'setujui' => 'Setujui', 'cetak' => 'Cetak'];

    public const LOG = ['tambah' => 'Tambah', 'ubah' => 'Ubah', 'setujui' => 'Setuju', 'batal' => 'Batal', 'hapus' => 'Hapus', 'cetak' => 'Cetak atau unduh', 'masuk' => 'Masuk'];

    public function __construct(private Buku $buku) {}

    public function index()
    {
        return view('pengaturan.pengguna', ['daftar' => User::with('peran', 'anggota')->orderByDesc('menunggu')->orderByDesc('aktif')->orderBy('name')->paginate(30), 'menunggu' => User::where('menunggu', true)->where('aktif', true)->count(), 'pertama' => $this->pertama()]);
    }

    private function pertama(): ?int
    {
        return User::where('peran_id', 'super_admin')->min('id');
    }

    /** Hanya Super Admin yang boleh menyentuh akun atau peran Super Admin. */
    private function pastikanBerhak(?User $u, ?string $peran = null): void
    {
        Ditolak::bila(! $this->buku->pelaku()->superAdmin() && ($u?->superAdmin() || $peran === 'super_admin'), 'Hanya Super Admin yang bisa mengatur akun Super Admin.');
    }

    private function pilihAnggota(?User $u, string $label): array
    {
        $terpakai = User::whereNotNull('anggota_id')->when($u, fn ($q) => $q->where('id', '<>', $u->id))->pluck('anggota_id');
        $isi = Anggota::where('status', '<>', 'Keluar')->whereNotIn('id', $terpakai)->with('unit')->orderBy('nama')->get()->map(fn ($a) => [$a->id, $a->nama, $a->nomor.($a->unit ? ", {$a->unit->nama}" : '')." ({$a->jenis})"])->all();

        return ['isiKe' => $u ? null : 'name'] + Isian::cari('anggota_id', $label, $isi, $u?->anggota_id, 'Cari anggota');
    }

    private function peranPilihan(?string $kini = null): array
    {
        return Peran::orderByDesc('bawaan')->orderBy('nama')->when(! $this->buku->pelaku()->superAdmin(), fn ($q) => $q->where('id', '<>', 'super_admin'))->pluck('nama', 'id')->all();
    }

    public function formTambah()
    {
        return $this->jendela(['judul' => 'Tambah pengguna baru', 'teks' => 'Cukup username dan password, tanpa perlu email. Password disimpan dalam bentuk terenkripsi.', 'tombol' => 'Buat pengguna', 'isian' => [
            $this->pilihAnggota(null, 'Pilih dari data anggota, boleh kosong'), Isian::teks('name', 'Nama lengkap pengguna', contoh: 'Terisi otomatis dari anggota'),
            Isian::teks('username', 'Nama pengguna (username)', ket: '3 sampai 32 karakter: huruf kecil, angka, titik, garis bawah, atau strip.', contoh: 'contoh: budi.santoso'),
            Isian::teks('password', 'Password masuk', ket: 'Paling sedikit 8 karakter.', jenis: 'password'),
            Isian::pilih('peran_id', 'Peran akses', $this->peranPilihan(), null, 'Pilih peran'), Isian::pilih('status', 'Status', array_slice(self::STATUS, 1), 'aktif'),
        ]]);
    }

    public function tambah(Request $r)
    {
        $r->merge(['username' => mb_strtolower(trim((string) $r->input('username')))]);
        $d = $r->validate(['name' => 'required|string|min:2|max:120', 'username' => ['required', 'regex:'.MasukController::USERNAME, 'unique:users,username'], 'password' => ['required', Password::min(8)], 'peran_id' => 'required|exists:peran,id', 'status' => 'required|in:aktif,nonaktif', 'anggota_id' => 'nullable|exists:anggota,id|unique:users,anggota_id'],
            ['username.regex' => 'Username 3 sampai 32 karakter: huruf kecil, angka, titik, garis bawah, atau strip.', 'username.unique' => 'Username itu sudah dipakai.', 'anggota_id.unique' => 'Anggota itu sudah punya akun.', 'peran_id.required' => 'Pilih peran akses.']);
        $this->pastikanBerhak(null, $d['peran_id']);
        $this->pastikanTaut($d['peran_id'], $d['anggota_id'] ?? null);
        $u = User::create(['name' => trim($d['name']), 'username' => $d['username'], 'password' => $d['password'], 'peran_id' => $d['peran_id'], 'anggota_id' => $d['anggota_id'] ?? null, 'aktif' => $d['status'] === 'aktif']);
        $this->buku->catat('pengguna', "Menambah pengguna {$u->name} dengan peran {$u->peran->nama}.", $u->username);

        return $this->selesai("Pengguna {$u->name} berhasil dibuat dan bisa masuk dengan username {$u->username}.");
    }

    private function pastikanTaut(?string $peran, ?int $anggota): void
    {
        Ditolak::bila($peran && ! $anggota && Peran::find($peran)?->cakupan === 'sendiri', 'Peran ini hanya melihat data miliknya sendiri, jadi akunnya wajib ditautkan ke data anggota.');
    }

    public function formAkses(User $user)
    {
        $this->pastikanBerhak($user);
        $kunci = $user->id === $this->pertama();
        $status = $user->menunggu ? 'menunggu' : ($user->aktif ? 'aktif' : 'nonaktif');

        return $this->jendela(['judul' => 'Atur akses pengguna', 'teks' => $user->name.', '.($user->username ? "@{$user->username}" : $user->email), 'awas' => $kunci ? 'Akun ini adalah Super Admin pertama. Peran dan statusnya dikunci agar selalu ada Super Admin yang aktif.' : null, 'tombol' => 'Simpan akses', 'isian' => [
            Isian::pilih('status', 'Status akun', $kunci ? ['aktif' => 'Aktif'] : ($user->menunggu ? self::STATUS : array_slice(self::STATUS, 1)), $status), Isian::pilih('peran_id', 'Peran akses', $kunci ? ['super_admin' => 'Super Admin'] : $this->peranPilihan(), $user->peran_id, $kunci ? null : 'Pilih peran', wajib: false),
            $this->pilihAnggota($user, 'Tautkan ke anggota, wajib bagi peran Anggota'), Isian::teks('password', 'Password baru', ket: 'Kosongkan bila tidak diganti.', wajib: false, jenis: 'password'),
        ]]);
    }

    public function akses(Request $r, User $user)
    {
        $d = $r->validate(['status' => 'required|in:menunggu,aktif,nonaktif', 'peran_id' => 'nullable|exists:peran,id', 'anggota_id' => ['nullable', 'exists:anggota,id', Rule::unique('users')->ignore($user->id)], 'password' => ['nullable', Password::min(8)]], ['anggota_id.unique' => 'Anggota itu sudah punya akun lain.']);
        $peran = $d['peran_id'] ?? null;
        $this->pastikanBerhak($user, $peran);
        Ditolak::bila($d['status'] === 'aktif' && ! $peran, 'Pengguna berstatus Aktif wajib memiliki peran.');
        $this->pastikanTaut($d['status'] === 'aktif' ? $peran : null, isset($d['anggota_id']) ? (int) $d['anggota_id'] : null);
        $this->buku->transaksi(function () use ($r, $d, $user, $peran) {
            if ($user->superAdmin() && ($peran !== 'super_admin' || $d['status'] !== 'aktif')) {
                Ditolak::bila($user->id === $this->pertama() || ! User::where(['peran_id' => 'super_admin', 'aktif' => true, 'menunggu' => false])->where('id', '<>', $user->id)->exists(), 'Harus ada paling sedikit satu Super Admin yang aktif.');
            }
            $user->fill(['peran_id' => $peran, 'anggota_id' => $d['anggota_id'] ?? null, 'aktif' => $d['status'] !== 'nonaktif', 'menunggu' => $d['status'] === 'menunggu']);
            if ($d['password'] ?? null) {
                $user->password = $d['password'];
                $user->remember_token = null;
            }
            $user->save();
            if (($d['password'] ?? null) || $d['status'] === 'nonaktif') {
                DB::table('sessions')->where('user_id', $user->id)->where('id', '<>', $r->session()->getId())->delete();
            }
            $this->buku->catat('pengguna', "Mengubah akses {$user->name}: ".self::STATUS[$d['status']].', peran '.($user->fresh()->peran->nama ?? 'belum ditetapkan').'.', $user->username ?? (string) $user->email);
        });

        return $this->selesai("Akses {$user->name} berhasil disimpan.");
    }

    // --- Peran dan izin ----------------------------------------------------------------------

    public function peran(Request $r, ?Peran $peran = null)
    {
        $semua = Peran::orderByDesc('bawaan')->orderBy('created_at')->get()->sortBy(fn ($p) => ($i = array_search($p->id, array_keys(config('izin.peran')), true)) === false ? 99 : $i)->values();
        $baru = $r->boolean('baru') && $r->user()->boleh('pengaturan_peran.tambah');

        return view('pengaturan.peran', ['semua' => $semua, 'baru' => $baru, 'pilih' => $baru ? new Peran(['izin' => ['dasbor.lihat'], 'cakupan' => 'semua']) : ($peran ?? $semua->first()), 'modul' => config('izin.modul'), 'dipakai' => $peran ? User::where('peran_id', $peran->id)->count() : 0]);
    }

    public function simpanPeran(Request $r, ?Peran $peran = null)
    {
        Ditolak::bila(! $this->buku->pelaku()->superAdmin(), 'Hanya Super Admin yang bisa mengubah izin peran.');
        Ditolak::bila($peran?->id === 'super_admin', 'Izin Super Admin selalu penuh dan tidak bisa diubah.');
        $semua = collect(array_keys(config('izin.modul')))->crossJoin(array_keys(self::AKSI))->map(fn ($x) => implode('.', $x))->all();
        $d = $r->validate(['nama' => 'required|string|min:2|max:80', 'deskripsi' => 'nullable|string|max:200', 'cakupan' => 'nullable|in:semua,sendiri', 'izin' => 'array', 'izin.*' => Rule::in($semua)] + ($peran ? [] : ['kode' => ['required', 'regex:/^[a-z][a-z0-9_]{1,38}$/', 'unique:peran,id']]),
            ['kode.regex' => 'Kode peran hanya boleh berisi huruf kecil, angka, dan garis bawah (minimal 2 karakter).', 'kode.unique' => 'Kode peran itu sudah digunakan.']);
        $p = $peran ?? new Peran(['id' => $d['kode'], 'bawaan' => false]);
        $p->fill(['nama' => $d['nama'], 'deskripsi' => (string) ($d['deskripsi'] ?? ''), 'izin' => array_values($d['izin'] ?? []), 'cakupan' => $p->bawaan ? ($p->id === 'anggota' ? 'sendiri' : 'semua') : ($d['cakupan'] ?? 'semua')])->save();
        $this->buku->catat('pengguna', ($peran ? 'Mengubah' : 'Menambah')." izin peran {$p->nama}, ".count($p->izin).' izin.', $p->id);

        return $this->selesai("Izin peran {$p->nama} tersimpan dan langsung berlaku.", url("pengaturan/peran/{$p->id}"));
    }

    public function formHapusPeran(Peran $peran)
    {
        return $this->jendela(['judul' => "Hapus peran {$peran->nama}?", 'teks' => 'Peran dihapus permanen. Pastikan tidak ada pengguna yang masih memakai peran ini.', 'tombol' => 'Ya, hapus peran', 'bahaya' => true]);
    }

    public function hapusPeran(Peran $peran)
    {
        Ditolak::bila(! $this->buku->pelaku()->superAdmin() || $peran->bawaan, 'Peran bawaan tidak bisa dihapus.');
        Ditolak::bila(User::where('peran_id', $peran->id)->exists(), 'Masih ada pengguna yang memakai peran ini. Ganti dulu perannya.');
        $peran->delete();
        $this->buku->catat('pengguna', "Menghapus peran {$peran->nama}.", $peran->id);

        return $this->selesai("Peran {$peran->nama} dihapus.", url('pengaturan/peran'));
    }

    public function log(Request $r)
    {
        $cari = trim((string) $r->input('cari'));

        return view('pengaturan.log', ['daftar' => LogAudit::when($cari !== '', fn ($q) => $q->where(fn ($q) => $q->where('ringkasan', 'like', "%$cari%")->orWhere('pelaku', 'like', "%$cari%")->orWhere('target', 'like', "%$cari%")))
            ->when(isset(self::LOG[$r->input('aksi')]), fn ($q) => $q->where('aksi', $r->input('aksi')))->latest('id')->paginate(50)->withQueryString()]);
    }
}
