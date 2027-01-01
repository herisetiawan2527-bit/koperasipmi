<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\JenisSimpanan;
use App\Models\PembayaranPinjaman;
use App\Models\PembayaranTalangan;
use App\Models\Topup;
use App\Models\UnitKerja;
use App\Services\Buku;
use App\Services\ImporAnggota;
use App\Services\SimpananService;
use App\Support\Ditolak;
use App\Support\Isian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class AnggotaController extends Controller
{
    /** Keanggotaan / Data anggota. Akun milik anggota langsung melihat kartunya sendiri. */
    public function index(Request $r, SimpananService $s)
    {
        if ($r->user()->hanyaSendiri()) {
            return $this->kartu($r->user()->anggota ?? abort(403, 'Akun ini belum dihubungkan dengan data anggota. Hubungi petugas koperasi.'), $s);
        }
        $cari = trim((string) $r->input('cari'));
        $jenis = $r->input('jenis', 'Semua');
        $status = $r->input('status', 'Semua');
        $q = Anggota::query()
            ->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q->where('nama', 'like', "%$cari%")->orWhere('nomor', 'like', "%$cari%")->orWhereHas('unit', fn ($q) => $q->where('nama', 'like', "%$cari%"))))
            ->when(in_array($jenis, ['Aktif', 'Penabung'], true), fn ($q) => $q->where('jenis', $jenis))
            ->when(in_array($status, ['Aktif', 'Calon', 'Keluar'], true), fn ($q) => $q->where('status', $status));
        $saldo = fn ($k) => DB::table('transaksi_simpanan as t')->join('jenis_simpanan as j', 'j.id', '=', 't.jenis_simpanan_id')->where('j.kategori', $k)
            ->selectRaw("COALESCE(SUM(IF(t.arah = 'masuk', t.nominal, -t.nominal)), 0)");
        $ids = (clone $q)->select('anggota.id');
        $hutang = DB::table('pinjaman')->where('status', 'Berjalan')->selectRaw('COALESCE(SUM(sisa_pokok), 0)');

        return view('keanggotaan.data', [
            'cari' => $cari, 'jenis' => $jenis, 'status' => $status, 'semua' => Anggota::count(),
            'daftar' => $q->with('unit')->addSelect(['anggota.*', 'simpanan_n' => $saldo('ekuitas')->whereColumn('t.anggota_id', 'anggota.id'), 'tabungan_n' => $saldo('kewajiban')->whereColumn('t.anggota_id', 'anggota.id'), 'pinjaman_n' => (clone $hutang)->whereColumn('anggota_id', 'anggota.id')])
                ->orderBy('nama')->paginate(25)->withQueryString(),
            'total' => [(int) $saldo('ekuitas')->whereIn('t.anggota_id', $ids)->value(DB::raw("COALESCE(SUM(IF(t.arah = 'masuk', t.nominal, -t.nominal)), 0)")), (int) $saldo('kewajiban')->whereIn('t.anggota_id', $ids)->value(DB::raw("COALESCE(SUM(IF(t.arah = 'masuk', t.nominal, -t.nominal)), 0)")), (int) DB::table('pinjaman')->where('status', 'Berjalan')->whereIn('anggota_id', $ids)->sum('sisa_pokok')],
        ]);
    }

    /** Kartu dan riwayat anggota. */
    public function kartu(Anggota $anggota, SimpananService $s)
    {
        abort_if(request()->user()->hanyaSendiri() && request()->user()->anggota_id !== $anggota->id, 403);
        $bayar = PembayaranPinjaman::with('pinjaman')->where('anggota_id', $anggota->id)->get()->map(fn ($b) => [$b->tanggal, $b->pinjaman->nomor.($b->ke ? " ke-{$b->ke}" : ''), $b->membalik_id ? 'pembatalan' : $b->jenis, $b->pokok, $b->jasa])
            ->concat(PembayaranTalangan::with('talangan')->where('anggota_id', $anggota->id)->get()->map(fn ($b) => [$b->tanggal, $b->talangan->nomor, $b->membalik_id ? 'pembatalan' : 'talangan', $b->pokok, $b->jasa]))->sortByDesc(0)->values();

        return view('keanggotaan.kartu', [
            'a' => $anggota->load('unit', 'riwayatJenis.user'), 'jenis' => JenisSimpanan::orderBy('id')->get(), 'saldo' => $s->saldo($anggota->id),
            'transaksi' => $anggota->simpanan()->with('jenis')->latest('tanggal')->latest('id')->paginate(20),
            'pinjaman' => $anggota->pinjaman()->latest('id')->get(), 'topup' => Topup::with('lama', 'baru')->where('anggota_id', $anggota->id)->latest('id')->get(),
            'talangan' => $anggota->talangan()->latest('id')->get(), 'bayar' => $bayar,
        ]);
    }

    private function isian(?Anggota $a, string $status = 'Aktif'): array
    {
        return [
            Isian::teks('nama', 'Nama lengkap', $a?->nama, contoh: 'Contoh: Budi Santoso'),
            Isian::pilih('jenis', 'Jenis keanggotaan', ['Aktif' => 'Aktif (simpanan, pinjaman, SHU)', 'Penabung' => 'Penabung (hanya tabungan)'], $a?->jenis),
            ...($a ? [Isian::teks('alasan', 'Alasan perubahan jenis', wajib: false, ket: 'Diisi hanya bila jenis keanggotaan berubah.')] : [Isian::pilih('status', 'Status keanggotaan', $status === 'Calon' ? ['Calon' => 'Calon, menunggu persetujuan'] : ['Aktif' => 'Aktif', 'Calon' => 'Calon'], $status)]),
            Isian::pilih('unit_kerja_id', 'Unit kerja', UnitKerja::where('aktif', true)->orderBy('urutan')->pluck('nama', 'id'), $a?->unit_kerja_id, 'Pilih unit kerja'),
            Isian::teks('telepon', 'Nomor telepon', $a?->telepon, wajib: false, jenis: 'tel', contoh: 'Contoh: 0812xxxxxxxx'),
            Isian::area('alamat', 'Alamat lengkap', $a?->alamat, false),
            Isian::tanggal('tanggal_masuk', 'Tanggal masuk', $a?->tanggal_masuk),
        ];
    }

    private function data(Request $r): array
    {
        $d = $r->validate([
            'nama' => 'required|string|min:2|max:120', 'jenis' => 'required|in:Aktif,Penabung', 'status' => 'nullable|in:Aktif,Calon', 'unit_kerja_id' => 'required|exists:unit_kerja,id',
            'tanggal_masuk' => 'required|date_format:Y-m-d|before_or_equal:today', 'telepon' => 'nullable|string|max:30', 'alamat' => 'nullable|string|max:300',
        ]);

        return [...$d, 'telepon' => (string) ($d['telepon'] ?? ''), 'alamat' => (string) ($d['alamat'] ?? '')];
    }

    /** Nomor anggota berurutan per tahun, misalnya KOP-2026-0001. */
    public static function nomorBaru(): string
    {
        $tahun = now()->year;
        do {
            DB::table('nomor_dokumen')->insertOrIgnore(['kunci' => "anggota-$tahun", 'terakhir' => 0]);
            DB::table('nomor_dokumen')->where('kunci', "anggota-$tahun")->increment('terakhir');
            $nomor = sprintf('KOP-%d-%04d', $tahun, DB::table('nomor_dokumen')->where('kunci', "anggota-$tahun")->value('terakhir'));
        } while (Anggota::where('nomor', $nomor)->exists());

        return $nomor;
    }

    public function formTambah()
    {
        return $this->jendela(['judul' => 'Tambah anggota baru', 'teks' => 'Nomor anggota dibuat otomatis berurutan saat data disimpan.', 'tombol' => 'Simpan anggota', 'isian' => $this->isian(null)]);
    }

    public function formDaftar()
    {
        return $this->jendela(['judul' => 'Pendaftaran calon anggota', 'teks' => 'Nomor anggota dibuat otomatis berurutan saat data disimpan.', 'tombol' => 'Daftarkan calon', 'isian' => $this->isian(null, 'Calon')]);
    }

    public function tambah(Request $r, Buku $buku)
    {
        $d = $this->data($r);
        $a = $buku->transaksi(function () use ($d, $buku, $r) {
            $a = Anggota::create([...$d, 'status' => $d['status'] ?? 'Aktif', 'nomor' => self::nomorBaru(), 'dibuat_oleh' => $r->user()->id]);
            $buku->catat('anggota', "Mendaftarkan {$a->nama} dengan status {$a->status}.", $a->nomor);

            return $a;
        });

        return $this->selesai($a->status === 'Calon' ? "Calon anggota {$a->nama} ({$a->nomor}) terdaftar." : "{$a->nama} ditambahkan dengan nomor {$a->nomor}.");
    }

    public function daftar(Request $r, Buku $buku)
    {
        $r->merge(['status' => 'Calon']);

        return $this->tambah($r, $buku);
    }

    public function formUbah(Anggota $anggota)
    {
        return $this->jendela(['judul' => 'Ubah data anggota', 'teks' => "Nomor anggota: {$anggota->nomor}", 'tombol' => 'Simpan perubahan', 'isian' => $this->isian($anggota)]);
    }

    public function ubah(Request $r, Anggota $anggota, Buku $buku, SimpananService $s)
    {
        $d = $this->data($r);
        $buku->transaksi(function () use ($d, $r, $anggota, $buku, $s) {
            $awal = min(array_filter([$anggota->simpanan()->min('tanggal'), $anggota->pinjaman()->min('tanggal_ajukan'), $anggota->talangan()->min('tanggal_ajukan')]) ?: ['9999-12-31']);
            Ditolak::bila($d['tanggal_masuk'] > $awal, 'Tanggal masuk tidak boleh sesudah transaksi pertama ('.tgl($awal).').');
            $jenis = $d['jenis'];
            $anggota->update(collect($d)->except('jenis', 'status')->all());
            if ($jenis !== $anggota->jenis) {
                if ($anggota->status === 'Calon') {
                    $anggota->update(['jenis' => $jenis]);
                } elseif ($jenis === 'Aktif') {
                    $s->jadiAktif($anggota->id, null, $r->input('alasan'));
                } else {
                    $punya = JenisSimpanan::where('kategori', 'ekuitas')->pluck('id')->sum(fn ($id) => $s->saldo($anggota->id)[$id] ?? 0);
                    Ditolak::bila($punya > 0, 'Anggota ini masih punya simpanan pokok atau wajib '.rp($punya).'. Ubah lewat menu Anggota keluar, tab Aktif ke Penabung.');
                    $s->jadiPenabung($anggota->id, null, $r->input('alasan'), 'cair', null, null);
                }
            }
            $buku->catat('anggota', "Mengubah data {$anggota->nama}.", $anggota->nomor);
        });

        return $this->selesai("Data {$anggota->nama} diperbarui dan dicatat di log aktivitas.");
    }

    // --- Pendaftaran --------------------------------------------------------------------

    public function pendaftaran()
    {
        return view('keanggotaan.pendaftaran', ['daftar' => Anggota::with('unit')->where('status', 'Calon')->latest('id')->paginate(25)]);
    }

    public function formSetujui(Anggota $anggota)
    {
        return $this->jendela(['judul' => 'Setujui pendaftaran', 'teks' => "Status {$anggota->nama} ({$anggota->nomor}) akan berubah dari Calon menjadi Aktif dan dicatat di log aktivitas.", 'tombol' => 'Ya, setujui dan aktifkan', 'tolak' => 'Tolak']);
    }

    public function setujui(Request $r, Anggota $anggota, Buku $buku)
    {
        $ya = $this->setuju($r);
        $buku->transaksi(function () use ($anggota, $buku, $ya, $r) {
            $a = Anggota::findOrFail($anggota->id);
            Ditolak::bila($a->status !== 'Calon', "{$a->nama} sudah berstatus {$a->status}.");
            $buku->pastikanBukanPengaju((int) $a->dibuat_oleh);
            if ($ya) {
                $a->update(['status' => 'Aktif']);
                $buku->catat('anggota', "Menyetujui pendaftaran {$a->nama}.", $a->nomor);
            } else {
                $alasan = $buku->alasan($r->input('alasan_tolak'));
                $a->delete();
                $buku->catat('anggota', "Menolak pendaftaran {$a->nama}: $alasan", $a->nomor, $alasan);
            }
        });

        return $this->selesai($ya ? "Pendaftaran {$anggota->nama} disetujui dan statusnya sekarang Aktif." : "Pendaftaran {$anggota->nama} ditolak.");
    }

    // --- Impor anggota ------------------------------------------------------------------

    public function impor(Request $r)
    {
        return view('keanggotaan.impor', ['unit' => UnitKerja::where('aktif', true)->orderBy('urutan')->pluck('nama', 'id'), 'hasil' => null, 'bawaan' => ['jenis' => 'Aktif', 'status' => 'Aktif', 'unit' => null, 'masuk' => hari_ini()], 'kunci' => null]);
    }

    public function templatImpor()
    {
        $file = tempnam(sys_get_temp_dir(), 'xls');
        $w = new Writer;
        $w->openToFile($file);
        $w->addRow(Row::fromValues(ImporAnggota::KOLOM));
        $w->addRow(Row::fromValues(['', 'Contoh Nama Anggota', 'Aktif', UnitKerja::orderBy('urutan')->value('nama') ?? '', '', 'Purwokerto', hari_ini(), 'Aktif']));
        $w->close();

        return response()->download($file, 'Templat_Impor_Anggota.xlsx')->deleteFileAfterSend();
    }

    public function periksaImpor(Request $r, ImporAnggota $impor)
    {
        $d = $r->validate(['jenis' => 'required|in:Aktif,Penabung', 'status' => 'required|in:Aktif,Calon', 'unit' => 'nullable|exists:unit_kerja,id', 'masuk' => 'required|date_format:Y-m-d|before_or_equal:today', 'berkas' => 'required|file|max:'.config('koperasi.unggah_maks_kb').'|extensions:xlsx,csv']);
        $hasil = $impor->periksa($r->file('berkas')->getRealPath(), $r->file('berkas')->getClientOriginalExtension(), $d);
        cache()->put($kunci = "impor-anggota-{$r->user()->id}", $hasil, now()->addMinutes(30));

        return view('keanggotaan.impor', ['unit' => UnitKerja::where('aktif', true)->orderBy('urutan')->pluck('nama', 'id'), 'hasil' => $hasil, 'bawaan' => $d, 'kunci' => $kunci]);
    }

    public function simpanImpor(Request $r, ImporAnggota $impor)
    {
        $hasil = cache()->pull("impor-anggota-{$r->user()->id}");
        Ditolak::bila(! $hasil, 'Hasil pemeriksaan sudah kedaluwarsa. Unggah file sekali lagi.');
        $n = $impor->simpan($hasil);

        return $this->selesai("$n anggota berhasil diimpor dan dicatat di log aktivitas.", url('keanggotaan/data'));
    }
}
