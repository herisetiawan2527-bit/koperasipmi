<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Models\Anggota;
use App\Models\JenisSimpanan;
use App\Models\Pengurus;
use App\Models\TransaksiSimpanan;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\Aturan;
use App\Services\Buku;
use App\Services\Cetak;
use App\Support\Ditolak;
use App\Support\Gambar;
use App\Support\Isian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Aturan koperasi, unit kerja, kop dan logo, pengurus, dan blok tanda tangan. */
class PengaturanController extends Controller
{
    public const JABATAN = ['Ketua', 'Wakil Ketua', 'Sekretaris', 'Bendahara', 'Ketua Pengawas', 'Pengawas', 'Manajer'];

    /** nama => [label, jenis, paling kecil, paling besar] */
    public const ATURAN = [
        'pinjaman_maks' => ['Plafon maksimal angsuran (Rp)', 'uang', 100_000, 10_000_000_000], 'tenor_min' => ['Tenor minimal (bulan)', 'angka', 1, 120], 'tenor_maks' => ['Tenor maksimal (bulan)', 'angka', 1, 240],
        'jasa_pinjaman' => ['Jasa angsuran (% per bulan, flat)', 'persen', 0, 20], 'bulat_pokok' => ['Pembulatan pokok ke atas (Rp)', 'uang', 1, 1_000_000], 'talangan_maks' => ['Maksimal talangan (Rp)', 'uang', 10_000, 1_000_000_000],
        'jasa_talangan' => ['Jasa talangan (% per 30 hari)', 'persen', 0, 20], 'talangan_hari' => ['Jatuh tempo talangan (hari)', 'angka', 1, 365],
    ];

    public const TTD = ['laporan_keuangan' => 'Laporan keuangan', 'laporan_pendukung' => 'Laporan pendukung', 'kartu_anggota' => 'Kartu anggota', 'bukti_kas' => 'Bukti kas', 'daftar_shu' => 'Daftar penerima SHU', 'daftar_pencairan' => 'Daftar pencairan tabungan'];

    private const GAMBAR = 'mimes:png,jpg,jpeg,svg';

    public function __construct(private Aturan $aturan, private Buku $buku) {}

    // --- Aturan koperasi ----------------------------------------------------------------

    public function aturan()
    {
        return view('pengaturan.aturan', ['jenis' => JenisSimpanan::orderBy('id')->get(), 'aturan' => $this->aturan->grup('aturan')]);
    }

    public function simpanAturan(Request $r)
    {
        $n = $r->validate(['berlaku_mulai' => 'required|date_format:Y-m-d']);
        foreach (self::ATURAN as $k => [$label, $tipe, $min, $maks]) {
            $n[$k] = $tipe === 'persen' ? (float) str_replace(',', '.', (string) $r->input($k)) : angka($r->input($k));
            Ditolak::bila($n[$k] < $min || $n[$k] > $maks, "$label harus antara ".number_format($min, 0, ',', '.').' dan '.number_format($maks, 0, ',', '.').'.');
        }
        Ditolak::bila($n['tenor_min'] > $n['tenor_maks'], 'Tenor minimal tidak boleh melebihi tenor maksimal.');
        $this->aturan->simpan('aturan', $n);
        $this->buku->catat('pengaturan', 'Mengubah aturan pinjaman dan talangan: plafon '.rp($n['pinjaman_maks']).", jasa {$n['jasa_pinjaman']}%, talangan ".rp($n['talangan_maks']).", jasa {$n['jasa_talangan']}%.", 'Aturan pinjaman');

        return $this->selesai('Aturan pinjaman dan talangan berhasil disimpan. Pinjaman yang sudah berjalan tetap memakai aturan lamanya.');
    }

    public function formTambahJenis()
    {
        $terpakai = Akun::where('kode', 'like', '21%')->pluck('kode')->all();
        $saran = collect(range(2103, 2189))->first(fn ($k) => ! in_array((string) $k, $terpakai, true));

        return $this->jendela(['judul' => 'Tambah jenis tabungan baru', 'teks' => 'Jenis tabungan baru dicatat sebagai kewajiban dan otomatis membuat akun baru pada Daftar akun.', 'tombol' => 'Simpan jenis', 'kolom' => 'dua', 'isian' => [
            Isian::teks('kode', 'Kode jenis', contoh: 'Misal: qurban'), Isian::teks('akun_kode', 'Kode akun', (string) $saran, 'Empat angka, diawali 21.'), Isian::teks('nama', 'Nama tabungan', contoh: 'Misal: Tabungan Qurban'),
            Isian::uang('nominal', 'Nominal bawaan (Rp)'), Isian::tanggal('berlaku_mulai', 'Berlaku mulai', maks: null), Isian::centang('hanya_aktif', 'Batasi hanya untuk anggota Aktif (bukan Penabung)'),
        ]]);
    }

    public function tambahJenis(Request $r)
    {
        $d = $r->validate(['kode' => 'required|regex:/^[a-z][a-z0-9_]{1,38}$/|unique:jenis_simpanan,kode', 'akun_kode' => ['required', 'regex:/^21[0-9]{2}$/', 'unique:akun,kode'], 'nama' => 'required|string|min:3|max:100|unique:jenis_simpanan,nama', 'berlaku_mulai' => 'required|date_format:Y-m-d'],
            ['kode.regex' => 'Kode jenis hanya huruf kecil, angka, dan garis bawah.', 'kode.unique' => 'Kode jenis itu sudah dipakai.', 'akun_kode.regex' => 'Kode akun harus empat angka dan diawali 21.', 'akun_kode.unique' => 'Kode akun itu sudah dipakai.', 'nama.unique' => 'Nama itu sudah dipakai.']);
        $nominal = angka($r->input('nominal'));
        Ditolak::bila($nominal <= 0, 'Isi nominal bawaan.');
        $this->buku->transaksi(function () use ($d, $nominal, $r) {
            Akun::create(['kode' => $d['akun_kode'], ...Akun::sifat('simpanan_anggota'), 'nama' => $d['nama'], 'keterangan' => "Titipan {$d['nama']}, rinciannya per anggota"]);
            JenisSimpanan::create([...$d, 'nominal' => $nominal, 'kategori' => 'kewajiban', 'frekuensi' => 'bulanan', 'hanya_aktif' => $r->boolean('hanya_aktif')]);
            $this->buku->catat('pengaturan', "Menambah jenis tabungan {$d['nama']} dengan akun {$d['akun_kode']}.", $d['nama']);
        });

        return $this->selesai("Jenis tabungan {$d['nama']} dan akun kewajiban {$d['akun_kode']} berhasil ditambahkan.");
    }

    public function formJenis(JenisSimpanan $jenis)
    {
        $pilih = ['bulanan' => 'Bulanan (rutin tiap bulan)', 'sekali' => 'Sekali (saat gabung anggota)'];
        $dipakai = TransaksiSimpanan::where('jenis_simpanan_id', $jenis->id)->exists();

        return $this->jendela(['judul' => "Ubah aturan: {$jenis->nama}", 'teks' => $dipakai ? 'Frekuensi dikunci karena sudah ada transaksi, supaya setoran lama tetap dihitung benar.' : null, 'isian' => [
            Isian::teks('nama', 'Nama', $jenis->nama), Isian::pilih('frekuensi', 'Frekuensi', $dipakai ? array_intersect_key($pilih, [$jenis->frekuensi => 1]) : $pilih, $jenis->frekuensi), Isian::uang('nominal', 'Nominal bawaan (Rp)', $jenis->nominal),
            Isian::tanggal('berlaku_mulai', 'Tanggal mulai berlaku', $jenis->berlaku_mulai, 'Tunggakan simpanan bulanan dihitung sejak tanggal ini.', null), Isian::centang('aktif', 'Aktif digunakan untuk setoran baru', $jenis->aktif),
        ]]);
    }

    public function jenis(Request $r, JenisSimpanan $jenis)
    {
        $d = $r->validate(['nama' => ['required', 'string', 'max:100', Rule::unique('jenis_simpanan')->ignore($jenis->id)], 'frekuensi' => 'required|in:sekali,bulanan', 'berlaku_mulai' => 'required|date_format:Y-m-d']);
        Ditolak::bila($d['frekuensi'] !== $jenis->frekuensi && TransaksiSimpanan::where('jenis_simpanan_id', $jenis->id)->exists(), 'Frekuensi tidak bisa diubah karena sudah ada transaksi.');
        $n = angka($r->input('nominal'));
        Ditolak::bila($n <= 0, 'Isi nominal bawaan.');
        $jenis->update([...$d, 'nominal' => $n, 'aktif' => $r->boolean('aktif')]);
        $this->buku->catat('pengaturan', "Mengubah aturan {$jenis->nama}: {$jenis->frekuensi}, ".rp($n).', berlaku mulai '.tgl($jenis->berlaku_mulai).'.', $jenis->nama);

        return $this->selesai("Aturan {$jenis->nama} berhasil diperbarui.");
    }

    // --- Unit kerja ---------------------------------------------------------------------

    public function unitKerja(Request $r)
    {
        return view('pengaturan.unit-kerja', ['unit' => UnitKerja::orderBy('urutan')->orderBy('nama')->get(), 'jumlah' => Anggota::groupBy('unit_kerja_id')->selectRaw('unit_kerja_id, COUNT(*) as n')->pluck('n', 'unit_kerja_id'),
            'formulir' => $r->user()->boleh('pengaturan_umum.tambah') || $r->user()->boleh('pengaturan_umum.ubah') ? $this->isianUnit(null) + ['aksi' => url('pengaturan/unit-kerja')] : null]);
    }

    private function isianUnit(?UnitKerja $u): array
    {
        return ['judul' => $u ? 'Ubah unit kerja' : 'Tambah unit kerja baru', 'tombol' => $u ? 'Simpan perubahan' : 'Tambah unit kerja', 'kolom' => 'dua', 'isian' => [
            Isian::teks('nama', 'Nama unit kerja', $u?->nama, contoh: 'Contoh: Markas PMI Kabupaten Banyumas'), Isian::pilih('status', 'Status', ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'], ($u->aktif ?? true) ? 'aktif' : 'nonaktif'),
            Isian::angka('urutan', 'Urutan', $u->urutan ?? (int) UnitKerja::max('urutan') + 1, 0, 999), Isian::teks('keterangan', 'Keterangan', $u?->keterangan, wajib: false, contoh: 'Contoh: Bagian operasional donor darah'),
        ]];
    }

    public function formUnit(UnitKerja $unit)
    {
        return $this->jendela($this->isianUnit($unit));
    }

    public function unit(Request $r, ?UnitKerja $unit = null)
    {
        $d = $r->validate(['nama' => ['required', 'string', 'min:2', 'max:120', Rule::unique('unit_kerja')->ignore($unit?->id)], 'status' => 'required|in:aktif,nonaktif', 'urutan' => 'required|integer|between:0,999', 'keterangan' => 'nullable|string|max:200'], ['nama.unique' => 'Unit kerja itu sudah ada dalam daftar.']);
        $u = $unit ?? new UnitKerja;
        $u->fill(['nama' => trim($d['nama']), 'aktif' => $d['status'] === 'aktif', 'urutan' => $d['urutan'], 'keterangan' => (string) ($d['keterangan'] ?? '')])->save();
        $this->buku->catat('pengaturan', ($unit ? 'Mengubah' : 'Menambah')." unit kerja {$u->nama}.", $u->nama);

        return $this->selesai("Unit kerja {$u->nama} berhasil disimpan.");
    }

    public function formHapusUnit(UnitKerja $unit)
    {
        $n = Anggota::where('unit_kerja_id', $unit->id)->count();

        return $this->jendela(['judul' => 'Hapus unit kerja?', 'teks' => "Unit kerja {$unit->nama} akan dihapus dari daftar pilihan.", 'awas' => $n ? "$n anggota masih tercatat di unit ini. Pindahkan ke unit lain di bawah, atau kosongkan." : null, 'tombol' => 'Ya, hapus', 'bahaya' => true,
            'isian' => $n ? [Isian::pilih('ganti', 'Pindahkan anggota ke', UnitKerja::where('id', '<>', $unit->id)->orderBy('urutan')->pluck('nama', 'id'), null, 'Tanpa unit kerja', wajib: false)] : []]);
    }

    public function hapusUnit(Request $r, UnitKerja $unit)
    {
        $d = $r->validate(['ganti' => ['nullable', Rule::exists('unit_kerja', 'id')->whereNot('id', $unit->id)]]);
        $this->buku->transaksi(function () use ($unit, $d) {
            Anggota::where('unit_kerja_id', $unit->id)->update(['unit_kerja_id' => $d['ganti'] ?? null]);
            $unit->delete();
            $this->buku->catat('pengaturan', "Menghapus unit kerja {$unit->nama}.", $unit->nama);
        });

        return $this->selesai("Unit kerja {$unit->nama} berhasil dihapus.");
    }

    // --- Kop dan logo --------------------------------------------------------------------

    private function logo(): ?string
    {
        $f = $this->aturan->grup('kop')['logo'];

        return match (true) {
            $f === '' => null,
            $f !== null && Storage::disk('local')->exists($f) => Cetak::gambar(Storage::disk('local')->path($f)),
            default => asset('logo.jpg'),
        };
    }

    public function kop()
    {
        return view('pengaturan.kop-logo', ['kop' => $this->aturan->grup('kop'), 'logo' => $this->logo(), 'huruf' => array_keys(Cetak::HURUF)]);
    }

    public function simpanKop(Request $r)
    {
        $d = $r->validate(['baris' => 'required|array|size:4', 'baris.0.teks' => 'required|string|max:120', 'baris.*.teks' => 'nullable|string|max:120', 'baris.*.huruf' => ['required', Rule::in(array_keys(Cetak::HURUF))], 'baris.*.ukuran' => 'required|integer|between:7,28', 'baris.*.tebal' => 'nullable',
            'garis' => 'required|in:ganda,tunggal,tanpa', 'lebar_logo' => 'required|integer|between:40,200', 'posisi_logo' => 'required|in:atas,tengah,bawah', 'logo' => 'nullable|file|max:2048|'.self::GAMBAR],
            ['baris.0.teks.required' => 'Baris pertama kop wajib diisi.', 'logo.mimes' => 'Format logo harus PNG, JPG, atau SVG.', 'logo.max' => 'Ukuran logo paling besar 2 MB.']);
        $isi = ['baris' => array_map(fn ($b) => [(string) ($b['teks'] ?? ''), $b['huruf'], (int) $b['ukuran'], ! empty($b['tebal'])], array_values($d['baris'])), 'garis' => $d['garis'], 'lebar_logo' => (int) $d['lebar_logo'], 'posisi_logo' => $d['posisi_logo']];
        if ($r->file('logo')) {
            $isi['logo'] = Gambar::simpan($r->file('logo'), 'kop');
        } elseif ($r->boolean('hapus_logo')) {
            $isi['logo'] = '';
        }
        $this->aturan->simpan('kop', $isi);
        $this->buku->catat('pengaturan', 'Mengubah kop surat dan logo.', 'Kop surat');

        return $this->selesai('Pengaturan kop surat dan logo berhasil disimpan.');
    }

    // --- Pengurus -------------------------------------------------------------------------

    public function pengurus(Request $r)
    {
        return view('pengaturan.pengurus', ['daftar' => Pengurus::orderByDesc('aktif')->orderBy('urutan')->orderByDesc('mulai')->get()->each(fn ($p) => $p->gambar = $p->ttd && Storage::disk('local')->exists($p->ttd) ? Cetak::gambar(Storage::disk('local')->path($p->ttd)) : null),
            'formulir' => $r->user()->boleh('pengaturan_umum.tambah') || $r->user()->boleh('pengaturan_umum.ubah') ? $this->isianPengurus(null) + ['aksi' => url('pengaturan/pengurus')] : null]);
    }

    private function isianPengurus(?Pengurus $p): array
    {
        $anggota = Anggota::where('status', '<>', 'Keluar')->with('unit')->orderBy('nama')->get()->map(fn ($a) => [$a->id, $a->nama, $a->nomor.($a->unit ? ", {$a->unit->nama}" : '')." ({$a->status})"])->all();

        return ['judul' => $p ? 'Ubah data pengurus' : 'Tambah pengurus', 'tombol' => $p ? 'Simpan perubahan' : 'Tambah pengurus', 'kolom' => 'dua', 'isian' => [
            ['wajib' => false, 'isiKe' => 'nama'] + Isian::cari('anggota_id', 'Pilih dari data anggota, boleh kosong', $anggota, $p?->anggota_id, 'Cari anggota'),
            Isian::teks('nama', 'Nama dan gelar', $p?->nama, 'Terisi dari anggota yang dipilih, lalu bisa dilengkapi gelar.', contoh: 'Contoh: Budi Santoso, S.E.'), ['saran' => self::JABATAN] + Isian::teks('jabatan', 'Jabatan', $p?->jabatan, 'Pilih dari saran atau ketik jabatan baru.'),
            Isian::tanggal('mulai', 'Mulai masa bakti', $p?->mulai, maks: null), Isian::tanggal('selesai', 'Akhir masa bakti', $p?->selesai ?? now()->addYears(5)->toDateString(), maks: null),
            Isian::pilih('status', 'Status', ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'], ($p->aktif ?? true) ? 'aktif' : 'nonaktif'), Isian::angka('urutan', 'Urutan', $p->urutan ?? (int) Pengurus::max('urutan') + 1, 0, 999),
            Isian::pilih('user_id', 'Akun pengguna terkait', User::orderBy('name')->get()->mapWithKeys(fn ($u) => [$u->id => "{$u->name} (".($u->username ? "@{$u->username}" : $u->email).')']), $p?->user_id, 'Tidak ditautkan', wajib: false),
            Isian::berkas('ttd', 'Gambar tanda tangan', '.png,.jpg,.jpeg,.svg', $p?->ttd ? 'Sudah ada. Pilih berkas baru untuk mengganti.' : 'PNG, JPG, atau SVG, paling besar 170 KB.'), ...($p?->ttd ? [Isian::centang('hapus_ttd', 'Hapus gambar tanda tangan')] : []),
        ]];
    }

    public function formSimpanPengurus(Pengurus $pengurus)
    {
        return $this->jendela($this->isianPengurus($pengurus));
    }

    public function simpanPengurus(Request $r, ?Pengurus $pengurus = null)
    {
        $d = $r->validate(['anggota_id' => 'nullable|exists:anggota,id', 'nama' => 'required|string|min:2|max:120', 'jabatan' => 'required|string|min:2|max:80', 'mulai' => 'required|date_format:Y-m-d', 'selesai' => 'required|date_format:Y-m-d|after:mulai',
            'status' => 'required|in:aktif,nonaktif', 'urutan' => 'required|integer|between:0,999', 'user_id' => 'nullable|exists:users,id', 'ttd' => 'nullable|file|max:170|'.self::GAMBAR], ['ttd.max' => 'Ukuran gambar tanda tangan maksimal 170 KB.', 'ttd.mimes' => 'Gambar tanda tangan harus PNG, JPG, atau SVG.', 'selesai.after' => 'Akhir masa bakti harus sesudah mulainya.']);
        $p = $pengurus ?? new Pengurus;
        $p->fill(['anggota_id' => $d['anggota_id'] ?? null, 'user_id' => $d['user_id'] ?? null, 'nama' => trim($d['nama']), 'jabatan' => trim($d['jabatan']), 'mulai' => $d['mulai'], 'selesai' => $d['selesai'], 'urutan' => $d['urutan'], 'aktif' => $d['status'] === 'aktif']);
        if ($r->file('ttd')) {
            $p->ttd = Gambar::simpan($r->file('ttd'), 'ttd');
        } elseif ($r->boolean('hapus_ttd')) {
            $p->ttd = null;
        }
        $p->save();
        $this->buku->catat('pengaturan', ($pengurus ? 'Mengubah' : 'Menambah')." pengurus {$p->nama}, {$p->jabatan}.", $p->nama);

        return $this->selesai("Pengurus {$p->nama} berhasil disimpan. Nama ini dipakai di tanda tangan laporan sesuai masa baktinya.");
    }

    // --- Blok tanda tangan -------------------------------------------------------------------

    public function ttd(Request $r)
    {
        $jenis = isset(self::TTD[$r->input('jenis')]) ? $r->input('jenis') : 'laporan_keuangan';

        return view('pengaturan.tanda-tangan', ['jenis' => $jenis, 't' => $this->aturan->grup('ttd')[$jenis], 'jabatan' => Pengurus::distinct()->pluck('jabatan')->merge(self::JABATAN)->unique()->values()]);
    }

    public function simpanTtd(Request $r)
    {
        $d = $r->validate(['jenis' => ['required', Rule::in(array_keys(self::TTD))], 'jumlah' => 'required|integer|between:1,4', 'tinggi' => 'required|integer|between:10,45', 'tempat' => 'required|string|max:60', 'kolom' => 'required|array', 'kolom.*.judul' => 'nullable|string|max:80', 'kolom.*.jabatan' => 'nullable|string|max:80',
            'kolom.*.sumber' => 'required|in:pengurus,manual', 'kolom.*.rata' => 'required|in:kiri,tengah,kanan', 'kolom.*.nama' => 'nullable|string|max:120']);
        $kolom = array_map(fn ($k) => ['judul' => (string) ($k['judul'] ?? ''), 'jabatan' => (string) ($k['jabatan'] ?? ''), 'sumber' => $k['sumber'], 'rata' => $k['rata'], 'nama' => $k['sumber'] === 'manual' ? (string) ($k['nama'] ?? '') : ''], array_slice(array_values($d['kolom']), 0, (int) $d['jumlah']));
        $this->aturan->simpan('ttd', [$d['jenis'] => ['tempat' => $d['tempat'], 'gambar' => $r->boolean('gambar'), 'tinggi' => (int) $d['tinggi'], 'kolom' => $kolom]]);
        $this->buku->catat('pengaturan', 'Mengubah blok tanda tangan '.self::TTD[$d['jenis']].'.', self::TTD[$d['jenis']]);

        return $this->selesai('Blok tanda tangan untuk '.self::TTD[$d['jenis']].' berhasil disimpan.');
    }
}
