<?php

namespace App\Http\Controllers;

use App\Models\Akun;
use App\Models\Jurnal;
use App\Models\PembayaranPinjaman;
use App\Models\PembayaranTalangan;
use App\Models\Pencairan;
use App\Models\Pinjaman;
use App\Models\Rekonsiliasi;
use App\Models\Talangan;
use App\Models\Topup;
use App\Models\TransaksiKas;
use App\Models\TransaksiSimpanan;
use App\Services\Aturan;
use App\Services\KasService;
use App\Services\KoreksiService;
use App\Support\Isian;
use Illuminate\Http\Request;

/** Tombol pensil dan tempat sampah milik Super Admin di setiap daftar transaksi. */
class KoreksiController extends Controller
{
    private const MODEL = [
        'simpanan' => TransaksiSimpanan::class, 'pencairan' => Pencairan::class, 'pinjaman' => Pinjaman::class, 'bayar-pinjaman' => PembayaranPinjaman::class, 'topup' => Topup::class,
        'talangan' => Talangan::class, 'bayar-talangan' => PembayaranTalangan::class, 'kas' => TransaksiKas::class, 'rekonsiliasi' => Rekonsiliasi::class, 'jurnal' => Jurnal::class,
    ];

    public function __construct(private KoreksiService $s) {}

    private function cari(string $jenis, int $id)
    {
        abort_unless(isset(self::MODEL[$jenis]), 404);

        return self::MODEL[$jenis]::findOrFail($id);
    }

    public function formUbah(string $jenis, int $id)
    {
        $x = $this->cari($jenis, $id);
        $a = app(Aturan::class)->grup('aturan');
        $t = Isian::tanggal('tanggal', 'Tanggal', $x->tanggal ?? $x->tanggal_ajukan);
        $ket = Isian::teks('keterangan', 'Keterangan', $x->keterangan ?? $x->keperluan ?? $x->catatan, wajib: false);
        $akun = fn (?string $k) => Isian::kas(nilai: $k);
        $cair = $x->tanggal_cair ? [Isian::tanggal('tanggal_cair', 'Tanggal pencairan', $x->tanggal_cair)] : [];
        $tenor = fn () => Isian::angka('tenor', 'Tenor (bulan)', $x->tenor, $a['tenor_min'], $a['tenor_maks']);
        $isian = match ($jenis) {
            'simpanan' => [$t, Isian::uang('nominal', 'Nominal', $x->nominal), $akun($x->akun_lawan), $ket],
            'pencairan' => [$t, $akun($x->akun_kode), $ket],
            'pinjaman', 'topup' => [$t, Isian::uang('nominal', 'Nominal', $x->pokok), $tenor(), ...$cair, $akun($x->akun_kode), $ket],
            'talangan' => [$t, Isian::uang('nominal', 'Nominal', $x->nominal), ...$cair, $akun($x->akun_kode), $ket],
            'bayar-pinjaman' => [$t, $akun($x->akun_kode), $ket],
            'bayar-talangan' => [$t, Isian::uang('pokok', 'Bayar pokok', $x->pokok), Isian::uang('jasa', 'Bayar jasa', $x->jasa), $akun($x->akun_kode), $ket],
            'kas' => [$t, Isian::uang('nominal', 'Nominal', $x->nominal), ...match ($x->tipe) {
                'penerimaan' => [$akun($x->akun_debit), $this->lawan('penerimaan', $x->akun_kredit)],
                'pengeluaran' => [$akun($x->akun_kredit), $this->lawan('pengeluaran', $x->akun_debit)],
                default => [],
            }, Isian::teks('keterangan', 'Keterangan', $x->keterangan)],
            'rekonsiliasi' => [$t, Isian::uang('kas', 'Kas fisik', $x->kas_fisik), Isian::uang('bank', 'Saldo rekening koran', $x->bank_koran), $ket],
            'jurnal' => [$t, Isian::teks('keterangan', 'Keterangan', $x->keterangan), Isian::teks('referensi', 'Referensi', $x->referensi, wajib: false)],
        };

        return $this->jendela(['judul' => 'Ubah '.mb_strtolower(KoreksiService::JENIS[$jenis]), 'teks' => 'Khusus Super Admin. Data dan jurnal terkait langsung diperbarui, dan alasannya tersimpan di log aktivitas.', 'awas' => $jenis === 'bayar-pinjaman' ? 'Pokok dan jasa mengikuti jadwal, jadi yang bisa diubah hanya tanggal, akun, dan keterangan.' : null,
            'tombol' => 'Simpan perubahan', 'kolom' => 'dua', 'isian' => [...$isian, Isian::alasan('Alasan perubahan')], 'sisip' => $jenis === 'jurnal' ? JurnalController::sisip($x->load('baris')) : null]);
    }

    private function lawan(string $tipe, string $nilai): array
    {
        return Isian::pilih('lawan', 'Akun lawan', app(KasService::class)->akunLawan($tipe)->mapWithKeys(fn (Akun $a) => [$a->kode => "{$a->kode} - {$a->nama}"]), $nilai);
    }

    public function ubah(Request $r, string $jenis, int $id)
    {
        $this->cari($jenis, $id);
        $n = $r->only(['tanggal', 'akun', 'keterangan', 'tenor', 'tanggal_cair', 'lawan', 'referensi']) + ['akun' => null, 'keterangan' => null, 'tanggal_cair' => null];
        foreach (['nominal', 'pokok', 'jasa', 'kas', 'bank'] as $k) {
            $n[$k] = angka($r->input($k));
        }
        $this->s->ubah($jenis, $id, $n + ['baris' => JurnalController::baris($r)], $r->input('alasan'));

        return $this->selesai(KoreksiService::JENIS[$jenis].' diperbarui beserta jurnalnya.');
    }

    public function formHapus(string $jenis, int $id)
    {
        $this->cari($jenis, $id);

        return $this->jendela(['judul' => 'Hapus permanen '.mb_strtolower(KoreksiService::JENIS[$jenis]), 'awas' => 'Data dan jurnalnya dihapus permanen, sehingga saldo dan laporan langsung berubah. Catatan audit tetap tersimpan.', 'tombol' => 'Hapus permanen', 'bahaya' => true, 'isian' => [Isian::alasan('Alasan penghapusan')]]);
    }

    public function hapus(Request $r, string $jenis, int $id)
    {
        $this->cari($jenis, $id);
        $this->s->hapus($jenis, $id, $r->input('alasan'));

        return $this->selesai(KoreksiService::JENIS[$jenis].' dihapus permanen.');
    }
}
