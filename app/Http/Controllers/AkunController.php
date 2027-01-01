<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Models\Jurnal;
use App\Services\Buku;
use App\Services\KasService;
use App\Support\Ditolak;
use App\Support\Isian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Daftar akun dan tutup buku bulanan. */
class AkunController extends Controller
{
    public const KELOMPOK = ['aset' => 'Aset', 'kewajiban' => 'Kewajiban', 'ekuitas' => 'Ekuitas', 'pendapatan' => 'Pendapatan', 'beban' => 'Beban'];

    public function index(Request $r)
    {
        $tab = $r->input('tab') === 'jurnal' ? 'jurnal' : 'akun';
        $mutasi = DB::table('jurnal_baris')->groupBy('akun_kode')->selectRaw('akun_kode, SUM(debit) as debit, SUM(kredit) as kredit')->get()->keyBy('akun_kode');
        $kelompok = isset(self::KELOMPOK[$r->input('kelompok')]) ? $r->input('kelompok') : null;

        return view('pengaturan.akun', [
            'tab' => $tab, 'mutasi' => $mutasi, 'debit' => (int) $mutasi->sum('debit'), 'kredit' => (int) $mutasi->sum('kredit'), 'kelompok' => $kelompok, 'banyak' => [Akun::count(), Jurnal::count()],
            'akun' => Akun::when($kelompok, fn ($q) => $q->where('kelompok', $kelompok))->orderBy('kode')->get(),
            'jurnal' => $tab === 'jurnal' ? Jurnal::with('baris.akun', 'user')->latest('tanggal')->latest('id')->paginate(25)->withQueryString() : null,
        ]);
    }

    /** Pos laporan menentukan kelompok dan saldo normal, jadi keduanya tidak mungkin bertentangan. */
    private function isian(?Akun $a): array
    {
        $pos = [];
        foreach (config('coa.pos') as $k => [$nama, $g]) {
            [$gol, $kel] = config("coa.golongan.$g");
            $pos[$k] = self::KELOMPOK[$kel].": $nama";
        }

        return [
            ...($a ? [] : [Isian::teks('kode', 'Kode akun', ket: 'Empat angka. Awali dengan 1 aset, 2 kewajiban, 3 ekuitas, 4 pendapatan, 5 beban.', contoh: 'Misal: 5190')]),
            Isian::teks('nama', 'Nama akun', $a?->nama, contoh: 'Misal: Beban listrik dan internet'),
            ...($a?->bawaan ? [] : [Isian::pilih('pos', 'Kelompok dan pos laporan', $pos, $a?->pos, 'Pilih pos laporan', 'Menentukan tempat akun ini di laporan keuangan.'),
                Isian::pilih('sifat', 'Saldo normal', ['biasa' => 'Mengikuti kelompoknya', 'pengurang' => 'Kebalikannya (akun pengurang, misalnya penyisihan)'], $a?->pengurang() ? 'pengurang' : 'biasa')]),
            Isian::teks('keterangan', 'Keterangan', $a?->keterangan, wajib: false, contoh: 'Penjelasan penggunaan akun'),
            ...($a && ! $a->bawaan ? [Isian::centang('aktif', 'Masih dipakai', $a->aktif)] : []),
        ];
    }

    public function formTambah()
    {
        return $this->jendela(['judul' => 'Tambah akun baru', 'tombol' => 'Simpan akun', 'isian' => $this->isian(null)]);
    }

    public function tambah(Request $r, Buku $buku)
    {
        $d = $r->validate(['kode' => ['required', 'regex:/^[1-9][0-9]{3}$/', 'unique:akun,kode'], 'nama' => 'required|string|min:3|max:120|unique:akun,nama', 'pos' => 'required|in:'.implode(',', array_keys(config('coa.pos'))), 'sifat' => 'required|in:biasa,pengurang', 'keterangan' => 'nullable|string|max:200'],
            ['kode.regex' => 'Kode akun harus empat angka.', 'kode.unique' => 'Kode akun itu sudah dipakai.', 'nama.unique' => 'Nama akun itu sudah dipakai.']);
        $sifat = Akun::sifat(($d['sifat'] === 'pengurang' ? '-' : '').$d['pos']);
        $awal = ['aset' => ['1'], 'kewajiban' => ['2'], 'ekuitas' => ['3'], 'pendapatan' => ['4'], 'beban' => ['5', '6', '7', '8', '9']][$sifat['kelompok']];
        Ditolak::bila(! in_array($d['kode'][0], $awal, true), 'Kode akun '.self::KELOMPOK[$sifat['kelompok']].' harus diawali angka '.implode(' atau ', $awal).'.');
        Akun::create([...$sifat, 'kode' => $d['kode'], 'nama' => $d['nama'], 'keterangan' => (string) ($d['keterangan'] ?? '')]);
        $buku->catat('akun', "Menambah akun {$d['kode']} {$d['nama']}.", $d['kode']);

        return $this->selesai("Akun baru {$d['nama']} berhasil ditambahkan.");
    }

    public function formUbah(Akun $akun)
    {
        return $this->jendela(['judul' => "Ubah akun {$akun->kode}", 'teks' => $akun->bawaan ? 'Akun bawaan dipakai jurnal otomatis, jadi hanya nama dan keterangannya yang bisa diubah.' : null, 'isian' => $this->isian($akun)]);
    }

    public function ubah(Request $r, Akun $akun, Buku $buku)
    {
        $d = $r->validate(['nama' => 'required|string|min:3|max:120', 'keterangan' => 'nullable|string|max:200'] + ($akun->bawaan ? [] : ['pos' => 'required|in:'.implode(',', array_keys(config('coa.pos'))), 'sifat' => 'required|in:biasa,pengurang']));
        $isi = ['nama' => $d['nama'], 'keterangan' => (string) ($d['keterangan'] ?? '')];
        if (! $akun->bawaan) {
            $sifat = Akun::sifat(($d['sifat'] === 'pengurang' ? '-' : '').$d['pos']);
            $dipakai = DB::table('jurnal_baris')->where('akun_kode', $akun->kode)->exists() || DB::table('jenis_simpanan')->where('akun_kode', $akun->kode)->exists();
            Ditolak::bila($sifat['kelompok'] !== $akun->kelompok, 'Kelompok akun tidak bisa diganti. Buat akun baru dengan kode yang sesuai.');
            Ditolak::bila($dipakai && $sifat['saldo_normal'] !== $akun->saldo_normal, 'Saldo normal tidak bisa diganti karena akun ini sudah dipakai.');
            Ditolak::bila(! $r->boolean('aktif') && app(Buku::class)->saldo($akun->kode) !== 0, 'Akun ini masih bersaldo, jadi belum bisa dinonaktifkan.');
            $isi += [...$sifat, 'aktif' => $r->boolean('aktif')];
        }
        $akun->update($isi);
        $buku->catat('akun', "Mengubah akun {$akun->kode} {$akun->nama}.", $akun->kode);

        return $this->selesai("Akun {$akun->nama} tersimpan.");
    }

    // --- Tutup buku ----------------------------------------------------------------------

    public function tutupBuku(Request $r)
    {
        $bulan = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $r->input('bulan')) ? $r->input('bulan') : now()->startOfMonth()->subMonth()->format('Y-m');
        $jumlah = fn () => DB::table('jurnal')->selectRaw("DATE_FORMAT(tanggal, '%Y-%m') as periode, COUNT(*) as n, SUM(total) as total")->groupByRaw("DATE_FORMAT(tanggal, '%Y-%m')");

        return view('pengaturan.tutup-buku', [
            'bulan' => $bulan, 'kini' => $jumlah()->where('tanggal', 'like', "$bulan%")->first(), 'per' => $jumlah()->get()->keyBy('periode'), 'sudah' => DB::table('periode_tutup')->where('periode', $bulan)->exists(),
            'daftar' => DB::table('periode_tutup as p')->join('users as u', 'u.id', '=', 'p.user_id')->orderByDesc('periode')->select('p.*', 'u.name')->get(),
        ]);
    }

    public function formTutup(string $periode)
    {
        return $this->jendela(['judul' => 'Tutup buku '.tgl("$periode-01", 'F Y').'?', 'tombol' => 'Ya, kunci periode', 'bahaya' => true, 'isian' => [Isian::teks('catatan', 'Catatan penutupan', wajib: false, contoh: 'Misal: Tutup buku selesai rekonsiliasi')],
            'teks' => 'Setelah ditutup, tidak ada transaksi baru atau pembatalan yang dapat dicatat pada bulan ini. Koreksi di kemudian hari wajib dicatat pada bulan berjalan yang masih terbuka.']);
    }

    public function tutup(Request $r, string $periode, KasService $s)
    {
        $s->tutupBuku($periode, $r->input('catatan'));

        return $this->selesai('Periode '.tgl("$periode-01", 'F Y').' berhasil ditutup. Transaksi baru di bulan itu kini ditolak.');
    }

    public function formBuka(string $periode)
    {
        return $this->jendela(['judul' => 'Buka kembali '.tgl("$periode-01", 'F Y'), 'teks' => 'Khusus Super Admin. Tindakan ini tercatat di log aktivitas.', 'tombol' => 'Buka kembali', 'bahaya' => true, 'isian' => [Isian::alasan()]]);
    }

    public function buka(Request $r, string $periode, KasService $s)
    {
        $s->bukaBuku($periode, $r->input('alasan'));

        return $this->selesai('Periode '.tgl("$periode-01", 'F Y').' dibuka kembali.');
    }
}
