<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\AnggotaKeluar;
use App\Models\JenisSimpanan;
use App\Models\Pencairan;
use App\Models\TransaksiSimpanan;
use App\Models\UnitKerja;
use App\Services\Buku;
use App\Services\Pemeriksa;
use App\Services\SimpananService;
use App\Services\TunggakanService;
use App\Support\Ditolak;
use App\Support\Isian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SimpananController extends Controller
{
    public function __construct(private SimpananService $s) {}

    // --- Setoran --------------------------------------------------------------------------

    public function setoran(Request $r, Buku $buku, Pemeriksa $pemeriksa)
    {
        $tab = $r->input('tab') === 'riwayat' || ! $r->user()->boleh('simpanan.tambah') ? 'riwayat' : 'massal';
        $isi = ['tab' => $tab, 'jumlah' => TransaksiSimpanan::count(), 'masalah' => $pemeriksa->simpanan(), 'jenis' => JenisSimpanan::orderBy('id')->get()];

        return view('simpanan.setoran', $isi + ($tab === 'massal' ? $this->dataMassal($r, $isi['jenis'], $buku) : $this->dataRiwayat($r)));
    }

    private function dataMassal(Request $r, $jenis, Buku $buku): array
    {
        $aktif = $jenis->where('aktif', true);
        $j = $aktif->firstWhere('id', $r->integer('jenis')) ?? $aktif->first();
        $tanggal = date_create((string) $r->input('tanggal')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->input('tanggal')) ? min($r->input('tanggal'), hari_ini()) : hari_ini();
        $periode = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $r->input('periode')) ? $r->input('periode') : substr($tanggal, 0, 7);
        $anggota = Anggota::with('unit')->where('status', 'Aktif')->when($j->kategori === 'ekuitas' || $j->hanya_aktif, fn ($q) => $q->where('jenis', 'Aktif'))
            ->whereNotIn('id', AnggotaKeluar::whereIn('status', AnggotaKeluar::TERBUKA)->select('anggota_id'))->orderBy('nama')->get();
        $sudah = TransaksiSimpanan::whereIn('kunci_setoran', $anggota->map(fn ($a) => "{$a->id}:{$j->id}:".($j->frekuensi === 'sekali' ? 'sekali' : $periode)))->pluck('anggota_id')->flip();
        $cari = mb_strtolower(trim((string) $r->input('cari')));
        $tampil = $anggota->filter(fn ($a) => ($cari === '' || str_contains(mb_strtolower("{$a->nama} {$a->nomor} ".$a->unit?->nama), $cari))
            && (! $r->integer('unit') || $a->unit_kerja_id === $r->integer('unit')) && match ($r->input('setor')) {
                'belum' => ! isset($sudah[$a->id]), 'sudah' => isset($sudah[$a->id]), default => true,
            });

        return [
            'j' => $j, 'tanggal' => $tanggal, 'periode' => $periode, 'anggota' => $tampil, 'semua' => $anggota->count(), 'sudah' => $sudah, 'unit' => UnitKerja::orderBy('urutan')->pluck('nama', 'id'), 'terbuka' => $buku->periodeTerbuka($tanggal),
            'nominal' => DB::table('nominal_anggota')->where('jenis_simpanan_id', $j->id)->pluck('nominal', 'anggota_id'),
        ];
    }

    private function dataRiwayat(Request $r): array
    {
        $cari = trim((string) $r->input('cari'));
        $q = TransaksiSimpanan::query()->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q->where('keterangan', 'like', "%$cari%")->orWhereHas('anggota', fn ($q) => $q->where('nama', 'like', "%$cari%")->orWhere('nomor', 'like', "%$cari%"))))
            ->when($r->integer('jenis'), fn ($q, $j) => $q->where('jenis_simpanan_id', $j))
            ->when(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $r->input('bulan')), fn ($q) => $q->where('tanggal', 'like', $r->input('bulan').'-%'));
        match ($r->input('status')) {
            'masuk' => $q->where('arah', 'masuk')->whereNull('membalik_id')->whereDoesntHave('pembalik'),
            'keluar' => $q->where('arah', 'keluar')->whereNull('membalik_id')->whereDoesntHave('pembalik'),
            'batal' => $q->whereHas('pembalik'),
            'balik' => $q->whereNotNull('membalik_id'),
            default => null,
        };

        return ['bersih' => (int) (clone $q)->sum(DB::raw("IF(arah = 'masuk', nominal, -nominal)")), 'transaksi' => $q->with('anggota', 'jenis')->withExists('pembalik')->latest('tanggal')->latest('id')->paginate(25)->withQueryString()];
    }

    /** Tombol "Default" pada baris tabel mengirim simpan_nominal, selain itu semua yang dicentang dibukukan. */
    public function setor(Request $r)
    {
        $pilih = array_flip((array) $r->input('pilih', []));
        Ditolak::bila(! $pilih, 'Centang anggota yang menyetor.');
        $n = $this->s->setor($r->integer('jenis'), array_intersect_key((array) $r->input('nominal', []), $pilih), $r->input('tanggal'), $r->input('periode'), $r->input('akun'), $r->input('keterangan'));

        return $this->selesai('Berhasil membukukan '.count($pilih).' setoran sebesar '.rp($n).'.');
    }

    public function simpanDefault(Request $r, Buku $buku, JenisSimpanan $jenis, Anggota $anggota)
    {
        Ditolak::bila($jenis->kategori !== 'kewajiban', 'Nominal khusus hanya untuk tabungan.');
        $n = angka($r->input('nominal'));
        DB::table('nominal_anggota')->updateOrInsert(['anggota_id' => $anggota->id, 'jenis_simpanan_id' => $jenis->id], ['nominal' => $n]);
        $buku->catat('simpanan', "Mengubah nominal bulanan {$jenis->nama} {$anggota->nama} menjadi ".rp($n).'.', $anggota->nomor);

        return response()->json(['pesan' => "Nominal bulanan {$anggota->nama} disimpan ".rp($n).'.']);
    }

    public function formBatal(int $id)
    {
        $t = TransaksiSimpanan::with('anggota', 'jenis')->findOrFail($id);

        return $this->jendela(['judul' => 'Batalkan transaksi', 'teks' => 'Transaksi tidak dihapus. Sistem membuat transaksi balik dan jurnal balik sehingga saldo kembali.', 'tombol' => 'Buat jurnal balik', 'bahaya' => true, 'pratinjau' => true, 'ringkas' => [['Anggota', $t->anggota->nama], [$t->keterangan ?: $t->jenis->nama, rp($t->nominal), 1]], 'isian' => [Isian::alasan('Alasan pembatalan')]]);
    }

    public function batal(Request $r, int $id)
    {
        $this->s->batalkanSetoran($id, $r->input('alasan'));

        return $this->selesai('Transaksi dibatalkan dengan jurnal balik dan saldonya sudah kembali.');
    }

    // --- Pencairan tabungan ---------------------------------------------------------------

    public function pencairan(Request $r)
    {
        $menunggu = Pencairan::where('status', 'Diajukan')->count();
        $tab = $r->input('tab') === 'daftar' || ! $r->user()->boleh('simpanan.tambah') ? 'daftar' : 'ajukan';
        $jenis = JenisSimpanan::where('kategori', 'kewajiban')->orderBy('id')->get();
        $j = $jenis->firstWhere('id', $r->integer('jenis')) ?? $jenis->first();
        $isi = ['tab' => $tab, 'menunggu' => $menunggu, 'banyak' => Pencairan::count(), 'jenis' => $jenis, 'j' => $j];
        if ($tab === 'daftar') {
            return view('simpanan.pencairan', $isi + ['daftar' => Pencairan::with('jenis', 'pembuat')->withCount('item')->latest('id')->paginate(20)->withQueryString()]);
        }
        $saldo = TransaksiSimpanan::where('jenis_simpanan_id', $j->id)->groupBy('anggota_id')->selectRaw("anggota_id, SUM(IF(arah = 'masuk', nominal, -nominal)) as n")->pluck('n', 'anggota_id');
        $anggota = Anggota::where('status', 'Aktif')->whereNotIn('id', AnggotaKeluar::whereIn('status', AnggotaKeluar::TERBUKA)->select('anggota_id'))->orderBy('nama')->get()->filter(fn ($a) => ($saldo[$a->id] ?? 0) > 0);

        return view('simpanan.pencairan', $isi + compact('saldo', 'anggota'));
    }

    public function ajukan(Request $r)
    {
        $pilih = array_flip((array) $r->input('pilih', []));
        Ditolak::bila(! $pilih, 'Centang anggota yang tabungannya dicairkan.');
        $p = $this->s->ajukanPencairan($r->integer('jenis'), array_intersect_key((array) $r->input('nominal', []), $pilih), $r->input('tanggal'), $r->input('akun'), $r->input('keterangan'));

        return $this->selesai("Pengajuan {$p->nomor} sebesar ".rp($p->total).' menunggu persetujuan Ketua.', url('simpanan/pencairan?tab=daftar'));
    }

    public function formPutuskan(int $id)
    {
        $p = Pencairan::with('jenis', 'item.anggota', 'pembuat')->findOrFail($id);

        return $this->jendela(['judul' => "Pencairan {$p->jenis->nama}", 'tombol' => 'Setujui dan bukukan', 'tolak' => 'Tolak', 'pratinjau' => true, 'ringkas' => [
            ...$p->item->take(12)->map(fn ($i) => [$i->anggota->nama, rp($i->nominal)]), ...($p->item->count() > 12 ? [['dan '.($p->item->count() - 12).' anggota lain', '']] : []),
            ['Diajukan oleh', $p->pembuat->name], ['Total', rp($p->total), 1],
        ]]);
    }

    public function putuskan(Request $r, int $id)
    {
        $ya = $this->setuju($r);
        $this->s->putuskanPencairan($id, $ya, $r->input('alasan_tolak'));

        return $this->selesai($ya ? 'Pencairan disetujui dan dibukukan.' : 'Pengajuan pencairan ditolak.');
    }

    // --- Tunggakan ------------------------------------------------------------------------

    public function tunggakan(Request $r, TunggakanService $t)
    {
        $aturan = $t->aturan();
        $j = $aturan->firstWhere('id', $r->integer('jenis')) ?? $aturan->first();
        $sampai = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $r->input('sampai')) ? $r->input('sampai') : substr(hari_ini(), 0, 7);

        return view('simpanan.tunggakan', ['aturan' => $aturan, 'j' => $j, 'sampai' => $sampai, 'baris' => $j ? $t->hitung($j, $sampai) : collect()]);
    }
}
