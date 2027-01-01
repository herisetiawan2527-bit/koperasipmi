<?php

namespace App\Http\Controllers;

use App\Models\Rekonsiliasi;
use App\Models\TransaksiKas;
use App\Services\Buku;
use App\Services\KasService;
use App\Support\Isian;
use App\Support\KodeAkun;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class KasController extends Controller
{
    /** Tiga halaman kas memakai susunan yang sama. Isi: judul, penjelasan, jenis transaksi yang ditampilkan. */
    private const HALAMAN = [
        'penerimaan' => ['Penerimaan kas dan bank lainnya', 'Catat pendapatan lain dan penerimaan kas atau bank di luar simpanan dan pinjaman.', ['penerimaan']],
        'pengeluaran' => ['Pengeluaran operasional', 'Pengeluaran beban diajukan Bendahara atau Petugas, lalu dibukukan setelah disetujui Ketua.', ['pengeluaran']],
        'setor-tarik' => ['Setor/tarik bank, bunga, dan pajak', 'Catat mutasi antara kas dan bank, bunga bank yang diterima, serta pajak dan biaya bank.', ['setor_bank', 'tarik_bank', 'bunga_bank', 'pajak_bank']],
    ];

    private const MUTASI = [
        'setor_bank' => 'Setor ke bank (D: Bank, K: Kas)', 'tarik_bank' => 'Tarik dari bank (D: Kas, K: Bank)',
        'bunga_bank' => 'Bunga bank (D: Bank, K: Pendapatan bunga)', 'pajak_bank' => 'Pajak dan biaya bank (D: Beban, K: Bank)',
    ];

    public function __construct(private KasService $s) {}

    public function index(Request $r, string $halaman)
    {
        [$judul, $teks, $tipe] = self::HALAMAN[$halaman] ?? abort(404);

        return view('kas.transaksi', [
            'halaman' => $halaman, 'judul' => $judul, 'teks' => $teks, 'formulir' => $r->user()->boleh('kas_bank.tambah') ? $this->isian($halaman) : null,
            'daftar' => TransaksiKas::with('debit', 'kredit', 'pembuat')->whereIn('tipe', $tipe)->latest('tanggal')->latest('id')->paginate(25)->withQueryString(),
            'tutup' => DB::table('periode_tutup')->max('periode'),
        ]);
    }

    private function isian(string $h): array
    {
        $lawan = fn (string $t) => $this->s->akunLawan($t)->mapWithKeys(fn ($a) => [$a->kode => "{$a->kode} - {$a->nama}"]);
        $isi = match ($h) {
            'penerimaan' => [Isian::kas('Masuk ke akun'), Isian::pilih('lawan', 'Akun sumber', $lawan('penerimaan'), KodeAkun::PENDAPATAN_LAIN, null, 'Setoran simpanan dicatat di menu Setoran agar kartu anggota selalu sama.')],
            'pengeluaran' => [Isian::kas('Sumber dana'), Isian::pilih('lawan', 'Kategori beban', $lawan('pengeluaran'), null, 'Pilih akun beban')],
            'setor-tarik' => [Isian::pilih('mutasi', 'Jenis mutasi', self::MUTASI)],
        };

        return ['aksi' => url("kas/$h"), 'judul' => $h === 'pengeluaran' ? 'Ajukan pengeluaran baru' : 'Input transaksi baru', 'tombol' => $h === 'pengeluaran' ? 'Ajukan ke Ketua' : 'Simpan dan posting jurnal', 'kolom' => 'dua', 'pratinjau' => $h !== 'pengeluaran',
            'isian' => [Isian::tanggal(), ...$isi, Isian::uang('nominal', 'Nominal'), Isian::teks('keterangan', 'Keterangan', contoh: 'Penjelasan ringkas transaksi'), ...($h === 'pengeluaran' ? [Isian::berkas('bukti', 'Unggah bukti nota atau kuitansi', 'image/jpeg,image/png,application/pdf', 'JPG, PNG, atau PDF.')] : [])]];
    }

    public function catat(Request $r, string $halaman)
    {
        abort_unless(isset(self::HALAMAN[$halaman]), 404);
        $r->validate(['bukti' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:'.config('koperasi.unggah_maks_kb')]);
        $tipe = $halaman === 'setor-tarik' ? (string) $r->input('mutasi') : $halaman;
        abort_unless(in_array($tipe, self::HALAMAN[$halaman][2], true), 422);
        $bukti = $r->file('bukti')?->store('bukti', 'local') ?: null;
        try {
            $t = $this->s->catat($tipe, $r->input('tanggal'), $r->input('akun'), $r->input('lawan'), angka($r->input('nominal')), $r->input('keterangan'), $bukti);
        } catch (\Throwable $e) {
            $bukti && Storage::disk('local')->delete($bukti);
            throw $e;
        }

        return $this->selesai($t->status === 'Selesai' ? "{$t->nomor} tersimpan dan jurnalnya sudah dibukukan." : "{$t->nomor} diajukan dan menunggu persetujuan Ketua.");
    }

    public function bukti(TransaksiKas $kas)
    {
        abort_unless($kas->bukti && Storage::disk('local')->exists($kas->bukti), 404);

        return Storage::disk('local')->response($kas->bukti);
    }

    public function formPutuskan(TransaksiKas $kas)
    {
        return $this->jendela(['judul' => 'Tinjau pengeluaran', 'tombol' => 'Setujui', 'tolak' => 'Tolak', 'pratinjau' => true, 'tautan' => $kas->bukti ? ['Lihat bukti', url("kas/{$kas->id}/bukti")] : null,
            'ringkas' => [['Nomor', $kas->nomor], ['Kategori', $kas->debit->nama], ['Keterangan', $kas->keterangan], ['Tanggal', tgl($kas->tanggal)], ['Diajukan oleh', $kas->pembuat->name], ['Nominal', rp($kas->nominal), 1]]]);
    }

    public function putuskan(Request $r, TransaksiKas $kas)
    {
        $ya = $this->setuju($r);
        $this->s->putuskan($kas->id, $ya, $r->input('alasan_tolak'));

        return $this->selesai($ya ? "Pengeluaran {$kas->nomor} disetujui dan jurnalnya sudah dibukukan." : 'Pengajuan pengeluaran ditolak.');
    }

    public function formBatal(TransaksiKas $kas)
    {
        return $this->jendela(['judul' => 'Batalkan transaksi', 'teks' => $kas->jurnal_id ? "{$kas->nomor}. Dibuat jurnal pembalik, catatan asal tetap tersimpan." : "{$kas->nomor} akan ditutup.", 'tombol' => $kas->jurnal_id ? 'Buat jurnal balik' : 'Batalkan', 'bahaya' => true, 'pratinjau' => (bool) $kas->jurnal_id, 'isian' => [Isian::alasan('Alasan pembatalan')]]);
    }

    public function batal(Request $r, TransaksiKas $kas)
    {
        $this->s->batalkan($kas->id, $r->input('alasan'));

        return $this->selesai("Transaksi {$kas->nomor} dibatalkan.");
    }

    // --- Cocokkan saldo -----------------------------------------------------------------------

    public function cocokkan(Request $r)
    {
        return view('kas.cocokkan', [
            'formulir' => $r->user()->boleh('kas_bank.tambah') ? ['aksi' => url('kas/cocokkan'), 'judul' => 'Hasil hitung dan rekening koran', 'tombol' => 'Simpan hasil pencocokan', 'hitung' => url('hitung/cocokkan'), 'kolom' => 'dua', 'isian' => [
                Isian::tanggal('tanggal', 'Tanggal pencocokan'), Isian::uang('kas', 'Hasil hitung kas fisik'), Isian::uang('bank', 'Saldo rekening koran'), Isian::teks('catatan', 'Catatan rekonsiliasi', wajib: false, contoh: 'Contoh: cocok setelah bunga dan biaya admin bank dicatat'),
            ]] : null,
            'daftar' => Rekonsiliasi::with('user')->latest('tanggal')->latest('id')->paginate(20),
        ]);
    }

    public function hitungCocok(Request $r, Buku $buku)
    {
        $t = $buku->tanggal($r->input('tanggal'));
        $baris = [];
        $beda = 0;
        foreach (['kas' => ['Kas tunai (1101)', KodeAkun::KAS], 'bank' => ['Rekening bank (1102)', KodeAkun::BANK]] as $k => [$nama, $kode]) {
            $saldo = $buku->saldo($kode, $t);
            $baris[] = ["$nama menurut buku", rp($saldo)];
            if ($r->filled($k)) {
                $selisih = angka($r->input($k)) - $saldo;
                $beda += abs($selisih);
                $baris[] = ["Selisih $k", $selisih ? rp($selisih) : 'Rp0, cocok', 1];
            }
        }

        return ['baris' => $baris, 'awas' => $beda ? 'Ada selisih yang perlu ditelusuri. Periksa transaksi yang belum dicatat.' : ''];
    }

    public function simpanCocok(Request $r)
    {
        $x = $this->s->rekonsiliasi($r->input('tanggal'), angka($r->input('kas')), angka($r->input('bank')), $r->input('catatan'));
        $selisih = abs($x->kas_fisik - $x->kas_buku) + abs($x->bank_koran - $x->bank_buku);

        return $this->selesai($selisih ? 'Hasil pencocokan tersimpan. Ada selisih '.rp($selisih).' yang perlu ditelusuri.' : 'Hasil pencocokan tersimpan. Kas dan bank cocok.');
    }
}
