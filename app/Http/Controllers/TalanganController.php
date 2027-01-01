<?php

namespace App\Http\Controllers;

use App\Models\PembayaranTalangan;
use App\Models\Talangan;
use App\Services\Aturan;
use App\Services\TalanganService;
use App\Support\Ditolak;
use App\Support\Isian;
use Illuminate\Http\Request;

class TalanganController extends Controller
{
    public function __construct(private TalanganService $s, private Aturan $aturan) {}

    public function index(Request $r)
    {
        $tab = in_array($r->input('tab'), ['daftar', 'pembayaran'], true) ? $r->input('tab') : 'baru';
        $cari = trim((string) $r->input('cari'));
        $u = $r->user();

        return view('pinjaman.talangan', [
            'tab' => $tab, 'terbuka' => Talangan::whereIn('status', ['Diajukan', 'Disetujui', 'Berjalan'])->count(), 'banyak' => PembayaranTalangan::count(), 'aturan' => $this->aturan->grup('aturan'),
            'formulir' => $tab === 'baru' && ($u->boleh('pinjaman.tambah') || $u->boleh('pinjaman_pengajuan.tambah')) ? $this->isian() : null, 'putus' => $this->bolehPutus($u),
            'daftar' => $tab === 'daftar' ? Talangan::with('anggota')->when($r->input('status'), fn ($q, $s) => $q->where('status', $s))
                ->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q->where('nomor', 'like', "%$cari%")->orWhere('keperluan', 'like', "%$cari%")->orWhereHas('anggota', fn ($q) => $q->where('nama', 'like', "%$cari%"))))
                ->orderByRaw("FIELD(status, 'Diajukan', 'Disetujui', 'Berjalan') = 0")->latest('id')->paginate(15)->withQueryString() : null,
            'pembayaran' => $tab === 'pembayaran' ? PembayaranTalangan::with('talangan', 'anggota')->withExists('pembalik')->latest('tanggal')->latest('id')->paginate(25)->withQueryString() : null,
        ]);
    }

    private function bolehPutus($u): bool
    {
        return $u->boleh('pinjaman.setujui') || $u->boleh('pinjaman_pengajuan.setujui');
    }

    private function isian(): array
    {
        return ['aksi' => url('pinjaman/talangan'), 'judul' => 'Formulir pengajuan talangan', 'tombol' => 'Ajukan talangan', 'kolom' => 'dua', 'isian' => [
            Isian::anggota(fn ($q) => $q->whereDoesntHave('talangan', fn ($q) => $q->whereIn('status', ['Diajukan', 'Disetujui', 'Berjalan']))), Isian::uang('nominal', 'Nominal talangan', null, 'Paling banyak '.rp($this->aturan->get('talangan_maks')).'.'), Isian::tanggal('tanggal', 'Tanggal pengajuan'),
            Isian::teks('keperluan', 'Keperluan talangan', contoh: 'Contoh: biaya darurat keluarga'), Isian::pilih('metode', 'Metode pengembalian', Talangan::METODE), Isian::uang('potongan', 'Rencana potongan per bayar', null, 'Diisi bila pengembaliannya bertahap.', false), Isian::kas('Sumber pencairan', '1101'), Isian::teks('catatan', 'Catatan tambahan', wajib: false),
        ]];
    }

    public function ajukan(Request $r)
    {
        Ditolak::bila(! $r->integer('anggota_id'), 'Pilih anggota lebih dulu.');
        $t = $this->s->ajukan($r->integer('anggota_id'), angka($r->input('nominal')), $r->input('tanggal'), $r->input('akun'), $r->input('keperluan'), (string) $r->input('metode', 'sekaligus_potong_gaji'), $r->filled('potongan') ? angka($r->input('potongan')) : null, $r->input('catatan'));

        return $this->selesai("Pengajuan {$t->nomor} berhasil dibuat.", url('pinjaman/talangan?tab=daftar'));
    }

    public function formVerifikasi(Talangan $talangan)
    {
        return $this->jendela(['judul' => 'Verifikasi talangan', 'teks' => "{$talangan->nomor}, {$talangan->anggota->nama}, ".rp($talangan->nominal).". Keperluan: {$talangan->keperluan}.", 'tombol' => 'Tandai terverifikasi']);
    }

    public function verifikasi(Request $r, Talangan $talangan)
    {
        abort_unless($this->bolehPutus($r->user()), 403);
        $this->s->verifikasi($talangan->id);

        return $this->selesai("{$talangan->nomor} ditandai terverifikasi.");
    }

    public function formPutuskan(Talangan $talangan)
    {
        return $this->jendela(['judul' => 'Setujui pengajuan talangan', 'tombol' => 'Setujui talangan', 'tolak' => 'Tolak', 'tolakTanggal' => true, 'ringkas' => [
            ['Nomor', $talangan->nomor], ['Anggota', $talangan->anggota->nama], ['Keperluan', $talangan->keperluan], ['Pengembalian', Talangan::METODE[$talangan->metode]], ['Diajukan oleh', $talangan->pembuat->name], ['Nominal', rp($talangan->nominal), 1],
        ], 'isian' => [Isian::tanggal('tanggal', 'Tanggal persetujuan')]]);
    }

    public function putuskan(Request $r, Talangan $talangan)
    {
        abort_unless($this->bolehPutus($r->user()), 403);
        $ya = $this->setuju($r);
        $this->s->putuskan($talangan->id, $ya, $r->input('alasan_tolak'), $r->input($ya ? 'tanggal' : 'tanggal_tolak'));

        return $this->selesai("{$talangan->nomor} ".($ya ? 'disetujui dan siap dicairkan.' : 'ditolak.'));
    }

    public function formCairkan(Talangan $talangan)
    {
        return $this->jendela(['judul' => 'Cairkan talangan', 'tombol' => 'Cairkan dan buat jurnal', 'pratinjau' => true, 'ringkas' => [['Nomor', $talangan->nomor], ['Anggota', $talangan->anggota->nama], ['Jatuh tempo', "{$talangan->hari} hari sejak cair"], ['Nominal', rp($talangan->nominal), 1]], 'isian' => [Isian::tanggal('tanggal', 'Tanggal pencairan'), Isian::kas('Sumber dana', $talangan->akun_kode)]]);
    }

    public function cairkan(Request $r, Talangan $talangan)
    {
        $this->s->cairkan($talangan->id, $r->input('tanggal'), $r->input('akun'));

        return $this->selesai("{$talangan->nomor} dicairkan. Jatuh tempo ".tgl($talangan->fresh()->jatuh_tempo).'.');
    }

    public function formBayar(Talangan $talangan)
    {
        $h = $this->s->hitung($talangan, hari_ini());

        return $this->jendela(['judul' => 'Pembayaran talangan', 'teks' => "{$talangan->nomor}, {$talangan->anggota->nama}. Isian awal melunasi seluruh kewajiban; kecilkan bila membayar sebagian.", 'tombol' => 'Simpan pembayaran', 'hitung' => url("hitung/talangan/{$talangan->id}"), 'pratinjau' => true, 'isian' => [
            Isian::tanggal('tanggal', 'Tanggal pembayaran'), Isian::kas('Akun penerimaan', $talangan->akun_kode), Isian::uang('pokok', 'Bayar pokok', $h['pokok'], null, false), Isian::uang('jasa', 'Bayar jasa', $h['jasa'], null, false), Isian::teks('keterangan', 'Keterangan', wajib: false, contoh: 'Catatan pembayaran'),
        ]]);
    }

    public function hitung(Request $r, Talangan $talangan)
    {
        $h = $this->s->hitung($talangan, $r->input('tanggal') ?: hari_ini());

        return ['baris' => [['Sisa pokok', rp($h['pokok'])], ["Sisa jasa ({$h['periode']} periode)", rp($h['jasa'])], ['Total kewajiban', rp($h['total'])], ['Sisa pokok sesudah dibayar', rp(max(0, $h['pokok'] - angka($r->input('pokok')))), 1]], 'awas' => $h['telat'] ? "Terlambat {$h['telat']} hari dari jatuh tempo." : ''];
    }

    public function bayar(Request $r, Talangan $talangan)
    {
        $t = $this->s->bayar($talangan->id, angka($r->input('pokok')), angka($r->input('jasa')), $r->input('tanggal'), $r->input('akun'), $r->input('keterangan'));

        return $this->selesai($t->status === 'Lunas' ? "{$t->nomor} lunas." : "Pembayaran {$t->nomor} tersimpan. Sisa pokok ".rp($t->nominal - $t->pokok_dibayar).'.');
    }

    public function formTarik(Talangan $talangan)
    {
        $cair = $talangan->status === 'Berjalan';

        return $this->jendela(['judul' => $cair ? 'Batalkan pencairan talangan' : 'Batalkan pengajuan talangan', 'teks' => $cair ? 'Bisa selama belum ada pembayaran. Dibuat jurnal pembalik.' : "{$talangan->nomor} akan ditutup.", 'tombol' => 'Batalkan', 'bahaya' => true, 'pratinjau' => $cair, 'isian' => [Isian::alasan()]]);
    }

    public function tarik(Request $r, Talangan $talangan)
    {
        $talangan->status === 'Berjalan' ? $this->s->batalkanCair($talangan->id, $r->input('alasan')) : $this->s->tarik($talangan->id, $r->input('alasan'));

        return $this->selesai("{$talangan->nomor} dibatalkan.");
    }

    public function formBatalBayar(int $id)
    {
        $b = PembayaranTalangan::with('talangan', 'anggota')->findOrFail($id);

        return $this->jendela(['judul' => 'Batalkan pembayaran talangan', 'teks' => 'Dibuat jurnal pembalik dan sisa talangan dipulihkan.', 'tombol' => 'Buat jurnal balik', 'bahaya' => true, 'pratinjau' => true, 'ringkas' => [['Talangan', $b->talangan->nomor], ['Anggota', $b->anggota->nama], ['Jumlah', rp($b->pokok + $b->jasa), 1]], 'isian' => [Isian::alasan('Alasan pembatalan')]]);
    }

    public function batalBayar(Request $r, int $id)
    {
        $this->s->batalkanBayar($id, $r->input('alasan'));

        return $this->selesai('Pembayaran talangan dibatalkan dengan jurnal balik.');
    }
}
